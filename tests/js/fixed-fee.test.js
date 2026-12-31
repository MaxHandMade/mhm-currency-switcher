/**
 * 🔴 Must be the FIRST docblock in the file — Jest reads the pragma only there.
 *
 * @jest-environment node
 */

/**
 * A fixed fee is added to the RATE. On a weak base currency that is easy to
 * get badly wrong: with TRY as the base, a fee of 1 on a rate of 0.0193 makes
 * every price about 53 times as high. The panel says what the sum is, and how
 * many times as high prices become when that is far from a margin.
 */

// Loaded as text, not imported: see next-sync.test.js for the reason.
const fs = require( 'fs' );
const path = require( 'path' );

const source = fs.readFileSync(
	path.join( __dirname, '..', '..', 'admin-app', 'src', 'utils', 'fixed-fee.js' ),
	'utf8'
);

// eslint-disable-next-line no-new-func -- deliberate sandboxed eval.
const { fixedFeeSum } = new Function(
	`${ source.replace( /export const/g, 'const' ) }
	return { fixedFeeSum };`
)();

const fixed = ( value ) => ( { type: 'fixed', value } );

describe( 'fixedFeeSum()', () => {
	it( 'gives the sum and the factor when the fee dwarfs the rate', () => {
		expect( fixedFeeSum( 0.0193274, fixed( 1 ) ) ).toEqual( {
			sum: 1.01933,
			times: 53,
		} );
	} );

	it( 'gives no factor for a fee the size of a margin', () => {
		expect( fixedFeeSum( 51.74, fixed( 1 ) ) ).toEqual( {
			sum: 52.74,
			times: 0,
		} );
	} );

	it( 'reads numbers typed as text', () => {
		expect( fixedFeeSum( '0.5', fixed( '1' ) ) ).toEqual( {
			sum: 1.5,
			times: 3,
		} );
	} );

	it.each( [
		[ 'a percent fee', 0.0193, { type: 'percentage', value: 2 } ],
		[ 'no fee', 0.0193, { type: 'none', value: 1 } ],
		[ 'an empty amount', 0.0193, fixed( '' ) ],
		[ 'a zero amount', 0.0193, fixed( 0 ) ],
		[ 'no rate', 0, fixed( 1 ) ],
		[ 'a half-typed rate', '', fixed( 1 ) ],
		[ 'nothing stored', undefined, undefined ],
	] )( 'says nothing for %s', ( name, rate, fee ) => {
		expect( fixedFeeSum( rate, fee ) ).toBeNull();
	} );
} );
