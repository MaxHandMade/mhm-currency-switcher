/**
 * @jest-environment node
 */

/**
 * previewDelay(): a confirm refreshes the Manage Currencies preview at once,
 * typing keeps the debounce. Loads display-preview.js as text like
 * display-preview.test.js does.
 *
 * @package MhmCurrencySwitcher
 */

const fs = require( 'fs' );
const path = require( 'path' );

const source = fs.readFileSync(
	path.join( __dirname, '..', '..', 'admin-app', 'src', 'lib', 'display-preview.js' ),
	'utf8'
);
// eslint-disable-next-line no-new-func -- see display-preview.test.js.
const { previewDelay, PREVIEW_DEBOUNCE_MS } = new Function(
	`${ source.replace( /export const/g, 'const' ) }
	return { previewDelay, PREVIEW_DEBOUNCE_MS };`
)();

describe( 'previewDelay()', () => {
	it( 'refreshes at once when a code was just confirmed', () => {
		expect( previewDelay( 0, 1 ) ).toBe( 0 );
		expect( previewDelay( 2, 3 ) ).toBe( 0 );
	} );

	it( 'keeps the typing debounce for every other change', () => {
		expect( previewDelay( 1, 1 ) ).toBe( PREVIEW_DEBOUNCE_MS );
		expect( previewDelay( 0, 0 ) ).toBe( PREVIEW_DEBOUNCE_MS );
		expect( PREVIEW_DEBOUNCE_MS ).toBe( 400 );
	} );
} );
