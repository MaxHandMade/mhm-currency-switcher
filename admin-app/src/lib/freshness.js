/**
 * Rate-freshness state machine.
 *
 * Shared by the Manage Currencies tab (this module's first consumer) and, in
 * a later task, the Advanced tab's diagnostics — both must agree on exactly
 * the same states in exactly the same order, or a shop could see a green
 * pill on one tab and a stale warning on the other for the same rates.
 *
 * A NEW module rather than an export from ManageCurrencies.jsx: exporting
 * this from one tab component would make another tab import it, a shape the
 * review rubric rejects. Nothing here imports anything outside
 * `@wordpress/i18n`, whose script handle (`wp-i18n`) the bundle already
 * depends on, so this file adds no new dependency to pin.
 *
 * TWO clocks live here, and they answer different questions. `freshnessState()`
 * (backing the header pill) reads the global `mhmcs_rates_last_sync` option —
 * a statement about the BATCH: did the last sync run, against which base, how
 * long ago. `formatRowUpdatedAgo()` (backing each row's own status line) is
 * driven by that row's own `rate.updated_at`, stamped by
 * `RateProvider::apply_rates()` only for a row a sync actually rewrote. The
 * global option cannot answer a per-row question — a row flipped from manual
 * to auto keeps its hand-typed number until the NEXT sync touches it, and
 * dating that number with the batch timestamp describes a sync that never
 * produced it. Reading `rate.updated_at` instead of `lastSync.time` for the
 * row is what keeps that promise honest.
 *
 * @package
 */

import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Freshness states, in evaluation order. First match wins.
 *
 * 🔴 The order is the specification. The conditions overlap — a manual-only
 * shop that never synced satisfies both MANUAL_ONLY and NO_RECORD — so an
 * unordered set of ifs shows the wrong pill on the most ordinary
 * configuration there is.
 *
 * @type {Object}
 */
export const FRESHNESS = {
	// 2.4.1: an ENABLED row whose rate is stamped against an old base is
	// hidden from the store. That beats every batch-level answer below — a
	// manual-only shop and a freshly synced one can both have such a row.
	STALE_ROWS: 'stale-rows',
	MANUAL_ONLY: 'manual-only',
	NO_RECORD: 'no-record',
	STALE_BASE: 'stale-base',
	STALE_AGE: 'stale-age',
	FRESH: 'fresh',
};

/**
 * Seconds after which rates are called stale for a given interval.
 *
 * Twice the configured interval, so one missed tick is tolerated and two are
 * not. A manual shop is given 48 hours: nothing schedules a sync there, so
 * the only honest thing to measure is neglect.
 *
 * @type {Object}
 */
export const STALE_AFTER = {
	hourly: 2 * 3600,
	twicedaily: 24 * 3600,
	daily: 48 * 3600,
	manual: 48 * 3600,
};

/**
 * Decide which freshness state applies.
 *
 * @param {Array}   currencies Currency rows.
 * @param {Object}  lastSync   Stored { time, base } or null.
 * @param {string}  base       Live base currency code.
 * @param {string}  interval   Configured rate update interval.
 * @param {number}  nowSeconds Current time, in seconds.
 * @param {?Object} baseChange The server's `base_change` block, or null.
 *                             Only its `stale` list is read: the server
 *                             already left disabled rows out of it, so the
 *                             panel does not re-derive the rule.
 * @return {string} One of FRESHNESS.
 */
export const freshnessState = (
	currencies,
	lastSync,
	base,
	interval,
	nowSeconds,
	baseChange = null
) => {
	if ( baseChange?.stale?.length > 0 ) {
		return FRESHNESS.STALE_ROWS;
	}

	const hasAuto = currencies.some(
		( c ) => ( c.rate?.type || 'auto' ) !== 'manual'
	);

	if ( ! hasAuto ) {
		return FRESHNESS.MANUAL_ONLY;
	}

	if ( ! lastSync || ! lastSync.time ) {
		return FRESHNESS.NO_RECORD;
	}

	if ( lastSync.base !== base ) {
		return FRESHNESS.STALE_BASE;
	}

	const limit = STALE_AFTER[ interval ] || STALE_AFTER.manual;

	return nowSeconds - lastSync.time > limit
		? FRESHNESS.STALE_AGE
		: FRESHNESS.FRESH;
};

/**
 * Map a freshness state to the { tone, text } pair both consumer tabs
 * render for it.
 *
 * Extracted here rather than left as two copies: freshnessState() was
 * already shared, but each tab still built its own tone/text lookup from
 * the same four msgids, so a wording change made on one tab could silently
 * leave the other describing the same option differently, and a careless
 * rewrite could fork a msgid the catalogue is supposed to track once. The
 * markup each tab wraps this in (a header pill vs. a line under a control)
 * is the only genuine difference between the two call sites, so only the
 * markup stays local.
 *
 * MANUAL_ONLY has no entry on purpose: a shop with no automatic currency
 * has nothing for a sync signal to say. Callers must guard the result for
 * `undefined` — e.g. `{ pill && ( … ) }`.
 *
 * @param {string}  state      One of FRESHNESS, as returned by freshnessState().
 * @param {string}  humanAge   Pre-formatted "N days"-style string from
 *                             formatHumanAge(), used only by the two states
 *                             that need it (STALE_AGE, FRESH). Pass '' when the
 *                             caller has no lastSync.time to format.
 * @param {?Object} baseChange The server's `base_change` block; read only for
 *                             STALE_ROWS.
 * @return {{tone: string, text: string}|undefined} Tone and text to render,
 *                                                   or undefined for MANUAL_ONLY.
 */
export const freshnessMessage = ( state, humanAge, baseChange = null ) =>
	FRESHNESS.STALE_ROWS === state
		? staleRowsMessage( baseChange )
		: batchMessage( state, humanAge );

/**
 * The header badge while enabled rows are based on an old base currency.
 *
 * `from` is null when the stale rows carry different stamps; the badge then
 * names no code rather than guessing one.
 *
 * @param {?Object} baseChange The server's `base_change` block.
 * @return {{tone: string, text: string}} Badge.
 */
const staleRowsMessage = ( baseChange ) => {
	const count = baseChange?.stale?.length || 0;
	const from = baseChange?.from || null;

	return {
		tone: 'bad',
		text: from
			? sprintf(
					/* translators: 1: number of currencies. 2: the old base currency code, for example USD. */
					_n(
						'%1$d currency is based on the old base currency (%2$s) — hidden',
						'%1$d currencies are based on the old base currency (%2$s) — hidden',
						count,
						'mhm-currency-switcher'
					),
					count,
					from
				)
			: sprintf(
					/* translators: %d: number of currencies. */
					_n(
						'%d currency is based on an earlier base currency — hidden',
						'%d currencies are based on an earlier base currency — hidden',
						count,
						'mhm-currency-switcher'
					),
					count
				),
	};
};

/**
 * The batch-level states' tone and text (everything but STALE_ROWS).
 *
 * @param {string} state    One of FRESHNESS.
 * @param {string} humanAge See freshnessMessage().
 * @return {{tone: string, text: string}|undefined} Tone and text, or undefined.
 */
const batchMessage = ( state, humanAge ) =>
	( {
		[ FRESHNESS.NO_RECORD ]: {
			tone: 'warn',
			text: __( 'No sync recorded yet', 'mhm-currency-switcher' ),
		},
		[ FRESHNESS.STALE_BASE ]: {
			tone: 'warn',
			text: __(
				"The store's base currency changed since the last sync — rates need re-syncing.",
				'mhm-currency-switcher'
			),
		},
		[ FRESHNESS.STALE_AGE ]: {
			tone: 'warn',
			text: sprintf(
				/* translators: %s: a human-readable interval, for example "3 days". */
				__( 'Rates last updated %s ago', 'mhm-currency-switcher' ),
				humanAge
			),
		},
		[ FRESHNESS.FRESH ]: {
			tone: 'ok',
			text: sprintf(
				/* translators: %s: a human-readable interval, for example "2 hours". */
				__( 'Rates updated %s ago', 'mhm-currency-switcher' ),
				humanAge
			),
		},
	} )[ state ];

/**
 * Render a duration as a human-readable, translated age string such as
 * "3 hours" or "2 days", for use inside a larger "%s ago" sentence.
 *
 * Each unit is its own plural-aware msgid via `_n()` rather than a shared
 * "%d %s" template built from a separately translated unit word — the same
 * "glued fragment" shape the rest of this bundle's i18n avoids, because a
 * unit word translated in isolation cannot be reordered or inflected
 * correctly for every locale.
 *
 * @param {number} seconds Age in seconds. Must be >= 0.
 * @return {string} Human-readable age, e.g. "5 minutes", "3 hours", "2 days".
 */
export const formatHumanAge = ( seconds ) => {
	const minutes = Math.floor( seconds / 60 );

	if ( minutes < 60 ) {
		const count = Math.max( 1, minutes );
		return sprintf(
			/* translators: %d: number of minutes. */
			_n( '%d minute', '%d minutes', count, 'mhm-currency-switcher' ),
			count
		);
	}

	const hours = Math.floor( seconds / 3600 );

	if ( hours < 24 ) {
		return sprintf(
			/* translators: %d: number of hours. */
			_n( '%d hour', '%d hours', hours, 'mhm-currency-switcher' ),
			hours
		);
	}

	const days = Math.floor( seconds / 86400 );

	return sprintf(
		/* translators: %d: number of days. */
		_n( '%d day', '%d days', days, 'mhm-currency-switcher' ),
		days
	);
};

/**
 * Render "how long ago" a specific row's rate was produced by a sync, as one
 * complete translated sentence per unit.
 *
 * Deliberately NOT `sprintf( __( '%s ago' ), formatHumanAge( seconds ) )`. A
 * bare placeholder-plus-preposition msgid — "%s ago" — is not a translatable
 * unit on its own: a translator sees a blank and the word "ago", with no
 * verb, no subject, and no way to know whether the placeholder is a
 * duration, a name, or a date, let alone reorder it for a language whose
 * grammar puts "ago" somewhere else entirely. Every unit gets its own
 * full-sentence, plural-aware msgid instead; more msgids is the correct
 * cost.
 *
 * @param {number} seconds Age in seconds. Must be >= 0.
 * @return {string} A complete sentence, e.g. "Rate updated 3 hours ago".
 */
export const formatRowUpdatedAgo = ( seconds ) => {
	const minutes = Math.floor( seconds / 60 );

	if ( minutes < 60 ) {
		const count = Math.max( 1, minutes );
		return sprintf(
			/* translators: %d: number of minutes. */
			_n(
				'Rate updated %d minute ago',
				'Rate updated %d minutes ago',
				count,
				'mhm-currency-switcher'
			),
			count
		);
	}

	const hours = Math.floor( seconds / 3600 );

	if ( hours < 24 ) {
		return sprintf(
			/* translators: %d: number of hours. */
			_n(
				'Rate updated %d hour ago',
				'Rate updated %d hours ago',
				hours,
				'mhm-currency-switcher'
			),
			hours
		);
	}

	const days = Math.floor( seconds / 86400 );

	return sprintf(
		/* translators: %d: number of days. */
		_n(
			'Rate updated %d day ago',
			'Rate updated %d days ago',
			days,
			'mhm-currency-switcher'
		),
		days
	);
};

/**
 * When the next automatic sync is due, as a line the Advanced tab can print.
 *
 * The interval control names a RECURRENCE and stops there, so "Twice daily"
 * left the shop owner unable to tell 02:00 from 14:00, or to see that nothing
 * was scheduled at all.
 *
 * 🔴 The absolute time is NOT built here. `nextSync.formatted` arrives already
 * rendered by PHP's wp_date(), which is the only thing that applies the SHOP's
 * timezone and date format; wp_next_scheduled() answers in UTC, so formatting
 * that number in the browser would quietly show the VISITOR's zone instead.
 * This function passes that string through and adds only what is genuinely
 * client-side: the relative wait.
 *
 * 🔴 And it never promises a clock time on its own. WordPress cron is
 * visit-triggered: on a site with no traffic the event simply waits past its
 * hour. Saying "at 02:00" without that caveat is a promise the software cannot
 * keep, so the caveat is part of the sentence rather than a footnote.
 *
 * @param {?Object} nextSync   { time, formatted } from GET /currencies, or null.
 * @param {string}  interval   Stored rate_update_interval.
 * @param {number}  nowSeconds Current unix time, seconds.
 * @return {?{tone: string, text: string}} Line to render, or null for silence.
 */
export const formatNextSync = ( nextSync, interval, nowSeconds ) => {
	// The radio already reads "Manual only". A second line saying so is noise.
	if ( 'manual' === interval || ! interval ) {
		return null;
	}

	if ( ! nextSync || ! nextSync.time ) {
		return {
			tone: 'warn',
			text: __(
				'Automatic updates are switched on, but no update is scheduled. Re-save this setting to schedule one.',
				'mhm-currency-switcher'
			),
		};
	}

	const remaining = nextSync.time - nowSeconds;

	/*
	 * Overdue is the NORMAL state of a low-traffic shop, not an error: the
	 * event waits for the visit that runs it. Rendering "in -3 hours" would
	 * read as a bug.
	 */
	if ( remaining <= 0 ) {
		return {
			tone: 'muted',
			text: sprintf(
				/* translators: %s: formatted date and time of the scheduled update. */
				__(
					'Next update was due %s and is waiting for the next visit to the site.',
					'mhm-currency-switcher'
				),
				nextSync.formatted
			),
		};
	}

	return {
		tone: 'muted',
		text: sprintf(
			/* translators: 1: formatted date and time. 2: human-readable duration, e.g. "2 hours". */
			__(
				'Next update: %1$s, about %2$s from now. It runs on the first visit to the site after that time.',
				'mhm-currency-switcher'
			),
			nextSync.formatted,
			formatHumanAge( remaining )
		),
	};
};

/**
 * The line under a currency's name in the Manage Currencies table.
 *
 * Moved here from ManageCurrencies.jsx in 2.4.1 so the new first branch can
 * be tested; the later branches are unchanged.
 *
 * 🔴 The stale branch is FIRST and reads only the server's flags
 * (`stale_base`, `rate_base`, `missed`). The rule that decides a row is
 * stale lives in PHP (Converter::is_stale_base()); re-deriving it here would
 * give the panel a second opinion that could disagree with the store. A
 * disabled stale row still gets this line: the server keeps it out of the
 * warning, not out of its own row.
 *
 * Reads `currency.rate.updated_at` — RateProvider::apply_rates()'s per-row
 * sync stamp — rather than the global `lastSync`/`humanAge` the header pill
 * uses. The global option can only describe the last BATCH; it says nothing
 * about whether THIS row's number came from it.
 *
 * @param {Object}  currency           One currency row (decorated by the server).
 * @param {string}  base               Live base currency code.
 * @param {Object}  context            Render context.
 * @param {string}  context.pillTone   Tone of the header pill, if any.
 * @param {number}  context.nowSeconds Current unix time, seconds.
 * @param {boolean} context.confirmed  Whether this row's manual rate was
 *                                     confirmed for the base in this session.
 * @return {{tone: string, text: string}} Tone and text to render.
 */
export const rowStatus = ( currency, base, context = {} ) => {
	const { pillTone, nowSeconds = 0, confirmed = false } = context;
	const type = currency.rate?.type || 'auto';
	const stamp = currency.rate_base || '—';

	if ( currency.stale_base ) {
		if ( 'manual' === type ) {
			return {
				tone: 'bad',
				text: sprintf(
					/* translators: %s: the base currency code the rate was entered against, for example USD. */
					__(
						'Entered manually · based on %s',
						'mhm-currency-switcher'
					),
					stamp
				),
			};
		}

		// The sync under THIS base ran and did not return the row: retrying
		// may help, waiting will not. Persisted server-side (`rate.missed`),
		// so it survives a reload.
		if ( currency.missed && currency.missed === base ) {
			return {
				tone: 'bad',
				text: sprintf(
					/* translators: %s: the base currency code the rate is based on, for example USD. */
					__(
						'Sync did not return this rate · based on %s',
						'mhm-currency-switcher'
					),
					stamp
				),
			};
		}

		// A sync did run and skip this row, but under another base: nothing
		// has asked for it against the current one yet.
		if ( currency.missed ) {
			return {
				tone: 'bad',
				text: sprintf(
					/* translators: %s: the base currency code the rate is based on, for example USD. */
					__(
						'Waiting for the next sync · based on %s',
						'mhm-currency-switcher'
					),
					stamp
				),
			};
		}

		return {
			tone: 'bad',
			text: sprintf(
				/* translators: %s: the old base currency code, for example USD. */
				__(
					'Based on the old base currency (%s)',
					'mhm-currency-switcher'
				),
				stamp
			),
		};
	}

	if ( 'manual' === type ) {
		// Shown for the rest of the session after "This rate is correct",
		// then the ordinary manual line (spec §7, "Çözüldü").
		if ( confirmed ) {
			return {
				tone: 'warn',
				text: sprintf(
					/* translators: %s: the store's base currency code, for example EUR. */
					__(
						'Entered manually · confirmed for %s',
						'mhm-currency-switcher'
					),
					base
				),
			};
		}

		return {
			tone: 'warn',
			text: __( 'entered manually', 'mhm-currency-switcher' ),
		};
	}

	if ( ! ( currency.rate?.value > 0 ) ) {
		// The currency is configured but invisible: has_usable_rate() is
		// false, so Switcher.php and ProductWidget.php both leave it out.
		return {
			tone: 'warn',
			text: __(
				'No rate yet — this currency is not shown in the store',
				'mhm-currency-switcher'
			),
		};
	}

	const updatedAt = currency.rate?.updated_at;

	if ( ! updatedAt ) {
		return {
			tone: 'muted',
			text: __( 'rate saved, no sync recorded', 'mhm-currency-switcher' ),
		};
	}

	// The row's own timestamp is real, but the pill can still be warning that
	// the BATCH it came from is against the wrong base, or old. A confident
	// green row under an amber pill reads as disagreement, so the tone defers
	// to a warning pill; the text ("updated N ago") is still true.
	return {
		tone: 'warn' === pillTone ? 'warn' : 'ok',
		text: formatRowUpdatedAgo( Math.max( 0, nowSeconds - updatedAt ) ),
	};
};

/**
 * Whether a row's rate on screen is the one the server has stored.
 *
 * Compared per row, not through the panel-wide "unsaved changes" flag: an
 * unsaved edit in another row must not block confirming this one, and the
 * server answers a confirm with this row alone so those edits survive.
 *
 * @param {Object}  currency Row on screen.
 * @param {?Object} saved    { type, value } of the stored row, or undefined
 *                           when the row was never saved.
 * @return {boolean} True when type and value match the stored row.
 */
export const isRowClean = ( currency, saved ) => {
	if ( ! saved ) {
		return false;
	}

	const value = currency.rate?.value;

	if ( '' === value || null === value || undefined === value ) {
		return false;
	}

	return (
		( currency.rate?.type || 'auto' ) === ( saved.type || 'auto' ) &&
		Number( value ) === Number( saved.value )
	);
};

/**
 * Which fix a stale row offers.
 *
 * - 'confirm':    manual, stale, rate > 0 and the row is saved as shown. The
 *                 server re-checks all of it (409 otherwise); the gate here
 *                 only keeps the button from promising what it cannot do.
 * - 'save-first': manual and stale, but what is on screen is not stored.
 *                 Confirming would stamp a number nobody saved.
 * - 'retry':      automatic, and the sync under this base did not return it.
 * - null:         nothing to offer.
 *
 * @param {Object}  currency Row on screen.
 * @param {string}  base     Live base currency code.
 * @param {?Object} saved    { type, value } of the stored row, or undefined.
 * @return {?string} One of the above.
 */
export const rowAction = ( currency, base, saved ) => {
	if ( ! currency.stale_base ) {
		return null;
	}

	if ( 'manual' === ( currency.rate?.type || 'auto' ) ) {
		if ( ! isRowClean( currency, saved ) ) {
			return 'save-first';
		}

		return Number( currency.rate?.value ) > 0 ? 'confirm' : null;
	}

	if ( 'manual' === ( saved?.type || 'auto' ) ) {
		// Flipped to automatic but not saved: the server still holds a manual
		// row, so neither a sync nor a confirm reaches it yet.
		return 'save-first';
	}

	return currency.missed && currency.missed === base ? 'retry' : null;
};

/**
 * Join currency codes for a sentence: "TRY, GBP".
 *
 * @param {string[]} codes ISO codes.
 * @return {string} Joined codes.
 */
const joinCodes = ( codes ) => codes.join( ', ' );

/**
 * What the warning box above the table says, or null when it is hidden.
 *
 * Shown only while `base_change.stale` is not empty. That list holds ENABLED
 * stale rows only (BaseChangeStatus::from_store()), which is how a disabled
 * stale row stays out of the warning without the panel re-deriving anything.
 *
 * "Partial" (title adds "N still waiting") means a sync under the current
 * base already ran: some automatic stale row has `missed` equal to the base.
 * Read from the rows, so it survives a reload like the row lines do.
 *
 * @param {?Object} baseChange The server's `base_change` block.
 * @param {Array}   currencies Rows on screen (decorated by the server).
 * @return {?Object} { title, waiting, body, syncCodes, syncLabel, manualNote }.
 */
export const baseChangeBanner = ( baseChange, currencies ) => {
	const stale = baseChange?.stale || [];

	if ( 0 === stale.length ) {
		return null;
	}

	const to = baseChange.to;
	const from = baseChange.from || null;
	const manualStale = baseChange.manual_stale || [];
	const count = stale.length;
	const rows = ( currencies || [] ).filter( ( c ) =>
		stale.includes( c.code )
	);

	// Codes, in table order, of the stale rows a sync can fix.
	const syncCodes = stale.filter(
		( code ) => ! manualStale.includes( code )
	);

	const partial = rows.some(
		( c ) =>
			'manual' !== ( c.rate?.type || 'auto' ) &&
			c.missed &&
			c.missed === to
	);

	// When the stale rows carry different stamps there is no single old base
	// to name; the body then lists the stamps themselves (bare codes).
	const oldLabel =
		from ||
		joinCodes( [
			...new Set( rows.map( ( c ) => c.rate_base ).filter( Boolean ) ),
		] );

	return {
		title: from
			? sprintf(
					/* translators: 1: the old base currency code, for example USD. 2: the new base currency code, for example EUR. */
					__(
						"The store's base currency changed: %1$s → %2$s",
						'mhm-currency-switcher'
					),
					from,
					to
				)
			: sprintf(
					/* translators: %s: the new base currency code, for example EUR. */
					__(
						"The store's base currency changed to %s",
						'mhm-currency-switcher'
					),
					to
				),
		waiting: partial
			? sprintf(
					/* translators: %d: number of currencies. */
					_n(
						'%d currency is still waiting',
						'%d currencies are still waiting',
						count,
						'mhm-currency-switcher'
					),
					count
				)
			: null,
		body: sprintf(
			/* translators: 1: number of currencies. 2: the old base currency code(s), for example USD. 3: the new base currency code, for example EUR. */
			_n(
				'%1$d currency still has a rate based on %2$s. To avoid wrong prices it is not used in the store, the cart or the conversion API until its rate is based on %3$s. Visitors see prices in %3$s.',
				'%1$d currencies still have rates based on %2$s. To avoid wrong prices they are not used in the store, the cart or the conversion API until their rates are based on %3$s. Visitors see prices in %3$s.',
				count,
				'mhm-currency-switcher'
			),
			count,
			oldLabel,
			to
		),
		syncCodes,
		syncLabel: syncCodes.length
			? sprintf(
					/* translators: %s: comma-separated currency codes, for example "TRY, GBP". */
					__( 'Sync rates now (%s)', 'mhm-currency-switcher' ),
					joinCodes( syncCodes )
				)
			: null,
		manualNote: manualStale.length
			? sprintf(
					/* translators: 1: number of currencies. 2: comma-separated currency codes, for example "CHF". 3: the new base currency code, for example EUR. */
					_n(
						'%1$d manually entered rate (%2$s) is not updated by syncing. Enter it against %3$s below.',
						'%1$d manually entered rates (%2$s) are not updated by syncing. Enter them against %3$s below.',
						manualStale.length,
						'mhm-currency-switcher'
					),
					manualStale.length,
					joinCodes( manualStale ),
					to
				)
			: null,
	};
};

/**
 * The note under the table when the old base is no longer a listed currency.
 *
 * Only when the old base is known: with mixed stamps there is no one code
 * to suggest adding back. It belongs to the resolved state: while stale rows
 * are left it stays silent.
 *
 * @param {?string} oldBase    The previous base currency code, or null.
 * @param {string}  base       Live base currency code.
 * @param {Array}   currencies Rows on screen.
 * @param {?Array}  stale      Codes still stale (`base_change.stale`).
 * @return {?string} Note, or null.
 */
export const oldBaseNote = ( oldBase, base, currencies, stale ) => {
	if (
		! oldBase ||
		( stale || [] ).length > 0 ||
		oldBase === base ||
		( currencies || [] ).some( ( c ) => c.code === oldBase )
	) {
		return null;
	}

	return sprintf(
		/* translators: %s: the old base currency code, for example USD. */
		__(
			'%s is no longer in the list. To keep selling in it, add it with + New Currency.',
			'mhm-currency-switcher'
		),
		oldBase
	);
};
