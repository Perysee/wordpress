# Changelog

What changed in Perysee for WordPress, written for the people who install it. The newest version comes first. At
release, the section is also copied to the `== Changelog ==` part of `readme.txt`, which WordPress shows.

## [Unreleased]

> A first-party relay, so that content blockers do not stop the measurement.

### Added

- An optional relay (Settings, Tracking) serves the tracker from your own site and passes its events on to Perysee, at addresses drawn at random; it needs the one-click connection and a Perysee that supports it.

## [0.4.2] - 2026-12-31

> Code cleanup asked by the WordPress.org checks.

### Security

- The address of the Perysee instance typed to connect is cleaned with the WordPress functions before being read.

## [0.4.1] - 2026-12-29

> Fixes asked by the WordPress.org plugin review.

### Changed

- The Perysee menu sits lower in the WordPress administration.
- Translations are no longer shipped with the plugin: they come from translate.wordpress.org, so the screens stay in English until a translation is published there.

### Security

- What the Perysee instance answers is sanitized before being stored.

## [0.4.0] - 2026-12-25

> See which AI robots read your pages, on smoother charts.

### Added

- The robots of AI services (GPTBot, ClaudeBot, PerplexityBot and others) are counted on the server and shown in the AI crawlers report of Perysee. Connect the site again to turn it on.

### Changed

- The dashboard chart is a smooth curve, as in Perysee.

## [0.3.0] - 2026-12-24

> One-click connection, a dashboard in WordPress and settings that are easy to manage.

### Added

- Connect in one click: give the address of Perysee, agree there, and the site is set up (Perysee 0.29 or later).
- A Perysee menu with a dashboard: visits with the previous period, top pages, sources, countries, devices, pages not found and WooCommerce sales.
- “Check my pages” tells for each kind of page whether it is measured, and why not.
- The views of the page on screen in the admin bar.

### Changed

- The settings are in tabs, with switches and a live preview of the consent banner.

### Fixed

- Sites with plain or numeric permalinks count each page apart.
- Cache and optimisation plugins no longer delay or merge the tracker.

## [0.2.0] - 2026-12-15

> A consent banner, the WP Consent API and the visits on the dashboard.

### Added

- A consent banner, customisable through the settings, your own CSS or a template in the theme.
- WP Consent API: follow another consent tool, and tell it the choice made in the banner.
- A dashboard widget with the visits of today and of the last 7 days.
- French translation.

### Changed

- Deleting the plugin removes its settings and its data, on every site of a network.

## [0.1.1] - 2026-12-13

### Changed

- The tracker and the events are added with wp_enqueue_script() and wp_add_inline_script().
- Tested up to WordPress 7.2; needs WordPress 6.3 or later (deferred scripts).

## [0.1.0] - 2026-12-11

### Added

- First version.
