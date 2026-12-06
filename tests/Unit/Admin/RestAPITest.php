<?php
/**
 * Unit tests for Admin\RestAPI.
 *
 * @package MhmCurrencySwitcher\Tests\Unit\Admin
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Unit\Admin;

use MhmCurrencySwitcher\Admin\RestAPI;
use MhmCurrencySwitcher\Core\Converter;
use MhmCurrencySwitcher\Core\CurrencyStore;
use MhmCurrencySwitcher\Core\RateProvider;
use MhmCurrencySwitcher\Core\SettingsStore;
use PHPUnit\Framework\TestCase;

/**
 * Class RestAPITest
 *
 * Directly calls RestAPI methods without the REST framework.
 *
 * @covers \MhmCurrencySwitcher\Admin\RestAPI
 */
class RestAPITest extends TestCase {

	/**
	 * Helper: build a single currency config array.
	 *
	 * @param string $code    ISO 4217 code.
	 * @param float  $rate    Exchange rate value.
	 * @param bool   $enabled Whether the currency is enabled.
	 * @return array<string, mixed>
	 */
	private function make_currency( string $code, float $rate = 1.0, bool $enabled = true ): array {
		return array(
			'code'       => $code,
			'enabled'    => $enabled,
			'sort_order' => 0,
			'rate'       => array(
				'type'  => 'auto',
				'value' => $rate,
			),
			'fee'        => array(
				'type'  => 'fixed',
				'value' => 0,
			),
			'rounding'   => array(
				'type'     => 'disabled',
				'value'    => 0,
				'subtract' => 0,
			),
			'format'     => array(
				'symbol'       => $code,
				'position'     => 'left',
				'thousand_sep' => ',',
				'decimal_sep'  => '.',
				'decimals'     => 2,
			),
		);
	}

	/**
	 * Helper: create a RestAPI instance with the given currencies.
	 *
	 * @param array<int, array<string, mixed>> $currencies Currency configs.
	 * @param string                           $base       Base currency code.
	 * @return RestAPI
	 */
	private function create_api( array $currencies = array(), string $base = 'USD' ): RestAPI {
		$store = new CurrencyStore();
		$store->set_data( $base, $currencies );

		$converter     = new Converter( $store );
		$rate_provider = new RateProvider();

		return new RestAPI( $store, $converter, $rate_provider );
	}

	/**
	 * Start every test from an empty option store and a request that has
	 * not fired `wp` yet.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['__mhmcs_test_options']     = array();
		$GLOBALS['__mhmcs_test_did_actions'] = array();
	}

	/**
	 * Leave no options or fired actions behind for neighbouring tests.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['__mhmcs_test_options']     = array();
		$GLOBALS['__mhmcs_test_did_actions'] = array();

		// The cron globals are shared state now that the stubs record into
		// them: a test that arms an event would otherwise hand it to the next.
		$GLOBALS['__mhmcs_test_cron']            = array();
		$GLOBALS['__mhmcs_test_cron_recurrence'] = array();

		unset(
			$GLOBALS['__mhmcs_test_logged_in'],
			$GLOBALS['__mhmcs_test_is_admin'],
			// Failure injection and the queued HTTP response are per-test by
			// nature: left standing they make the NEXT test fail for a reason
			// that has nothing to do with what it measures.
			$GLOBALS['__mhmcs_test_option_write_fails'],
			$GLOBALS['__mhmcs_test_http_get_response']
		);

		parent::tearDown();
	}

	/**
	 * The panel is told WHEN the next automatic sync is due, not only how it recurs.
	 *
	 * The interval control says "Twice daily" and stops there, which leaves the
	 * shop owner with no way to know whether that means 02:00 or 14:00, or
	 * whether anything is scheduled at all. `wp_next_scheduled()` holds the
	 * answer and nothing carried it to the panel.
	 *
	 * Formatting happens HERE, not in JavaScript: wp_next_scheduled() answers in
	 * UTC, and the site's timezone and date format are WordPress options. A
	 * browser rendering that timestamp would silently show the visitor's zone
	 * instead of the shop's.
	 *
	 * @return void
	 */
	public function test_get_currencies_reports_the_next_scheduled_sync(): void {
		$GLOBALS['__mhmcs_test_cron']['mhmcs_update_rates'] = 1787000000;

		$api  = $this->create_api( array( $this->make_currency( 'EUR', 0.85 ) ) );
		$data = $api->get_currencies()->get_data();

		$this->assertArrayHasKey( 'next_sync', $data, 'The panel has no other source for this.' );
		$this->assertIsArray( $data['next_sync'], 'Mirrors last_sync: an object, so it can carry both forms.' );
		$this->assertSame(
			1787000000,
			$data['next_sync']['time'],
			'The raw UTC timestamp travels too — the panel renders a relative age from it.'
		);
		$this->assertStringContainsString(
			'wpdate(',
			$data['next_sync']['formatted'],
			'The absolute form must come from wp_date(), which is what applies the SITE timezone. '
				. 'date() would format in PHP\'s zone and this assertion is what stops that.'
		);
	}

	/**
	 * No schedule means no promise.
	 *
	 * `wp_next_scheduled()` answers `false`, not 0, when nothing is scheduled —
	 * which is the state of every install whose update interval is "manual".
	 * Sending 0 through would render as 1 January 1970 in the panel.
	 *
	 * @return void
	 */
	public function test_get_currencies_reports_null_when_nothing_is_scheduled(): void {
		unset( $GLOBALS['__mhmcs_test_cron']['mhmcs_update_rates'] );

		$api  = $this->create_api( array( $this->make_currency( 'EUR', 0.85 ) ) );
		$data = $api->get_currencies()->get_data();

		$this->assertArrayHasKey( 'next_sync', $data );
		$this->assertNull(
			$data['next_sync'],
			'Null, matching how last_sync reports absence, so the panel renders one "nothing here" state.'
		);
	}

	/**
	 * Test that get_currencies returns a proper structure.
	 *
	 * @return void
	 */
	public function test_get_currencies_returns_array(): void {
		$api = $this->create_api(
			array(
				$this->make_currency( 'EUR', 0.85 ),
				$this->make_currency( 'GBP', 0.73 ),
			)
		);

		$response = $api->get_currencies();
		$data     = $response->get_data();

		$this->assertIsArray( $data );
		$this->assertArrayHasKey( 'base_currency', $data );
		$this->assertArrayHasKey( 'currencies', $data );
		$this->assertSame( 'USD', $data['base_currency'] );
		$this->assertCount( 2, $data['currencies'] );
	}

	/**
	 * Test that sync_rates returns a structured response.
	 *
	 * Since RateProvider is final and Doctrine Instantiator requires PHP 8.3+
	 * for createMock, we test the failure path (no HTTP available in unit tests).
	 * The rate provider returns empty when no API is reachable, triggering
	 * the error response — this verifies the method runs end-to-end.
	 *
	 * @return void
	 */
	public function test_sync_rates_calls_provider(): void {
		$store = new CurrencyStore();
		$store->set_data(
			'USD',
			array(
				$this->make_currency( 'EUR', 0.85 ),
			)
		);

		$converter     = new Converter( $store );
		$rate_provider = new RateProvider();

		$api      = new RestAPI( $store, $converter, $rate_provider );
		$response = $api->sync_rates();
		$data     = $response->get_data();

		// In unit test context (no HTTP), fetch_rates returns empty,
		// so sync_rates returns a 500 error response.
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( 'message', $data );
	}

	/**
	 * Test that save_currencies() sanitizes a malicious format.symbol
	 * on input (defense-in-depth hardening).
	 *
	 * @return void
	 */
	public function test_save_currencies_sanitizes_malicious_format_symbol(): void {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array_merge(
						$this->make_currency( 'EUR', 0.85 ),
						array(
							'format' => array(
								'symbol'       => '<script>USD',
								'position'     => 'left',
								'thousand_sep' => ',',
								'decimal_sep'  => '.',
								'decimals'     => 2,
							),
						)
					),
				),
			)
		);

		$response = $api->save_currencies( $request );
		$data     = $response->get_data();

		$this->assertIsArray( $data );
		$this->assertTrue( $data['success'] );
		$this->assertCount( 1, $data['currencies'] );

		$saved_symbol = $data['currencies'][0]['format']['symbol'];

		$this->assertSame( 'USD', $saved_symbol );
		$this->assertStringNotContainsString( '<script>', $saved_symbol );
	}

	/**
	 * Adding a currency must not inherit whatever symbol the display
	 * filters happen to be returning.
	 *
	 * 🔴 Found by running the plugin on a real shop, not by a gate. The
	 * panel sends `format: {}` for a newly added currency and the server
	 * seeds the symbol from `get_woocommerce_currency_symbol( $code )` —
	 * which is a DISPLAY helper that runs the `woocommerce_currency_symbol`
	 * filter. Every currency plugin hooks that filter to answer with the
	 * currency the visitor is looking at, this one included. Measured on a
	 * live TRY shop that also had YayCurrency installed: the helper
	 * returned the Lira sign for USD, EUR, GBP and JPY alike, so adding USD
	 * through the panel stored a USD currency that prints Lira signs.
	 *
	 * The damage is permanent: the format is seeded once when the currency
	 * is added and there is no symbol field anywhere in the panel, so a
	 * shop owner cannot correct it without editing the database.
	 *
	 * @return void
	 */
	public function test_a_new_currency_does_not_inherit_the_filtered_display_symbol(): void {
		// What a third-party currency plugin's filter does to every code.
		$GLOBALS['__mhmcs_test_symbol_filter'] = "\u{20BA}";

		// The shop base is TRY too: a body whose base differs from the shop's
		// is refused (409) since 2.4.1.
		$api = $this->create_api( array(), 'TRY' );

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'TRY',
				'currencies'    => array(
					array_merge(
						$this->make_currency( 'USD', 0.025 ),
						array( 'format' => array() )
					),
				),
			)
		);

		$data = $api->save_currencies( $request )->get_data();

		unset( $GLOBALS['__mhmcs_test_symbol_filter'] );

		$this->assertSame(
			'$',
			$data['currencies'][0]['format']['symbol'],
			'A USD currency was stored with the symbol the display filters were returning, not the dollar sign.'
		);
	}

	/**
	 * Test that save_currencies() does NOT downgrade a legitimate
	 * 'left_space' format.position to 'left' (regression: the position
	 * allowlist previously only accepted 'left'/'right', silently
	 * corrupting stores whose WooCommerce currency position is
	 * 'left_space' or 'right_space').
	 *
	 * @return void
	 */
	public function test_save_currencies_preserves_left_space_position(): void {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array_merge(
						$this->make_currency( 'EUR', 0.85 ),
						array(
							'format' => array(
								'symbol'       => '€',
								'position'     => 'left_space',
								'thousand_sep' => ',',
								'decimal_sep'  => '.',
								'decimals'     => 2,
							),
						)
					),
				),
			)
		);

		$response = $api->save_currencies( $request );
		$data     = $response->get_data();

		$this->assertIsArray( $data );
		$this->assertTrue( $data['success'] );
		$this->assertCount( 1, $data['currencies'] );

		$saved_position = $data['currencies'][0]['format']['position'];

		$this->assertSame( 'left_space', $saved_position );
	}

	/**
	 * Helper: save one currency with the given fee config and return the
	 * stored currency array as the sanitiser produced it.
	 *
	 * @param array<string, mixed> $fee  Fee config exactly as the admin UI sends it.
	 * @param float                $rate Exchange rate value.
	 * @return array<string, mixed> Saved currency config.
	 */
	private function save_currency_with_fee( array $fee, float $rate = 0.92 ): array {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array_merge(
						$this->make_currency( 'EUR', $rate ),
						array( 'fee' => $fee )
					),
				),
			)
		);

		$data = $api->save_currencies( $request )->get_data();

		return $data['currencies'][0];
	}

	/**
	 * The admin UI sends `percent` as the fee type. It must survive
	 * sanitisation as a percentage fee.
	 *
	 * Regression: the sanitiser only accepted `fixed`/`percentage` and
	 * silently coerced everything else to `fixed`, so the percentage fee
	 * option could never be stored.
	 *
	 * @return void
	 */
	public function test_save_currencies_keeps_ui_percent_fee_as_percentage(): void {
		$saved = $this->save_currency_with_fee(
			array(
				'type'  => 'percent',
				'value' => 2,
			)
		);

		$this->assertSame( 'percentage', $saved['fee']['type'] );
		$this->assertSame( 2.0, $saved['fee']['value'] );
	}

	/**
	 * A percentage fee must multiply the rate, never be added to it.
	 *
	 * Regression: `percent` was coerced to `fixed`, so a 2% fee on a 0.92
	 * rate produced an effective rate of 2.92 (~3x prices) and that rate
	 * fed the cart, i.e. customers were charged the wrong amount.
	 *
	 * @return void
	 */
	public function test_ui_percent_fee_multiplies_the_rate(): void {
		$saved = $this->save_currency_with_fee(
			array(
				'type'  => 'percent',
				'value' => 2,
			),
			0.92
		);

		$store = new CurrencyStore();
		$store->set_data( 'USD', array( $saved ) );

		$converter = new Converter( $store );

		$this->assertEqualsWithDelta( 0.9384, $converter->get_rate( 'EUR' ), 0.00001 );
	}

	/**
	 * "No fee" must round-trip as `none`, so the admin dropdown shows the
	 * option that was actually chosen when the settings are reloaded.
	 *
	 * @return void
	 */
	public function test_save_currencies_round_trips_none_fee_type(): void {
		$saved = $this->save_currency_with_fee(
			array(
				'type'  => 'none',
				'value' => 0,
			)
		);

		$this->assertSame( 'none', $saved['fee']['type'] );
	}

	/**
	 * Selecting "No fee" must neutralise the fee even when a value from a
	 * previous selection is still present in the payload.
	 *
	 * Regression: `none` was coerced to `fixed` while keeping the stale
	 * value, so turning the fee off silently kept charging it.
	 *
	 * @return void
	 */
	public function test_save_currencies_neutralises_none_fee_type(): void {
		$saved = $this->save_currency_with_fee(
			array(
				'type'  => 'none',
				'value' => 2,
			),
			0.92
		);

		$store = new CurrencyStore();
		$store->set_data( 'USD', array( $saved ) );

		$converter = new Converter( $store );

		$this->assertEqualsWithDelta( 0.92, $converter->get_rate( 'EUR' ), 0.00001 );
	}

	/**
	 * Rounding config saved from the UI must round-trip intact.
	 *
	 * @return void
	 */
	public function test_save_currencies_round_trips_rounding(): void {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array_merge(
						$this->make_currency( 'EUR', 0.92 ),
						array(
							'rounding' => array(
								'type'     => 'nearest',
								'value'    => 1.0,
								'subtract' => 0.01,
							),
						)
					),
				),
			)
		);

		$saved = $api->save_currencies( $request )->get_data()['currencies'][0]['rounding'];

		$this->assertSame( 'nearest', $saved['type'] );
		$this->assertSame( 1.0, $saved['value'] );
		$this->assertSame( 0.01, $saved['subtract'] );
	}

	/**
	 * `rate.updated_at` is RateProvider::apply_rates()'s per-row sync stamp,
	 * and the panel now reads it to decide whether a SPECIFIC row's number
	 * came from a sync — the global `mhmcs_rates_last_sync` option can only
	 * answer that for the batch as a whole. A save must carry the stamp
	 * through unchanged, or every edit to an already-synced row would erase
	 * the one fact that made its "updated Xh ago" text honest.
	 *
	 * @return void
	 */
	public function test_save_currencies_round_trips_rate_updated_at(): void {
		$api = $this->create_api();

		$currency = $this->make_currency( 'EUR', 0.92 );
		$currency['rate']['updated_at'] = 1700000000;

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array( $currency ),
			)
		);

		$saved = $api->save_currencies( $request )->get_data()['currencies'][0]['rate'];

		$this->assertSame( 1700000000, $saved['updated_at'] );
	}

	/**
	 * A negative or non-numeric `updated_at` must not survive as submitted —
	 * `absint()` guards the TYPE of an already-present stamp (its real
	 * contract is "clamp to a non-negative integer", not "zero anything
	 * suspicious"), it does not invent one. Distinct from the "absent stays
	 * absent" case below: this currency arrives WITH the field, carrying a
	 * value nothing legitimate would ever produce.
	 *
	 * @return void
	 */
	public function test_save_currencies_sanitizes_invalid_rate_updated_at(): void {
		$api = $this->create_api();

		$currency                       = $this->make_currency( 'EUR', 0.92 );
		$currency['rate']['updated_at'] = '-42';

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array( $currency ),
			)
		);

		$saved = $api->save_currencies( $request )->get_data()['currencies'][0]['rate'];

		$this->assertSame( 42, $saved['updated_at'] );
	}

	/**
	 * A currency saved without `rate.updated_at` — a brand-new row, or one
	 * that has never been through a sync — must not have one invented for
	 * it. `save_currencies()` never syncs anything; only a real sync via
	 * RateProvider::apply_rates() may set this field for the first time.
	 *
	 * @return void
	 */
	public function test_save_currencies_does_not_invent_rate_updated_at(): void {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array( $this->make_currency( 'EUR', 0.92 ) ),
			)
		);

		$saved = $api->save_currencies( $request )->get_data()['currencies'][0]['rate'];

		$this->assertArrayNotHasKey( 'updated_at', $saved );
	}

	/**
	 * Currency configs must no longer carry the dead payment_methods
	 * field (the per-currency gateway restriction feature never existed).
	 *
	 * @return void
	 */
	public function test_save_currencies_drops_payment_methods(): void {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array_merge(
						$this->make_currency( 'EUR', 0.85 ),
						array( 'payment_methods' => array( 'stripe' ) )
					),
				),
			)
		);

		$data = $api->save_currencies( $request )->get_data();

		$this->assertArrayNotHasKey( 'payment_methods', $data['currencies'][0] );
	}

	/**
	 * The rate's base stamp, the missed mark and the panel flags belong to the
	 * server. A client echo of them is dropped by the sanitiser, or a stale tab
	 * (or a hand-built request) could forge a "fresh" stamp.
	 *
	 * @return void
	 */
	public function test_sanitizer_strips_server_owned_fields(): void {
		$api = $this->create_api();

		$row                       = $this->make_currency( 'EUR', 0.85 );
		$row['rate']['base']       = 'USD';
		$row['rate']['missed']     = 'USD';
		$row['stale_base']         = false;
		$row['rate_base']          = 'USD';
		$row['missed']             = 'USD';
		$row['rate']['updated_at'] = 1700000000;

		$method = new \ReflectionMethod( RestAPI::class, 'ensure_currency_format' );
		$method->setAccessible( true );
		$clean = $method->invoke( $api, $row );

		$this->assertArrayNotHasKey( 'base', $clean['rate'] );
		$this->assertArrayNotHasKey( 'missed', $clean['rate'] );
		$this->assertArrayNotHasKey( 'stale_base', $clean );
		$this->assertArrayNotHasKey( 'rate_base', $clean );
		$this->assertArrayNotHasKey( 'missed', $clean );
		$this->assertSame( 1700000000, $clean['rate']['updated_at'], 'Only the server-owned keys go; the rest is kept.' );
		$this->assertSame( 'auto', $clean['rate']['type'] );
	}

	/**
	 * The dead per-currency countries field must not be persisted.
	 *
	 * @return void
	 */
	public function test_save_currencies_drops_countries(): void {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array_merge(
						$this->make_currency( 'EUR', 0.85 ),
						array( 'countries' => array( 'DE', 'FR' ) )
					),
				),
			)
		);

		$data = $api->save_currencies( $request )->get_data();

		$this->assertArrayNotHasKey( 'countries', $data['currencies'][0] );
	}

	/**
	 * Removed settings must not be persisted when a stale client still
	 * sends them.
	 *
	 * @return void
	 */
	public function test_save_settings_drops_removed_keys(): void {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'provider'             => 'openexchangerates',
				'provider_api_key'     => 'secret-key',
				'cache_duration'       => 3600,
				'round_prices'         => true,
				'multilingual_mapping' => array( 'tr_TR' => 'Türk Lirası' ),
				'auto_detect'          => true,
			)
		);

		$settings = $api->save_settings( $request )->get_data()['settings'];

		$this->assertArrayNotHasKey( 'provider', $settings );
		$this->assertArrayNotHasKey( 'provider_api_key', $settings );
		$this->assertArrayNotHasKey( 'cache_duration', $settings );
		$this->assertArrayNotHasKey( 'round_prices', $settings );
		$this->assertArrayNotHasKey( 'multilingual_mapping', $settings );
		$this->assertTrue( $settings['auto_detect'] );
	}

	/**
	 * Saving cache compatibility OFF retires both diagnostic reports at once.
	 * Two-sided: saving it ON (or not touching it) must leave them alone.
	 *
	 * @return void
	 */
	public function test_saving_cache_compat_off_clears_the_diagnostic_reports(): void {
		update_option( \MhmCurrencySwitcher\Core\CacheCompatDiagnostic::OPTION, '/shop/' );
		update_option( \MhmCurrencySwitcher\Core\CacheCompatDiagnostic::OPTION_FRAGMENTS, '/about/' );

		$api = $this->create_api();

		$on = new \WP_REST_Request();
		$on->set_json_params( array( 'cache_compat' => true ) );
		$api->save_settings( $on );

		$this->assertSame( '/shop/', get_option( \MhmCurrencySwitcher\Core\CacheCompatDiagnostic::OPTION ) );
		$this->assertSame( '/about/', get_option( \MhmCurrencySwitcher\Core\CacheCompatDiagnostic::OPTION_FRAGMENTS ) );

		$off = new \WP_REST_Request();
		$off->set_json_params( array( 'cache_compat' => false ) );
		$api->save_settings( $off );

		$this->assertSame( '', get_option( \MhmCurrencySwitcher\Core\CacheCompatDiagnostic::OPTION ) );
		$this->assertSame( '', get_option( \MhmCurrencySwitcher\Core\CacheCompatDiagnostic::OPTION_FRAGMENTS ) );
	}

	/**
	 * A save that does not carry cache_compat at all (the key absent means
	 * the mode is ON by default) must leave the reports alone — the one cell
	 * a loose "falsy" check would get wrong.
	 *
	 * @return void
	 */
	public function test_a_save_without_cache_compat_keeps_the_diagnostic_reports(): void {
		update_option( \MhmCurrencySwitcher\Core\CacheCompatDiagnostic::OPTION, '/shop/' );

		$request = new \WP_REST_Request();
		$request->set_json_params( array( 'auto_detect' => true ) );
		$this->create_api()->save_settings( $request );

		$this->assertSame( '/shop/', get_option( \MhmCurrencySwitcher\Core\CacheCompatDiagnostic::OPTION ) );
	}

	/**
	 * Keys already stored from an earlier version must be purged, not
	 * carried forward by array_merge — provider_api_key is a secret the
	 * user typed and there is no longer anything that reads it.
	 *
	 * @return void
	 */
	public function test_save_settings_purges_previously_stored_dead_keys(): void {
		update_option(
			'mhmcs_settings',
			array(
				'provider'         => 'currencylayer',
				'provider_api_key' => 'left-over-secret',
				'cache_duration'   => 3600,
				'auto_detect'      => false,
			)
		);

		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params( array( 'auto_detect' => true ) );

		$settings = $api->save_settings( $request )->get_data()['settings'];

		$this->assertArrayNotHasKey( 'provider', $settings );
		$this->assertArrayNotHasKey( 'provider_api_key', $settings );
		$this->assertArrayNotHasKey( 'cache_duration', $settings );
		$this->assertSame( array(), array_intersect( RestAPI::LEGACY_SETTING_KEYS, array_keys( get_option( 'mhmcs_settings' ) ) ) );
	}

	/**
	 * Switcher display settings must round-trip through the sanitiser.
	 *
	 * @return void
	 */
	public function test_save_settings_persists_switcher_display_options(): void {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'switcher' => array(
					'show_flag'   => false,
					'show_name'   => true,
					'show_symbol' => false,
					'show_code'   => true,
					'size'        => 'large',
				),
			)
		);

		$saved = $api->save_settings( $request )->get_data()['settings']['switcher'];

		$this->assertFalse( $saved['show_flag'] );
		$this->assertTrue( $saved['show_name'] );
		$this->assertFalse( $saved['show_symbol'] );
		$this->assertTrue( $saved['show_code'] );
		$this->assertSame( 'large', $saved['size'] );
	}

	/**
	 * An invalid size must fall back to medium rather than reaching the
	 * CSS class name unchecked.
	 *
	 * @return void
	 */
	public function test_save_settings_rejects_invalid_switcher_size(): void {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array( 'switcher' => array( 'size' => '"><script>' ) )
		);

		$saved = $api->save_settings( $request )->get_data()['settings']['switcher'];

		$this->assertSame( 'medium', $saved['size'] );
	}

	/**
	 * The "max 5" limit lived only in the browser (`val.slice( 0, 5 )`), so a
	 * sixth code posted by anything else was stored and rendered.
	 *
	 * @return void
	 */
	public function test_the_product_widget_currency_list_is_capped_on_the_server(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'product_widget' => array(
					'currencies' => array( 'EUR', 'TRY', 'GBP', 'JPY', 'CHF', 'SEK' ),
				),
			)
		);

		$response = $api->save_settings( $request )->get_data();

		$this->assertCount( 5, $response['settings']['product_widget']['currencies'] );
		$this->assertSame( 'widget_currencies_too_many', $response['adjustments'][0]['reason'] );
	}

	// ─── cache_compat — the three write sites (design spec §9D) ──────

	/**
	 * Absolute path of a file inside the plugin root.
	 *
	 * @param string $relative Path relative to the plugin root.
	 * @return string
	 */
	private function plugin_file( string $relative ): string {
		return dirname( __DIR__, 3 ) . '/' . $relative;
	}

	/**
	 * Parse the controls declared by an admin-app tab component.
	 *
	 * Returns one entry per Toggle/Select control that writes a setting,
	 * carrying the control type, the key name it writes and every literal
	 * option value it can send. This is what makes the drift lock
	 * mechanical instead of a promise to be careful.
	 *
	 * @param string $jsx JSX source.
	 * @return array<int, array{type: string, key: string, values: array<int, string>}>
	 */
	private function parse_jsx_controls( string $jsx ): array {
		$blocks = preg_split(
			'/<(ToggleControl|SelectControl|RadioControl|CheckboxControl)\b/',
			$jsx,
			-1,
			PREG_SPLIT_DELIM_CAPTURE
		);

		$controls = array();
		$total    = is_array( $blocks ) ? count( $blocks ) : 0;

		for ( $i = 1; $i < $total; $i += 2 ) {
			$type = $blocks[ $i ];
			$body = $blocks[ $i + 1 ] ?? '';

			if ( 1 !== preg_match( "/update\(\s*'([A-Za-z0-9_]+)'/", $body, $key_match ) ) {
				continue;
			}

			preg_match_all( "/value:\s*'([^']*)'/", $body, $value_match );

			$controls[] = array(
				'type'   => $type,
				'key'    => $key_match[1],
				'values' => $value_match[1],
			);
		}

		return $controls;
	}

	/**
	 * 🔴 Drift lock. Every key the Advanced Settings tab writes must be
	 * accepted by the sanitiser under the SAME spelling, and every literal
	 * value it can send must survive the sanitiser unchanged.
	 *
	 * Two real production bugs in this plugin were exactly this drift:
	 * the key name (`show_flag` written / `show_flags` expected — a toggle
	 * that silently did nothing) and the value enum (`percent` written /
	 * `percentage` expected — the effective rate became 0.92 + 2 = 2.92
	 * and customers were charged roughly three times the price).
	 *
	 * @return void
	 */
	public function test_advanced_settings_jsx_keys_and_values_match_the_sanitiser(): void {
		$jsx = file_get_contents( $this->plugin_file( 'admin-app/src/components/tabs/AdvancedSettings.jsx' ) );

		$this->assertIsString( $jsx, 'AdvancedSettings.jsx must be readable.' );

		$controls = $this->parse_jsx_controls( $jsx );

		$this->assertNotEmpty( $controls, 'No settings controls parsed out of AdvancedSettings.jsx.' );

		$keys = array_column( $controls, 'key' );

		$this->assertContains(
			'cache_compat',
			$keys,
			'AdvancedSettings.jsx must write the cache_compat key, spelled exactly as ConversionContext reads it.'
		);

		/*
		 * 🔴 The parser skips any control it does not recognise, and it says
		 * nothing when it does. Before this list existed, the only key asserted
		 * by name was cache_compat — so replacing the interval SelectControl
		 * with a component the parser had never heard of would have left this
		 * test green while covering one key fewer. A gate that goes blind
		 * before it goes red is worse than no gate.
		 */
		foreach ( array( 'auto_detect', 'cache_compat', 'rate_update_interval', 'delete_all_data' ) as $required ) {
			$this->assertContains(
				$required,
				$keys,
				sprintf(
					'AdvancedSettings.jsx must write "%s" through a control this parser can see. If the '
						. 'control changed type, teach parse_jsx_controls() the new type — do not drop the key.',
					$required
				)
			);
		}

		foreach ( $controls as $control ) {
			$key = $control['key'];

			if ( in_array( $control['type'], array( 'ToggleControl', 'CheckboxControl' ), true ) ) {
				foreach ( array( true, false ) as $sent ) {
					$api     = $this->create_api();
					$request = new \WP_REST_Request();
					$request->set_json_params( array( $key => $sent ) );

					$saved = $api->save_settings( $request )->get_data()['settings'];

					$this->assertArrayHasKey(
						$key,
						$saved,
						sprintf( 'The sanitiser drops "%s", which AdvancedSettings.jsx writes.', $key )
					);
					$this->assertSame(
						$sent,
						$saved[ $key ],
						sprintf( 'Toggle "%s" must round-trip as a real boolean.', $key )
					);
				}

				continue;
			}

			$this->assertNotEmpty(
				$control['values'],
				sprintf( 'SelectControl "%s" declares no literal option values to lock.', $key )
			);

			foreach ( $control['values'] as $sent ) {
				$api     = $this->create_api();
				$request = new \WP_REST_Request();
				$request->set_json_params( array( $key => $sent ) );

				$saved = $api->save_settings( $request )->get_data()['settings'];

				$this->assertSame(
					$sent,
					$saved[ $key ] ?? null,
					sprintf(
						'Value "%s" offered by the "%s" control does not survive the sanitiser verbatim.',
						$sent,
						$key
					)
				);
			}
		}
	}

	/**
	 * The sanitiser must persist cache_compat as a real boolean in both
	 * directions — `false` is a value, not an absent key.
	 *
	 * @return void
	 */
	public function test_save_settings_persists_cache_compat_as_boolean(): void {
		foreach ( array( true, false ) as $sent ) {
			$api     = $this->create_api();
			$request = new \WP_REST_Request();
			$request->set_json_params( array( 'cache_compat' => $sent ) );

			$saved = $api->save_settings( $request )->get_data()['settings'];

			$this->assertArrayHasKey( 'cache_compat', $saved );
			$this->assertSame( $sent, $saved['cache_compat'] );
			$this->assertSame( $sent, get_option( 'mhmcs_settings' )['cache_compat'] );
		}
	}

	/**
	 * Third write site: the activation defaults. A key that is missing
	 * here is reborn as "absent" on every clean install.
	 *
	 * The defaults used to be an inline array in the bootstrap file and
	 * this test matched it as source text. They now live in
	 * `SettingsStore::default_settings()`, because the upgrade path
	 * has to seed exactly the same thing and a second hand-written copy is
	 * how the two would drift. So the assertion is in two halves: the value
	 * itself, read from the one definition, and the wiring that proves
	 * activation still goes through it. Asserting only the first would pass
	 * on a bootstrap that had quietly stopped calling it.
	 *
	 * @return void
	 */
	public function test_activation_defaults_seed_cache_compat_true(): void {
		$this->assertTrue(
			SettingsStore::default_settings()['cache_compat'],
			'The seeded defaults must switch cache_compat on (design spec Task 4).'
		);

		$plugin = file_get_contents( $this->plugin_file( 'mhm-currency-switcher.php' ) );

		$this->assertIsString( $plugin, 'The plugin bootstrap file must be readable.' );

		$this->assertSame(
			1,
			preg_match(
				'/update_option\(\s*\'mhmcs_settings\',\s*\\\\?[\\\\\w]*SettingsStore::default_settings\(\)/',
				$plugin
			),
			'Activation must seed mhmcs_settings from SettingsStore::default_settings().'
		);
	}

	/**
	 * Activation must never overwrite a settings row that already exists.
	 *
	 * This is the guard the 2.2.0 release leans on. That release flipped the
	 * `auto_detect` default from true to false, and the promise made to shop
	 * owners -- in the changelog, the readme and the upgrade notice -- is that
	 * existing shops keep whatever they had configured. That promise is true
	 * only because activation seeds `mhmcs_settings` behind a
	 * `false === get_option( ... )` check: WordPress runs the activation hook
	 * again on every reactivation, and plugin updates reactivate.
	 *
	 * Drop the check -- turn it into a bare `update_option()` -- and every
	 * update silently resets the shop's own choice back to the shipped
	 * defaults. Nothing else in the suite would notice: the value assertion
	 * above still passes, because the seeded value is still read from
	 * `default_settings()`. Only the wiring says whether it is a seed or an
	 * overwrite, so the wiring is what this asserts.
	 *
	 * @return void
	 */
	public function test_activation_does_not_overwrite_existing_settings(): void {
		$plugin = file_get_contents( $this->plugin_file( 'mhm-currency-switcher.php' ) );

		$this->assertIsString( $plugin, 'The plugin bootstrap file must be readable.' );

		$this->assertSame(
			1,
			preg_match(
				'/if\s*\(\s*false\s*===\s*get_option\(\s*.mhmcs_settings.\s*\)\s*\)\s*\{\s*update_option\(/',
				$plugin
			),
			'Activation must only seed mhmcs_settings when the option does not '
			. 'exist yet. A bare update_option() here would reset the settings of '
			. 'every shop on each plugin update.'
		);

		$this->assertSame(
			1,
			preg_match(
				'/if\s*\(\s*false\s*===\s*get_option\(\s*.mhmcs_currencies.\s*\)\s*\)\s*\{\s*update_option\(/',
				$plugin
			),
			'The same guard must protect mhmcs_currencies: overwriting it on '
			. 'reactivation would wipe every configured currency.'
		);
	}

	/**
	 * 🔴 Round trip. A setting that saves but is never read is the same
	 * dead control the audit spent a whole task removing: save it through
	 * the REST sanitiser, then prove ConversionContext decision 4 sees it.
	 *
	 * @return void
	 */
	public function test_saved_cache_compat_reaches_conversion_context_decision_4(): void {
		$GLOBALS['__mhmcs_test_did_actions']['wp'] = 1;

		// Never written: the default is ON, so a catalogue view stays base.
		$this->assertFalse(
			( new \MhmCurrencySwitcher\Core\ConversionContext() )->should_convert(),
			'With no stored setting, cache compatibility must default to ON.'
		);

		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params( array( 'cache_compat' => false ) );
		$api->save_settings( $request );

		$this->assertTrue(
			( new \MhmCurrencySwitcher\Core\ConversionContext() )->should_convert(),
			'Saving cache_compat = false must make decision 4 convert server-side.'
		);

		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params( array( 'cache_compat' => true ) );
		$api->save_settings( $request );

		$this->assertFalse(
			( new \MhmCurrencySwitcher\Core\ConversionContext() )->should_convert(),
			'Saving cache_compat = true must leave a catalogue view in the base currency.'
		);
	}

	/**
	 * 🔴 A space is a real thousand separator — `1 234,56` is the stock French
	 * and Russian grouping and WooCommerce accepts it — and
	 * `sanitize_text_field()` deletes it, because it collapses whitespace runs
	 * and then trims. That happens BEFORE any clamp could report it, so the
	 * shop owner would type a space, be told the save succeeded, and watch the
	 * storefront print ungrouped numbers with nothing to explain it.
	 *
	 * @return void
	 */
	public function test_a_space_survives_as_a_thousand_separator(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array(
						'code'   => 'EUR',
						'format' => array( 'thousand_sep' => ' ', 'decimal_sep' => ',', 'decimals' => 2 ),
					),
				),
			)
		);

		$saved = $api->save_currencies( $request )->get_data()['currencies'];

		$this->assertSame( ' ', $saved[0]['format']['thousand_sep'] );
	}

	/**
	 * Separators that are equal render `1.234.56`, which nobody can read. The
	 * thousand separator is the one that goes, and the shop owner is told.
	 *
	 * @return void
	 */
	public function test_equal_separators_are_reported_not_silently_kept(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array(
						'code'   => 'EUR',
						'format' => array( 'thousand_sep' => '.', 'decimal_sep' => '.', 'decimals' => 2 ),
					),
				),
			)
		);

		$response = $api->save_currencies( $request )->get_data();

		$this->assertSame( '', $response['currencies'][0]['format']['thousand_sep'] );
		$this->assertSame(
			array(
				array(
					'code'   => 'EUR',
					'field'  => 'thousand_sep',
					'reason' => 'separators_equal',
					'value'  => '',
				),
			),
			$response['adjustments'],
			'The clamp fired but the response did not say so — a silent clamp is the "control that '
				. 'lies" class this panel has spent three rounds removing.'
		);
	}

	/**
	 * `absint()` accepts any magnitude, and the value reaches number_format().
	 * ISO 4217 defines no minor unit larger than four.
	 *
	 * @return void
	 */
	public function test_decimals_are_clamped_to_four_and_reported(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array( 'code' => 'EUR', 'format' => array( 'decimals' => 40 ) ),
				),
			)
		);

		$response = $api->save_currencies( $request )->get_data();

		$this->assertSame( 4, $response['currencies'][0]['format']['decimals'] );
		$this->assertSame( 'decimals_out_of_range', $response['adjustments'][0]['reason'] );
	}

	/**
	 * A multibyte separator must not be cut in half. U+00A0 and U+202F are two
	 * bytes and three bytes respectively; a byte-wise truncation yields invalid
	 * UTF-8, not a separator.
	 *
	 * @return void
	 */
	public function test_a_multibyte_separator_survives_intact(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array(
						'code'   => 'EUR',
						'format' => array( 'thousand_sep' => "\u{202F}", 'decimal_sep' => ',' ),
					),
				),
			)
		);

		$saved = $api->save_currencies( $request )->get_data()['currencies'];

		$this->assertSame( "\u{202F}", $saved[0]['format']['thousand_sep'] );
	}

	/**
	 * An empty decimal separator with decimals to show would print `123456`
	 * for 1234.56. It falls back to WooCommerce's, and says so.
	 *
	 * @return void
	 */
	public function test_an_empty_decimal_separator_falls_back_when_decimals_are_shown(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array( 'code' => 'EUR', 'format' => array( 'decimal_sep' => '', 'decimals' => 2 ) ),
				),
			)
		);

		$response = $api->save_currencies( $request )->get_data();

		$this->assertNotSame( '', $response['currencies'][0]['format']['decimal_sep'] );
		$this->assertSame( 'decimal_sep_empty', $response['adjustments'][0]['reason'] );
	}

	/**
	 * A submission longer than one character is truncated to the first
	 * character, and that truncation is reported — sanitize_separator()'s
	 * own business, independent of any of the decimal/thousand collision
	 * rules.
	 *
	 * @return void
	 */
	public function test_a_multi_character_separator_is_truncated_and_reported(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array( 'code' => 'EUR', 'format' => array( 'thousand_sep' => ',;' ) ),
				),
			)
		);

		$response = $api->save_currencies( $request )->get_data();

		$this->assertSame( ',', $response['currencies'][0]['format']['thousand_sep'] );
		$this->assertSame(
			array(
				array(
					'code'   => 'EUR',
					'field'  => 'thousand_sep',
					'reason' => 'separator_truncated',
					'value'  => ',',
				),
			),
			$response['adjustments']
		);
	}

	/**
	 * A submission that is non-empty but sanitises down to nothing (here, a
	 * bare tab — a control character stripped before truncation ever runs)
	 * is invalid, not empty. Using thousand_sep, which carries no "must not
	 * be empty" rule of its own, isolates this from the decimal_sep_empty
	 * fallback so only sanitize_separator()'s own rule fires.
	 *
	 * @return void
	 */
	public function test_a_submission_that_sanitises_to_nothing_is_reported_invalid(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array( 'code' => 'EUR', 'format' => array( 'thousand_sep' => "\t" ) ),
				),
			)
		);

		$response = $api->save_currencies( $request )->get_data();

		$this->assertSame( '', $response['currencies'][0]['format']['thousand_sep'] );
		$this->assertSame(
			array(
				array(
					'code'   => 'EUR',
					'field'  => 'thousand_sep',
					'reason' => 'separator_invalid',
					'value'  => '',
				),
			),
			$response['adjustments']
		);
	}

	/**
	 * `absint( 'abc' )` silently yields 0 decimals. A non-numeric submission
	 * must fall back to the standard default and say so, rather than
	 * pretending the shop owner asked for no decimals at all.
	 *
	 * @return void
	 */
	public function test_a_non_numeric_decimals_submission_falls_back_and_is_reported(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array( 'code' => 'EUR', 'format' => array( 'decimals' => 'abc' ) ),
				),
			)
		);

		$response = $api->save_currencies( $request )->get_data();

		$this->assertSame( 2, $response['currencies'][0]['format']['decimals'] );
		$this->assertSame(
			array(
				array(
					'code'   => 'EUR',
					'field'  => 'decimals',
					'reason' => 'decimals_invalid',
					'value'  => 2,
				),
			),
			$response['adjustments']
		);
	}

	/**
	 * `absint( -3 )` would silently flip the sign to 3 — a number the shop
	 * owner never expressed. A negative submission clamps to 0 (the nearest
	 * valid bound) instead of inventing a magnitude, and shares the
	 * `decimals_out_of_range` reason with the > 4 case because both mean
	 * "the number you typed was not usable as submitted."
	 *
	 * @return void
	 */
	public function test_a_negative_decimals_submission_clamps_to_zero_and_is_reported(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array( 'code' => 'EUR', 'format' => array( 'decimals' => -3 ) ),
				),
			)
		);

		$response = $api->save_currencies( $request )->get_data();

		$this->assertSame( 0, $response['currencies'][0]['format']['decimals'] );
		$this->assertSame(
			array(
				array(
					'code'   => 'EUR',
					'field'  => 'decimals',
					'reason' => 'decimals_out_of_range',
					'value'  => 0,
				),
			),
			$response['adjustments']
		);
	}

	/**
	 * 🔴 Regression for the exact bug the reviewer measured: a sign-flip
	 * design reported `decimals_out_of_range` twice for `-10` — once from
	 * clamping the sign (naming 10, a value never stored) and again from the
	 * `> 4` clamp (naming 4, the value actually stored). Resolving decimals
	 * to its final value before emitting anything makes exactly one
	 * adjustment fire, and it must name the value that was actually stored.
	 *
	 * @return void
	 */
	public function test_a_very_negative_decimals_submission_emits_one_adjustment_naming_the_stored_value(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array( 'code' => 'EUR', 'format' => array( 'decimals' => -10 ) ),
				),
			)
		);

		$response = $api->save_currencies( $request )->get_data();

		$this->assertSame( 0, $response['currencies'][0]['format']['decimals'] );
		$this->assertSame(
			array(
				array(
					'code'   => 'EUR',
					'field'  => 'decimals',
					'reason' => 'decimals_out_of_range',
					'value'  => 0,
				),
			),
			$response['adjustments']
		);
	}

	/**
	 * 🔴 Regression for the exact bug the reviewer measured: submitting
	 * `decimal_sep=''` with `thousand_sep='.'` used to fill decimal_sep from
	 * the WooCommerce default ('.'), collide with the just-submitted
	 * thousand_sep, and blank thousand_sep — turning "1.234,56" into
	 * "1234.56" from a fallback nobody asked for. The fallback must pick the
	 * complementary separator instead of colliding with what was submitted.
	 *
	 * @return void
	 */
	public function test_the_empty_decimal_fallback_does_not_collide_with_a_submitted_thousand_sep(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array(
						'code'   => 'EUR',
						'format' => array( 'decimal_sep' => '', 'thousand_sep' => '.', 'decimals' => 2 ),
					),
				),
			)
		);

		$response = $api->save_currencies( $request )->get_data();
		$saved    = $response['currencies'][0]['format'];

		$this->assertSame( ',', $saved['decimal_sep'] );
		$this->assertSame( '.', $saved['thousand_sep'] );
		$this->assertSame(
			array(
				array(
					'code'   => 'EUR',
					'field'  => 'decimal_sep',
					'reason' => 'decimal_sep_empty',
					'value'  => ',',
				),
			),
			$response['adjustments']
		);
	}

	/**
	 * 🔴 The most ordinary European submission there is: a shop owner sets
	 * only decimal_sep to ',' and leaves thousand_sep untouched. It defaults
	 * to WooCommerce's ',' too, collides with the submitted decimal_sep, and
	 * must yield — but silently. A shop owner who never touched
	 * thousand_sep must not be told it changed.
	 *
	 * @return void
	 */
	public function test_a_defaulted_thousand_sep_yields_to_a_submitted_decimal_sep_silently(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array( 'code' => 'EUR', 'format' => array( 'decimal_sep' => ',' ) ),
				),
			)
		);

		$response = $api->save_currencies( $request )->get_data();
		$saved    = $response['currencies'][0]['format'];

		$this->assertSame( ',', $saved['decimal_sep'] );
		$this->assertSame( '', $saved['thousand_sep'] );
		$this->assertSame( array(), $response['adjustments'] );
	}

	/**
	 * 🔴 The mirror of the previous test, and the exact case the re-reviewer
	 * measured against a one-sided fix: only `thousand_sep => '.'` is
	 * submitted, `decimal_sep` is left unset entirely (not submitted empty —
	 * genuinely absent). Before this fix, decimal_sep defaulted straight to
	 * WooCommerce's '.' with no collision check, collided with the
	 * submitted thousand_sep, and the equal-separators rule blanked
	 * thousand_sep — the shop owner's own real submission — and blamed it in
	 * the report. decimal_sep must pick the complementary separator instead,
	 * and thousand_sep must survive untouched with nothing reported.
	 *
	 * @return void
	 */
	public function test_a_defaulted_decimal_sep_does_not_collide_with_a_submitted_thousand_sep(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array( 'code' => 'EUR', 'format' => array( 'thousand_sep' => '.' ) ),
				),
			)
		);

		$response = $api->save_currencies( $request )->get_data();
		$saved    = $response['currencies'][0]['format'];

		$this->assertSame( ',', $saved['decimal_sep'] );
		$this->assertSame( '.', $saved['thousand_sep'] );
		$this->assertSame( array(), $response['adjustments'] );
	}

	/**
	 * 🔴 The preview computes; it must never persist. A handler that saved
	 * would turn every keystroke in the panel into a write, and an admin
	 * experimenting with a rate would find the experiment stored.
	 *
	 * @return void
	 */
	public function test_the_preview_endpoint_writes_nothing(): void {
		$api = $this->create_api();

		$before_currencies = get_option( 'mhmcs_currencies', false );
		$before_settings   = get_option( 'mhmcs_settings', false );

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array(
						'code' => 'EUR',
						'rate' => array( 'type' => 'manual', 'value' => 0.9 ),
					),
				),
			)
		);

		$api->preview_rates( $request );

		$this->assertSame( $before_currencies, get_option( 'mhmcs_currencies', false ) );
		$this->assertSame( $before_settings, get_option( 'mhmcs_settings', false ) );
	}

	/**
	 * The submitted configuration, not the saved one, is what the strip shows.
	 *
	 * @return void
	 */
	public function test_the_preview_computes_from_the_submitted_rows(): void {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array(
						'code' => 'EUR',
						'rate' => array( 'type' => 'manual', 'value' => 0.5 ),
						'fee'  => array( 'type' => 'none', 'value' => 0 ),
					),
				),
			)
		);

		$data = $api->preview_rates( $request )->get_data();

		$this->assertSame( 0.5, $data['rates'][0]['raw_rate'] );
		$this->assertTrue( $data['rates'][0]['usable'] );
		$this->assertNotSame( '', $data['rates'][0]['sample_to'] );
	}

	/**
	 * A base the store cannot honour is refused rather than quietly ignored.
	 *
	 * CurrencyStore::get_base_currency() returns the live woocommerce_currency
	 * option whenever it is set, so a differing base in the body would be
	 * accepted and then not used — the caller would get confidently wrong
	 * numbers.
	 *
	 * @return void
	 */
	public function test_a_body_whose_base_differs_from_the_shop_is_refused(): void {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array( 'base_currency' => 'JPY', 'currencies' => array() )
		);

		$this->assertSame( 400, $api->preview_rates( $request )->get_status() );
	}

	/**
	 * A bounded amount of work per request.
	 *
	 * @return void
	 */
	public function test_an_oversized_currency_list_is_refused(): void {
		$api  = $this->create_api();
		// Derived from the constant, not written as a literal: the cap moved
		// from 100 to 500 once it was noticed that 100 sat BELOW the number of
		// currency codes WooCommerce offers, and a hardcoded 101 turned that
		// product fix into two red tests instead of a passing one.
		$rows = array_fill( 0, RestAPI::MAX_CURRENCY_ROWS + 1, array( 'code' => 'EUR' ) );

		$request = new \WP_REST_Request();
		$request->set_json_params( array( 'base_currency' => 'USD', 'currencies' => $rows ) );

		$this->assertSame( 400, $api->preview_rates( $request )->get_status() );
	}

	/**
	 * 🔴 Pins the arithmetic behind sample_to, not just its non-emptiness.
	 * Swapping `convert_with_rounding( PREVIEW_AMOUNT, $code )` for the bare
	 * base amount would leave this field non-empty -- the exact "base amount
	 * under a foreign symbol" defect FormatFilter exists to stop, silently
	 * reintroduced through the preview endpoint -- and
	 * `test_the_preview_computes_from_the_submitted_rows`'s
	 * `assertNotSame( '', ... )` cannot see it.
	 *
	 * 100 (PREVIEW_AMOUNT) * 0.5 (manual rate, no fee, rounding disabled) =
	 * 50. Under the unit stub, `wc_price()` cannot see PreviewRenderer's own
	 * filter overrides (see tests/bootstrap.php's `wc_price()` stub comment),
	 * so it renders as the plain WooCommerce symbol table's EUR entry plus
	 * `number_format()` at the global default of 2 decimals.
	 *
	 * @return void
	 */
	public function test_the_preview_sample_to_reflects_the_converted_amount(): void {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array(
						'code'     => 'EUR',
						'rate'     => array( 'type' => 'manual', 'value' => 0.5 ),
						'fee'      => array( 'type' => 'none', 'value' => 0 ),
						'rounding' => array( 'type' => 'disabled', 'value' => 0, 'subtract' => 0 ),
					),
				),
			)
		);

		$data = $api->preview_rates( $request )->get_data();

		$this->assertSame( '€50.00', $data['rates'][0]['sample_to'] );
	}

	/**
	 * 🔴 The strip-then-measure trap, pinned.
	 *
	 * `sanitize_separator()` strips control characters and angle brackets and
	 * then keeps the first of what survives. Measuring "is this longer than one
	 * character" on the STRIPPED value makes an input whose surviving content
	 * is a single character look untouched: "<b>" was stored as "b" and nothing
	 * was reported, inside a feature whose entire contract is that it clamps
	 * AND names what it did. An independent review restored the old
	 * `mb_strlen( $value )` and all 359 tests stayed green.
	 *
	 * @return void
	 */
	public function test_a_separator_that_lost_characters_to_the_strip_is_reported(): void {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'currencies' => array(
					array(
						'code'   => 'EUR',
						'rate'   => array( 'type' => 'manual', 'value' => 1 ),
						'format' => array( 'decimal_sep' => '<b>', 'decimals' => 2 ),
					),
				),
			)
		);

		$data = $api->save_currencies( $request )->get_data();

		$reasons = array_column( $data['adjustments'] ?? array(), 'reason', 'field' );

		$this->assertSame(
			'separator_truncated',
			$reasons['decimal_sep'] ?? null,
			'"<b>" is three characters and only one survives; storing "b" without a word is the '
				. 'silent clamp this feature exists to prevent.'
		);
	}

	/**
	 * 🔴 The position clamp reports, like every clamp beside it.
	 *
	 * A value outside the four the plugin offers used to fall back to `left`
	 * with nothing said, while its neighbours all emitted an adjustment. Only
	 * reachable from a hand-built request — the drawer sends a <select> — which
	 * is exactly the audience the reporting was extended for. An independent
	 * review deleted the note_adjustment call and every gate stayed green.
	 *
	 * @return void
	 */
	public function test_an_unknown_symbol_position_is_clamped_and_reported(): void {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'currencies' => array(
					array(
						'code'   => 'EUR',
						'rate'   => array( 'type' => 'manual', 'value' => 1 ),
						'format' => array( 'position' => 'middle' ),
					),
				),
			)
		);

		$response = $api->save_currencies( $request );
		$data     = $response->get_data();

		$reasons = array_column( $data['adjustments'] ?? array(), 'reason', 'field' );

		$this->assertSame(
			'position_invalid',
			$reasons['position'] ?? null,
			'An unrecognised symbol position was replaced without telling the shop owner.'
		);
	}

	/**
	 * 🔴 `GET /settings` must not hand back a stored secret.
	 *
	 * `provider_api_key` is user-supplied credential material. Three places
	 * consume LEGACY_SETTING_KEYS — `save_settings()`, `uninstall.php` and
	 * this read path — and for a long while only the two WRITE paths filtered.
	 * That is backwards: writing is what scrubs the option, so an install that
	 * has not pressed Save since the provider control was removed still holds
	 * the key, and the read path is exactly where it reaches a person.
	 *
	 * The capability on this route is `manage_woocommerce`, which shop_manager
	 * has. That role is not an administrator and has no other route to read an
	 * option, so this was a secret crossing a privilege boundary rather than a
	 * tidiness problem.
	 *
	 * @return void
	 */
	public function test_get_settings_does_not_return_legacy_secrets(): void {
		// Every key in the list is seeded, not a sample of it. Seeding three
		// and asserting six absent lets a filter that skips the other three
		// pass: an independent review made exactly that mutation and all 359
		// tests stayed green.
		$settings = array( 'auto_detect' => true );

		foreach ( RestAPI::LEGACY_SETTING_KEYS as $legacy_key ) {
			$settings[ $legacy_key ] = 'sk-live-should-never-leave-the-database';
		}

		$GLOBALS['__mhmcs_test_options']['mhmcs_settings'] = $settings;

		$api  = $this->create_api();
		$data = $api->get_settings()->get_data();

		foreach ( RestAPI::LEGACY_SETTING_KEYS as $legacy_key ) {
			$this->assertArrayNotHasKey(
				$legacy_key,
				$data,
				"GET /settings returned the retired key '{$legacy_key}'."
			);
		}

		$this->assertSame(
			'sk-live-should-never-leave-the-database',
			$GLOBALS['__mhmcs_test_options']['mhmcs_settings']['provider_api_key'],
			'Reading settings must not rewrite the option; the read path filters its response only.'
		);

		$this->assertTrue( $data['auto_detect'], 'Live settings must still be returned.' );
	}

	/**
	 * 🔴 The rounding half of the same call, and it needs its own row.
	 *
	 * The test above pins that `sample_to` is the CONVERTED amount rather than
	 * the bare base amount — but its fixture is `rounding => disabled`, so
	 * `convert()` and `convert_with_rounding()` return the same number for it.
	 * An independent review swapped `convert_with_rounding()` for `convert()`
	 * in `build_preview()` and every gate stayed green: unit, jest and
	 * integration alike. The panel would then have advertised a price the
	 * store does not charge, which is the exact class this round exists to
	 * remove.
	 *
	 * 100 * 0.5 = 50.00, then nearest-1 and subtract 0.01 = 49.99. The two
	 * methods disagree here, which is the whole point of the fixture.
	 *
	 * @return void
	 */
	public function test_the_preview_sample_to_applies_rounding_not_just_conversion(): void {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array(
						'code'     => 'EUR',
						'rate'     => array( 'type' => 'manual', 'value' => 0.5 ),
						'fee'      => array( 'type' => 'none', 'value' => 0 ),
						'rounding' => array( 'type' => 'nearest', 'value' => 1, 'subtract' => 0.01 ),
					),
				),
			)
		);

		$data = $api->preview_rates( $request )->get_data();

		$this->assertSame(
			'€49.99',
			$data['rates'][0]['sample_to'],
			'sample_to must come from convert_with_rounding(); €50.00 means the rounding rules were skipped.'
		);
	}

	/**
	 * 🔴 The unusable branch, pinned on both halves. A row with no rate has
	 * no honest sample: the converter hands the base amount back unchanged,
	 * and dressing that number in a foreign symbol is the defect
	 * FormatFilter exists to stop. Asserting only `usable` would leave the
	 * `sample_to` half of that ternary free to always render.
	 *
	 * @return void
	 */
	public function test_the_preview_marks_a_rateless_row_unusable_with_no_sample(): void {
		$api = $this->create_api();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array(
						'code' => 'EUR',
						'rate' => array( 'type' => 'manual', 'value' => 0 ),
					),
				),
			)
		);

		$data = $api->preview_rates( $request )->get_data();

		$this->assertFalse( $data['rates'][0]['usable'] );
		$this->assertSame( '', $data['rates'][0]['sample_to'] );
	}

	/**
	 * The brief's headline claim ("both methods return" the same shape) held
	 * only by construction -- GET and POST both delegate to build_preview().
	 * A future refactor that split the two builders could drift silently.
	 * Pinned at both levels: the envelope keys, and one row's keys, since a
	 * row-shape drift would not show up in the top-level comparison alone.
	 *
	 * @return void
	 */
	public function test_get_and_post_preview_share_one_response_shape(): void {
		$currency = $this->make_currency( 'EUR', 0.5 );
		$api      = $this->create_api( array( $currency ), 'USD' );

		$get_data = $api->get_rates_preview()->get_data();

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array( $currency ),
			)
		);
		$post_data = $api->preview_rates( $request )->get_data();

		$this->assertSame( array_keys( $get_data ), array_keys( $post_data ) );
		$this->assertNotEmpty( $get_data['rates'] );
		$this->assertNotEmpty( $post_data['rates'] );
		$this->assertSame( array_keys( $get_data['rates'][0] ), array_keys( $post_data['rates'][0] ) );
	}

	/**
	 * The brief required the same row cap on both handlers that accept a
	 * currency list; `test_an_oversized_currency_list_is_refused` only
	 * exercised `preview_rates()`, leaving `save_currencies()` unguarded.
	 *
	 * @return void
	 */
	public function test_an_oversized_currency_list_is_refused_by_save_currencies(): void {
		$api  = $this->create_api();
		// Derived from the constant, not written as a literal: the cap moved
		// from 100 to 500 once it was noticed that 100 sat BELOW the number of
		// currency codes WooCommerce offers, and a hardcoded 101 turned that
		// product fix into two red tests instead of a passing one.
		$rows = array_fill( 0, RestAPI::MAX_CURRENCY_ROWS + 1, array( 'code' => 'EUR' ) );

		$request = new \WP_REST_Request();
		$request->set_json_params( array( 'base_currency' => 'USD', 'currencies' => $rows ) );

		$this->assertSame( 400, $api->save_currencies( $request )->get_status() );
	}

	/**
	 * Make every write to the currency option fail, the way a database that
	 * has stopped accepting writes would.
	 *
	 * @return void
	 */
	private function make_the_currency_write_fail(): void {
		$GLOBALS['__mhmcs_test_option_write_fails'] = array( CurrencyStore::OPTION_KEY );
	}

	/**
	 * Queue one successful rates response for the next wp_remote_get().
	 *
	 * @return void
	 */
	private function queue_rates_response( array $rates ): void {
		$GLOBALS['__mhmcs_test_http_get_response'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode( array( 'rates' => $rates ) ),
		);
	}

	/**
	 * 🔴 A save that did not persist must not answer "success".
	 *
	 * `CurrencyStore::save()` has always returned a bool; this endpoint threw
	 * it away and printed `success => true` regardless. The shop owner sees
	 * "Saved", closes the panel, and the currencies are whatever they were
	 * before — the one failure mode a settings screen must never have, because
	 * the user's own memory becomes the only record that anything was lost.
	 *
	 * @return void
	 */
	public function test_save_currencies_does_not_report_success_when_the_write_fails(): void {
		$this->make_the_currency_write_fail();

		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array( $this->make_currency( 'EUR', 0.92 ) ),
			)
		);

		$response = $api->save_currencies( $request );
		$data     = $response->get_data();

		$this->assertSame( 500, $response->get_status(), 'A write that did not land is a server error, not a 200.' );
		$this->assertArrayNotHasKey( 'success', $data, 'Nothing succeeded, so nothing may claim it did.' );
	}

	/**
	 * The mirror, and the reason the check above cannot be written by reading
	 * `update_option()`'s return: pressing Save twice with no edits in between
	 * writes no row and must still answer success.
	 *
	 * Without this test, the fix for the case above turns every idempotent
	 * save into an HTTP 500 — a false negative traded for a false positive,
	 * which for a settings screen is the worse of the two.
	 *
	 * @return void
	 */
	public function test_save_currencies_reports_success_when_nothing_changed(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array( $this->make_currency( 'EUR', 0.92 ) ),
			)
		);

		$first = $api->save_currencies( $request );
		$this->assertSame( 200, $first->get_status(), 'Guard: the first save lands.' );

		$second = $api->save_currencies( $request );

		$this->assertSame( 200, $second->get_status(), 'An identical second save changes no row and is still a success.' );
		$this->assertTrue( $second->get_data()['success'] );
	}

	/**
	 * 🔴 A failed write must not advance the "last successful sync" stamp.
	 *
	 * `record_sync()` was called unconditionally, one line after the save. So
	 * a sync whose rates never reached the database still moved the clock the
	 * panel reads, and the panel then told the shop owner rates were synced
	 * moments ago while it was serving the old ones. The stamp is the only
	 * thing standing between "these rates are current" and "these rates are
	 * from whenever the last write actually worked".
	 *
	 * @return void
	 */
	public function test_sync_rates_does_not_record_a_sync_that_was_not_stored(): void {
		$this->queue_rates_response( array( 'EUR' => 0.9 ) );
		$this->make_the_currency_write_fail();

		$api      = $this->create_api( array( $this->make_currency( 'EUR', 0.5 ) ) );
		$response = $api->sync_rates();

		$this->assertArrayNotHasKey(
			RateProvider::LAST_SYNC_OPTION,
			$GLOBALS['__mhmcs_test_options'],
			'The rates were never stored, so no sync happened to record.'
		);

		$this->assertSame( 500, $response->get_status(), 'A sync that did not persist is not a success.' );
	}

	/**
	 * 🔴 A rate that JSON decoded to INF must not take the whole save down.
	 *
	 * Measured chain, not a hypothetical: `json_decode('{"value":1e309}')`
	 * yields `float(INF)`, the sanitiser cast it straight through, and
	 * `wp_json_encode()` refuses to encode a non-finite float — so
	 * `CurrencyStore::save()` returned false and NOTHING was stored. One
	 * unusable digit in one field discarded every other currency in the same
	 * request.
	 *
	 * The contract this feature already states for `decimals` is "corrected,
	 * and named". The numeric fields beside it were the only ones not keeping
	 * it: they cast whatever arrived.
	 *
	 * @return void
	 */
	public function test_a_non_finite_rate_is_corrected_and_named_instead_of_breaking_the_save(): void {
		$params = json_decode(
			'{"base_currency":"USD","currencies":[{"code":"EUR","enabled":true,"sort_order":0,'
			. '"rate":{"type":"manual","value":1e309},'
			. '"fee":{"type":"none","value":0},'
			. '"rounding":{"type":"disabled","value":0,"subtract":0},'
			. '"format":{"symbol":"E","position":"left","thousand_sep":",","decimal_sep":".","decimals":2}}]}',
			true
		);

		$this->assertTrue( is_infinite( $params['currencies'][0]['rate']['value'] ), 'Guard: the request really carries INF.' );

		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params( $params );

		$response = $api->save_currencies( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'The save must survive one unusable number.' );

		$stored = $data['currencies'][0]['rate']['value'];
		$this->assertTrue( is_finite( $stored ), 'A value that cannot be encoded must never reach the store.' );
		$this->assertSame( 0.0, $stored );

		$fields = array_column( $data['adjustments'], 'field' );
		$this->assertContains( 'rate', $fields, 'The correction has to be named — that is this feature\'s stated contract.' );
	}

	/**
	 * A rate that is not a number at all takes the same path: corrected to 0
	 * and named, rather than cast silently.
	 *
	 * `(float) 'abc'` is 0.0 — the same value a shop owner would get for
	 * "no rate yet", and indistinguishable from it once stored.
	 *
	 * @return void
	 */
	public function test_a_non_numeric_rate_is_corrected_and_named(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array_merge(
						$this->make_currency( 'EUR' ),
						array(
							'rate' => array(
								'type'  => 'manual',
								'value' => 'abc',
							),
						)
					),
				),
			)
		);

		$data = $api->save_currencies( $request )->get_data();

		$this->assertSame( 0.0, $data['currencies'][0]['rate']['value'] );
		$this->assertContains( 'rate', array_column( $data['adjustments'], 'field' ) );
	}

	/**
	 * A negative rate is corrected to 0 and named.
	 *
	 * Downstream is already safe — `Converter::has_usable_rate()` asks the raw
	 * rate first and answers false for anything at or below zero — so this is
	 * not about preventing a negative price. It is about what the panel shows
	 * afterwards: storing -3 leaves the shop owner looking at a rate the store
	 * silently refuses to use, with nothing saying why.
	 *
	 * @return void
	 */
	public function test_a_negative_rate_is_corrected_and_named(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array(
					array_merge(
						$this->make_currency( 'EUR' ),
						array(
							'rate' => array(
								'type'  => 'manual',
								'value' => -3,
							),
						)
					),
				),
			)
		);

		$data = $api->save_currencies( $request )->get_data();

		$this->assertSame( 0.0, $data['currencies'][0]['rate']['value'] );
		$this->assertContains( 'rate', array_column( $data['adjustments'], 'field' ) );
	}

	/**
	 * A non-finite FEE is corrected too — the encoder does not care which
	 * field the value came from.
	 *
	 * The fee keeps its sign, unlike the rate: a negative percentage fee is a
	 * margin the shop owner may legitimately set, and Converter documents the
	 * one value that destroys a rate (-100%) as a case it guards downstream.
	 * Correcting the sign here would overwrite a number they meant.
	 *
	 * @return void
	 */
	public function test_a_non_finite_fee_is_corrected_and_named_but_a_negative_one_is_kept(): void {
		$corrected = $this->save_currency_with_fee(
			array(
				'type'  => 'percentage',
				'value' => INF,
			)
		);

		$this->assertSame( 0.0, $corrected['fee']['value'], 'INF cannot be encoded, so it cannot be stored.' );

		$kept = $this->save_currency_with_fee(
			array(
				'type'  => 'percentage',
				'value' => -5,
			)
		);

		$this->assertSame( -5.0, $kept['fee']['value'], 'A negative percentage fee is a margin, not a mistake.' );
	}

	/**
	 * 🔴 Every correction the server names must be a sentence the panel can
	 * say.
	 *
	 * `note_adjustment()` is half a feature on its own. The contract this
	 * endpoint keeps — and states, in `ensure_currency_format()` — is
	 * "corrected, and NAMED": the shop owner typed something the store could
	 * not use, and the panel owes them the reason and the value that was
	 * stored instead. `describeAdjustment()` in App.jsx is the other half, a
	 * switch keyed on exactly these strings.
	 *
	 * Nothing connected the two. A reason added on the server fell through to
	 * the generic default, which names the field but not what happened to it
	 * — so a shop owner whose rate was refused read "the value for rate was
	 * adjusted before saving" and had no way to learn that it is now 0. The
	 * gap is invisible to both suites: the PHP side asserts the reason string,
	 * the panel renders whatever arrives, and neither one fails.
	 *
	 * The list is derived from the source rather than written down here, so a
	 * reason added tomorrow is covered without anyone remembering this test.
	 *
	 * @return void
	 */
	public function test_every_server_adjustment_reason_has_a_panel_sentence(): void {
		$php = file_get_contents( $this->plugin_file( 'src/Admin/RestAPI.php' ) );
		$jsx = file_get_contents( $this->plugin_file( 'admin-app/src/App.jsx' ) );

		$this->assertIsString( $php );
		$this->assertIsString( $jsx );

		/*
		 * 🔴 Where this scan STARTS, written down because the first version of
		 * it was wrong and passed for free. Reading only the third argument of
		 * note_adjustment() finds the reasons passed as literals — and misses
		 * every reason that travels through a variable, which is how
		 * sanitize_numeric() returns its own. Both shapes are read here:
		 *
		 *   note_adjustment( $code, 'rate', 'decimals_invalid', 2 )
		 *   return array( 'value' => $default, 'reason' => 'not_finite' )
		 */
		preg_match_all(
			"/note_adjustment\(\s*[^,]+,\s*[^,]+,\s*'([a-z0-9_]+)'/",
			$php,
			$literal
		);

		preg_match_all( "/'reason'\s*=>\s*'([a-z0-9_]+)'/", $php, $returned );

		$reasons = array_values( array_unique( array_merge( $literal[1], $returned[1] ) ) );

		$this->assertNotEmpty( $reasons, 'Guard: the extraction really found reasons — an empty list would pass for free.' );

		$this->assertContains(
			'not_finite',
			$reasons,
			'Guard: the scan reaches reasons returned through a variable, not only the ones written at the call.'
		);

		preg_match_all( "/case\s+'([a-z0-9_]+)'\s*:/", $jsx, $cases );
		$described = $cases[1];

		$missing = array_values( array_diff( $reasons, $described ) );

		$this->assertSame(
			array(),
			$missing,
			'These reasons reach the panel with no sentence of their own: ' . implode( ', ', $missing )
		);
	}

	/**
	 * 🔴 The settings half of the same class the currency save just closed.
	 *
	 * `save_settings()` discarded `update_option()`'s result and answered
	 * `success` regardless — the identical defect, in the identical file, one
	 * method away from the one that was fixed. An independent audit found it
	 * because the fix stopped at the two call sites a report had named.
	 *
	 * The shipped 1.3.1 changelog says "a settings save or a rate sync that did
	 * not persist is reported instead of being announced as a success". Until
	 * this passes, that sentence is a claim the code disproves.
	 *
	 * @return void
	 */
	public function test_save_settings_does_not_report_success_when_the_write_fails(): void {
		$GLOBALS['__mhmcs_test_option_write_fails'] = array( 'mhmcs_settings' );

		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'settings' => array(
					'show_flag' => false,
				),
			)
		);

		$response = $api->save_settings( $request );

		$this->assertSame( 500, $response->get_status(), 'A settings write that did not land is not a success.' );
		$this->assertArrayNotHasKey( 'success', $response->get_data() );
	}

	/**
	 * And the mirror, for the same reason it was needed on the currency side:
	 * saving settings that are already stored writes no row and must still be
	 * reported as a success.
	 *
	 * @return void
	 */
	public function test_save_settings_reports_success_when_nothing_changed(): void {
		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'settings' => array(
					'show_flag' => false,
				),
			)
		);

		$this->assertSame( 200, $api->save_settings( $request )->get_status(), 'Guard: the first save lands.' );
		$this->assertSame( 200, $api->save_settings( $request )->get_status(), 'An identical second save is still a success.' );
	}

	/**
	 * The save that ARMS the schedule must report the schedule it armed.
	 *
	 * The panel holds `next_sync` in state and seats it from GET /currencies at
	 * mount. Switching a manual shop to "Hourly" and saving schedules the event
	 * on the server, but the panel never asked again — so it kept the mount-time
	 * null and rendered "Automatic updates are switched on, but no update is
	 * scheduled. Re-save this setting to schedule one." The advice was a dead
	 * end: a second save re-read nothing either. Only a page reload cleared it.
	 *
	 * Reporting the armed schedule in the response is what closes it; the panel
	 * re-seats from the response the same way it already does for currencies.
	 *
	 * @return void
	 */
	public function test_save_settings_reports_the_schedule_it_armed(): void {
		unset( $GLOBALS['__mhmcs_test_cron']['mhmcs_update_rates'] );

		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params( array( 'rate_update_interval' => 'hourly' ) );

		$data = $api->save_settings( $request )->get_data();

		$this->assertArrayHasKey(
			'next_sync',
			$data,
			'The panel has no other source: it does not re-fetch after a save.'
		);
		$this->assertIsArray(
			$data['next_sync'],
			'A schedule was just armed, so this is the object form, not the null one.'
		);
		$this->assertSame(
			wp_next_scheduled( 'mhmcs_update_rates' ),
			$data['next_sync']['time'],
			'The reported time is the event that this very save scheduled.'
		);
		$this->assertStringContainsString(
			'wpdate(',
			$data['next_sync']['formatted'],
			'Absolute form comes from wp_date(), which applies the SITE timezone — same contract as GET /currencies.'
		);
	}

	/**
	 * Turning automatic updates OFF reports the absence, it does not go silent.
	 *
	 * Null is the shape GET /currencies already uses for "nothing scheduled";
	 * omitting the key instead would leave the panel showing the schedule it
	 * had just been told to cancel.
	 *
	 * @return void
	 */
	public function test_save_settings_reports_null_after_switching_to_manual(): void {
		$GLOBALS['__mhmcs_test_cron']['mhmcs_update_rates'] = 1787000000;

		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params( array( 'rate_update_interval' => 'manual' ) );

		$data = $api->save_settings( $request )->get_data();

		$this->assertArrayHasKey( 'next_sync', $data );
		$this->assertNull( $data['next_sync'], 'Manual means no promise, reported the same way GET /currencies reports it.' );
	}

	/**
	 * A save that did not touch the interval must not move the schedule.
	 *
	 * The panel POSTs the WHOLE settings object on every save, so `isset()` on
	 * the sanitised key is true every time once the key has ever been stored —
	 * the comment beside the code said "if rate_update_interval changed" while
	 * the code asked "if it was submitted". Consequences, all invisible to the
	 * suite until the cron stubs recorded their effect: a daily shop's anchor
	 * jumped to "now" whenever any unrelated toggle was saved, and because the
	 * event was re-armed at time(), the next visit spawned a full network sync.
	 *
	 * @return void
	 */
	public function test_save_settings_leaves_the_schedule_alone_when_the_interval_did_not_change(): void {
		$GLOBALS['__mhmcs_test_options']['mhmcs_settings']  = array( 'rate_update_interval' => 'daily' );
		$GLOBALS['__mhmcs_test_cron']['mhmcs_update_rates'] = 1787000000;

		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'rate_update_interval' => 'daily',
				'cache_compat'         => true,
			)
		);

		$api->save_settings( $request );

		$this->assertSame(
			1787000000,
			wp_next_scheduled( 'mhmcs_update_rates' ),
			'Saving an unrelated toggle must not re-anchor the rate schedule to now.'
		);
	}

	/**
	 * Negative control for the test above: a real change MUST re-arm.
	 *
	 * Without this, "never reschedule at all" would satisfy the previous test
	 * and the interval control would become decorative.
	 *
	 * @return void
	 */
	public function test_save_settings_rearms_the_schedule_when_the_interval_changes(): void {
		$GLOBALS['__mhmcs_test_options']['mhmcs_settings']  = array( 'rate_update_interval' => 'daily' );
		$GLOBALS['__mhmcs_test_cron']['mhmcs_update_rates'] = 1787000000;

		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params( array( 'rate_update_interval' => 'hourly' ) );

		$api->save_settings( $request );

		$this->assertNotSame(
			1787000000,
			wp_next_scheduled( 'mhmcs_update_rates' ),
			'A changed interval re-arms the event.'
		);
		$this->assertSame(
			'hourly',
			$GLOBALS['__mhmcs_test_cron_recurrence']['mhmcs_update_rates'] ?? null,
			'And re-arms it with the interval that was actually chosen.'
		);
	}

	/**
	 * Second negative control: "unchanged" must not mean "leave it broken".
	 *
	 * Narrowing the reschedule to a changed value can open the opposite defect
	 * — the stored setting says "daily" but no event exists, because the plugin
	 * was deactivated and reactivated, or another tool cleared the cron. Under
	 * a pure did-it-change test the shop would save, see "daily" on screen, and
	 * never sync again; the one action a user would take to fix it is exactly
	 * the one that would be skipped.
	 *
	 * The question this locks is the same one OptionWriter::write() answers for
	 * options: not "did the input change" but "is the desired state real".
	 *
	 * @return void
	 */
	public function test_save_settings_rearms_a_recurring_interval_whose_event_went_missing(): void {
		$GLOBALS['__mhmcs_test_options']['mhmcs_settings'] = array( 'rate_update_interval' => 'daily' );
		unset( $GLOBALS['__mhmcs_test_cron']['mhmcs_update_rates'] );

		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params( array( 'rate_update_interval' => 'daily' ) );

		$api->save_settings( $request );

		$this->assertIsInt(
			wp_next_scheduled( 'mhmcs_update_rates' ),
			'The stored setting promises a recurring sync; a save must make that promise true.'
		);
		$this->assertSame(
			'daily',
			$GLOBALS['__mhmcs_test_cron_recurrence']['mhmcs_update_rates'] ?? null,
			'Healed with the stored interval, not with a default.'
		);
	}

	/**
	 * The same invariant in the other direction: manual means nothing armed.
	 *
	 * A shop can hold a scheduled event while its stored interval reads
	 * "manual" — an older version armed it, or the setting was changed by a
	 * route that did not clear the hook. Saving is the moment to reconcile,
	 * and skipping because the value did not change would leave the rates
	 * updating themselves on a shop that asked them not to.
	 *
	 * @return void
	 */
	public function test_save_settings_clears_a_lingering_event_when_the_stored_interval_is_manual(): void {
		$GLOBALS['__mhmcs_test_options']['mhmcs_settings']  = array( 'rate_update_interval' => 'manual' );
		$GLOBALS['__mhmcs_test_cron']['mhmcs_update_rates'] = 1787000000;

		$api     = $this->create_api();
		$request = new \WP_REST_Request();
		$request->set_json_params( array( 'rate_update_interval' => 'manual' ) );

		$api->save_settings( $request );

		$this->assertFalse(
			wp_next_scheduled( 'mhmcs_update_rates' ),
			'"Manual only" is a promise too: nothing stays armed behind it.'
		);
	}

	/**
	 * Save one currency with no format block at all and return what the
	 * sanitiser filled in — the exact path a newly added currency takes.
	 *
	 * @param string $code Currency code.
	 * @return array<string, mixed> The stored format.
	 */
	private function format_filled_in_for( string $code ): array {
		$api      = $this->create_api();
		$currency = $this->make_currency( $code );

		unset( $currency['format'] );

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array( $currency ),
			)
		);

		return $api->save_currencies( $request )->get_data()['currencies'][0]['format'];
	}

	/**
	 * 🔴 A currency that has no minor unit must not be given two decimals.
	 *
	 * `ensure_currency_format()` filled in a flat 2 for anything that arrived
	 * without a format block, which is every currency the moment it is added in
	 * the panel. For the yen that produces "¥1,234.00" — a shape the currency
	 * does not have, on every price in the shop, until somebody notices and
	 * edits it by hand.
	 *
	 * WooCommerce cannot answer this: its `currency_minor_unit` is
	 * `wc_get_price_decimals()`, the shop's single setting, because WooCommerce
	 * assumes one currency. A plugin that displays several has to carry the
	 * ISO 4217 minor units itself.
	 *
	 * @return void
	 */
	public function test_a_zero_decimal_currency_is_filled_in_with_zero_decimals(): void {
		$this->assertSame( 0, $this->format_filled_in_for( 'JPY' )['decimals'], 'The yen has no minor unit.' );
		$this->assertSame( 0, $this->format_filled_in_for( 'KRW' )['decimals'], 'Nor does the won.' );
		$this->assertSame( 0, $this->format_filled_in_for( 'VND' )['decimals'], 'Nor the dong.' );
	}

	/**
	 * The other end of the same table: three-decimal currencies.
	 *
	 * Included because a list written for the zero case alone is a list whose
	 * author only checked one direction — and the dinar is wrong by a factor of
	 * ten in the direction that undercharges.
	 *
	 * @return void
	 */
	public function test_a_three_decimal_currency_is_filled_in_with_three_decimals(): void {
		$this->assertSame( 3, $this->format_filled_in_for( 'KWD' )['decimals'], 'The Kuwaiti dinar has three.' );
		$this->assertSame( 3, $this->format_filled_in_for( 'BHD' )['decimals'], 'So does the Bahraini dinar.' );
	}

	/**
	 * Negative control: the ordinary case must not move.
	 *
	 * Two decimals is right for almost every currency, and a table that quietly
	 * changed the common case would be a far worse regression than the one it
	 * fixed.
	 *
	 * @return void
	 */
	public function test_an_ordinary_currency_still_gets_two_decimals(): void {
		$this->assertSame( 2, $this->format_filled_in_for( 'EUR' )['decimals'] );
		$this->assertSame( 2, $this->format_filled_in_for( 'GBP' )['decimals'] );
		$this->assertSame( 2, $this->format_filled_in_for( 'TRY' )['decimals'] );
	}

	/**
	 * A shop owner's own choice outranks the table.
	 *
	 * The default only fills a gap. Someone who deliberately shows the yen with
	 * two decimals keeps them — this is a default, not a rule.
	 *
	 * @return void
	 */
	public function test_a_submitted_decimal_count_is_not_overridden_by_the_table(): void {
		$api      = $this->create_api();
		$currency = $this->make_currency( 'JPY' );

		$currency['format']['decimals'] = 2;

		$request = new \WP_REST_Request();
		$request->set_json_params(
			array(
				'base_currency' => 'USD',
				'currencies'    => array( $currency ),
			)
		);

		$saved = $api->save_currencies( $request )->get_data()['currencies'][0];

		$this->assertSame( 2, $saved['format']['decimals'] );
	}
}
