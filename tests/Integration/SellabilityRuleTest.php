<?php
/**
 * Integration tests: the one sellability rule (Converter::is_sellable) as
 * seen through currency detection.
 *
 * Each row below is asserted against the ABSOLUTE expected column, never
 * against another surface's answer: two surfaces that are wrong in the same
 * way would otherwise agree with each other.
 *
 * @package MhmCurrencySwitcher\Tests\Integration
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Integration;

/**
 * Class SellabilityRuleTest
 */
class SellabilityRuleTest extends MhmcsIntegrationTestCase {

	/**
	 * Build one currency row.
	 *
	 * @param string $code     Currency code.
	 * @param bool   $enabled  Enabled flag.
	 * @param float  $rate     Raw rate.
	 * @param string $fee_type Fee type.
	 * @param float  $fee      Fee value.
	 * @return array<string, mixed> Row.
	 */
	private function row( string $code, bool $enabled, float $rate, string $fee_type = 'none', float $fee = 0.0 ): array {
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
			'rounding' => array(
				'type'     => 'disabled',
				'value'    => 0,
				'subtract' => 0,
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
	 * Absolute table: code => sellable, with the fixture rows.
	 *
	 * @return array<string, bool> Expected sellability per code.
	 */
	private function seed(): array {
		$this->configure_currencies(
			array(
				$this->row( 'EUR', true, 2.0 ),
				$this->row( 'GBP', false, 1.5 ),
				$this->row( 'JPY', true, 0.0 ),
				$this->row( 'CHF', true, 1.0, 'percentage', -100.0 ),
				$this->row( 'SEK', true, 0.0, 'fixed', 2.0 ),
			)
		);

		return array(
			'EUR' => true,
			'GBP' => false,
			'JPY' => false,
			'CHF' => false,
			'SEK' => false,
			'USD' => true,
		);
	}

	/**
	 * Detection honours the sellability table.
	 *
	 * @return void
	 */
	public function test_detection_follows_the_absolute_sellability_table(): void {
		$detection = $this->shared_detection_service();
		$this->assertNotNull( $detection, 'Guard: the shared service must be reachable.' );

		foreach ( $this->seed() as $code => $sellable ) {
			$this->reset_detection_service();
			$this->set_visitor_currency( $code );

			$this->assertSame(
				$sellable ? $code : 'USD',
				$detection->get_current_currency(),
				$code . ( $sellable ? ' is sellable, detection must keep it.' : ' is not sellable, detection must fall back to the base.' )
			);
		}
	}

	/**
	 * The public API honours the same absolute table.
	 *
	 * @return void
	 */
	public function test_can_convert_follows_the_absolute_sellability_table(): void {
		foreach ( $this->seed() as $code => $sellable ) {
			$this->assertSame(
				$sellable,
				mhmcs_can_convert( $code ),
				$code . ( $sellable ? ' is sellable, mhmcs_can_convert must say so.' : ' is not sellable, mhmcs_can_convert must refuse it.' )
			);
		}
	}
}
