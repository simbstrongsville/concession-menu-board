<?php
/**
 * Phone control page for volunteers: https://your-site/menu-board/
 * (fallback without pretty links: https://your-site/?cmb_manage=1)
 *
 * Requires a WordPress login with the cmb_edit_menu capability (Menu Editor,
 * Editor or Administrator). Talks to the REST API with the logged-in cookie.
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	function () {
		add_rewrite_rule( '^menu-board/?$', 'index.php?cmb_manage=1', 'top' );
	}
);

add_filter(
	'query_vars',
	function ( $vars ) {
		$vars[] = 'cmb_manage';
		return $vars;
	}
);

add_filter(
	'redirect_canonical',
	function ( $redirect ) {
		return get_query_var( 'cmb_manage' ) ? false : $redirect;
	}
);

function cmb_manage_url() {
	return get_option( 'permalink_structure' ) ? home_url( '/menu-board/' ) : add_query_arg( 'cmb_manage', '1', home_url( '/' ) );
}

// Menu Editors land on the phone page after logging in, not the dashboard.
add_filter(
	'login_redirect',
	function ( $redirect_to, $requested, $user ) {
		if ( $user instanceof WP_User && $user->has_cap( CMB_CAP_EDIT ) && ! $user->has_cap( 'edit_posts' ) && ( ! $requested || false !== strpos( $requested, 'wp-admin' ) ) ) {
			return cmb_manage_url();
		}
		return $redirect_to;
	},
	10,
	3
);

// Link to the phone page from wp-admin.
add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'edit.php?post_type=cmb_item', __( 'Phone control', 'concession-menu-board' ), __( 'Phone control', 'concession-menu-board' ), CMB_CAP_EDIT, 'cmb-phone', '__return_null' );
	},
	20
);
add_action(
	'admin_init',
	function () {
		if ( isset( $_GET['page'] ) && 'cmb-phone' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_safe_redirect( cmb_manage_url() );
			exit;
		}
	}
);

// Volunteers don't need the admin toolbar on the site.
add_action(
	'after_setup_theme',
	function () {
		$user = wp_get_current_user();
		if ( $user && $user->exists() && $user->has_cap( CMB_CAP_EDIT ) && ! $user->has_cap( 'edit_posts' ) ) {
			show_admin_bar( false );
		}
	}
);

add_action(
	'template_redirect',
	function () {
		if ( ! get_query_var( 'cmb_manage' ) ) {
			return;
		}
		nocache_headers();
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( cmb_manage_url() ) );
			exit;
		}
		if ( ! current_user_can( CMB_CAP_EDIT ) ) {
			status_header( 403 );
			echo '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><body style="font:16px system-ui;padding:2em">';
			echo esc_html__( 'Your account is not allowed to change the menu board. Ask an administrator to give you the Menu Editor role.', 'concession-menu-board' );
			echo ' <a href="' . esc_url( wp_logout_url( cmb_manage_url() ) ) . '">' . esc_html__( 'Log out', 'concession-menu-board' ) . '</a>';
			exit;
		}
		cmb_output_manage_page();
		exit;
	},
	5
);

/**
 * The ☰ menu shared by the phone pages: the same links, in the same order, on
 * all of them. $current is 'menu', 'sales', or the id another plugin gave its
 * own link.
 */
function cmb_nav_boot( $current ) {
	$links = array();
	if ( current_user_can( CMB_CAP_EDIT ) ) {
		$links[] = array(
			'id'    => 'menu',
			'label' => __( 'Menu board', 'concession-menu-board' ),
			'url'   => cmb_manage_url(),
		);
	}
	if ( current_user_can( CMB_CAP_SALES ) ) {
		$links[] = array(
			'id'    => 'sales',
			'label' => __( 'Sales tally', 'concession-menu-board' ),
			'url'   => cmb_sales_url(),
		);
	}
	/**
	 * Other plugins can add pages to the ☰ menu: Volunteer Sign Up adds
	 * "Volunteer check-in", Concession Inventory adds "Inventory", each only
	 * for users who can open it.
	 * Each link: array( 'id' => ..., 'label' => ..., 'url' => ... ).
	 */
	$links = array_values( (array) apply_filters( 'cmb_nav_links', $links, $current ) );
	// Logging out goes to the login page, and logging in comes back here.
	$here = cmb_manage_url();
	foreach ( $links as $link ) {
		if ( $current === $link['id'] ) {
			$here = $link['url'];
		}
	}
	return array(
		'current' => $current,
		'user'    => wp_get_current_user()->display_name,
		'links'   => $links,
		// It comes back escaped for HTML, and nav.js escapes it again.
		'logout'  => str_replace( '&amp;', '&', wp_logout_url( $here ) ),
	);
}

/**
 * <link>/<script> tags for the shared ☰ menu. The page puts CMBNav.button()
 * (or cmb_nav_button() from PHP) first in its header, on the left.
 */
function cmb_nav_assets( $current ) {
	$ver = rawurlencode( CMB_VERSION );
	echo '<link rel="stylesheet" href="' . esc_url( CMB_URL . 'assets/nav.css?ver=' . $ver ) . '">' . "\n";
	echo '<script>window.CMB_NAV = ' . wp_json_encode( cmb_nav_boot( $current ) ) . ';</script>' . "\n";
	echo '<script src="' . esc_url( CMB_URL . 'assets/nav.js?ver=' . $ver ) . '"></script>' . "\n"; // phpcs:ignore WordPress.WP.EnqueuedResources
}

/**
 * The ☰ button for a header printed by PHP; call cmb_nav_assets() first. Our
 * other plugins also check that this function exists to know the menu opens
 * from the left (0.12.0).
 */
function cmb_nav_button() {
	return '<script>document.write(window.CMBNav.button());</script>';
}

function cmb_output_manage_page() {
	header( 'Content-Type: text/html; charset=utf-8' );
	$boot = array(
		'api'      => rest_url( 'cmb/v1/' ),
		'mediaApi' => rest_url( 'wp/v2/media' ),
		'nonce'    => wp_create_nonce( 'wp_rest' ),
	);
	$css = CMB_URL . 'assets/manage.css?ver=' . rawurlencode( CMB_VERSION );
	$js  = CMB_URL . 'assets/manage.js?ver=' . rawurlencode( CMB_VERSION );
	$b   = cmb_brand();
	?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<meta name="theme-color" content="<?php echo esc_attr( $b['bg'] ); ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Menu Board">
<?php if ( $b['logo'] ) : ?>
<link rel="apple-touch-icon" href="<?php echo esc_url( $b['logo'] ); ?>">
<link rel="icon" href="<?php echo esc_url( $b['logo'] ); ?>">
<?php endif; ?>
<title><?php esc_html_e( 'Menu Board', 'concession-menu-board' ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( $css ); ?>">
<?php cmb_nav_assets( 'menu' ); ?>
<style>:root{--brand:<?php echo esc_html( $b['panel'] ); ?>;--brand-dark:<?php echo esc_html( $b['bg'] ); ?>;--soldout:<?php echo esc_html( $b['soldout'] ); ?>}</style>
</head>
<body>
<div id="app"><p class="loading"><?php esc_html_e( 'Loading…', 'concession-menu-board' ); ?></p></div>
<script>window.CMB_MANAGE = <?php echo wp_json_encode( $boot ); ?>;</script>
<script src="<?php echo esc_url( $js ); ?>"></script>
</body>
</html>
	<?php
}
