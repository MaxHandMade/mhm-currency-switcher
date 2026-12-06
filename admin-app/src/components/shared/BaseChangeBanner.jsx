/**
 * Warning box shown above the currency table while enabled currencies are
 * based on an old base currency (2.4.1, spec §7, canvas "Önerilen 1/2B").
 *
 * Every word comes from baseChangeBanner() in lib/freshness.js, where it is
 * tested; this component only lays it out.
 *
 * @package
 */

import { Button, Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { baseChangeBanner } from '../../lib/freshness';

/**
 * BaseChangeBanner component.
 *
 * @param {Object}     props            Component props.
 * @param {?Object}    props.baseChange The server's `base_change` block.
 * @param {Array}      props.currencies Rows on screen (decorated by the server).
 * @param {() => void} props.onSync     Starts the same sync as "Sync Rates".
 * @param {boolean}    props.syncing    Whether a sync is in progress.
 * @return {?Element} The warning box, or null when nothing is stale.
 */
const BaseChangeBanner = ( { baseChange, currencies, onSync, syncing } ) => {
	const banner = baseChangeBanner( baseChange, currencies );

	if ( ! banner ) {
		return null;
	}

	return (
		<div className="mhmcs-base-change" role="status">
			<strong className="mhmcs-base-change__title">
				{ banner.title }
				{ banner.waiting && <> — { banner.waiting }</> }
			</strong>
			<p className="mhmcs-base-change__body">{ banner.body }</p>
			{ ( banner.syncLabel || banner.manualNote ) && (
				<div className="mhmcs-base-change__actions">
					{ banner.syncLabel && (
						<Button
							variant="primary"
							onClick={ onSync }
							disabled={ syncing }
							icon={ syncing ? undefined : 'update' }
						>
							{ syncing ? (
								<>
									<Spinner />{ ' ' }
									{ __(
										'Syncing…',
										'mhm-currency-switcher'
									) }
								</>
							) : (
								banner.syncLabel
							) }
						</Button>
					) }
					{ banner.manualNote && (
						<span className="mhmcs-base-change__note">
							{ banner.manualNote }
						</span>
					) }
				</div>
			) }
		</div>
	);
};

export default BaseChangeBanner;
