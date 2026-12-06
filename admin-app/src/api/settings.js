/**
 * REST API client for MHM Currency Switcher admin.
 *
 * @package
 */

import apiFetch from '@wordpress/api-fetch';

const BASE = '/mhmcs/v1';

/**
 * Fetch plugin settings.
 *
 * @return {Promise<Object>} Settings data.
 */
export const getSettings = () => apiFetch( { path: `${ BASE }/settings` } );

/**
 * Save plugin settings.
 *
 * @param {Object} data Settings to save.
 * @return {Promise<Object>} Save response.
 */
export const saveSettings = ( data ) =>
	apiFetch( { path: `${ BASE }/settings`, method: 'POST', data } );

/**
 * Fetch configured currencies.
 *
 * @return {Promise<Object>} Currencies data.
 */
export const getCurrencies = () => apiFetch( { path: `${ BASE }/currencies` } );

/**
 * Save currencies configuration.
 *
 * @param {Object} data Currencies payload.
 * @return {Promise<Object>} Save response.
 */
export const saveCurrencies = ( data ) =>
	apiFetch( { path: `${ BASE }/currencies`, method: 'POST', data } );

/**
 * Trigger exchange rate synchronisation.
 *
 * @return {Promise<Object>} Sync response with rates.
 */
export const syncRates = () =>
	apiFetch( { path: `${ BASE }/rates/sync`, method: 'POST' } );

/**
 * Fetch rate preview (raw + effective rates).
 *
 * @return {Promise<Object>} Preview data.
 */
export const getRatesPreview = () =>
	apiFetch( { path: `${ BASE }/rates/preview` } );

/**
 * Preview an unsaved currency configuration.
 *
 * @param {Object} data   Payload: { base_currency, currencies }.
 * @param {Object} signal AbortSignal for superseding an in-flight request.
 * @return {Promise<Object>} Preview data.
 */
export const previewRates = ( data, signal ) =>
	apiFetch( {
		path: `${ BASE }/rates/preview`,
		method: 'POST',
		data,
		signal,
	} );

/**
 * Confirm that a saved manual rate is right for the current base currency.
 *
 * The server re-checks everything (409 when the base changed since the page
 * opened, the row is automatic, has no rate, or `value` is not the stored
 * one) and answers with that row alone, so unsaved edits in other rows stay.
 *
 * @param {Object} data       Payload.
 * @param {string} data.code  Currency code.
 * @param {number} data.value The rate on screen, which must be the stored one.
 * @param {string} data.base  The base currency this page was opened with.
 * @return {Promise<Object>} `{ row, base_change }`.
 */
export const confirmRate = ( { code, value, base } ) =>
	apiFetch( {
		path: `${ BASE }/currencies/confirm-rate`,
		method: 'POST',
		data: { code, value, base },
	} );
