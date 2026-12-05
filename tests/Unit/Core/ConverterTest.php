<?php
/**
 * Unit tests for Converter.
 *
 * @package MhmCurrencySwitcher\Tests\Unit\Core
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Unit\Core;

use MhmCurrencySwitcher\Core\Converter;
use MhmCurrencySwitcher\Core\CurrencyStore;
use PHPUnit\Framework\TestCase;

/**
 * Class ConverterTest
 *
 * Pure unit tests — no WordPress dependency.
 * CurrencyStore is populated via set_data() with TRY as base currency.
 *
 * Currencies:
 *   USD: rate=0.03, fee=percentage 2%, rounding=disabled
 *   EUR: rate=0.025, fee=fixed 0.001, rounding=nearest value=1.0 subtract=0.01
 *
 * @covers \MhmCurrencySwitcher\Core\Converter
 */
class ConverterTest extends TestCase {

	/**
	 * Converter instance under test.
	 *
	 * @var Converter
	 */
	private Converter $converter;

	/**
	 * Set up the converter with a pre-configured CurrencyStore.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$store = new CurrencyStore();
		$store->set_data(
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
						'type'     => 'nearest',
						'value'    => 1.0,
						'subtract' => 0.01,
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

		$this->converter = new Converter( $store );
	}

	/**
	 * Test basic conversion: 1000 TRY -> USD with percentage fee.
	 *
	 * 1000 * 0.03 * 1.02 = 30.6
	 *
	 * @return void
	 */
	public function test_convert_basic(): void {
		$result = $this->converter->convert( 1000.0, 'USD' );

		$this->assertEqualsWithDelta( 30.6, $result, 0.001 );
	}

	/**
	 * Test conversion with fixed fee: 1000 TRY -> EUR.
	 *
	 * 1000 * (0.025 + 0.001) = 26.0
	 *
	 * @return void
	 */
	public function test_convert_with_fixed_fee(): void {
		$result = $this->converter->convert( 1000.0, 'EUR' );

		$this->assertEqualsWithDelta( 26.0, $result, 0.001 );
	}

	/**
	 * Test that converting to the base currency returns the original price.
	 *
	 * 1000 TRY -> TRY = 1000.0
	 *
	 * @return void
	 */
	public function test_convert_base_currency_returns_original(): void {
		$result = $this->converter->convert( 1000.0, 'TRY' );

		$this->assertEqualsWithDelta( 1000.0, $result, 0.001 );
	}

	/**
	 * Test that converting a zero price returns zero.
	 *
	 * @return void
	 */
	public function test_convert_zero_price_returns_zero(): void {
		$result = $this->converter->convert( 0.0, 'USD' );

		$this->assertEqualsWithDelta( 0.0, $result, 0.001 );
	}

	/**
	 * Test that converting a negative price returns the original.
	 *
	 * @return void
	 */
	public function test_convert_negative_price_returns_original(): void {
		$result = $this->converter->convert( -100.0, 'USD' );

		$this->assertEqualsWithDelta( -100.0, $result, 0.001 );
	}

	/**
	 * Test that converting to an unknown currency returns the original price.
	 *
	 * @return void
	 */
	public function test_convert_unknown_currency_returns_original(): void {
		$result = $this->converter->convert( 1000.0, 'XYZ' );

		$this->assertEqualsWithDelta( 1000.0, $result, 0.001 );
	}

	/**
	 * Test conversion with rounding: 1000 TRY -> EUR.
	 *
	 * Converted: 26.0, round nearest 1.0 = 26.0, subtract 0.01 = 25.99
	 *
	 * @return void
	 */
	public function test_convert_with_rounding_nearest(): void {
		$result = $this->converter->convert_with_rounding( 1000.0, 'EUR' );

		$this->assertEqualsWithDelta( 25.99, $result, 0.001 );
	}

	/**
	 * Test effective rate with percentage fee.
	 *
	 * USD: 0.03 * 1.02 = 0.0306
	 *
	 * @return void
	 */
	public function test_get_effective_rate_with_percentage(): void {
		$rate = $this->converter->get_rate( 'USD' );

		$this->assertEqualsWithDelta( 0.0306, $rate, 0.001 );
	}

	/**
	 * Test raw rate without fee.
	 *
	 * USD: 0.03
	 *
	 * @return void
	 */
	public function test_get_raw_rate(): void {
		$rate = $this->converter->get_raw_rate( 'USD' );

		$this->assertEqualsWithDelta( 0.03, $rate, 0.001 );
	}

	/**
	 * Test reverting a converted price back to base currency.
	 *
	 * 30.6 USD / 0.0306 = 1000 TRY
	 *
	 * @return void
	 */
	public function test_revert_price(): void {
		$result = $this->converter->revert( 30.6, 'USD' );

		$this->assertEqualsWithDelta( 1000.0, $result, 0.001 );
	}

	/**
	 * Build a converter over a single currency with the given rate and fee.
	 *
	 * @param float  $rate     Raw rate value.
	 * @param string $fee_type Fee type.
	 * @param float  $fee      Fee value.
	 * @return Converter Converter over a TRY-based store offering GBP.
	 */
	private function converter_for_gbp( float $rate, string $fee_type = 'none', float $fee = 0.0 ): Converter {
		$store = new CurrencyStore();
		$store->set_data(
			'TRY',
			array(
				array(
					'code'    => 'GBP',
					'enabled' => true,
					'rate'    => array(
						'type'  => 'manual',
						'value' => $rate,
					),
					'fee'     => array(
						'type'  => $fee_type,
						'value' => $fee,
					),
				),
			)
		);

		return new Converter( $store );
	}

	/**
	 * Build a converter over a single GBP row with the given enabled flag.
	 *
	 * @param bool   $enabled  Whether the row is enabled.
	 * @param float  $rate     Raw rate value.
	 * @param string $fee_type Fee type.
	 * @param float  $fee      Fee value.
	 * @return Converter Converter over a TRY-based store.
	 */
	private function converter_for_gbp_row( bool $enabled, float $rate, string $fee_type = 'none', float $fee = 0.0 ): Converter {
		$store = new CurrencyStore();
		$store->set_data(
			'TRY',
			array(
				array(
					'code'    => 'GBP',
					'enabled' => $enabled,
					'rate'    => array(
						'type'  => 'manual',
						'value' => $rate,
					),
					'fee'     => array(
						'type'  => $fee_type,
						'value' => $fee,
					),
				),
			)
		);

		return new Converter( $store );
	}

	/**
	 * The base currency is sellable even with no row.
	 *
	 * @return void
	 */
	public function test_is_sellable_true_for_base_even_without_a_row(): void {
		$store = new CurrencyStore();
		$store->set_data( 'TRY', array() );

		$this->assertTrue( ( new Converter( $store ) )->is_sellable( 'TRY' ) );
	}

	/**
	 * An unknown code is not sellable.
	 *
	 * @return void
	 */
	public function test_is_sellable_false_for_unknown_code(): void {
		$this->assertFalse( $this->converter->is_sellable( 'XYZ' ) );
	}

	/**
	 * A disabled row with a good rate is not sellable.
	 *
	 * @return void
	 */
	public function test_is_sellable_false_for_disabled_row_with_good_rate(): void {
		$this->assertFalse( $this->converter_for_gbp_row( false, 1.5 )->is_sellable( 'GBP' ) );
	}

	/**
	 * A zero raw rate is not sellable.
	 *
	 * @return void
	 */
	public function test_is_sellable_false_for_zero_raw_rate(): void {
		$this->assertFalse( $this->converter_for_gbp_row( true, 0.0 )->is_sellable( 'GBP' ) );
	}

	/**
	 * A -100 percent fee destroys the rate.
	 *
	 * @return void
	 */
	public function test_is_sellable_false_for_minus_100_percent_fee(): void {
		$this->assertFalse( $this->converter_for_gbp_row( true, 1.0, 'percentage', -100.0 )->is_sellable( 'GBP' ) );
	}

	/**
	 * A fixed fee cannot manufacture a rate.
	 *
	 * @return void
	 */
	public function test_is_sellable_false_for_zero_raw_rate_plus_fixed_fee(): void {
		$this->assertFalse( $this->converter_for_gbp_row( true, 0.0, 'fixed', 2.0 )->is_sellable( 'GBP' ) );
	}

	/**
	 * An enabled row with a positive rate is sellable.
	 *
	 * @return void
	 */
	public function test_is_sellable_true_for_enabled_row_with_positive_rate(): void {
		$this->assertTrue( $this->converter_for_gbp_row( true, 0.02 )->is_sellable( 'GBP' ) );
	}

	/**
	 * Each cause has its own reason.
	 *
	 * @return void
	 */
	public function test_unsellable_reason_names_each_cause(): void {
		$this->assertNull( $this->converter->unsellable_reason( 'TRY' ) );
		$this->assertSame( 'unknown_currency', $this->converter->unsellable_reason( 'XYZ' ) );
		$this->assertSame( 'disabled', $this->converter_for_gbp_row( false, 1.5 )->unsellable_reason( 'GBP' ) );
		$this->assertSame( 'no_usable_rate', $this->converter_for_gbp_row( true, 0.0 )->unsellable_reason( 'GBP' ) );
	}

	/**
	 * Build a converter over one GBP row carrying a rate-base stamp.
	 *
	 * @param string $stamp   The base the rate was taken against.
	 * @param string $base    The current base currency.
	 * @param float  $rate    Raw rate.
	 * @param bool   $enabled Enabled flag.
	 * @return Converter Converter over the store.
	 */
	private function converter_for_stamped_gbp( string $stamp, string $base, float $rate, bool $enabled = true ): Converter {
		$store = new CurrencyStore();
		$store->set_data(
			$base,
			array(
				array(
					'code'    => 'GBP',
					'enabled' => $enabled,
					'rate'    => array(
						'type'  => 'manual',
						'value' => $rate,
						'base'  => $stamp,
					),
					'fee'     => array(
						'type'  => 'none',
						'value' => 0.0,
					),
				),
			)
		);

		return new Converter( $store );
	}

	/**
	 * A rate stamped for another base is unusable, and says why.
	 *
	 * Order (spec §3): a zero rate on a stale row is still `stale_base`, a
	 * disabled stale row is still `disabled`, and the base itself is never stale.
	 *
	 * @return void
	 */
	public function test_stale_base_order(): void {
		$stale = $this->converter_for_stamped_gbp( 'USD', 'EUR', 0.9 );

		$this->assertTrue( $stale->is_stale_base( 'GBP' ) );
		$this->assertFalse( $stale->has_usable_rate( 'GBP' ) );
		$this->assertSame( 'stale_base', $stale->unsellable_reason( 'GBP' ) );
		$this->assertFalse( $stale->is_sellable( 'GBP' ) );
		$this->assertSame( 25.0, $stale->convert( 25.0, 'GBP' ), 'A stale rate must not be applied.' );

		$this->assertSame( 'stale_base', $this->converter_for_stamped_gbp( 'USD', 'EUR', 0.0 )->unsellable_reason( 'GBP' ), 'Stale wins over a zero rate (G5).' );
		$this->assertSame( 'disabled', $this->converter_for_stamped_gbp( 'USD', 'EUR', 0.9, false )->unsellable_reason( 'GBP' ), 'Disabled is asked before stale.' );

		$this->assertFalse( $stale->is_stale_base( 'EUR' ), 'The base currency is never stale.' );
		$this->assertFalse( $stale->is_stale_base( 'XYZ' ), 'An unknown code is not stale.' );
		$this->assertTrue( $stale->has_usable_rate( 'EUR' ) );
	}

	/**
	 * A rate stamped for the current base is not stale (case-insensitive).
	 *
	 * @return void
	 */
	public function test_matching_stamp_is_not_stale(): void {
		$fresh = $this->converter_for_stamped_gbp( 'eur', 'EUR', 0.9 );

		$this->assertFalse( $fresh->is_stale_base( 'GBP' ) );
		$this->assertTrue( $fresh->has_usable_rate( 'GBP' ) );
		$this->assertNull( $fresh->unsellable_reason( 'GBP' ) );
	}

	/**
	 * A currency with no rate is not usable.
	 *
	 * @return void
	 */
	public function test_has_usable_rate_is_false_without_a_rate(): void {
		$this->assertFalse( $this->converter_for_gbp( 0.0 )->has_usable_rate( 'GBP' ) );
	}

	/**
	 * 🔴 A fee cannot manufacture a rate.
	 *
	 * The old guard asked whether the EFFECTIVE rate was zero, and a fixed fee
	 * is added to the raw rate — so a currency with no rate at all and a fee of
	 * 2 converted every price at "rate 2", a number that came from nowhere. The
	 * question has to be asked of the raw rate.
	 *
	 * @return void
	 */
	public function test_a_fee_does_not_make_a_rateless_currency_usable(): void {
		$converter = $this->converter_for_gbp( 0.0, 'fixed', 2.0 );

		$this->assertFalse( $converter->has_usable_rate( 'GBP' ) );
		$this->assertEqualsWithDelta( 100.0, $converter->convert( 100.0, 'GBP' ), 0.001 );
	}

	/**
	 * A negative rate is not usable either.
	 *
	 * @return void
	 */
	public function test_has_usable_rate_is_false_for_a_negative_rate(): void {
		$converter = $this->converter_for_gbp( -1.5 );

		$this->assertFalse( $converter->has_usable_rate( 'GBP' ) );
		$this->assertEqualsWithDelta( 100.0, $converter->convert( 100.0, 'GBP' ), 0.001 );
	}

	/**
	 * An unknown currency is not usable.
	 *
	 * @return void
	 */
	public function test_has_usable_rate_is_false_for_an_unknown_currency(): void {
		$this->assertFalse( $this->converter->has_usable_rate( 'XYZ' ) );
	}

	/**
	 * A configured currency is usable and converts.
	 *
	 * @return void
	 */
	public function test_has_usable_rate_is_true_for_a_configured_currency(): void {
		$converter = $this->converter_for_gbp( 0.02 );

		$this->assertTrue( $converter->has_usable_rate( 'GBP' ) );
		$this->assertEqualsWithDelta( 2.0, $converter->convert( 100.0, 'GBP' ), 0.001 );
	}

	/**
	 * The base currency is always usable — no rate is involved in showing it.
	 *
	 * @return void
	 */
	public function test_base_currency_is_usable(): void {
		$this->assertTrue( $this->converter->has_usable_rate( 'TRY' ) );
	}

	/**
	 * A fee with no stated type is no fee.
	 *
	 * Every writer of this field says `none` when nothing was chosen — the REST
	 * sanitiser's default, its fallback for an unrecognised value, and the admin
	 * UI's initial state. get_rate() was the only reader and it assumed `fixed`,
	 * so a stored currency missing the key had a fee silently added to its rate.
	 *
	 * @return void
	 */
	public function test_a_fee_without_a_type_is_not_applied(): void {
		$store = new CurrencyStore();
		$store->set_data(
			'TRY',
			array(
				array(
					'code'    => 'GBP',
					'enabled' => true,
					'rate'    => array(
						'type'  => 'manual',
						'value' => 0.02,
					),
					'fee'     => array( 'value' => 5.0 ),
				),
			)
		);

		$converter = new Converter( $store );

		$this->assertEqualsWithDelta( 0.02, $converter->get_rate( 'GBP' ), 0.0001 );
		$this->assertEqualsWithDelta( 2.0, $converter->convert( 100.0, 'GBP' ), 0.001 );
	}

	/**
	 * 🔴 A fee cannot wipe out a rate either.
	 *
	 * The guard above asks the RAW rate on purpose — a fee must not be able to
	 * manufacture a rate out of nothing. The mirror of that rule was missing:
	 * a fee can also DESTROY a rate, and nothing checked. `get_rate()` applies
	 * the fee without a floor, so a percentage fee of exactly -100 makes the
	 * effective rate 0 and every price in the shop free, while
	 * `has_usable_rate()` — looking only at the raw rate — keeps answering yes,
	 * so FormatFilter dresses those zeroes in the visitor's symbol and nothing
	 * on the page looks wrong.
	 *
	 * @return void
	 */
	public function test_a_fee_that_wipes_out_the_rate_makes_the_currency_unusable(): void {
		$converter = $this->converter_for_gbp( 0.03, 'percentage', -100.0 );

		$this->assertEqualsWithDelta( 0.0, $converter->get_rate( 'GBP' ), 0.0001, 'Precondition: this fee really does zero the rate.' );
		$this->assertFalse(
			$converter->has_usable_rate( 'GBP' ),
			'A currency whose effective rate is zero was reported usable; the whole shop would be priced at zero under a foreign symbol.'
		);
	}

	/**
	 * The same rule below zero: a fixed fee larger than the rate makes the
	 * effective rate negative, which multiplies every price into a negative
	 * number.
	 *
	 * @return void
	 */
	public function test_a_fee_that_drives_the_rate_negative_makes_the_currency_unusable(): void {
		$converter = $this->converter_for_gbp( 0.03, 'fixed', -0.05 );

		$this->assertLessThan( 0.0, $converter->get_rate( 'GBP' ), 'Precondition: this fee really does drive the rate below zero.' );
		$this->assertFalse(
			$converter->has_usable_rate( 'GBP' ),
			'A currency whose effective rate is negative was reported usable; prices would come out below zero.'
		);
	}

	/**
	 * The control. An ordinary fee — the reason the feature exists — must leave
	 * the currency perfectly usable. Without this, "reject bad fees" could
	 * quietly become "reject fees".
	 *
	 * @return void
	 */
	public function test_an_ordinary_fee_leaves_the_currency_usable(): void {
		$converter = $this->converter_for_gbp( 0.03, 'percentage', 2.0 );

		$this->assertTrue( $converter->has_usable_rate( 'GBP' ) );
		$this->assertEqualsWithDelta( 0.0306, $converter->get_rate( 'GBP' ), 0.00001 );
	}

	/**
	 * Rounding must not hand back a price of zero or less.
	 *
	 * `apply_rounding()` rounds and then subtracts, with no floor under either
	 * step. "Round to the nearest 1 and subtract 0.01" is an ordinary
	 * psychological-pricing setup — it is literally the configuration on the
	 * development stack — and on a cheap item it produces 0.00, or below zero
	 * once the subtraction lands. That figure is not only displayed: it flows
	 * through PriceFilter, ShippingFilter, CartFilter and CouponFilter into
	 * what the customer is actually charged.
	 *
	 * @return void
	 */
	public function test_rounding_never_produces_a_price_of_zero_or_less(): void {
		$store = new CurrencyStore();
		$store->set_data(
			'TRY',
			array(
				array(
					'code'     => 'GBP',
					'enabled'  => true,
					'rate'     => array(
						'type'  => 'manual',
						'value' => 0.025,
					),
					'fee'      => array(
						'type'  => 'none',
						'value' => 0,
					),
					'rounding' => array(
						'type'     => 'nearest',
						'value'    => 1.0,
						'subtract' => 0.01,
					),
				),
			)
		);

		$converter = new Converter( $store );

		// 5 * 0.025 = 0.125 -> nearest 1 = 0 -> minus 0.01 = -0.01.
		$this->assertGreaterThan(
			0.0,
			$converter->convert_with_rounding( 5.0, 'GBP' ),
			'A positive price came out of rounding at zero or below, and that is the number the customer is charged.'
		);

		// 🔴 Zero is the member this test's own name promised and did not check.
		//
		// The first version of the guard read `$result <= 0 && $price > 0`, so
		// an amount of exactly zero skipped it: round(0) is 0, and the
		// subtraction then carried it to -0.01. A free product, and — far more
		// commonly — FREE SHIPPING, whose cost really is 0.00 and goes straight
		// through this method from ShippingFilter with nothing in between.
		//
		// A negative shipping cost is not a display curiosity: WooCommerce adds
		// it to the cart total exactly as it finds it.
		$this->assertSame(
			0.0,
			$converter->convert_with_rounding( 0.0, 'GBP' ),
			'An amount of zero came out of rounding below zero. Free shipping and free products are charged as a negative.'
		);
	}

	/**
	 * The control for the rule above: where rounding lands somewhere sensible,
	 * it must still be applied exactly as configured.
	 *
	 * @return void
	 */
	public function test_rounding_is_still_applied_where_the_result_is_positive(): void {
		$store = new CurrencyStore();
		$store->set_data(
			'TRY',
			array(
				array(
					'code'     => 'GBP',
					'enabled'  => true,
					'rate'     => array(
						'type'  => 'manual',
						'value' => 2.0,
					),
					'fee'      => array(
						'type'  => 'none',
						'value' => 0,
					),
					'rounding' => array(
						'type'     => 'nearest',
						'value'    => 1.0,
						'subtract' => 0.01,
					),
				),
			)
		);

		$converter = new Converter( $store );

		// 10 * 2.0 = 20 -> nearest 1 = 20 -> minus 0.01 = 19.99.
		$this->assertEqualsWithDelta(
			19.99,
			$converter->convert_with_rounding( 10.0, 'GBP' ),
			0.001,
			'Ordinary rounding stopped being applied.'
		);
	}
}
