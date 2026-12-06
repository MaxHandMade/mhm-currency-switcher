<?php
/**
 * What the admin panel and the notice need to know about a base change.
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
 * BaseChangeStatus: the one place that turns row stamps into the panel's
 * `base_change` block and per-row flags.
 *
 * The rule itself (is a row stale?) is Converter::is_stale_base(); this class
 * only collects its answers, so the panel never re-derives the rule in JS.
 *
 * @since 2.4.1
 */
final class BaseChangeStatus {

	/**
	 * Summarise the stale rows of the visible currency list.
	 *
	 * `stale` lists ENABLED rows only: a disabled stale row still shows its
	 * own row state, but it does not raise the warning.
	 *
	 * @param CurrencyStore $store     Currency store.
	 * @param Converter     $converter Converter reading the same store.
	 * @return array{from: ?string, to: string, stale: string[], manual_stale: string[], pending_auto: string[]}
	 */
	public static function from_store( CurrencyStore $store, Converter $converter ): array {
		$to           = strtoupper( $store->get_base_currency() );
		$stale        = array();
		$manual_stale = array();
		$pending_auto = array();
		$stamps       = array();

		foreach ( $store->get_currencies() as $row ) {
			$code = (string) ( $row['code'] ?? '' );

			if ( '' === $code || empty( $row['enabled'] ) || ! $converter->is_stale_base( $code ) ) {
				continue;
			}

			$stale[] = $code;

			$stamp = $store->effective_rate_base( $row );
			if ( null !== $stamp ) {
				$stamps[ $stamp ] = true;
			}

			if ( 'manual' === self::rate_type( $row ) ) {
				$manual_stale[] = $code;
			} elseif ( self::missed( $row ) !== $to ) {
				$pending_auto[] = $code;
			}
		}

		return array(
			'from'         => 1 === count( $stamps ) ? (string) array_key_first( $stamps ) : null,
			'to'           => $to,
			'stale'        => $stale,
			'manual_stale' => $manual_stale,
			'pending_auto' => $pending_auto,
		);
	}

	/**
	 * Add the server-computed flags to each row.
	 *
	 * `stale_base` (bool), `rate_base` (effective stamp or null) and `missed`
	 * (the base of the sync that did not return this row, or null). Nothing
	 * else in the row changes.
	 *
	 * @param array<int, array<string, mixed>> $rows  Currency rows.
	 * @param CurrencyStore                    $store Store the rows belong to.
	 * @return array<int, array<string, mixed>>
	 */
	public static function decorate_rows( array $rows, CurrencyStore $store ): array {
		$converter = new Converter( $store );
		$out       = array();

		foreach ( $rows as $key => $row ) {
			if ( ! is_array( $row ) ) {
				$out[ $key ] = $row;
				continue;
			}

			$code = (string) ( $row['code'] ?? '' );

			$row['stale_base'] = '' !== $code && $converter->is_stale_base( $code );
			$row['rate_base']  = $store->effective_rate_base( $row );
			$row['missed']     = self::missed( $row );

			$out[ $key ] = $row;
		}

		return $out;
	}

	/**
	 * The row's rate type, `auto` when absent.
	 *
	 * @param array<string, mixed> $row Currency row.
	 * @return string
	 */
	private static function rate_type( array $row ): string {
		$rate = isset( $row['rate'] ) && is_array( $row['rate'] ) ? $row['rate'] : array();

		return isset( $rate['type'] ) ? (string) $rate['type'] : 'auto';
	}

	/**
	 * The base of the sync that skipped this row, uppercase, or null.
	 *
	 * @param array<string, mixed> $row Currency row.
	 * @return string|null
	 */
	private static function missed( array $row ): ?string {
		$missed = isset( $row['rate'] ) && is_array( $row['rate'] ) ? ( $row['rate']['missed'] ?? null ) : null;

		if ( ! is_string( $missed ) ) {
			return null;
		}

		$missed = strtoupper( trim( $missed ) );

		return 1 === preg_match( '/^[A-Z]{3}$/', $missed ) ? $missed : null;
	}
}
