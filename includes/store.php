<?php
/**
 * Menu payload and change tracking.
 *
 * Every change to an item, section or setting bumps "cmb_version". Screens
 * poll /cmb/v1/version (tiny, cheap) and fetch the full menu only when the
 * version changes, so updates show within seconds without a page reload.
 */

defined( 'ABSPATH' ) || exit;

function cmb_get_version() {
	$version = get_option( 'cmb_version' );
	if ( ! $version ) {
		$version = cmb_bump_version();
	}
	return (string) $version;
}

/**
 * Mark the menu as changed. Suppressed while a bulk operation (like a Square
 * sync) is running; the operation bumps once when it finishes.
 */
function cmb_bump_version() {
	if ( ! empty( $GLOBALS['cmb_suspend_bump'] ) ) {
		$GLOBALS['cmb_pending_bump'] = true;
		return get_option( 'cmb_version' );
	}
	$version = sprintf( '%d-%s', time(), wp_generate_password( 6, false, false ) );
	update_option( 'cmb_version', $version, true );
	update_option( 'cmb_updated_at', gmdate( 'c' ), false );
	return $version;
}

function cmb_suspend_bumps() {
	$GLOBALS['cmb_suspend_bump'] = ( isset( $GLOBALS['cmb_suspend_bump'] ) ? (int) $GLOBALS['cmb_suspend_bump'] : 0 ) + 1;
}

function cmb_resume_bumps() {
	$GLOBALS['cmb_suspend_bump'] = max( 0, (int) $GLOBALS['cmb_suspend_bump'] - 1 );
	if ( 0 === $GLOBALS['cmb_suspend_bump'] && ! empty( $GLOBALS['cmb_pending_bump'] ) ) {
		$GLOBALS['cmb_pending_bump'] = false;
		cmb_bump_version();
	}
}

// Anything that changes what a screen shows bumps the version.
add_action( 'save_post_cmb_item', 'cmb_bump_version' );
add_action(
	'deleted_post',
	function ( $post_id, $post = null ) {
		if ( $post && 'cmb_item' === $post->post_type ) {
			cmb_bump_version();
		}
	},
	10,
	2
);
add_action(
	'trashed_post',
	function ( $post_id ) {
		if ( 'cmb_item' === get_post_type( $post_id ) ) {
			cmb_bump_version();
		}
	}
);
foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $cmb_hook ) {
	add_action(
		$cmb_hook,
		function ( $meta_id, $post_id, $meta_key ) {
			if ( is_string( $meta_key ) && ( 0 === strpos( $meta_key, '_cmb_' ) || '_thumbnail_id' === $meta_key ) && 'cmb_item' === get_post_type( $post_id ) ) {
				cmb_bump_version();
			}
		},
		10,
		3
	);
}
foreach ( array( 'created_cmb_category', 'edited_cmb_category', 'delete_cmb_category' ) as $cmb_hook ) {
	add_action( $cmb_hook, 'cmb_bump_version' );
}
add_action(
	'set_object_terms',
	function ( $object_id, $terms, $tt_ids, $taxonomy ) {
		if ( 'cmb_category' === $taxonomy ) {
			cmb_bump_version();
		}
	},
	10,
	4
);

/**
 * All menu sections in board order.
 */
function cmb_get_categories() {
	$terms = get_terms(
		array(
			'taxonomy'   => 'cmb_category',
			'hide_empty' => false,
		)
	);
	if ( is_wp_error( $terms ) ) {
		return array();
	}
	$out = array();
	foreach ( $terms as $term ) {
		$out[] = array(
			'id'    => (int) $term->term_id,
			'name'  => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
			'slug'  => $term->slug,
			'order' => (int) get_term_meta( $term->term_id, 'cmb_order', true ),
		);
	}
	usort(
		$out,
		function ( $a, $b ) {
			return array( $a['order'], $a['name'] ) <=> array( $b['order'], $b['name'] );
		}
	);
	return $out;
}

/**
 * All items, sorted by menu_order then name.
 *
 * @param bool $include_hidden Include items that are off the board.
 */
function cmb_get_items( $include_hidden = false ) {
	$posts = get_posts(
		array(
			'post_type'        => 'cmb_item',
			'post_status'      => 'publish',
			'posts_per_page'   => -1,
			'orderby'          => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'no_found_rows'    => true,
			'suppress_filters' => true,
		)
	);
	$items = array();
	foreach ( $posts as $post ) {
		$item = cmb_get_item( $post );
		if ( ! $include_hidden && ( $item['hidden'] || $item['square_removed'] ) ) {
			continue;
		}
		$items[] = $item;
	}
	return $items;
}

/**
 * The payload the screens render: sections with their visible items.
 */
function cmb_build_menu() {
	$categories = cmb_get_categories();
	$by_cat     = array();
	$uncat      = array();

	foreach ( cmb_get_items( false ) as $item ) {
		$public = array(
			'id'            => $item['id'],
			'name'          => $item['name'],
			'description'   => $item['description'],
			'price_cents'   => $item['price_cents'],
			'price_display' => cmb_format_price( $item['price_cents'] ),
			'sold_out'      => $item['sold_out'],
			'image'         => $item['image'],
			'image_portrait' => $item['image_portrait'],
			'image_tile'    => $item['image_tile'],
		);
		if ( $item['category_id'] ) {
			$by_cat[ $item['category_id'] ][] = $public;
		} else {
			$uncat[] = $public;
		}
	}

	$sections = array();
	foreach ( $categories as $cat ) {
		if ( empty( $by_cat[ $cat['id'] ] ) ) {
			continue;
		}
		$cat['items'] = $by_cat[ $cat['id'] ];
		$sections[]   = $cat;
	}
	if ( $uncat ) {
		$sections[] = array(
			'id'    => 0,
			'name'  => __( 'More', 'concession-menu-board' ),
			'slug'  => 'more',
			'order' => PHP_INT_MAX,
			'items' => $uncat,
		);
	}

	return array(
		'version'    => cmb_get_version(),
		'updated_at' => get_option( 'cmb_updated_at' ),
		'sections'   => $sections,
	);
}

/**
 * Apply a set of changes to an item. Shared by the REST API and wp-admin.
 *
 * Accepted keys: name, description, price_cents, sold_out, hidden, order,
 * category_id, image_id / image_portrait_id (0 = remove), reset_name, reset_price.
 *
 * @return array|WP_Error Updated item.
 */
function cmb_update_item( $id, array $changes ) {
	$item = cmb_get_item( $id );
	if ( ! $item ) {
		return new WP_Error( 'cmb_not_found', __( 'Menu item not found.', 'concession-menu-board' ), array( 'status' => 404 ) );
	}

	cmb_suspend_bumps();

	$post_update = array();

	if ( array_key_exists( 'name', $changes ) ) {
		$name = trim( wp_strip_all_tags( (string) $changes['name'] ) );
		if ( '' === $name ) {
			cmb_resume_bumps();
			return new WP_Error( 'cmb_bad_name', __( 'Name cannot be empty.', 'concession-menu-board' ), array( 'status' => 400 ) );
		}
		$post_update['post_title'] = $name;
		if ( 'square' === $item['source'] ) {
			update_post_meta( $id, '_cmb_name_override', $name !== $item['square_name'] ? 1 : 0 );
		}
	}
	if ( array_key_exists( 'description', $changes ) ) {
		$post_update['post_excerpt'] = sanitize_textarea_field( (string) $changes['description'] );
	}
	if ( array_key_exists( 'order', $changes ) ) {
		$post_update['menu_order'] = (int) $changes['order'];
	}
	if ( array_key_exists( 'price_cents', $changes ) ) {
		$price = $changes['price_cents'];
		$price = ( null === $price || '' === $price ) ? '' : max( 0, (int) $price );
		update_post_meta( $id, '_cmb_price_cents', $price );
		if ( 'square' === $item['source'] ) {
			$square = null === $item['square_price_cents'] ? '' : $item['square_price_cents'];
			update_post_meta( $id, '_cmb_price_override', $price !== $square ? 1 : 0 );
		}
	}
	if ( array_key_exists( 'sold_out', $changes ) ) {
		update_post_meta( $id, '_cmb_sold_out', $changes['sold_out'] ? 1 : 0 );
	}
	if ( array_key_exists( 'hidden', $changes ) ) {
		update_post_meta( $id, '_cmb_hidden', $changes['hidden'] ? 1 : 0 );
	}
	if ( array_key_exists( 'category_id', $changes ) ) {
		$cat = (int) $changes['category_id'];
		wp_set_object_terms( $id, $cat ? array( $cat ) : array(), 'cmb_category' );
	}
	if ( array_key_exists( 'image_id', $changes ) ) {
		$image_id = (int) $changes['image_id'];
		if ( $image_id ) {
			if ( ! wp_attachment_is_image( $image_id ) ) {
				cmb_resume_bumps();
				return new WP_Error( 'cmb_bad_image', __( 'That file is not an image.', 'concession-menu-board' ), array( 'status' => 400 ) );
			}
			set_post_thumbnail( $id, $image_id );
		} else {
			delete_post_thumbnail( $id );
		}
	}
	if ( array_key_exists( 'image_portrait_id', $changes ) ) {
		$pid = (int) $changes['image_portrait_id'];
		if ( $pid && ! wp_attachment_is_image( $pid ) ) {
			cmb_resume_bumps();
			return new WP_Error( 'cmb_bad_image', __( 'That file is not an image.', 'concession-menu-board' ), array( 'status' => 400 ) );
		}
		update_post_meta( $id, '_cmb_image_portrait_id', $pid );
	}
	if ( ! empty( $changes['reset_name'] ) && 'square' === $item['source'] && '' !== $item['square_name'] ) {
		$post_update['post_title'] = $item['square_name'];
		update_post_meta( $id, '_cmb_name_override', 0 );
	}
	if ( ! empty( $changes['reset_price'] ) && 'square' === $item['source'] ) {
		update_post_meta( $id, '_cmb_price_cents', null === $item['square_price_cents'] ? '' : $item['square_price_cents'] );
		update_post_meta( $id, '_cmb_price_override', 0 );
	}

	if ( $post_update ) {
		$post_update['ID'] = $id;
		wp_update_post( $post_update );
	}

	cmb_resume_bumps();
	return cmb_get_item( $id );
}

/**
 * Create a local (non-Square) item.
 *
 * @return array|WP_Error
 */
function cmb_create_local_item( array $data ) {
	$name = isset( $data['name'] ) ? trim( wp_strip_all_tags( (string) $data['name'] ) ) : '';
	if ( '' === $name ) {
		return new WP_Error( 'cmb_bad_name', __( 'Name is required.', 'concession-menu-board' ), array( 'status' => 400 ) );
	}
	cmb_suspend_bumps();
	$id = wp_insert_post(
		array(
			'post_type'   => 'cmb_item',
			'post_status' => 'publish',
			'post_title'  => $name,
			'menu_order'  => isset( $data['order'] ) ? (int) $data['order'] : 0,
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		cmb_resume_bumps();
		return $id;
	}
	update_post_meta( $id, '_cmb_source', 'local' );
	update_post_meta( $id, '_cmb_sold_out', 0 );
	update_post_meta( $id, '_cmb_hidden', 0 );
	update_post_meta( $id, '_cmb_price_cents', '' );
	unset( $data['name'], $data['order'] );
	$result = cmb_update_item( $id, $data );
	$GLOBALS['cmb_pending_bump'] = true;
	cmb_resume_bumps();
	return $result;
}

/**
 * Remove an item from the board. Local items are deleted. Square items are
 * hidden instead, since the next sync would bring them back.
 */
function cmb_remove_item( $id ) {
	$item = cmb_get_item( $id );
	if ( ! $item ) {
		return new WP_Error( 'cmb_not_found', __( 'Menu item not found.', 'concession-menu-board' ), array( 'status' => 404 ) );
	}
	if ( 'square' === $item['source'] ) {
		cmb_update_item( $id, array( 'hidden' => true ) );
		return array(
			'removed' => false,
			'hidden'  => true,
		);
	}
	wp_delete_post( $id, true );
	return array(
		'removed' => true,
		'hidden'  => false,
	);
}

/**
 * Clear every sold-out flag (handy at the start of a game).
 */
/**
 * Blackout: every TV shows plain black (for the anthem, a ceremony, or when
 * the stand is closed). Board-only, like sold out. Turning it on or off bumps
 * the version so the TVs change within seconds.
 */
function cmb_is_blackout() {
	return '1' === (string) get_option( 'cmb_blackout', '' );
}

function cmb_set_blackout( $on ) {
	$on = (bool) $on;
	if ( $on !== cmb_is_blackout() ) {
		update_option( 'cmb_blackout', $on ? '1' : '', true );
		cmb_bump_version();
	}
	return $on;
}

function cmb_reset_sold_out() {
	$ids = get_posts(
		array(
			'post_type'      => 'cmb_item',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_cmb_sold_out', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => '1',             // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	cmb_suspend_bumps();
	foreach ( $ids as $id ) {
		update_post_meta( $id, '_cmb_sold_out', 0 );
	}
	cmb_resume_bumps();
	return count( $ids );
}

/**
 * Merge one menu section into another: its items move over, it is deleted,
 * and new Square items from its Square category(ies) land in the target from
 * now on. Nothing is changed in Square.
 *
 * @return int|WP_Error Number of items moved.
 */
function cmb_merge_sections( $from_id, $into_id ) {
	$from = get_term( (int) $from_id, 'cmb_category' );
	$into = get_term( (int) $into_id, 'cmb_category' );
	if ( ! $from || is_wp_error( $from ) || ! $into || is_wp_error( $into ) || $from->term_id === $into->term_id ) {
		return new WP_Error( 'cmb_bad_merge', __( 'Pick a different section to merge into.', 'concession-menu-board' ) );
	}
	cmb_suspend_bumps();
	$ids = get_posts(
		array(
			'post_type'      => 'cmb_item',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => 'cmb_category',
					'terms'    => $from->term_id,
				),
			),
		)
	);
	foreach ( $ids as $id ) {
		wp_set_object_terms( $id, array( (int) $into->term_id ), 'cmb_category' );
	}
	$existing = get_term_meta( $into->term_id, 'cmb_square_category_id', false );
	foreach ( get_term_meta( $from->term_id, 'cmb_square_category_id', false ) as $square_id ) {
		if ( ! in_array( $square_id, $existing, true ) ) {
			add_term_meta( $into->term_id, 'cmb_square_category_id', $square_id );
		}
	}
	wp_delete_term( $from->term_id, 'cmb_category' );
	$GLOBALS['cmb_pending_bump'] = true;
	cmb_resume_bumps();
	return count( $ids );
}

/**
 * Set the board order of items to the order of $ids (10, 20, 30...).
 * Square syncs never change the order.
 *
 * @return int Items reordered.
 */
function cmb_reorder_items( array $ids ) {
	global $wpdb;
	$count = 0;
	cmb_suspend_bumps();
	foreach ( array_values( array_unique( array_map( 'intval', $ids ) ) ) as $i => $id ) {
		if ( 'cmb_item' !== get_post_type( $id ) ) {
			continue;
		}
		// Direct update: menu_order only, no revision or save hooks needed.
		$wpdb->update( $wpdb->posts, array( 'menu_order' => ( $i + 1 ) * 10 ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( $id );
		$count++;
	}
	$GLOBALS['cmb_pending_bump'] = $count > 0;
	cmb_resume_bumps();
	return $count;
}
