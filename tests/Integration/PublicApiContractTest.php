<?php
/**
 * Integration tests: the public conversion API contract (spec §5, §7, §8 T3/T4).
 *
 * mhmcs_convert(), mhmcs_can_convert(), mhmcs_get_rate(), mhmcs_get_decimals()
 * and ConversionUnavailable are a permanent public contract. Every expected
 * value below is written out absolutely; nothing is compared against another
 * surface of the plugin.
 *
 * 🔴 strict_types=1 is load-bearing in this file: one test proves that a
 * string amount from a strict caller is a TypeError (spec §5.4/1, D4).
 *
 * @package MhmCurrencySwitcher\Tests\Integration
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Integration;

use MhmCurrencySwitcher\Api\ConversionUnavailable;
use MhmCurrencySwitcher\Plugin;

/**
 * Class PublicApiContractTest
 */
class PublicApiContractTest extends MhmcsIntegrationTestCase {

	/**
	 * Undo what a test seeded straight onto the shared store or the filters.
	 *
	 * set_up() reconfigures through REST, which deliberately KEEPS a hidden
	 * base-coded row (CurrencyStore::set_visible_data), so a base row seeded
	 * here would otherwise leak into every later test of the run.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_all_filters( 'wc_get_price_decimals', 50 );

		$store = Plugin::currency_store();
		$base  = $store->get_base_currency();
		$rows  = array_values(
			array_filter(
				$store->get_currencies_raw(),
				static function ( array $row ) use ( $base ): bool {
					return ( $row['code'] ?? '' ) !== $base;
				}
			)
		);
		$store->set_data( $base, $rows );

		parent::tear_down();
	}

	/**
	 * Build one currency row.
	 *
	 * @param string               $code     Currency code.
	 * @param bool                 $enabled  Enabled flag.
	 * @param float                $rate     Raw rate.
	 * @param string               $fee_type Fee type.
	 * @param float                $fee      Fee value.
	 * @param array<string, mixed> $rounding Rounding block.
	 * @param int                  $decimals Decimals.
	 * @return array<string, mixed> Row.
	 */
	private function row( string $code, bool $enabled, float $rate, string $fee_type = 'none', float $fee = 0.0, array $rounding = array(), int $decimals = 2 ): array {
		return array(
			'code'     => $code,
			'enabled'  => $enabled,
			'rate'     => array(
				'type'  => 'manual',
				'value' => $rate,
			),
			'fee'      => array(
				'type'  => $fee_type,
				'value' => $fee,
			),
			'rounding' => array() !== $rounding ? $rounding : array(
				'type'     => 'disabled',
				'value'    => 0,
				'subtract' => 0,
			),
			'format'   => array(
				'symbol'       => $code,
				'decimals'     => $decimals,
				'decimal_sep'  => '.',
				'thousand_sep' => ',',
				'position'     => 'left',
			),
		);
	}

	/**
	 * Configure EUR (the standard target) with the given rate and fee.
	 *
	 * @param float  $rate     Raw rate.
	 * @param string $fee_type Fee type.
	 * @param float  $fee      Fee value.
	 * @return void
	 */
	private function configure_eur( float $rate, string $fee_type = 'none', float $fee = 0.0 ): void {
		$this->configure_currencies( array( $this->row( 'EUR', true, $rate, $fee_type, $fee ) ) );
	}

	/**
	 * Run a callable and return the ConversionUnavailable it throws.
	 *
	 * @param callable $call The API call.
	 * @return ConversionUnavailable The thrown exception.
	 */
	private function unavailable( callable $call ): ConversionUnavailable {
		try {
			$call();
		} catch ( ConversionUnavailable $e ) {
			return $e;
		}

		$this->fail( 'Expected ConversionUnavailable, nothing was thrown.' );
	}

	/**
	 * All four functions exist once the plugin has booted with WooCommerce.
	 *
	 * @return void
	 */
	public function test_functions_are_defined_after_boot(): void {
		foreach ( array( 'mhmcs_convert', 'mhmcs_can_convert', 'mhmcs_get_rate', 'mhmcs_get_decimals' ) as $name ) {
			$this->assertTrue( function_exists( $name ), $name . ' must be defined.' );
		}
	}

	/**
	 * The base currency returns the amount unchanged.
	 *
	 * @return void
	 */
	public function test_convert_base_returns_amount_unchanged(): void {
		$this->assertSame( 12.34, mhmcs_convert( 12.34, 'USD' ) );
	}

	/**
	 * B8: a hidden base-coded row with a rounding rule must not touch the base.
	 *
	 * The REST route strips a row whose code is the base, so the row is seeded
	 * on the shared store, which is how it survives in production too (a base
	 * change leaves the old row hidden).
	 *
	 * @return void
	 */
	public function test_convert_base_ignores_a_hidden_base_row_with_rounding(): void {
		$store   = Plugin::currency_store();
		$rows    = $store->get_currencies_raw();
		$rows[]  = $this->row(
			'USD',
			true,
			1.0,
			'none',
			0.0,
			array(
				'type'     => 'nearest',
				'value'    => 1,
				'subtract' => 0,
			)
		);
		$store->set_data( $store->get_base_currency(), $rows );
		$this->assertNotNull( $store->get_currency( 'USD' ), 'Fixture: the hidden base row must exist.' );

		$this->assertSame( 12.34, mhmcs_convert( 12.34, 'USD' ) );
	}

	/**
	 * The target code is trimmed and upper-cased.
	 *
	 * @return void
	 */
	public function test_convert_normalises_code(): void {
		$this->assertSame( 20.0, mhmcs_convert( 10.0, ' eur ' ) );
	}

	/**
	 * Zero converts to zero.
	 *
	 * @return void
	 */
	public function test_convert_zero_is_zero(): void {
		$this->assertSame( 0.0, mhmcs_convert( 0.0, 'EUR' ) );
	}

	/**
	 * A code that is not configured.
	 *
	 * @return void
	 */
	public function test_unknown_code_throws_unknown_currency(): void {
		$this->expectException( ConversionUnavailable::class );

		try {
			mhmcs_convert( 10.0, 'XYZ' );
		} catch ( ConversionUnavailable $e ) {
			$this->assertSame( ConversionUnavailable::UNKNOWN_CURRENCY, $e->get_reason() );
			throw $e;
		}
	}

	/**
	 * A malformed code is unknown, and the input never reaches the message.
	 *
	 * @return void
	 */
	public function test_malformed_code_throws_unknown_currency_and_message_omits_input(): void {
		$this->expectException( ConversionUnavailable::class );

		try {
			mhmcs_convert( 10.0, '<script>' );
		} catch ( ConversionUnavailable $e ) {
			$this->assertSame( ConversionUnavailable::UNKNOWN_CURRENCY, $e->get_reason() );
			$this->assertStringNotContainsString( '<', $e->getMessage() );
			$this->assertStringNotContainsStringIgnoringCase( 'script', $e->getMessage() );
			throw $e;
		}
	}

	/**
	 * A listed but disabled currency.
	 *
	 * @return void
	 */
	public function test_disabled_row_throws_disabled(): void {
		$this->configure_currencies( array( $this->row( 'GBP', false, 1.5 ) ) );

		$this->expectException( ConversionUnavailable::class );

		try {
			mhmcs_convert( 10.0, 'GBP' );
		} catch ( ConversionUnavailable $e ) {
			$this->assertSame( ConversionUnavailable::DISABLED, $e->get_reason() );
			throw $e;
		}
	}

	/**
	 * A raw rate of zero.
	 *
	 * @return void
	 */
	public function test_zero_rate_throws_no_usable_rate(): void {
		$this->configure_eur( 0.0 );

		$this->expectException( ConversionUnavailable::class );

		try {
			mhmcs_convert( 10.0, 'EUR' );
		} catch ( ConversionUnavailable $e ) {
			$this->assertSame( ConversionUnavailable::NO_USABLE_RATE, $e->get_reason() );
			throw $e;
		}
	}

	/**
	 * A -100% fee wipes the rate out.
	 *
	 * @return void
	 */
	public function test_minus_100_fee_throws_no_usable_rate(): void {
		$this->configure_eur( 2.0, 'percentage', -100.0 );

		$this->expectException( ConversionUnavailable::class );

		try {
			mhmcs_convert( 10.0, 'EUR' );
		} catch ( ConversionUnavailable $e ) {
			$this->assertSame( ConversionUnavailable::NO_USABLE_RATE, $e->get_reason() );
			throw $e;
		}
	}

	/**
	 * A fixed fee cannot manufacture a rate from zero.
	 *
	 * @return void
	 */
	public function test_zero_raw_plus_fixed_fee_throws_no_usable_rate(): void {
		$this->configure_eur( 0.0, 'fixed', 2.0 );

		$this->expectException( ConversionUnavailable::class );

		try {
			mhmcs_convert( 10.0, 'EUR' );
		} catch ( ConversionUnavailable $e ) {
			$this->assertSame( ConversionUnavailable::NO_USABLE_RATE, $e->get_reason() );
			throw $e;
		}
	}

	/**
	 * An overflowing product throws NOT_FINITE instead of returning INF.
	 *
	 * @return void
	 */
	public function test_infinite_result_throws_not_finite(): void {
		$this->expectException( ConversionUnavailable::class );

		try {
			mhmcs_convert( 1e308, 'EUR' );
		} catch ( ConversionUnavailable $e ) {
			$this->assertSame( ConversionUnavailable::NOT_FINITE, $e->get_reason() );
			throw $e;
		}
	}

	/**
	 * Negative, NaN and INF amounts are invalid arguments.
	 *
	 * @return void
	 */
	public function test_negative_nan_inf_amount_throw_invalid_argument(): void {
		foreach ( array( 'negative' => -1.0, 'NaN' => NAN, 'INF' => INF ) as $label => $amount ) {
			$thrown = null;

			try {
				mhmcs_convert( $amount, 'EUR' );
			} catch ( \InvalidArgumentException $e ) {
				$thrown = $e;
			}

			$this->assertInstanceOf( \InvalidArgumentException::class, $thrown, $label . ' amount must throw InvalidArgumentException.' );
		}
	}

	/**
	 * The exception is a RuntimeException and carries a reason.
	 *
	 * @return void
	 */
	public function test_conversion_unavailable_is_a_runtime_exception(): void {
		$e = new ConversionUnavailable( ConversionUnavailable::DISABLED, 'message' );

		$this->assertInstanceOf( \RuntimeException::class, $e );
		$this->assertSame( 'disabled', $e->get_reason() );
		$this->assertSame( 'message', $e->getMessage() );
		$this->assertSame( 'unknown_currency', ConversionUnavailable::UNKNOWN_CURRENCY );
		$this->assertSame( 'disabled', ConversionUnavailable::DISABLED );
		$this->assertSame( 'no_usable_rate', ConversionUnavailable::NO_USABLE_RATE );
		$this->assertSame( 'not_finite', ConversionUnavailable::NOT_FINITE );
		$this->assertFalse( ( new \ReflectionClass( ConversionUnavailable::class ) )->isFinal(), 'Not final: consumers mock it.' );
	}

	/**
	 * A string amount from a strict_types file is a TypeError (D4).
	 *
	 * @return void
	 */
	public function test_string_amount_from_strict_file_is_type_error(): void {
		$this->expectException( \TypeError::class );

		mhmcs_convert( '10', 'EUR' );
	}

	/**
	 * mhmcs_can_convert answers false for malformed input and never throws.
	 *
	 * @return void
	 */
	public function test_can_convert_false_for_malformed_never_throws(): void {
		foreach ( array( '<script>', '', 'EU', 'EURO', '12A' ) as $input ) {
			$this->assertFalse( mhmcs_can_convert( $input ), var_export( $input, true ) . ' must not be convertible.' );
		}

		$this->assertTrue( mhmcs_can_convert( ' eur ' ) );
		$this->assertTrue( mhmcs_can_convert( 'usd' ) );
	}

	/**
	 * The base answers true before the code shape is looked at, like the other
	 * three functions: a base option that is not three letters still converts
	 * to itself.
	 *
	 * @return void
	 */
	public function test_can_convert_checks_the_base_before_the_code_shape(): void {
		$filter = static function () {
			return 'BTC1';
		};
		add_filter( 'option_woocommerce_currency', $filter );

		try {
			$this->assertSame( 'BTC1', Plugin::currency_store()->get_base_currency(), 'Fixture: the base must be filtered to a non-ISO shape.' );
			$this->assertTrue( mhmcs_can_convert( 'btc1' ) );
		} finally {
			remove_filter( 'option_woocommerce_currency', $filter );
		}
	}

	/**
	 * Base rate is 1.0; a target's rate is the effective rate, fee included.
	 *
	 * @return void
	 */
	public function test_get_rate_base_is_one_and_target_is_effective_rate(): void {
		$this->configure_eur( 2.0, 'percentage', 10.0 );

		$this->assertSame( 1.0, mhmcs_get_rate( 'USD' ) );
		$this->assertSame( 2.2, mhmcs_get_rate( 'EUR' ) );
	}

	/**
	 * Spec §8 T4: mhmcs_get_rate() is the rate the order records.
	 *
	 * A fee-bearing EUR row, an EUR visitor, the classic checkout action: the
	 * stored `_mhmcs_exchange_rate` must be exactly what the API reports. The
	 * base-currency visitor records 1.0, and so does the API.
	 *
	 * @return void
	 */
	public function test_get_rate_equals_the_rate_the_order_records(): void {
		$this->configure_eur( 2.0, 'percentage', 10.0 );
		$this->set_visitor_currency( 'EUR' );
		$this->reset_detection_service();
		$this->reset_conversion_context();

		$order = new \WC_Order();
		do_action( 'woocommerce_checkout_create_order', $order, array() );

		$this->assertSame( 'EUR', $order->get_meta( '_mhmcs_currency_code' ), 'Fixture: the order must be recorded in EUR.' );
		$this->assertSame( 2.2, (float) $order->get_meta( '_mhmcs_exchange_rate' ), 'Fixture: the fee must be in the recorded rate.' );
		$this->assertSame( (float) $order->get_meta( '_mhmcs_exchange_rate' ), mhmcs_get_rate( 'EUR' ) );

		// Base arm: a visitor in the shop's own currency.
		$this->set_visitor_currency( 'USD' );
		$this->reset_detection_service();
		$this->reset_conversion_context();

		$base_order = new \WC_Order();
		do_action( 'woocommerce_checkout_create_order', $base_order, array() );

		$this->assertSame( 'USD', $base_order->get_meta( '_mhmcs_currency_code' ), 'Fixture: the order must be recorded in the base.' );
		$this->assertSame( 1.0, (float) $base_order->get_meta( '_mhmcs_exchange_rate' ) );
		$this->assertSame( 1.0, mhmcs_get_rate( 'USD' ) );
	}

	/**
	 * get_rate throws with the reason when the target is not sellable.
	 *
	 * @return void
	 */
	public function test_get_rate_throws_when_not_sellable(): void {
		$this->configure_currencies( array( $this->row( 'GBP', false, 1.5 ), $this->row( 'EUR', true, 0.0 ) ) );

		$this->assertSame( ConversionUnavailable::DISABLED, $this->unavailable( static function () { mhmcs_get_rate( 'GBP' ); } )->get_reason() );
		$this->assertSame( ConversionUnavailable::NO_USABLE_RATE, $this->unavailable( static function () { mhmcs_get_rate( 'EUR' ); } )->get_reason() );
		$this->assertSame( ConversionUnavailable::UNKNOWN_CURRENCY, $this->unavailable( static function () { mhmcs_get_rate( 'XYZ' ); } )->get_reason() );
		$this->assertSame( ConversionUnavailable::UNKNOWN_CURRENCY, $this->unavailable( static function () { mhmcs_get_rate( '<b>' ); } )->get_reason() );
	}

	/**
	 * A zero-decimal row answers 0, not the fallback.
	 *
	 * @return void
	 */
	public function test_get_decimals_jpy_zero(): void {
		$this->configure_currencies( array( $this->row( 'JPY', true, 150.0, 'none', 0.0, array(), 0 ) ) );
		update_option( 'woocommerce_price_num_decimals', 2 );

		$this->assertSame( 0, mhmcs_get_decimals( 'JPY' ) );
	}

	/**
	 * A row without its own decimals falls back to WooCommerce's option.
	 *
	 * @return void
	 */
	public function test_get_decimals_falls_back_to_wc_option_when_row_has_none(): void {
		$store = Plugin::currency_store();
		$rows  = $store->get_currencies_raw();

		foreach ( $rows as $index => $row ) {
			if ( 'EUR' === ( $row['code'] ?? '' ) ) {
				unset( $rows[ $index ]['format']['decimals'] );
			}
		}

		$store->set_data( $store->get_base_currency(), $rows );
		$this->assertNull( $store->own_decimals( 'EUR' ), 'Fixture: EUR must carry no decimals.' );

		update_option( 'woocommerce_price_num_decimals', 3 );

		$this->assertSame( 3, mhmcs_get_decimals( 'EUR' ) );
		$this->assertSame( 3, mhmcs_get_decimals( 'USD' ) );
	}

	/**
	 * With no option row at all, the fallback is 2 (WooCommerce's own default).
	 *
	 * @return void
	 */
	public function test_get_decimals_defaults_to_two_when_option_row_missing(): void {
		delete_option( 'woocommerce_price_num_decimals' );
		$this->assertFalse( get_option( 'woocommerce_price_num_decimals' ), 'Fixture: the option row must be gone.' );

		$this->assertSame( 2, mhmcs_get_decimals( 'USD' ) );
	}

	/**
	 * Another plugin filtering wc_get_price_decimals does not change the answer.
	 *
	 * @return void
	 */
	public function test_get_decimals_unaffected_by_wc_filter(): void {
		update_option( 'woocommerce_price_num_decimals', 3 );
		add_filter(
			'wc_get_price_decimals',
			static function () {
				return 5;
			},
			50
		);
		$this->assertSame( 5, wc_get_price_decimals(), 'Fixture: the filter must be live.' );

		$this->assertSame( 3, mhmcs_get_decimals( 'USD' ) );
	}

	/**
	 * A disabled but listed currency still reports its decimals.
	 *
	 * @return void
	 */
	public function test_get_decimals_disabled_row_returns_value(): void {
		$this->configure_currencies( array( $this->row( 'GBP', false, 1.5, 'none', 0.0, array(), 3 ) ) );

		$this->assertSame( 3, mhmcs_get_decimals( 'GBP' ) );
		$this->assertSame( 3, mhmcs_get_decimals( ' gbp ' ) );
	}

	/**
	 * An unlisted or malformed currency has no decimals to report.
	 *
	 * @return void
	 */
	public function test_get_decimals_unknown_throws_unknown_currency(): void {
		$this->assertSame( ConversionUnavailable::UNKNOWN_CURRENCY, $this->unavailable( static function () { mhmcs_get_decimals( 'XYZ' ); } )->get_reason() );
		$this->assertSame( ConversionUnavailable::UNKNOWN_CURRENCY, $this->unavailable( static function () { mhmcs_get_decimals( '<b>' ); } )->get_reason() );
	}

	/**
	 * Spec §7: no message, for any reason, carries markup.
	 *
	 * @return void
	 */
	public function test_messages_carry_no_markup_for_any_reason(): void {
		$this->configure_currencies( array( $this->row( 'GBP', false, 1.5 ), $this->row( 'EUR', true, 2.0 ), $this->row( 'SEK', true, 0.0 ) ) );

		$cases = array(
			ConversionUnavailable::UNKNOWN_CURRENCY => static function () {
				mhmcs_convert( 1.0, '<img src=x onerror=alert(1)>' );
			},
			ConversionUnavailable::DISABLED         => static function () {
				mhmcs_convert( 1.0, 'GBP' );
			},
			ConversionUnavailable::NO_USABLE_RATE   => static function () {
				mhmcs_convert( 1.0, 'SEK' );
			},
			ConversionUnavailable::NOT_FINITE       => static function () {
				mhmcs_convert( 1e308, 'EUR' );
			},
		);

		foreach ( $cases as $reason => $call ) {
			$e = $this->unavailable( $call );
			$this->assertSame( $reason, $e->get_reason() );
			$this->assertNotSame( '', $e->getMessage(), $reason . ' must carry a message.' );
			$this->assertStringNotContainsString( '<', $e->getMessage(), $reason );
			$this->assertStringNotContainsString( '>', $e->getMessage(), $reason );
		}
	}
}
