<?php
/**
 * Integration tests: the admin notice shown while rates are based on an old
 * base currency (base-change protection, spec §6).
 *
 * @package MhmCurrencySwitcher\Tests\Integration
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Integration;

use MhmCurrencySwitcher\Admin\BaseChangeNotice;
use MhmCurrencySwitcher\Core\BaseChangeWatcher;
use MhmCurrencySwitcher\Core\Converter;
use MhmCurrencySwitcher\Core\CurrencyStore;
use MhmCurrencySwitcher\Plugin;

/**
 * Class BaseChangeNoticeTest
 */
class BaseChangeNoticeTest extends MhmcsIntegrationTestCase {

	/**
	 * Filters added by a test, removed in tear_down.
	 *
	 * @var array<int, array{0: string, 1: callable, 2: int}>
	 */
	private array $added = array();

	/**
	 * Clean up schedules, the screen and the current user.
	 *
	 * @return void
	 */
	public function tear_down() {
		wp_clear_scheduled_hook( BaseChangeWatcher::RESYNC_HOOK );
		wp_set_current_user( 0 );
		set_current_screen( 'front' );
		foreach ( $this->added as list( $hook, $cb, $prio ) ) {
			remove_filter( $hook, $cb, $prio );
		}
		$this->added = array();

		parent::tear_down();
	}

	/**
	 * Seed a store whose only enabled row is stamped with another base.
	 *
	 * @param string      $base  Store base (also WooCommerce's).
	 * @param string|null $stamp Row stamp, null for none.
	 * @param string      $code  Row code.
	 * @return void
	 */
	private function seed( string $base, ?string $stamp, string $code = 'GBP' ): void {
		update_option( 'woocommerce_currency', $base );

		$rate = array(
			'type'  => 'manual',
			'value' => 0.8,
		);
		if ( null !== $stamp ) {
			$rate['base'] = $stamp;
		}

		update_option(
			CurrencyStore::OPTION_KEY,
			(string) wp_json_encode(
				array(
					'base_currency' => $base,
					'currencies'    => array(
						array(
							'code'     => $code,
							'enabled'  => true,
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
						),
					),
				)
			)
		);
		Plugin::currency_store()->load();
		wp_clear_scheduled_hook( BaseChangeWatcher::RESYNC_HOOK );
	}

	/**
	 * Render the notice as a user on a screen and return the markup.
	 *
	 * @param int    $user   User ID.
	 * @param string $screen Screen id.
	 * @return string
	 */
	private function output( int $user, string $screen ): string {
		wp_set_current_user( $user );
		set_current_screen( $screen );

		$store  = Plugin::currency_store();
		$notice = new BaseChangeNotice( $store, new Converter( $store ) );

		ob_start();
		$notice->render();

		return (string) ob_get_clean();
	}

	/**
	 * A shop manager sees the notice on WooCommerce's settings screen.
	 *
	 * @return void
	 */
	public function test_renders_for_shop_manager_on_wc_settings(): void {
		$this->seed( 'EUR', 'USD' );
		$manager = self::factory()->user->create( array( 'role' => 'shop_manager' ) );

		$html = $this->output( $manager, 'woocommerce_page_wc-settings' );

		$this->assertStringContainsString( 'notice notice-error', $html );
		$this->assertStringContainsString( 'base currency changed: USD → EUR', $html );
		$this->assertStringContainsString( 'Your rates are still based on USD.', $html );
		$this->assertStringContainsString( 'admin.php?page=mhmcs-settings', $html );
		$this->assertStringNotContainsString( 'notice-dismiss', $html );
		$this->assertStringNotContainsString( 'is-dismissible', $html );
	}

	/**
	 * The plugin's own panel carries its own warning, so no notice there.
	 *
	 * @return void
	 */
	public function test_hidden_on_cs_panel_screen(): void {
		$this->seed( 'EUR', 'USD' );

		$this->assertSame( '', $this->output( self::$admin_id, 'woocommerce_page_mhmcs-settings' ) );
		$this->assertNotSame( '', $this->output( self::$admin_id, 'dashboard' ) );
	}

	/**
	 * The screen id the notice excludes is the one WordPress really assigns.
	 *
	 * @return void
	 */
	public function test_panel_screen_matches_the_real_hook_suffix(): void {
		global $menu, $submenu;
		$saved_menu    = $menu;
		$saved_submenu = $submenu;

		wp_set_current_user( self::$admin_id );

		// WooCommerce registers its top-level menu before this plugin's submenu.
		add_menu_page( 'WooCommerce', 'WooCommerce', 'manage_woocommerce', 'woocommerce' );

		$settings = new \MhmCurrencySwitcher\Admin\Settings();
		$settings->add_menu_page();
		$suffix = $settings->get_hook_suffix();

		$menu    = $saved_menu;
		$submenu = $saved_submenu;

		$this->assertStringEndsWith( BaseChangeNotice::PANEL_SCREEN_SUFFIX, $suffix );
	}

	/**
	 * Without manage_woocommerce nothing is shown.
	 *
	 * @return void
	 */
	public function test_hidden_for_subscriber(): void {
		$this->seed( 'EUR', 'USD' );
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		$this->assertSame( '', $this->output( $subscriber, 'dashboard' ) );
	}

	/**
	 * Once no enabled row is stale, the notice is gone: no option, no dismissal.
	 *
	 * @return void
	 */
	public function test_clears_itself_when_resolved(): void {
		$this->seed( 'EUR', 'USD' );
		$this->assertNotSame( '', $this->output( self::$admin_id, 'dashboard' ) );

		$this->seed( 'EUR', 'EUR' );
		$this->assertSame( '', $this->output( self::$admin_id, 'dashboard' ) );
	}

	/**
	 * With no single old base, the title names only the new one.
	 *
	 * @return void
	 */
	public function test_title_without_from(): void {
		$this->seed( 'EUR', 'USD' );

		// A second stale row with a different stamp makes the old base ambiguous.
		$data                          = json_decode( (string) get_option( CurrencyStore::OPTION_KEY ), true );
		$second                        = $data['currencies'][0];
		$second['code']                = 'CHF';
		$second['rate']['base']        = 'JPY';
		$data['currencies'][]          = $second;
		update_option( CurrencyStore::OPTION_KEY, (string) wp_json_encode( $data ) );
		Plugin::currency_store()->load();

		$html = $this->output( self::$admin_id, 'dashboard' );

		$this->assertStringContainsString( 'changed to EUR', $html );
		$this->assertStringNotContainsString( '→', $html );
		$this->assertStringNotContainsString( 'USD', $html );
		$this->assertStringNotContainsString( 'JPY', $html );
		$this->assertStringContainsString( 'Visitors see prices in EUR.', $html );
	}

	/**
	 * Text goes through esc_html and the link through esc_url.
	 *
	 * @return void
	 */
	public function test_output_escaped(): void {
		$this->seed( 'EUR', 'USD' );

		$text_filter = static function ( $translated, $text ) {
			return 'Go to currencies' === $text ? '<script>alert(1)</script>' : $translated;
		};
		$url_filter  = static function () {
			return 'https://example.test/x"><script>alert(2)</script>';
		};
		add_filter( 'gettext', $text_filter, 10, 2 );
		add_filter( 'admin_url', $url_filter, 10, 0 );
		$this->added[] = array( 'gettext', $text_filter, 10 );
		$this->added[] = array( 'admin_url', $url_filter, 10 );

		$html = $this->output( self::$admin_id, 'dashboard' );

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)', $html );
	}

	/**
	 * The pure decision.
	 *
	 * @return void
	 */
	public function test_should_render_is_pure(): void {
		$stale = array( 'stale' => array( 'GBP' ) );

		$this->assertTrue( BaseChangeNotice::should_render( true, 'dashboard', $stale ) );
		$this->assertTrue( BaseChangeNotice::should_render( true, null, $stale ) );
		$this->assertFalse( BaseChangeNotice::should_render( false, 'dashboard', $stale ) );
		$this->assertFalse( BaseChangeNotice::should_render( true, 'woocommerce_page_mhmcs-settings', $stale ) );
		// A translated parent menu title changes the prefix WordPress derives.
		$this->assertFalse( BaseChangeNotice::should_render( true, 'woocommerce-tr_page_mhmcs-settings', $stale ) );
		$this->assertFalse( BaseChangeNotice::should_render( true, 'woo-commerce_page_mhmcs-settings', $stale ) );
		$this->assertTrue( BaseChangeNotice::should_render( true, 'woocommerce_page_wc-settings', $stale ) );
		$this->assertFalse( BaseChangeNotice::should_render( true, 'dashboard', array( 'stale' => array() ) ) );
	}
}
