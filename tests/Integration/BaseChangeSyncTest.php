<?php
/**
 * Integration tests: the rate sync stamps the rows it updates with ITS base,
 * marks the rows it did not get a rate for, and re-reads the store after the
 * (slow) fetch so nothing written during the fetch is overwritten.
 *
 * @package MhmCurrencySwitcher\Tests\Integration
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Integration;

use MhmCurrencySwitcher\Core\CurrencyStore;
use MhmCurrencySwitcher\Core\RateProvider;

/**
 * Class BaseChangeSyncTest
 */
class BaseChangeSyncTest extends MhmcsIntegrationTestCase {

	/**
	 * Drop the HTTP stub and the transients this suite may have primed.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'pre_update_option_' . CurrencyStore::OPTION_KEY );

		foreach ( array( 'USD', 'TRY', 'GBP' ) as $base ) {
			delete_transient( RateProvider::TRANSIENT_KEY_PREFIX . $base );
		}

		delete_option( RateProvider::LAST_SYNC_OPTION );
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * Answer every rate request with the given rates.
	 *
	 * @param array<string, float> $rates      Rates the stubbed API serves.
	 * @param callable|null        $during_fetch Optional callback run inside the HTTP call.
	 * @return void
	 */
	private function stub_rates( array $rates, ?callable $during_fetch = null ): void {
		add_filter(
			'pre_http_request',
			static function () use ( $rates, $during_fetch ) {
				if ( null !== $during_fetch ) {
					$during_fetch();
				}

				return array(
					'headers'  => array(),
					'body'     => (string) wp_json_encode( array( 'rates' => $rates ) ),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
		);
	}

	/**
	 * Build a stored row.
	 *
	 * @param string $code Currency code.
	 * @param string $type auto|manual.
	 * @param float  $value Rate value.
	 * @param string $base Base stamp.
	 * @return array<string, mixed>
	 */
	private function row( string $code, string $type, float $value, string $base ): array {
		return array(
			'code'    => $code,
			'enabled' => true,
			'rate'    => array(
				'type'  => $type,
				'value' => $value,
				'base'  => $base,
			),
		);
	}

	/**
	 * Write the stored option directly (the shared store re-reads on load()).
	 *
	 * @param string                           $base Stored base.
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @return void
	 */
	private function write_store( string $base, array $rows ): void {
		update_option(
			CurrencyStore::OPTION_KEY,
			(string) wp_json_encode(
				array(
					'base_currency' => $base,
					'currencies'    => $rows,
				)
			)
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
	 * R1: the sync moves `last_sync.base`, but a row the provider skipped keeps
	 * its old stamp and is marked missed, so it stays stale.
	 *
	 * @return void
	 */
	public function test_partial_response_keeps_skipped_row_stale(): void {
		$this->write_store(
			'USD',
			array(
				$this->row( 'EUR', 'auto', 0.9, 'USD' ),
				$this->row( 'GBP', 'auto', 0.8, 'USD' ),
			)
		);
		update_option( 'woocommerce_currency', 'TRY' );
		$this->stub_rates( array( 'EUR' => 0.03 ) );

		do_action( 'mhmcs_update_rates' );

		$rows = $this->stored_rows();

		$this->assertSame( 'TRY', $rows['EUR']['rate']['base'], 'The updated row carries the sync base.' );
		$this->assertArrayNotHasKey( 'missed', $rows['EUR']['rate'] );
		$this->assertSame( 'USD', $rows['GBP']['rate']['base'], 'The skipped row keeps its old base stamp.' );
		$this->assertSame( 'TRY', $rows['GBP']['rate']['missed'] );
		$this->assertEqualsWithDelta( 0.8, $rows['GBP']['rate']['value'], 0.0001 );

		$last = get_option( RateProvider::LAST_SYNC_OPTION );
		$this->assertSame( 'TRY', $last['base'], 'The sync itself moved to the new base.' );
	}

	/**
	 * G1: the row whose code is the current base is hidden; the sync gives it
	 * neither a rate nor a missed mark.
	 *
	 * @return void
	 */
	public function test_hidden_base_row_gets_no_rate_or_missed(): void {
		$this->write_store(
			'USD',
			array(
				$this->row( 'EUR', 'auto', 0.9, 'USD' ),
				$this->row( 'GBP', 'auto', 0.8, 'USD' ),
			)
		);
		update_option( 'woocommerce_currency', 'GBP' );
		$this->stub_rates( array( 'EUR' => 1.1 ) );

		do_action( 'mhmcs_update_rates' );

		$rows = $this->stored_rows();

		$this->assertArrayHasKey( 'GBP', $rows, 'The hidden row is carried over.' );
		$this->assertEqualsWithDelta( 0.8, $rows['GBP']['rate']['value'], 0.0001 );
		$this->assertArrayNotHasKey( 'missed', $rows['GBP']['rate'] );
		$this->assertSame( 'USD', $rows['GBP']['rate']['base'] );
		$this->assertSame( 'GBP', $rows['EUR']['rate']['base'] );
	}

	/**
	 * G7: a stamp written to a manual row while the fetch is in flight (the
	 * base-change hook) survives, because the list is re-read before the save.
	 *
	 * @return void
	 */
	public function test_hook_during_fetch_is_not_overwritten(): void {
		$manual = $this->row( 'GBP', 'manual', 0.8, 'USD' );
		unset( $manual['rate']['base'] );

		$this->write_store(
			'USD',
			array(
				$this->row( 'EUR', 'auto', 0.9, 'USD' ),
				$manual,
			)
		);

		$this->stub_rates(
			array( 'EUR' => 0.95 ),
			function (): void {
				update_option( 'woocommerce_currency', 'TRY' );

				// Stands in for the base-change hook, which does not exist yet.
				$rows                        = $this->stored_rows();
				$rows['GBP']['rate']['base'] = 'USD';
				$this->write_store( 'USD', array_values( $rows ) );
			}
		);

		do_action( 'mhmcs_update_rates' );

		$rows = $this->stored_rows();

		$this->assertSame( 'USD', $rows['GBP']['rate']['base'], 'The stamp written during the fetch was overwritten by a pre-fetch list.' );
		$this->assertEqualsWithDelta( 0.95, $rows['EUR']['rate']['value'], 0.0001 );
	}

	/**
	 * A sync whose save fails records nothing.
	 *
	 * @return void
	 */
	public function test_failed_save_records_no_sync(): void {
		$this->write_store( 'USD', array( $this->row( 'EUR', 'auto', 0.9, 'USD' ) ) );
		delete_option( RateProvider::LAST_SYNC_OPTION );

		add_filter(
			'pre_update_option_' . CurrencyStore::OPTION_KEY,
			static function ( $value, $old_value ) {
				unset( $value );
				return $old_value;
			},
			10,
			2
		);

		$this->stub_rates( array( 'EUR' => 0.95 ) );

		do_action( 'mhmcs_update_rates' );

		$this->assertFalse( get_option( RateProvider::LAST_SYNC_OPTION, false ), 'A failed save must not stamp a sync.' );
		$this->assertEqualsWithDelta( 0.9, $this->stored_rows()['EUR']['rate']['value'], 0.0001 );
	}
}
