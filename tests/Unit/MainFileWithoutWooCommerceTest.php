<?php
/**
 * Unit test: without WooCommerce the public API is not defined
 * (spec §8 T6, "WooCommerce yokken tanımsız"; review item B5).
 *
 * 🔴 Why a child PHP process and not `@runInSeparateProcess`: PHPUnit's
 * isolated process re-runs tests/bootstrap.php, and that bootstrap defines a
 * `WooCommerce` stub class, a no-op add_action() and the MHMCS_VERSION /
 * MHMCS_URL constants. In such a process the plugin's WooCommerce check
 * always passes, its plugins_loaded callback can never be captured, and the
 * main file's define() calls collide. So the main file is required in a
 * plain `php` child with nothing but the seven functions its top level calls
 * stubbed (add_action, add_filter, plugin_dir_path, plugin_dir_url,
 * plugin_basename, register_activation_hook, register_deactivation_hook)
 * and ABSPATH. The activation/deactivation callbacks are recorded, never run.
 *
 * The same harness with a `WooCommerce` class declared is the positive
 * control: a harness that could not define the API at all would make the
 * negative assertion pass for the wrong reason.
 *
 * @package MhmCurrencySwitcher\Tests\Unit
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Class MainFileWithoutWooCommerceTest
 */
class MainFileWithoutWooCommerceTest extends TestCase {

	/**
	 * The child script. argv[1] = main plugin file, argv[2] = 'with' | 'without'.
	 *
	 * Every notice and warning is fatal in the child, so a stub the main file
	 * needed but did not get cannot pass silently.
	 */
	private const CHILD = <<<'PHP'
<?php
declare(strict_types=1);

error_reporting( E_ALL );
set_error_handler(
	static function ( int $no, string $str, string $file, int $line ): bool {
		throw new \ErrorException( $str, 0, $no, $file, $line );
	}
);

define( 'ABSPATH', sys_get_temp_dir() . '/' );

$GLOBALS['mhmcs_child_hooks'] = array();

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['mhmcs_child_hooks'][ $hook ][] = $callback;
	return true;
}

function get_current_blog_id() {
	return 1;
}

function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	return add_action( $hook, $callback, $priority, $accepted_args );
}

function plugin_dir_path( $file ) {
	return rtrim( dirname( $file ), '/\\' ) . '/';
}

function plugin_dir_url( $file ) {
	return 'https://example.test/wp-content/plugins/mhm-currency-switcher/';
}

function plugin_basename( $file ) {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}

function register_activation_hook( $file, $callback ) {
	add_action( 'activate_plugin_file', $callback );
}

function register_deactivation_hook( $file, $callback ) {
	add_action( 'deactivate_plugin_file', $callback );
}

if ( 'with' === $argv[2] ) {
	class WooCommerce {} // Conditional declaration: exists only in the 'with' run.
}

require $argv[1];

$before = function_exists( 'mhmcs_convert' );
$loaded = $GLOBALS['mhmcs_child_hooks']['plugins_loaded'] ?? array();

foreach ( $loaded as $callback ) {
	$callback();
}

echo json_encode(
	array(
		'plugins_loaded_callbacks' => count( $loaded ),
		'defined_before_callback'  => $before,
		'defined'                  => array(
			function_exists( 'mhmcs_convert' ),
			function_exists( 'mhmcs_can_convert' ),
			function_exists( 'mhmcs_get_rate' ),
			function_exists( 'mhmcs_get_decimals' ),
		),
		'missing_notice'           => isset( $GLOBALS['mhmcs_child_hooks']['admin_notices'] ),
	)
);
PHP;

	/**
	 * Run the main file in a child PHP process.
	 *
	 * @param bool $with_woocommerce Declare a WooCommerce class first.
	 * @return array<string, mixed> The child's report.
	 */
	private function run_child( bool $with_woocommerce ): array {
		$script = tempnam( sys_get_temp_dir(), 'mhmcs-main-' );
		$this->assertIsString( $script );
		file_put_contents( $script, self::CHILD );

		$command = escapeshellarg( PHP_BINARY )
			. ' ' . escapeshellarg( $script )
			. ' ' . escapeshellarg( dirname( __DIR__, 2 ) . '/mhm-currency-switcher.php' )
			. ' ' . ( $with_woocommerce ? 'with' : 'without' )
			. ' 2>&1';

		$output = array();
		$status = -1;
		exec( $command, $output, $status );
		unlink( $script );

		$text = implode( "\n", $output );
		$this->assertSame( 0, $status, 'The child process failed: ' . $text );

		$report = json_decode( $text, true );
		$this->assertIsArray( $report, 'The child printed no report: ' . $text );

		return $report;
	}

	/**
	 * Without WooCommerce the plugins_loaded callback takes the notice branch
	 * and none of the four functions exists.
	 *
	 * @return void
	 */
	public function test_api_is_not_defined_without_woocommerce(): void {
		$report = $this->run_child( false );

		$this->assertSame( 1, $report['plugins_loaded_callbacks'], 'The main file must register exactly one plugins_loaded callback.' );
		$this->assertFalse( $report['defined_before_callback'], 'The API must not exist before plugins_loaded.' );
		$this->assertTrue( $report['missing_notice'], 'The callback must have taken the WooCommerce-missing branch.' );
		$this->assertSame( array( false, false, false, false ), $report['defined'] );
	}

	/**
	 * Positive control: the same harness with WooCommerce present defines
	 * all four functions.
	 *
	 * @return void
	 */
	public function test_api_is_defined_with_woocommerce(): void {
		$report = $this->run_child( true );

		$this->assertSame( 1, $report['plugins_loaded_callbacks'] );
		$this->assertFalse( $report['defined_before_callback'], 'The API must not exist before plugins_loaded.' );
		$this->assertFalse( $report['missing_notice'] );
		$this->assertSame( array( true, true, true, true ), $report['defined'] );
	}
}
