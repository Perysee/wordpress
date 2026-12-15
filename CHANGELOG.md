# Changelog

What changed in Perysee for WordPress, written for the people who install it. The newest version comes first. At
release, the section is also copied to the `== Changelog ==` part of `readme.txt`, which WordPress shows.

## [Unreleased]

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
