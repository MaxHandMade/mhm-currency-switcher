<?php
/**
 * Currency data store — CRUD for wp_option JSON.
 *
 * Manages currency data persisted as a single wp_option.
 * This is the data layer: load, query, persist.
 *
 * @package MhmCurrencySwitcher\Core
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CurrencyStore — wp_option JSON CRUD.
 *
 * Stores an array of currency configurations (code, rate, format, etc.)
 * in a single serialised wp_option row, and exposes query helpers so the
 * rest of the plugin never touches the raw option directly.
 *
 * @since 0.1.0
 */
final class CurrencyStore {

	/**
	 * Option key used in the wp_options table.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'mhmcs_currencies';

	/**
	 * WooCommerce base currency code (ISO 4217).
	 *
	 * @var string
	 */
	private string $base_currency = 'USD';

	/**
	 * Array of currency configuration arrays.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $currencies = array();

	/**
	 * Whether currency data has been loaded.
	 *
	 * @var bool
	 */
	private bool $loaded = false;

	/**
	 * The `base_currency` key exactly as the stored option held it at load().
	 *
	 * Null when the key was absent or malformed; `load()`'s 'USD' default is
	 * NOT the witness. Only meaningful when `$witness_captured` is true.
	 *
	 * @var string|null
	 */
	private ?string $stored_witness = null;

	/**
	 * Whether `$stored_witness` was captured by load().
	 *
	 * @var bool
	 */
	private bool $witness_captured = false;

	/**
	 * Build the default value for the `mhmcs_currencies` option.
	 *
	 * Base currency comes from the WooCommerce store setting; the currency
	 * list starts empty. load() expects exactly this {base_currency,
	 * currencies} shape — a flat list of codes is not readable by load()
	 * and would silently seed nothing. Used by the plugin's activation
	 * hook; split out here (rather than kept in the entry file) so it is
	 * reachable through the ordinary autoloader, including from tests.
	 *
	 * @return array{base_currency: string, currencies: array<int, array<string, mixed>>}
	 */
	public static function default_option_value(): array {
		return array(
			'base_currency' => get_option( 'woocommerce_currency', 'USD' ),
			'currencies'    => array(),
		);
	}

	/**
	 * Load currency data from the wp_option.
	 *
	 * Reads the option, JSON-decodes it when necessary, and populates
	 * internal state.  After this call `$loaded` is always `true`.
	 *
	 * @return void
	 */
	public function load(): void {
		$raw = get_option( self::OPTION_KEY, '' );

		$this->stored_witness   = self::witness_from_raw( $raw );
		$this->witness_captured = true;

		if ( is_string( $raw ) && '' !== $raw ) {
			$decoded = json_decode( $raw, true );

			if ( is_array( $decoded ) ) {
				$this->base_currency = $decoded['base_currency'] ?? 'USD';
				$this->currencies    = $decoded['currencies'] ?? array();
			}
		} elseif ( is_array( $raw ) ) {
			$this->base_currency = $raw['base_currency'] ?? 'USD';
			$this->currencies    = $raw['currencies'] ?? array();
		}

		$this->loaded = true;
	}

	/**
	 * Set currency data directly (for tests / REST API).
	 *
	 * Bypasses `load()` so unit tests do not need WordPress functions.
	 *
	 * @param string                           $base       Base currency code.
	 * @param array<int, array<string, mixed>> $currencies Array of currency configs.
	 * @return void
	 */
	public function set_data( string $base, array $currencies ): void {
		$this->base_currency = $base;
		$this->currencies    = $currencies;
		$this->loaded        = true;
	}

	/**
	 * Replace the currencies a caller can SEE, keeping the ones it cannot.
	 *
	 * 🔴 Every writer in this plugin reads through `get_currencies()`, which
	 * hides the row whose code matches the current base — correctly, because
	 * the base is not a conversion target and the admin table must not offer
	 * it. Writers then handed that filtered list to `set_data()` and saved it
	 * as the WHOLE option, so the hidden row was written out of existence.
	 *
	 * It only bites after a base-currency change, which makes it rare and
	 * unrecoverable in the same breath: the moment a shop switches WooCommerce
	 * to a currency it had configured, that row goes invisible, and the next
	 * save of any kind — a rate sync, the cron tick, an admin pressing Save on
	 * an unrelated setting — takes its symbol, number format, fee and manually
	 * entered rate with it. Switching the base back brings nothing home.
	 *
	 * Only rows the caller could not see are carried over. A currency the admin
	 * genuinely removed was visible to them and stays removed; merging the
	 * whole previous list back would silently break the Remove button.
	 *
	 * @param string                           $base    Base currency code.
	 * @param array<int, array<string, mixed>> $visible Rows the caller can see.
	 * @return void
	 */
	public function set_visible_data( string $base, array $visible ): void {
		$hidden_code = $this->get_base_currency();

		$present = array();
		foreach ( $visible as $row ) {
			$present[] = (string) ( $row['code'] ?? '' );
		}

		$hidden = array();
		foreach ( $this->get_currencies_raw() as $row ) {
			$code = (string) ( $row['code'] ?? '' );

			if ( $code === $hidden_code && ! in_array( $code, $present, true ) ) {
				$hidden[] = $row;
			}
		}

		$this->set_data( $base, array_merge( array_values( $visible ), $hidden ) );
	}

	/**
	 * Return the base currency code.
	 *
	 * Always reads from WooCommerce settings so it stays in sync.
	 * Falls back to the internally stored value when WooCommerce
	 * is unavailable (e.g. during unit tests with set_data()).
	 *
	 * @return string ISO 4217 currency code.
	 */
	public function get_base_currency(): string {
		if ( function_exists( 'get_option' ) ) {
			$wc_currency = get_option( 'woocommerce_currency', '' );

			if ( '' !== $wc_currency ) {
				return (string) $wc_currency;
			}
		}

		if ( ! $this->loaded ) {
			$this->load();
		}

		return $this->base_currency;
	}

	/**
	 * Return all configured currencies.
	 *
	 * Auto-loads from the database when not yet loaded.
	 * Automatically excludes the current WooCommerce base currency
	 * from the list — the base currency is not a conversion target.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_currencies(): array {
		if ( ! $this->loaded ) {
			$this->load();
		}

		$base = $this->get_base_currency();

		return array_values(
			array_filter(
				$this->currencies,
				static function ( array $currency ) use ( $base ): bool {
					return ( $currency['code'] ?? '' ) !== $base;
				}
			)
		);
	}

	/**
	 * Return all configured currencies including the base currency.
	 *
	 * Unlike get_currencies(), this does not filter out the base.
	 * Used internally for storage and migration operations.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_currencies_raw(): array {
		if ( ! $this->loaded ) {
			$this->load();
		}

		return $this->currencies;
	}

	/**
	 * Return only enabled currencies.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_enabled_currencies(): array {
		return array_values(
			array_filter(
				$this->get_currencies(),
				static function ( array $currency ): bool {
					return ! empty( $currency['enabled'] );
				}
			)
		);
	}

	/**
	 * Find a single currency by its ISO code.
	 *
	 * Searches the raw (unfiltered) list so that format data for
	 * any currency — including the current base — can be retrieved.
	 *
	 * @param string $code ISO 4217 currency code (e.g. "USD").
	 * @return array<string, mixed>|null Currency array or null when not found.
	 */
	public function get_currency( string $code ): ?array {
		foreach ( $this->get_currencies_raw() as $currency ) {
			if ( isset( $currency['code'] ) && $currency['code'] === $code ) {
				return $currency;
			}
		}

		return null;
	}

	/**
	 * The number of decimals a currency's own row prints with.
	 *
	 * The one place that reads `format.decimals`. Returns the stored value,
	 * 0 included (a yen-style row), or null when the row, its `format` block or
	 * the `decimals` key is missing. There is deliberately no default chain
	 * here: each caller decides what "no own decimals" falls back to.
	 *
	 * @since 2.4.0
	 *
	 * @param string $code ISO 4217 currency code, as stored.
	 * @return int|null Decimals, or null when the row holds none.
	 */
	public function own_decimals( string $code ): ?int {
		$currency = $this->get_currency( $code );

		if ( null === $currency || ! isset( $currency['format'] ) || ! is_array( $currency['format'] ) ) {
			return null;
		}

		if ( ! isset( $currency['format']['decimals'] ) ) {
			return null;
		}

		return (int) $currency['format']['decimals'];
	}

	/**
	 * Persist current state to the wp_option as JSON.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function save(): bool {
		$this->materialize_rate_bases();

		$data = wp_json_encode(
			array(
				'base_currency' => $this->base_currency,
				'currencies'    => $this->currencies,
			)
		);

		if ( false === $data ) {
			return false;
		}

		/*
		 * Not `update_option()`'s bare return: that flag answers false both for
		 * a failed write and for a value that already equalled the stored one.
		 * OptionWriter asks the question this method actually means — "is the
		 * state I was asked to store the state that is stored" — and it lives
		 * there rather than here because the settings endpoint needs the same
		 * answer, and a rule with two copies is how this plugin got the defect
		 * that made 1.3.1 necessary.
		 */
		return OptionWriter::write( self::OPTION_KEY, $data );
	}

	/**
	 * Extract the stored `base_currency` witness from a raw option value.
	 *
	 * @param mixed $raw Raw option value (JSON string or array).
	 * @return string|null Uppercased code, or null when absent or malformed.
	 */
	private static function witness_from_raw( $raw ): ?string {
		if ( is_string( $raw ) && '' !== $raw ) {
			$raw = json_decode( $raw, true );
		}

		if ( ! is_array( $raw ) || ! isset( $raw['base_currency'] ) || ! is_string( $raw['base_currency'] ) ) {
			return null;
		}

		return self::normalize_code( $raw['base_currency'] );
	}

	/**
	 * Normalise a candidate ISO 4217 code: trim, uppercase, three letters.
	 *
	 * @param mixed $value Candidate value.
	 * @return string|null The code, or null when it is not one.
	 */
	private static function normalize_code( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}

		$code = strtoupper( trim( $value ) );

		return 1 === preg_match( '/^[A-Z]{3}$/', $code ) ? $code : null;
	}

	/**
	 * The base currency the stored option carried when it was loaded.
	 *
	 * Null when the key was absent or malformed (never the 'USD' default).
	 * A store that was never load()ed reads the raw option at this moment.
	 *
	 * @since 2.4.1
	 *
	 * @return string|null
	 */
	public function stored_base_witness(): ?string {
		if ( $this->witness_captured ) {
			return $this->stored_witness;
		}

		if ( ! function_exists( 'get_option' ) ) {
			return null;
		}

		return self::witness_from_raw( get_option( self::OPTION_KEY, '' ) );
	}

	/**
	 * The WooCommerce base a currency row's rate was taken against.
	 *
	 * A valid `rate.base` stamp wins. Otherwise old data is derived: an auto
	 * row takes the last sync's base, falling back to the witness; a manual
	 * row takes the witness. Null means "no stamp" (never-synced old data).
	 *
	 * @since 2.4.1
	 *
	 * @param array<string, mixed> $row Currency row.
	 * @return string|null Uppercase ISO code or null.
	 */
	public function effective_rate_base( array $row ): ?string {
		$rate = isset( $row['rate'] ) && is_array( $row['rate'] ) ? $row['rate'] : array();

		$stamp = self::normalize_code( $rate['base'] ?? null );
		if ( null !== $stamp ) {
			return $stamp;
		}

		$type = isset( $rate['type'] ) ? (string) $rate['type'] : 'auto';

		if ( 'manual' !== $type && function_exists( 'get_option' ) ) {
			$last_sync = get_option( 'mhmcs_rates_last_sync', array() );

			if ( is_array( $last_sync ) ) {
				$synced = self::normalize_code( $last_sync['base'] ?? null );
				if ( null !== $synced ) {
					return $synced;
				}
			}
		}

		return $this->stored_base_witness();
	}

	/**
	 * Write the derived rate base into every row that lacks a valid stamp.
	 *
	 * Walks the RAW list (the hidden base row included), leaves order and all
	 * other fields alone, and keeps the in-memory base unchanged.
	 *
	 * @since 2.4.1
	 *
	 * @return void
	 */
	public function materialize_rate_bases(): void {
		$rows = array();

		foreach ( $this->currencies as $key => $row ) {
			if ( is_array( $row ) && isset( $row['rate'] ) && is_array( $row['rate'] )
				&& null === self::normalize_code( $row['rate']['base'] ?? null ) ) {
				$derived = $this->effective_rate_base( $row );

				if ( null !== $derived ) {
					$row['rate']['base'] = $derived;
				}
			}

			$rows[ $key ] = $row;
		}

		$this->set_data( $this->base_currency, $rows );
	}
}
