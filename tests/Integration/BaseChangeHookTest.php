<?php
/**
 * Integration tests: WooCommerce's base currency changing stamps the old base
 * on rows that lack one and queues one resync that no rate-interval setting
 * can delete.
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

/**
 * Class BaseChangeHookTest
 */
class BaseChangeHookTest extends MhmcsIntegrationTestCase {

	/**
	 * Clear the queue and the sync record this suite touches.
	 *
	 * @return void
	 */
	public function tear_down() {
		wp_clear_scheduled_hook( BaseChangeWatcher::RESYNC_HOOK );
		delete_option( RateProvider::LAST_SYNC_OPTION );
		delete_option( 'mhmcs_settings' );

		parent::tear_down();
	}

	/**
	 * Write the stored option directly and refresh the shared store.
	 *
	 * @param string                           $base Stored base.
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @return void
	 */
	private function seed_store( string $base, array $rows ): void {
		update_option(
			CurrencyStore::OPTION_KEY,
			(string) wp_json_encode(
				array(
					'base_currency' => $base,
					'currencies'    => $rows,
				)
			)
		);
		Plugin::currency_store()->load();
		wp_clear_scheduled_hook( BaseChangeWatcher::RESYNC_HOOK );
	}

	/**
	 * Build a row.
	 *
	 * @param string      $code Code.
	 * @param string      $type auto|manual.
	 * @param string|null $base Stamp, or null for none.
	 * @return array<string, mixed>
	 */
	private function row( string $code, string $type, ?string $base ): array {
		$rate = array(
			'type'  => $type,
			'value' => 0.9,
		);

		if ( null !== $base ) {
			$rate['base'] = $base;
		}

		return array(
			'code'    => $code,
			'enabled' => true,
			'rate'    => $rate,
		);
	}

	/**
	 * Stored rows keyed by code.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function stored_rows(): array {
		$data = json_decode( (string) get_option( CurrencyStore::OPTION_KEY ), true );
		$out  = array();

		foreach ( $data['currencies'] as $row ) {
			$out[ $row['code'] ] = $row;
		}

		return $out;
	}

	/**
	 * A WooCommerce settings save stamps the old base and queues one resync.
	 *
	 * @return void
	 */
	public function test_wc_settings_save_fires_and_stamps_old_base(): void {
		$this->seed_store( 'USD', array( $this->row( 'EUR', 'manual', null ) ) );

		update_option( 'woocommerce_currency', 'TRY' );

		$rows = $this->stored_rows();

		$this->assertSame( 'USD', $rows['EUR']['rate']['base'] );
		$this->assertNotFalse( wp_next_scheduled( BaseChangeWatcher::RESYNC_HOOK ) );
		$this->assertSame( 'USD', Plugin::currency_store()->get_currency( 'EUR' )['rate']['base'], 'The shared store was refreshed in place.' );
	}

	/**
	 * A case-only change is not a change.
	 *
	 * @return void
	 */
	public function test_case_only_change_does_nothing(): void {
		update_option( 'woocommerce_currency', 'usd' );
		$this->seed_store( 'USD', array( $this->row( 'EUR', 'manual', null ) ) );
		$before = get_option( CurrencyStore::OPTION_KEY );

		update_option( 'woocommerce_currency', 'USD' );

		$this->assertSame( $before, get_option( CurrencyStore::OPTION_KEY ) );
		$this->assertFalse( wp_next_scheduled( BaseChangeWatcher::RESYNC_HOOK ) );
	}

	/**
	 * R5: an unstamped auto row takes the last sync's base, not the old base.
	 *
	 * @return void
	 */
	public function test_unstamped_auto_row_gets_last_sync_base_not_old(): void {
		$this->seed_store( 'USD', array( $this->row( 'EUR', 'auto', null ) ) );
		update_option(
			RateProvider::LAST_SYNC_OPTION,
			array(
				'time' => 1700000000,
				'base' => 'GBP',
			)
		);

		update_option( 'woocommerce_currency', 'TRY' );

		$this->assertSame( 'GBP', $this->stored_rows()['EUR']['rate']['base'] );
	}

	/**
	 * F1: the single event survives the clean-up of the recurring hook that `manual` triggers.
	 *
	 * @return void
	 */
	public function test_single_resync_survives_manual_interval_init(): void {
		update_option( 'mhmcs_settings', array( 'rate_update_interval' => 'manual' ) );
		$this->seed_store( 'USD', array( $this->row( 'EUR', 'manual', null ) ) );

		update_option( 'woocommerce_currency', 'TRY' );

		// What Plugin::initialize_services() (init:2) and RestAPI's schedule
		// reconcile both do when the interval is `manual`. Re-running
		// initialize_services() itself inside a test re-registers every hook
		// and replaces the shared services, so the call is made directly.
		wp_clear_scheduled_hook( RateProvider::CRON_HOOK );

		$this->assertNotFalse(
			wp_next_scheduled( BaseChangeWatcher::RESYNC_HOOK ),
			'The init clean-up of the recurring hook deleted the resync event.'
		);
	}

	/**
	 * A to B to A with no sync in between leaves every row usable again.
	 *
	 * @return void
	 */
	public function test_round_trip_base_change_without_sync_restores_rows(): void {
		$this->seed_store(
			'USD',
			array(
				$this->row( 'EUR', 'manual', null ),
				$this->row( 'GBP', 'auto', null ),
			)
		);

		update_option( 'woocommerce_currency', 'TRY' );
		update_option( 'woocommerce_currency', 'USD' );

		$converter = new Converter( Plugin::currency_store() );
		$rows      = $this->stored_rows();

		foreach ( array( 'EUR', 'GBP' ) as $code ) {
			$this->assertFalse( $converter->is_stale_base( $code ), $code . ' still stale after returning to the original base.' );
			$this->assertSame( 'USD', $rows[ $code ]['rate']['base'] );
		}
	}

	/**
	 * G6: inside switch_to_blog only the target blog is written, and a blog
	 * without the option is left alone.
	 *
	 * @return void
	 */
	public function test_switch_to_blog_writes_only_target_and_skips_blog_without_option(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}

		$home   = get_current_blog_id();
		$other  = self::factory()->blog->create();
		$bare   = self::factory()->blog->create();
		$stamp  = static fn( array $r ): string => (string) ( $r['rate']['base'] ?? '' );
		$mk_row = fn() => $this->row( 'EUR', 'manual', null );

		$this->seed_store( 'USD', array( $mk_row() ) );
		$home_before = get_option( CurrencyStore::OPTION_KEY );

		switch_to_blog( $other );
		update_option( 'woocommerce_currency', 'USD' );
		update_option(
			CurrencyStore::OPTION_KEY,
			(string) wp_json_encode(
				array(
					'base_currency' => 'USD',
					'currencies'    => array( $mk_row() ),
				)
			)
		);
		update_option( 'woocommerce_currency', 'TRY' );
		$other_rows = json_decode( (string) get_option( CurrencyStore::OPTION_KEY ), true )['currencies'];
		restore_current_blog();

		switch_to_blog( $bare );
		update_option( 'woocommerce_currency', 'USD' );
		update_option( 'woocommerce_currency', 'TRY' );
		$bare_option = get_option( CurrencyStore::OPTION_KEY, null );
		restore_current_blog();

		$this->assertSame( $home, get_current_blog_id() );
		$this->assertSame( 'USD', $stamp( $other_rows[0] ), 'The target blog row was stamped.' );
		$this->assertNull( $bare_option, 'A blog without the option got one written.' );
		$this->assertSame( $home_before, get_option( CurrencyStore::OPTION_KEY ), 'The home blog was written by a switched-blog update.' );
	}

	/**
	 * Uninstall clears the single event too.
	 *
	 * @return void
	 */
	public function test_uninstall_clears_resync_hook(): void {
		wp_schedule_single_event( time() + 60, BaseChangeWatcher::RESYNC_HOOK );
		$this->assertNotFalse( wp_next_scheduled( BaseChangeWatcher::RESYNC_HOOK ) );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'mhm-currency-switcher/mhm-currency-switcher.php' );
		}

		include dirname( __DIR__, 2 ) . '/uninstall.php';

		$this->assertFalse( wp_next_scheduled( BaseChangeWatcher::RESYNC_HOOK ) );
	}
}
