/**
 * ManageCurrencies tab — currency table with rate, fee, and ordering controls.
 *
 * @package
 */

import { Fragment, useEffect, useRef, useState } from '@wordpress/element';
import {
	Button,
	SelectControl,
	TextControl,
	ToggleControl,
	Spinner,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { previewRates } from '../../api/settings';
import { previewDelay } from '../../lib/display-preview';
import CurrencyPicker from '../shared/CurrencyPicker';
import BaseChangeBanner from '../shared/BaseChangeBanner';
import {
	freshnessState,
	freshnessMessage,
	formatHumanAge,
	rowStatus,
	rowAction,
	oldBaseNote,
} from '../../lib/freshness';
import { asTyped, fixedFeeSum } from '../../utils/fixed-fee';
import { toFieldValue, parseFieldValue } from '../../utils/numeric-field';

/**
 * Get the flag image URL for a currency code.
 *
 * @param {string} code ISO 4217 currency code.
 * @return {string} Flag SVG URL.
 */
const getFlagUrl = ( code ) => {
	const { flagBaseUrl = '', flagMap = {} } = window.mhmCsAdmin || {};
	const country = flagMap[ code ] || code.substring( 0, 2 ).toLowerCase();
	return flagBaseUrl + country + '.svg';
};

/**
 * ManageCurrencies tab component.
 *
 * @param {Object}                         props                    Component props.
 * @param {Array}                          props.currencies         Array of currency config objects.
 * @param {(currencies: Object[]) => void} props.onChange           Callback when currencies change.
 * @param {string}                         props.baseCurrency       WooCommerce base currency code.
 * @param {Object}                         props.wcCurrencies       Map of code => label for WC currencies.
 * @param {() => Promise<void>}            props.onSyncRates        Callback to trigger rate sync.
 * @param {boolean}                        props.syncing            Whether a rate sync is in progress.
 * @param {?Object}                        props.lastSync           Stored { time, base } from the last
 *                                                                  successful sync, or null when none has
 *                                                                  ever been recorded.
 * @param {string}                         props.rateUpdateInterval Configured rate_update_interval
 *                                                                  ('manual' | 'hourly' | 'twicedaily' | 'daily').
 * @param {?Object}                        props.baseChange         The server's `base_change` block (2.4.1).
 * @param {Object}                         props.savedRates         code => { type, value } as stored.
 * @param {string[]}                       props.confirmedCodes     Manual rows confirmed this session.
 * @param {?string}                        props.confirming         Code whose confirm is in flight.
 * @param {(code: string) => void}         props.onConfirmRate      "This rate is correct" handler.
 * @param {?string}                        props.oldBase            Last old base the server named.
 * @return {Element} ManageCurrencies tab.
 */
const ManageCurrencies = ( {
	currencies,
	onChange,
	baseCurrency,
	wcCurrencies,
	onSyncRates,
	syncing,
	lastSync,
	rateUpdateInterval,
	baseChange = null,
	savedRates = {},
	confirmedCodes = [],
	confirming = null,
	onConfirmRate,
	oldBase = null,
} ) => {
	const [ showAddForm, setShowAddForm ] = useState( false );
	const [ newCurrencyCode, setNewCurrencyCode ] = useState( '' );
	// Which row's format drawer is open, by currency code. A single value,
	// not a set: only one drawer is ever open at a time.
	const [ openDrawer, setOpenDrawer ] = useState( null );
	// Keyed by currency code. Populated from the server's own preview
	// response — never computed here.
	const [ preview, setPreview ] = useState( {} );
	// True from a change until the server's answer for it lands.
	const [ previewPending, setPreviewPending ] = useState( false );
	const lastConfirmedCount = useRef( confirmedCodes.length );

	// 🔴 The samples are computed by the server and never in the browser.
	// Re-implementing rate → fee → rounding → format in JS would create a
	// second source of truth for the one thing this plugin exists to get
	// right, and this repository has no React test runner to hold it honest.
	useEffect( () => {
		const controller = new AbortController();
		const delay = previewDelay(
			lastConfirmedCount.current,
			confirmedCodes.length
		);
		lastConfirmedCount.current = confirmedCodes.length;
		setPreviewPending( true );
		const timer = setTimeout( () => {
			previewRates(
				{ base_currency: baseCurrency, currencies },
				controller.signal
			)
				.then( ( data ) => {
					const byCode = {};
					( data?.rates || [] ).forEach( ( row ) => {
						byCode[ row.code ] = row;
					} );
					setPreview( byCode );
					setPreviewPending( false );
				} )
				.catch( ( error ) => {
					// A superseded request was aborted by a newer one: that
					// one will answer, so do not blank the strip meanwhile.
					if ( error?.name === 'AbortError' ) {
						return;
					}
					// A failed preview is not an error the shop
					// owner needs to see: the strip simply shows nothing
					// rather than a number that might be stale.
					setPreview( {} );
					setPreviewPending( false );
				} );
		}, delay );

		return () => {
			clearTimeout( timer );
			controller.abort();
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps -- confirmedCodes only sets the delay.
	}, [ currencies, baseCurrency ] );

	// Build available currencies for the "add" dropdown.
	const usedCodes = currencies.map( ( c ) => c.code );
	const availableCurrencies = Object.keys( wcCurrencies || {} )
		.filter(
			( code ) => ! usedCodes.includes( code ) && code !== baseCurrency
		)
		.map( ( code ) => ( {
			label: `${ code } — ${ wcCurrencies[ code ] }`,
			value: code,
		} ) );

	// Computed once per render and shared by the header pill and every row's
	// status line — a sync timestamps every automatic currency alike, so
	// there is exactly one "how long ago" to say, not one per row.
	const nowSeconds = Math.floor( Date.now() / 1000 );
	const humanAge = lastSync?.time
		? formatHumanAge( Math.max( 0, nowSeconds - lastSync.time ) )
		: '';

	const state = freshnessState(
		currencies,
		lastSync,
		baseCurrency,
		rateUpdateInterval,
		nowSeconds,
		baseChange
	);

	// MANUAL_ONLY has no entry here on purpose: a shop with no automatic
	// currency has nothing for a sync signal to say, and freshnessMessage()
	// resolves to undefined for it. Guarded with `{ pill && ( … ) }`.
	const pill = freshnessMessage( state, humanAge, baseChange );

	const handleAdd = () => {
		if ( ! newCurrencyCode ) {
			return;
		}

		const newCurrency = {
			code: newCurrencyCode,
			enabled: true,
			rate: {
				type: 'auto',
				// 🔴 Zero, not one. Saving a currency triggers no rate fetch, so
				// whatever is seeded here is what the shop converts at until the
				// first successful sync. A seed of 1 meant one-to-one: a $40
				// product showed as "€40", with the panel and the server in
				// perfect agreement about a number nobody had ever fetched.
				//
				// Zero says what is true — no rate yet — and `has_usable_rate()`
				// then keeps the currency out of the switcher and the product
				// widget until a sync fills it in. A currency that has not
				// appeared yet is recoverable; a wrong price nobody can see is
				// not.
				value: 0,
			},
			fee: {
				type: 'none',
				value: 0,
			},
			rounding: {
				type: 'disabled',
				value: 0,
				subtract: 0,
			},
			format: {},
		};

		onChange( [ ...currencies, newCurrency ] );
		setNewCurrencyCode( '' );
		setShowAddForm( false );
	};

	const handleRemove = ( index ) => {
		const updated = currencies.filter( ( _, i ) => i !== index );
		onChange( updated );
	};

	const handleToggle = ( index ) => {
		const updated = [ ...currencies ];
		updated[ index ] = {
			...updated[ index ],
			enabled: ! updated[ index ].enabled,
		};
		onChange( updated );
	};

	const handleRateTypeChange = ( index, type ) => {
		const updated = [ ...currencies ];
		const rate = { ...updated[ index ].rate, type };

		// Any type change invalidates the sync provenance a leftover
		// `updated_at` would claim. Going manual opens the value up for
		// hand-editing; going back to auto without an intervening sync means
		// whatever value is now in place — possibly just hand-edited — was
		// not produced by the sync that stamp describes. Dropping it here is
		// what makes rowStatus's "no updated_at" branch ("rate saved, no
		// sync recorded") the honest fallback until a real sync runs again.
		delete rate.updated_at;

		updated[ index ] = {
			...updated[ index ],
			rate,
		};
		onChange( updated );
	};

	const handleRateValueChange = ( index, value ) => {
		const updated = [ ...currencies ];
		updated[ index ] = {
			...updated[ index ],
			rate: { ...updated[ index ].rate, value: parseFieldValue( value ) },
		};
		onChange( updated );
	};

	const handleFeeTypeChange = ( index, type ) => {
		const updated = [ ...currencies ];
		updated[ index ] = {
			...updated[ index ],
			fee: { ...updated[ index ].fee, type },
		};
		onChange( updated );
	};

	const handleFeeValueChange = ( index, value ) => {
		const updated = [ ...currencies ];
		updated[ index ] = {
			...updated[ index ],
			fee: { ...updated[ index ].fee, value: parseFieldValue( value ) },
		};
		onChange( updated );
	};

	const handleRoundingChange = ( index, field, value ) => {
		const updated = [ ...currencies ];
		updated[ index ] = {
			...updated[ index ],
			rounding: {
				...updated[ index ].rounding,
				[ field ]: field === 'type' ? value : parseFieldValue( value ),
			},
		};
		onChange( updated );
	};

	const handleFormatChange = ( index, field, value ) => {
		const updated = [ ...currencies ];
		updated[ index ] = {
			...updated[ index ],
			format: { ...( updated[ index ].format || {} ), [ field ]: value },
		};
		onChange( updated );
	};

	const toggleDrawer = ( code ) => {
		setOpenDrawer( ( current ) => ( current === code ? null : code ) );
	};

	const handleMoveUp = ( index ) => {
		if ( index === 0 ) {
			return;
		}
		const updated = [ ...currencies ];
		[ updated[ index - 1 ], updated[ index ] ] = [
			updated[ index ],
			updated[ index - 1 ],
		];
		onChange( updated );
	};

	const handleMoveDown = ( index ) => {
		if ( index === currencies.length - 1 ) {
			return;
		}
		const updated = [ ...currencies ];
		[ updated[ index ], updated[ index + 1 ] ] = [
			updated[ index + 1 ],
			updated[ index ],
		];
		onChange( updated );
	};

	const columnLabels = {
		enabled: __( 'Enabled', 'mhm-currency-switcher' ),
		currency: __( 'Currency', 'mhm-currency-switcher' ),
		rate: __( 'Rate', 'mhm-currency-switcher' ),
		fee: __( 'Fee', 'mhm-currency-switcher' ),
		rounding: __( 'Rounding', 'mhm-currency-switcher' ),
		order: __( 'Order', 'mhm-currency-switcher' ),
		actions: __( 'Actions', 'mhm-currency-switcher' ),
	};

	return (
		<div className="mhmcs-tab-content">
			<BaseChangeBanner
				baseChange={ baseChange }
				currencies={ currencies }
				onSync={ onSyncRates }
				syncing={ syncing }
			/>
			<div className="mhmcs-currencies-header">
				<div className="mhmcs-currencies-heading">
					<h3>{ __( 'Currencies', 'mhm-currency-switcher' ) }</h3>
					{ pill && (
						<span
							className={ `mhmcs-status mhmcs-status--${ pill.tone }` }
						>
							{ pill.text }
						</span>
					) }
				</div>
				<div className="mhmcs-currencies-actions">
					<Button
						variant="secondary"
						onClick={ onSyncRates }
						disabled={ syncing }
						icon={ syncing ? undefined : 'update' }
					>
						{ syncing ? (
							<>
								<Spinner />{ ' ' }
								{ __( 'Syncing…', 'mhm-currency-switcher' ) }
							</>
						) : (
							__( 'Sync Rates', 'mhm-currency-switcher' )
						) }
					</Button>
					<Button
						variant="primary"
						onClick={ () => setShowAddForm( ! showAddForm ) }
					>
						{ __( '+ New Currency', 'mhm-currency-switcher' ) }
					</Button>
				</div>
			</div>

			{ showAddForm && (
				<div className="mhmcs-add-currency-form">
					<CurrencyPicker
						currencies={ availableCurrencies }
						value={ newCurrencyCode }
						onChange={ setNewCurrencyCode }
						wcCurrencies={ wcCurrencies || {} }
					/>
					<Button variant="primary" onClick={ handleAdd }>
						{ __( 'Add', 'mhm-currency-switcher' ) }
					</Button>
					<Button
						variant="tertiary"
						onClick={ () => setShowAddForm( false ) }
					>
						{ __( 'Cancel', 'mhm-currency-switcher' ) }
					</Button>
				</div>
			) }

			<p className="mhmcs-base-currency-note">
				{ __( 'Base currency:', 'mhm-currency-switcher' ) }{ ' ' }
				<strong>{ baseCurrency }</strong>{ ' ' }
				<span className="description">
					(
					{ __(
						'Set in WooCommerce > Settings > General',
						'mhm-currency-switcher'
					) }
					)
				</span>
			</p>

			<div className="mhmcs-currency-grid" role="table">
				<div className="mhmcs-row mhmcs-row--head" role="row">
					<div className="mhmcs-cell" role="columnheader">
						{ columnLabels.enabled }
					</div>
					<div className="mhmcs-cell" role="columnheader">
						{ columnLabels.currency }
					</div>
					<div className="mhmcs-cell" role="columnheader">
						{ columnLabels.rate }
					</div>
					<div className="mhmcs-cell" role="columnheader">
						{ columnLabels.fee }
					</div>
					<div className="mhmcs-cell" role="columnheader">
						{ columnLabels.rounding }
					</div>
					<div className="mhmcs-cell" role="columnheader">
						{ columnLabels.order }
					</div>
					<div className="mhmcs-cell" role="columnheader">
						{ columnLabels.actions }
					</div>
				</div>

				{ currencies.length === 0 && (
					<div className="mhmcs-empty-row">
						{ __(
							'No currencies configured. Click "+ New Currency" to add one.',
							'mhm-currency-switcher'
						) }
					</div>
				) }

				{ currencies.map( ( currency, index ) => {
					// The row line lives in lib/freshness.js (tested there); its stale-base
					// branch comes first and reads only the server's flags.
					const status = rowStatus( currency, baseCurrency, {
						pillTone: pill?.tone,
						nowSeconds,
						confirmed: confirmedCodes.includes( currency.code ),
					} );
					const fix = rowAction(
						currency,
						baseCurrency,
						savedRates[ currency.code ]
					);
					const feeSum = fixedFeeSum(
						currency.rate?.value,
						currency.fee
					);

					const rowPreview = preview[ currency.code ];

					return (
						<Fragment key={ currency.code }>
							<div
								className={ `mhmcs-row${
									! currency.enabled
										? ' mhmcs-row--disabled'
										: ''
								}` }
								role="row"
							>
								<div
									className="mhmcs-cell"
									role="cell"
									data-label={ columnLabels.enabled }
								>
									<ToggleControl
										label={ sprintf(
											/* translators: %s: currency code, for example EUR. */
											__(
												'Enable %s',
												'mhm-currency-switcher'
											),
											currency.code
										) }
										checked={ currency.enabled }
										onChange={ () => handleToggle( index ) }
										__nextHasNoMarginBottom
									/>
								</div>
								<div
									className="mhmcs-cell mhmcs-cell--currency"
									role="cell"
									data-label={ columnLabels.currency }
								>
									<div className="mhmcs-currency-code-cell">
										<img
											src={ getFlagUrl( currency.code ) }
											alt={ currency.code }
											className="mhmcs-admin-flag"
											width="24"
											height="18"
										/>
										<div>
											<strong>{ currency.code }</strong>
											{ wcCurrencies &&
												wcCurrencies[
													currency.code
												] && (
													<>
														<br />
														<span className="description">
															{
																wcCurrencies[
																	currency
																		.code
																]
															}
														</span>
													</>
												) }
										</div>
									</div>
									<span
										className={ `mhmcs-status mhmcs-status--${ status.tone }` }
									>
										{ status.text }
									</span>
								</div>
								<div
									className="mhmcs-cell"
									role="cell"
									data-label={ columnLabels.rate }
								>
									<div className="mhmcs-rate-cell">
										<SelectControl
											__next40pxDefaultSize
											label={ sprintf(
												/* translators: %s: currency code, for example EUR. */
												__(
													'Rate type for %s',
													'mhm-currency-switcher'
												),
												currency.code
											) }
											hideLabelFromVision
											value={
												currency.rate?.type || 'auto'
											}
											options={ [
												{
													label: __(
														'Auto',
														'mhm-currency-switcher'
													),
													value: 'auto',
												},
												{
													label: __(
														'Manual',
														'mhm-currency-switcher'
													),
													value: 'manual',
												},
											] }
											onChange={ ( val ) =>
												handleRateTypeChange(
													index,
													val
												)
											}
											__nextHasNoMarginBottom
										/>
										<TextControl
											__next40pxDefaultSize
											type="number"
											step="0.000001"
											label={ sprintf(
												/* translators: %s: currency code, for example EUR. */
												__(
													'Exchange rate for %s',
													'mhm-currency-switcher'
												),
												currency.code
											) }
											hideLabelFromVision
											value={ toFieldValue(
												currency.rate?.value
											) }
											onChange={ ( val ) =>
												handleRateValueChange(
													index,
													val
												)
											}
											disabled={
												currency.rate?.type === 'auto'
											}
											__nextHasNoMarginBottom
										/>
									</div>
									{ 'retry' === fix && (
										<div className="mhmcs-row-fix">
											<Button
												variant="secondary"
												size="compact"
												icon={
													syncing
														? undefined
														: 'update'
												}
												onClick={ onSyncRates }
												disabled={ syncing }
											>
												{ __(
													'Try again',
													'mhm-currency-switcher'
												) }
											</Button>
											<span className="mhmcs-row-fix__hint">
												{ sprintf(
													/* translators: %s: the store's base currency code, for example EUR. */
													__(
														'or set the type to Manual and enter it against %s',
														'mhm-currency-switcher'
													),
													baseCurrency
												) }
											</span>
										</div>
									) }
									{ 'confirm' === fix && (
										<div className="mhmcs-row-fix">
											<Button
												variant="primary"
												size="compact"
												onClick={ () =>
													onConfirmRate(
														currency.code
													)
												}
												disabled={ !! confirming }
												isBusy={
													confirming === currency.code
												}
											>
												{ sprintf(
													/* translators: %s: the store's base currency code, for example EUR. */
													__(
														'This rate is correct for %s',
														'mhm-currency-switcher'
													),
													baseCurrency
												) }
											</Button>
											<span className="mhmcs-row-fix__hint">
												{ __(
													'or type a new rate and save',
													'mhm-currency-switcher'
												) }
											</span>
										</div>
									) }
									{ 'save-first' === fix && (
										<div className="mhmcs-row-fix">
											<span className="mhmcs-status mhmcs-status--warn">
												{ __(
													'Save first',
													'mhm-currency-switcher'
												) }
											</span>
										</div>
									) }
								</div>
								<div
									className="mhmcs-cell"
									role="cell"
									data-label={ columnLabels.fee }
								>
									<div className="mhmcs-fee-cell">
										<SelectControl
											__next40pxDefaultSize
											label={ sprintf(
												/* translators: %s: currency code, for example EUR. */
												__(
													'Fee type for %s',
													'mhm-currency-switcher'
												),
												currency.code
											) }
											hideLabelFromVision
											value={
												currency.fee?.type || 'none'
											}
											options={ [
												{
													label: __(
														'None',
														'mhm-currency-switcher'
													),
													value: 'none',
												},
												{
													label: __(
														'Percent',
														'mhm-currency-switcher'
													),
													value: 'percentage',
												},
												{
													label: __(
														'Fixed',
														'mhm-currency-switcher'
													),
													value: 'fixed',
												},
											] }
											onChange={ ( val ) =>
												handleFeeTypeChange(
													index,
													val
												)
											}
											__nextHasNoMarginBottom
										/>
										{ currency.fee?.type !== 'none' && (
											<TextControl
												__next40pxDefaultSize
												type="number"
												step="0.01"
												label={ sprintf(
													/* translators: %s: currency code, for example EUR. */
													__(
														'Fee amount for %s',
														'mhm-currency-switcher'
													),
													currency.code
												) }
												hideLabelFromVision
												value={ toFieldValue(
													currency.fee?.value
												) }
												onChange={ ( val ) =>
													handleFeeValueChange(
														index,
														val
													)
												}
												__nextHasNoMarginBottom
											/>
										) }
									</div>
									{ feeSum && (
										<p className="mhmcs-fee-note">
											{ sprintf(
												/* translators: 1: exchange rate, 2: fixed fee, 3: their sum. For example: 0.0193 + 1 = 1.0193. */
												__(
													'Added to the rate, not to the price: %1$s + %2$s = %3$s.',
													'mhm-currency-switcher'
												),
												asTyped( currency.rate.value ),
												asTyped( currency.fee.value ),
												asTyped( feeSum.sum )
											) }
										</p>
									) }
									{ feeSum?.times > 0 && (
										<p className="mhmcs-fee-note mhmcs-status mhmcs-status--warn">
											{ sprintf(
												/* translators: %s: a number, for example 53. */
												__(
													'Prices become about %s times as high.',
													'mhm-currency-switcher'
												),
												asTyped( feeSum.times )
											) }
										</p>
									) }
								</div>
								<div
									className="mhmcs-cell"
									role="cell"
									data-label={ columnLabels.rounding }
								>
									<div className="mhmcs-rounding-cell">
										<SelectControl
											__next40pxDefaultSize
											label={ sprintf(
												/* translators: %s: currency code, for example EUR. */
												__(
													'Rounding mode for %s',
													'mhm-currency-switcher'
												),
												currency.code
											) }
											hideLabelFromVision
											value={
												currency.rounding?.type ||
												'disabled'
											}
											options={ [
												{
													label: __(
														'None',
														'mhm-currency-switcher'
													),
													value: 'disabled',
												},
												{
													label: __(
														'Nearest',
														'mhm-currency-switcher'
													),
													value: 'nearest',
												},
												{
													label: __(
														'Round up',
														'mhm-currency-switcher'
													),
													value: 'up',
												},
												{
													label: __(
														'Round down',
														'mhm-currency-switcher'
													),
													value: 'down',
												},
											] }
											onChange={ ( val ) =>
												handleRoundingChange(
													index,
													'type',
													val
												)
											}
											__nextHasNoMarginBottom
										/>
										{ ( currency.rounding?.type ||
											'disabled' ) !== 'disabled' && (
											<>
												<TextControl
													__next40pxDefaultSize
													label={ sprintf(
														/* translators: %s: currency code, for example EUR. */
														__(
															'Rounding step for %s',
															'mhm-currency-switcher'
														),
														currency.code
													) }
													hideLabelFromVision
													type="number"
													step="0.01"
													value={ toFieldValue(
														currency.rounding?.value
													) }
													onChange={ ( val ) =>
														handleRoundingChange(
															index,
															'value',
															val
														)
													}
													__nextHasNoMarginBottom
												/>
												<TextControl
													__next40pxDefaultSize
													type="number"
													step="0.01"
													label={ sprintf(
														/* translators: %s: currency code, for example EUR. */
														__(
															'Subtract for %s',
															'mhm-currency-switcher'
														),
														currency.code
													) }
													hideLabelFromVision
													placeholder={ __(
														'Subtract',
														'mhm-currency-switcher'
													) }
													value={ toFieldValue(
														currency.rounding
															?.subtract
													) }
													onChange={ ( val ) =>
														handleRoundingChange(
															index,
															'subtract',
															val
														)
													}
													__nextHasNoMarginBottom
												/>
											</>
										) }
									</div>
								</div>
								<div
									className="mhmcs-cell"
									role="cell"
									data-label={ columnLabels.order }
								>
									<div className="mhmcs-order-buttons">
										<Button
											icon="arrow-up-alt"
											label={ __(
												'Move up',
												'mhm-currency-switcher'
											) }
											onClick={ () =>
												handleMoveUp( index )
											}
											disabled={ index === 0 }
											size="small"
										/>
										<Button
											icon="arrow-down-alt"
											label={ __(
												'Move down',
												'mhm-currency-switcher'
											) }
											onClick={ () =>
												handleMoveDown( index )
											}
											disabled={
												index === currencies.length - 1
											}
											size="small"
										/>
									</div>
								</div>
								<div
									className="mhmcs-cell"
									role="cell"
									data-label={ columnLabels.actions }
								>
									<Button
										isDestructive
										variant="tertiary"
										onClick={ () => handleRemove( index ) }
										icon="trash"
										label={ __(
											'Remove',
											'mhm-currency-switcher'
										) }
										size="small"
									/>
								</div>
							</div>

							<div className="mhmcs-preview-strip">
								<span>
									{ currency.stale_base
										? sprintf(
												/* translators: %s: the store's base currency code, for example EUR. */
												__(
													'Customer sees: not shown — this currency is hidden until its rate is based on %s',
													'mhm-currency-switcher'
												),
												baseCurrency
											)
										: sprintf(
												/* translators: 1: an amount in the store's currency, for example "100,00 $". 2: the same amount converted, for example "3.518,99 ₺". */
												__(
													'Customer sees: %1$s → %2$s',
													'mhm-currency-switcher'
												),
												rowPreview?.sample_from || '—',
												rowPreview?.sample_to ||
													( previewPending
														? '…'
														: '—' )
											) }
								</span>
								<Button
									variant="link"
									onClick={ () =>
										toggleDrawer( currency.code )
									}
									aria-expanded={
										openDrawer === currency.code
									}
								>
									{ openDrawer === currency.code
										? __( 'Close', 'mhm-currency-switcher' )
										: __(
												'Edit format',
												'mhm-currency-switcher'
											) }
								</Button>
							</div>

							{ openDrawer === currency.code && (
								<div className="mhmcs-format-drawer">
									<h4 className="mhmcs-format-drawer__heading">
										{ sprintf(
											/* translators: %s: currency code, for example TRY. */
											__(
												'Number format for %s',
												'mhm-currency-switcher'
											),
											currency.code
										) }
									</h4>
									<p className="mhmcs-format-drawer__reference">
										{ sprintf(
											/* translators: %s: the store's own base-currency amount, in the store's own format, for example "100,00 $". */
											__(
												'Store setting: %s',
												'mhm-currency-switcher'
											),
											rowPreview?.sample_from || '—'
										) }
									</p>
									<div className="mhmcs-format-fields">
										<TextControl
											__next40pxDefaultSize
											__nextHasNoMarginBottom
											label={ __(
												'Symbol',
												'mhm-currency-switcher'
											) }
											value={ toFieldValue(
												currency.format?.symbol
											) }
											onChange={ ( val ) =>
												handleFormatChange(
													index,
													'symbol',
													val
												)
											}
										/>
										<SelectControl
											__next40pxDefaultSize
											__nextHasNoMarginBottom
											label={ __(
												'Position',
												'mhm-currency-switcher'
											) }
											value={
												currency.format?.position ||
												'left'
											}
											options={ [
												{
													label: __(
														'Left',
														'mhm-currency-switcher'
													),
													value: 'left',
												},
												{
													label: __(
														'Right',
														'mhm-currency-switcher'
													),
													value: 'right',
												},
												{
													label: __(
														'Left, with space',
														'mhm-currency-switcher'
													),
													value: 'left_space',
												},
												{
													label: __(
														'Right, with space',
														'mhm-currency-switcher'
													),
													value: 'right_space',
												},
											] }
											onChange={ ( val ) =>
												handleFormatChange(
													index,
													'position',
													val
												)
											}
										/>
										<TextControl
											__next40pxDefaultSize
											__nextHasNoMarginBottom
											type="number"
											min="0"
											max="4"
											label={ __(
												'Decimals',
												'mhm-currency-switcher'
											) }
											value={ toFieldValue(
												currency.format?.decimals
											) }
											onChange={ ( val ) =>
												handleFormatChange(
													index,
													'decimals',
													val
												)
											}
										/>
										<TextControl
											__next40pxDefaultSize
											__nextHasNoMarginBottom
											maxLength="1"
											label={ __(
												'Decimal separator',
												'mhm-currency-switcher'
											) }
											value={ toFieldValue(
												currency.format?.decimal_sep
											) }
											onChange={ ( val ) =>
												handleFormatChange(
													index,
													'decimal_sep',
													val
												)
											}
										/>
										<TextControl
											__next40pxDefaultSize
											__nextHasNoMarginBottom
											maxLength="1"
											label={ __(
												'Thousand separator',
												'mhm-currency-switcher'
											) }
											value={ toFieldValue(
												currency.format?.thousand_sep
											) }
											onChange={ ( val ) =>
												handleFormatChange(
													index,
													'thousand_sep',
													val
												)
											}
										/>
									</div>
								</div>
							) }
						</Fragment>
					);
				} ) }
			</div>

			{ oldBaseNote(
				oldBase,
				baseCurrency,
				currencies,
				baseChange?.stale
			) && (
				<p className="mhmcs-old-base-note">
					{ oldBaseNote(
						oldBase,
						baseCurrency,
						currencies,
						baseChange?.stale
					) }
				</p>
			) }
		</div>
	);
};

export default ManageCurrencies;
