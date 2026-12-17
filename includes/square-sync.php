<?php
/**
 * Square catalog -> menu items.
 *
 * Rules:
 * - One menu line per Square item variation, keyed by the variation id.
 * - Only items sold at the chosen locations are synced (all locations when
 *   none are chosen). Names matching a skip pattern (e.g. "Vol -") are ignored.
 * - New items in a "board category" start on the board; anything else is
 *   imported hidden, so it is ready to switch on but doesn't clutter screens.
 * - Square owns name and price unless someone edits them locally; a local
 *   edit sets an override flag and the sync leaves that field alone.
 * - Sold out, hidden, order and section are always local and never touched.
 * - Items that disappear from Square are flagged "removed" and drop off the
 *   board; they are not deleted, so local settings survive a mistake in Square.
 * - Nothing is ever written back to Square.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'cmb_square_sync_cron', 'cmb_run_square_sync' );

function cmb_schedule_sync() {
	$settings = cmb_settings();
	$next     = wp_next_scheduled( 'cmb_square_sync_cron' );
	if ( $settings['auto_sync'] && ! $next ) {
		wp_schedule_event( time() + 300, 'hourly', 'cmb_square_sync_cron' );
	} elseif ( ! $settings['auto_sync'] && $next ) {
		wp_clear_scheduled_hook( 'cmb_square_sync_cron' );
	}
}

/**
 * Is a catalog object sold at any of the given locations?
 */
function cmb_square_present( array $obj, array $location_ids ) {
	if ( ! $location_ids ) {
		return true;
	}
	$all     = ! empty( $obj['present_at_all_locations'] );
	$present = isset( $obj['present_at_location_ids'] ) ? $obj['present_at_location_ids'] : array();
	$absent  = isset( $obj['absent_at_location_ids'] ) ? $obj['absent_at_location_ids'] : array();
	foreach ( $location_ids as $loc ) {
		if ( $all ? ! in_array( $loc, $absent, true ) : in_array( $loc, $present, true ) ) {
			return true;
		}
	}
	return false;
}

function cmb_square_name_skipped( $name, $patterns_text ) {
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $patterns_text ) as $pattern ) {
		$pattern = trim( $pattern );
		if ( '' !== $pattern && 0 === stripos( ltrim( $name ), $pattern ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Price for a variation, honoring a per-location price when exactly one
 * location is chosen. Returns cents, or '' for variable pricing.
 */
function cmb_square_variation_price( array $vdata, array $location_ids ) {
	if ( isset( $vdata['pricing_type'] ) && 'VARIABLE_PRICING' === $vdata['pricing_type'] ) {
		return '';
	}
	if ( 1 === count( $location_ids ) && ! empty( $vdata['location_overrides'] ) ) {
		foreach ( $vdata['location_overrides'] as $override ) {
			if ( isset( $override['location_id'], $override['price_money']['amount'] ) && $override['location_id'] === $location_ids[0] ) {
				return (int) $override['price_money']['amount'];
			}
		}
	}
	return isset( $vdata['price_money']['amount'] ) ? (int) $vdata['price_money']['amount'] : '';
}

/**
 * Square category ids for an item, most specific first.
 */
function cmb_square_item_category_ids( array $idata ) {
	$ids = array();
	if ( ! empty( $idata['categories'] ) ) {
		foreach ( $idata['categories'] as $cat ) {
			if ( ! empty( $cat['id'] ) ) {
				$ids[] = $cat['id'];
			}
		}
	}
	if ( ! empty( $idata['reporting_category']['id'] ) ) {
		$ids[] = $idata['reporting_category']['id'];
	}
	if ( ! empty( $idata['category_id'] ) ) { // Legacy single-category field.
		$ids[] = $idata['category_id'];
	}
	return array_values( array_unique( $ids ) );
}

/**
 * Find or create the menu section for a Square category.
 *
 * @return int Term id, or 0.
 */
function cmb_section_for_square_category( $square_cat_id, array $square_categories, array &$cache ) {
	if ( ! $square_cat_id ) {
		return 0;
	}
	if ( isset( $cache[ $square_cat_id ] ) ) {
		return $cache[ $square_cat_id ];
	}
	$existing = get_terms(
		array(
			'taxonomy'   => 'cmb_category',
			'hide_empty' => false,
			'meta_key'   => 'cmb_square_category_id', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value' => $square_cat_id,           // phpcs:ignore WordPress.DB.SlowDBQuery
			'fields'     => 'ids',
		)
	);
	if ( ! is_wp_error( $existing ) && $existing ) {
		$cache[ $square_cat_id ] = (int) $existing[0];
		return $cache[ $square_cat_id ];
	}
	if ( empty( $square_categories[ $square_cat_id ]['category_data']['name'] ) ) {
		$cache[ $square_cat_id ] = 0;
		return 0;
	}
	$name   = $square_categories[ $square_cat_id ]['category_data']['name'];
	$term   = term_exists( $name, 'cmb_category' );
	$term   = $term ? $term : wp_insert_term( $name, 'cmb_category' );
	$all    = get_terms(
		array(
			'taxonomy'   => 'cmb_category',
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);
	$term_id = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
	if ( $term_id ) {
		update_term_meta( $term_id, 'cmb_square_category_id', $square_cat_id );
		if ( '' === get_term_meta( $term_id, 'cmb_order', true ) ) {
			update_term_meta( $term_id, 'cmb_order', is_array( $all ) ? count( $all ) * 10 : 0 );
		}
	}
	$cache[ $square_cat_id ] = $term_id;
	return $term_id;
}

/**
 * Run a sync. Safe to call from cron, wp-admin or the REST API.
 *
 * @param array|null $catalog Pre-fetched catalog (used by tests).
 * @return array Result summary (also saved to the cmb_last_sync option).
 */
function cmb_run_square_sync( $catalog = null ) {
	if ( get_transient( 'cmb_sync_lock' ) ) {
		return array(
			'ok'      => false,
			'message' => __( 'A sync is already running.', 'concession-menu-board' ),
		);
	}
	set_transient( 'cmb_sync_lock', 1, 5 * MINUTE_IN_SECONDS );

	$result = array(
		'ok'        => true,
		'time'      => gmdate( 'c' ),
		'message'   => '',
		'created'   => 0,
		'updated'   => 0,
		'unchanged' => 0,
		'removed'   => 0,
		'skipped'   => 0,
	);

	if ( null === $catalog ) {
		$catalog = cmb_square_catalog();
	}
	if ( is_wp_error( $catalog ) ) {
		$result['ok']      = false;
		$result['message'] = $catalog->get_error_message();
		update_option( 'cmb_last_sync', $result, false );
		delete_transient( 'cmb_sync_lock' );
		return $result;
	}

	$settings      = cmb_settings();
	$location_ids  = array_values( array_filter( (array) $settings['location_ids'] ) );
	$board_cats    = array_values( array_filter( (array) $settings['board_category_ids'] ) );
	$square_cats   = $catalog['CATEGORY'];
	$images        = $catalog['IMAGE'];
	$section_cache = array();

	// Existing Square-linked posts, keyed by variation id.
	$existing = array();
	$posts    = get_posts(
		array(
			'post_type'      => 'cmb_item',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'trash' ),
			'posts_per_page' => -1,
			'meta_key'       => '_cmb_square_variation_id', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_compare'   => 'EXISTS',
		)
	);
	foreach ( $posts as $post ) {
		$existing[ get_post_meta( $post->ID, '_cmb_square_variation_id', true ) ] = $post;
	}
	$seen = array();

	cmb_suspend_bumps();

	foreach ( $catalog['ITEM'] as $item ) {
		$idata = isset( $item['item_data'] ) ? $item['item_data'] : array();
		$name  = isset( $idata['name'] ) ? trim( $idata['name'] ) : '';
		if ( ! empty( $item['is_deleted'] ) || ! empty( $idata['is_archived'] ) || '' === $name
			|| ! cmb_square_present( $item, $location_ids )
			|| cmb_square_name_skipped( $name, $settings['skip_patterns'] ) ) {
			$result['skipped']++;
			continue;
		}

		$variations = array_values(
			array_filter(
				isset( $idata['variations'] ) ? $idata['variations'] : array(),
				function ( $v ) use ( $location_ids ) {
					return empty( $v['is_deleted'] ) && cmb_square_present( $v, $location_ids );
				}
			)
		);
		if ( ! $variations ) {
			$result['skipped']++;
			continue;
		}

		// Section: the first category that's a board category, else the first one.
		$cat_ids    = cmb_square_item_category_ids( $idata );
		$square_cat = $cat_ids ? $cat_ids[0] : '';
		foreach ( $cat_ids as $cid ) {
			if ( in_array( $cid, $board_cats, true ) ) {
				$square_cat = $cid;
				break;
			}
		}
		$on_board_by_default = ! $board_cats || ( $square_cat && in_array( $square_cat, $board_cats, true ) );

		$image_url = '';
		if ( ! empty( $idata['image_ids'][0] ) && ! empty( $images[ $idata['image_ids'][0] ]['image_data']['url'] ) ) {
			$image_url = $images[ $idata['image_ids'][0] ]['image_data']['url'];
		} elseif ( ! empty( $idata['ecom_image_uris'][0] ) ) {
			$image_url = $idata['ecom_image_uris'][0];
		}

		foreach ( $variations as $variation ) {
			$vdata  = $variation['item_variation_data'];
			$vname  = isset( $vdata['name'] ) ? trim( $vdata['name'] ) : '';
			$title  = ( count( $variations ) > 1 && '' !== $vname && 0 !== strcasecmp( $vname, 'Regular' ) )
				? sprintf( '%s (%s)', $name, $vname )
				: $name;
			$price  = cmb_square_variation_price( $vdata, $location_ids );
			$var_id = $variation['id'];
			$seen[ $var_id ] = true;

			if ( isset( $existing[ $var_id ] ) ) {
				$post    = $existing[ $var_id ];
				$id      = $post->ID;
				$changed = false;

				$before = array(
					get_post_meta( $id, '_cmb_square_name', true ),
					(string) get_post_meta( $id, '_cmb_square_price_cents', true ),
					get_post_meta( $id, '_cmb_square_image_url', true ),
					(string) get_post_meta( $id, '_cmb_square_removed', true ),
				);
				$after  = array( $title, (string) $price, $image_url, '0' );
				if ( $before !== $after ) {
					update_post_meta( $id, '_cmb_square_name', $title );
					update_post_meta( $id, '_cmb_square_price_cents', $price );
					update_post_meta( $id, '_cmb_square_image_url', $image_url );
					update_post_meta( $id, '_cmb_square_removed', 0 );
					$changed = true;
				}
				if ( ! get_post_meta( $id, '_cmb_name_override', true ) && $post->post_title !== $title ) {
					wp_update_post(
						array(
							'ID'         => $id,
							'post_title' => $title,
						)
					);
					$changed = true;
				}
				if ( ! get_post_meta( $id, '_cmb_price_override', true ) && (string) get_post_meta( $id, '_cmb_price_cents', true ) !== (string) $price ) {
					update_post_meta( $id, '_cmb_price_cents', $price );
					$changed = true;
				}
				if ( 'publish' !== $post->post_status ) {
					// Someone trashed it in wp-admin; respect that by keeping it hidden.
					wp_untrash_post( $id );
					wp_update_post(
						array(
							'ID'          => $id,
							'post_status' => 'publish',
						)
					);
					update_post_meta( $id, '_cmb_hidden', 1 );
					$changed = true;
				}
				$result[ $changed ? 'updated' : 'unchanged' ]++;
				continue;
			}

			$id = wp_insert_post(
				array(
					'post_type'   => 'cmb_item',
					'post_status' => 'publish',
					'post_title'  => $title,
					'menu_order'  => isset( $vdata['ordinal'] ) ? (int) $vdata['ordinal'] : 0,
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				continue;
			}
			update_post_meta( $id, '_cmb_source', 'square' );
			update_post_meta( $id, '_cmb_square_item_id', $item['id'] );
			update_post_meta( $id, '_cmb_square_variation_id', $var_id );
			update_post_meta( $id, '_cmb_square_name', $title );
			update_post_meta( $id, '_cmb_square_price_cents', $price );
			update_post_meta( $id, '_cmb_square_image_url', $image_url );
			update_post_meta( $id, '_cmb_square_removed', 0 );
			update_post_meta( $id, '_cmb_price_cents', $price );
			update_post_meta( $id, '_cmb_name_override', 0 );
			update_post_meta( $id, '_cmb_price_override', 0 );
			update_post_meta( $id, '_cmb_sold_out', 0 );
			update_post_meta( $id, '_cmb_hidden', $on_board_by_default ? 0 : 1 );
			$term_id = cmb_section_for_square_category( $square_cat, $square_cats, $section_cache );
			if ( $term_id ) {
				wp_set_object_terms( $id, array( $term_id ), 'cmb_category' );
			}
			$result['created']++;
		}
	}

	// Anything linked to Square that we didn't see is gone from Square (or from the chosen locations).
	foreach ( $existing as $var_id => $post ) {
		if ( ! isset( $seen[ $var_id ] ) && ! get_post_meta( $post->ID, '_cmb_square_removed', true ) ) {
			update_post_meta( $post->ID, '_cmb_square_removed', 1 );
			$result['removed']++;
		}
	}

	cmb_resume_bumps();

	$result['message'] = sprintf(
		/* translators: 1: new, 2: updated, 3: removed */
		__( 'Sync finished: %1$d new, %2$d updated, %3$d removed.', 'concession-menu-board' ),
		$result['created'],
		$result['updated'],
		$result['removed']
	);
	update_option( 'cmb_last_sync', $result, false );
	delete_transient( 'cmb_sync_lock' );
	return $result;
}
