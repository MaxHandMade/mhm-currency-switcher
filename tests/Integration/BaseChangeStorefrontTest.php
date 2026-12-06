<?php
/**
 * Integration tests: a currency whose rate was taken against another base is
 * not offered, not converted, not sold in, anywhere on the storefront.
 *
 * Each surface is asserted on its own, against an absolute expectation. The
 * rule lives in Converter::has_usable_rate(); these tests prove every surface
 * actually asks it (base-change protection, spec §3).
 *
 * @package MhmCurrencySwitcher\Tests\Integration
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Integration;

use MhmCurrencySwitcher\Api\ConversionUnavailable;
use MhmCurrencySwitcher\Core\CurrencyStore;
use MhmCurrencySwitcher\Plugin;
use WP_REST_Request;

/**
 * Class BaseChangeStorefrontTest
 */
class BaseChangeStorefrontTest extends MhmcsIntegrationTestCase {

	/**
	 * A base other than the shop's (USD), so a row stamped with it is stale.
	 *
	 * @var string
	 */
	private const OLD_BASE = 'TRY';

	/**
	 * Re-configure TARGET_CURRENCY with a rate stamped for another base.
	 *
	 * @param string $stamp The base the rate claims to be taken against.
	 * @return void
	 */
	private function stamp_target_currency( string $stamp ): void {
		$this->configure_currency(
			array(
				'code'     => self::TARGET_CURRENCY,
				'enabled'  => true,
				'rate'     => array(
					'type'  => 'manual',
					'value' => self::TARGET_RATE,
				),
				'fee'      => array(
					'type'  => 'none',
					'value' => 0,
				),
				'rounding' => array(
					'type'     => 'disabled',
					'value'    => 0,
					'subtract' => 0,
				),
				'format'   => array(
					'symbol'       => self::TARGET_SYMBOL,
					'decimals'     => 2,
					'decimal_sep'  => '.',
					'thousand_sep' => ',',
					'position'     => 'left',
				),
			)
		);

		/*
		 * The panel save cannot set a stamp: `rate.base` is server-owned and
		 * the sanitiser drops a client value. Written into storage directly,
		 * the way a rate taken before a base change sits there.
		 */
		$data = json_decode( (string) get_option( CurrencyStore::OPTION_KEY ), true );
		foreach ( $data['currencies'] as $key => $row ) {
			if ( self::TARGET_CURRENCY === $row['code'] ) {
				$data['currencies'][ $key ]['rate']['base'] = $stamp;
			}
		}
		update_option( CurrencyStore::OPTION_KEY, (string) wp_json_encode( $data ) );
		Plugin::currency_store()->load();

		$this->reset_detection_service();
		$this->reset_conversion_context();
	}

	/**
	 * Leave no cart or cookie behind.
	 *
	 * @return void
	 */
	public function tear_down() {
		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart();
		}

		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( 'mhmcs_totals_currency', null );
		}

		$this->clear_visitor_currency();
		unset( $GLOBALS['wp_actions']['wp'], $_GET['rest_route'] );

		parent::tear_down();
	}

	/**
	 * Control: with a matching stamp the same fixture IS sellable, so every
	 * negative below is the stamp's doing and not a broken fixture.
	 *
	 * @return void
	 */
	public function test_control_a_matching_stamp_is_sellable(): void {
		$this->stamp_target_currency( 'USD' );

		$this->assertTrue( mhmcs_can_convert( self::TARGET_CURRENCY ) );
		$this->assertEqualsWithDelta( 20.0, mhmcs_convert( 10.0, self::TARGET_CURRENCY ), 0.0001 );
	}

	/**
	 * The currency is gone from the switcher and the /convert endpoint prices
	 * in the base.
	 *
	 * @return void
	 */
	public function test_stale_currency_absent_from_switcher_and_convert_endpoint(): void {
		$this->stamp_target_currency( self::OLD_BASE );

		$html = do_shortcode( '[mhmcs_currency_switcher]' );
		$this->assertStringContainsString( 'mhmcs-switcher', $html, 'Guard: the switcher rendered.' );
		$this->assertStringNotContainsString( 'data-currency="' . self::TARGET_CURRENCY . '"', $html, 'A stale currency was offered in the switcher.' );
		$this->assertStringNotContainsString( 'value="' . self::TARGET_CURRENCY . '"', $html );

		$product = $this->create_simple_product( 100.0 );

		wp_set_current_user( 0 );
		$_GET['rest_route'] = '/mhmcs/v1/convert';

		$request = new WP_REST_Request( 'POST', '/mhmcs/v1/convert' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			(string) wp_json_encode(
				array(
					'currency'    => self::TARGET_CURRENCY,
					'product_ids' => array( $product->get_id() ),
				)
			)
		);

		$data = rest_do_request( $request )->get_data();

		$this->assertSame( 'USD', $data['currency'], 'The endpoint priced in a stale currency.' );
		$this->assertStringContainsString( '100.00', $data['prices'][ $product->get_id() ] );
		$this->assertStringNotContainsString( self::TARGET_SYMBOL, $data['prices'][ $product->get_id() ] );
	}

	/**
	 * The public API refuses with its own reason.
	 *
	 * @return void
	 */
	public function test_api_throws_stale_base(): void {
		$this->stamp_target_currency( self::OLD_BASE );

		$this->assertFalse( mhmcs_can_convert( self::TARGET_CURRENCY ) );

		try {
			mhmcs_convert( 10.0, self::TARGET_CURRENCY );
			$this->fail( 'mhmcs_convert() converted with a stale rate.' );
		} catch ( ConversionUnavailable $e ) {
			$this->assertSame( 'stale_base', $e->get_reason() );
			$this->assertSame( ConversionUnavailable::STALE_BASE, $e->get_reason() );
		}

		try {
			mhmcs_get_rate( self::TARGET_CURRENCY );
			$this->fail( 'mhmcs_get_rate() returned a stale rate.' );
		} catch ( ConversionUnavailable $e ) {
			$this->assertSame( 'stale_base', $e->get_reason() );
		}
	}

	/**
	 * A visitor whose cookie still names the stale currency falls back to the
	 * base, and the cart is priced in the base (Review Focus 2).
	 *
	 * @return void
	 */
	public function test_cookie_in_stale_currency_falls_back_to_base_cart(): void {
		$product = $this->create_simple_product( 40.0 );

		// Control: while fresh, the cookie currency really does convert.
		$this->stamp_target_currency( 'USD' );
		$this->set_visitor_currency( self::TARGET_CURRENCY );
		WC()->cart->add_to_cart( $product->get_id(), 1 );
		WC()->cart->calculate_totals();
		$this->assertSame( 80.0, (float) WC()->cart->get_subtotal(), 'Control: 40 at rate 2.0.' );

		// The base changes under the visitor; the cookie is unchanged.
		$this->stamp_target_currency( self::OLD_BASE );
		$this->set_visitor_currency( self::TARGET_CURRENCY );

		$detection = $this->shared_detection_service();
		$this->assertNotNull( $detection );
		$this->assertSame( 'USD', $detection->get_current_currency(), 'Detection kept a stale currency from the cookie.' );

		do_action( 'woocommerce_cart_loaded_from_session', WC()->cart );

		$this->assertSame( 40.0, (float) WC()->cart->get_subtotal(), 'The cart stayed in the stale currency instead of falling back to the base.' );
	}

	/**
	 * Paying an existing order placed in a stale currency records nothing: a
	 * rate taken against another base would be written as the truth.
	 *
	 * @return void
	 */
	public function test_pay_existing_order_in_stale_currency_writes_no_record(): void {
		$this->stamp_target_currency( self::OLD_BASE );

		$order = new \WC_Order();
		$order->set_currency( self::TARGET_CURRENCY );
		$order->save();

		do_action( 'woocommerce_store_api_checkout_order_processed', $order );

		$fresh = wc_get_order( $order->get_id() );
		$this->assertNotFalse( $fresh );
		$this->assertSame( '', (string) $fresh->get_meta( '_mhmcs_currency_code' ), 'A stale rate was recorded as the order\'s currency.' );
		$this->assertSame( '', (string) $fresh->get_meta( '_mhmcs_exchange_rate' ) );
		$this->assertSame( '', (string) $fresh->get_meta( '_mhmcs_base_currency' ) );
	}
}
