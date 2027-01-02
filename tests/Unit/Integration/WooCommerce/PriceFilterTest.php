<?php
/**
 * Unit tests for PriceFilter and FormatFilter.
 *
 * @package MhmCurrencySwitcher\Tests\Unit\Integration\WooCommerce
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Unit\Integration\WooCommerce;

use MhmCurrencySwitcher\Core\ConversionContext;
use MhmCurrencySwitcher\Core\Converter;
use MhmCurrencySwitcher\Core\CurrencyStore;
use MhmCurrencySwitcher\Core\DetectionService;
use MhmCurrencySwitcher\Integration\WooCommerce\FormatFilter;
use MhmCurrencySwitcher\Integration\WooCommerce\PriceFilter;
use PHPUnit\Framework\TestCase;

/**
 * Class PriceFilterTest
 *
 * Pure unit tests — no WordPress or WooCommerce dependency.
 * Tests the conversion and formatting methods directly without
 * invoking add_filter or any WC functions.
 *
 * Setup:
 *   Base: TRY
 *   USD: rate=0.03, fee=percentage 2%, decimals=2, symbol=$, position=left,
 *        thousand_sep=',', decimal_sep='.'
 *   EUR: rate=0.025, fee=fixed 0.001, decimals=2, symbol=€, position=right,
 *        thousand_sep='.', decimal_sep=','
 *
 * @covers \MhmCurrencySwitcher\Integration\WooCommerce\PriceFilter
 * @covers \MhmCurrencySwitcher\Integration\WooCommerce\FormatFilter
 */
class PriceFilterTest extends TestCase {

	/**
	 * Currency data store.
	 *
	 * @var CurrencyStore
	 */
	private CurrencyStore $store;

	/**
	 * Price converter.
	 *
	 * @var Converter
	 */
	private Converter $converter;

	/**
	 * Detection service.
	 *
	 * @var DetectionService
	 */
	private DetectionService $detection;

	/**
	 * Shared conversion-context resolver — the SAME instance is given to both
	 * filters under test, exactly as Plugin::initialize_services() does, so
	 * these tests cannot accidentally pass with the two surfaces holding
	 * separate opinions.
	 *
	 * @var ConversionContext
	 */
	private ConversionContext $context;

	/**
	 * Price filter instance under test.
	 *
	 * @var PriceFilter
	 */
	private PriceFilter $price_filter;

	/**
	 * Format filter instance under test.
	 *
	 * @var FormatFilter
	 */
	private FormatFilter $format_filter;

	/**
	 * Set up store, converter, detection, and filter instances.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->store = new CurrencyStore();
		$this->store->set_data(
			'TRY',
			array(
				array(
					'code'            => 'USD',
					'enabled'         => true,
					'sort_order'      => 0,
					'rate'            => array(
						'type'  => 'manual',
						'value' => 0.03,
					),
					'fee'             => array(
						'type'  => 'percentage',
						'value' => 2,
					),
					'rounding'        => array(
						'type'     => 'disabled',
						'value'    => 0,
						'subtract' => 0,
					),
					'format'          => array(
						'symbol'       => '$',
						'position'     => 'left',
						'thousand_sep' => ',',
						'decimal_sep'  => '.',
						'decimals'     => 2,
					),
				),
				array(
					'code'            => 'EUR',
					'enabled'         => true,
					'sort_order'      => 1,
					'rate'            => array(
						'type'  => 'manual',
						'value' => 0.025,
					),
					'fee'             => array(
						'type'  => 'fixed',
						'value' => 0.001,
					),
					'rounding'        => array(
						'type'     => 'disabled',
						'value'    => 0,
						'subtract' => 0,
					),
					'format'          => array(
						'symbol'       => "\u{20AC}",
						'position'     => 'right',
						'thousand_sep' => '.',
						'decimal_sep'  => ',',
						'decimals'     => 2,
					),
				),
			)
		);

		$this->converter    = new Converter( $this->store );
		$this->context      = new ConversionContext();
		$this->detection    = new DetectionService( $this->store, $this->context );
		$this->price_filter = new PriceFilter( $this->converter, $this->detection, $this->store, $this->context );
		$this->format_filter = new FormatFilter( $this->store, $this->detection, $this->context, $this->converter );

		// Ensure clean state.
		unset( $_COOKIE[ DetectionService::COOKIE_NAME ] );
	}

	/**
	 * Clean up superglobals after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $_COOKIE[ DetectionService::COOKIE_NAME ] );

		unset(
			$GLOBALS['__mhmcs_test_is_admin'],
			$GLOBALS['__mhmcs_test_doing_ajax'],
			$GLOBALS['__mhmcs_test_referer'],
			$GLOBALS['__mhmcs_test_did_actions']
		);

		parent::tearDown();
	}

	/**
	 * Put the request past the `wp` action with no money context in sight,
	 * i.e. an ordinary cacheable catalogue render.
	 *
	 * @return void
	 */
	private function enter_display_context(): void {
		$GLOBALS['__mhmcs_test_did_actions']['wp'] = 1;
	}

	// ---------------------------------------------------------------
	// PriceFilter tests
	// ---------------------------------------------------------------

	/**
	 * Test that convert_price applies conversion for non-base currency.
	 *
	 * 1000 TRY with USD selected:
	 * effective rate = 0.03 * 1.02 = 0.0306
	 * converted = 1000 * 0.0306 = 30.6
	 *
	 * @return void
	 */
	public function test_convert_price_applies_conversion(): void {
		$_COOKIE[ DetectionService::COOKIE_NAME ] = 'USD';

		$result = $this->price_filter->convert_price( 1000, null );

		$this->assertEqualsWithDelta( 30.6, $result, 0.01 );
	}

	/**
	 * Test that convert_price returns the original price when base currency.
	 *
	 * No cookie set → detection returns TRY (base) → no conversion.
	 *
	 * @return void
	 */
	public function test_convert_price_returns_original_when_base(): void {
		// No cookie → base currency TRY.
		$result = $this->price_filter->convert_price( 1000, null );

		$this->assertSame( 1000, $result );
	}

	/**
	 * Test that convert_price handles empty string prices.
	 *
	 * WooCommerce uses '' to indicate "no price set". Must return ''.
	 *
	 * @return void
	 */
	public function test_convert_price_handles_empty_string(): void {
		$_COOKIE[ DetectionService::COOKIE_NAME ] = 'USD';

		$result = $this->price_filter->convert_price( '', null );

		$this->assertSame( '', $result );
	}

	/**
	 * Test that convert_sale_price returns '' for empty sale price.
	 *
	 * Products without a sale price pass '' — must return '' not 0.
	 *
	 * @return void
	 */
	public function test_convert_sale_price_handles_empty(): void {
		$_COOKIE[ DetectionService::COOKIE_NAME ] = 'USD';

		$result = $this->price_filter->convert_sale_price( '', null );

		$this->assertSame( '', $result );
	}

	/**
	 * Test that add_currency_to_hash appends the currency and what the amounts
	 * under that key depend on.
	 *
	 * The code alone was the whole bug: WooCommerce keeps a variable product's
	 * price range in a transient for up to 30 days, and nothing here bumps its
	 * transient version when a rate moves, so a bucket computed at the old rate
	 * kept matching the key. Asserting a component COUNT is deliberate — it is
	 * what turned red when the fingerprint was added, which is the behaviour a
	 * count assertion is for.
	 *
	 * @return void
	 */
	public function test_add_currency_to_hash(): void {
		$_COOKIE[ DetectionService::COOKIE_NAME ] = 'USD';

		$hash   = array( 'existing_hash_1', 'existing_hash_2' );
		$result = $this->price_filter->add_currency_to_hash( $hash, null, true );

		$this->assertCount( 7, $result );
		$this->assertSame( 'USD', $result[2] );
		$this->assertStringStartsWith( 'r:', (string) $result[3], 'The effective rate must be part of the key.' );
		$this->assertStringStartsWith( 'q:', (string) $result[4], 'The rounding rules must be part of the key.' );
		$this->assertStringStartsWith(
			'd:',
			(string) $result[5],
			'Decimals must be part of the key: WooCommerce writes these buckets through '
				. 'wc_format_decimal( $price, wc_get_price_decimals() ), and this plugin filters '
				. 'that value per currency, so the stored number changes with it.'
		);
		$this->assertSame( 'b:TRY', $result[6], 'The base currency must be part of the key.' );
	}

	/**
	 * 🔴 A row that converts nothing must not share a key with one that does.
	 *
	 * The effective rate cannot express this on its own, which is the hole the
	 * pre-ZIP audit found in the first version of the fingerprint.
	 * `has_usable_rate()` asks the RAW rate first, on purpose, so a fee cannot
	 * manufacture a rate out of nothing: raw 0 with a fixed fee of 2 has an
	 * effective rate of 2 and converts nothing, so BASE amounts go into the
	 * bucket. Repair the row later to a real rate of 2 with no fee and the
	 * effective rate is 2 again — same key, and WooCommerce serves those base
	 * amounts as though they had been converted, for up to 30 days.
	 *
	 * @return void
	 */
	public function test_an_unusable_row_and_a_usable_one_do_not_share_a_key(): void {
		$_COOKIE[ DetectionService::COOKIE_NAME ] = 'USD';

		// Raw 0 with a fixed fee of 2: effective rate 2, converts nothing.
		$this->store->set_data(
			'EUR',
			array(
				array(
					'code'    => 'USD',
					'enabled' => true,
					'rate'    => array( 'type' => 'manual', 'value' => 0.0 ),
					'fee'     => array( 'type' => 'fixed', 'value' => 2.0 ),
				),
			)
		);

		$unusable = $this->price_filter->add_currency_to_hash( array(), null, true );

		// A real rate of 2 with no fee: effective rate 2 again, but it converts.
		$this->store->set_data(
			'EUR',
			array(
				array(
					'code'    => 'USD',
					'enabled' => true,
					'rate'    => array( 'type' => 'manual', 'value' => 2.0 ),
					'fee'     => array( 'type' => 'none', 'value' => 0.0 ),
				),
			)
		);

		$usable = $this->price_filter->add_currency_to_hash( array(), null, true );

		$this->assertNotSame(
			$unusable,
			$usable,
			'Both rows have an effective rate of 2, but one converts and the other does not. '
				. 'Sharing a key means unconverted base amounts are served as converted ones.'
		);
	}

	/**
	 * 🔴 Two different rates must not produce the same cache key.
	 *
	 * This is the contract the component list exists to satisfy, stated
	 * directly rather than inferred from the shape above: whatever the key is
	 * built from, changing a rate has to change it. Otherwise WooCommerce reads
	 * back a range priced at the old rate and the shop advertises one number
	 * while charging another.
	 *
	 * @return void
	 */
	public function test_a_changed_rate_changes_the_hash(): void {
		$_COOKIE[ DetectionService::COOKIE_NAME ] = 'USD';

		$before = $this->price_filter->add_currency_to_hash( array(), null, true );

		$this->store->set_data(
			'EUR',
			array(
				array(
					'code'    => 'USD',
					'enabled' => true,
					'rate'    => array( 'type' => 'manual', 'value' => 99.0 ),
				),
			)
		);

		$after = $this->price_filter->add_currency_to_hash( array(), null, true );

		$this->assertNotSame(
			$before,
			$after,
			'The same cache key was produced for two different rates, so the range cached at the '
				. 'first rate will be served after the second one takes effect.'
		);
	}

	/**
	 * 🔴 The same row under another base currency must not share a key.
	 *
	 * A row can outlive the base it was entered against, and the plain case is
	 * the new base itself: a shop on EUR keeps a USD row, then makes USD its
	 * base. Nothing is converted any more, but the row still carries the old
	 * rate, so every component built from it is unchanged and WooCommerce
	 * serves the range converted from EUR as the USD range.
	 *
	 * @return void
	 */
	public function test_a_changed_base_currency_changes_the_hash(): void {
		$_COOKIE[ DetectionService::COOKIE_NAME ] = 'USD';

		$rows = array(
			array(
				'code'    => 'USD',
				'enabled' => true,
				'rate'    => array( 'type' => 'manual', 'value' => 1.08 ),
			),
		);

		$this->store->set_data( 'EUR', $rows );
		$before = $this->price_filter->add_currency_to_hash( array(), null, true );

		$this->store->set_data( 'USD', $rows );
		$after = $this->price_filter->add_currency_to_hash( array(), null, true );

		$this->assertSame( 'USD', $before[0], 'Precondition: both reads are for the same currency.' );
		$this->assertSame( 'USD', $after[0], 'Precondition: both reads are for the same currency.' );
		$this->assertNotSame(
			$before,
			$after,
			'The range converted from the old base currency will be served as the new base range.'
		);
	}

	/**
	 * In a display context the hash must encode the CONTEXT, not the
	 * visitor's currency.
	 *
	 * The visitor is still detected as USD here, but the amounts computed
	 * under this hash are the base ones, because convert_variation_price()
	 * asked the context and was told not to convert. Keying them by "USD"
	 * would file base amounts under the key every converted read looks up.
	 *
	 * @return void
	 */
	public function test_add_currency_to_hash_encodes_display_context_not_the_detected_currency(): void {
		$_COOKIE[ DetectionService::COOKIE_NAME ] = 'USD';

		$this->enter_display_context();

		$result = $this->price_filter->add_currency_to_hash( array( 'existing_hash_1' ), null, true );

		$this->assertSame(
			'TRY:display',
			$result[1],
			'A non-converting render must get its own cache bucket, named after the base currency it actually stored.'
		);
		$this->assertNotSame(
			'USD',
			$result[1],
			'Sharing the detected currency\'s bucket is the bug: base amounts would be served to every later converted read.'
		);
	}

	/**
	 * A display context must leave BOTH the amount and the currency format
	 * alone — the two surfaces share one decision.
	 *
	 * @return void
	 */
	public function test_display_context_leaves_amount_and_format_in_base(): void {
		$_COOKIE[ DetectionService::COOKIE_NAME ] = 'USD';

		$this->enter_display_context();

		$this->assertSame( 1000, $this->price_filter->convert_price( 1000, null ), 'PriceFilter must return the price untouched in a display context.' );
		$this->assertSame( 'TRY', $this->format_filter->get_currency_code( 'TRY' ), 'FormatFilter must leave the currency code in base.' );
		$this->assertSame( 'BASESYM', $this->format_filter->get_currency_symbol( 'BASESYM', 'TRY' ), 'FormatFilter must leave the symbol in base.' );
		$this->assertSame( 3, $this->format_filter->get_decimals( 3 ), 'FormatFilter must leave the decimal count in base.' );
	}

	/**
	 * Admin-AJAX converts NEITHER the amount NOR the symbol.
	 *
	 * This is the §8.1 production bug and the reason FormatFilter's
	 * registration-time `is_admin()` guard was removed. That guard skipped
	 * only NON-AJAX admin requests, so admin-AJAX slipped past it — and
	 * PriceFilter had no guard at all. The order editor's "add product" runs
	 * over admin-ajax.php and reads the product with the filtered view
	 * context, so a converted read was written into a real order line item as
	 * persistent data, not just a wrong number on screen.
	 *
	 * Decision 1 now owns this for both surfaces at once. The referer points
	 * into wp-admin, the common case; ConversionContextTest separately covers
	 * the missing-referer sub-case.
	 *
	 * @return void
	 */
	public function test_admin_ajax_converts_neither_amount_nor_symbol(): void {
		$_COOKIE[ DetectionService::COOKIE_NAME ] = 'USD';

		$GLOBALS['__mhmcs_test_is_admin']   = true;
		$GLOBALS['__mhmcs_test_doing_ajax'] = true;
		$GLOBALS['__mhmcs_test_referer']    = admin_url( 'post.php?post=1&action=edit' );

		$this->assertSame( 1000, $this->price_filter->convert_price( 1000, null ), 'An admin-AJAX read must not convert: the value can be written to an order line item.' );
		$this->assertSame( 'TRY', $this->format_filter->get_currency_code( 'TRY' ), 'An admin-AJAX read must not convert the currency code.' );
		$this->assertSame( 'BASESYM', $this->format_filter->get_currency_symbol( 'BASESYM', 'TRY' ), 'An admin-AJAX read must not convert the symbol either.' );
	}

	// ---------------------------------------------------------------
	// FormatFilter tests
	// ---------------------------------------------------------------

	/**
	 * Test that get_currency_code returns the active currency code.
	 *
	 * @return void
	 */
	public function test_get_currency_code(): void {
		$_COOKIE[ DetectionService::COOKIE_NAME ] = 'USD';

		$result = $this->format_filter->get_currency_code( 'TRY' );

		$this->assertSame( 'USD', $result );
	}

	/**
	 * Test that get_currency_symbol returns the active currency symbol.
	 *
	 * @return void
	 */
	public function test_get_currency_symbol(): void {
		$_COOKIE[ DetectionService::COOKIE_NAME ] = 'USD';

		// 'USD' is what WooCommerce actually passes here: it resolves an
		// unspecified currency through get_woocommerce_currency(), which
		// get_currency_code() has already answered with the visitor's code.
		// Passing the base symbol in keeps the assertion meaningful.
		$this->assertSame( '$', $this->format_filter->get_currency_symbol( "\u{20BA}", 'USD' ) );

		// And an amount explicitly labelled as another currency keeps its own
		// symbol. This assertion used to read the other way round, which is the
		// order-screen defect stated as an expectation.
		$this->assertSame( "\u{20BA}", $this->format_filter->get_currency_symbol( "\u{20BA}", 'TRY' ) );
	}

	/**
	 * Test that get_decimals returns the correct decimal count.
	 *
	 * @return void
	 */
	public function test_get_decimals(): void {
		$_COOKIE[ DetectionService::COOKIE_NAME ] = 'USD';

		$result = $this->format_filter->get_decimals( 0 );

		$this->assertSame( 2, $result );
	}

	/**
	 * Test that format methods return original values when base currency.
	 *
	 * No cookie → TRY is base → all format methods pass through.
	 *
	 * @return void
	 */
	public function test_format_returns_original_when_base(): void {
		// No cookie → base currency TRY.
		$this->assertSame( '.', $this->format_filter->get_thousand_separator( '.' ) );
		$this->assertSame( ',', $this->format_filter->get_decimal_separator( ',' ) );
		$this->assertSame( 'left', $this->format_filter->get_currency_position( 'left' ) );
		$this->assertSame( 'TRY', $this->format_filter->get_currency_code( 'TRY' ) );
		$this->assertSame( "\u{20BA}", $this->format_filter->get_currency_symbol( "\u{20BA}", 'TRY' ) );
		$this->assertSame( 2, $this->format_filter->get_decimals( 2 ) );
	}

	/**
	 * Add an enabled currency with no usable rate — the state a currency sits
	 * in between "added in the panel" and "first rate sync".
	 *
	 * @return void
	 */
	private function add_enabled_currency_without_a_rate( string $code ): void {
		$currencies   = $this->store->get_currencies();
		$currencies[] = array(
			'code'       => $code,
			'enabled'    => true,
			'sort_order' => 9,
			'rate'       => array(
				'type'  => 'manual',
				'value' => 0,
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
				'symbol'       => 'JPYSYM',
				'position'     => 'left',
				'thousand_sep' => ',',
				'decimal_sep'  => '.',
				'decimals'     => 0,
			),
		);

		$this->store->set_data( 'TRY', $currencies );
	}

	/**
	 * A product stub carrying a hand-set fixed price for one currency.
	 *
	 * @return object
	 */
	private function create_product_with_fixed_price( int $id, string $code, float $amount ): object {
		$GLOBALS['__mhmcs_test_post_meta'][ $id ]['_mhmcs_fixed_prices'] = wp_json_encode( array( $code => $amount ) );

		return new class( $id ) {
			/**
			 * Product ID.
			 *
			 * @var int
			 */
			private int $id;

			/**
			 * Constructor.
			 *
			 * @param int $id Product ID.
			 */
			public function __construct( int $id ) {
				$this->id = $id;
			}

			/**
			 * Product ID.
			 *
			 * @return int
			 */
			public function get_id(): int {
				return $this->id;
			}
		};
	}

	/**
	 * 🔴 The amount and the currency it is shown in must come from the same
	 * decision.
	 *
	 * This is the shape the audit named. The two filters answered the same
	 * request against different conditions: PriceFilter returned a per-product
	 * fixed price without asking whether the currency could be priced in at
	 * all, while FormatFilter asked and fell back to the base. The visitor read
	 * a number set in one currency wearing the identity and symbol of another —
	 * a wrong price with no outward sign of trouble, and one that reaches the
	 * cart and the charge because `woocommerce_product_get_price` feeds the
	 * totals.
	 *
	 * Asserted at the surface rather than at the guard on purpose: the guard
	 * now lives in DetectionService, but what has to stay true is what these
	 * two filters say to each other. If a later change gives the money layer
	 * another way to see a currency detection refused, this is the test that
	 * notices.
	 *
	 * @return void
	 */
	public function test_fixed_price_and_currency_identity_cannot_disagree(): void {
		$this->add_enabled_currency_without_a_rate( 'JPY' );

		$product = $this->create_product_with_fixed_price( 8801, 'JPY', 25.0 );

		$_COOKIE[ DetectionService::COOKIE_NAME ] = 'JPY';

		$price = $this->price_filter->convert_price( 1000, $product );
		$code  = $this->format_filter->get_currency_code( 'TRY' );

		$this->assertSame(
			'TRY',
			$code,
			'Guard: a currency with no usable rate cannot own the display.'
		);

		$this->assertEqualsWithDelta(
			1000.0,
			(float) $price,
			0.01,
			'The amount must be the base amount whenever the base currency owns the identity — a fixed price is not an exception to that.'
		);
	}
}
