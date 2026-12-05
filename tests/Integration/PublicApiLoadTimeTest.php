<?php
/**
 * Integration tests: when the public API exists, and which store it reads
 * (spec §8 T6, §5.1; review items B4, B5, N2).
 *
 * - The API is defined by the plugin's plugins_loaded callback and works
 *   before `init` (a probe in tests/bootstrap-integration.php records it).
 * - The API reads the SAME CurrencyStore as the storefront: a rate sync run
 *   mid-request through the production cron path is seen by the cart line
 *   and the API together. The test never touches the store directly; the
 *   only input is the rate provider's HTTP response.
 *
 * @package MhmCurrencySwitcher\Tests\Integration
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Integration;

use MhmCurrencySwitcher\Core\CurrencyStore;
use MhmCurrencySwitcher\Core\RateProvider;

/**
 * Class PublicApiLoadTimeTest
 */
class PublicApiLoadTimeTest extends MhmcsIntegrationTestCase {

	/**
	 * Host of RateProvider's primary source (fetch_from_exchangerate_api()).
	 *
	 * @var string
	 */
	private const PROVIDER_HOST = 'api.exchangerate-api.com';

	/**
	 * URLs the provider stub answered, in order.
	 *
	 * @var array<int, string>
	 */
	private $provider_calls = array();

	/**
	 * Registered callbacks to remove in tear_down(), as hook => callback.
	 *
	 * @var array<int, array{0: string, 1: callable}>
	 */
	private $registered = array();

	/**
	 * Start with an empty cart.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		WC()->cart->empty_cart();
	}

	/**
	 * Remove every callback this test added and empty the cart.
	 *
	 * @return void
	 */
	public function tear_down() {
		foreach ( $this->registered as $hook ) {
			remove_filter( $hook[0], $hook[1], 10 );
		}
		$this->registered     = array();
		$this->provider_calls = array();

		WC()->cart->empty_cart();

		parent::tear_down();
	}

	/**
	 * Register a filter/action and remember it for tear_down().
	 *
	 * @param string   $hook          Hook name.
	 * @param callable $callback      Callback.
	 * @param int      $accepted_args Accepted arguments.
	 * @return void
	 */
	private function hook( string $hook, callable $callback, int $accepted_args = 1 ): void {
		add_filter( $hook, $callback, 10, $accepted_args );
		$this->registered[] = array( $hook, $callback );
	}

	/**
	 * EUR on an AUTOMATIC rate of 2 — the cron sync skips manual rows.
	 *
	 * @return void
	 */
	private function configure_auto_eur(): void {
		$this->configure_currency(
			array(
				'code'     => 'EUR',
				'enabled'  => true,
				'rate'     => array(
					'type'  => 'auto',
					'value' => 2.0,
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
	}

	/**
	 * Make the rate provider answer EUR = 3, in its own response shape
	 * (`{"rates": {...}}`, RateProvider::parse_exchangerate_response()).
	 * Only the provider's host is intercepted.
	 *
	 * @return void
	 */
	private function stub_provider_eur_3(): void {
		$this->hook(
			'pre_http_request',
			function ( $preempt, $args, $url ) {
				if ( self::PROVIDER_HOST !== wp_parse_url( (string) $url, PHP_URL_HOST ) ) {
					return $preempt;
				}

				$this->provider_calls[] = (string) $url;

				return array(
					'headers'  => array(),
					'body'     => (string) wp_json_encode(
						array(
							'base'  => 'USD',
							'rates' => array(
								'USD' => 1,
								'EUR' => 3,
							),
						)
					),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			3
		);
	}

	/**
	 * Build a one-line cart whose line product carries a float base price,
	 * as a consumer does (PublicApiLineParityTest), and return get_price().
	 *
	 * @param float $base Base price written onto the line product.
	 * @return float The storefront line price.
	 */
	private function cart_line_price( float $base ): float {
		$product = $this->create_simple_product( 100.0 );

		$this->hook(
			'woocommerce_before_calculate_totals',
			static function ( $cart ) use ( $base ): void {
				foreach ( $cart->get_cart() as $item ) {
					$item['data']->set_price( $base );
				}
			}
		);

		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product->get_id(), 1 );
		WC()->cart->calculate_totals();

		$items = WC()->cart->get_cart();
		$item  = reset( $items );
		$this->assertNotFalse( $item, 'The product must be in the cart.' );

		return (float) $item['data']->get_price();
	}

	/**
	 * Run the production cron sync and prove the provider stub answered it.
	 *
	 * @return void
	 */
	private function run_cron_sync(): void {
		do_action( RateProvider::CRON_HOOK );

		$this->assertCount( 1, $this->provider_calls, 'Fixture: the sync must have asked the stubbed provider exactly once.' );
		$this->assertStringContainsString( '/latest/USD', $this->provider_calls[0], 'Fixture: the sync must fetch against the USD base.' );
	}

	/**
	 * T6 (behavioural): the API exists at plugins_loaded:11 and converts
	 * before `init` has fired. Asking about an unlisted code (ZZZ) forces the
	 * currency list to load and answers false.
	 *
	 * @return void
	 */
	public function test_api_works_before_init(): void {
		$this->assertArrayHasKey( 'mhmcs_probe_early', $GLOBALS, 'The plugins_loaded:11 probe in bootstrap-integration.php did not run.' );
		$this->assertSame( array( true, 0, 10.0, false ), $GLOBALS['mhmcs_probe_early'] );
	}

	/**
	 * T6 / N2: a rate sync in the middle of the request, through the
	 * production cron path, is seen by the cart line and the API together.
	 *
	 * @return void
	 */
	public function test_line_and_api_see_a_mid_request_rate_sync_together(): void {
		$this->configure_auto_eur();
		$this->set_visitor_currency( 'EUR' );
		$this->reset_detection_service();

		// Before the sync: both on the configured rate. The API is called
		// first, so an API that kept a store of its own would already hold
		// the old rate when the sync runs.
		$this->assertSame( 20.0, mhmcs_convert( 10.0, 'EUR' ), 'Before the sync.' );

		$this->stub_provider_eur_3();
		$this->run_cron_sync();

		$this->assertSame( 30.0, $this->cart_line_price( 10.0 ), 'The cart line after the sync.' );
		$this->assertSame( 30.0, mhmcs_convert( 10.0, 'EUR' ), 'The API after the sync.' );
	}

	/**
	 * T6 / N2, the half where a separate store is visible even if it reads
	 * the option on every call: the sync applies the new rate to the shared
	 * store, and then the save fails (RateProvider::commit_sync() returns
	 * false). For the rest of the request the storefront prices at the
	 * applied rate while the database still holds the old one. The API must
	 * agree with the line, not with the database.
	 *
	 * @return void
	 */
	public function test_api_follows_the_line_when_the_sync_cannot_save(): void {
		$this->configure_auto_eur();
		$this->set_visitor_currency( 'EUR' );
		$this->reset_detection_service();

		$this->assertSame( 20.0, mhmcs_convert( 10.0, 'EUR' ), 'Before the sync.' );

		// The write is refused: update_option() sees an unchanged value.
		$this->hook(
			'pre_update_option_' . CurrencyStore::OPTION_KEY,
			static function ( $value, $old_value ) {
				unset( $value );
				return $old_value;
			},
			2
		);

		$this->stub_provider_eur_3();
		$this->run_cron_sync();

		$stored = json_decode( (string) get_option( CurrencyStore::OPTION_KEY ), true );
		$this->assertSame( 2.0, (float) $stored['currencies'][0]['rate']['value'], 'Fixture: the database must still hold the old rate.' );

		$this->assertSame( 30.0, $this->cart_line_price( 10.0 ), 'The cart line after the unsaved sync.' );
		$this->assertSame( 30.0, mhmcs_convert( 10.0, 'EUR' ), 'The API after the unsaved sync.' );
	}
}
