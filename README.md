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
podman compose up -d                  # a test shop on http://localhost:8081 (or docker compose)
podman compose --profile tools run --rm -e PERYSEE_URL=https://… -e PERYSEE_SITE=… cli bash /plugin/bin/setup-bench.sh
```

`.wp-env.json` does the same with `npx @wordpress/env start` where Docker is available.

## Licence

GPL-2.0-or-later.
