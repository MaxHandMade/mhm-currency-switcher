<?php
/**
 * Integration tests: an order placed through the Cart & Checkout Blocks
 * (Store API) must carry the same currency audit trail a classic-checkout
 * order does.
 *
 * `CartFilter` recorded `_mhmcs_currency_code`, `_mhmcs_exchange_rate` and
 * `_mhmcs_base_currency` from `woocommerce_checkout_create_order` alone. That
 * action is fired by the classic checkout and by nothing else: WooCommerce's
 * Store API creates its orders on a separate path that never reaches it. Since
 * WooCommerce 8.3 the block checkout is the default, so on a stock install the
 * audit trail was missing from the orders most shops actually take -- while
 * readme.txt told owners the rate was recorded and advised exporting orders to
 * convert them by it.
 *
 * The bug was invisible from inside the plugin: every unit test, every
 * integration test and the 1.1.2 browser pass exercised the classic path or
 * checked totals rather than meta, and all of them were right about what they
 * looked at.
 *
 * @package MhmCurrencySwitcher\Tests\Integration
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Integration;

use WC_Order;

/**
 * Class BlocksCheckoutOrderMetaTest
 */
class BlocksCheckoutOrderMetaTest extends MhmcsIntegrationTestCase {

	/**
	 * Base currency for this suite.
	 *
	 * @var string
	 */
	private const BASE = 'USD';

	/**
	 * Build a saved order and put the visitor in the configured non-base
	 * currency, which is the state a real block checkout runs in.
	 *
	 * @return WC_Order
	 */
	private function order_from_a_blocks_visitor(): WC_Order {
		// set_up() has already configured TARGET_CURRENCY at TARGET_RATE with
		// no fee and no rounding against a USD base, which is what makes the
		// rate assertions below plain multiplication.
		$this->set_visitor_currency( self::TARGET_CURRENCY );
		$this->reset_detection_service();
		$this->reset_conversion_context();

		$order = new WC_Order();
		$order->save();

		return $order;
	}

	/**
	 * Re-read the order from storage. Asserting against the in-memory object
	 * would pass even if nothing was ever persisted, which is the difference
	 * between "we called update_meta_data" and "the shop has the record".
	 *
	 * @param int $order_id Order ID.
	 * @return array<string, mixed>
	 */
	private function persisted_meta( int $order_id ): array {
		$fresh = wc_get_order( $order_id );

		return array(
			'code' => $fresh ? $fresh->get_meta( '_mhmcs_currency_code' ) : '',
			'rate' => $fresh ? $fresh->get_meta( '_mhmcs_exchange_rate' ) : '',
			'base' => $fresh ? $fresh->get_meta( '_mhmcs_base_currency' ) : '',
		);
	}

	/**
	 * The hook WooCommerce documents for attaching order meta on a Store API
	 * checkout. This is the block checkout's equivalent of the classic
	 * `woocommerce_checkout_create_order`.
	 *
	 * @return void
	 */
	public function test_store_api_meta_hook_records_the_currency_and_rate(): void {
		$order = $this->order_from_a_blocks_visitor();

		do_action( 'woocommerce_store_api_checkout_update_order_meta', $order );

		$meta = $this->persisted_meta( $order->get_id() );

		$this->assertSame(
			self::TARGET_CURRENCY,
			$meta['code'],
			'A block-checkout order carries no currency code, so the shop cannot tell what it was sold in.'
		);
		$this->assertEqualsWithDelta(
			self::TARGET_RATE,
			(float) $meta['rate'],
			0.0001,
			'A block-checkout order carries no exchange rate, so readme.txt\'s "convert them using the rate recorded on each one" is impossible.'
		);
		$this->assertSame( self::BASE, $meta['base'], 'A block-checkout order carries no base currency.' );
	}

	/**
	 * The second Store API entry point. `CheckoutOrder` -- the route that
	 * checks out an order that already exists -- fires only
	 * `woocommerce_store_api_checkout_order_processed`, never the
	 * `update_order_meta` action above. Hooking one of the two would leave
	 * that route behind: the same defect, one door along.
	 *
	 * @return void
	 */
	public function test_store_api_order_processed_hook_records_the_currency_and_rate(): void {
		$order = $this->order_from_a_blocks_visitor();
		$order->set_currency( self::TARGET_CURRENCY );
		$order->save();

		do_action( 'woocommerce_store_api_checkout_order_processed', $order );

		$meta = $this->persisted_meta( $order->get_id() );

		$this->assertSame( self::TARGET_CURRENCY, $meta['code'], 'The pay-for-existing-order Store API route records no currency code.' );
		$this->assertEqualsWithDelta( self::TARGET_RATE, (float) $meta['rate'], 0.0001, 'The pay-for-existing-order Store API route records no exchange rate.' );
		$this->assertSame( self::BASE, $meta['base'], 'The pay-for-existing-order Store API route records no base currency.' );
	}

	/**
	 * An order that already exists, being paid for through `CheckoutOrder`,
	 * keeps the currency and rate it was placed at.
	 *
	 * That route never rebuilds the order from a cart: its totals are the ones
	 * fixed when it was created. Re-stamping it with the visitor's session
	 * currency would label EUR totals as USD (and record a rate nobody was
	 * charged at) for any customer whose cookie differs from the order --
	 * a pay link opened on another device, or an order a third party created
	 * in a set currency and hands to the customer to pay (a booking's balance).
	 *
	 * @return void
	 */
	public function test_paying_an_existing_order_keeps_the_currency_it_was_placed_in(): void {
		$order = $this->order_from_a_blocks_visitor();
		$order->set_currency( self::TARGET_CURRENCY );
		$order->update_meta_data( '_mhmcs_currency_code', self::TARGET_CURRENCY );
		$order->update_meta_data( '_mhmcs_exchange_rate', 1.75 );
		$order->update_meta_data( '_mhmcs_base_currency', self::BASE );
		$order->save();

		// The customer opens the pay link in a session that is in the base currency.
		$this->clear_visitor_currency();
		$this->reset_detection_service();
		$this->reset_conversion_context();

		do_action( 'woocommerce_store_api_checkout_order_processed', $order );

		$meta = $this->persisted_meta( $order->get_id() );

		$this->assertSame( self::TARGET_CURRENCY, $meta['code'], 'Paying an existing order overwrote the currency it was placed in with the session currency.' );
		$this->assertEqualsWithDelta( 1.75, (float) $meta['rate'], 0.0001, 'Paying an existing order overwrote the rate it was placed at.' );
		$this->assertSame( self::BASE, $meta['base'] );
		$this->assertSame( self::TARGET_CURRENCY, wc_get_order( $order->get_id() )->get_currency() );
	}

	/**
	 * An existing order with no audit trail of ours (created in wp-admin, or by
	 * another plugin) is recorded in ITS OWN currency, not the session's.
	 *
	 * @return void
	 */
	public function test_paying_an_order_without_meta_records_the_orders_own_currency(): void {
		$order = $this->order_from_a_blocks_visitor();
		$order->set_currency( self::TARGET_CURRENCY );
		$order->save();

		$this->clear_visitor_currency();
		$this->reset_detection_service();
		$this->reset_conversion_context();

		do_action( 'woocommerce_store_api_checkout_order_processed', $order );

		$meta = $this->persisted_meta( $order->get_id() );

		$this->assertSame( self::TARGET_CURRENCY, $meta['code'], 'The order is in EUR but was recorded in the session currency.' );
		$this->assertEqualsWithDelta( self::TARGET_RATE, (float) $meta['rate'], 0.0001 );
		$this->assertSame( self::BASE, $meta['base'] );
	}

	/**
	 * The commonest real case: an order made in wp-admin, in the base currency,
	 * paid from a session in another currency. The base is not a row in the
	 * currency list, so get_rate() answers 0 for it; only the explicit base
	 * branch records it -- at 1, in the base -- instead of silently skipping it.
	 *
	 * @return void
	 */
	public function test_paying_a_base_currency_order_from_a_foreign_session_records_the_base(): void {
		$order = $this->order_from_a_blocks_visitor();
		$order->set_currency( self::BASE );
		$order->save();

		do_action( 'woocommerce_store_api_checkout_order_processed', $order );

		$meta = $this->persisted_meta( $order->get_id() );

		$this->assertSame( self::BASE, $meta['code'], 'A base-currency order paid from a EUR session was not recorded in the base.' );
		$this->assertEqualsWithDelta( 1.0, (float) $meta['rate'], 0.0001 );
		$this->assertSame( self::BASE, $meta['base'] );
	}

	/**
	 * An order in a currency this plugin has no rate for gets no record at all,
	 * rather than a rate of 0 that every later reconstruction would divide by.
	 *
	 * @return void
	 */
	public function test_paying_an_order_in_an_unconfigured_currency_records_nothing(): void {
		$order = $this->order_from_a_blocks_visitor();
		$order->set_currency( 'JPY' );
		$order->save();

		do_action( 'woocommerce_store_api_checkout_order_processed', $order );

		$meta = $this->persisted_meta( $order->get_id() );

		$this->assertSame( '', $meta['code'], 'An order in a currency with no configured rate was stamped anyway.' );
		$this->assertSame( '', $meta['rate'] );
		$this->assertSame( '', $meta['base'] );
	}

	/**
	 * A row whose raw rate is 0 but whose fixed fee is 2 answers get_rate() = 2,
	 * yet Converter::has_usable_rate() says no: the storefront will not sell in
	 * it. The pay-existing-order record asks that same gate, so it writes
	 * nothing instead of stamping a rate that is only the fee.
	 *
	 * @return void
	 */
	public function test_paying_an_order_in_a_currency_with_only_a_fee_records_nothing(): void {
		$this->configure_currency(
			array(
				'code'     => 'SEK',
				'enabled'  => true,
				'rate'     => array(
					'type'  => 'manual',
					'value' => 0,
				),
				'fee'      => array(
					'type'  => 'fixed',
					'value' => 2,
				),
				'rounding' => array(
					'type'     => 'disabled',
					'value'    => 0,
					'subtract' => 0,
				),
				'format'   => array(
					'symbol'       => 'kr',
					'decimals'     => 2,
					'decimal_sep'  => '.',
					'thousand_sep' => ',',
					'position'     => 'left',
				),
			)
		);

		$order = $this->order_from_a_blocks_visitor();
		$order->set_currency( 'SEK' );
		$order->save();

		do_action( 'woocommerce_store_api_checkout_order_processed', $order );

		$meta = $this->persisted_meta( $order->get_id() );

		$this->assertSame( '', $meta['code'], 'An order in a currency the storefront cannot sell in was stamped anyway.' );
		$this->assertSame( '', $meta['rate'], 'A fee-only "rate" was recorded as if it were an exchange rate.' );
		$this->assertSame( '', $meta['base'] );
	}

	/**
	 * The record asks only the RATE half of the storefront's gate, not whether
	 * the currency is enabled: the order is already in that currency, and a
	 * currency switched off after the order was placed still has a true rate.
	 * Recording it keeps the order's audit trail; refusing would leave an order
	 * in a known currency with no record at all.
	 *
	 * @return void
	 */
	public function test_paying_an_order_in_a_disabled_currency_with_a_rate_records_it(): void {
		$this->configure_currency(
			array(
				'code'     => 'SEK',
				'enabled'  => false,
				'rate'     => array(
					'type'  => 'manual',
					'value' => 10.5,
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
					'symbol'       => 'kr',
					'decimals'     => 2,
					'decimal_sep'  => '.',
					'thousand_sep' => ',',
					'position'     => 'left',
				),
			)
		);

		$order = $this->order_from_a_blocks_visitor();
		$order->set_currency( 'SEK' );
		$order->save();

		do_action( 'woocommerce_store_api_checkout_order_processed', $order );

		$meta = $this->persisted_meta( $order->get_id() );

		$this->assertSame( 'SEK', $meta['code'], 'An order in a disabled currency that still has a rate was left without a record.' );
		$this->assertEqualsWithDelta( 10.5, (float) $meta['rate'], 0.0001 );
		$this->assertSame( self::BASE, $meta['base'] );
	}

	/**
	 * Lock on the other half of the rule: the Checkout route's draft order is
	 * REUSED across attempts and rebuilt from the cart each time, so on
	 * `update_order_meta` an existing record must NOT win. A visitor who
	 * switches currency between two attempts is charged in the new one; the
	 * record has to follow.
	 *
	 * @return void
	 */
	public function test_a_reused_draft_order_follows_the_cart_currency(): void {
		$order = $this->order_from_a_blocks_visitor();

		do_action( 'woocommerce_store_api_checkout_update_order_meta', $order );
		$this->assertSame( self::TARGET_CURRENCY, $this->persisted_meta( $order->get_id() )['code'] );

		$this->clear_visitor_currency();
		$this->reset_detection_service();
		$this->reset_conversion_context();

		$order = wc_get_order( $order->get_id() );
		do_action( 'woocommerce_store_api_checkout_update_order_meta', $order );
		do_action( 'woocommerce_store_api_checkout_order_processed', $order );

		$meta = $this->persisted_meta( $order->get_id() );

		$this->assertSame( self::BASE, $meta['code'], 'The reused draft kept the previous attempt\'s currency.' );
		$this->assertEqualsWithDelta( 1.0, (float) $meta['rate'], 0.0001 );
	}

	/**
	 * The reverse gate, and the only test here that could have caught the
	 * original defect.
	 *
	 * The two tests above fire hook names this plugin chose. If those names
	 * were wrong, both would still pass -- they would be asserting that our
	 * own wiring works, against a hook WooCommerce never fires. That is
	 * exactly the shape of the bug: `woocommerce_checkout_create_order` is a
	 * real, correct, well-known action, and the plugin called it faithfully.
	 * It simply is not the one the block checkout uses.
	 *
	 * So this test asks WooCommerce instead of asking ourselves: every Store
	 * API action we depend on must actually be fired by the installed
	 * WooCommerce's own source, and the classic action must be absent from it
	 * -- which is why hooking the classic action alone was never enough.
	 *
	 * @return void
	 */
	public function test_the_store_api_hooks_we_depend_on_are_really_fired_by_woocommerce(): void {
		$store_api_dir = WC_ABSPATH . 'src/StoreApi';

		$this->assertDirectoryExists(
			$store_api_dir,
			'WooCommerce has no src/StoreApi directory; this gate cannot see what it claims to check.'
		);

		$source = '';

		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $store_api_dir ) );

		foreach ( $files as $file ) {
			if ( $file->isFile() && 'php' === $file->getExtension() ) {
				$source .= (string) file_get_contents( $file->getPathname() );
			}
		}

		$this->assertNotSame( '', $source, 'Read no PHP source from WooCommerce\'s Store API; the gate would pass on an empty string.' );

		$handlers = array(
			'woocommerce_store_api_checkout_update_order_meta' => 'save_order_meta_from_store_api',
			'woocommerce_store_api_checkout_order_processed'   => 'record_order_meta_if_missing',
		);

		foreach ( $handlers as $hook => $method ) {
			$this->assertStringContainsString(
				"do_action( '" . $hook . "'",
				$source,
				sprintf( 'This plugin records block-checkout order meta on "%s", but the installed WooCommerce never fires it.', $hook )
			);

			$this->assertTrue(
				$this->plugin_listens_on( $hook, $method ),
				sprintf( 'WooCommerce fires "%s" but this plugin is not listening on it.', $hook )
			);
		}

		$this->assertStringNotContainsString(
			"do_action( 'woocommerce_checkout_create_order'",
			$source,
			'WooCommerce\'s Store API now fires the classic order-creation action too. If that is genuinely the case, re-read this file before deleting the block-specific hooks — do not assume they became redundant.'
		);
	}

	/**
	 * Whether a CartFilter belonging to the booted plugin is listening on the
	 * given hook.
	 *
	 * Deliberately not written as `has_action( $hook, [ $instance, $method ] )`
	 * where `$instance` was itself found by reading that same hook: that phrases
	 * the question as "is the thing on this hook on this hook", which is true
	 * whatever the hook is called. The class is the fixed point here, not the
	 * hook.
	 *
	 * @param string $hook   Action name.
	 * @param string $method CartFilter method expected on it.
	 * @return bool
	 */
	private function plugin_listens_on( string $hook, string $method ): bool {
		$registered = $GLOBALS['wp_filter'][ $hook ] ?? null;

		if ( ! $registered ) {
			return false;
		}

		foreach ( $registered->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'] ?? null;

				if ( is_array( $function )
					&& $function[0] instanceof \MhmCurrencySwitcher\Integration\WooCommerce\CartFilter
					&& $method === $function[1]
				) {
					return true;
				}
			}
		}

		return false;
	}
}
