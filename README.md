<p align="center">
  <img src=".wordpress-org/banner-1544x500.png" alt="MHM Currency Switcher — the ultimate WooCommerce multi-currency solution" width="900">
</p>

<p align="center">
  <strong>English</strong> · <a href="README-tr.md">Türkçe</a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/version-2.5.0-blue" alt="Version 2.5.0">
  <img src="https://img.shields.io/badge/WordPress-7.0%2B-21759b" alt="WordPress 7.0+">
  <img src="https://img.shields.io/badge/WooCommerce-11.1%2B-96588a" alt="WooCommerce 11.1+">
  <img src="https://img.shields.io/badge/PHP-8.2%2B-777bb4" alt="PHP 8.2+">
  <img src="https://img.shields.io/badge/license-GPLv2%2B-green" alt="GPLv2 or later">
</p>

# MHM Currency Switcher

Multi-currency support for WooCommerce. Visitors browse, add to cart and check out
in the currency they choose, with exchange rates fetched automatically — and it
keeps working behind a page cache, which is where most currency switchers break.

## Contents

- [Why this plugin](#why-this-plugin)
- [Screenshots](#screenshots)
- [Requirements](#requirements)
- [Installation](#installation)
- [How to use](#how-to-use)
- [Shortcodes](#shortcodes)
- [WP-CLI](#wp-cli)
- [Cache compatibility mode](#cache-compatibility-mode)
- [Accepted limits](#accepted-limits)
- [Development](#development)
- [License](#license)

## Why this plugin

**It survives a page cache.** A page cache stores the HTML produced for whoever
asked first, so a plugin that converts prices on the server serves the first
visitor's currency to everyone after them. This plugin renders anonymous
catalogue pages in the shop's base currency — one cached copy, correct for
everybody — and the browser corrects the displayed prices afterwards. Cart,
checkout, order totals and order emails are always calculated on the server, so
the amount charged can never be changed from the browser.

Everything else follows from that decision:

| | |
|---|---|
| **Real exchange rates** | ExchangeRate-API, with an ECB fallback if it is unreachable |
| **Per-currency control** | manual or automatic rate, a fee (fixed or percentage), and rounding rules, each currency on its own |
| **Fixed prices per product** | override the converted price for a specific product and currency |
| **Five ways to place the switcher** | two shortcodes, two Elementor widgets, or a navigation menu item |
| **Geolocation** | detect the visitor's country and preselect a matching currency (off by default, opt-in) |
| **283 flag icons** | SVG, bundled, no external requests |
| **Translated** | eight languages ship with the plugin: Turkish, German, Spanish, French, Italian, Brazilian Portuguese, Dutch and Polish; a WordPress.org language pack takes precedence where there is one, and the `.pot` template is included for others |
| **WP-CLI** | sync rates, inspect a currency, flush the cache, list what is configured |

> **A note on geolocation.** Country detection goes through WooCommerce's own
> `WC_Geolocation` API, and since 2.2.0 the plugin calls it with WooCommerce's
> remote-API fallback switched off -- so nothing about the visitor ever leaves your
> server. The country comes from the `CF-IPCountry` header behind CloudFlare, or
> from a local MaxMind database file; with neither, detection finds nothing and the
> visitor keeps the base currency. The setting is off by default. Setup steps are in
> the [user guide](docs/kullanim-kilavuzu.md).

## Screenshots

The switcher in a shop's navigation menu, and a shop priced in US dollars
as a visitor sees it after choosing Turkish lira:

<p>
  <img src=".wordpress-org/screenshot-2.png" alt="Currency switcher in a site's navigation menu, dropdown open showing US dollar, Turkish lira, euro and pound sterling" width="420">
</p>

<p>
  <img src=".wordpress-org/screenshot-1.png" alt="A product grid with every price converted to Turkish lira, the switcher above it" width="700">
</p>

The settings screen — currencies, then display, then the rest:

<p>
  <img src=".wordpress-org/screenshot-3.png" alt="Manage Currencies tab listing euro, Turkish lira and pound sterling, each with its own rate, fee and rounding controls and a line showing the converted price a customer would see" width="820">
</p>

<p>
  <img src=".wordpress-org/screenshot-6.png" alt="How to use tab documenting the shortcodes, the Elementor widgets and the navigation menu item, with copyable code for the shortcodes" width="820">
</p>

## Requirements

- WordPress 7.0 or later
- WooCommerce 11.1 or later
- PHP 8.2 or later

These are the oldest versions the automated tests run on. WordPress refuses the
install on an older WordPress or PHP.

## Installation

1. Copy the `mhm-currency-switcher` folder into `wp-content/plugins/`, or upload
   the release ZIP under **Plugins → Add New → Upload Plugin**.
2. Activate it from the **Plugins** screen.
3. Open **WooCommerce → MHM Currency** and add your first currency.

## How to use

Adding a currency does not put anything on your storefront — the switcher has to
be placed somewhere a visitor can reach it. The plugin's own **How to use** tab
lists every option with copyable code; in short:

| Where | How |
|---|---|
| Any post, page or text widget | the `[mhmcs_currency_switcher]` shortcode |
| Elementor | drag the **Currency Switcher** widget onto the layout |
| Navigation menu (themes that support menus or widgets) | **Appearance → Menus**, add the **Currency Switcher** item |
| Block themes | the core **Shortcode** block — this plugin does not provide its own block yet |
| A product page, in several currencies at once | the `[mhmcs_currency_prices]` shortcode, or the **Currency Prices** Elementor widget |

## Shortcodes

### `[mhmcs_currency_switcher]`

The dropdown a visitor picks a currency from.

| Attribute | Values | Default |
|---|---|---|
| `size` | `small`, `medium`, `large` | the size saved under Display Options |

<img src=".wordpress-org/shot-switcher.png" alt="The switcher dropdown open, listing US dollar, euro and Turkish lira with flags" width="150">

### `[mhmcs_currency_prices]`

One product's price in several currencies at once.

| Attribute | What it does |
|---|---|
| `currencies` | comma-separated codes, e.g. `USD,EUR`. Without it, the currencies chosen under Display Options are used. Codes you have not configured are ignored. |
| `product_id` | price a specific product instead of the one being viewed |
| `show_flags` | `true` or `false`, overriding the saved Display Options setting |
| `price` | price a fixed amount instead of a product — mainly for testing a layout |

<img src=".wordpress-org/shot-prices.png" alt="A product price shown in euro and Turkish lira side by side with flags" width="200">

## WP-CLI

```bash
wp mhmcs rates-sync          # fetch fresh exchange rates
wp mhmcs rates-get EUR       # show the raw and effective rate for one currency
wp mhmcs cache-flush         # drop the rate cache
wp mhmcs currencies-list     # list configured currencies
wp mhmcs status              # overview: base currency, rates, schedule
```

## Cache compatibility mode

On by default, under **WooCommerce → MHM Currency → Advanced**.

Anonymous shop, archive and product pages render in the base currency and the
browser converts the displayed prices through `POST /wp-json/mhmcs/v1/convert`.
The endpoint prices products the caller names, reading each amount on the server
— a browser cannot dictate a price. Cart, checkout, order totals, order emails
and the WooCommerce REST API are always converted server-side in the currency
the customer actually chose.

Turning the mode off makes the storefront convert on the server again, as it did
before the feature existed. Read the limits below before deciding either way:
both settings have consequences, and they are different ones.

## Accepted limits

Full explanations are on the
[Known limits](https://maxhandmade.github.io/mhm-currency-switcher-docs/docs/known-limits/)
page of the documentation. In short:

- **Off is not exactly the pre-1.1.0 behaviour.** Three fixes sit above the
  setting and stay either way: no conversion on admin screens or admin AJAX,
  `wc/v3` reads pinned to the base currency, no conversion under cron or WP-CLI.
- **Crawlers see base prices**, including the structured product data.
- **Base prices are visible from first paint** and are replaced when the request
  returns, each fading over 200ms; `prefers-reduced-motion` gets the swap
  without the fade.
- **No JavaScript, or an unreachable endpoint** → base prices stay, the reason
  goes to the browser console, nothing visible breaks.
- **Variable products** are forced onto WooCommerce's AJAX variation path, so
  `data-product_variations` is `false` and third-party swatch plugins that read
  prices out of that JSON may stop showing one.
- **The mini-cart** renders in base and is corrected by WooCommerce's cart
  fragment refresh. If fragments are dequeued the cached mini-cart stays in
  base; the plugin detects that and warns in the admin.
- **A cart or checkout on a page WooCommerce does not know about** must be
  excluded from your cache yourself.
- **`?currency=` multiplies cache entries.** The switcher does not generate such
  URLs — it writes a cookie and leaves the address alone. On a cached page it
  converts the prices where they stand; on the cart page, for a logged-in
  visitor, or with cache compatibility off, it reloads the same URL instead.
- **Logged-in visitors** convert server-side, which assumes your cache bypasses
  them. Verify that if you cache at the edge.
- **WooCommerce Analytics adds different currencies together.** An order placed
  in dollars is reported as its dollar figure under the base currency's symbol.

## Development

### Prerequisites

Composer, Node.js 18+, and Docker for the integration tests.

```bash
composer install
npm install && npm run build
```

### Gates

```bash
composer test              # PHPUnit, unit — no external dependencies
composer lint              # PHPCS
composer analyze           # PHPStan
npm run test:js            # Jest + jsdom, covers assets/js/
npm run lint:js            # ESLint
```

`npm run test:js` exists because `assets/js/` is the storefront's load-bearing
surface and no PHP gate can see it.

### Integration tests

They need a real WordPress + WooCommerce install. The one-command Docker runner
needs nothing but Docker and matches what CI does:

```bash
bin/test-integration-docker.sh                                    # WP latest
PHP_VERSION=8.2 WC_VERSION=11.1.3 bin/test-integration-docker.sh 7.0
```

It tests one WordPress/WooCommerce pair per run; CI runs four — PHP 8.2/WP
7.0/WC 11.1.3, PHP 8.4 and 8.5 on WP latest/WC latest, and PHP 8.2 on the latest
pair with HPOS. The lowest pair is pinned to the declared floor, and every leg
fails unless the WordPress and WooCommerce it installed are the versions it asked
for. A weekly canary runs the suite on WordPress trunk.

To verify the declared floor itself — which the test suite cannot, because it
never loads an admin page — build a ZIP and open it on that version:

```bash
python bin/build-release.py
bin/verify-wp-floor.sh up wordpress:7.0-php8.2-apache 8150 floor-ok build/mhm-currency-switcher.2.5.0.zip
bin/verify-wp-floor.sh down floor-ok
```

### Translations

`bin/make-i18n.sh` regenerates the whole chain — `.pot`, `.po`, `.mo`,
`.l10n.php` and the md5-named JSON WordPress looks up for the React app. Run it
inside Docker; the script re-executes itself there, because WP-CLI's plugin
detection fails silently on Windows and produces a catalogue missing strings.

## License

GPLv2 or later. See [LICENSE](LICENSE).

## Author

[MaxHandMade](https://maxhandmade.com)
