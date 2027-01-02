/**
 * @jest-environment node
 */

/**
 * Two layout rules that broke in a real browser, pinned on the shipped CSS.
 *
 * jsdom has no layout, so nothing here measures pixels. It resolves the
 * cascade: the shipped stylesheet is loaded next to the theme or core rule it
 * has to live with, and the computed value on the element is what is checked.
 *
 * @package MhmCurrencySwitcher
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { JSDOM } = require( 'jsdom' );

const root = path.join( __dirname, '..', '..' );
const read = ( file ) => fs.readFileSync( path.join( root, file ), 'utf8' );

/**
 * A fresh document with the given stylesheets and markup (see jest.config.js).
 *
 * @param {string[]} styles Stylesheet sources, in print order.
 * @param {string}   html   Body markup.
 * @return {Window} The document's window.
 */
function render( styles, html ) {
	const head = styles.map( ( css ) => `<style>${ css }</style>` ).join( '' );

	return new JSDOM(
		`<!doctype html><html><head>${ head }</head><body>${ html }</body></html>`
	).window;
}

describe( 'switcher list in a theme menu', () => {
	/*
	 * Astra gives its header menu `line-height: 80px`. The list inherited it:
	 * every row was 92px high and a list of four currencies 370px.
	 */
	const theme = '.main-header-menu > .menu-item { line-height: 80px; }';
	const html = `
		<ul class="main-header-menu"><li class="menu-item mhmcs-menu-item">
			<div class="mhmcs-switcher mhmcs-size--small">
				<button class="mhmcs-selected" type="button"></button>
				<ul class="mhmcs-dropdown mhmcs-open">
					<li class="mhmcs-option">USD</li>
				</ul>
			</div>
		</li></ul>`;

	test.each( [ '.mhmcs-selected', '.mhmcs-option' ] )(
		'%s sets its own line height instead of inheriting the menu one',
		( selector ) => {
			const window = render( [ theme, read( 'assets/css/switcher.css' ) ], html );

			expect(
				window.getComputedStyle(
					window.document.querySelector( selector )
				).lineHeight
			).toBe( '1.4' );
		}
	);
} );

describe( 'settings tabs on a phone', () => {
	/*
	 * At 375px the five tabs needed 445px on one line: the page scrolled
	 * sideways and the last tab was outside the screen. Checked on the built
	 * file as well, because that is the one that ships.
	 */
	const core = '.components-tab-panel__tabs { display: flex; flex-direction: row; }';

	test.each( [ 'admin-app/src/style.css', 'admin-app/build/style-index.css' ] )(
		'%s lets the tabs go on to a second line',
		( file ) => {
			const window = render(
				[ core, read( file ) ],
				'<div class="mhmcs-admin"><div class="components-tab-panel__tabs" role="tablist"></div></div>'
			);

			expect(
				window.getComputedStyle(
					window.document.querySelector( '[role="tablist"]' )
				).flexWrap
			).toBe( 'wrap' );
		}
	);
} );
