/**
 * What a fixed fee does to a rate, for the line under the fee field.
 *
 * A fixed fee is added to the RATE (Converter::get_rate()), not to the price.
 * With a weak base currency the two are easy to mix up: a fee of 1 on a rate of
 * 0.0193 makes every price about 53 times as high.
 *
 * Its own module, without imports, so that tests/js can run it as plain text.
 *
 * @package
 */

/** From this factor on the fee is no longer a margin, and the panel warns. */
const WARN_FROM = 1.5;

/**
 * The sum the plugin converts with, and how many times as high prices become.
 *
 * @param {number|string|undefined} rate Rate as stored or half typed.
 * @param {Object|undefined}        fee  Fee: `{ type, value }`.
 * @return {?{sum: number, times: number}} Null when there is nothing to say;
 *                                         `times` is 0 for an ordinary margin.
 */
export const fixedFeeSum = ( rate, fee ) => {
	const base = Number( rate );
	const amount = Number( fee?.value );

	if ( 'fixed' !== fee?.type || ! ( base > 0 ) || ! ( amount > 0 ) ) {
		return null;
	}

	const factor = ( base + amount ) / base;
	const digits = factor < 10 ? 10 : 1;

	return {
		sum: Number( ( base + amount ).toPrecision( 6 ) ),
		times: factor >= WARN_FROM ? Math.round( factor * digits ) / digits : 0,
	};
};

/**
 * A number written the way the browser writes it in the number fields next to
 * the note: "0,0193" in a Turkish browser.
 *
 * @param {number|string} value Number.
 * @return {string} Text.
 */
export const asTyped = ( value ) =>
	Number( value ).toLocaleString( undefined, {
		maximumSignificantDigits: 10,
	} );
