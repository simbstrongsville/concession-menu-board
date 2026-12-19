<?php
/**
 * Plugin Name:       Concession Menu Board
 * Description:       Live menu boards for concession stand screens. Pulls items and prices from Square, lets staff mark items sold out from a phone, and serves a live-updating API for the display screens.
 * Version:           0.10.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/simbstrongsville/concession-menu-board
 * Plugin URI:        https://github.com/simbstrongsville/concession-menu-board
 * Text Domain:       concession-menu-board
 */

defined( 'ABSPATH' ) || exit;

define( 'CMB_VERSION', '0.10.0' );
define( 'CMB_FILE', __FILE__ );
define( 'CMB_DIR', plugin_dir_path( __FILE__ ) );
define( 'CMB_URL', plugin_dir_url( __FILE__ ) );

// Capabilities.
define( 'CMB_CAP_EDIT', 'cmb_edit_menu' );   // Change items, prices, sold out.
define( 'CMB_CAP_MANAGE', 'cmb_manage' );    // Settings and Square sync.
define( 'CMB_CAP_SALES', 'cmb_view_sales' ); // Sales tally page.

require_once CMB_DIR . 'includes/roles.php';
require_once CMB_DIR . 'includes/post-types.php';
require_once CMB_DIR . 'includes/store.php';
require_once CMB_DIR . 'includes/square-client.php';
require_once CMB_DIR . 'includes/square-sync.php';
require_once CMB_DIR . 'includes/rest.php';
require_once CMB_DIR . 'includes/screens.php';
require_once CMB_DIR . 'includes/manage.php';
require_once CMB_DIR . 'includes/sales.php';
require_once CMB_DIR . 'includes/updater.php';

if ( is_admin() ) {
	require_once CMB_DIR . 'includes/admin.php';
	require_once CMB_DIR . 'includes/admin-screens.php';
}

register_activation_hook( __FILE__, 'cmb_activate' );
register_deactivation_hook( __FILE__, 'cmb_deactivate' );

function cmb_activate() {
	cmb_install_roles();
	cmb_register_post_types();
	cmb_register_screen_type();
	flush_rewrite_rules();
	cmb_schedule_sync();
	cmb_bump_version();
}

function cmb_deactivate() {
	wp_clear_scheduled_hook( 'cmb_square_sync_cron' );
	flush_rewrite_rules();
}
