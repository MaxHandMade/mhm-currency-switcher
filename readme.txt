=== MHM Currency Switcher – Multi Currency for WooCommerce ===
Contributors: maxhandmade
Tags: woocommerce, currency converter, multi-currency, currency switcher, exchange rate
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 2.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Requires Plugins: woocommerce
WC requires at least: 11.1
WC tested up to: 11.4

Currency switcher for WooCommerce: show prices and check out in the customer's currency, with automatic exchange rates. Works with page caching.

== Description ==

MHM Currency Switcher adds multi-currency support to your WooCommerce store. Customers can browse products, add items to their cart, and complete checkout in their preferred currency. Exchange rates are fetched automatically, or you enter them yourself.

**Key Features**

* Add multiple currencies, each with an automatic or a manual exchange rate
* Cache compatibility mode — works behind a page cache without serving one visitor's currency to everybody
* Currency switcher via shortcode — usable in a text widget, nav menu, or Elementor
* Product page price display widget with country flags
* Navigation menu integration — add switcher to any WordPress menu
* Automatic exchange rate fetching (ExchangeRate-API)
* Fee & rounding configuration per currency
* Cookie-based currency persistence
* WooCommerce HPOS compatible
* Elementor widgets included
* Every currency WooCommerce offers
* Scheduled automatic exchange rate updates
* Geolocation-based currency detection
* Fixed prices per product
* "How to use" tab in the settings screen, naming every way the switcher can be placed

**Documentation and support**

* [Documentation](https://maxhandmade.github.io/mhm-currency-switcher-docs/) — setup, shortcodes, cache compatibility and FAQ, in nine languages
* [Support forum](https://wordpress.org/support/plugin/mhm-currency-switcher/) — we aim to reply within 2 business days
* Security issues: please report them privately to security@wpalemi.com, not in the public forum
* [MaxHandMade on YouTube](https://www.youtube.com/channel/UC3qBE6ZCCEc8ugFUYXwtcpA) — WordPress and WooCommerce videos from the author

**Cache compatibility mode**

A page cache stores the HTML your server produced for whoever asked first. When
prices are converted on the server, that means the first visitor's currency is
what every later visitor is served. Cache compatibility mode, which is on by
default, avoids this: anonymous shop, archive and product pages are rendered in
your base currency, so the same cached page is correct for everyone, and the
browser converts the prices it can see afterwards through a REST request to this
plugin.

The split is deliberate. Only *displayed* prices are converted in the browser.
Cart, checkout, order totals, order emails and the WooCommerce REST API are
always calculated on the server in the currency the customer actually chose, so
the amount charged cannot be altered from the browser.

You can switch the mode off under **WooCommerce > MHM Currency >
Advanced**, in which case prices are converted on the server as they were before
this feature existed. Read "Known limits" below before deciding either way —
both settings have consequences, and they are different ones.

== Installation ==

1. Upload the `mhm-currency-switcher` folder to the `/wp-content/plugins/` directory, or install directly through the WordPress plugin screen.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Make sure WooCommerce is installed and activated.
4. Go to **WooCommerce > MHM Currency** to configure your currencies and exchange rates.

== Frequently Asked Questions ==

= What are the shortcodes? =

`[mhmcs_currency_switcher]` renders the currency dropdown. It accepts one
attribute, `size`, which may be `small`, `medium` or `large`; leave it out to
use the size saved in Display Options.

`[mhmcs_currency_prices]` renders the same product price in several currencies.
Its attributes are all optional:

* `currencies` — comma-separated codes, e.g. `currencies="USD,EUR"`. Without
  it, the currencies chosen in Display Options are used. Codes you have not
  configured as currencies are ignored.
* `product_id` — price a specific product instead of the one being viewed.
* `price` — price a specific amount instead of a product's.
* `show_flags` — `true` or `false`, overriding the saved Display Options
  setting.

Both are also available as Elementor widgets.

= How many currencies can I add? =

As many as your shop needs — every currency WooCommerce offers can be enabled,
and nothing is held back for a paid version. The REST API refuses a request
carrying more than 500 currency rows; that is a guard against oversized payloads
and is well above the number of codes WooCommerce itself offers, so the panel
cannot reach it.

= How are exchange rates fetched? =

Exchange rates are fetched from ExchangeRate-API, either on demand or on a schedule you configure (hourly, twice daily, or daily) so your rates stay current without manual intervention.

If that source cannot be reached, the plugin falls back to the European Central Bank's daily reference rate feed before giving up and leaving your existing rates in place. Both are named, with their terms, under "External services" below. If your network blocks the fallback, the `mhmcs_fallback_rates_url` filter can point it somewhere else.

= Is the plugin compatible with WooCommerce HPOS? =

Yes. MHM Currency Switcher fully supports WooCommerce High-Performance Order Storage (HPOS / Custom Order Tables).

= Can a per-product fixed price be a sale price? =

No. A fixed price is stored per product and currency, not per price type, so the same amount is used for the regular price and the sale price. A product on sale in your base currency shows as not on sale in a currency you have given a fixed price to. If you need the sale to carry across, leave that currency to the exchange rate instead of fixing it.

= Is there a limit on how often the conversion endpoint can be called? =

Yes. When cache compatibility mode is on, prices on cached pages are converted through a public REST endpoint, and one address may call it 120 times a minute by default. Ordinary browsing is nowhere near that — a page makes one request. If your shop sits behind a reverse proxy or a CDN that makes every visitor look like the same address, raise or disable the limit with the `mhmcs_convert_rate_limit` filter. Note that the address is read from the proxy headers WooCommerce passes on, which it trusts unconditionally and which can be forged; the limit bounds accidental hammering rather than a determined attacker.

= I see a warning that cache compatibility is not being applied. What is it? =

Some themes and plugins define WooCommerce's cart constant on every page, usually to show a cart total in the header. When that happens the plugin treats every page as a checkout — the customer's money is at stake — and converts prices on the server, which is exactly what cache compatibility mode exists to avoid. Nothing looks wrong on the site: prices are still correct for whoever loads the page first, and then a page cache can serve that person's currency to everyone else. Because there is no visible symptom, the plugin says so in the admin instead. The notice clears itself as soon as a front-end page renders normally again.

= Why does the structured data show a different currency from the price on the page? =

With cache compatibility on, the page is generated in your base currency and the browser converts the prices afterwards, so the machine-readable product data a crawler reads stays in the base currency. This is deliberate and is not corrected: pinning it the other way would leave the data disagreeing with the page in the one case where the two currently agree — with cache compatibility switched off, where the page and the structured data are both converted on the server.

= Does the WooCommerce REST API return converted prices? =

Only when the request asks for a currency: `?currency=EUR` on a `wc/v3` product request converts `price`, `regular_price` and `sale_price` and adds a `currency_code` field. Without the parameter the response is pinned to your base currency, so the answer never depends on the cookies of whoever is calling. A per-product fixed price takes precedence over the exchange rate here, exactly as it does on the shop page.

One known limit: the `price_html` field is not pinned in the same way. It cannot be reached in that state by a normal `wc/v3` client — only by code that dispatches an internal REST request during a page render — so no integration sees it, but it is not consistent with the three numeric fields and is recorded here rather than left unsaid.

= For developers: which functions can another plugin call? =

Since 2.4.0 the plugin offers four global functions for other plugins that need to convert an amount from the shop's base currency, and one filter for plugins that price products themselves. They exist only while WooCommerce is active.

The promise is this: `mhmcs_convert()` uses the same rate, fee and rounding rule as the storefront does for a cart line. It does not promise bit-identical floating-point results, and quantity, tax and WooCommerce's own total rounding stay in your own formula. The API converts an amount; it knows nothing about a product's per-product fixed price.
    mhmcs_convert( float $amount, string $to ): float
    mhmcs_can_convert( string $to ): bool
    mhmcs_get_rate( string $to ): float
    mhmcs_get_decimals( string $currency ): int

Currency codes are trimmed and upper-cased. A code that is not three letters is treated as an unknown currency.

* `mhmcs_convert()` converts a base-currency amount to the target currency, with the effective rate (fee included) and the currency's rounding rule. The base currency returns the amount unchanged and zero returns `0.0`. The result is not rounded to the currency's decimals; use `mhmcs_get_decimals()` for that.
* `mhmcs_can_convert()` says whether the currency can be converted to. It is true for the base currency, and otherwise only for a currency that is configured, enabled and has a usable rate. It never throws.
* `mhmcs_get_rate()` returns the effective rate (fee included) that the plugin records on an order as `_mhmcs_exchange_rate`. The base currency is `1.0`.
* `mhmcs_get_decimals()` returns how many decimals the currency's prices are shown with: the currency's own setting (0 included), or WooCommerce's `woocommerce_price_num_decimals` option when the currency has none and for the base currency. A currency that is configured but disabled still answers, because decimals are a formatting fact, not permission to sell.

= For developers: what do the conversion functions throw? =

`mhmcs_convert()`, `mhmcs_get_rate()` and `mhmcs_get_decimals()` throw `MhmCurrencySwitcher\Api\ConversionUnavailable` (a `RuntimeException`, not final, so you can mock it in tests) when the currency cannot be used. `get_reason()` returns the reason:

* `unknown_currency` — the code is not configured, or is not a three-letter code.
* `disabled` — the currency is configured but not enabled.
* `no_usable_rate` — the rate is zero or below, or the fee brings the effective rate there.
* `stale_base` — the rate was entered, or last synced, against an earlier base currency. After the shop's base currency changes, such a rate is not used until it is synced again or confirmed against the new base, because it would give a wrong amount.
* `not_finite` — the converted amount is infinite or not a number.

The set of reasons is open. A later version may add reasons, so treat a reason you do not know as a plain "cannot convert". The message is English, meant for developers, and contains only a normalised three-letter code, never arbitrary caller input.

`mhmcs_convert()` also throws `InvalidArgumentException` when the amount is negative, `NAN` or `INF`. `mhmcs_get_decimals()` throws `unknown_currency` for a currency that has been removed from the list, so catch it if you ask about the decimals of an old order's currency.

= For developers: how do I detect the conversion API? =

The functions are defined at `plugins_loaded` priority 10. Check for them at priority 11 or later; earlier, `function_exists()` returns false and it looks as if the plugin were absent.

    add_action( 'plugins_loaded', function () {
        if ( ! function_exists( 'mhmcs_convert' ) ) {
            return; // Currency Switcher (2.4.0 or later) is not active.
        }

        try {
            $converted = mhmcs_convert( (float) $product->get_price(), 'EUR' );
            $decimals  = mhmcs_get_decimals( 'EUR' );
            $price     = round( $converted, $decimals );
        } catch ( \MhmCurrencySwitcher\Api\ConversionUnavailable $e ) {
            // Sell in the base currency only: $e->get_reason() says why.
        }
    }, 11 );

In a real integration the call goes where you need the amount, not inside the `plugins_loaded` callback; the callback above only shows the detection and the priority.

= For developers: what should I know about amounts, rates and rounding? =

* `$amount` is a float. WooCommerce prices are strings, so cast them yourself with `(float) $product->get_price()`. From a file that declares `strict_types=1`, passing a string is a `TypeError`.
* Give the base amount as a float with at most 6 decimals. That is how the storefront hands a cart line its base price, and it is the path the plugin's guarantee describes.
* A negative amount is rejected. Convert its magnitude and put the sign back yourself, as the plugin does for fees.
* The rate is information. `mhmcs_convert()` is not always `amount × mhmcs_get_rate()`, because the currency's rounding rule applies on top. Use `mhmcs_convert()` for an amount.
* Within one request, an exchange-rate sync can change the rate between two calls. If you need several amounts to agree, make the calls one after another.

= For developers: conversion API or the `mhmcs_should_convert` filter? =

They answer different questions. `mhmcs_can_convert( 'EUR' )` asks "can this shop sell in EUR at all", which depends on the currency list and its rates only. The `mhmcs_should_convert` filter asks "should this request's prices be converted", which depends on the request (admin, REST, cache mode). The API ignores the visitor's cookie and the request context; it always answers for the shop.

= For developers: what are the conversion API's limits? =

* Multisite: calling the API after `switch_to_blog()` is not supported. The plugin loads the currency list once per request, so it keeps describing the site the request started on.
* If the shop's base currency is changed in WooCommerce, the API follows the storefront's current rule for the new base: a currency whose rate is still based on the earlier base is unavailable (`stale_base`) until its rate is synced or confirmed against the new one.
* The base is the `woocommerce_currency` option read with `get_option()`, so an `option_woocommerce_currency` filter applies. `get_woocommerce_currency()` is the currency being displayed, which on a cacheable page is the base even when the visitor chose another currency.

= For developers: how can another plugin opt a product out of its fixed price? =

A per-product fixed price replaces the converted price. A plugin that sets the price on each cart line itself, such as a booking product whose amount differs per booking, can opt a product out so its base price is converted at the exchange rate instead:

    add_filter( 'mhmcs_use_fixed_price', function ( $use, $product_id, $currency, $price ) {
        return my_plugin_owns_product( $product_id ) ? false : $use;
    }, 10, 4 );

Arguments: `bool $use` (default `true`), `int $product_id` (product or variation), `string $currency` (the currency being priced) and `float $price` (the fixed price that would be used). Only a strict `false` opts out. The filter is asked only when a fixed price exists, and it applies wherever the plugin reads a fixed price: shop prices, variations, the `wc/v3` REST API and the product widget.

Keep the answer stable for a product: WooCommerce caches a variable product's price range per currency, and a changed answer shows there only once that cache is rebuilt. Do not call `$product->get_price()` from your callback, because it runs this filter again.

== Known limits ==

Most of these follow from cache compatibility mode, where a cached page is the
same for every visitor and the browser converts its prices. The
[Known limits page](https://maxhandmade.github.io/mhm-currency-switcher-docs/docs/known-limits/)
of the documentation explains each one.

* Search engines see your base prices, in the page and in its structured data.
* Visitors can see the base price for a moment before the converted one. Without
  JavaScript the base price stays. The cart and checkout do not depend on it.
* Choosing a product variation makes one extra request, and colour or size
  swatch plugins that read prices from the page may stop showing them.
* The mini-cart needs WooCommerce's cart fragments. Without them its total stays
  in the base currency, and the plugin warns you in the admin.
* If you put a cart or checkout on a page that is not assigned in WooCommerce,
  exclude that page from your cache. Otherwise every visitor can be shown the
  first visitor's currency.
* Prices are converted on the server for logged-in visitors. If you cache at the
  edge, make sure your cache never serves those pages to others.
* A `?currency=EUR` link applies to that page view only, and not to a visitor
  who has already chosen a currency. Caches usually store each such address
  separately.
* Switching the mode off converts displayed prices on the server again. Admin
  screens, scheduled tasks and, unless a request asks for a currency, the
  `wc/v3` REST API stay in the base currency either way.
* WooCommerce Analytics adds up orders in different currencies without
  converting them. Each order keeps its own currency and exchange rate.
* Check your rates yourself if the base currency was changed while the plugin
  was inactive or by a database import. Also check your manual rates if you
  changed the base currency before updating to 2.4.1.

== Screenshots ==

1. A shop priced in US dollars, as a visitor sees it after choosing Turkish
   lira. The page itself was served in the shop's base currency; the prices
   were converted afterwards.
2. The switcher added to a site's navigation menu, with its list open.
3. Manage Currencies — each currency has its own rate, fee and rounding rules,
   and every row shows the converted price a customer would see.
4. Display Options — a live preview of the switcher, what it shows, how large
   it is, and whether product pages carry a multi-currency price list.
5. Advanced — geolocation, the automatic rate-update interval, cache
   compatibility mode, and whether removing the plugin deletes its data.
6. How to use — every way the switcher can be placed, including the navigation
   menu item, with copyable code and the price-list shortcode's attributes.

== External services ==

This plugin connects to two third-party services to keep currency conversion
rates up to date. What each one is sent, and when, is described separately
below because the two are not the same. Both requests are made with PHP's
`WP_Http` transport, which in WordPress's default configuration sends a
`User-Agent` header of the form `WordPress/{version}; {your site's URL}` --
so the site's own address leaves with every request to either service, not
just the data described below. That header is filterable
(`http_headers_useragent`, `http_request_args`), so a site that has changed
it will send something different.

**ExchangeRate-API**

What it is: a commercial exchange-rate API, used as the primary source of
exchange rates.

What is sent, and when: the three-letter base currency code you have
configured (for example `USD`), sent as part of the request URL --
`https://api.exchangerate-api.com/v4/latest/{BASE_CURRENCY}` -- when you
press "Sync rates" in the admin panel, when you run `wp mhmcs rates-sync`
from the command line, and on the schedule you configure under automatic
rate updates (hourly, twice daily, or daily). If the base is not USD, a second
request with `USD` makes small rates more exact. No other data from your
site is included.

Terms of service and privacy policy: https://www.exchangerate-api.com/terms
(ExchangeRate-API publishes its privacy policy inside that same page rather
than on a separate one.)

**European Central Bank (ECB) daily reference rates**

What it is: the ECB's public daily reference-rate feed, used as the fallback
when ExchangeRate-API cannot be reached.

What is sent, and when: nothing beyond the User-Agent described above. The
feed is a fixed, parameter-free address --
`https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml` -- so no
currency code or other value is sent to the ECB; the same document is
returned to every requester. It is only requested when ExchangeRate-API's
request has failed. The feed is EUR-based and covers roughly thirty
currencies rather than the hundreds ExchangeRate-API carries. If your base
currency is outside that set, this source returns nothing at all and your
existing rates are left unchanged until the next attempt; if only one of
your configured target currencies is outside that set, the other target
currencies still update and the unsupported one is simply left without a
rate from this source.

The ECB does not publish a document titled "Terms of Service." Its terms of
use are stated on its Disclaimer & Copyright page, which is the closest
equivalent and is linked below.

Disclaimer & Copyright (terms of use): https://www.ecb.europa.eu/services/using-our-site/disclaimer/html/index.en.html
Privacy statement: https://www.ecb.europa.eu/services/data-protection/privacy-statements/html/ecb.privacy_statement_website.en.html

The ECB's reference-rates page separately states that using these rates for
transaction purposes is strongly discouraged:
https://www.ecb.europa.eu/stats/policy_and_exchange_rates/euro_reference_exchange_rates/html/index.en.html
That page, not the two links above, is the source of that caution. This
plugin uses the feed to convert prices for display and checkout, which is
the kind of transactional use that notice is about; if that matters for your
shop, review that page before relying on this fallback.

**Redirecting a source**

If your network blocks the ECB feed, the `mhmcs_fallback_rates_url` filter
receives the URL, the base currency code and which source is being filtered
-- always `'ecb'`, since ECB is now the only fallback -- so the request can
be pointed elsewhere.

**Visitor geolocation (through WooCommerce)**

When "Enable geolocation-based currency detection" is on, the plugin asks
WooCommerce which country a visitor is in, through WooCommerce's own
`WC_Geolocation` API. Since 2.2.0 that call explicitly switches WooCommerce's
remote-API fallback OFF, so this plugin makes no third-party request for it:

* Behind CloudFlare -- the country is read from the `CF-IPCountry` request
  header. Nothing leaves your server.
* Otherwise -- WooCommerce's LOCAL MaxMind database file, if one is installed.
  Again nothing leaves your server.
* With neither -- detection simply finds nothing, and the visitor keeps the
  store's base currency until they choose one. No third-party lookup is made.

Earlier versions called `WC_Geolocation::geolocate_ip()` with its bare defaults,
which let WooCommerce fall back to a remote geolocation service and send the
visitor's IP address there. That fallback is now disabled, matching what
WooCommerce core itself does on the storefront.

**The setting is off by default.** Resolving a country from an IP address is
data processing a shop owner should switch on deliberately, so a fresh install
leaves it off and shops that already configured it keep their own choice.

To make detection work without CloudFlare, add a free MaxMind GeoLite2 license
key under WooCommerce > Settings > Integration > MaxMind Geolocation;
WooCommerce then downloads a local database file and answers from it.

WooCommerce geolocation documentation:
https://woocommerce.com/document/maxmind-geolocation-integration/

== Source code ==

The settings screen is a React application, and what ships inside the plugin is
the compiled bundle at `admin-app/build/index.js`. The readable source it is
built from is not in the package, so here is where to find it and how to
reproduce the build.

Full source, including the unminified JavaScript:
https://github.com/MaxHandMade/mhm-currency-switcher

The source of the bundle is `admin-app/src/`. It is compiled with WordPress's
own build tooling, @wordpress/scripts, and nothing else:

`npm install`
`npm run build`

That writes `admin-app/build/index.js` together with the `index.asset.php`
dependency map the plugin reads when enqueuing the script. No other build step,
minifier or bundler is involved, and no code is generated at install time or at
runtime.

== Changelog ==

= 2.5.0 =
* The minimum versions are now WordPress 7.0, WooCommerce 11.1 and PHP 8.2
  (they were 6.6, 9.1 and 7.4). A site on an older WordPress or PHP keeps its
  current version of the plugin. On an older WooCommerce, update WooCommerce
  before updating this plugin.
* French (fr_FR), Italian (it_IT), Brazilian Portuguese (pt_BR), Dutch (nl_NL)
  and Polish (pl_PL) translations now ship with the plugin. They are machine
  translations that a native speaker has not reviewed yet.
* Fix: small exchange rates are more exact, for example with TRY as the base.
* Fix: in Storefront's menu the currency list could open outside the screen.
* New: Manage Currencies shows what a fixed fee does to the rate.
* The documentation link opens in your language where available.
* Fix: in Astra's menu the currency list was several times too tall.
* Fix: on a phone the last settings tab was outside the screen.
* Fix: after the base currency changed, a variable product could keep showing
  its old price range.

= 2.4.1 =
* New: when the shop's base currency changes, every currency whose rate is
  still based on the old base is hidden from visitors until its rate is synced
  or confirmed, instead of showing wrong prices. A notice appears in the admin,
  and Manage Currencies shows what is waiting. Manual rates are confirmed with
  one click ("This rate is correct for ...").
* New: the conversion API reports such a currency as unavailable, with the
  reason `stale_base`.
* The currency list now remembers which base currency each rate belongs to, and
  one rate sync runs on its own shortly after the base currency changes.
* Stores whose base currency changed before a sync ran will see their
  automatic currencies hidden after updating, until the next sync or until
  you press "Sync rates now".

= 2.4.0 =
* New: a conversion API for other plugins. Four functions, `mhmcs_convert()`,
  `mhmcs_can_convert()`, `mhmcs_get_rate()` and `mhmcs_get_decimals()`,
  convert an amount with the same rate, fee and rounding rule the storefront
  applies to a cart line. See the FAQ entries that start with "For developers".
* New: the `mhmcs_use_fixed_price` filter lets another plugin opt a product out
  of its fixed price, so its base price is converted at the exchange rate
  instead. Nothing changes unless a plugin uses the filter.
* Paying for an existing order through the block checkout keeps the currency
  the order was placed in. Until now the order's recorded currency and rate
  could be replaced by the paying visitor's currency.
* The About tab now lists all four languages the documentation is written in.

Notes for 2.3.2 and older are in
[changelog.txt](https://github.com/MaxHandMade/mhm-currency-switcher/blob/develop/changelog.txt).

== Upgrade Notice ==

= 2.5.0 =
Requires WordPress 7.0, WooCommerce 11.1 and PHP 8.2 or later. Update
WooCommerce first. Adds five languages.

= 2.4.1 =
Currencies whose rates are based on an earlier base currency are now hidden
until synced or confirmed. If you changed your base currency recently, they
disappear until the next sync, or until you press "Sync rates now". If you
changed it while on 2.4.0, check your manually entered rates.

= 2.4.0 =
Adds a conversion API for other plugins and the `mhmcs_use_fixed_price` filter.
Paying for an existing order keeps the currency it was placed in.
