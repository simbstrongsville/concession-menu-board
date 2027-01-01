<?php
/**
 * Data model.
 *
 * cmb_item      One line on the menu board. Square items with several
 *               variations become one line per variation.
 * cmb_category  Menu section (Food, Drinks, Candy...). Term meta "cmb_order"
 *               sets the section order on the board.
 *
 * Item meta (all prefixed _cmb_):
 *   price_cents          int|''  Price shown on the board ('' = no price shown).
 *   sold_out             bool    Shown as sold out on the board.
 *   hidden               bool    Not shown on the board at all.
 *   source               'square'|'local'
 *   square_item_id       string
 *   square_variation_id  string
 *   square_name          string  Last name seen in Square.
 *   square_price_cents   int|''  Last price seen in Square.
 *   name_override        bool    Keep the local name; sync won't overwrite.
 *   price_override       bool    Keep the local price; sync won't overwrite.
 *   square_image_url     string  Image from Square, if any.
 *   square_removed       bool    Item no longer in Square (or not at the chosen locations).
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'cmb_register_post_types' );

function cmb_register_post_types() {
	$caps = array(
		'edit_post'              => CMB_CAP_EDIT,
		'read_post'              => 'read',
		'delete_post'            => CMB_CAP_EDIT,
		'edit_posts'             => CMB_CAP_EDIT,
		'edit_others_posts'      => CMB_CAP_EDIT,
		'publish_posts'          => CMB_CAP_EDIT,
		'read_private_posts'     => CMB_CAP_EDIT,
		'delete_posts'           => CMB_CAP_EDIT,
		'delete_others_posts'    => CMB_CAP_EDIT,
		'delete_published_posts' => CMB_CAP_EDIT,
		'edit_published_posts'   => CMB_CAP_EDIT,
		'create_posts'           => CMB_CAP_EDIT,
	);

	register_post_type(
		'cmb_item',
		array(
			'labels'          => array(
				'name'          => __( 'Menu Items', 'concession-menu-board' ),
				'singular_name' => __( 'Menu Item', 'concession-menu-board' ),
				'add_new_item'  => __( 'Add Menu Item', 'concession-menu-board' ),
				'edit_item'     => __( 'Edit Menu Item', 'concession-menu-board' ),
				'menu_name'     => __( 'Menu Board', 'concession-menu-board' ),
				'all_items'     => __( 'Menu Items', 'concession-menu-board' ),
				'featured_image'        => __( 'Landscape screen photo', 'concession-menu-board' ),
				'set_featured_image'    => __( 'Set landscape photo (for horizontal TVs, 1920px or wider)', 'concession-menu-board' ),
				'remove_featured_image' => __( 'Remove screen photo (use the Square photo)', 'concession-menu-board' ),
				'use_featured_image'    => __( 'Use as screen photo', 'concession-menu-board' ),
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => true,
			'menu_icon'       => 'dashicons-food',
			'menu_position'   => 25,
			'supports'        => array( 'title', 'excerpt', 'thumbnail', 'page-attributes' ),
			'capabilities'    => $caps,
			'map_meta_cap'    => false,
			'show_in_rest'    => false, // Our own REST API is used instead.
			'hierarchical'    => false,
			'rewrite'         => false,
		)
	);

	register_taxonomy(
		'cmb_category',
		'cmb_item',
		array(
			'labels'            => array(
				'name'          => __( 'Menu Sections', 'concession-menu-board' ),
				'singular_name' => __( 'Menu Section', 'concession-menu-board' ),
			),
			'public'            => false,
			'show_ui'           => true,
			'show_admin_column' => true,
			'hierarchical'      => true, // Checkbox UI in the editor.
			'rewrite'           => false,
			'capabilities'      => array(
				'manage_terms' => CMB_CAP_EDIT,
				'edit_terms'   => CMB_CAP_EDIT,
				'delete_terms' => CMB_CAP_EDIT,
				'assign_terms' => CMB_CAP_EDIT,
			),
		)
	);
}

/**
 * Read an item's board fields in one place.
 */
function cmb_get_item( $post ) {
	$post = get_post( $post );
	if ( ! $post || 'cmb_item' !== $post->post_type ) {
		return null;
	}
	$id    = $post->ID;
	$price = get_post_meta( $id, '_cmb_price_cents', true );
	$terms = get_the_terms( $id, 'cmb_category' );
	$term  = ( $terms && ! is_wp_error( $terms ) ) ? $terms[0] : null;

	// A screen photo uploaded here wins over the Square photo. Use the original
	// upload, not WordPress's 2560px "-scaled" copy, so 4K screens stay sharp.
	// Landscape photo = the featured image; portrait photo = _cmb_image_portrait_id.
	// Each screen shape uses its own photo, then the other shape's, then Square's.
	$image_id     = (int) get_post_thumbnail_id( $id );
	$portrait_id  = (int) get_post_meta( $id, '_cmb_image_portrait_id', true );
	if ( $portrait_id && ! wp_attachment_is_image( $portrait_id ) ) {
		$portrait_id = 0;
	}
	$landscape    = $image_id ? cmb_full_image_url( $image_id ) : '';
	$portrait     = $portrait_id ? cmb_full_image_url( $portrait_id ) : '';
	$square_image = (string) get_post_meta( $id, '_cmb_square_image_url', true );
	$image        = $landscape ? $landscape : ( $portrait ? $portrait : $square_image );
	$image_p      = $portrait ? $portrait : ( $landscape ? $landscape : $square_image );
	$thumb        = $image_id ? wp_get_attachment_image_url( $image_id, 'medium' ) : ( $portrait_id ? '' : $square_image );
	$thumb_p      = $portrait_id ? wp_get_attachment_image_url( $portrait_id, 'medium' ) : '';

	$square_price = get_post_meta( $id, '_cmb_square_price_cents', true );

	$tile         = $image_id ? $image_id : $portrait_id;
	$tile         = $tile ? wp_get_attachment_image_url( $tile, 'large' ) : $square_image;

	return array(
		'id'                 => $id,
		'name'               => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
		'description'        => $post->post_excerpt,
		'price_cents'        => '' === $price ? null : (int) $price,
		'sold_out'           => (bool) get_post_meta( $id, '_cmb_sold_out', true ),
		'hidden'             => (bool) get_post_meta( $id, '_cmb_hidden', true ),
		'order'              => (int) $post->menu_order,
		'category_id'        => $term ? (int) $term->term_id : null,
		'image'              => $image ? $image : null,
		'image_portrait'     => $image_p ? $image_p : null,
		'image_tile'         => $tile ? $tile : null, // Smaller copy, for the picture belt and wall.
		'image_id'           => $image_id,
		'image_thumb'        => $thumb ? $thumb : null,
		'image_portrait_id'  => $portrait_id,
		'image_portrait_thumb' => $thumb_p ? $thumb_p : null,
		'square_image'       => $square_image ? $square_image : null,
		'source'             => get_post_meta( $id, '_cmb_source', true ) ? get_post_meta( $id, '_cmb_source', true ) : 'local',
		'square_name'        => (string) get_post_meta( $id, '_cmb_square_name', true ),
		'square_price_cents' => '' === $square_price ? null : (int) $square_price,
		'name_override'      => (bool) get_post_meta( $id, '_cmb_name_override', true ),
		'price_override'     => (bool) get_post_meta( $id, '_cmb_price_override', true ),
		'square_removed'     => (bool) get_post_meta( $id, '_cmb_square_removed', true ),
	);
}

/**
 * Format cents as a board price, e.g. 300 => "$3", 250 => "$2.50".
 */
function cmb_format_price( $cents ) {
	if ( null === $cents || '' === $cents ) {
		return '';
	}
	$cents  = (int) $cents;
	$symbol = apply_filters( 'cmb_currency_symbol', '$' );
	if ( 0 === $cents % 100 ) {
		return $symbol . number_format_i18n( $cents / 100 );
	}
	return $symbol . number_format_i18n( $cents / 100, 2 );
}

/**
 * Any rename of a Square item (full editor, Quick Edit, phone page, CLI) keeps
 * the new name on future syncs; renaming it back to the Square name undoes that.
 */
add_action(
	'save_post_cmb_item',
	function ( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || 'square' !== get_post_meta( $post_id, '_cmb_source', true ) ) {
			return;
		}
		$square_name = (string) get_post_meta( $post_id, '_cmb_square_name', true );
		if ( '' === $square_name ) {
			return;
		}
		$override = html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ) !== $square_name ? 1 : 0;
		if ( (int) get_post_meta( $post_id, '_cmb_name_override', true ) !== $override ) {
			update_post_meta( $post_id, '_cmb_name_override', $override );
		}
	},
	30,
	2
);

/**
 * Largest version of an uploaded image (the original when WordPress made a
 * smaller "-scaled" copy).
 */
function cmb_full_image_url( $attachment_id ) {
	if ( function_exists( 'wp_get_original_image_url' ) ) {
		$original = wp_get_original_image_url( $attachment_id );
		if ( $original ) {
			return $original;
		}
	}
	$url = wp_get_attachment_url( $attachment_id );
	return $url ? $url : '';
}
