<?php
/**
 * wp-admin screens: item editor fields, item list columns, section order,
 * and Settings (Square connection + sync).
 */

defined( 'ABSPATH' ) || exit;

/* ------------------------------------------------------------------ */
/* Item editor                                                         */
/* ------------------------------------------------------------------ */

add_action(
	'add_meta_boxes_cmb_item',
	function () {
		add_meta_box( 'cmb_item_board', __( 'Board', 'concession-menu-board' ), 'cmb_render_item_box', 'cmb_item', 'normal', 'high' );
		add_meta_box( 'cmb_item_portrait', __( 'Portrait screen photo', 'concession-menu-board' ), 'cmb_render_portrait_box', 'cmb_item', 'side', 'low' );
	}
);

function cmb_render_portrait_box( $post ) {
	$pid = (int) get_post_meta( $post->ID, '_cmb_image_portrait_id', true );
	$src = $pid ? wp_get_attachment_image_url( $pid, 'medium' ) : '';
	?>
	<div class="cmb-media-field" data-multiple="0" data-library="image">
		<input type="hidden" name="cmb_image_portrait_id" value="<?php echo esc_attr( $pid ); ?>" class="cmb-media-ids" />
		<div class="cmb-media-preview"><?php if ( $src ) : ?><img src="<?php echo esc_url( $src ); ?>" style="max-width:100%;max-height:220px" alt="" /><?php endif; ?></div>
		<p><button type="button" class="button cmb-media-pick"><?php esc_html_e( 'Set portrait photo', 'concession-menu-board' ); ?></button>
		<button type="button" class="button-link cmb-media-clear"><?php esc_html_e( 'Remove', 'concession-menu-board' ); ?></button></p>
	</div>
	<p class="description"><?php esc_html_e( 'For vertical TVs. 1080px or wider, taller than wide. If empty, vertical TVs use the landscape photo.', 'concession-menu-board' ); ?></p>
	<?php
}

function cmb_render_item_box( $post ) {
	$item = cmb_get_item( $post );
	wp_nonce_field( 'cmb_save_item', 'cmb_item_nonce' );
	$price = ( $item && null !== $item['price_cents'] ) ? number_format( $item['price_cents'] / 100, 2, '.', '' ) : '';
	?>
	<table class="form-table" role="presentation">
		<tr>
			<th><label for="cmb_price"><?php esc_html_e( 'Price ($)', 'concession-menu-board' ); ?></label></th>
			<td>
				<input type="number" step="0.01" min="0" id="cmb_price" name="cmb_price" value="<?php echo esc_attr( $price ); ?>" class="small-text" />
				<p class="description"><?php esc_html_e( 'Leave blank to show no price.', 'concession-menu-board' ); ?></p>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Status', 'concession-menu-board' ); ?></th>
			<td>
				<label><input type="checkbox" name="cmb_sold_out" value="1" <?php checked( $item && $item['sold_out'] ); ?> /> <?php esc_html_e( 'Sold out', 'concession-menu-board' ); ?></label><br />
				<label><input type="checkbox" name="cmb_hidden" value="1" <?php checked( $item && $item['hidden'] ); ?> /> <?php esc_html_e( 'Hide from the board', 'concession-menu-board' ); ?></label>
			</td>
		</tr>
		<?php if ( $item && 'square' === $item['source'] ) : ?>
		<tr>
			<th><?php esc_html_e( 'From Square', 'concession-menu-board' ); ?></th>
			<td>
				<p>
					<?php
					printf(
						/* translators: 1: Square name, 2: Square price */
						esc_html__( 'Square name: %1$s. Square price: %2$s.', 'concession-menu-board' ),
						'<strong>' . esc_html( $item['square_name'] ) . '</strong>',
						'<strong>' . esc_html( null === $item['square_price_cents'] ? __( 'none', 'concession-menu-board' ) : cmb_format_price( $item['square_price_cents'] ) ) . '</strong>'
					);
					?>
				</p>
				<?php if ( $item['square_removed'] ) : ?>
					<p><strong><?php esc_html_e( 'This item is no longer in Square at the chosen locations, so it is off the board.', 'concession-menu-board' ); ?></strong></p>
				<?php endif; ?>
				<?php if ( $item['name_override'] ) : ?>
					<label><input type="checkbox" name="cmb_reset_name" value="1" /> <?php esc_html_e( 'Go back to the Square name', 'concession-menu-board' ); ?></label><br />
				<?php endif; ?>
				<?php if ( $item['price_override'] ) : ?>
					<label><input type="checkbox" name="cmb_reset_price" value="1" /> <?php esc_html_e( 'Go back to the Square price', 'concession-menu-board' ); ?></label>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'Changing the name or price here keeps your change; future syncs will not overwrite it.', 'concession-menu-board' ); ?></p>
			</td>
		</tr>
		<?php endif; ?>
	</table>
	<?php
}

add_action(
	'save_post_cmb_item',
	function ( $post_id, $post ) {
		if ( ! isset( $_POST['cmb_item_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['cmb_item_nonce'] ), 'cmb_save_item' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( CMB_CAP_EDIT ) ) {
			return;
		}

		$source = get_post_meta( $post_id, '_cmb_source', true );
		if ( ! $source ) {
			update_post_meta( $post_id, '_cmb_source', 'local' );
			$source = 'local';
		}

		$raw   = isset( $_POST['cmb_price'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['cmb_price'] ) ) ) : '';
		$price = '' === $raw ? '' : (int) round( max( 0, (float) $raw ) * 100 );

		update_post_meta( $post_id, '_cmb_sold_out', empty( $_POST['cmb_sold_out'] ) ? 0 : 1 );
		if ( isset( $_POST['cmb_image_portrait_id'] ) ) {
			$pid = absint( $_POST['cmb_image_portrait_id'] );
			update_post_meta( $post_id, '_cmb_image_portrait_id', ( $pid && wp_attachment_is_image( $pid ) ) ? $pid : 0 );
		}
		update_post_meta( $post_id, '_cmb_hidden', empty( $_POST['cmb_hidden'] ) ? 0 : 1 );

		if ( 'square' !== $source ) {
			update_post_meta( $post_id, '_cmb_price_cents', $price );
			return;
		}

		$square_name  = (string) get_post_meta( $post_id, '_cmb_square_name', true );
		$square_price = get_post_meta( $post_id, '_cmb_square_price_cents', true );
		$square_price = '' === $square_price ? '' : (int) $square_price;

		if ( ! empty( $_POST['cmb_reset_price'] ) ) {
			$price = $square_price;
		}
		update_post_meta( $post_id, '_cmb_price_cents', $price );
		update_post_meta( $post_id, '_cmb_price_override', $price !== $square_price ? 1 : 0 );

		$title = $post->post_title;
		if ( ! empty( $_POST['cmb_reset_name'] ) && '' !== $square_name ) {
			global $wpdb;
			// Direct update avoids re-triggering save_post.
			$wpdb->update( $wpdb->posts, array( 'post_title' => $square_name ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( $post_id );
			$title = $square_name;
		}
		update_post_meta( $post_id, '_cmb_name_override', $title !== $square_name ? 1 : 0 );
	},
	20,
	2
);

/* ------------------------------------------------------------------ */
/* Item list                                                           */
/* ------------------------------------------------------------------ */

add_filter(
	'manage_cmb_item_posts_columns',
	function ( $cols ) {
		$new = array();
		foreach ( $cols as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['cmb_price']  = __( 'Price', 'concession-menu-board' );
				$new['cmb_status'] = __( 'Status', 'concession-menu-board' );
				$new['cmb_source'] = __( 'Source', 'concession-menu-board' );
			}
		}
		unset( $new['date'] );
		return $new;
	}
);

add_action(
	'manage_cmb_item_posts_custom_column',
	function ( $col, $post_id ) {
		$item = cmb_get_item( $post_id );
		if ( ! $item ) {
			return;
		}
		switch ( $col ) {
			case 'cmb_price':
				echo esc_html( null === $item['price_cents'] ? '—' : cmb_format_price( $item['price_cents'] ) );
				if ( $item['price_override'] ) {
					echo ' <span title="' . esc_attr__( 'Local price, differs from Square', 'concession-menu-board' ) . '">✎</span>';
				}
				break;
			case 'cmb_status':
				if ( $item['square_removed'] ) {
					esc_html_e( 'Removed from Square', 'concession-menu-board' );
				} elseif ( $item['hidden'] ) {
					esc_html_e( 'Hidden', 'concession-menu-board' );
				} elseif ( $item['sold_out'] ) {
					echo '<strong style="color:#b32d2e">' . esc_html__( 'Sold out', 'concession-menu-board' ) . '</strong>';
				} else {
					echo '<span style="color:#008a20">' . esc_html__( 'On board', 'concession-menu-board' ) . '</span>';
				}
				break;
			case 'cmb_source':
				echo esc_html( 'square' === $item['source'] ? 'Square' : __( 'Added here', 'concession-menu-board' ) );
				if ( $item['name_override'] && '' !== $item['square_name'] ) {
					/* translators: %s: item name in Square */
					echo '<br /><small>' . esc_html( sprintf( __( 'Square name: %s', 'concession-menu-board' ), $item['square_name'] ) ) . '</small>';
				}
				break;
		}
	},
	10,
	2
);

// Simple status filter above the list.
add_action(
	'restrict_manage_posts',
	function ( $post_type ) {
		if ( 'cmb_item' !== $post_type ) {
			return;
		}
		$current = isset( $_GET['cmb_status'] ) ? sanitize_key( $_GET['cmb_status'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$options = array(
			''         => __( 'All statuses', 'concession-menu-board' ),
			'board'    => __( 'On board', 'concession-menu-board' ),
			'hidden'   => __( 'Hidden', 'concession-menu-board' ),
			'sold_out' => __( 'Sold out', 'concession-menu-board' ),
			'removed'  => __( 'Removed from Square', 'concession-menu-board' ),
		);
		echo '<select name="cmb_status">';
		foreach ( $options as $value => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $current, $value, false ), esc_html( $label ) );
		}
		echo '</select>';
	}
);

add_action(
	'pre_get_posts',
	function ( $query ) {
		if ( ! $query->is_main_query() || 'cmb_item' !== $query->get( 'post_type' ) ) {
			return;
		}
		$status = isset( $_GET['cmb_status'] ) ? sanitize_key( $_GET['cmb_status'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$not    = function ( $key ) {
			return array(
				'relation' => 'OR',
				array(
					'key'     => $key,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'   => $key,
					'value' => '0',
				),
			);
		};
		$on = function ( $key ) {
			return array(
				'key'   => $key,
				'value' => '1',
			);
		};
		switch ( $status ) {
			case 'board':
				$query->set( 'meta_query', array( $not( '_cmb_hidden' ), $not( '_cmb_square_removed' ) ) );
				break;
			case 'hidden':
				$query->set( 'meta_query', array( $on( '_cmb_hidden' ), $not( '_cmb_square_removed' ) ) );
				break;
			case 'sold_out':
				$query->set( 'meta_query', array( $on( '_cmb_sold_out' ) ) );
				break;
			case 'removed':
				$query->set( 'meta_query', array( $on( '_cmb_square_removed' ) ) );
				break;
		}
		if ( ! $query->get( 'orderby' ) ) {
			$query->set(
				'orderby',
				array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				)
			);
		}
	}
);

/* ------------------------------------------------------------------ */
/* Section order                                                       */
/* ------------------------------------------------------------------ */

add_action(
	'cmb_category_add_form_fields',
	function () {
		?>
		<div class="form-field">
			<label for="cmb_order"><?php esc_html_e( 'Board order', 'concession-menu-board' ); ?></label>
			<input type="number" name="cmb_order" id="cmb_order" value="0" />
			<p><?php esc_html_e( 'Lower numbers show first on the board.', 'concession-menu-board' ); ?></p>
		</div>
		<?php
	}
);

add_action(
	'cmb_category_edit_form_fields',
	function ( $term ) {
		?>
		<tr class="form-field">
			<th><label for="cmb_order"><?php esc_html_e( 'Board order', 'concession-menu-board' ); ?></label></th>
			<td>
				<input type="number" name="cmb_order" id="cmb_order" value="<?php echo esc_attr( (int) get_term_meta( $term->term_id, 'cmb_order', true ) ); ?>" />
				<p class="description"><?php esc_html_e( 'Lower numbers show first on the board.', 'concession-menu-board' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th><label for="cmb_merge_into"><?php esc_html_e( 'Merge into', 'concession-menu-board' ); ?></label></th>
			<td>
				<select name="cmb_merge_into" id="cmb_merge_into">
					<option value=""><?php esc_html_e( '— Keep as its own section —', 'concession-menu-board' ); ?></option>
					<?php foreach ( cmb_get_categories() as $cat ) : ?>
						<?php if ( (int) $cat['id'] !== (int) $term->term_id ) : ?>
							<option value="<?php echo esc_attr( $cat['id'] ); ?>"><?php echo esc_html( $cat['name'] ); ?></option>
						<?php endif; ?>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'Moves every item in this section to the one you pick and removes this section. New items from Square in the same category will go there too. Square itself is not changed.', 'concession-menu-board' ); ?></p>
			</td>
		</tr>
		<?php
	}
);

add_action(
	'edited_cmb_category',
	function ( $term_id ) {
		// Nonce is checked by core's term form handler before this hook runs.
		$into = isset( $_POST['cmb_merge_into'] ) ? absint( $_POST['cmb_merge_into'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $into || ! current_user_can( CMB_CAP_EDIT ) ) {
			return;
		}
		$moved = cmb_merge_sections( $term_id, $into );
		if ( ! is_wp_error( $moved ) ) {
			wp_safe_redirect( admin_url( 'edit-tags.php?taxonomy=cmb_category&post_type=cmb_item&cmb_merged=' . (int) $moved ) );
			exit;
		}
	},
	20
);

add_action(
	'admin_notices',
	function () {
		if ( isset( $_GET['cmb_merged'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			/* translators: %d: number of items */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( __( 'Sections merged. %d item(s) moved.', 'concession-menu-board' ), absint( $_GET['cmb_merged'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
	}
);

$cmb_save_term_order = function ( $term_id ) {
	// Nonce is checked by core's term form handler before these hooks run.
	if ( isset( $_POST['cmb_order'] ) && current_user_can( CMB_CAP_EDIT ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		update_term_meta( $term_id, 'cmb_order', (int) $_POST['cmb_order'] ); // phpcs:ignore WordPress.Security.NonceVerification
		cmb_bump_version();
	}
};
add_action( 'created_cmb_category', $cmb_save_term_order );
add_action( 'edited_cmb_category', $cmb_save_term_order );

add_filter(
	'manage_edit-cmb_category_columns',
	function ( $cols ) {
		$cols['cmb_order'] = __( 'Board order', 'concession-menu-board' );
		return $cols;
	}
);
add_filter(
	'manage_cmb_category_custom_column',
	function ( $out, $col, $term_id ) {
		return 'cmb_order' === $col ? (string) (int) get_term_meta( $term_id, 'cmb_order', true ) : $out;
	},
	10,
	3
);

/* ------------------------------------------------------------------ */
/* Settings                                                            */
/* ------------------------------------------------------------------ */

add_action(
	'admin_menu',
	function () {
		add_submenu_page(
			'edit.php?post_type=cmb_item',
			__( 'Menu Board Settings', 'concession-menu-board' ),
			__( 'Settings', 'concession-menu-board' ),
			CMB_CAP_MANAGE,
			'cmb-settings',
			'cmb_render_settings_page'
		);
	}
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'cmb_settings_group',
			'cmb_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'cmb_sanitize_settings',
			)
		);
	}
);

// options.php checks manage_options by default; let cmb_manage users save.
add_filter(
	'option_page_capability_cmb_settings_group',
	function () {
		return CMB_CAP_MANAGE;
	}
);

function cmb_sanitize_settings( $input ) {
	$old = cmb_settings();
	$out = array();

	// Blank token field = keep the saved token (it is never echoed back).
	$token               = isset( $input['access_token'] ) ? trim( sanitize_text_field( $input['access_token'] ) ) : '';
	$out['access_token'] = '' !== $token ? $token : $old['access_token'];
	if ( ! empty( $input['clear_token'] ) ) {
		$out['access_token'] = '';
	}
	$out['environment']        = ( isset( $input['environment'] ) && 'sandbox' === $input['environment'] ) ? 'sandbox' : 'production';
	$out['location_ids']       = array_values( array_map( 'sanitize_text_field', isset( $input['location_ids'] ) ? (array) $input['location_ids'] : array() ) );
	$out['board_category_ids'] = array_values( array_map( 'sanitize_text_field', isset( $input['board_category_ids'] ) ? (array) $input['board_category_ids'] : array() ) );
	$out['skip_patterns']      = isset( $input['skip_patterns'] ) ? sanitize_textarea_field( $input['skip_patterns'] ) : '';
	$out['auto_sync']          = empty( $input['auto_sync'] ) ? 0 : 1;
	$out['sales_for_editors']  = empty( $input['sales_for_editors'] ) ? 0 : 1;
	$key_action                = isset( $input['sales_key_action'] ) ? sanitize_key( $input['sales_key_action'] ) : '';
	$out['sales_key']          = $old['sales_key'];
	if ( 'new' === $key_action ) {
		$out['sales_key'] = wp_generate_password( 32, false, false );
	} elseif ( 'off' === $key_action ) {
		$out['sales_key'] = '';
	}
	$out['payment_label']      = isset( $input['payment_label'] ) ? sanitize_text_field( $input['payment_label'] ) : $old['payment_label'];
	$out['payment_types']      = isset( $input['payment_types'] ) ? sanitize_textarea_field( $input['payment_types'] ) : $old['payment_types'];
	$out['brand_logo_id']      = isset( $input['brand_logo_id'] ) ? absint( $input['brand_logo_id'] ) : $old['brand_logo_id'];
	$out['closed_image_id']    = isset( $input['closed_image_id'] ) ? absint( $input['closed_image_id'] ) : ( isset( $old['closed_image_id'] ) ? $old['closed_image_id'] : 0 );
	foreach ( array( 'brand_bg', 'brand_panel', 'brand_text', 'brand_accent', 'brand_soldout' ) as $key ) {
		$color       = isset( $input[ $key ] ) ? sanitize_hex_color( $input[ $key ] ) : '';
		$out[ $key ] = $color ? $color : $old[ $key ];
	}

	if ( $out['access_token'] !== $old['access_token'] || $out['environment'] !== $old['environment'] ) {
		delete_transient( 'cmb_square_lookup' );
	}
	return $out;
}

add_action(
	'update_option_cmb_settings',
	function () {
		cmb_schedule_sync();
		cmb_bump_version();
	}
);

/**
 * Locations and categories from Square for the settings form (cached 10 min).
 */
function cmb_square_lookup() {
	$cached = get_transient( 'cmb_square_lookup' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$locations = cmb_square_locations();
	if ( is_wp_error( $locations ) ) {
		return $locations;
	}
	$categories = array();
	$cursor     = null;
	$pages      = 0;
	do {
		$query = array( 'types' => 'CATEGORY' );
		if ( $cursor ) {
			$query['cursor'] = $cursor;
		}
		$body = cmb_square_get( '/v2/catalog/list', $query );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		foreach ( isset( $body['objects'] ) ? $body['objects'] : array() as $obj ) {
			if ( empty( $obj['is_deleted'] ) && ! empty( $obj['category_data']['name'] ) ) {
				$categories[ $obj['id'] ] = $obj['category_data']['name'];
			}
		}
		$cursor = isset( $body['cursor'] ) ? $body['cursor'] : null;
		$pages++;
	} while ( $cursor && $pages < 20 );
	asort( $categories, SORT_NATURAL | SORT_FLAG_CASE );

	$lookup = array(
		'locations'  => $locations,
		'categories' => $categories,
	);
	set_transient( 'cmb_square_lookup', $lookup, 10 * MINUTE_IN_SECONDS );
	return $lookup;
}

add_action(
	'admin_post_cmb_sync_now',
	function () {
		if ( ! current_user_can( CMB_CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'concession-menu-board' ), 403 );
		}
		check_admin_referer( 'cmb_sync_now' );
		cmb_run_square_sync();
		wp_safe_redirect( admin_url( 'edit.php?post_type=cmb_item&page=cmb-settings&cmb_synced=1' ) );
		exit;
	}
);

function cmb_render_settings_page() {
	if ( ! current_user_can( CMB_CAP_MANAGE ) ) {
		return;
	}
	$settings     = cmb_settings();
	$const_token  = defined( 'CMB_SQUARE_ACCESS_TOKEN' ) && CMB_SQUARE_ACCESS_TOKEN;
	$has_token    = '' !== cmb_square_token();
	$lookup       = $has_token ? cmb_square_lookup() : null;
	$last         = get_option( 'cmb_last_sync' );
	$rest_base    = rest_url( 'cmb/v1/' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Menu Board Settings', 'concession-menu-board' ); ?></h1>

		<?php if ( is_array( $last ) ) : ?>
			<div class="notice <?php echo ! empty( $last['ok'] ) ? 'notice-success' : 'notice-error'; ?>">
				<p>
					<strong><?php esc_html_e( 'Last Square sync:', 'concession-menu-board' ); ?></strong>
					<?php echo esc_html( isset( $last['time'] ) ? get_date_from_gmt( $last['time'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '' ); ?>.
					<?php echo esc_html( $last['message'] ); ?>
				</p>
			</div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:1em 0">
			<input type="hidden" name="action" value="cmb_sync_now" />
			<?php wp_nonce_field( 'cmb_sync_now' ); ?>
			<?php submit_button( __( 'Sync from Square now', 'concession-menu-board' ), 'secondary', 'submit', false, $has_token ? array() : array( 'disabled' => 'disabled' ) ); ?>
		</form>

		<form method="post" action="options.php">
			<?php settings_fields( 'cmb_settings_group' ); ?>
			<h2><?php esc_html_e( 'Square connection', 'concession-menu-board' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th><label for="cmb_token"><?php esc_html_e( 'Access token', 'concession-menu-board' ); ?></label></th>
					<td>
						<?php if ( $const_token ) : ?>
							<p><?php esc_html_e( 'Set in wp-config.php (CMB_SQUARE_ACCESS_TOKEN).', 'concession-menu-board' ); ?></p>
						<?php else : ?>
							<input type="password" id="cmb_token" name="cmb_settings[access_token]" value="" class="regular-text" autocomplete="off"
								placeholder="<?php echo esc_attr( $has_token ? __( 'Saved. Type a new one to replace it.', 'concession-menu-board' ) : '' ); ?>" />
							<?php if ( $has_token ) : ?>
								<label><input type="checkbox" name="cmb_settings[clear_token]" value="1" /> <?php esc_html_e( 'Remove saved token', 'concession-menu-board' ); ?></label>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'From the Square Developer Dashboard. Read-only access is enough (ITEMS_READ, MERCHANT_PROFILE_READ). For better security, define CMB_SQUARE_ACCESS_TOKEN in wp-config.php instead.', 'concession-menu-board' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Environment', 'concession-menu-board' ); ?></th>
					<td>
						<label><input type="radio" name="cmb_settings[environment]" value="production" <?php checked( $settings['environment'], 'production' ); ?> /> <?php esc_html_e( 'Production', 'concession-menu-board' ); ?></label>
						&nbsp; <label><input type="radio" name="cmb_settings[environment]" value="sandbox" <?php checked( $settings['environment'], 'sandbox' ); ?> /> <?php esc_html_e( 'Sandbox (testing)', 'concession-menu-board' ); ?></label>
					</td>
				</tr>
				<?php if ( is_wp_error( $lookup ) ) : ?>
				<tr>
					<th></th>
					<td><div class="notice notice-error inline"><p><?php echo esc_html( $lookup->get_error_message() ); ?></p></div></td>
				</tr>
				<?php endif; ?>
				<tr>
					<th><?php esc_html_e( 'Locations', 'concession-menu-board' ); ?></th>
					<td>
						<?php if ( is_array( $lookup ) && $lookup['locations'] ) : ?>
							<?php foreach ( $lookup['locations'] as $loc ) : ?>
								<label style="display:block"><input type="checkbox" name="cmb_settings[location_ids][]" value="<?php echo esc_attr( $loc['id'] ); ?>" <?php checked( in_array( $loc['id'], (array) $settings['location_ids'], true ) ); ?> /> <?php echo esc_html( $loc['name'] ); ?></label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Only items sold at these locations are pulled in. None checked = every location.', 'concession-menu-board' ); ?></p>
						<?php else : ?>
							<p class="description"><?php esc_html_e( 'Save a token to choose locations.', 'concession-menu-board' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Start on the board', 'concession-menu-board' ); ?></th>
					<td>
						<?php if ( is_array( $lookup ) && $lookup['categories'] ) : ?>
							<?php foreach ( $lookup['categories'] as $cat_id => $cat_name ) : ?>
								<label style="display:inline-block;min-width:14em"><input type="checkbox" name="cmb_settings[board_category_ids][]" value="<?php echo esc_attr( $cat_id ); ?>" <?php checked( in_array( $cat_id, (array) $settings['board_category_ids'], true ) ); ?> /> <?php echo esc_html( $cat_name ); ?></label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'New items in these Square categories go straight onto the board. New items in other categories (or none) are added hidden, ready to switch on. Existing items are not changed.', 'concession-menu-board' ); ?></p>
						<?php else : ?>
							<p class="description"><?php esc_html_e( 'Save a token to choose categories.', 'concession-menu-board' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th><label for="cmb_skip"><?php esc_html_e( 'Ignore items starting with', 'concession-menu-board' ); ?></label></th>
					<td>
						<textarea id="cmb_skip" name="cmb_settings[skip_patterns]" rows="3" class="regular-text"><?php echo esc_textarea( $settings['skip_patterns'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One per line. Items whose names start with these are never pulled in (for example volunteer comp items).', 'concession-menu-board' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Automatic sync', 'concession-menu-board' ); ?></th>
					<td><label><input type="checkbox" name="cmb_settings[auto_sync]" value="1" <?php checked( $settings['auto_sync'] ); ?> /> <?php esc_html_e( 'Pull from Square every hour', 'concession-menu-board' ); ?></label></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Sales tally', 'concession-menu-board' ); ?></th>
					<td>
						<p><a href="<?php echo esc_url( cmb_sales_url() ); ?>" target="_blank"><?php echo esc_html( cmb_sales_url() ); ?></a></p>
						<label><input type="checkbox" name="cmb_settings[sales_for_editors]" value="1" <?php checked( $settings['sales_for_editors'] ); ?> /> <?php esc_html_e( 'Menu Editors (volunteers) can see sales too', 'concession-menu-board' ); ?></label>
						<p class="description"><?php esc_html_e( 'A live running total of today\'s sales from Square, for a phone, tablet or computer. Administrators can always see it. It only reads from Square.', 'concession-menu-board' ); ?></p>
						<h4 style="margin:1.2em 0 .4em"><?php esc_html_e( 'Link that works without logging in', 'concession-menu-board' ); ?></h4>
						<?php if ( $settings['sales_key'] ) : ?>
							<p><input type="text" readonly class="large-text code" id="cmb_sales_secret" value="<?php echo esc_attr( cmb_sales_secret_url() ); ?>" onclick="this.select()" />
							<button type="button" class="button" onclick="var i=document.getElementById('cmb_sales_secret');i.select();navigator.clipboard&&navigator.clipboard.writeText(i.value);this.textContent='<?php echo esc_js( __( 'Copied', 'concession-menu-board' ) ); ?>';"><?php esc_html_e( 'Copy', 'concession-menu-board' ); ?></button></p>
							<p class="description"><?php esc_html_e( 'Anyone who has this link can see sales, in any browser, without a login. It is not linked anywhere on the website and search engines are told not to list it. Share it only with people who should see sales.', 'concession-menu-board' ); ?></p>
							<p>
								<button type="submit" class="button" name="cmb_settings[sales_key_action]" value="new" onclick="return confirm('<?php echo esc_js( __( 'Make a new link? The current link stops working right away.', 'concession-menu-board' ) ); ?>');"><?php esc_html_e( 'Make a new link (old one stops working)', 'concession-menu-board' ); ?></button>
								<button type="submit" class="button" name="cmb_settings[sales_key_action]" value="off"><?php esc_html_e( 'Turn off the link', 'concession-menu-board' ); ?></button>
							</p>
						<?php else : ?>
							<p class="description"><?php esc_html_e( 'Off. Turn it on to get a private link with a long secret code that opens the sales tally in any browser without a login.', 'concession-menu-board' ); ?></p>
							<p><button type="submit" class="button" name="cmb_settings[sales_key_action]" value="new"><?php esc_html_e( 'Turn on the no-login link', 'concession-menu-board' ); ?></button></p>
						<?php endif; ?>
					</td>
				</tr>
			</table>
			<h2><?php esc_html_e( 'Look of the screens', 'concession-menu-board' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th><?php esc_html_e( 'Logo', 'concession-menu-board' ); ?></th>
					<td>
						<?php $logo_url = $settings['brand_logo_id'] ? wp_get_attachment_image_url( (int) $settings['brand_logo_id'], 'medium' ) : ''; ?>
						<div class="cmb-media-field" data-multiple="0" data-library="image">
							<input type="hidden" name="cmb_settings[brand_logo_id]" value="<?php echo esc_attr( (int) $settings['brand_logo_id'] ); ?>" class="cmb-media-ids" />
							<div class="cmb-media-preview"><?php if ( $logo_url ) : ?><img src="<?php echo esc_url( $logo_url ); ?>" style="max-height:80px;background:#333;padding:6px" alt="" /><?php endif; ?></div>
							<button type="button" class="button cmb-media-pick"><?php esc_html_e( 'Choose logo', 'concession-menu-board' ); ?></button>
							<button type="button" class="button-link cmb-media-clear"><?php esc_html_e( 'Remove', 'concession-menu-board' ); ?></button>
						</div>
						<p class="description"><?php esc_html_e( 'A PNG with a transparent background looks best.', 'concession-menu-board' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( '"Closed" picture', 'concession-menu-board' ); ?></th>
					<td>
						<?php $closed_url = $settings['closed_image_id'] ? wp_get_attachment_image_url( (int) $settings['closed_image_id'], 'medium' ) : ''; ?>
						<div class="cmb-media-field" data-multiple="0" data-library="image">
							<input type="hidden" name="cmb_settings[closed_image_id]" value="<?php echo esc_attr( (int) $settings['closed_image_id'] ); ?>" class="cmb-media-ids" />
							<div class="cmb-media-preview"><img src="<?php echo esc_url( $closed_url ? $closed_url : CMB_URL . 'assets/closed-sign.webp' ); ?>" style="max-height:80px;background:#000;padding:6px" alt="" /></div>
							<button type="button" class="button cmb-media-pick"><?php esc_html_e( 'Choose picture', 'concession-menu-board' ); ?></button>
							<button type="button" class="button-link cmb-media-clear"><?php esc_html_e( 'Use the built-in sign', 'concession-menu-board' ); ?></button>
						</div>
						<p class="description"><?php esc_html_e( 'Shown on the menu TVs, as big as it fits on black, when someone taps "Show Closed on the screens" on the phone page. Photo TVs show the logo.', 'concession-menu-board' ); ?></p>
					</td>
				</tr>
				<?php
				$colors = array(
					'brand_bg'      => __( 'Background', 'concession-menu-board' ),
					'brand_panel'   => __( 'Section boxes', 'concession-menu-board' ),
					'brand_text'    => __( 'Text', 'concession-menu-board' ),
					'brand_accent'  => __( 'Headings and accents', 'concession-menu-board' ),
					'brand_soldout' => __( 'Sold out label', 'concession-menu-board' ),
				);
				foreach ( $colors as $key => $label ) :
					?>
				<tr>
					<th><label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
					<td><input type="text" class="cmb-color" id="<?php echo esc_attr( $key ); ?>" name="cmb_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>" /></td>
				</tr>
				<?php endforeach; ?>
				<tr>
					<th><label for="cmb_payment_types"><?php esc_html_e( 'Payment types', 'concession-menu-board' ); ?></label></th>
					<td>
						<input type="text" name="cmb_settings[payment_label]" value="<?php echo esc_attr( $settings['payment_label'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'We accept', 'concession-menu-board' ); ?>" />
						<br /><textarea id="cmb_payment_types" name="cmb_settings[payment_types]" rows="4" class="regular-text" placeholder="Cash&#10;Credit &amp; Debit&#10;Apple Pay&#10;Google Pay"><?php echo esc_textarea( $settings['payment_types'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One per line. Shown in a bar along the bottom of every menu screen. Leave empty for no bar.', 'concession-menu-board' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<h2><?php esc_html_e( 'Screen data feed', 'concession-menu-board' ); ?></h2>
		<p><?php esc_html_e( 'Display screens read the menu from:', 'concession-menu-board' ); ?> <code><?php echo esc_html( $rest_base . 'menu' ); ?></code></p>
	</div>
	<?php
}
