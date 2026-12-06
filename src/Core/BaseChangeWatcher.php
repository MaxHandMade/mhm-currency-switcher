<?php
/**
 * Reacts to WooCommerce's base currency changing.
 *
 * @package MhmCurrencySwitcher\Core
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Core;

use MhmCurrencySwitcher\Plugin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * BaseChangeWatcher: stamps the old base on rows that lack one, then queues
 * one rate resync.
 *
 * @since 2.4.1
 */
final class BaseChangeWatcher {

	/**
	 * Single-event hook for the resync.
	 *
	 * Deliberately NOT RateProvider::CRON_HOOK: the recurring hook is cleared
	 * wholesale whenever the interval is `manual`, which would delete this
	 * event too.
	 */
	const RESYNC_HOOK = 'mhmcs_resync_after_base_change';

	/**
	 * Blog the watcher was registered on.
	 *
	 * @var int
	 */
	private int $home_blog_id = 0;

	/**
	 * Register the hooks. Must run at plugins_loaded, not init.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->home_blog_id = get_current_blog_id();

		add_action( 'update_option_woocommerce_currency', array( $this, 'on_base_change' ), 10, 2 );
		add_action( self::RESYNC_HOOK, array( $this, 'run_resync' ) );
	}

	/**
	 * The WooCommerce base currency was updated.
	 *
	 * Uses a FRESH store, never the request's shared one: inside
	 * switch_to_blog() the shared instance holds another blog's data.
	 *
	 * @param mixed $old_value Previous value.
	 * @param mixed $new_value New value.
	 * @return void
	 */
	public function on_base_change( $old_value, $new_value ): void {
		if ( ! is_string( $old_value ) || ! is_string( $new_value ) ) {
			return;
		}

		$old = strtoupper( trim( $old_value ) );

		if ( strtoupper( trim( $new_value ) ) === $old ) {
			return;
		}

		$raw = get_option( CurrencyStore::OPTION_KEY, null );

		// The plugin never saved anything on this blog: write nothing.
		if ( null === $raw || '' === $raw ) {
			return;
		}

		$store = new CurrencyStore();
		$store->load();
		$store->materialize_rate_bases();

		$rows = array();

		foreach ( $store->get_currencies_raw() as $key => $row ) {
			if ( is_array( $row ) && isset( $row['rate'] ) && is_array( $row['rate'] )
				&& null === $store->effective_rate_base( $row ) ) {
				$row['rate']['base'] = $old;
			}

			$rows[ $key ] = $row;
		}

		$store->set_data( $store->get_base_currency(), $rows );
		$saved = $store->save();

		wp_schedule_single_event( time(), self::RESYNC_HOOK );

		// Refresh the shared store only after a write, and only on our own
		// blog: elsewhere the shared instance belongs to another blog.
		if ( $saved && get_current_blog_id() === $this->home_blog_id ) {
			Plugin::currency_store()->load();
		}
	}

	/**
	 * Run the one-off resync, the same way the recurring cron does.
	 *
	 * @return void
	 */
	public function run_resync(): void {
		$store = Plugin::currency_store();
		$store->load();

		Plugin::run_scheduled_rate_sync( $store, new RateProvider() );
	}
}
