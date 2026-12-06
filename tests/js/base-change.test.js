/**
 * 🔴 Must be the FIRST docblock in the file — Jest reads the pragma only
 * there. See price-converter.test.js for the same note.
 *
 * @jest-environment node
 */

/**
 * The panel's side of the base-change protection (spec §7, 2.4.1).
 *
 * The server decides which rows are stale (`stale_base`, `rate_base`,
 * `missed`, and the `base_change` block); these tests pin what the panel
 * does with those answers: which row line, which row action, what the
 * warning box and the header badge say, and — the gate that matters most —
 * that "This rate is correct" is offered only for a saved manual row whose
 * number the owner is actually looking at.
 *
 * Loaded the same way freshness.test.js loads the module (plain Node, no
 * Babel; see that file's header), with one difference: the sprintf stub
 * here understands positional placeholders (`%1$d`, `%2$s`), because the
 * base-change strings use them and a stub that ignored them would let a
 * swapped argument pass.
 *
 * @package MhmCurrencySwitcher
 */

const fs = require( 'fs' );
const path = require( 'path' );

const SOURCE_PATH = path.join(
	__dirname,
	'..',
	'..',
	'admin-app',
	'src',
	'lib',
	'freshness.js'
);

/**
 * A sprintf good enough for these strings: positional and sequential
 * %s / %d.
 *
 * @param {string} format Format string.
 * @param {...*}   args   Values.
 * @return {string} Formatted string.
 */
function stubSprintf( format, ...args ) {
	let next = 0;
	return format.replace( /%(?:(\d+)\$)?([ds])/g, ( _, pos, type ) => {
		const value = pos ? args[ Number( pos ) - 1 ] : args[ next++ ];
		return 'd' === type ? String( parseInt( value, 10 ) ) : String( value );
	} );
}

function loadFreshness() {
	const source = fs.readFileSync( SOURCE_PATH, 'utf8' );

	const body = source
		.replace( /import\s*\{[^}]*\}\s*from\s*'@wordpress\/i18n';/, '' )
		.replace( /export const/g, 'const' );

	// eslint-disable-next-line no-new-func -- deliberate sandboxed eval, see
	// freshness.test.js for why `import`/`require` do not apply.
	const sandbox = new Function(
		'__',
		'_n',
		'sprintf',
		`${ body }
		return { FRESHNESS, freshnessState, freshnessMessage, rowStatus, rowAction, isRowClean, baseChangeBanner, oldBaseNote };`
	);

	return sandbox(
		( text ) => text,
		( single, plural, count ) => ( 1 === count ? single : plural ),
		stubSprintf
	);
}

const {
	FRESHNESS,
	freshnessState,
	freshnessMessage,
	rowStatus,
	rowAction,
	isRowClean,
	baseChangeBanner,
	oldBaseNote,
} = loadFreshness();

const BASE = 'EUR';

const auto = ( extra = {} ) => ( {
	code: 'TRY',
	enabled: true,
	rate: { type: 'auto', value: 35.19, updated_at: 900 },
	stale_base: true,
	rate_base: 'USD',
	missed: null,
	...extra,
} );

const manual = ( extra = {} ) => ( {
	code: 'CHF',
	enabled: true,
	rate: { type: 'manual', value: 0.88 },
	stale_base: true,
	rate_base: 'USD',
	missed: null,
	...extra,
} );

const CHANGE = {
	from: 'USD',
	to: 'EUR',
	stale: [ 'TRY', 'GBP', 'CHF' ],
	manual_stale: [ 'CHF' ],
	pending_auto: [ 'TRY', 'GBP' ],
};

const NO_CHANGE = {
	from: null,
	to: 'EUR',
	stale: [],
	manual_stale: [],
	pending_auto: [],
};

describe( 'freshnessState(): STALE_ROWS comes first', () => {
	it( 'is STALE_ROWS when base_change.stale is not empty, even for a fresh batch', () => {
		expect(
			freshnessState(
				[ auto() ],
				{ time: 990, base: 'EUR' },
				BASE,
				'daily',
				1000,
				CHANGE
			)
		).toBe( FRESHNESS.STALE_ROWS );
	} );

	it( 'is STALE_ROWS for a manual-only shop — it beats MANUAL_ONLY', () => {
		expect(
			freshnessState(
				[ manual() ],
				null,
				BASE,
				'manual',
				1000,
				{ ...NO_CHANGE, from: 'USD', stale: [ 'CHF' ], manual_stale: [ 'CHF' ] }
			)
		).toBe( FRESHNESS.STALE_ROWS );
	} );

	it( 'is STALE_ROWS ahead of the batch-level STALE_BASE', () => {
		expect(
			freshnessState(
				[ auto() ],
				{ time: 990, base: 'USD' },
				BASE,
				'daily',
				1000,
				CHANGE
			)
		).toBe( FRESHNESS.STALE_ROWS );
	} );

	it( 'a disabled stale row does not trigger it: the server left it out of stale', () => {
		expect(
			freshnessState(
				[ auto( { enabled: false } ) ],
				{ time: 990, base: 'EUR' },
				BASE,
				'daily',
				1000,
				NO_CHANGE
			)
		).toBe( FRESHNESS.FRESH );
	} );

	it( 'keeps the old behaviour when no base_change is passed', () => {
		expect(
			freshnessState( [ auto() ], { time: 990, base: 'EUR' }, BASE, 'daily', 1000 )
		).toBe( FRESHNESS.FRESH );
	} );
} );

describe( 'freshnessMessage( STALE_ROWS )', () => {
	it( 'is the bad tone and names the old base', () => {
		expect(
			freshnessMessage( FRESHNESS.STALE_ROWS, '', CHANGE )
		).toEqual( {
			tone: 'bad',
			text: '3 currencies are based on the old base currency (USD) — hidden',
		} );
	} );

	it( 'singular form for one currency', () => {
		expect(
			freshnessMessage( FRESHNESS.STALE_ROWS, '', {
				...CHANGE,
				stale: [ 'CHF' ],
			} ).text
		).toBe( '1 currency is based on the old base currency (USD) — hidden' );
	} );

	it( 'names no code when from is null (mixed stamps)', () => {
		expect(
			freshnessMessage( FRESHNESS.STALE_ROWS, '', {
				...CHANGE,
				from: null,
			} ).text
		).toBe( '3 currencies are based on an earlier base currency — hidden' );
	} );
} );

describe( 'rowStatus(): the stale branch comes first', () => {
	it( 'auto, stale, no sync tried under the new base: based on the old base', () => {
		expect( rowStatus( auto(), BASE ) ).toEqual( {
			tone: 'bad',
			text: 'Based on the old base currency (USD)',
		} );
	} );

	it( 'auto, stale, last skipped by a sync under another base: waiting', () => {
		expect( rowStatus( auto( { missed: 'USD' } ), BASE ) ).toEqual( {
			tone: 'bad',
			text: 'Waiting for the next sync · based on USD',
		} );
	} );

	it( 'auto, stale, the sync under the new base did not return it', () => {
		expect( rowStatus( auto( { missed: 'EUR' } ), BASE ) ).toEqual( {
			tone: 'bad',
			text: 'Sync did not return this rate · based on USD',
		} );
	} );

	it( 'manual, stale', () => {
		expect( rowStatus( manual(), BASE ) ).toEqual( {
			tone: 'bad',
			text: 'Entered manually · based on USD',
		} );
	} );

	it( 'manual, confirmed this session', () => {
		expect(
			rowStatus(
				manual( { stale_base: false, rate_base: 'EUR' } ),
				BASE,
				{ confirmed: true }
			)
		).toEqual( {
			tone: 'warn',
			text: 'Entered manually · confirmed for EUR',
		} );
	} );

	it( 'manual, not stale, not confirmed: the old line', () => {
		expect(
			rowStatus( manual( { stale_base: false, rate_base: 'EUR' } ), BASE )
		).toEqual( { tone: 'warn', text: 'entered manually' } );
	} );

	it( 'a disabled stale row still shows its own state', () => {
		expect( rowStatus( auto( { enabled: false } ), BASE ).tone ).toBe(
			'bad'
		);
	} );

	it( 'a stale row never shows a green "updated" line', () => {
		const status = rowStatus( auto(), BASE, {
			pillTone: 'ok',
			nowSeconds: 1000,
		} );
		expect( status.tone ).toBe( 'bad' );
	} );
} );

describe( 'rowAction(): the confirm gate', () => {
	const savedManual = { type: 'manual', value: 0.88 };

	it( 'manual + stale + rate > 0 + clean: confirm', () => {
		expect( rowAction( manual(), BASE, savedManual ) ).toBe( 'confirm' );
	} );

	it( 'manual + stale + clean, but the rate is 0: nothing to confirm', () => {
		expect(
			rowAction(
				manual( { rate: { type: 'manual', value: 0 } } ),
				BASE,
				{ type: 'manual', value: 0 }
			)
		).toBe( null );
	} );

	it( 'manual + stale with an unsaved value: save first', () => {
		expect(
			rowAction(
				manual( { rate: { type: 'manual', value: 0.94 } } ),
				BASE,
				savedManual
			)
		).toBe( 'save-first' );
	} );

	it( 'flipped to manual but not saved yet: save first, never confirm', () => {
		expect(
			rowAction(
				manual( { missed: 'EUR' } ),
				BASE,
				{ type: 'auto', value: 0.88 }
			)
		).toBe( 'save-first' );
	} );

	it( 'a row that was never saved: save first', () => {
		expect( rowAction( manual(), BASE, undefined ) ).toBe( 'save-first' );
	} );

	it( 'manual but not stale: no action', () => {
		expect(
			rowAction( manual( { stale_base: false } ), BASE, savedManual )
		).toBe( null );
	} );

	it( 'auto + stale is never offered confirm', () => {
		expect(
			rowAction( auto(), BASE, { type: 'auto', value: 35.19 } )
		).toBe( null );
	} );

	it( 'auto + stale + the sync under the new base did not return it: retry', () => {
		expect(
			rowAction( auto( { missed: 'EUR' } ), BASE, {
				type: 'auto',
				value: 35.19,
			} )
		).toBe( 'retry' );
	} );
} );

describe( 'isRowClean()', () => {
	it( 'compares type and value as numbers', () => {
		expect(
			isRowClean( manual(), { type: 'manual', value: '0.88' } )
		).toBe( true );
	} );

	it( 'an empty field is not clean against a stored number', () => {
		expect(
			isRowClean( manual( { rate: { type: 'manual', value: '' } } ), {
				type: 'manual',
				value: 0,
			} )
		).toBe( false );
	} );
} );

describe( 'baseChangeBanner()', () => {
	const rows = [
		auto(),
		auto( { code: 'GBP' } ),
		manual(),
	];

	it( 'is null when nothing enabled is stale — a disabled stale row does not raise it', () => {
		expect(
			baseChangeBanner( NO_CHANGE, [ auto( { enabled: false } ) ] )
		).toBe( null );
	} );

	it( 'says what changed, how many are hidden, and offers the sync and the manual note', () => {
		const banner = baseChangeBanner( CHANGE, rows );

		expect( banner.title ).toBe(
			"The store's base currency changed: USD → EUR"
		);
		expect( banner.waiting ).toBe( null );
		expect( banner.body ).toBe(
			'3 currencies still have rates based on USD. To avoid wrong prices they are not used in the store, the cart or the conversion API until their rates are based on EUR. Visitors see prices in EUR.'
		);
		expect( banner.syncLabel ).toBe( 'Sync rates now (TRY, GBP)' );
		expect( banner.manualNote ).toBe(
			'1 manually entered rate (CHF) is not updated by syncing. Enter it against EUR below.'
		);
	} );

	it( 'no sync button when only manual rows are stale', () => {
		const banner = baseChangeBanner(
			{
				...CHANGE,
				stale: [ 'CHF' ],
				pending_auto: [],
			},
			[ manual() ]
		);
		expect( banner.syncLabel ).toBe( null );
		expect( banner.body ).toBe(
			'1 currency still has a rate based on USD. To avoid wrong prices it is not used in the store, the cart or the conversion API until its rate is based on EUR. Visitors see prices in EUR.'
		);
	} );

	it( 'after a partial sync the title says how many are still waiting', () => {
		const banner = baseChangeBanner(
			{
				...CHANGE,
				stale: [ 'GBP', 'CHF' ],
				pending_auto: [],
			},
			[ auto( { code: 'GBP', missed: 'EUR' } ), manual() ]
		);
		expect( banner.waiting ).toBe( '2 currencies are still waiting' );
	} );

	it( 'from null: the title names no old code', () => {
		const banner = baseChangeBanner( { ...CHANGE, from: null }, [
			auto(),
			auto( { code: 'GBP', rate_base: 'GBP' } ),
			manual(),
		] );
		expect( banner.title ).toBe( "The store's base currency changed to EUR" );
		expect( banner.title ).not.toMatch( /USD/ );
	} );
} );

describe( 'oldBaseNote()', () => {
	it( 'shows when the old base is known and not in the list', () => {
		expect( oldBaseNote( 'USD', BASE, [ auto() ] ) ).toBe(
			'USD is no longer in the list. To keep selling in it, add it with + New Currency.'
		);
	} );

	it( 'silent when the old base is still listed', () => {
		expect(
			oldBaseNote( 'USD', BASE, [ auto( { code: 'USD' } ) ] )
		).toBe( null );
	} );

	it( 'silent when the old base is unknown', () => {
		expect( oldBaseNote( null, BASE, [ auto() ] ) ).toBe( null );
	} );

	it( 'silent while stale rows are still left (not resolved yet)', () => {
		expect( oldBaseNote( 'USD', BASE, [ auto() ], [ 'GBP' ] ) ).toBe(
			null
		);
	} );

	it( 'shows once no stale rows are left', () => {
		expect( oldBaseNote( 'USD', BASE, [ auto() ], [] ) ).toBe(
			'USD is no longer in the list. To keep selling in it, add it with + New Currency.'
		);
	} );
} );
