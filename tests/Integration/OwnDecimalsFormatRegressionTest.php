<?php
/**
 * Integration tests: the format filter keeps its decimals behaviour now that
 * CurrencyStore::own_decimals() is the one reader of `format.decimals`.
 *
 * @package MhmCurrencySwitcher\Tests\Integration
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Integration;

use MhmCurrencySwitcher\Core\CurrencyStore;
use MhmCurrencySwitcher\Integration\WooCommerce\FormatFilter;
use ReflectionProperty;

/**
 * Class OwnDecimalsFormatRegressionTest
 */
class OwnDecimalsFormatRegressionTest extends MhmcsIntegrationTestCase {

	/**
	 * Remove the probe filter a test registered.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_all_filters( 'wc_get_price_decimals', 50 );
		parent::tear_down();
	}

	/**
	 * Reach the shared CurrencyStore through the live FormatFilter.
	 *
	 * The REST route that configure_currency() uses re-adds `format.decimals`
	 * (RestAPI sanitizer), so a row WITHOUT that key can only be seeded on the
	 * store itself. The store is a local of Plugin::initialize_services(), so
	 * it is found through the FormatFilter registered on wc_get_price_decimals.
	 *
	 * @return CurrencyStore
	 */
	private function shared_store(): CurrencyStore {
		global $wp_filter;

		foreach ( $wp_filter['wc_get_price_decimals']->callbacks[100] ?? array() as $callback ) {
			$function = $callback['function'];

			if ( is_array( $function ) && $function[0] instanceof FormatFilter ) {
				$property = new ReflectionProperty( FormatFilter::class, 'store' );
				$property->setAccessible( true );
				$store = $property->getValue( $function[0] );

				if ( $store instanceof CurrencyStore ) {
					return $store;
				}
			}
		}

		$this->fail( 'FormatFilter is not registered on wc_get_price_decimals.' );
	}

	/**
	 * Replace the target row's format on the shared store, bypassing the REST
	 * sanitizer.
	 *
	 * @param array<string, mixed> $format Format block.
	 * @return void
	 */
	private function seed_target_format( array $format ): void {
		$store = $this->shared_store();
		$rows  = $store->get_currencies_raw();

		foreach ( $rows as $index => $row ) {
			if ( self::TARGET_CURRENCY === ( $row['code'] ?? '' ) ) {
				$rows[ $index ]['format'] = $format;
			}
		}

		$store->set_data( $store->get_base_currency(), $rows );
	}

	/**
	 * A row with no `decimals` key still falls back to the incoming filter
	 * value, not to 0 and not to 2.
	 *
	 * @return void
	 */
	public function test_row_without_decimals_falls_back_to_the_incoming_value(): void {
		$this->seed_target_format(
			array(
				'symbol'       => self::TARGET_SYMBOL,
				'decimal_sep'  => '.',
				'thousand_sep' => ',',
				'position'     => 'left',
			)
		);
		$this->assertNull( $this->shared_store()->own_decimals( self::TARGET_CURRENCY ), 'Fixture: the row must carry no decimals key.' );

		add_filter(
			'wc_get_price_decimals',
			static function () {
				return 3;
			},
			50
		);
		$this->set_visitor_currency( self::TARGET_CURRENCY );

		$this->assertSame( 3, wc_get_price_decimals() );
	}

	/**
	 * A `decimals => 0` row prints with 0 decimals.
	 *
	 * @return void
	 */
	public function test_row_with_zero_decimals_prints_zero(): void {
		$this->seed_target_format(
			array(
				'symbol'       => self::TARGET_SYMBOL,
				'decimals'     => 0,
				'decimal_sep'  => '.',
				'thousand_sep' => ',',
				'position'     => 'left',
			)
		);
		$this->set_visitor_currency( self::TARGET_CURRENCY );

		$this->assertSame( 0, wc_get_price_decimals() );
	}
}
