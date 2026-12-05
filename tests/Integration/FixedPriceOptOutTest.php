<?php
/**
 * Integration tests: the `mhmcs_use_fixed_price` filter lets another plugin
 * opt a product out of its per-currency fixed price, so the product falls
 * back to automatic conversion.
 *
 * Exists for plugins that write the base price onto a line themselves and
 * rely on the switcher to convert it once (a booking product whose price is
 * set per booking, for instance). For such a product a fixed price would
 * replace every booking's amount with one number. The plugin keeps no list
 * of such products: the default answer is "use it", and whoever owns the
 * product says otherwise.
 *
 * @package MhmCurrencySwitcher\Tests\Integration
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Integration;

use MhmCurrencySwitcher\Integration\WooCommerce\ProductPricing;

/**
 * Class FixedPriceOptOutTest
 */
class FixedPriceOptOutTest extends MhmcsIntegrationTestCase {

	/**
	 * Remove any opt-out a test registered.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_all_filters( 'mhmcs_use_fixed_price' );
		parent::tear_down();
	}

	/**
	 * Give a product a fixed price in the target currency.
	 *
	 * @param int    $product_id Product or variation ID.
	 * @param string $price      Fixed price.
	 * @return void
	 */
	private function set_fixed_price( int $product_id, string $price ): void {
		update_post_meta(
			$product_id,
			ProductPricing::META_KEY,
			(string) wp_json_encode( array( self::TARGET_CURRENCY => $price ) )
		);
	}

	/**
	 * Opt exactly one product ID out.
	 *
	 * @param int $opted_out_id Product or variation ID to opt out.
	 * @return void
	 */
	private function opt_out( int $opted_out_id ): void {
		add_filter(
			'mhmcs_use_fixed_price',
			static function ( $use, $product_id ) use ( $opted_out_id ) {
				return (int) $product_id === $opted_out_id ? false : $use;
			},
			10,
			2
		);
	}

	/**
	 * An opted-out product is converted from its base price, not priced at
	 * its fixed price.
	 *
	 * @return void
	 */
	public function test_an_opted_out_product_is_converted_instead_of_fixed(): void {
		$product = $this->create_simple_product( 100.0 );
		$this->set_fixed_price( $product->get_id(), '149.99' );
		$this->opt_out( $product->get_id() );

		$this->set_visitor_currency( self::TARGET_CURRENCY );

		$product = wc_get_product( $product->get_id() );

		$this->assertEqualsWithDelta( 200.0, (float) $product->get_price(), 0.001, 'An opted-out product kept its fixed price.' );
		$this->assertStringContainsString( '200.00', $product->get_price_html() );
		$this->assertStringNotContainsString( '149.99', $product->get_price_html() );
	}

	/**
	 * The reason the filter exists: a plugin writes a per-line base price onto
	 * the product object (`set_price()`, as in `woocommerce_before_calculate_totals`)
	 * and needs that amount converted once. With a fixed price and no opt-out,
	 * every such line collapses to the fixed price.
	 *
	 * @return void
	 */
	public function test_a_line_price_set_by_another_plugin_is_converted_once_when_opted_out(): void {
		$product = $this->create_simple_product( 100.0 );
		$this->set_fixed_price( $product->get_id(), '149.99' );

		$this->set_visitor_currency( self::TARGET_CURRENCY );

		$line = wc_get_product( $product->get_id() );
		$line->set_price( '123' );
		$this->assertEqualsWithDelta( 149.99, (float) $line->get_price(), 0.001, 'Fixture: without an opt-out the fixed price wins over the line price.' );

		$this->opt_out( $product->get_id() );

		$line = wc_get_product( $product->get_id() );
		$line->set_price( '123' );
		$this->assertEqualsWithDelta( 246.0, (float) $line->get_price(), 0.001, 'The line price was not converted (123 * 2.0) once the product opted out.' );
		$this->assertEqualsWithDelta( 246.0, (float) $line->get_price(), 0.001, 'Reading the price again converted it a second time.' );
	}

	/**
	 * Only a strict false opts out: a callback that forgets to return must not
	 * switch off every fixed price in the shop.
	 *
	 * @return void
	 */
	public function test_a_callback_that_returns_nothing_keeps_the_fixed_price(): void {
		$product = $this->create_simple_product( 100.0 );
		$this->set_fixed_price( $product->get_id(), '149.99' );

		add_filter(
			'mhmcs_use_fixed_price',
			static function () {
				// Deliberately returns nothing.
			}
		);

		$this->assertEqualsWithDelta( 149.99, (float) ProductPricing::get_fixed_price( $product->get_id(), self::TARGET_CURRENCY ), 0.001 );
	}

	/**
	 * Opting one product out leaves every other product's fixed price alone.
	 *
	 * @return void
	 */
	public function test_opting_one_product_out_leaves_the_others_fixed(): void {
		$product = $this->create_simple_product( 100.0 );
		$other   = $this->create_simple_product( 100.0 );
		$this->set_fixed_price( $product->get_id(), '149.99' );
		$this->opt_out( $other->get_id() );

		$this->set_visitor_currency( self::TARGET_CURRENCY );

		$product = wc_get_product( $product->get_id() );

		$this->assertEqualsWithDelta( 149.99, (float) $product->get_price(), 0.001, 'Opting out another product removed this one\'s fixed price.' );
	}

	/**
	 * A variation is asked about by its own ID, as its fixed price is stored.
	 *
	 * @return void
	 */
	public function test_an_opted_out_variation_is_converted_instead_of_fixed(): void {
		$built        = $this->create_variable_product( array( 75.0 ) );
		$variation_id = $built['variations'][0]->get_id();
		$this->set_fixed_price( $variation_id, '99.00' );
		$this->opt_out( $variation_id );

		$this->set_visitor_currency( self::TARGET_CURRENCY );

		$variation = wc_get_product( $variation_id );

		$this->assertEqualsWithDelta( 150.0, (float) $variation->get_price(), 0.001, 'An opted-out variation kept its fixed price.' );
	}

	/**
	 * The REST API filter and the product widget read fixed prices through
	 * ProductPricing::get_fixed_price(), so the opt-out has to hold there for
	 * them to agree with the storefront.
	 *
	 * @return void
	 */
	public function test_the_shared_lookup_honours_the_opt_out(): void {
		$product = $this->create_simple_product( 100.0 );
		$this->set_fixed_price( $product->get_id(), '149.99' );

		$this->assertEqualsWithDelta( 149.99, (float) ProductPricing::get_fixed_price( $product->get_id(), self::TARGET_CURRENCY ), 0.001 );

		$this->opt_out( $product->get_id() );

		$this->assertNull( ProductPricing::get_fixed_price( $product->get_id(), self::TARGET_CURRENCY ) );
	}

	/**
	 * The filter is told which product, which currency and which fixed price
	 * it is deciding about.
	 *
	 * @return void
	 */
	public function test_the_filter_receives_the_product_currency_and_price(): void {
		$product = $this->create_simple_product( 100.0 );
		$this->set_fixed_price( $product->get_id(), '149.99' );

		$seen = array();
		add_filter(
			'mhmcs_use_fixed_price',
			static function ( $use, $product_id, $currency, $price ) use ( &$seen ) {
				$seen = array( $use, $product_id, $currency, $price );
				return $use;
			},
			10,
			4
		);

		ProductPricing::get_fixed_price( $product->get_id(), self::TARGET_CURRENCY );

		$this->assertSame( array( true, $product->get_id(), self::TARGET_CURRENCY, 149.99 ), $seen );
	}
}
