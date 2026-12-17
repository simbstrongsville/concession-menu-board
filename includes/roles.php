<?php
/**
 * Roles and capabilities.
 *
 * Menu Editor: can change menu items (sold out, price, add/remove) and upload
 * media, but cannot touch the rest of the site.
 */

defined( 'ABSPATH' ) || exit;

function cmb_install_roles() {
	$editor_caps = array(
		'read'         => true,
		'upload_files' => true,
		CMB_CAP_EDIT   => true,
	);

	remove_role( 'cmb_menu_editor' );
	add_role( 'cmb_menu_editor', __( 'Menu Editor', 'concession-menu-board' ), $editor_caps );

	foreach ( array( 'administrator' ) as $role_name ) {
		$role = get_role( $role_name );
		if ( $role ) {
			$role->add_cap( CMB_CAP_EDIT );
			$role->add_cap( CMB_CAP_MANAGE );
			$role->add_cap( CMB_CAP_SALES );
		}
	}

	// Site editors can run the board too, but not change Square settings.
	$editor = get_role( 'editor' );
	if ( $editor ) {
		$editor->add_cap( CMB_CAP_EDIT );
	}
}

// Re-install roles when the plugin is updated without re-activation.
add_action(
	'admin_init',
	function () {
		if ( get_option( 'cmb_roles_version' ) !== CMB_VERSION ) {
			cmb_install_roles();
			update_option( 'cmb_roles_version', CMB_VERSION );
		}
	}
);
