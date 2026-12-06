<?php
/**
 * Unit tests for CurrencyStore.
 *
 * @package MhmCurrencySwitcher\Tests\Unit\Core
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Unit\Core;

use MhmCurrencySwitcher\Core\CurrencyStore;
use PHPUnit\Framework\TestCase;

/**
 * Class CurrencyStoreTest
 *
 * Pure unit tests — no WordPress dependency.
 * All tests use set_data() to inject state rather than calling load().
 *
 * @covers \MhmCurrencySwitcher\Core\CurrencyStore
 */
class CurrencyStoreTest extends TestCase {

	/**
	 * Helper: build a single currency config array.
	 *
	 * @param string $code    ISO 4217 code.
	 * @param bool   $enabled Whether the currency is enabled.
	 * @param int    $order   Sort order.
	 * @return array<string, mixed>
	 */
	private function make_currency( string $code, bool $enabled = true, int $order = 0 ): array {
		return array(
			'code'            => $code,
			'enabled'         => $enabled,
			'sort_order'      => $order,
			'rate'            => array(
				'type'  => 'auto',
				'value' => 1.0,
			),
			'fee'             => array(
				'type'  => 'fixed',
				'value' => 0,
			),
			'rounding'        => array(
				'type'     => 'disabled',
				'value'    => 0,
				'subtract' => 0,
			),
			'format'          => array(
				'symbol'       => $code,
				'position'     => 'left',
				'thousand_sep' => ',',
				'decimal_sep'  => '.',
				'decimals'     => 2,
			),
		);
	}

	/**
	 * Test that get_base_currency returns the correct string after set_data.
	 *
	 * @return void
	 */
	public function test_get_base_currency_returns_string(): void {
		$store = new CurrencyStore();
		$store->set_data( 'TRY', array() );

		$this->assertSame( 'TRY', $store->get_base_currency() );
	}

	/**
	 * Test that get_currencies returns an array excluding the base currency.
	 *
	 * @return void
	 */
	public function test_get_currencies_returns_array(): void {
		$currencies = array(
			$this->make_currency( 'USD' ),
			$this->make_currency( 'EUR' ),
			$this->make_currency( 'GBP' ),
		);

		$store = new CurrencyStore();
		$store->set_data( 'USD', $currencies );

		$result = $store->get_currencies();

		$this->assertIsArray( $result );
		// USD is the base currency, so it's filtered out.
		$this->assertCount( 2, $result );
		$this->assertSame( 'EUR', $result[0]['code'] );
		$this->assertSame( 'GBP', $result[1]['code'] );
	}

	/**
	 * Test that get_enabled_currencies filters out disabled and base currencies.
	 *
	 * @return void
	 */
	public function test_get_enabled_currencies_filters_disabled(): void {
		$currencies = array(
			$this->make_currency( 'EUR', true ),
			$this->make_currency( 'GBP', false ),
			$this->make_currency( 'JPY', true ),
		);

		$store = new CurrencyStore();
		$store->set_data( 'USD', $currencies );

		$enabled = $store->get_enabled_currencies();

		$this->assertCount( 2, $enabled );
		$this->assertSame( 'EUR', $enabled[0]['code'] );
		$this->assertSame( 'JPY', $enabled[1]['code'] );
	}

	/**
	 * Test that get_currency returns a matching currency array.
	 *
	 * get_currency searches the raw list, so it can find any currency
	 * including the base currency (needed for format data lookups).
	 *
	 * @return void
	 */
	public function test_get_currency_returns_matching_currency(): void {
		$currencies = array(
			$this->make_currency( 'USD' ),
			$this->make_currency( 'EUR' ),
		);

		$store = new CurrencyStore();
		$store->set_data( 'USD', $currencies );

		// Can find non-base currency.
		$result = $store->get_currency( 'EUR' );
		$this->assertIsArray( $result );
		$this->assertSame( 'EUR', $result['code'] );

		// Can also find base currency (via raw list).
		$base_result = $store->get_currency( 'USD' );
		$this->assertIsArray( $base_result );
		$this->assertSame( 'USD', $base_result['code'] );
	}

	/**
	 * Test that get_currency returns null for an unknown code.
	 *
	 * @return void
	 */
	public function test_get_currency_returns_null_for_unknown(): void {
		$store = new CurrencyStore();
		$store->set_data( 'USD', array( $this->make_currency( 'USD' ) ) );

		$this->assertNull( $store->get_currency( 'XYZ' ) );
	}

	/**
	 * Test that set_data sets the loaded flag so auto-load is not triggered.
	 *
	 * After set_data, get_base_currency and get_currencies should return
	 * the injected values without attempting to call load() (which would
	 * fail in a pure unit-test context without WordPress).
	 *
	 * @return void
	 */
	public function test_set_data_sets_loaded_flag(): void {
		$currencies = array(
			$this->make_currency( 'EUR' ),
			$this->make_currency( 'GBP' ),
		);

		$store = new CurrencyStore();
		$store->set_data( 'JPY', $currencies );

		// If loaded flag were false, these calls would try load() which
		// calls get_option() — that function does not exist in unit tests
		// and would throw a fatal error.  Success here proves loaded=true.
		$this->assertSame( 'JPY', $store->get_base_currency() );
		$this->assertCount( 2, $store->get_currencies() );
		$this->assertSame( 'EUR', $store->get_currencies()[0]['code'] );
	}

	/**
	 * The activation seed shape must be readable by the store.
	 *
	 * Regression: activation wrote a flat list of currency codes while
	 * load() expects {base_currency, currencies}, so the seed was a
	 * silent no-op and fresh installs started empty.
	 *
	 * @return void
	 */
	public function test_activation_seed_shape_is_loadable(): void {
		$seed = array(
			'base_currency' => 'USD',
			'currencies'    => array(
				array(
					'code'    => 'EUR',
					'enabled' => true,
					'rate'    => array(
						'type'  => 'auto',
						'value' => 0.92,
					),
				),
			),
		);

		$store = new CurrencyStore();
		$store->set_data( $seed['base_currency'], $seed['currencies'] );

		$this->assertSame( 'USD', $store->get_base_currency() );
		$this->assertCount( 1, $store->get_currencies() );
	}

	/**
	 * The real activation seed builder must produce output that the
	 * real CurrencyStore::load() can read back correctly.
	 *
	 * This is the committed regression lock for the Task 5 fix:
	 * activation used to write a flat list of currency codes while
	 * load() expects {base_currency, currencies}, so the seed silently
	 * did nothing on fresh installs. That was proven fixed with an
	 * ad-hoc script that never made it into the repo — this test
	 * replaces that ad-hoc proof with a durable one, exercising the
	 * *actual* seed-construction method (not a hand-written stand-in)
	 * through the *actual* load() method (not set_data()).
	 *
	 * CurrencyStore::default_option_value() lives in src/ and is reached
	 * through the ordinary autoloader — no require of the plugin entry
	 * file is needed here.
	 *
	 * woocommerce_currency is intentionally left unset in the fake
	 * option store: CurrencyStore::get_base_currency() prefers reading
	 * it live over the loaded value, so setting it here would let the
	 * assertion pass without load() ever having parsed the seed
	 * correctly.
	 *
	 * @return void
	 */
	public function test_real_activation_seed_is_loadable_by_real_load(): void {
		$previous_options = $GLOBALS['__mhmcs_test_options'] ?? null;

		try {
			unset( $GLOBALS['__mhmcs_test_options'] );

			$seed = CurrencyStore::default_option_value();
			update_option( 'mhmcs_currencies', $seed );

			$store = new CurrencyStore();
			$store->load();

			$this->assertNotSame( '', $store->get_base_currency() );
			$this->assertIsArray( $store->get_currencies() );
		} finally {
			if ( null === $previous_options ) {
				unset( $GLOBALS['__mhmcs_test_options'] );
			} else {
				$GLOBALS['__mhmcs_test_options'] = $previous_options;
			}
		}
	}

	/**
	 * 🔴 Saving the same data twice is not a failure.
	 *
	 * `update_option()` returns FALSE when the value it was handed already
	 * equals the stored one — nothing was written because nothing needed to
	 * be. Returning that bare result makes an idempotent save indistinguishable
	 * from a database failure, and the callers about to start reading this
	 * return would answer HTTP 500 to a shop owner who pressed Save twice.
	 *
	 * The question this method has to answer is not "did a row change" but
	 * "is the state I was asked to store the state that is stored".
	 *
	 * @return void
	 */
	public function test_save_reports_success_when_the_data_was_already_stored(): void {
		$previous = $GLOBALS['__mhmcs_test_options'] ?? null;
		$GLOBALS['__mhmcs_test_options'] = array();

		try {
			$store = new CurrencyStore();
			$store->set_data( 'USD', array() );

			$this->assertTrue( $store->save(), 'Guard: the first save writes and reports success.' );

			$this->assertTrue(
				$store->save(),
				'A second identical save changes no row, but the requested state IS stored — that is success.'
			);
		} finally {
			if ( null === $previous ) {
				unset( $GLOBALS['__mhmcs_test_options'] );
			} else {
				$GLOBALS['__mhmcs_test_options'] = $previous;
			}
		}
	}

	/**
	 * 🔴 A write that never landed must be reported as a failure.
	 *
	 * The mirror of the test above, and the reason that one cannot simply
	 * return true: the two cases look identical from `update_option()`'s
	 * return value alone and have opposite meanings.
	 *
	 * @return void
	 */
	public function test_save_reports_failure_when_the_write_does_not_land(): void {
		$previous       = $GLOBALS['__mhmcs_test_options'] ?? null;
		$previous_fails = $GLOBALS['__mhmcs_test_option_write_fails'] ?? null;

		$GLOBALS['__mhmcs_test_options']           = array();
		$GLOBALS['__mhmcs_test_option_write_fails'] = array( CurrencyStore::OPTION_KEY );

		try {
			$store = new CurrencyStore();
			$store->set_data( 'USD', array() );

			$this->assertFalse(
				$store->save(),
				'Nothing was stored, so the answer must not be "saved".'
			);
		} finally {
			if ( null === $previous_fails ) {
				unset( $GLOBALS['__mhmcs_test_option_write_fails'] );
			} else {
				$GLOBALS['__mhmcs_test_option_write_fails'] = $previous_fails;
			}

			if ( null === $previous ) {
				unset( $GLOBALS['__mhmcs_test_options'] );
			} else {
				$GLOBALS['__mhmcs_test_options'] = $previous;
			}
		}
	}

	/**
	 * A row with `format.decimals => 0` (yen style) answers 0, not null: the
	 * caller must be able to tell "no decimals" from "no answer".
	 *
	 * @return void
	 */
	public function test_own_decimals_returns_zero_for_jpy_style_row(): void {
		$row                       = $this->make_currency( 'JPY' );
		$row['format']['decimals'] = 0;

		$store = new CurrencyStore();
		$store->set_data( 'USD', array( $row ) );

		$this->assertSame( 0, $store->own_decimals( 'JPY' ) );
	}

	/**
	 * A set value is returned as an int.
	 *
	 * @return void
	 */
	public function test_own_decimals_returns_value_when_set(): void {
		$row                       = $this->make_currency( 'KWD' );
		$row['format']['decimals'] = '3';

		$store = new CurrencyStore();
		$store->set_data( 'USD', array( $row ) );

		$this->assertSame( 3, $store->own_decimals( 'KWD' ) );
	}

	/**
	 * A row without a format block has no own decimals.
	 *
	 * @return void
	 */
	public function test_own_decimals_null_without_format(): void {
		$row = $this->make_currency( 'EUR' );
		unset( $row['format'] );

		$store = new CurrencyStore();
		$store->set_data( 'USD', array( $row ) );

		$this->assertNull( $store->own_decimals( 'EUR' ) );
	}

	/**
	 * A format block without a decimals key has no own decimals.
	 *
	 * @return void
	 */
	public function test_own_decimals_null_without_decimals_key(): void {
		$row = $this->make_currency( 'EUR' );
		unset( $row['format']['decimals'] );

		$store = new CurrencyStore();
		$store->set_data( 'USD', array( $row ) );

		$this->assertNull( $store->own_decimals( 'EUR' ) );
	}

	/**
	 * An unlisted code has no own decimals.
	 *
	 * @return void
	 */
	public function test_own_decimals_null_for_unknown_code(): void {
		$store = new CurrencyStore();
		$store->set_data( 'USD', array( $this->make_currency( 'EUR' ) ) );

		$this->assertNull( $store->own_decimals( 'XXX' ) );
	}

	/**
	 * Reset option stubs touched by the rate-base tests.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['__mhmcs_test_options'] );
		parent::tearDown();
	}

	/**
	 * Cases for effective_rate_base().
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public function rate_base_cases(): array {
		return array(
			'stamped wins'               => array( array( 'type' => 'auto', 'base' => 'GBP' ), 'USD', 'EUR', true, 'GBP' ),
			'auto from last sync'        => array( array( 'type' => 'auto' ), 'USD', 'EUR', true, 'USD' ),
			'auto witness no sync'       => array( array( 'type' => 'auto' ), null, 'EUR', true, 'EUR' ),
			'manual takes witness'       => array( array( 'type' => 'manual' ), 'USD', 'EUR', true, 'EUR' ),
			'manual no witness key'      => array( array( 'type' => 'manual' ), null, null, false, null ),
			'lowercase stamp'            => array( array( 'type' => 'manual', 'base' => 'eur' ), null, null, false, 'EUR' ),
			'malformed stamp derives'    => array( array( 'type' => 'auto', 'base' => 'E1' ), 'USD', 'EUR', true, 'USD' ),
		);
	}

	/**
	 * Etkin damga table.
	 *
	 * @dataProvider rate_base_cases
	 *
	 * @param array<string, mixed> $rate      Rate array.
	 * @param string|null          $last_sync Last-sync base or null.
	 * @param string|null          $witness   Stored base_currency or null.
	 * @param bool                 $has_key   Whether the option has a base_currency key.
	 * @param string|null          $expected  Expected stamp.
	 * @return void
	 */
	public function test_effective_rate_base_table( array $rate, ?string $last_sync, ?string $witness, bool $has_key, ?string $expected ): void {
		$option = array( 'currencies' => array() );
		if ( $has_key ) {
			$option['base_currency'] = $witness;
		}
		$GLOBALS['__mhmcs_test_options'] = array( CurrencyStore::OPTION_KEY => wp_json_encode( $option ) );
		if ( null !== $last_sync ) {
			$GLOBALS['__mhmcs_test_options']['mhmcs_rates_last_sync'] = array(
				'time' => 1,
				'base' => $last_sync,
			);
		}

		$store = new CurrencyStore();
		$store->load();

		$this->assertSame( $expected, $store->effective_rate_base( array( 'code' => 'EUR', 'rate' => $rate ) ) );
	}

	/**
	 * The hidden base row is stamped too.
	 *
	 * @return void
	 */
	public function test_materialize_stamps_hidden_base_row(): void {
		$GLOBALS['__mhmcs_test_options'] = array(
			CurrencyStore::OPTION_KEY => wp_json_encode( array( 'base_currency' => 'EUR', 'currencies' => array() ) ),
		);
		$store = new CurrencyStore();
		$store->load();
		$store->set_data( 'EUR', array( $this->make_currency( 'USD' ), $this->make_currency( 'EUR' ) ) );

		$store->materialize_rate_bases();
		$rows = $store->get_currencies_raw();

		$this->assertSame( 'EUR', $rows[0]['rate']['base'] );
		$this->assertSame( 'EUR', $rows[1]['rate']['base'] );
		$this->assertSame( 'USD', $rows[0]['code'] );
		$this->assertSame( 'EUR', $store->get_currencies_raw()[1]['code'] );
	}

	/**
	 * Null derivation writes nothing.
	 *
	 * @return void
	 */
	public function test_materialize_skips_null_derivation(): void {
		$GLOBALS['__mhmcs_test_options'] = array(
			CurrencyStore::OPTION_KEY => wp_json_encode( array( 'currencies' => array() ) ),
		);
		$row           = $this->make_currency( 'EUR' );
		$row['rate']['type'] = 'manual';
		$store         = new CurrencyStore();
		$store->load();
		$store->set_data( 'USD', array( $row ) );

		$store->materialize_rate_bases();

		$this->assertArrayNotHasKey( 'base', $store->get_currencies_raw()[0]['rate'] );
	}
}
