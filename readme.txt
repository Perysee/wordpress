=== Perysee ===
Contributors: matteorbdr
Tags: analytics, privacy, statistics, woocommerce, gdpr
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.4.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Privacy-friendly analytics with Perysee: the tracker, a consent banner, a dashboard widget and WooCommerce sales.

== Description ==

Connects a WordPress site to a Perysee instance. Give the address of Perysee and the identifier of the site: the
plugin reads the settings of the site from Perysee and adds the tracker to every page.

* Signed-in people with an excluded role are not counted.
* 404 pages are reported when the site tracks them.
* `perysee_track()` sends a custom event from PHP.
* WooCommerce: purchases with their amount, products added to the cart and checkouts started. No customer data
  leaves the shop: an order is sent as an unguessable code.
* A consent banner, for sites that wait for consent in Perysee: texts, position and colours in the settings, your own
  CSS, or your own template in the theme. Visitors change their choice through the `[perysee_consent_link]` shortcode.
* Or follow another consent tool through the WP Consent API (statistics category).
* A dashboard widget with the visits of today and of the last 7 days, with a read token of the site.
* In English; other languages come from translate.wordpress.org.

== Frequently Asked Questions ==

= Content blockers stop the tracker. What can I do? =

Turn on Settings > Perysee > Tracking > "Send through this site". Visitors then load the tracker from your site and
send to it; your server passes the events on to your Perysee, with the address and browser name of the visitor so that
countries and limits stay right. It needs the one-click connection and a recent Perysee. Each send costs your server one
request. If a security plugin closes the REST API to visitors, allow it or leave the relay off. Behind a CDN or a load
balancer, your web server must restore the visitor's address (or use the `perysee_visitor_ip` filter).

= How do I change the look of the consent banner? =

Settings > Perysee sets the texts, the position (bar or box), the button and background colours and the corners.
The "Custom CSS" field takes any CSS: the banner uses the classes `.perysee-consent`, `.perysee-consent__title`,
`__text`, `__actions` and `__button`, and CSS variables such as `--perysee-consent-accent`,
`--perysee-consent-width` or `--perysee-consent-font`, listed in `assets/consent.css`.

= Can I write my own banner? =

Copy `templates/consent-banner.php` of the plugin to `perysee/consent-banner.php` in your theme and change it freely.
Keep the `data-perysee-consent="granted"` and `data-perysee-consent="denied"` attributes on the buttons. The
`perysee_consent_template`, `perysee_consent_texts` and `perysee_consent_enabled` filters, the
`window.peryseeConsent` object and the `perysee:consent` event cover the rest.

= How do visitors change their choice? =

Add the `[perysee_consent_link]` shortcode to the footer or the privacy page, call `perysee_consent_link()` in the
theme, or give any element the `data-perysee-consent-open` attribute.

= I already use a consent tool. =

Choose "Another consent tool, through the WP Consent API" if it supports that API, or "I handle it myself" and call
`window.lueur.push(['consent', true])` once the visitor agrees.

== External services ==

The plugin connects to the Perysee instance you configure: the settings page and a daily task read the settings of
the site from it (and report the version of the plugin and whether WooCommerce is active), and the pages load its
tracker, which sends anonymous statistics to it. Perysee is self-hosted or provided by your analytics provider; its
privacy policy is theirs.

The consent banner keeps the choice of the visitor in a `perysee_consent` cookie of the site, for 6 months; nothing is
sent before the visitor agrees, when the site waits for consent.

When you press Connect, your browser opens that instance to ask for your agreement, with the address of this
administration; this server then receives the site identifier and a read-only token from it. With that token, the
dashboard, the widget and the admin bar read the figures of the site from the API of the same instance, from the
server of WordPress, at most every 15 minutes. The token is sent only to that instance.

Once connected, the plugin also counts the pages fetched by the robots of AI services and sends these counts (robot
name, page path, number) to the same instance once an hour. Nothing about your visitors is in them.

If you turn on the first-party relay (off by default), your server fetches the tracker from the instance and, each time
the tracker of a page sends something, passes it on to the same instance with the visitor's IP address and browser
name, as the browser would have given them by connecting to it directly. The plugin keeps neither.

== Changelog ==

= 0.4.2 =
* The address of the Perysee instance typed to connect is cleaned with the WordPress functions before being read.

= 0.4.1 =
* The Perysee menu sits lower in the WordPress administration.
* Translations are no longer shipped with the plugin: they come from translate.wordpress.org, so the screens stay in English until a translation is published there.
* What the Perysee instance answers is sanitized before being stored.

= 0.4.0 =
* The robots of AI services (GPTBot, ClaudeBot, PerplexityBot and others) are counted on the server and shown in the AI crawlers report of Perysee (Perysee 0.32 or later). Connect the site again to turn it on.
* The dashboard chart is a smooth curve, as in Perysee.

= 0.3.0 =
* Connect in one click: give the address of Perysee, agree there, and the site is set up (Perysee 0.29 or later).
* A Perysee menu with a dashboard: visits with the previous period, top pages, sources, countries, devices, pages not found and WooCommerce sales.
* "Check my pages" tells for each kind of page whether it is measured, and why not.
* The views of the page on screen in the admin bar.
* The settings are in tabs, with switches and a live preview of the consent banner.
* Sites with plain or numeric permalinks count each page apart.
* Cache and optimisation plugins no longer delay or merge the tracker.

= 0.2.0 =
* A consent banner, customisable through the settings, your own CSS or a template in the theme.
* WP Consent API: follow another consent tool, and tell it the choice made in the banner.
* A dashboard widget with the visits of today and of the last 7 days.
* French translation.
* Deleting the plugin removes its settings and its data, on every site of a network.

= 0.1.1 =
* The tracker and the events are added with wp_enqueue_script() and wp_add_inline_script().
* Tested up to WordPress 7.2; needs WordPress 6.3 or later (deferred scripts).

= 0.1.0 =
* First version.
