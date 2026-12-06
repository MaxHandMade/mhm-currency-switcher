<?php
/**
 * Admin notice shown while stored rates are based on an old base currency.
 *
 * @package MhmCurrencySwitcher\Admin
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Admin;

use MhmCurrencySwitcher\Core\BaseChangeStatus;
use MhmCurrencySwitcher\Core\Converter;
use MhmCurrencySwitcher\Core\CurrencyStore;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * BaseChangeNotice: tells the store owner that the other currencies are
 * hidden because their rates still belong to a previous base currency.
 *
 * No dismiss button and no stored state: the notice reads the same status the
 * panel reads, so it disappears on the next page load once no enabled row is
 * stale. It is hidden on the plugin's own panel, which carries its own
 * warning.
 *
 * @since 2.4.1
 */
final class BaseChangeNotice {

	/**
	 * Tail of the screen id of the plugin's panel. WordPress derives the part
	 * before it from the sanitised, translated parent menu title, so only the
	 * `_page_<slug>` tail is stable across locales.
	 *
	 * @var string
	 */
	const PANEL_SCREEN_SUFFIX = '_page_mhmcs-settings';

	/**
	 * Currency store.
	 *
	 * @var CurrencyStore
	 */
	private CurrencyStore $store;

	/**
	 * Converter reading the same store.
	 *
	 * @var Converter
	 */
	private Converter $converter;

	/**
	 * Constructor.
	 *
	 * @param CurrencyStore $store     Currency store.
	 * @param Converter     $converter Converter.
	 */
	public function __construct( CurrencyStore $store, Converter $converter ) {
		$this->store     = $store;
		$this->converter = $converter;
	}

	/**
	 * Register the admin notice.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	/**
	 * Whether the notice shows.
	 *
	 * Pure: every fact is an argument.
	 *
	 * @param bool                 $can       Whether the user may manage WooCommerce.
	 * @param string|null          $screen_id Current screen id, null when unknown.
	 * @param array<string, mixed> $status    BaseChangeStatus::from_store() result.
	 * @return bool
	 */
	public static function should_render( bool $can, ?string $screen_id, array $status ): bool {
		if ( ! $can || self::is_panel_screen( $screen_id ) ) {
			return false;
		}

		return ! empty( $status['stale'] );
	}

	/**
	 * Whether the screen id is the plugin's panel, whatever the locale's prefix.
	 *
	 * @param string|null $screen_id Current screen id.
	 * @return bool
	 */
	private static function is_panel_screen( ?string $screen_id ): bool {
		if ( null === $screen_id ) {
			return false;
		}

		$tail = self::PANEL_SCREEN_SUFFIX;

		return strlen( $screen_id ) >= strlen( $tail ) && substr( $screen_id, -strlen( $tail ) ) === $tail;
	}

	/**
	 * Print the notice.
	 *
	 * @return void
	 */
	public function render(): void {
		$can       = current_user_can( 'manage_woocommerce' );
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_id = ( null !== $screen ) ? (string) $screen->id : null;

		// Cheap checks first: the status walks every row.
		if ( ! $can || self::is_panel_screen( $screen_id ) ) {
			return;
		}

		$status = BaseChangeStatus::from_store( $this->store, $this->converter );

		if ( ! self::should_render( $can, $screen_id, $status ) ) {
			return;
		}

		$to   = (string) $status['to'];
		$from = isset( $status['from'] ) ? (string) $status['from'] : '';
		?>
		<div class="notice notice-error">
			<p>
				<strong>
					<?php
					if ( '' !== $from ) {
						echo esc_html(
							sprintf(
								/* translators: 1: the previous base currency code, 2: the new base currency code. */
								__( 'MHM Currency Switcher: the store\'s base currency changed: %1$s → %2$s', 'mhm-currency-switcher' ),
								$from,
								$to
							)
						);
					} else {
						echo esc_html(
							sprintf(
								/* translators: %s: the new base currency code. */
								__( 'MHM Currency Switcher: the store\'s base currency changed to %s', 'mhm-currency-switcher' ),
								$to
							)
						);
					}
					?>
				</strong>
			</p>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: the previous base currency code, or a phrase meaning "the previous base currency" when the code is not known, 2: the new base currency code. */
						__( 'Your rates are still based on %1$s. To avoid showing wrong prices, the other currencies are not shown in the store until their rates are based on %2$s. Visitors see prices in %2$s.', 'mhm-currency-switcher' ),
						'' !== $from ? $from : __( 'the previous base currency', 'mhm-currency-switcher' ),
						$to
					)
				);
				?>
			</p>
			<p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=mhmcs-settings' ) ); ?>">
					<?php esc_html_e( 'Go to currencies', 'mhm-currency-switcher' ); ?>
				</a>
			</p>
		</div>
		<?php
	}
}
