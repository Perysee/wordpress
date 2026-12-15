# Perysee for WordPress

The WordPress plugin of [Perysee](https://perysee.com), privacy-friendly web analytics.

- The tracker on every page, with the settings of the site in Perysee (mode, consent, automatic tracking), read
  from the instance: nothing to copy but its address and the site identifier.
- Signed-in people with an excluded role are not counted (administrators and editors by default).
- 404 pages are reported when the site tracks them.
- `perysee_track( $name, $args )` sends a custom event from PHP.
- WooCommerce: `purchase` with the amount, `add_to_cart`, `begin_checkout` (see below).

## Installation

1. Download `perysee.zip` from the [latest release](https://github.com/Perysee/wordpress/releases/latest), then Plugins > Add New > Upload Plugin, and activate it.
2. Settings > Perysee: the address of Perysee and the site identifier (the `data-site` value of the snippet).
3. Save, then **Check the connection**. The tracker is added once Perysee has answered; the settings of the site
   are read again every day.

## Consent banner

When the site waits for consent in Perysee, the plugin shows its own banner: Accept and Decline, equally visible.
The choice is kept six months in a first-party cookie (`perysee_consent`) and given to the tracker on every page;
statistics are sent only after Accept. Settings > Perysee > Consent chooses who asks: the banner of Perysee, another
consent tool through the WP Consent API, or your own code (`lueur.push(['consent', true])`).

Customise it as far as you need:

- **Settings**: title, text, button labels, privacy link text, position (bar, bottom left, bottom right), button
  colour, background, corners. Empty texts use the defaults, translated in the language of the site.
- **CSS**: the custom CSS field (for people allowed to write HTML), or the stylesheet of the theme. Classes:
  `.perysee-consent`, `--bar`, `--left`, `--right`, `__body`, `__title`, `__text`, `__more`, `__actions`, `__button`.
  Variables: `--perysee-consent-accent`, `-on-accent`, `-background`, `-text`, `-radius`, `-shadow`, `-width`, `-gap`,
  `-font`, `-z`.
- **Template**: copy `templates/consent-banner.php` to `perysee/consent-banner.php` in the theme. Keep the id
  `perysee-consent`, the `hidden` attribute and two elements with `data-perysee-consent="granted"` and `"denied"`.
- **Filters**: `perysee_consent_texts`, `perysee_consent_template`, `perysee_consent_enabled` (return false to hide
  the banner on a page).
- **Reopen the choice**: `[perysee_consent_link label="Cookies"]`, `perysee_consent_link()`, any element with
  `data-perysee-consent-open`, or `window.peryseeConsent.open()`. Each choice dispatches `perysee:consent` on
  `document` with `{ consent: 'granted' | 'denied' }`.

## Custom events

```php
perysee_track( 'signup', array( 'props' => array( 'plan' => 'pro' ) ) );
perysee_track( 'quote_request', array( 'value' => 290 ) );
```

Names: a letter, then letters, digits and `_ . : -` (64 at most). At most 5 properties of 64 characters. Call it
before the footer of the page; the event is sent by the tracker, after consent when the site requires it.

## WooCommerce

| Event | When | Value | Properties |
| --- | --- | --- | --- |
| `purchase` | order received page (only with the order key) | order total | `items`, `payment` (gateway id), `product` (the line that weighs most) |
| `add_to_cart` | a product added from any page or the blocks; sent on the next page | price × quantity | `product`, `quantity` |
| `begin_checkout` | checkout page | cart total | `items` |

The `id` of a purchase is an HMAC of the order number with a secret of the site (32 characters): a reloaded page
counts once, and nobody can guess the code of a future order to block it. No name, e-mail address, postal address
nor order number leaves the shop. An order of several products is classed under its main line. Amounts are sent in
the currency of the shop: the settings page warns when it differs from the currency of the site in Perysee.

## Release

Push a tag `vX.Y.Z` matching the `Version` of `perysee.php` and the `Stable tag` of `readme.txt`: the release workflow builds `perysee.zip` (`bin/package.sh`) and publishes it with its SHA-256.

## Development

```sh
composer install && composer test     # what the plugin writes in a page
node --test tests/*.test.mjs          # the consent banner script
podman compose up -d                  # a test shop on http://localhost:8081 (or docker compose)
podman compose --profile tools run --rm -e PERYSEE_URL=https://… -e PERYSEE_SITE=… cli bash /plugin/bin/setup-bench.sh
```

`.wp-env.json` does the same with `npx @wordpress/env start` where Docker is available.

## Licence

GPL-2.0-or-later.
