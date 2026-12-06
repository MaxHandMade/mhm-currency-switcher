<?php
/**
 * Integration tests: the panel's REST endpoints own the rate base stamp
 * (save rules, confirm-rate route, decorated reads, preview).
 *
 * @package MhmCurrencySwitcher\Tests\Integration
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Integration;

use MhmCurrencySwitcher\Core\BaseChangeWatcher;
use MhmCurrencySwitcher\Core\Converter;
use MhmCurrencySwitcher\Core\CurrencyStore;
use MhmCurrencySwitcher\Core\RateProvider;
use MhmCurrencySwitcher\Plugin;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Class BaseChangeRestTest
 */
class BaseChangeRestTest extends MhmcsIntegrationTestCase {

	/**
	 * The base-mismatch message.
	 *
	 * @var string
	 */
	private const MSG_BASE = 'The base currency changed after this page was opened. Reload the page.';

	/**
	 * Clean up schedules, options and the current user.
	 *
	 * @return void
	 */
	public function tear_down() {
		wp_clear_scheduled_hook( BaseChangeWatcher::RESYNC_HOOK );
		delete_option( RateProvider::LAST_SYNC_OPTION );
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * Build a row.
	 *
	 * @param string      $code    Code.
	 * @param string      $type    auto|manual.
	 * @param float       $value   Rate value.
	 * @param string|null $base    Stamp, or null for none.
	 * @param bool        $enabled Enabled flag.
	 * @return array<string, mixed>
	 */
	private function row( string $code, string $type, float $value, ?string $base, bool $enabled = true ): array {
		$rate = array(
			'type'  => $type,
			'value' => $value,
		);

		if ( null !== $base ) {
			$rate['base'] = $base;
		}

		return array(
			'code'     => $code,
			'enabled'  => $enabled,
			'rate'     => $rate,
			'fee'      => array(
				'type'  => 'none',
				'value' => 0.0,
			),
			'rounding' => array(
				'type'     => 'disabled',
				'value'    => 0.0,
				'subtract' => 0.0,
			),
			'format'   => array(
				'symbol'       => $code,
				'decimals'     => 2,
				'decimal_sep'  => '.',
				'thousand_sep' => ',',
				'position'     => 'left',
			),
		);
	}

	/**
	 * Set the WooCommerce base (firing the watcher), THEN write the stored
	 * option and reload the shared store, so the watcher's own stamping does
	 * not touch the seeded rows.
	 *
	 * @param string                           $wc_base     WooCommerce base.
	 * @param string                           $stored_base Option's base_currency.
	 * @param array<int, array<string, mixed>> $rows        Rows.
	 * @return void
	 */
	private function seed( string $wc_base, string $stored_base, array $rows ): void {
		update_option( 'woocommerce_currency', $wc_base );
		update_option(
			CurrencyStore::OPTION_KEY,
			(string) wp_json_encode(
				array(
					'base_currency' => $stored_base,
					'currencies'    => $rows,
				)
			)
		);
		Plugin::currency_store()->load();
		wp_clear_scheduled_hook( BaseChangeWatcher::RESYNC_HOOK );
	}

	/**
	 * The stored option as written.
	 *
	 * @return string
	 */
	private function raw_option(): string {
		return (string) get_option( CurrencyStore::OPTION_KEY );
	}

	/**
	 * Stored rows keyed by code.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function stored_rows(): array {
		$data = json_decode( $this->raw_option(), true );
		$out  = array();

		foreach ( $data['currencies'] as $row ) {
			$out[ $row['code'] ] = $row;
		}

		return $out;
	}

	/**
	 * Dispatch a JSON request as the given user.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $route  Route.
	 * @param array<string, mixed> $body   JSON body (ignored for GET).
	 * @param int|null             $user   User ID, admin by default.
	 * @return WP_REST_Response
	 */
	private function dispatch( string $method, string $route, array $body = array(), ?int $user = null ): WP_REST_Response {
		wp_set_current_user( $user ?? self::$admin_id );

		$request = new WP_REST_Request( $method, $route );

		if ( 'GET' !== $method ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
		}

		$response = rest_ensure_response( rest_do_request( $request ) );

		wp_set_current_user( 0 );

		return $response;
	}

	/**
	 * Save a client list through the panel route.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows as the client sends them.
	 * @param string|null                      $base Body base, or null to omit.
	 * @return WP_REST_Response
	 */
	private function save( array $rows, ?string $base ): WP_REST_Response {
		$body = array( 'currencies' => $rows );

		if ( null !== $base ) {
			$body['base_currency'] = $base;
		}

		return $this->dispatch( 'POST', '/mhmcs/v1/currencies', $body );
	}

	/**
	 * R3: a tab opened before the base changed cannot save over it.
	 *
	 * @return void
	 */
	public function test_stale_tab_save_is_refused(): void {
		$this->seed( 'EUR', 'EUR', array( $this->row( 'GBP', 'manual', 0.8, 'EUR' ) ) );
		$before = $this->raw_option();

		$response = $this->save( array( $this->row( 'GBP', 'manual', 0.5, null ) ), 'USD' );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( self::MSG_BASE, $response->get_data()['message'] );
		$this->assertSame( $before, $this->raw_option(), 'A refused save must write nothing.' );
	}

	/**
	 * A body without base_currency (older client) is accepted and stamped
	 * with the server's base.
	 *
	 * @return void
	 */
	public function test_save_without_body_base_is_accepted(): void {
		$this->seed( 'EUR', 'EUR', array() );

		$response = $this->save( array( $this->row( 'GBP', 'manual', 0.8, null ) ), null );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'EUR', $this->stored_rows()['GBP']['rate']['base'] );
	}

	/**
	 * A row that is not stored yet takes the server base, whatever the client
	 * claims.
	 *
	 * @return void
	 */
	public function test_new_row_is_stamped_with_server_base(): void {
		$this->seed( 'EUR', 'EUR', array() );

		$response = $this->save( array( $this->row( 'GBP', 'auto', 0.8, 'JPY' ) ), 'EUR' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'EUR', $this->stored_rows()['GBP']['rate']['base'] );
	}

	/**
	 * K3: changing a manual value and saving counts as entering it against
	 * the current base. The stored side is a string (old data) to prove both
	 * sides are compared as floats.
	 *
	 * @return void
	 */
	public function test_manual_value_change_restamps(): void {
		$stored                  = $this->row( 'GBP', 'manual', 0.8, 'USD' );
		$stored['rate']['value'] = '0.8';
		$untouched               = $this->row( 'CHF', 'manual', 0.9, 'USD' );
		$untouched_stored        = $untouched;
		$untouched_stored['rate']['value'] = '0.9';

		$this->seed( 'EUR', 'EUR', array( $stored, $untouched_stored ) );

		$this->save(
			array(
				$this->row( 'GBP', 'manual', 0.85, null ),
				$this->row( 'CHF', 'manual', 0.9, null ),
			),
			'EUR'
		);

		$rows = $this->stored_rows();
		$this->assertSame( 'EUR', $rows['GBP']['rate']['base'], 'A changed manual value is re-stamped.' );
		$this->assertSame( 'USD', $rows['CHF']['rate']['base'], 'The same value as a string is not a change.' );
	}

	/**
	 * R2: flipping the type does not refresh a stamped row.
	 *
	 * @return void
	 */
	public function test_type_flip_keeps_stamp(): void {
		$this->seed( 'EUR', 'EUR', array( $this->row( 'GBP', 'auto', 0.8, 'USD' ) ) );

		$this->save( array( $this->row( 'GBP', 'manual', 0.8, null ) ), 'EUR' );

		$row = $this->stored_rows()['GBP'];
		$this->assertSame( 'manual', $row['rate']['type'] );
		$this->assertSame( 'USD', $row['rate']['base'] );
	}

	/**
	 * A1: an unstamped 2.4.0 auto row whose rate came from a USD sync keeps
	 * USD when flipped to manual. Derived from the STORED type (auto →
	 * last_sync), not the client's (manual → witness, which is EUR here).
	 *
	 * @return void
	 */
	public function test_type_flip_on_unstamped_stale_row_keeps_old_base(): void {
		update_option(
			RateProvider::LAST_SYNC_OPTION,
			array(
				'time' => time(),
				'base' => 'USD',
			)
		);
		$this->seed( 'EUR', 'EUR', array( $this->row( 'GBP', 'auto', 0.8, null ) ) );

		$this->save( array( $this->row( 'GBP', 'manual', 0.8, null ) ), 'EUR' );

		$row = $this->stored_rows()['GBP'];
		$this->assertSame( 'manual', $row['rate']['type'] );
		$this->assertSame( 'USD', $row['rate']['base'], 'The flip fell back to the witness and laundered the stale rate.' );
		$this->assertFalse( ( new Converter( Plugin::currency_store() ) )->has_usable_rate( 'GBP' ) );
	}

	/**
	 * A row nobody touched comes back exactly as it was stored.
	 *
	 * @return void
	 */
	public function test_untouched_row_round_trips_bit_identical(): void {
		$stored                         = $this->row( 'GBP', 'auto', 0.8, 'EUR' );
		$stored['rate']['updated_at']   = 1700000000;
		$stored['rate']['missed']       = 'EUR';
		$stored['sort_order']           = 0;

		$this->seed( 'EUR', 'EUR', array( $stored ) );
		$before = $this->stored_rows()['GBP'];

		// What the panel echoes back: the GET row, flags included.
		$get  = $this->dispatch( 'GET', '/mhmcs/v1/currencies' )->get_data();
		$echo = $get['currencies'][0];

		$this->save( array( $echo ), 'EUR' );

		// Same keys, values and types. Key ORDER inside `rate` may differ (the
		// sanitiser drops base/missed and the save re-attaches them), which
		// JSON readers do not see.
		$this->assertSame( self::canonical( $before ), self::canonical( $this->stored_rows()['GBP'] ) );
	}

	/**
	 * Flipping a row that carries a `missed` mark to Manual must not carry the
	 * mark onto the now-manual row.
	 *
	 * @return void
	 */
	public function test_flip_to_manual_drops_the_missed_mark(): void {
		$stored                   = $this->row( 'GBP', 'auto', 0.8, 'EUR' );
		$stored['rate']['missed'] = 'EUR';
		$this->seed( 'EUR', 'EUR', array( $stored ) );

		$this->save( array( $this->row( 'GBP', 'manual', 0.8, null ) ), 'EUR' );

		$row = $this->stored_rows()['GBP'];
		$this->assertSame( 'manual', $row['rate']['type'] );
		$this->assertArrayNotHasKey( 'missed', $row['rate'] );
	}

	/**
	 * Recursively key-sort an array.
	 *
	 * @param array<string, mixed> $value Array.
	 * @return array<string, mixed>
	 */
	private static function canonical( array $value ): array {
		ksort( $value );

		foreach ( $value as $key => $item ) {
			if ( is_array( $item ) ) {
				$value[ $key ] = self::canonical( $item );
			}
		}

		return $value;
	}

	/**
	 * G4: the save answers with the re-read list, flags and base_change.
	 *
	 * @return void
	 */
	public function test_save_response_carries_status_fields(): void {
		$this->seed( 'EUR', 'EUR', array( $this->row( 'GBP', 'manual', 0.8, 'USD' ) ) );

		$data = $this->save( array( $this->row( 'GBP', 'manual', 0.8, 'EUR' ) ), 'EUR' )->get_data();

		$this->assertTrue( $data['success'] );
		$this->assertArrayHasKey( 'adjustments', $data );
		$row = $data['currencies'][0];
		$this->assertSame( 'USD', $row['rate']['base'], 'The client stamp must not reach storage or the response.' );
		$this->assertTrue( $row['stale_base'] );
		$this->assertSame( 'USD', $row['rate_base'] );
		$this->assertNull( $row['missed'] );
		$this->assertSame(
			array(
				'from'         => 'USD',
				'to'           => 'EUR',
				'stale'        => array( 'GBP' ),
				'manual_stale' => array( 'GBP' ),
				'pending_auto' => array(),
			),
			$data['base_change']
		);
	}

	/**
	 * Confirm-rate body for GBP.
	 *
	 * @param string $base  Base.
	 * @param float  $value Value.
	 * @param string $code  Code.
	 * @return array<string, mixed>
	 */
	private function confirm_body( string $base = 'EUR', float $value = 0.8, string $code = 'GBP' ): array {
		return array(
			'code'  => $code,
			'base'  => $base,
			'value' => $value,
		);
	}

	/**
	 * A subscriber cannot confirm.
	 *
	 * @return void
	 */
	public function test_confirm_requires_manage_woocommerce(): void {
		$this->seed( 'EUR', 'EUR', array( $this->row( 'GBP', 'manual', 0.8, 'USD' ) ) );
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		$response = $this->dispatch( 'POST', '/mhmcs/v1/currencies/confirm-rate', $this->confirm_body(), $subscriber );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'USD', $this->stored_rows()['GBP']['rate']['base'] );
	}

	/**
	 * Unknown row → 404; the hidden base row is not confirmable either.
	 *
	 * @return void
	 */
	public function test_confirm_unknown_row_is_404(): void {
		$this->seed( 'EUR', 'EUR', array( $this->row( 'GBP', 'manual', 0.8, 'USD' ), $this->row( 'EUR', 'manual', 1.1, 'USD' ) ) );

		$this->assertSame( 404, $this->dispatch( 'POST', '/mhmcs/v1/currencies/confirm-rate', $this->confirm_body( 'EUR', 0.8, 'CHF' ) )->get_status() );
		$this->assertSame( 404, $this->dispatch( 'POST', '/mhmcs/v1/currencies/confirm-rate', $this->confirm_body( 'EUR', 1.1, 'EUR' ) )->get_status() );
	}

	/**
	 * An automatic row is refreshed by syncing, not by confirming.
	 *
	 * @return void
	 */
	public function test_confirm_auto_row_is_refused(): void {
		$this->seed( 'EUR', 'EUR', array( $this->row( 'GBP', 'auto', 0.8, 'USD' ) ) );

		$response = $this->dispatch( 'POST', '/mhmcs/v1/currencies/confirm-rate', $this->confirm_body() );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'Automatic rates are updated by syncing.', $response->get_data()['message'] );
		$this->assertSame( 'USD', $this->stored_rows()['GBP']['rate']['base'] );
	}

	/**
	 * A row with no rate cannot be confirmed.
	 *
	 * @return void
	 */
	public function test_confirm_zero_rate_is_refused(): void {
		$this->seed( 'EUR', 'EUR', array( $this->row( 'GBP', 'manual', 0.0, 'USD' ) ) );

		$response = $this->dispatch( 'POST', '/mhmcs/v1/currencies/confirm-rate', $this->confirm_body( 'EUR', 0.0 ) );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'This currency has no rate yet.', $response->get_data()['message'] );
		$this->assertSame( 'USD', $this->stored_rows()['GBP']['rate']['base'] );
	}

	/**
	 * G3: the confirmed number must be the stored one.
	 *
	 * @return void
	 */
	public function test_confirm_value_mismatch_is_refused(): void {
		$this->seed( 'EUR', 'EUR', array( $this->row( 'GBP', 'manual', 0.8, 'USD' ) ) );

		$response = $this->dispatch( 'POST', '/mhmcs/v1/currencies/confirm-rate', $this->confirm_body( 'EUR', 0.81 ) );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'This rate has not been saved, or someone else changed it. Save first.', $response->get_data()['message'] );
		$this->assertSame( 'USD', $this->stored_rows()['GBP']['rate']['base'] );
	}

	/**
	 * R3 for the confirm route.
	 *
	 * @return void
	 */
	public function test_stale_tab_confirm_is_refused(): void {
		$this->seed( 'EUR', 'EUR', array( $this->row( 'GBP', 'manual', 0.8, 'USD' ) ) );
		$before = $this->raw_option();

		$response = $this->dispatch( 'POST', '/mhmcs/v1/currencies/confirm-rate', $this->confirm_body( 'USD' ) );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( self::MSG_BASE, $response->get_data()['message'] );
		$this->assertSame( $before, $this->raw_option() );
	}

	/**
	 * Success: only that row's `rate.base` changes; the answer is one row.
	 *
	 * @return void
	 */
	public function test_confirm_stamps_only_that_row(): void {
		$gbp                       = $this->row( 'GBP', 'manual', 0.8, 'USD' );
		$gbp['rate']['updated_at'] = 1700000000;
		$this->seed( 'EUR', 'EUR', array( $gbp, $this->row( 'CHF', 'manual', 0.9, 'USD' ) ) );
		$before = $this->stored_rows();

		$response = $this->dispatch( 'POST', '/mhmcs/v1/currencies/confirm-rate', $this->confirm_body( 'EUR', 0.8 ) );

		$this->assertSame( 200, $response->get_status() );

		$after                         = $this->stored_rows();
		$expected                      = $before;
		$expected['GBP']['rate']['base'] = 'EUR';
		$this->assertSame( $expected, $after, 'Only GBP rate.base may change.' );

		$data = $response->get_data();
		$this->assertArrayNotHasKey( 'currencies', $data );
		$this->assertSame( 'GBP', $data['row']['code'] );
		$this->assertFalse( $data['row']['stale_base'] );
		$this->assertSame( 'EUR', $data['row']['rate_base'] );
		$this->assertSame( array( 'CHF' ), $data['base_change']['stale'] );
	}

	/**
	 * R4: GET decorates rows and carries base_change; old fields stay.
	 *
	 * @return void
	 */
	public function test_get_currencies_decorates_rows_and_base_change(): void {
		$auto                   = $this->row( 'GBP', 'auto', 0.8, 'USD' );
		$auto['rate']['missed'] = 'EUR';
		$this->seed(
			'EUR',
			'EUR',
			array(
				$auto,
				$this->row( 'CHF', 'auto', 0.9, 'USD' ),
				$this->row( 'JPY', 'manual', 150.0, 'EUR' ),
			)
		);

		$data = $this->dispatch( 'GET', '/mhmcs/v1/currencies' )->get_data();

		$this->assertSame( 'EUR', $data['base_currency'] );
		$this->assertArrayHasKey( 'last_sync', $data );
		$this->assertArrayHasKey( 'next_sync', $data );

		$rows = array();
		foreach ( $data['currencies'] as $row ) {
			$rows[ $row['code'] ] = $row;
		}

		$this->assertTrue( $rows['GBP']['stale_base'] );
		$this->assertSame( 'USD', $rows['GBP']['rate_base'] );
		$this->assertSame( 'EUR', $rows['GBP']['missed'] );
		$this->assertFalse( $rows['JPY']['stale_base'] );
		$this->assertSame( 'EUR', $rows['JPY']['rate_base'] );
		$this->assertNull( $rows['JPY']['missed'] );

		$this->assertSame(
			array(
				'from'         => 'USD',
				'to'           => 'EUR',
				'stale'        => array( 'GBP', 'CHF' ),
				'manual_stale' => array(),
				'pending_auto' => array( 'CHF' ),
			),
			$data['base_change']
		);
	}

	/**
	 * Mixed stamps among stale rows give `from: null`.
	 *
	 * @return void
	 */
	public function test_mixed_stale_stamps_give_null_from(): void {
		$this->seed(
			'EUR',
			'EUR',
			array(
				$this->row( 'GBP', 'manual', 0.8, 'USD' ),
				$this->row( 'CHF', 'manual', 0.9, 'TRY' ),
			)
		);

		$data = $this->dispatch( 'GET', '/mhmcs/v1/currencies' )->get_data();

		$this->assertNull( $data['base_change']['from'] );
		$this->assertSame( array( 'GBP', 'CHF' ), $data['base_change']['manual_stale'] );
	}

	/**
	 * Review Focus 5: a disabled stale row shows its own flag but raises no
	 * warning.
	 *
	 * @return void
	 */
	public function test_disabled_stale_row_leaves_base_change_stale_empty(): void {
		$this->seed( 'EUR', 'EUR', array( $this->row( 'GBP', 'manual', 0.8, 'USD', false ) ) );

		$data = $this->dispatch( 'GET', '/mhmcs/v1/currencies' )->get_data();

		$this->assertTrue( $data['currencies'][0]['stale_base'] );
		$this->assertSame( array(), $data['base_change']['stale'] );
		$this->assertSame( array(), $data['base_change']['manual_stale'] );
		$this->assertNull( $data['base_change']['from'] );
	}

	/**
	 * The sync answer also carries the decorated list and base_change.
	 *
	 * @return void
	 */
	public function test_sync_response_carries_status_fields(): void {
		$this->seed(
			'EUR',
			'EUR',
			array(
				$this->row( 'GBP', 'auto', 0.8, 'USD' ),
				$this->row( 'CHF', 'auto', 0.9, 'USD' ),
			)
		);

		add_filter(
			'pre_http_request',
			static function () {
				return array(
					'headers'  => array(),
					'body'     => (string) wp_json_encode( array( 'rates' => array( 'GBP' => 0.85 ) ) ),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
		);

		$data = $this->dispatch( 'POST', '/mhmcs/v1/rates/sync' )->get_data();

		remove_all_filters( 'pre_http_request' );
		delete_transient( RateProvider::TRANSIENT_KEY_PREFIX . 'EUR' );

		$this->assertTrue( $data['success'] );
		$this->assertSame( array( 'CHF' ), $data['missed'] );
		$this->assertSame( array( 'CHF' ), $data['base_change']['stale'] );
		$this->assertSame( array(), $data['base_change']['pending_auto'], 'CHF was missed by this base: not pending.' );

		$rows = array();
		foreach ( $data['currencies'] as $row ) {
			$rows[ $row['code'] ] = $row;
		}
		$this->assertFalse( $rows['GBP']['stale_base'] );
		$this->assertTrue( $rows['CHF']['stale_base'] );
		$this->assertSame( 'EUR', $rows['CHF']['missed'] );
	}

	/**
	 * §5.4: the preview takes stamps from storage, so a client cannot make a
	 * stale row look sellable by sending a fresh stamp.
	 *
	 * @return void
	 */
	public function test_preview_uses_stored_stamp_not_client(): void {
		$this->seed( 'EUR', 'EUR', array( $this->row( 'GBP', 'manual', 0.8, 'USD' ) ) );

		$client                     = $this->row( 'GBP', 'manual', 0.8, 'EUR' );
		$client['rate_base']        = 'EUR';
		$client['stale_base']       = false;

		$data = $this->dispatch(
			'POST',
			'/mhmcs/v1/rates/preview',
			array(
				'base_currency' => 'EUR',
				'currencies'    => array( $client ),
			)
		)->get_data();

		$this->assertFalse( $data['rates'][0]['usable'], 'The client stamp made a stale row usable in the preview.' );
		$this->assertSame( '', $data['rates'][0]['sample_to'] );
	}

	/**
	 * The preview mirrors the save: a new row is judged against the current
	 * base, not derived from an old sync.
	 *
	 * @return void
	 */
	public function test_preview_treats_a_new_row_as_current(): void {
		update_option(
			RateProvider::LAST_SYNC_OPTION,
			array(
				'time' => time(),
				'base' => 'USD',
			)
		);
		$this->seed( 'EUR', 'EUR', array() );

		$data = $this->dispatch(
			'POST',
			'/mhmcs/v1/rates/preview',
			array(
				'base_currency' => 'EUR',
				'currencies'    => array( $this->row( 'GBP', 'auto', 0.8, null ) ),
			)
		)->get_data();

		$this->assertTrue( $data['rates'][0]['usable'] );
	}
}
