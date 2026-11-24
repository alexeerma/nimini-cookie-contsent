=== Nimini Cookie Consent ===
Contributors: nimini
Tags: cookie, consent, gdpr, ccpa, cookie banner, consent mode, privacy
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.6.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A lightweight, GDPR/ePrivacy cookie consent banner with granular categories, prior-consent script blocking, Google Consent Mode v2 and consent logging.

== Description ==

Nimini Cookie Consent shows a customisable consent banner and preferences modal, and — crucially for GDPR — blocks tagged third-party scripts until the visitor gives consent for the matching category.

Features:

* Accept all / Reject all / granular Preferences.
* Categories: Strictly necessary (always on), Functional, Analytics, Marketing (each toggleable).
* Prior-consent script blocking via `type="text/plain"` + `data-ncc-category`.
* Google Consent Mode v2 (defaults denied, updated on consent).
* Optional server-side proof-of-consent logging (IPs are hashed, never stored raw).
* Consent expiry + automatic re-prompt when categories change.
* Floating "Cookie preferences" revisit button.
* Fully translatable, accessible (keyboard + focus trap), works behind page caching.

== Blocking scripts ==

Change the script tag so it does not execute until consent:

`<script type="text/plain" data-ncc-category="analytics" src="https://www.googletagmanager.com/gtag/js?id=G-XXXX"></script>`

Valid categories: `functional`, `analytics`, `marketing`.

Developers can listen for the `ncc:consent` DOM event to react to consent changes.

== Changelog ==

= 1.6.0 =
* Fixed the WordPress 6.7+ notice "Translation loading for the nimini-cookie-consent domain was triggered too early": the plugin now boots on init.
* Google Consent Mode: a returning visitor's stored choice is applied in <head> before any Google tag runs; consent defaults print first in wp_head; ads_data_redaction enabled.
* GTM: dataLayer event "ncc_consent_update" with the chosen categories.
* WP Consent API support (Site Kit, WooCommerce and other plugins that read consent).
* Consent log: on by default for new installs, CSV export for proof of consent, rate limit raised for sites behind a proxy.

= 1.5.1 =
* Compatibility pass for current PHP (7.4–8.4) and WordPress; added a version-gated consent-log schema upgrade that runs on plugin update.

= 1.5.0 =
* Editable cookie badge colours (body + chips).

= 1.4.x =
* Redesigned cookie badge icon; fixed modal/banner overlap blocking clicks; auto-language mode (ET, EN, RU, FI, LV, LT, DE).

= 1.3.0 =
* Floating cookie badge, Left/Center/Right position, auto theme colours, responsive pass.

= 1.1.0 =
* Policy page pickers and language presets.

= 1.0.0 =
* Initial release.
