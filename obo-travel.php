<?php
/**
 * Plugin Name:       OBO Travel hotel search
 * Plugin URI:        https://github.com/obo-travel/obo-travel-wordpress
 * Description:       A hotel search box, a trip budget box and a short list of weekend prices from One Booking Online, as shortcodes and blocks. No settings, no key, no cookie, no tracking.
 * Version:           0.1.0
 * Requires at least: 6.3
 * Requires PHP:      8.1
 * Author:            One Booking Online
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       obo-travel
 * Domain Path:       /languages
 *
 * @package obo-travel
 */

defined( 'ABSPATH' ) || exit;

define( 'OBO_TRAVEL_VERSION', '0.1.0' );
define( 'OBO_TRAVEL_FILE', __FILE__ );
define( 'OBO_TRAVEL_DIR', __DIR__ );

require_once __DIR__ . '/includes/class-obo-travel-plugin.php';
require_once __DIR__ . '/includes/class-obo-travel-forms.php';
require_once __DIR__ . '/includes/class-obo-travel-weekends.php';

OBO_Travel_Plugin::add_hooks();
