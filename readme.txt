=== Perysee ===
Contributors: perysee
Tags: analytics, privacy, statistics, woocommerce, gdpr
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Privacy-friendly analytics with Perysee: the tracker, 404 pages, excluded roles and WooCommerce sales.

== Description ==

Connects a WordPress site to a Perysee instance. Give the address of Perysee and the identifier of the site: the
plugin reads the settings of the site from Perysee and adds the tracker to every page.

* Signed-in people with an excluded role are not counted.
* 404 pages are reported when the site tracks them.
* `perysee_track()` sends a custom event from PHP.
* WooCommerce: purchases with their amount, products added to the cart and checkouts started. No customer data
  leaves the shop: an order is sent as an unguessable code.

== External services ==

The plugin connects to the Perysee instance you configure: the settings page and a daily task read the settings of
the site from it (and report the version of the plugin and whether WooCommerce is active), and the pages load its
tracker, which sends page views and events to it: a path, the referring host and a device category, with no raw IP
address or User-Agent stored. Perysee is self-hosted or provided by your analytics provider; its privacy policy is
theirs.

== Changelog ==

= 0.1.1 =
* The tracker and the events are added with wp_enqueue_script() and wp_add_inline_script().
* Tested up to WordPress 7.2; needs WordPress 6.3 or later (deferred scripts).

= 0.1.0 =
* First version.
