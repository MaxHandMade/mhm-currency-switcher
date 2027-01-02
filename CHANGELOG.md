# Changelog

All notable changes to the MHM Currency Switcher plugin will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.5.0] - 2027-01-02

### Changed

- **The plugin's name is now "MHM Currency Switcher – Multi Currency for WooCommerce"** on the Plugins screen and on WordPress.org. The slug, the text domain and the name inside the settings screen are unchanged. The descriptions no longer call the exchange rates "real-time": they are fetched on demand or on a schedule.
- **`readme.txt` is shorter.** Release notes up to 2.3.2 moved to the new `changelog.txt`, which ships with the plugin, and "Known limits" is a summary that links to the full page in the documentation.
- **The minimum versions are now WordPress 7.0, WooCommerce 11.1 and PHP 8.2** (they were 6.6, 9.1 and 7.4): sites on an older WordPress or PHP keep their current version and cannot install the update, and shops on an older WooCommerce should update WooCommerce before updating this plugin.

### Added

- **French (`fr_FR`), Italian (`it_IT`), Brazilian Portuguese (`pt_BR`), Dutch (`nl_NL`) and Polish (`pl_PL`) translations ship with the plugin** (`.mo`, `.l10n.php` and the admin app's JSON). Machine-translated, pending native review; every placeholder and HTML tag was checked against the source.
- **Manage Currencies shows what a fixed fee does.** It is added to the exchange rate, not to the price, so a fee of 1 on a rate of 0.0193 makes prices about 53 times as high. Under a fee above zero the panel now writes the sum, and from one and a half times upwards a warning with the factor. The calculation itself has not changed.

### Fixed

- **Small exchange rates are more exact.** The rate provider serves about three digits below 10, which is coarse for a shop with a weak base currency: with TRY as the base, 0.0193 for USD instead of 0.01933. When the base is not USD the plugin now also requests the provider's USD table and uses the rate computed from it wherever its possible rounding error is smaller. Measured 2026-12-31 against the ECB: TRY to USD from -0.215% to -0.073%, IDR to GBP from +1.02% to -0.05%. If the second request fails, or its table is of another day or differs by more than 3%, the rate is used as served.
- **A rate of zero, or a negative one, from the provider no longer replaces the stored rate.** It is left out, as if the provider had not sent it.
- **The currency list in a menu stays readable in Storefront.** That theme makes menu items and images `display: block`, which put the flag on top of the code; and as the first menu item the list opened outside the left edge of the screen. Such a list now opens to the other side when it fits there. In that theme's folding phone menu only one currency of three was visible, because the menu cuts off what sticks out of it; there the menu now grows with the list.
- **The documentation link on the About tab opens in the reader's language** where the documentation is online in it (Turkish, German, Spanish, French, Italian, Brazilian Portuguese, Dutch, Polish), otherwise in English. The line next to it named four languages; it now names all nine.
- **The currency list is no longer stretched in Astra's menu.** Astra gives its header menu a line height of 80px and the list inherited it: 92px per row, 370px for four currencies. The rows now use the button's line height.
- **A variable product's price range follows a change of the base currency.** WooCommerce keeps that range for up to 30 days, and the plugin did not add the base currency to what tells two ranges apart. A shop that made one of its listed currencies the new base could go on advertising the range converted from the old base, mostly to logged-in customers: a product at 55–60 TRY was shown at 2,852–3,112. The cart always charged the right price.
- **The settings tabs fit on a phone.** At 375px the five tabs made the page 455px wide, so it scrolled sideways and the last tab was off screen. They now go on to a second line.

## [2.4.1] - 2026-12-13

### Added

- **Base-currency change protection.** When the store's base currency changes (WooCommerce > Settings > General), every currency whose rate is still based on the old base is hidden from visitors until the rate is synced again or confirmed: the switcher does not list it, detection falls back to the base, the symbol stays on the base, and the conversion API reports it as unavailable with the new reason `stale_base` (`ConversionUnavailable::STALE_BASE`). A wrong price is never shown; the currency is simply missing until it is fixed. Existing orders are not affected.
- **Rate stamps.** Each saved rate now records which base currency it was entered or synced against (`rate.base`), and each sync records the base it ran against. Stamps are written by the server only; a value sent by the browser is dropped. A rate row's effective stamp is derived from its own type, so an automatic row falls back to the last sync's base and a manual row without a stamp is trusted only up to the base the option was last saved with.
- **One resync after a base change.** The `update_option_woocommerce_currency` hook stamps the old base on rows that have none, then schedules a single `mhmcs_resync_after_base_change` event. It uses its own hook name so the "manual interval" clean-up of `mhmcs_update_rates` cannot delete it, and runs the same path as the recurring sync (automatic rows only when the interval is manual). On multisite the handler reads and writes the blog the change happened on and writes nothing if the plugin has no saved option there. `uninstall.php` removes the new hook.
- **Admin notice** for users who can `manage_woocommerce`, on every admin screen except the plugin's own panel: the base currency changed, from which code to which, and a "Go to currencies" link. It cannot be dismissed and disappears once nothing is stale. The title keeps the ISO codes as `%1$s → %2$s` so no Turkish suffix has to be attached to a code.
- **Manage Currencies panel.** A banner at the top says how many currencies are hidden and why, with "Sync rates now" for the automatic rows and an instruction for the manual ones; a red badge in the header; a status line and actions on every stale row ("Try again" when the sync did not return the rate, "This rate is correct for EUR" to confirm a manual rate, "Save first" when the row has unsaved edits); and the preview strip reads "Customer sees: not shown". Once the old base is no longer in the list the panel says so.
- **New REST route** `POST /mhmcs/v1/currencies/confirm-rate` (`{ code, base, value }`, `manage_woocommerce`): stamps one manual row with the current base. It answers 409 when the base moved, the row is automatic, or the value is not the saved one, and 404 for an unknown currency. `GET` and `POST /currencies`, and the sync routes, now return `stale_base`, `rate_base`, `missed` per row and a `base_change` summary; saving with an outdated base returns 409 "The base currency changed after this page was opened. Reload the page."
- **Translations** (tr_TR, de_DE, es_ES) for the new strings.

### Changed

- **A currency's usability now includes its base.** `has_usable_rate` (storefront, cart, detection, REST `?currency=`, conversion API) treats a row whose effective base differs from the current one as unusable. Changing a rate's type from Automatic to Manual no longer renews its stamp; typing a different value does.
- **`mhmcs_can_convert()` answers false and `mhmcs_convert()` / `mhmcs_get_rate()` throw `stale_base`** for such a currency. The reason set was already documented as open.
- **Preview** uses the stamp of the saved row, never the one sent by the browser.

### Upgrade effect

- A store whose data already says `last_sync.base` equals the current base looks exactly as before.
- A store whose base currency changed before the update and has not synced since will **hide its automatic currencies immediately after updating**. Those prices were already wrong; they come back at the next sync (the admin notice and the panel banner say so at once, and "Sync rates now" brings them back without waiting).
- **Manual rates:** if you changed the base currency while running 2.4.0 and a sync has run since, your manual rates cannot be recognised as based on the old base and look current. Check them. There is no migration routine in this version.
- Two cases remain that the plugin cannot see: a base change made with no currency list ever saved, and a change made while the plugin was inactive or through a database import before any stamp existed. Both are listed under "Known limits" in `readme.txt`.

### Compatibility

- **Tested up to: WordPress 7.2.** The automated suite ran against WordPress 7.2.0 with WooCommerce 11.3.2 (PHP 8.2, with and without HPOS, and PHP 8.4) and passed, with the same test and assertion counts as on WordPress 7.1.5.

## [2.4.0] - 2026-12-05

### Added

- **A public conversion API for other plugins.** Four global functions, defined at `plugins_loaded` priority 10 while WooCommerce is active: `mhmcs_convert( float $amount, string $to )`, `mhmcs_can_convert( string $to )`, `mhmcs_get_rate( string $to )` and `mhmcs_get_decimals( string $currency )`. `mhmcs_convert()` gives the same rate, fee and rounding rule as the storefront applies to a cart line, without rounding to the currency's decimals. A currency that cannot be used throws `MhmCurrencySwitcher\Api\ConversionUnavailable`, whose `get_reason()` is `unknown_currency`, `disabled`, `no_usable_rate` or `not_finite` (the set is open); a negative or non-finite amount throws `InvalidArgumentException`. The API ignores the visitor's cookie and the request context. Documented in the `readme.txt` FAQ, under the entries that start with "For developers".
- **`mhmcs_use_fixed_price` filter: another plugin can opt a product out of its fixed price.** Return `false` (arguments: `$use`, `$product_id`, `$currency`, `$price`) and that product's base price is converted at the exchange rate instead of being replaced by the fixed price. Meant for plugins that set the price on each cart line themselves, such as a booking product whose amount differs per booking. The default is `true`, so nothing changes unless a plugin uses the filter. It is applied where every fixed-price reader looks (storefront prices, variations, the wc/v3 REST API and the product widget), and is only asked when a fixed price exists.

### Fixed

- **Paying for an existing order through the block checkout keeps the currency it was placed in.** When an order that already exists is paid via the Store API (`CheckoutOrder`, e.g. the block "pay for order" route), the plugin rewrote the order's `_mhmcs_currency_code` and `_mhmcs_exchange_rate` from the paying visitor's session currency. A customer whose session differed from the order (a pay link opened on another device, or an order another plugin created in a set currency) left an order whose recorded currency and rate no longer matched its totals. That route now leaves an existing record alone; an order with no record yet is recorded in its own currency, and nothing is written for a currency the plugin has no rate for. The ordinary block checkout is unchanged: its reused draft order still follows the cart's currency on every attempt.
- **The About tab names every language the documentation is written in.** Next to the Documentation link it said "English and Turkish.", but the documentation site has also been in German and Spanish since 2026-11-24 (measured 2026-11-28: `/`, `/tr/`, `/de/` and `/es/` answer 200 with `html lang` en-US, tr-TR, de-DE, es-ES). It now says "English, Turkish, German and Spanish.", translated in the bundled Turkish, German and Spanish catalogues.

## [2.3.2] - 2026-11-28

### Compatibility

- **WC tested up to: 11.3.** The automated suite ran against WooCommerce 11.3.1 on WordPress 7.1.5 (PHP 8.2, with and without HPOS, and PHP 8.4) and passed.

### Fixed

- **Long column headings on the Manage Currencies tab break at a syllable, with a hyphen.** A heading too long for its column used to break at whatever letter hit the edge (German "REIHENF / OLGE", "AKTIONE / N"). The header row now uses `hyphens: auto`: German shows "REIHEN- / FOLGE" and "AKTIO- / NEN" (measured in Chrome at 1920px and 1201px viewports), Spanish "ACTI- / VADO" (1920px). English and Turkish headings fit on one line at both widths, before and after. Where the browser has no hyphenation dictionary for the admin language, the old break remains as the fallback.

### Internal

- **The shipped file list is pinned.** `bin/shipped-manifest.txt` holds the 343 files of the 2.3.1 download from WordPress.org. `bin/build-release.py` refuses to build when the tree it would package differs from the list (it names each extra and each missing file), and checks the finished ZIP against the list again, path for path, deleting it if they differ. `bin/test-distignore.py` runs the same comparison in CI, so a change to `.distignore` or to the tracked files that alters the package fails there. `--list-shipped` prints the list without building; `--write-manifest` accepts a reviewed change.
- **Build tooling: `@wordpress/scripts` 28 → 37.** The admin bundle keeps the same six script dependencies, the same strings and the same globals; only webpack's runtime changed. Jest, jsdom and React, which the JS tests load directly, are now declared instead of arriving through `@wordpress/scripts`: version 37 no longer brings them, and three of the seven test files stopped loading until they were declared. The panel was checked in a browser on WordPress 7.1 and on the 6.6 floor.

## [2.3.1] - 2026-11-21

### Added

- **German (`de_DE`) and Spanish (`es_ES`) translations ship with the plugin** (`.mo`, `.l10n.php` and the admin app's JSON). Machine-translated; every placeholder (`%s`, `%1$s`, `%d`) checked against its source string.

### Fixed

- **The settings screen now reads the WordPress.org language pack.** The admin app passes an explicit path to `wp_set_script_translations()`, and core then tries the plugin's own JSON before `wp-content/languages/plugins/` (6.6.0 `wp-includes/l10n.php:1174-1263`; same order in trunk's source). For every locale the plugin bundles (until now only `tr_TR`) the bundled JSON exists, so the pack's JSON was never read and corrections made on translate.wordpress.org never reached the settings screen. `I18n\LanguagePackPreference` now swaps in the pack's file when one is installed (`load_script_translation_file`) and fills the keys it lacks from the bundled JSON (`load_script_translations`); the pack's header (plural rule) is kept.
- **Strings a language pack lacks use the bundled translation.** WordPress loads one catalogue per text domain, and with a WordPress.org pack installed it read only the pack, which carries only the strings of its last GlotPress import. A string added in a newer release showed in English until the pack caught up, although the plugin's own catalogue had it. The pack is now loaded first and the bundled catalogue right after it (`pre_load_textdomain`): the translation controller answers from the first file that has a string, so the pack wins and the bundled file fills the rest. For PHP strings with today's `tr_TR` pack nothing changes, because that pack has every PHP string; the fix matters for the next release that adds strings.
- **WordPress 6.6 and 6.7: PHP strings are translated without a language pack.** Core reads a plugin's `Domain Path` for PHP strings only from 6.8 (measured for 2.2.1), so on 6.6–6.7 menu labels, notices and the switcher stayed English even though the catalogue shipped (measured on 6.6.2 and 6.7.2: 2.3.0 answers "Currencies" for `tr_TR`, 2.3.1 "Para Birimleri"). `lang_dir_for_domain` (since 6.6.0) now points the loader at `languages/` when no pack exists.

### Docs

- `readme.txt` states the support forum's reply target (2 business days) and asks for security issues to be reported privately to `security@wpalemi.com`.

### Tests

- Integration tests for the precedence rules, including a pack for a locale the plugin does not bundle, the pack's JSON header surviving the merge, and other text domains left untouched. The last two were mutation-checked; the first guards that a pack the plugin cannot complete is passed through unchanged.

## [2.3.0] - 2026-11-04

### Fixed

- **The currency switcher can now be used from the keyboard.** The options were list items with no `tabindex` and only a click handler, and the only key the switcher listened to was Escape: Tab reached the button and Enter opened the list, but no key could reach or pick a currency (WCAG 2.1.1). Enter, Space, ArrowDown or ArrowUp on the button now open the list on the current currency; the arrows, Home and End move through it; Enter or Space picks one and returns focus to the button; Escape and Tab close it without picking. Options carry `aria-selected`. The `tabindex` is set by the script rather than printed by PHP, because the markup passes through `wp_kses_post()` and WordPress before 7.1 strips it. Applies to the shortcode, the Elementor widget and the menu item alike — they share the script.
- **Converted prices are hidden when the product's price is.** The multi-currency price row (single-product page, `[mhmcs_currency_prices]`, the Elementor price widget) was built from the raw price and never asked `woocommerce_get_price_html`, so a plugin or theme that hides prices — catalogue or maintenance mode, "log in to see prices", wholesale — hid WooCommerce's price and left the converted prices printed under it. The row now prints only when the product's filtered price HTML still contains a formatted amount (`woocommerce-Price-amount`, which every price `wc_price()` prints carries): a filter that empties the price or replaces it with text or a link ("Log in to see prices") hides the row, while one that only decorates the price (a suffix, a "from" prefix) keeps it. An explicit `price` attribute on the shortcode is unaffected, and a theme that appends the shortcode to the price HTML does not loop.
- **Keyboard focus on the switcher is visible.** The button removed its focus outline on every focus, and the menu-item variant also removed the border that was the only remaining cue, so there a keyboard user saw no focus at all (WCAG 2.4.7). A focus ring now shows on keyboard focus (`:focus-visible`), on the button and on each option; mouse clicks look as before.

### Changed

- **The switcher script loads only where it is used.** `switcher.js` (6.4 KB gzipped) was enqueued on every front-end page. Where the server converts prices — cache compatibility off, a logged-in visitor, cart and checkout — it now loads only on pages that render a switcher (shortcode, menu item or Elementor widget), including one rendered before the enqueue pass or injected after the footer scripts. Where the browser converts, it loads as before, because the price converter depends on it. The two stylesheets (1.6 KB) still load site-wide on purpose: a switcher in the header renders near the top of the page, and a stylesheet added there would print at the bottom, flashing the currency list open and unstyled.
- ⚠️ **`WC requires at least` 7.4 → 9.1. WooCommerce 7.4–9.0 is no longer supported.** The old number was not tested by anything: when the WordPress floor moved to 6.6 (1.1.2), the lowest pair in the CI matrix moved with it to WordPress 6.6 + WooCommerce 9.1.4, and the header kept claiming 7.4. The floor now names the lowest WooCommerce the test suite actually installs. Shops on an older WooCommerce should update WooCommerce before updating this plugin.

### Tests

- **Shared MHM minimum test floor.** Every integration leg now fails unless the WordPress (`wp-includes/version.php`) and WooCommerce it installed are the versions it asked for. A weekly WordPress trunk canary runs on a schedule only, with no `continue-on-error`. PHPStan states `reportUnmatchedIgnoredErrors`. Security gates derived from the running code: every REST route under `mhmcs/v1` with its reviewed permission callback and a pinned public surface; every hooked plugin callback whose own body reads `$_POST` or `$_REQUEST` (today the two WooCommerce product-save handlers), attacked as a subscriber with a valid nonce and as an administrator with a forged one; and hostile input shapes on the public `/convert` route. Not covered by the handler gate: callbacks that read only `$_GET`, `$_COOKIE` or `$_SERVER`, and request reads inside helpers a hook calls.
- **Ready for WordPress 7.2's `wp_kses()`.** 7.2 rewrites `wp_kses()` on the HTML API, which re-serialises tags and does not keep attribute order (found by the trunk canary's first run, on 7.2-beta4-65250). The plugin's markup is unaffected — nothing in `src/` matches HTML by attribute order — but two switcher render tests did, and now match attributes in any order.

## [2.2.1] - 2026-09-18

### Fixed

- **The Turkish translation now ships inside the plugin.** Release packages excluded the compiled catalogues (`languages/*.mo`, `*.l10n.php`, `*.json`) on the premise that WordPress.org would deliver them as language packs. No language pack existed — `translate.wordpress.org` stable/tr was 0% and the tr_TR pack returned 404 — so every install from WordPress.org showed English on a Turkish site. The runtime catalogues now ship; only the editable `.po` source stays out. On WordPress 6.8 and later both the PHP strings and the admin panel are translated, and a WordPress.org language pack still takes precedence for PHP strings once one exists. On WordPress 6.6–6.7, core does not read a plugin's own `Domain Path` for PHP strings, so those stay English there (the menu label, for example) while the React settings screen is translated.
- **The cache compatibility warnings no longer flap, and "Snooze until this changes" now holds.** Each front-end render recorded a two-valued verdict, so a render that *cannot* measure a problem counted as healthy: a customer opening the real cart page cleared the cart-constant warning and deleted every administrator's snooze, and the shop owner browsing their own store while logged in did the same to the mini-cart warning. The next page view brought the warning straight back. On a theme that breaks every page, each page with a different address also rewrote the warning (a database write per distinct URL) and changed the signature a snooze is pinned to. Now a render reaches one of three verdicts and an inconclusive one records nothing; the first page a problem is seen on stays its example while the problem lasts; only a clean render of that same page clears it (or a 404 at that page, if it was deleted); and saving cache compatibility off clears both warnings at once. The two notices now say exactly when they clear.

### Documentation

- `docs/kullanim-kilavuzu.md` describes the MaxMind database location relative to the site's uploads directory. WooCommerce builds the path from `wp_upload_dir()`, so the literal `wp-content/uploads/woocommerce_uploads/` was wrong on multisite subsites and customized upload locations.

## [2.2.0] - 2026-09-07

### Security

- **Geolocation no longer sends visitor IP addresses to a third party.** `GeolocationService::detect_from_wc_maxmind()` called `WC_Geolocation::geolocate_ip()` with its bare defaults, and that method's `$api_fallback` parameter defaults to `true`. On a store with no local MaxMind database, that branch sent every new visitor's IP address to a remote geolocation service -- `ipinfo.io` or `api.country.is`, see `WC_Geolocation::$geoip_apis` -- and cached the answer per IP for a day. The call now passes `geolocate_ip( '', false, false )`. The third argument matches what WooCommerce core itself passes on the storefront (see `wc_get_customer_default_location()`) -- WooCommerce never made this request on its own, the bare default did. The second argument is deliberately **stricter** than core's `true`: it also gates `get_external_ip_address()`, which asks remote lookup services for the server's own public IP and only helps in local development. Detection now resolves only from the `CF-IPCountry` header or a local MaxMind database file, and with neither present it finds nothing rather than asking a third party.

### Changed

- **Geolocation detection now ships OFF by default.** `SettingsStore::default_settings()` seeds `auto_detect` to `false`. Resolving a country from an IP address is data processing a shop owner should opt into deliberately rather than inherit from an activation default. **Existing shops are unaffected** — their `mhmcs_settings` row already carries whatever they chose, and only fresh installs see the new default.
- ⚠️ **If you rely on geolocation and have neither CloudFlare nor a MaxMind database, detection will now find nothing** instead of falling back to a remote service, and visitors keep the base currency until they pick one. Adding a free MaxMind GeoLite2 key under WooCommerce > Settings > Integration > MaxMind Geolocation restores the feature, entirely on your own server.
- **The Advanced tab now states what geolocation requires**, and shows that text whether or not the setting is enabled. Previously the help text only appeared after the setting was switched on, so nobody saw the requirements before deciding.

### Documentation

- `readme.txt`, `README.md`, `README-tr.md` and `docs/kullanim-kilavuzu.md` now describe the detection chain accurately: two local sources, no remote fallback, and what happens when neither is available. The previous "External services" wording claimed the setting was "off unless you turn it on" — which was wrong for every new install — and attributed the remote lookup to WooCommerce's own defaults rather than to this plugin's argument choice.

## [2.1.0] - 2026-08-28

### Changed

- **BREAKING: switcher CSS classes were renamed from `mhm-cs-*` to `mhmcs-*`.** Every selector in `assets/css/switcher.css`, `assets/css/admin-product.css`, `assets/css/product-widget.css` and `assets/js/switcher.js` now uses the `mhmcs-` prefix — the same rename already applied to shortcodes and options in 2.0.0, now extended to the last surface still on the old token. **If you have custom CSS or JS that targets a `mhm-cs-*` class** (`.mhm-cs-switcher`, `.mhm-cs-dropdown`, `.mhm-cs-size--small`, and so on), it will stop matching after this update — update your selectors to the `mhmcs-` equivalents. No alias or fallback class is kept.
- **BREAKING: the `mhmcs_fallback_rates_url` filter's `$source` argument is now always `'ecb'`.** The exchange-rate fallback chain no longer has two stages (`currency-api` then `frankfurter`); it is a single call to the European Central Bank's daily reference feed. Code that branched on `$source === 'currency-api'` or `'frankfurter'` will no longer see those values — only `'ecb'` is ever passed now.
- **BREAKING: the pre-1.0.0 settings migration was removed.** `LegacyOptionMigrator`, the `mhmcs_migrate_legacy_options()` bootstrap hook, and the matching legacy-license cleanup (`mhm_currency_switcher_license`, `mhm_cs_license_daily`, `mhm_cs_license_visit_throttle`) are gone, along with the equivalent legacy branches in `uninstall.php` (old cron hooks, old rate-cache transients, old option names). A site still running a pre-1.0.0 install (2026-03) that has never since loaded a newer version will no longer have its data migrated forward on activation; every version released since keeps working normally. There is no known installed base on the old option names.
- The exchange-rate fallback is now a single European Central Bank (ECB) request instead of the two-stage `currency-api.pages.dev` → Frankfurter chain. Coverage is the same roughly-thirty-currency set the Frankfurter stage already offered; the extra intermediate stage added in 2.0.0 is removed because it no longer adds coverage the final stage doesn't already have. `RateProvider::cross_rates()` converts the ECB table's EUR-based rates to the store's base currency.

### Added

- **Snooze for the cache-compatibility admin notices.** A shop owner can now dismiss either of `CacheCompatDiagnostic`'s two notices (cart-constant anomaly, mini-cart fragments anomaly) for the specific anomaly currently on record, via `POST mhmcs/v1/cache-notice/snooze-anomaly` and `POST mhmcs/v1/cache-notice/snooze-fragments`. The snooze is keyed to the anomaly's signature (the path it was last seen at) in user meta (`mhmcs_snooze_cache_anomaly`, `mhmcs_snooze_cache_fragments`), so it clears itself automatically once the underlying problem changes or is fixed rather than silencing all future anomalies. Snoozing when there is nothing currently flagged returns the new message "There is nothing to snooze right now."
- Capability and screen scoping for the WooCommerce-missing notice and both cache-compatibility notices: all three now only render on the screens a shop owner would expect, and each requires the capability that matches what it asks the user to do -- the WooCommerce-missing notice requires `activate_plugins` (installing a plugin), the two cache-compatibility notices require `manage_woocommerce`. `CacheCompatDiagnostic::SCREENS` is still a hardcoded list of three screen ids; `Settings::get_hook_suffix()` is now public so a test can assert that hardcoded list still matches the real, runtime-assigned hook suffix `add_submenu_page()` returns, so a drifted admin-menu slug fails that test instead of the two literals silently agreeing forever.

### Internal

- The `mhm-cs-`/`mhm_cs_`/`mhm_currency_switcher_` legacy-token sweep (`bin/check-legacy-tokens.sh --source`) went from 481 findings to 0 across PHP, CSS, JS, the admin-app source and its compiled bundle, tests and docs — the last remaining surfaces after 2.0.0's shortcode and option rename.
- `GET /mhmcs/v1/rates`, the public unauthenticated rate list endpoint, was removed. It duplicated data already visible in the page-rendered switcher and carried no independent purpose once that was recognised; `POST /mhmcs/v1/rates/sync` and `GET/POST /mhmcs/v1/rates/preview` (both admin-only) are unaffected.
- `languages/` no longer ships inside the release ZIP (WordPress.org compiles translations from the `.pot`); the `.pot` itself is still committed to the repository. `.distignore` and the phpcs baseline were both cleaned up as part of the same packaging pass.
- `SettingsStore::default_settings()` is now the single owner of the default shape of the `mhmcs_settings` option; the (now-removed) `LegacyOptionMigrator` used to keep its own copy.

## [2.0.0] - 2026-08-24

### Changed

- **BREAKING: the shortcode tags were renamed.** `[mhm_currency_switcher]` is now `[mhmcs_currency_switcher]` and `[mhm_currency_prices]` is now `[mhmcs_currency_prices]`. No alias is kept: a page still holding an old tag renders the raw text. WordPress.org's prefix tokenizer splits at the first underscore, so the old tags read as `mhm` -- three letters against a four-letter minimum -- and a review tool that cannot attribute a shortcode to the plugin registering it is a blocker on the first submission, not a warning. The rename was scoped by measurement rather than by find-and-replace: `mhm_currency_switcher` is ALSO the prefix of the pre-1.0.0 option names (`_settings`, `_currencies`, `_license`), which `LegacyOptionMigrator` still reads, and renaming those would orphan data on every upgrading site. The two were separated by asking whether an underscore follows; 47 tag occurrences across 17 files changed, the three option names did not.

- **The fallback exchange-rate source is served from a different host.** Rates now fall back to `https://latest.currency-api.pages.dev/...` instead of the jsDelivr CDN. The payload and the upstream project are the same; only the host changed. WordPress.org keeps a fixed list of public CDN domains in its offloading check, and a shipped source naming one is an error regardless of what the URL actually fetches. A store on an allow-listed egress will need to permit the new host. See the new filter below if the host is unreachable from your network.

### Added

- **A second fallback rate source, so a blocked network is no longer a dead end.** The host serving the first fallback is unreachable from some national networks — Turkey, measured — and not merely by DNS: resolving it over DNS-over-HTTPS and connecting straight to the real Cloudflare addresses with the correct SNI still times out, while other Cloudflare hosts answer normally. A server there cannot route around it by changing resolvers, the previous host cannot be restored (it is on WordPress.org's offloading deny-list), and the upstream project documents no third mirror. So the chain now ends at [Frankfurter](https://frankfurter.dev/), a different provider serving European Central Bank reference rates: no API key, commercial use permitted, no attribution required. The trade is coverage — roughly thirty currencies rather than hundreds — which is the right trade for a source reached only when two others have already failed, and the set includes the currencies shops actually price in. Two alternatives measured better on coverage and were rejected: one requires a visible attribution link on the admin screen, the other publishes no terms of use at all.
- **`mhmcs_fallback_rates_url`** — filters a fallback source URL, receiving the URL, the base currency code and which source is being filtered (`currency-api` or `frankfurter`). The source is part of the signature because a store that has to move one host almost never wants to move the others.
- **An About tab.** Plugin version, links to the documentation site, the WordPress.org support forum and the issue tracker, how to reach the developer, and a short note about the other plugin we publish. That last block is not rendered at all when the other plugin is already active. Every link is plain: no campaign tags, no referral parameters, and nothing on the tab makes a network request. The plugin directory's rule on the admin dashboard advises against advertising and flatly forbids tracking referrals through it, and a compliance test now fails the build if any URL in that payload grows a query string.
- **The Advanced tab says when the next automatic rate update is due.** It previously named a recurrence -- "Twice daily" -- and stopped, which left no way to tell 02:00 from 14:00 or to notice that nothing was scheduled at all. The absolute time is formatted server-side, because `wp_next_scheduled()` answers in UTC while the timezone and date format belong to the store; formatting it in the browser would have shown the visitor's timezone. The sentence also says that WordPress runs scheduled work on the first visit after that time, rather than promising a clock the software cannot keep.

### Fixed

- **Currencies with no minor unit, or three of them, are no longer given two decimals.** The fallback when a currency carried no explicit decimal setting was a hard-coded `2`, not the store's own configuration — so a shop adding JPY saw `¥100.00` and one adding BHD lost a digit of precision. The table is derived from ICU's minor-unit data; 37 of the 163 codes WooCommerce offers are not two-decimal currencies. The plugin does not depend on the `intl` extension for this.
- **The Advanced tab no longer claims nothing is scheduled right after scheduling something.** Switching a store from "Manual only" to a recurring interval and saving armed the event on the server, but the panel kept the schedule it had read when the page loaded and rendered "Automatic updates are switched on, but no update is scheduled. Re-save this setting to schedule one." Following that advice changed nothing, because a second save re-read nothing either; only reloading the page cleared it. The save response now carries the schedule it armed.
- **Saving unrelated settings no longer moves the next rate update.** The panel posts the whole settings object, and the scheduler asked whether the interval had been *submitted* rather than whether it had *changed* — so toggling anything on that screen tore the event down and re-armed it at the current moment, shifting a daily store's update time and making the next visit run a full rate sync. Saving now reconciles the schedule against the stored interval: it re-arms on a real change, restores an event that has gone missing while the setting still promises one, and clears one left standing behind "Manual only".
- **Rate-limited responses (HTTP 429) are no longer cacheable.** The public conversion endpoint sent no `Cache-Control` on that path, so a proxy or page cache could hold a rejection and serve it to callers who were not over the limit.
- The per-currency price fields on the product and variation screens carried their styling as inline `style` attributes. They now come from a stylesheet loaded only on the product screen.
- A translator note on one admin message sat behind an explanatory comment, which made the explanatory one the leading comment and hid the note from the linter. The string had a note the whole time; the ordering was wrong, and the JS lint baseline had been recorded as clean while that error stood.

### Internal

- The cron hook name was a literal in six places across two files and is now `RateProvider::CRON_HOOK`. Three different core calls have to agree on that string or a scheduled event can neither be found nor cleared.
- The gate that checks every value handed to the admin panel is read by it now walks nested payloads. It saw only top-level keys, which was enough while every value was a scalar and stopped being enough with the About tab's payload.
- Two audit tools were added under `bin/`: a control-class sweep for defects that are absences rather than flagged lines, and a loading-context gate that fails when an admin-only core function is called from a path where the admin API is not loaded. The second runs in CI against each WordPress version in the matrix.

## [1.3.1] - 2026-08-23

### Fixed

- **A currency with no usable exchange rate is no longer used for prices, anywhere.** `DetectionService::validate_code()` asked only whether a currency was enabled. A currency added in the panel sits at a rate of 0 until the first sync, and a fee can cancel a rate out afterwards, so a currency nothing could be priced in reached every money surface — and they did not agree on what to do with it. `PriceFilter` applied a per-product fixed price while `FormatFilter` fell back to the base symbol and code, so a visitor read a foreign amount wearing the base currency's identity. `woocommerce_product_get_price` feeds the cart and checkout totals, so that figure was not display-only. The check now lives in `validate_code()`, which every detection path already runs through (request override, cookie, URL parameter, geolocation) — and it makes true a rule `ConvertController` already documented but nothing implemented.

- **The WooCommerce REST API stopped honouring a fixed price for that same currency.** `RestApiFilter::resolve_requested_currency()` kept its own copy of the "is this currency acceptable" rule, so the fix above did not reach it. `?currency=` with an unsynced currency answered with the shop owner's hand-set price while the rest of the response stayed in the base currency; feeds, stock syncs and marketplace integrations consume that endpoint.

- **An order placed in the shop's own currency records an exchange rate of 1, not 0.** `CartFilter::save_order_meta()` is hooked unconditionally, and the base currency is not a row in the currency list, so `Converter::get_rate()` answered 0.0 for it — every base-currency order carried `_mhmcs_exchange_rate = 0`. That field is load-bearing: `Converter::revert()` exists but is deliberately unused because the meta is the record of the rate at purchase time. Orders already in the database keep the value they were saved with; nothing rewrites them.

- **A write that never landed is no longer announced as a success, on any of the six paths that did it.** `CurrencyStore::save()` has always returned a bool and the callers discarded it. The first pass fixed the two the audit report named — `save_currencies()` and `sync_rates()` — which is exactly the mistake KANUN 0 describes: a reported defect is a sample, not an inventory. The independent pre-ZIP audit then found three more still standing, including the busiest one. The full set: the currency save, `save_settings()`, and all three sync paths (REST button, the hourly cron in `Plugin::run_scheduled_rate_sync()`, and `wp mhm-cs rates sync`), plus `LegacyOptionMigrator::run()`, which deleted the legacy rows and stamped itself done whether or not the copy had been written.

  Two structural changes keep the class closed rather than asking six call sites to remember. `RateProvider::commit_sync()` now owns the ordering — it stores the rates and only then stamps the sync, so a caller cannot reach the timestamp without going through the save. `Core\OptionWriter::write()` owns the "did it land" question, because `update_option()` returns false both for a failed write and for a value that already equalled the stored one; reading that flag directly turns every unchanged save into an error. Three source-derived gates (`PersistenceResultTest`) now fail the build if a new call site discards a store result, stamps a sync it does not own, or carries a migration payload with an unchecked write.

- **Upgrading from a version before 0.3.0 could lose the currency configuration.** `LegacyOptionMigrator::run()` copied the old options to their current names, then deleted the originals and recorded the migration as complete — without checking that the copy had been written. On an upgrade where that write failed there was nothing left and nothing would ever try again. It now returns before deleting anything, leaving the legacy rows in place for the next request.

- **A per-product fixed price could be stored in a form that reads back as zero.** Measured: `is_numeric('1e309')` is true, `floatval()` gives `INF`, `(string) INF` is the literal `"INF"`, and `(float) "INF"` is `0.0` — so the product was offered for nothing in that currency, ahead of any exchange rate, with every gate green because zero is a valid float. Negative fixed prices were accepted too and reached `woocommerce_product_get_price` as negative line totals. The product form and the variation rows held two copies of the same loop; both now go through one `ProductPricing::sanitize_fixed_price_map()`, which keeps the comma decimal separator European shops type.

- **The rate, fee and rounding fields are validated before they are stored.** They were cast with `(float)` without asking whether the value was a number, finite, or meaningful. `json_decode('{"value":1e309}')` yields `INF`, `wp_json_encode()` refuses to encode it, and the whole save then failed — one unusable field discarded every other currency submitted with it. Non-numeric, non-finite and (for a rate or a rounding step) negative values are now corrected and reported to the panel by name, which is the contract this endpoint already kept for the decimal count. A negative percentage fee is left alone: it is a margin a shop owner may mean.

## [1.3.0] - 2026-08-23

### Added

- **The settings screen was rebuilt around one dense currency table.** Each row carries its own rate, fee and rounding controls and, beneath them, the price a customer would actually see in that currency. That preview is computed on the server by the store's own price formatter rather than estimated in the browser, so it reflects the same rounding, fee and format rules the storefront will apply — including edits you have not saved yet.

- **A number format editor for each currency: symbol, symbol position, decimals, decimal separator and thousand separator.** WooCommerce keeps exactly one of each for the whole shop (`woocommerce_currency_pos`, `price_decimal_sep`, `price_thousand_sep`, `price_num_decimals`) because it assumes a shop has one currency. This plugin displays several, and the per-currency values were already being stored and already differed from the store's — there was simply no field to edit them with. The gap had a concrete cost: a currency added while another multi-currency plugin was filtering `get_woocommerce_currency_symbol()` could be saved carrying the wrong symbol, and nothing in the panel could correct it.

- **A rate freshness indicator**, on each currency row and on the Advanced tab, reading from a single recorded sync timestamp. Where no record exists it renders one state, `NO_RECORD`, whose text is "No sync recorded yet" — it does not claim a sync never ran. That distinction is the point: "no record" is what an existing shop sees the first time it upgrades, and asserting "never synchronised" there would have told thousands of working installs their rates were missing.

- **An option to delete all of the plugin's data when the plugin is removed, off by default.** Left off, `uninstall.php` keeps your settings and the currency and exchange rate recorded on each order. Those per-order records are the only basis for multi-currency sales history and cannot be reconstructed once gone, so the destructive choice is the one you have to make deliberately. The setting is read at `uninstall.php:48`, and the regression test asserts both directions: that order meta survives when the switch is off, and is removed when it is on. A one-directional test would have passed on a build that never deleted anything.

- The "How to use" tab now documents the navigation menu placement, with the visibility rule stated accurately: Appearance → Menus appears when the active theme supports menus **or widgets**, which most block themes do not — not "classic themes only", which is what an earlier draft claimed and what WordPress core's own condition disproves. It also records that the menu item always renders at the small size regardless of the size chosen on Display Options.

- Turkish translations for every string above, including the plural forms used by the freshness sentences.

### Fixed
- **A rate below 1 could not be typed into the panel.** Typing `0.0211` left `211` in the field, and `0.05` left `5`. Four of the panel's five numeric controls were rendered as `value={ stored || '' }`: the first character of any such number makes the stored value 0, `0 || ''` is the empty string, and react-dom then overwrites the field with it — the leading zero disappears and the digits after the decimal point build a whole number instead. It failed silently, because 211 in a rate box looks like a plausible number. A shop whose base currency is weaker than the currencies it sells in — any TRY-based shop, where the dollar rate is 0.0211 — has no rate above 1, so the panel's central field could not accept a single realistic value. The rate, fee, rounding amount and rounding subtract fields carried it, in 1.2.0 as well; the decimals field, added in this release, already used the correct form. The format editor's three text fields were never affected — a typed "0" is a truthy string, so `|| ''` kept it — and are routed through the same contract only so that the panel has one rule rather than two. All of them now read through one contract (`admin-app/src/utils/numeric-field.js`) that distinguishes a real 0 from an absent value, and that treats the empty reading a half-typed number gives (`0.` reports as empty, per the HTML value sanitization algorithm) as "still typing" rather than as zero. `tests/js/numeric-field.test.js` pins it by driving react-dom itself, and keeps the old contract as a negative control: if the harness ever stops reproducing 211, the gate has gone blind. Found by testing the release build on a real shop rather than a clean one.

- **A variable product's advertised price range could be served from an old exchange rate.** WooCommerce caches a variable product's range in the `wc_var_prices_{id}` transient under a hash of components, for up to 30 days. This plugin contributed only the currency code to that hash, and nothing here bumps WooCommerce's product transient version when a rate changes — not the hourly sync, not the panel's Save. So a range computed at one rate kept matching the key every later read produced. Measured on a dev shop: with TRY at an effective 49.0008 a simple product priced correctly while the variable product's range was still coming from a rate of 35.2, so a customer would read "703,99 – 1.055,99 ₺", pick the $30 variation and be charged 1.469,99 ₺ — 39% above the ceiling they were shown. The hash now carries the effective rate and the rounding rules the amounts actually depend on, so a changed rate simply produces a different bucket; fingerprinting rather than invalidating, because invalidation would have to hook every writer and would rot the moment one was missed. `VariablePriceCacheKeyTest` pins it and was confirmed to fail without the fingerprint. Found by the pre-release audit, in the one place a review of the diff cannot look: a line that did not change.


- **The switcher preview on Display Options showed a different list from the one visitors get.** It omitted the base currency, which the real switcher always places first, and it had no branch for the "show currency symbol" toggle at all, so flipping that switch changed nothing on screen. Both are fixed, and the tab now shows how many of the five allowed currencies are selected.

- **The product price list's five-currency limit was enforced only in the browser.** `DisplayOptions.jsx` truncated the selection client-side; a sixth currency sent straight to the REST API was stored and then silently dropped at render time. `RestAPI` now applies `PRODUCT_WIDGET_MAX_CURRENCIES` server-side and returns a notice saying it did, and `WidgetCapParityTest` pins the client and server constants together so they cannot drift apart again.

- **The currency picker's popover did not close on Escape, and closing it did not return focus to the trigger.** Both are keyboard-trap symptoms: a keyboard user who opened the picker had no way back out without tabbing through it. Fixed, with the behaviour pinned by a test that was confirmed to fail against a version where the guard is replaced by a comment containing the same text — a shape this repository has shipped once before.

- **Values typed into the new format fields are corrected rather than silently accepted, and every correction is now named on screen.** A separator longer than one character, a decimal count outside 0–4, identical thousand and decimal separators, and a missing decimal separator while decimals are shown are each clamped to something valid; the save response lists what changed. Clamping without saying so would have looked like the panel ignoring your input.

- The `/rates/preview` REST endpoint existed, was registered and was exported from the admin app's API module, but no component called it. It is what feeds the per-row preview now.

### Security

- **`GET /settings` returned a stored credential to non-administrators.** `RestAPI::LEGACY_SETTING_KEYS` names the keys whose controls were removed in an earlier release; `provider_api_key` among them is user-supplied credential material, which is why `save_settings()` strips the list and `uninstall.php` strips it again. The read path did not. That ordering is backwards: writing is what scrubs the option, so precisely the installs that never pressed Save after the provider control was retired are the ones still holding the key — and `GET /wp-json/mhmcs/v1/settings` returned it verbatim to any user with `manage_woocommerce`, a capability `shop_manager` has. A shop manager is not an administrator and has no other route to read an option, so this was a secret crossing a privilege boundary. `get_settings()` now filters the same list, and `RestAPITest::test_get_settings_does_not_return_legacy_secrets` pins it — confirmed to fail when the filter is removed.

- Six REST error messages were bare English literals. The admin app renders `error.message` from the server in preference to its own translated fallback, so a Turkish shop was shown English on every failed save, sync or preview. All six now pass through `__()` and are translated.

- `uninstall.php`'s HPOS table probe used `SHOW TABLES LIKE %s` on a value containing the table prefix. `_` is a single-character wildcard in LIKE, so the pattern could match a different table; the `===` check downstream turned that into a false negative rather than a false positive, silently leaving order meta behind in the one branch whose promise is that everything is gone. The value is now passed through `esc_like()`.

- `FormatFilter::price_format_for_position()` and `apply_shop_format()` removed or overrode WooCommerce filters and restored them on the next line, with nothing between them and a throw. `apply_shop_format()` is the storefront path and it *removes* the plugin's four format filters before reading the shop's own values — a throw from any third-party hook left them removed for the rest of the request, so every later price on the page would have rendered in the shop's format instead of the currency's. Both restorations are now in `finally`. This also makes `PreviewRenderer`'s docblock claim that "nothing here outlives the call" true, which it was not.

### Changed

- **The REST API now bounds the size of a currency payload.** `POST` to the settings and preview routes previously accepted a list of any length; both now refuse more than `MAX_CURRENCY_ROWS` rows with a 400. The limit is 500 against the 163 currency codes WooCommerce offers in total, so it cannot be reached from the panel and only fires on a request that did not come from it. The readme's "how many currencies can I add" answer now states that guard instead of promising no limit at all — the earlier wording predates this release's cap, and an audit of the release text caught the contradiction.

- The settings screen's width cap is 1200px rather than 900px, and the currency table's stacked layout takes over below that width instead of at 782px. The seven-column row has a real minimum of 960px; between 782px and that minimum the table was being rendered in its desktop form and quietly clipped by the grid's `overflow: hidden`, taking the delete button with it. Below 1200px every cell now prints its own column label and stacks into one card per currency.

## [1.2.0] - 2026-07-30

### Added

- **A fourth admin tab, "How to use", documenting every way the plugin can be placed on a site.** The plugin shipped five placement surfaces — the `[mhm_currency_switcher]` and `[mhm_currency_prices]` shortcodes, the "Currency Switcher" and "Currency Prices" Elementor widgets, and a nav menu item under Appearance → Menus — and named none of them anywhere in the admin. A shop owner who installed the plugin, added currencies and saw nothing appear on the storefront had no way to find out what to do next; the switcher only shows up once it is deliberately placed. The tab opens with a quick start, then covers each surface, with a table of every attribute the price-list shortcode reads and what it does. Code samples are copyable, and the nav menu section says plainly that the Menus screen only exists on classic themes.
- The tab's accuracy is enforced by a gate rather than by review. `HelpTabAccuracyTest` checks the claim in both directions: every shortcode and attribute the tab shows is really registered and really read, and every registered shortcode, Elementor widget and price-list attribute is really documented.
- That gate was then hardened, because an independent pre-release audit found three ways round it and the first draft of this entry claimed more than it delivered. It parsed the sample list into a map keyed by shortcode tag, which discards order — but the tab reads the list *by index*, so swapping its two entries labelled the price-list shortcode as the switcher and left every assertion green. Its "this shortcode really reads that attribute" check accepted any `'name' =>` array key anywhere in the registering file, so invented switcher attributes named `symbol`, `code` or `flag_url` would have passed on the strength of unrelated internal arrays. And the attribute table's description map was invisible to it, so an attribute added without a description rendered a silently empty cell. All three are now asserted, and each assertion was confirmed to fail against a deliberately broken copy of the tab rather than merely observed to pass.
- The tab states that no block is provided yet and to use the core Shortcode block, rather than leaving a block-theme user to discover that the Menus screen is missing.

### Fixed

- **The nav menu switcher printed its marker class twice.** `NavMenu::replace_menu_item()` appended `mhm-cs-menu-item` unconditionally, but the metabox already saves it as the item's own `menu-item-classes` value, so on a normally-added item the class was present before the filter ran — measured on a live site as `class="mhm-cs-menu-item menu-item … mhm-cs-menu-item menu-item-11342"`. Harmless in the browser, but wrong. The append is now guarded. `NavMenu` had no tests at all; it has six now.

- **Five strings in the currency picker were written in Turkish in the source, so every other language — including English — showed Turkish.** The placeholder, search field, the "Popular" and "All" group headings and the empty-result message were passed to `__()` as Turkish literals, which makes Turkish the untranslatable default: the Turkish catalogue then "translated" each one to itself, so the defect was invisible in the only locale anyone was testing. The sources are now English and the Turkish wording moved into the Turkish catalogue where it belongs, unchanged. Present since these controls were added, and found by auditing the catalogue for non-English source strings rather than by reading the screen.

- The copy button's fallback — used where the browser exposes no clipboard API, which on a plain-HTTP install is every time — announced "Press Ctrl+C to copy". That keystroke does not copy on macOS, and a screen-reader user is exactly who that message is for. It now points at the browser's own copy shortcut without naming a key.

### Changed

- CI now rebuilds the admin bundle and fails if the committed `admin-app/build` does not match its source. The ZIP ships the bundle and never the sources, yet every gate that inspects the admin app — the help tab's accuracy test, ESLint — reads the *source*. A bundle left un-rebuilt would therefore pass every check while the ZIP carried stale UI and stale documentation, which would quietly defeat the point of the accuracy gate.

## [1.1.3] - 2026-07-29

### Fixed

- **Upgrading from a version older than 0.3.0 silently reset the plugin's settings, and could lose a shop's entire currency configuration.** The 0.3.0 prefix rename (`mhm_currency_switcher_*` → `mhmcs_*`) shipped without a migration, on the recorded assumption that only one installation existed. Two consequences followed. The current option names are seeded by the activation hook alone, and that hook does not fire on an in-place update, so a site crossing the rename ends up with no settings row at all — measured on a real 0.2.0 install, where geolocation detection went from on to off with nothing reported anywhere. And because `CurrencyStore::save()` is byte-identical either side of the rename, a shop that had configured currencies was holding them in exactly the shape the current reader expects: the data was never incompatible, only the key was, and it was being left behind. A one-time migration now carries `auto_detect`, `rate_update_interval` and the product-widget settings onto the current names, carries a configured currency payload across unchanged, deletes the old rows, and unschedules the pre-rename rate-update event so an upgraded site is not left running an orphan alongside the live one.
- The pre-0.3.0 activation default — a flat list of four currency codes — is deliberately **not** carried. `CurrencyStore::load()` has never been able to read that shape, which was confirmed by loading it on a running 0.2.0 install: the store reported an empty currency set while that row sat in the table. Those four currencies were never live, so carrying them would switch on currencies the shop has never displayed rather than restore anything lost.

- **The Advanced tab showed "Daily" for the rate-update interval on sites that had never chosen one, while nothing was scheduled.** The panel fell back to `daily` when the setting was absent; `Plugin.php` reads the same absent setting as `manual` and clears the cron. Since the activation defaults never seeded this key, every install that had not touched the control displayed an update schedule the server was not running — measured on a real site: the panel said daily and `wp cron event list` had no `mhmcs_update_rates` event at all. The panel now falls back to `manual`, matching what the server does. Found in the browser, not by a gate: the automated checks confirm the panel renders without errors, which is not the same as confirming its controls describe what the server does. The whole class of settings defaults was swept across both layers and this was its only disagreeing member; a test now pins the two together.

- **The multi-currency price display printed prices for currencies the shop had never configured, using the base amount.** `resolve_currencies()` accepted any three-letter code that was not the base without asking whether the currency existed. Each piece downstream is defensible alone — `Converter::convert()` deliberately returns the price untouched rather than invent a rate it does not have, and `format_price()` falls back to `CODE 1,234.56` when there is no format data — but combined they render the base amount wearing a foreign code and a foreign flag. Measured on a live TRY shop with nothing configured: a 1000 TRY product rendered `USD 1,000.00 | EUR 1,000.00 | GBP 1,000.00`, and the Elementor widget ships `USD,EUR,GBP` as its control default, so dropping that widget on a page was enough to produce it. Unconfigured codes are now dropped, from the shortcode attribute and from the saved widget list alike — a currency removed from the configuration used to linger in the latter.

- **A currency added through the settings panel could be stored with the wrong symbol, permanently.** The panel sends an empty format for a new currency and the server filled in the symbol with `get_woocommerce_currency_symbol( $code )` — a display helper that runs the `woocommerce_currency_symbol` filter. That filter exists so a currency plugin can answer with the currency the visitor is looking at, and this plugin hooks it too. On a shop running a second currency plugin the helper answers with the active currency for every code: measured on a live Turkish Lira shop, it returned the Lira sign for USD, EUR, GBP and JPY alike, so adding USD stored a USD currency that prints Lira signs on the storefront. The symbol now comes from WooCommerce's static symbol table, which no plugin rewrites per active currency, and is decoded from its HTML entity once at that point. The damage was not self-correcting: the format is seeded when the currency is added and the panel has no symbol field, so a shop owner could not fix it without editing the database.

### Added

- `readme.txt` documents the two shortcodes and their attributes. It advertised "currency switcher via shortcode" as a feature without ever naming the shortcode, so the file that ships to users described a feature they could not use.

### Changed

- The fresh-install settings defaults moved to `LegacyOptionMigrator::default_settings()`, so activation and the upgrade path seed from one definition instead of two hand-written copies. Two copies drifting apart is what produced the unreadable currency row in the first place.

## [1.1.2] - 2026-07-29

### Fixed

- **The settings screen never loaded on WordPress 6.0 to 6.5, and the plugin claimed to support them.** The admin bundle declares `react-jsx-runtime` as a script dependency — `@wordpress/scripts` emits it automatically — but WordPress core only registers that handle from 6.6. An unregistered dependency makes `wp_enqueue_script` drop the script without a word, so on 6.0–6.5 the settings page has been an empty container in **every release to date** — the dependency is present in the built asset of every tag back to 0.3.0, and each of those releases advertised `Requires at least: 6.0`. The floor is now **6.6**, which is the oldest version the plugin has actually worked on. The integration matrix moved with it: its lowest pair was testing 6.0, a version we no longer claim, and nothing tested the version we do.
- **Every control in the currency table was unnamed for assistive technology.** Only the currency picker's missing label was fixed first; sweeping the class found seven more — the enable toggle, both rate controls, both fee controls and both rounding controls — each announced as a bare "combo box" or "edit" with no indication of what it changed or which currency it belonged to. All of them now carry a per-row name ("Rate type for EUR", "Enable TRY"), hidden from sight so the table looks the same.
- **The currency picker was announced to screen readers as an unlabelled button.** Its visible "Currency" label was never associated with the control it labels. The label is now tied to the trigger, and the trigger reports whether its list is open.

### Changed

- **Cart & Checkout Blocks compatibility is now declared.** The plugin has always worked with the block cart and checkout — they read their amounts from the Store API, which `ConversionContext` treats as a money context and converts on the server — but WooCommerce had no way to know that, so it warned shop owners about the plugin on those screens. Verified end to end before declaring: every amount on both block pages converts, and subtotal plus fees plus shipping plus tax equals the displayed total.
- `npm run lint:js` is now part of CI. It existed as a script that nothing ran, and had rotted to eleven errors — one of which was an accessibility defect. Note that the linter sees raw `<label>` elements only; it cannot read the props of `@wordpress/components` controls, which is why the seven unnamed controls above stayed invisible to it.

## [1.1.1] - 2026-07-28

### Fixed

- **The settings screen emitted a WordPress deprecation warning on every load.** `SelectControl` and `TextControl` still used the 36px default size, which is deprecated since WordPress 6.8 and removed in 7.1. All nine call sites now pass `__next40pxDefaultSize`, so the panel is already on the size that becomes the default.
- **`Plugin URI` pointed at `wpalemi.com/plugins/mhm-currency-switcher`, which returns 404.** It now points at the page that exists.

### Changed

- `Requires Plugins: woocommerce` is declared in the plugin header and `readme.txt`. The plugin has always been WooCommerce-only — guarded by `class_exists( 'WooCommerce' )` — but WordPress 6.5+ can now enforce that at activation instead of letting the plugin activate into a no-op.
- **`WC requires at least` 7.0 → 7.4 and `WC tested up to` 9.0 → 10.9.** Neither number described what is tested: the lowest pair in the CI matrix installs WooCommerce 7.4.0, and the highest installs whatever is current. Both readmes carried the same stale claim and were corrected with them.
- `bin/install-wp-tests.sh` now reads the WooCommerce version back out of the installed plugin and prints it. `WC_VERSION=latest` downloads a moving target, so the label the script used to print proved nothing about what actually ran — and "tested up to" is only allowed to claim what that line shows.
- **`WC_VERSION=latest` was installing WooCommerce trunk, not the latest release.** The new version line above exposed it on its first CI run: the job reported `WC latest -> 11.0.0` while the released version was 10.9.4, and `woocommerce.11.0.0.zip` did not exist — `downloads.wordpress.org/plugin/woocommerce.zip` serves trunk, which WooCommerce bumps to the next version during development (it was `11.0.0-rc.1` an hour later). So the top pair of the matrix tested an unreleased build and no pair covered what shops actually run. It now fetches `woocommerce.latest-stable.zip`.

## [1.1.0] - 2026-07-28

### Added

- **Cache compatibility mode (on by default).** Anonymous shop, archive and product renders stay in the base currency and are wrapped in `<span class="mhmcs-price" data-mhmcs-product="ID">` markers; `assets/js/price-converter.js` converts them through the new `POST mhmcs/v1/convert` endpoint. A page cache can therefore serve one HTML document to every visitor. Cart, checkout, order totals, order emails and the WooCommerce REST API remain server-side, so the amount charged cannot be altered from the browser.
- **`ConversionContext`** (`src/Core/ConversionContext.php`) — one decision, asked by every price, format, coupon, shipping, fee and variation-hash surface, with a one-way memoisation latch. Previously each surface decided for itself.
- **`POST mhmcs/v1/convert`** — public, read-only, `Cache-Control: no-store`, 50 IDs per request, rate limited to 120 requests a minute per address (`mhmcs_convert_rate_limit`).
- **Two admin diagnostics** (`src/Core/CacheCompatDiagnostic.php`): cache compatibility silently defeated by a theme that defines WooCommerce's cart constant site-wide, and a mini-cart left in the base currency because `wc-cart-fragments` is not loaded. Both clear themselves when the cause goes.
- Switcher no longer reloads the page in cache mode: it sets the cookie, converts in place, drops WooCommerce's cached fragments and asks for fresh ones.
- Front-end JavaScript test suite (Jest + jsdom) and a real WordPress+WooCommerce integration suite running three WP×WC pairs in CI.

### Fixed

- **Prices were converted on admin screens and in admin AJAX.** The order editor reads product prices through the same filter it writes with, so "add product" on the order screen could store a converted price as the line item — data, not display.
- **`wc/v3` REST reads depended on the caller's cookies.** They are now pinned to the base currency unless the request asks for a currency, and a cookie plus `?currency=` no longer double-converts.
- **Scheduled tasks and WP-CLI converted prices**, because `WC_Geolocation` resolved the server's own IP to a country.
- **Cart totals were not recalculated when the visitor changed currency**, so after a switch the mini-cart showed the previous currency's amount under the new currency's symbol.
- **A percentage fee per currency never applied.** The admin screen wrote `percent` and the sanitiser expected `percentage`, so the fee was dropped and the effective rate was wrong.
- **A currency with a zero exchange rate failed open**, showing base amounts as though they were converted.
- **Rounding applied only to product prices**; it now covers shipping, fees and coupon discounts. The coupon *threshold* deliberately stays unrounded.
- **Shipping tax was not converted** with the shipping cost, so customers saw base-currency tax on a converted shipping line.
- **Block themes overwrote converted prices** ~700ms after load, when `wc-block-components-product-price` re-rendered from the page's embedded data.
- Manual exchange rates were overwritten by a rate sync; `RateProvider::apply_rates()` is now the single writer.
- Order-email currency context was set up and torn down on the same action.

### Changed

- `fee.type` now defaults to `none` (the reader and the three writers disagreed).
- Variable products are forced onto WooCommerce's AJAX variation path in cache mode, so `data-product_variations` is `false`.
- `readme.txt` gained a "Known limits" section documenting the accepted trade-offs of cache mode; `README.md` carries the summary.

### Removed

- Dead compatibility stub `MhmRentiva` and `CompatibleInterface`.

## [1.0.0] - 2026-07-23

### Changed

- **First public release as a single free plugin.** The licensing layer (`src/License/`, 7 files), the currency quota, the `ProGate` React UI and the License tab were removed. Everything the plugin actually implements is unconditionally available: unlimited currencies, scheduled exchange-rate updates, geolocation-based detection, per-product fixed prices and the WooCommerce REST API currency filter. Two of the gates guarded features that were never built — per-currency payment-gateway restrictions and multilingual currency names — and their dead settings are purged on upgrade rather than announced.
- All identifiers renamed to the single-token prefix `mhmcs_` / `MHMCS_`. Settings from earlier development builds are not carried over.
- Licensed under GPLv2 or later.

### Added

- `uninstall.php`, removing every option, transient, post meta and scheduled event the plugin creates, including pre-1.0.0 names.
- `== External services ==` documentation for ExchangeRate-API and the jsDelivr-served Fawaz Ahmed currency API.

## [0.7.1] - 2026-04-27

### Fixed

- **CRITICAL: `daily_verification()` failed open on server errors.** When the licence server was unreachable, returned a 404 (`rest_no_route`), or a transport error (cURL timeout, SSL failure) occurred, `daily_verification()` returned silently without touching the cached option. A `status='active'` row from a previously-successful activation stayed valid forever. Real-world reproduction: `maxhandmade.com` server decommissioned; plugin migrated to `wpalemi.com`; old key `U9SP****S4N7` unknown on the new server; daily cron returned `_error`; plugin held Pro state indefinitely even after the switch. Fix mirrors Rentiva `LicenseManager` (validate() lines 354-387): on `_error`, immediately write `status='inactive'` + clear `activation_id` + clear `feature_token` + update `last_check`. Transient transport failures recover on the next 6-hourly cron run; persistent errors (404, licence_not_found) drop the plugin to Lite within one validation cycle.
- **`daily_verification()` return type changed from `void` to `array`.** Returns `{ok: bool, status: string, message: string}`. Existing cron callers ignore the return value — backward-compatible.
- **Re-validate Now notice was always-success regardless of outcome.** The `Settings.php` re-validate handler printed a success notice unconditionally. Now the handler captures the `daily_verification()` result, carries `revalidate_ok=0|1` and `revalidate_status` in the redirect query arg, and the notice block branches accordingly: success (green) when `ok=true`; warning (amber) with "check your licence key on the License tab" when `ok=false`.

### Tests

- 4 new tests in `LicenseManagerDailyVerificationTest`: server 404 fail-closed, transport error fail-closed, active-state regression, inactive-state regression.
- 158 → 162 PHPUnit, 0 PHPCS errors on touched files, PHPStan level-6 0 errors on touched files.
- 6 new i18n strings translated to Turkish (fuzzy count = 0 after msgmerge).

## [0.6.5] - 2026-04-26

### Added

- **Re-validate Now button moved into the License tab.** v0.6.2 placed the manual re-validate button in a server-rendered toolbar above the React mount point — that meant it was visible on every CS admin tab (Manage Currencies, Display Options, Checkout Options, Advanced, License) and rendered above the plugin title heading, which was the wrong visual placement. The button now lives inside the React `License.jsx` component, next to "Deactivate License", so it only appears on the License tab when a licence is active. The PHP-side `?mhm_cs_revalidate=1` handler is unchanged — `Settings.php` now exposes a pre-built nonce-signed URL via the localized `mhmCsAdmin.revalidateUrl` and the React click handler navigates with `window.location.href`, reusing the existing redirect flow.
- **Re-added the React admin-app source.** The `admin-app/src/` directory and `package.json` were removed from this repo on commit `911734d` (2026-04-06) under "Remove internal development files". That broke the source-of-truth invariant — any future React change required a manual `git show 1e6649c:...` recovery to land. Source-of-truth is back, the existing asymmetric-crypto licence enforcement is what protects the commercial model, not source secrecy.

### Fixed

- **License-key placeholder corrected.** The activation form's `placeholder` was `"MHM-XXXX-XXXX-XXXX-XXXX"` — but the licences actually issued by `mhm-license-server` follow the `XXXX-XXXX-XXXX-XXXX` format (no `MHM-` prefix; e.g. `QMLZ-TQZP-2JYH-2AZ3`, `L6TL-K639-ZMWQ-QEU8`). Customers were typing the prefix and hitting validation errors, or staring at the placeholder wondering whether the prefix was required. The placeholder now reflects the real format.

### Notes

- **LITE / PRO badge in the plugin title.** This release does NOT touch the existing `App.jsx` `! isPro && <Lite>` / `isPro && <Pro>` conditional. The badge is driven by `Mode::is_pro()` (server-side), which returns `true` whenever `wp_options.mhm_cs_license_data.status === 'active'`. If an admin sees "LITE" while the License tab reports "Active + PRO", the cause is almost always a stale build/index.js cache or a plugin-upgrade timing race — a hard reload (Ctrl+Shift+R) clears it. v0.6.5 ships a fresh asset hash so this should not recur on first load after upgrade.

### Tests

148 / 148 PHPUnit on PHP 7.4 AND PHP 8.2. PHPCS clean. PHPStan clean (with --memory-limit=2G).

## [0.6.4] - 2026-04-26

### Fixed

- **Default `API_BASE` pointed at the retired licence host.** `LicenseManager::API_BASE` was `https://maxhandmade.com/wp-json/mhm-license/v1`, a leftover from the v0.4.x WC-fulfilment architecture before the licence server moved to wpalemi.com. The old host still served a partial endpoint set, so `/licenses/validate` returned a plausible-looking response and the daily-verification cron never complained, but `POST /licenses/activate` returned the WP-core 404 "no route matched" page (translated to Turkish on a `tr_TR` locale, which made it look like a plugin string). A customer trying to enter a real Currency Switcher key hit that dead end. The constant now defaults to `https://wpalemi.com/wp-json/mhm-license/v1`. Override hierarchy (`MHM_CS_LICENSE_API_BASE` constant → env var → default) is unchanged for installs that already point at a self-hosted server.
- **Self-heal trigger missed the most common corrupt-row shape.** v0.6.3 keyed self-heal on `status !== 'active'`, but the v0.6.0–v0.6.2 activate flow's `$result['status'] ?? 'active'` fallback meant rejected rows were saved with `status: 'active'` (since the WP REST API WP_Error body has no `status` field at all). The check now keys on `activation_id` being empty — the server only returns an activation_id on a successful activate, so an empty value on a row that has a license_key is unambiguously a rejected attempt. Belt-and-suspenders: the previous `status !== 'active'` clause is preserved as a secondary trigger for any future code path that records the real server status.

### Why

Discovered when v0.6.3's self-heal silently no-op'd on a real install: the License tab kept showing "Active + PRO" for a key the server had rejected, because the corrupt row's `status` was the default-fallback string `'active'`, not the `'product_mismatch'` we expected. Switching the self-heal key to `activation_id` makes the fix robust against the actual production data shape.

## [0.6.3] - 2026-04-26

### Fixed

- **Critical: cross-product activation accepted as success.** The v0.6.0–v0.6.2 `LicenseManager::request()` decoded the response body but never checked the HTTP status code. When the licence server replied with `WP_Error('product_mismatch', …)` (REST API → HTTP 400 + JSON `code`/`message` body), the client treated the body as a successful payload, so `activate()`'s `success === false` guard didn't fire and the rejected key got written into `license_data` with `status: 'product_mismatch'`. Mode RSA verify still kept Pro features locked (defense in depth held — the embedded public key never validated a token signed for the wrong product), but the License screen showed a confusing "Active + PRO" badge over a "LITE" plugin header. Mirrors the equivalent `if ($code >= 400)` guard mhm-rentiva has had since the asymmetric-crypto rollout.
- **Self-heal of corrupt license rows.** `register()` now wipes any `license_data` row whose `status` field is anything other than `'active'`, repairing installs that already accepted a rejected key under v0.6.0–v0.6.2 before this fix shipped.

### Why

Surfaced when a customer admin entered the same license key into both Rentiva (correct product) and Currency Switcher (wrong product) on the same site. The Currency Switcher License tab reported the key as "Active" while the plugin header still read "LITE" — a contradiction that could only exist if the activate flow stored a row that the gate logic then refused to honour. The HTTP-status-code guard removes the contradiction at the source.

## [0.6.2] - 2026-04-26

### Added

- **"Re-validate Now" button on the admin page:** Renders a server-rendered toolbar above the React mount point so the SPA does not need to know about it (no JS bundle changes). Clicking it deletes the `mhm_cs_license_visit_throttle` transient, calls `LicenseManager::daily_verification()`, and redirects with `?license=revalidated` to surface a "🔄 License re-validated" success notice. Lets a customer admin force an immediate licence-server check when an activation was just revoked or re-issued, without waiting for the 5-minute throttle or 6-hour cron. Mirrors the v4.31.2 control on the Rentiva client so multi-product customers get a consistent UX.

### Why

v0.6.1 reduced the worst-case server-revocation lag to ~5 minutes (page visit) / 6 hours (cron). That is fine for the steady state but irritating when an operator just changed something on the licence-server side and wants to confirm the customer site picked it up. Re-validate Now closes that gap to "click + a few hundred ms".

## [0.6.1] - 2026-04-26

### Changed

- **Immediate license revocation:** A licence deactivated from the licence-server admin now propagates to the customer site within minutes instead of up to 24 hours, in three reinforcing layers:
  - Cron rotated from `daily` to `every6hours`. Existing daily schedules from prior versions are detected at plugin load and rotated automatically (`wp_get_scheduled_event` → `wp_unschedule_event` → `wp_schedule_event` flow); operators do not need to deactivate/reactivate the plugin.
  - `Settings::enqueue_assets()` now fires a force-validate (`LicenseManager::daily_verification()`) when the admin opens the MHM Currency Switcher page. Throttled by a 5-minute transient so reloads on the same page do not hammer the licence server.
  - `LicenseManager::daily_verification()` now drops the cached `feature_token` whenever the server reports any non-active state, so `Mode::feature_granted()` fails closed on the next page load even before the cron fires.

### Why

The v0.6.0 release shipped the asymmetric-crypto verifier but left the
revocation lag at 24 hours, which produced a counter-intuitive failure
mode: an admin removing an activation row from the licence server saw
the customer site still report Pro until the next cron tick. The
combined throttled visit-validate + 6-hour cron + defensive token
clear collapse that window to ~5 minutes for active operators and ~6
hours for headless installs.

### Tests

148 / 148 PHPUnit (+0; runtime behaviour smoke-tested live), 0 new PHPCS errors.

## [0.5.2] - 2026-04-25

### Fixed

- **Reverse-validation UX:** v0.5.1's `VerifyEndpoint::handle_ping()` returned 503 `ping_secret_not_configured` when `MHM_CS_LICENSE_PING_SECRET` wasn't defined, and the license server then rejected activation with `site_unreachable`. That meant every customer site had to ship a matching secret in `wp-config.php` — unworkable for an end-customer product. The handler now falls back to the per-activation `site_hash` (computed the same way `LicenseManager::site_hash()` does — sha256 of `home_url + site_url + WP version + PHP version`, JSON-encoded) when `ClientSecrets::get_ping_secret()` returns empty. Server-side `mhm-license-server v1.9.1+` applies the matching fallback so the HMAC challenge stays verifiable.

### Backward compatibility

- When `MHM_CS_LICENSE_PING_SECRET` is defined the endpoint still uses it, so v0.5.1 deploys with the operator config baked in keep working unchanged.
- Pair with `mhm-license-server v1.9.1+`. Older v1.9.0 servers that already pin `PING_SECRET` work unchanged via the legacy path.

### Test coverage

`VerifyEndpointTest::test_returns_error_when_ping_secret_not_configured` was replaced with `test_falls_back_to_site_hash_when_ping_secret_unset`, asserting both the 200 status and that the `challenge_response` equals `HMAC(challenge, expected_site_hash)`. Total suite: 137 tests, 266 assertions.

## [0.5.1] - 2026-04-24

### Fixed
- `LicenseManager::is_staging()` called `str_ends_with()` which requires PHP 8.0+, but the plugin advertises `"php": ">=7.4"` in composer.json. The path was never exercised by pre-v0.5.0 tests; v0.5.0's `LicenseManagerHardeningTest` triggers `activate()`/`daily_verification()` which flow through `is_staging()`, turning a latent compatibility bug into hard CI failures on the PHP 7.4 matrix. Replaced the call with a `substr_compare()` check.
- `OrderFilterTest::test_get_order_currency_returns_code` has been failing on every CI run since v0.4.1 because the anonymous order stub did not extend `\WC_Order`, so the `instanceof` guard in `OrderFilter::get_order_currency()` returned null. Added a minimal `WC_Order` stub to `tests/bootstrap.php`; the test stub now extends it and the check passes.

## [0.5.0] - 2026-04-24

### Added
- License security hardening (Phase C of the v4.30.0 cross-plugin rollout):
  - `src/License/ClientSecrets.php` — resolver for three new shared secrets (`MHM_CS_LICENSE_RESPONSE_HMAC_SECRET`, `MHM_CS_LICENSE_FEATURE_TOKEN_KEY`, `MHM_CS_LICENSE_PING_SECRET`), constants first with `getenv()` fallback.
  - `src/License/ResponseVerifier.php` — HMAC-SHA256 verification of activate/validate responses; mirrors the server's recursive-ksort canonicalization.
  - `src/License/FeatureTokenVerifier.php` — verifier for `{base64}.{hmac}` feature tokens with expiry + per-feature `has_feature()` lookup.
  - `src/License/VerifyEndpoint.php` — public REST route `/wp-json/mhm-currency-switcher-verify/v1/ping` that answers the server's `X-MHM-Challenge` reverse-validation header.

### Changed
- `LicenseManager::activate()` now forwards `client_version = MHM_CS_VERSION` so the server can gate reverse validation on per-product floors.
- `LicenseManager::request()` rejects any response whose `signature` field fails HMAC verification (legacy responses without the field remain accepted during the rollout).
- `LicenseManager::activate()` and `daily_verification()` persist the server-issued `feature_token` alongside the existing license fields.
- `Mode::can_use_*()` now gates each Pro feature on a server-signed feature token (`fixed_pricing`, `geolocation`, `payment_restrictions`, `auto_rate_update`, `multilingual`, `rest_api_filter`). A `return true;` patch on `LicenseManager::is_active()` no longer unlocks features. When `MHM_CS_LICENSE_FEATURE_TOKEN_KEY` is unset, gates fall back to the v0.4.x `is_pro()` behaviour so existing installs keep working.
- `Plugin.php` registers `VerifyEndpoint` during bootstrap so the reverse-validation route is always available.

### Security
- Defends against source-edit attacks previously demonstrated in the v4.27.5 / license-server v1.8.0 era, where a client-only `product_slug` binding could be bypassed by editing the plugin source. The new server-issued feature token shifts authorization off the client binary.

## [0.4.0] - 2026-04-06

### Added
- GitHub Actions CI pipeline — PHPCS, PHPStan, and PHPUnit across PHP 7.4/8.1/8.2/8.3 and WP 6.0/6.4/latest

### Fixed
- PHPCS violations — nonce verification for variation prices, input sanitization, array formatting
- PHPStan level 6 errors — Elementor/CLI exclusions, WP/WC dynamic property ignores
- GBP currency symbol incorrectly showing `€` instead of `£` when added from format defaults

### Changed
- Removed internal development files from public repository (plans, React source, Node config)

## [0.3.0] - 2026-04-03

### Added
- Navigation menu integration — add currency switcher to any WordPress nav menu via Appearance > Menus
- Geolocation-based currency detection — CloudFlare + WooCommerce MaxMind cascade (Pro)
- Automatic exchange rate updates via WordPress cron scheduling (Pro)
- Per-product fixed pricing support with WC Product Data tab and variation support (Pro)
- Built-in currency symbol map (50+ currencies) to bypass third-party plugin filter conflicts
- High-quality SVG flag icons for 283 countries (upgraded from 20x15 to 640x480 viewBox)
- Admin page guard — format filters skip WooCommerce admin settings to prevent symbol corruption
- License `expires_at` normalization to ISO 8601 format
- License tab: detailed info card with masked key, plan, expiry, activation date, and refresh button

### Fixed
- Dropdown forced open on page load by theme CSS (`display: flex` override) — added `!important` guards
- Dropdown appearing beside button instead of below in nav menu context
- Header area growing when dropdown opens — forced `position: absolute` on dropdown
- TRY and other currency symbols showing as "$" due to YayCurrency's `woocommerce_currency_symbol` hook hijacking all symbols to base currency
- WooCommerce admin settings showing "$" for all currency symbols when format filters ran on admin pages
- Currency symbol in switcher now reads from store format data with static symbol map fallback

### Changed
- Flag icon set expanded from 159 (22 currencies) to 283 countries with high-quality 640x480 SVG files
- Switcher CSS uses `!important` overrides for theme compatibility (nav-menu rules, flex layouts)

## [0.2.0] - 2026-04-02

### Added
- Turkish (tr_TR) translation files — full admin panel and frontend coverage
- CHANGELOG.md and README.md documentation
- `.l10n.php` translation file for WordPress 6.5+ performance optimization
- JSON translation file for React admin panel

### Fixed
- Pro license bypass: `enforce_limit()` now only applies for Lite users — Pro users can add unlimited currencies
- Base currency symbol showing currency code instead of symbol (e.g. "TRY TRY" instead of "$\u20ba$ TRY") — added WooCommerce `get_woocommerce_currency_symbol()` fallback
- Product widget reads raw `_price` meta to prevent PriceFilter double-conversion
- Base currency reads from WooCommerce setting instead of stored option
- Format data auto-filled from WooCommerce defaults for new currencies

## [0.1.0] - 2026-03-31

### Added
- Multi-currency price conversion for WooCommerce products
- Cookie-based currency detection with 30-day persistence
- URL parameter currency switching (`?currency=EUR`)
- `[mhm_currency_switcher]` shortcode — dropdown with flag icons
- `[mhm_currency_prices]` shortcode — multi-currency price display on product pages
- React admin panel with 5 tabs: Currencies, Display, Checkout, Advanced, License
- Exchange rate fetching with provider fallback chain (ExchangeRate-API, Fixer, ECB)
- Rate caching with configurable duration
- Conversion fee support (percentage or fixed amount)
- Price rounding options
- Cart, shipping, and coupon amount conversion
- Order currency storage in order meta
- WC REST API currency parameter support
- Elementor integration: Currency Switcher and Price Display widgets
- WP-CLI commands: `rates sync`, `rates get`, `cache flush`, `currencies list`, `status`
- Freemium licensing: Lite (2 currencies) / Pro (unlimited)
- Daily license verification via cron
- SVG country flag icons for 22 currencies
- PHPUnit test suite with 79 tests and 154 assertions
