<?php
/**
 * Plugin Name:       Perysee
 * Plugin URI:        https://perysee.com
 * Description:       Privacy-friendly analytics with Perysee: the tracker on every page, 404 pages, excluded roles, and WooCommerce sales.
 * Version:           0.4.2
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Perysee
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       perysee
 * WC requires at least: 8.0
 * WC tested up to:   10.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERYSEE_VERSION', '0.4.2' );
define( 'PERYSEE_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-perysee-tag.php';
require_once __DIR__ . '/includes/class-perysee-queue.php';
require_once __DIR__ . '/includes/class-perysee-settings.php';
require_once __DIR__ . '/includes/class-perysee-connection.php';
require_once __DIR__ . '/includes/class-perysee-consent.php';
require_once __DIR__ . '/includes/class-perysee-dashboard.php';
require_once __DIR__ . '/includes/class-perysee-stats.php';
require_once __DIR__ . '/includes/class-perysee-paths.php';
require_once __DIR__ . '/includes/class-perysee-crawlers.php';
require_once __DIR__ . '/includes/class-perysee-check.php';
require_once __DIR__ . '/includes/class-perysee-relay.php';
require_once __DIR__ . '/includes/class-perysee-connect.php';
require_once __DIR__ . '/includes/class-perysee-admin.php';
require_once __DIR__ . '/includes/class-perysee-plugin.php';
require_once __DIR__ . '/includes/class-perysee-woocommerce.php';
require_once __DIR__ . '/includes/functions.php';

Perysee_Plugin::boot();
