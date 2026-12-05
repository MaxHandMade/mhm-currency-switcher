<?php
/**
 * The public conversion API: four global functions for other plugins.
 *
 * Loaded ONLY by an explicit require_once in the WooCommerce branch of the
 * plugins_loaded callback in mhm-currency-switcher.php, before
 * Plugin::bootstrap(). Never through Composer `autoload.files`: vendor/ does
 * not ship, so such functions would exist in development and tests and be
 * missing from the released ZIP.
 *
 * Each function is wrapped in function_exists() so a second active copy of
 * the plugin does not fatal with "Cannot redeclare".
 *
 * A consumer detects the API at plugins_loaded priority 11 or later with
 * function_exists( 'mhmcs_convert' ).
 *
 * @package MhmCurrencySwitcher\Api
 */

declare(strict_types=1);

use MhmCurrencySwitcher\Api\ConversionUnavailable;
use MhmCurrencySwitcher\Core\Converter;
use MhmCurrencySwitcher\Plugin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mhmcs_can_convert' ) ) {
	/**
	 * Whether amounts can be converted to this currency right now.
	 *
	 * True for the shop's base currency. Otherwise true only when the currency
	 * is configured, enabled and has a usable rate — the same rule the
	 * storefront's currency detection applies. Never throws: a malformed code
	 * is simply false.
	 *
	 * @since 2.4.0
	 *
	 * @param string $to Target currency code (ISO 4217); trimmed and upper-cased.
	 * @return bool True when the currency can be converted to; mhmcs_convert()
	 *              may still reject the amount.
	 */
	function mhmcs_can_convert( string $to ): bool {
		$store = Plugin::currency_store();
		$code  = strtoupper( trim( $to ) );

		if ( $code === $store->get_base_currency() ) {
			return true;
		}

		if ( 1 !== preg_match( '/^[A-Z]{3}$/', $code ) ) {
			return false;
		}

		$converter = new Converter( $store );

		return $converter->is_sellable( $code );
	}
}

if ( ! function_exists( 'mhmcs_convert' ) ) {
	/**
	 * Convert an amount from the shop's base currency to another currency.
	 *
	 * The result uses the same rate, fee and rounding rule the storefront
	 * applies to a cart line: effective rate (fee included) and the currency's
	 * rounding rule. It is NOT rounded to the currency's decimals; use
	 * mhmcs_get_decimals() for that. Per-product fixed prices are not
	 * involved: this converts an amount, not a product.
	 *
	 * The base currency returns the amount unchanged. Zero returns 0.0.
	 *
	 * The amount is a float. WooCommerce prices are strings: cast them with
	 * (float) yourself. From a strict_types=1 file a string is a TypeError. For
	 * a negative amount, convert its magnitude and restore the sign.
	 *
	 * @since 2.4.0
	 *
	 * @param float  $amount Non-negative, finite amount in the base currency.
	 * @param string $to     Target currency code (ISO 4217); trimmed and upper-cased.
	 * @return float Converted amount.
	 *
	 * @throws \InvalidArgumentException When the amount is negative, NaN or INF.
	 * @throws ConversionUnavailable     When the currency cannot be converted to;
	 *                                   see get_reason().
	 */
	function mhmcs_convert( float $amount, string $to ): float {
		if ( ! is_finite( $amount ) || $amount < 0.0 ) {
			$e = new \InvalidArgumentException( esc_html( 'mhmcs_convert(): the amount must be a finite number of zero or more.' ) );
			throw $e;
		}

		$store = Plugin::currency_store();
		$code  = strtoupper( trim( $to ) );

		if ( $code === $store->get_base_currency() ) {
			return $amount;
		}

		if ( 1 !== preg_match( '/^[A-Z]{3}$/', $code ) ) {
			$e = new ConversionUnavailable( ConversionUnavailable::UNKNOWN_CURRENCY, esc_html( 'mhmcs_convert(): the currency code is not a three-letter ISO 4217 code.' ) );
			throw $e;
		}

		$converter = new Converter( $store );
		$reason    = $converter->unsellable_reason( $code );

		if ( null !== $reason ) {
			$e = new ConversionUnavailable( $reason, esc_html( sprintf( 'mhmcs_convert(): cannot convert to %1$s (%2$s).', $code, $reason ) ) );
			throw $e;
		}

		$result = $converter->convert_with_rounding( $amount, $code );

		if ( ! is_finite( $result ) ) {
			$e = new ConversionUnavailable( ConversionUnavailable::NOT_FINITE, esc_html( sprintf( 'mhmcs_convert(): the amount converted to %s is not a finite number.', $code ) ) );
			throw $e;
		}

		return $result;
	}
}

if ( ! function_exists( 'mhmcs_get_rate' ) ) {
	/**
	 * The effective exchange rate (fee included) from the base currency.
	 *
	 * This is the rate the plugin records on an order as _mhmcs_exchange_rate.
	 * The base currency is 1.0. Informational: mhmcs_convert() is not always
	 * amount × rate, because the currency's rounding rule applies on top.
	 *
	 * @since 2.4.0
	 *
	 * @param string $to Target currency code (ISO 4217); trimmed and upper-cased.
	 * @return float Effective rate.
	 *
	 * @throws ConversionUnavailable When the currency cannot be converted to;
	 *                               see get_reason().
	 */
	function mhmcs_get_rate( string $to ): float {
		$store = Plugin::currency_store();
		$code  = strtoupper( trim( $to ) );

		if ( $code === $store->get_base_currency() ) {
			return 1.0;
		}

		if ( 1 !== preg_match( '/^[A-Z]{3}$/', $code ) ) {
			$e = new ConversionUnavailable( ConversionUnavailable::UNKNOWN_CURRENCY, esc_html( 'mhmcs_get_rate(): the currency code is not a three-letter ISO 4217 code.' ) );
			throw $e;
		}

		$converter = new Converter( $store );
		$reason    = $converter->unsellable_reason( $code );

		if ( null !== $reason ) {
			$e = new ConversionUnavailable( $reason, esc_html( sprintf( 'mhmcs_get_rate(): no rate for %1$s (%2$s).', $code, $reason ) ) );
			throw $e;
		}

		return $converter->get_rate( $code );
	}
}

if ( ! function_exists( 'mhmcs_get_decimals' ) ) {
	/**
	 * How many decimals a currency's prices are shown with.
	 *
	 * The currency's own configured decimals (0 included), or WooCommerce's
	 * own option read unfiltered (woocommerce_price_num_decimals, default 2)
	 * when the row has none and for the base currency. A disabled but
	 * configured currency still answers: decimals are formatting, not
	 * permission to sell.
	 *
	 * @since 2.4.0
	 *
	 * @param string $currency Currency code (ISO 4217); trimmed and upper-cased.
	 * @return int Number of decimals.
	 *
	 * @throws ConversionUnavailable With reason UNKNOWN_CURRENCY when the
	 *                               currency is not configured.
	 */
	function mhmcs_get_decimals( string $currency ): int {
		$store    = Plugin::currency_store();
		$code     = strtoupper( trim( $currency ) );
		$fallback = absint( get_option( 'woocommerce_price_num_decimals', 2 ) );

		if ( $code === $store->get_base_currency() ) {
			return $fallback;
		}

		if ( 1 !== preg_match( '/^[A-Z]{3}$/', $code ) ) {
			$e = new ConversionUnavailable( ConversionUnavailable::UNKNOWN_CURRENCY, esc_html( 'mhmcs_get_decimals(): the currency code is not a three-letter ISO 4217 code.' ) );
			throw $e;
		}

		if ( null === $store->get_currency( $code ) ) {
			$e = new ConversionUnavailable( ConversionUnavailable::UNKNOWN_CURRENCY, esc_html( sprintf( 'mhmcs_get_decimals(): %s is not configured.', $code ) ) );
			throw $e;
		}

		return $store->own_decimals( $code ) ?? $fallback;
	}
}
