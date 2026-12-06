<?php
/**
 * The one exception type of the public conversion API.
 *
 * @package MhmCurrencySwitcher\Api
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Api;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ConversionUnavailable — a currency cannot be converted to (or described).
 *
 * Thrown by mhmcs_convert(), mhmcs_get_rate() and mhmcs_get_decimals().
 * `get_reason()` returns one of the constants below. The list is OPEN: a
 * later version may add reasons, so a consumer treats an unknown reason as a
 * generic "cannot convert".
 *
 * Deliberately not final, so consumers can mock or subclass it in tests.
 *
 * The message is English, untranslated, meant for developers, and already
 * passed through esc_html(); it contains only a normalised three-letter code, never arbitrary caller input.
 *
 * @since 2.4.0
 */
class ConversionUnavailable extends \RuntimeException {

	/**
	 * The code is not configured, or is not a three-letter code at all.
	 *
	 * @var string
	 */
	const UNKNOWN_CURRENCY = 'unknown_currency';

	/**
	 * The currency is configured but not enabled.
	 *
	 * @var string
	 */
	const DISABLED = 'disabled';

	/**
	 * The raw rate is zero or below, or the fee takes the effective rate there.
	 *
	 * @var string
	 */
	const NO_USABLE_RATE = 'no_usable_rate';

	/**
	 * The stored rate was taken against a base currency other than the current one.
	 *
	 * @since 2.4.1
	 *
	 * @var string
	 */
	const STALE_BASE = 'stale_base';

	/**
	 * The converted amount is INF or NaN.
	 *
	 * @var string
	 */
	const NOT_FINITE = 'not_finite';

	/**
	 * Machine-readable reason.
	 *
	 * @var string
	 */
	private string $reason;

	/**
	 * Constructor.
	 *
	 * @param string $reason  One of the reason constants.
	 * @param string $message Developer-facing message, already escaped.
	 */
	public function __construct( string $reason, string $message ) {
		parent::__construct( $message );
		$this->reason = $reason;
	}

	/**
	 * Why the conversion is unavailable.
	 *
	 * @since 2.4.0
	 *
	 * @return string One of the reason constants.
	 */
	public function get_reason(): string {
		return $this->reason;
	}
}
