<?php
/**
 * Integration tests: the public conversion API equals the storefront line
 * price and ignores request context (spec §8 T1, T2; goal G1, G2).
 *
 * The line is built the way a consuming plugin builds it: a
 * `woocommerce_before_calculate_totals` callback writes a FLOAT base price
 * onto the line product (spec §5.4/7), and the same float is handed to
 * mhmcs_convert(). The two numbers must be identical, not merely close.
 *
 * @package MhmCurrencySwitcher\Tests\Integration
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Integration;

/**
 * Class PublicApiLineParityTest
 */
class PublicApiLineParityTest extends MhmcsIntegrationTestCase {

	/**
	 * Base price the line callback writes onto the line product.
	 *
	 * @var float
	 */
	private $line_base = 0.0;

	/**
	 * The registered before-calculate-totals callback, removed in tear_down().
	 *
	 * @var callable|null
	 */
	private $line_callback;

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
	 * Remove the callback, empty the cart, leave the admin screen.
	 *
	 * @return void
	 */
	public function tear_down() {
		if ( null !== $this->line_callback ) {
			remove_action( 'woocommerce_before_calculate_totals', $this->line_callback );
			$this->line_callback = null;
		}

		WC()->cart->empty_cart();
		set_current_screen( 'front' );

		parent::tear_down();
	}

	/**
	 * Fee x rounding rows over three bases, plus the row where rounding would
	 * destroy the price (0.2 with "nearest 1 subtract 0.01").
	 *
	 * @return array<string, array{0: float, 1: array<string, mixed>, 2: array<string, mixed>}>
	 */
	public static function parity_rows(): array {
		$fees = array(
			'fee none'      => array(
				'type'  => 'none',
				'value' => 0,
			),
			'fee pct 3'     => array(
				'type'  => 'percentage',
				'value' => 3,
			),
			'fee fixed .05' => array(
				'type'  => 'fixed',
				'value' => 0.05,
			),
		);

		$roundings = array(
			'round off'        => array(
				'type'     => 'disabled',
				'value'    => 0,
				'subtract' => 0,
			),
			'nearest 1 -0.01'  => array(
				'type'     => 'nearest',
				'value'    => 1,
				'subtract' => 0.01,
			),
			'up 0.5'           => array(
				'type'     => 'up',
				'value'    => 0.5,
				'subtract' => 0,
			),
			'down 0.1'         => array(
				'type'     => 'down',
				'value'    => 0.1,
				'subtract' => 0,
			),
		);

		$rows = array();

		foreach ( array( 19.99, 0.2, 1234.567891 ) as $base ) {
			foreach ( $fees as $fee_name => $fee ) {
				foreach ( $roundings as $round_name => $rounding ) {
					$rows[ $base . ' / ' . $fee_name . ' / ' . $round_name ] = array( $base, $fee, $rounding );
				}
			}
		}

		$rows['rounding would destroy the price: 0.2 / nearest 1 -0.01'] = array( 0.2, $fees['fee none'], $roundings['nearest 1 -0.01'] );

		return $rows;
	}

	/**
	 * Configure EUR for a row.
	 *
	 * @param array<string, mixed> $fee      Fee block.
	 * @param array<string, mixed> $rounding Rounding block.
	 * @return void
	 */
	private function configure_row( array $fee, array $rounding ): void {
		$this->configure_currency(
			array(
				'code'     => 'EUR',
				'enabled'  => true,
				'rate'     => array(
					'type'  => 'manual',
					'value' => 1.0837,
				),
				'fee'      => $fee,
				'rounding' => $rounding,
				'format'   => array(
					'symbol'       => 'EUR',
					'decimals'     => 2,
					'decimal_sep'  => '.',
					'thousand_sep' => ',',
					'position'     => 'left',
				),
			)
		);
	}

	/**
	 * Build the cart line as a consumer would and return its get_price().
	 *
	 * @param float $base Base price written onto the line product.
	 * @return float The storefront line price.
	 */
	private function cart_line_price( float $base ): float {
		$product = $this->create_simple_product( 100.0 );

		$this->line_base     = $base;
		$this->line_callback = function ( $cart ): void {
			foreach ( $cart->get_cart() as $item ) {
				$item['data']->set_price( (float) $this->line_base );
			}
		};
		add_action( 'woocommerce_before_calculate_totals', $this->line_callback );

		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product->get_id(), 1 );
		WC()->cart->calculate_totals();

		$items = WC()->cart->get_cart();
		$item  = reset( $items );
		$this->assertNotFalse( $item, 'The product must be in the cart.' );

		return (float) $item['data']->get_price();
	}

	/**
	 * T1: the API result is the cart line price, bit for bit.
	 *
	 * @dataProvider parity_rows
	 *
	 * @param float                $base     Base price.
	 * @param array<string, mixed> $fee      Fee block.
	 * @param array<string, mixed> $rounding Rounding block.
	 * @return void
	 */
	public function test_api_equals_cart_line_get_price( float $base, array $fee, array $rounding ): void {
		$this->configure_row( $fee, $rounding );
		$this->set_visitor_currency( 'EUR' );
		$this->reset_detection_service();

		$line = $this->cart_line_price( $base );

		$this->assertGreaterThan( 0.0, $line, 'Fixture: the line must have been converted.' );
		$this->assertSame( $line, mhmcs_convert( $base, 'EUR' ) );
	}

	/**
	 * T2: the result does not depend on visitor cookie, admin screen or session.
	 *
	 * @return void
	 */
	public function test_api_ignores_visitor_session_and_context(): void {
		$this->configure_row(
			array(
				'type'  => 'percentage',
				'value' => 3,
			),
			array(
				'type'     => 'nearest',
				'value'    => 1,
				'subtract' => 0.01,
			)
		);

		$expected = mhmcs_convert( 19.99, 'EUR' );
		$this->assertGreaterThan( 19.99, $expected, 'Fixture: EUR must be converted.' );

		// (a) The visitor is in another currency.
		$this->configure_currencies(
			array(
				array(
					'code'     => 'EUR',
					'enabled'  => true,
					'rate'     => array(
						'type'  => 'manual',
						'value' => 1.0837,
					),
					'fee'      => array(
						'type'  => 'percentage',
						'value' => 3,
					),
					'rounding' => array(
						'type'     => 'nearest',
						'value'    => 1,
						'subtract' => 0.01,
					),
					'format'   => array(
						'symbol'       => 'EUR',
						'decimals'     => 2,
						'decimal_sep'  => '.',
						'thousand_sep' => ',',
						'position'     => 'left',
					),
				),
				array(
					'code'     => 'GBP',
					'enabled'  => true,
					'rate'     => array(
						'type'  => 'manual',
						'value' => 0.79,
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
						'symbol'       => 'GBP',
						'decimals'     => 2,
						'decimal_sep'  => '.',
						'thousand_sep' => ',',
						'position'     => 'left',
					),
				),
			)
		);
		$this->set_visitor_currency( 'GBP' );
		$this->reset_detection_service();
		$this->assertSame( $expected, mhmcs_convert( 19.99, 'EUR' ), '(a) visitor cookie GBP' );

		// (b) Admin context.
		set_current_screen( 'dashboard' );
		$this->assertSame( $expected, mhmcs_convert( 19.99, 'EUR' ), '(b) admin screen' );
		set_current_screen( 'front' );

		// (c) No WooCommerce session.
		$session      = WC()->session;
		WC()->session = null;
		try {
			$this->assertSame( $expected, mhmcs_convert( 19.99, 'EUR' ), '(c) no session' );
		} finally {
			WC()->session = $session;
		}
	}
}
