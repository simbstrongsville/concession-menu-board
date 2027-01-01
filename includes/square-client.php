<?php
/**
 * Minimal read-only Square API client.
 *
 * The access token comes from the CMB_SQUARE_ACCESS_TOKEN constant in
 * wp-config.php when defined (recommended), otherwise from plugin settings.
 * Only read permissions are needed: ITEMS_READ and MERCHANT_PROFILE_READ, plus
 * ORDERS_READ for the sales tally page. Nothing is ever written to Square.
 */

defined( 'ABSPATH' ) || exit;

define( 'CMB_SQUARE_API_VERSION', '2025-10-16' );

function cmb_settings() {
	$defaults = array(
		'access_token'       => '',
		'environment'        => 'production', // or 'sandbox'.
		'location_ids'       => array(),      // Empty = every location.
		'board_category_ids' => array(),      // Square categories that start on the board.
		'skip_patterns'      => "Vol -\nVol-",
		'auto_sync'          => 1,
		'brand_logo_id'      => 0,
		'closed_image_id'    => 0,      // 0 = the built-in "Sorry we're closed" sign.
		'brand_bg'           => '#10261a',
		'brand_panel'        => '#2a5335',
		'brand_text'         => '#ffffff',
		'brand_accent'       => '#ffffff',
		'brand_soldout'      => '#e5484d',
		'footer_message'     => 'Sales benefit the Strongsville Instrumental Music Boosters • Thank you!', // Footer on screens with pictures.
		'payment_label'      => 'We accept',
		'payment_types'      => '',  // One per line, e.g. Cash / Credit & Debit / Apple Pay.
		'sales_for_editors'  => 0,   // Let Menu Editors open the sales tally page.
	);
	$saved = get_option( 'cmb_settings', array() );
	$saved = is_array( $saved ) ? $saved : array();
	// The 0.13.2 wording, if Settings was saved with it untouched: use the new one.
	if ( isset( $saved['footer_message'] ) && 'Proceeds go to Strongsville Music Boosters' === $saved['footer_message'] ) {
		unset( $saved['footer_message'] );
	}
	return wp_parse_args( $saved, $defaults );
}

function cmb_square_token() {
	if ( defined( 'CMB_SQUARE_ACCESS_TOKEN' ) && CMB_SQUARE_ACCESS_TOKEN ) {
		return CMB_SQUARE_ACCESS_TOKEN;
	}
	$settings = cmb_settings();
	return (string) $settings['access_token'];
}

function cmb_square_base_url() {
	$settings = cmb_settings();
	return 'sandbox' === $settings['environment']
		? 'https://connect.squareupsandbox.com'
		: 'https://connect.squareup.com';
}

/**
 * Make a Square API GET request.
 *
 * @return array|WP_Error Decoded JSON body.
 */
function cmb_square_get( $path, array $query = array() ) {
	$token = cmb_square_token();
	if ( '' === $token ) {
		return new WP_Error( 'cmb_no_token', __( 'No Square access token is set.', 'concession-menu-board' ) );
	}
	$url      = add_query_arg( array_map( 'rawurlencode', $query ), cmb_square_base_url() . $path );
	$response = wp_remote_get(
		$url,
		array(
			'timeout' => 20,
			'headers' => array(
				'Authorization'  => 'Bearer ' . $token,
				'Square-Version' => CMB_SQUARE_API_VERSION,
				'Accept'         => 'application/json',
			),
		)
	);
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$code = wp_remote_retrieve_response_code( $response );
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( $code < 200 || $code >= 300 ) {
		$detail = isset( $body['errors'][0]['detail'] ) ? $body['errors'][0]['detail'] : 'HTTP ' . $code;
		return new WP_Error( 'cmb_square_http', sprintf( /* translators: %s: error from Square */ __( 'Square said: %s', 'concession-menu-board' ), $detail ), array( 'status' => $code ) );
	}
	if ( ! is_array( $body ) ) {
		return new WP_Error( 'cmb_square_json', __( 'Square returned a response that could not be read.', 'concession-menu-board' ) );
	}
	return $body;
}

/**
 * Make a Square API search request. Search endpoints use POST but only read
 * data; this client is never used for anything that changes Square.
 *
 * @return array|WP_Error Decoded JSON body.
 */
function cmb_square_search( $path, array $body ) {
	$token = cmb_square_token();
	if ( '' === $token ) {
		return new WP_Error( 'cmb_no_token', __( 'No Square access token is set.', 'concession-menu-board' ) );
	}
	$response = wp_remote_post(
		cmb_square_base_url() . $path,
		array(
			'timeout' => 20,
			'headers' => array(
				'Authorization'  => 'Bearer ' . $token,
				'Square-Version' => CMB_SQUARE_API_VERSION,
				'Accept'         => 'application/json',
				'Content-Type'   => 'application/json',
			),
			'body'    => wp_json_encode( $body ),
		)
	);
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$code = wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( $code < 200 || $code >= 300 ) {
		$detail = isset( $data['errors'][0]['detail'] ) ? $data['errors'][0]['detail'] : 'HTTP ' . $code;
		return new WP_Error( 'cmb_square_http', sprintf( /* translators: %s: error from Square */ __( 'Square said: %s', 'concession-menu-board' ), $detail ), array( 'status' => $code ) );
	}
	if ( ! is_array( $data ) ) {
		return new WP_Error( 'cmb_square_json', __( 'Square returned a response that could not be read.', 'concession-menu-board' ) );
	}
	return $data;
}

/**
 * @return array|WP_Error List of locations (id, name, status, timezone).
 */
function cmb_square_locations() {
	$body = cmb_square_get( '/v2/locations' );
	if ( is_wp_error( $body ) ) {
		return $body;
	}
	$out = array();
	foreach ( isset( $body['locations'] ) ? $body['locations'] : array() as $loc ) {
		$out[] = array(
			'id'     => $loc['id'],
			'name'   => isset( $loc['name'] ) ? $loc['name'] : $loc['id'],
			'status'   => isset( $loc['status'] ) ? $loc['status'] : '',
			'timezone' => isset( $loc['timezone'] ) ? $loc['timezone'] : '',
		);
	}
	return $out;
}

/**
 * Fetch the whole catalog (items, categories, images), following pagination.
 *
 * @return array|WP_Error Objects grouped by type: ['ITEM' => [...], 'CATEGORY' => [...], 'IMAGE' => [...]].
 */
function cmb_square_catalog() {
	$grouped = array(
		'ITEM'     => array(),
		'CATEGORY' => array(),
		'IMAGE'    => array(),
	);
	$cursor  = null;
	$pages   = 0;
	do {
		$query = array( 'types' => 'ITEM,CATEGORY,IMAGE' );
		if ( $cursor ) {
			$query['cursor'] = $cursor;
		}
		$body = cmb_square_get( '/v2/catalog/list', $query );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		foreach ( isset( $body['objects'] ) ? $body['objects'] : array() as $obj ) {
			if ( isset( $obj['type'], $grouped[ $obj['type'] ] ) ) {
				$grouped[ $obj['type'] ][ $obj['id'] ] = $obj;
			}
		}
		$cursor = isset( $body['cursor'] ) ? $body['cursor'] : null;
		$pages++;
	} while ( $cursor && $pages < 100 );

	return $grouped;
}
