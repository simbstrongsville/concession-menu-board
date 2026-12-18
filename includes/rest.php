<?php
/**
 * REST API: /wp-json/cmb/v1/...
 *
 * Public (for the screens):
 *   GET  /version            { version }            Cheap change check, poll every few seconds.
 *   GET  /menu               Full board payload.
 *
 * Staff (logged in, cmb_edit_menu):
 *   GET    /items            Every item, including hidden ones.
 *   POST   /items            Add a local item.
 *   PATCH  /items/{id}       Change name, price, sold_out, hidden, order, category_id, image_id, reset_name, reset_price.
 *   DELETE /items/{id}       Remove (local) or hide (Square) an item.
 *   POST   /sold-out/reset   Clear every sold-out flag.
 *   POST   /blackout         { on: bool } Turn every TV black, or back on.
 *   GET    /categories       Menu sections.
 *
 * Managers (cmb_manage):
 *   POST /sync               Pull from Square now.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', 'cmb_register_rest_routes' );

function cmb_rest_can_edit() {
	return current_user_can( CMB_CAP_EDIT );
}

function cmb_rest_can_manage() {
	return current_user_can( CMB_CAP_MANAGE );
}

/**
 * Screens must always get fresh data, never a cached copy from a page cache or CDN.
 */
function cmb_rest_nocache( $data ) {
	$response = rest_ensure_response( $data );
	$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
	$response->header( 'Pragma', 'no-cache' );
	return $response;
}

function cmb_register_rest_routes() {
	$ns = 'cmb/v1';

	register_rest_route(
		$ns,
		'/version',
		array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'callback'            => function () {
				return cmb_rest_nocache( array( 'version' => cmb_get_version() ) );
			},
		)
	);

	register_rest_route(
		$ns,
		'/menu',
		array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'callback'            => function () {
				return cmb_rest_nocache( cmb_build_menu() );
			},
		)
	);

	$item_args = array(
		'name'        => array( 'type' => 'string' ),
		'description' => array( 'type' => 'string' ),
		'price_cents' => array( 'type' => array( 'integer', 'null' ), 'minimum' => 0 ),
		'sold_out'    => array( 'type' => 'boolean' ),
		'hidden'      => array( 'type' => 'boolean' ),
		'order'       => array( 'type' => 'integer' ),
		'category_id' => array( 'type' => array( 'integer', 'null' ) ),
		'reset_name'  => array( 'type' => 'boolean' ),
		'reset_price' => array( 'type' => 'boolean' ),
		'image_id'    => array( 'type' => 'integer', 'minimum' => 0 ),
		'image_portrait_id' => array( 'type' => 'integer', 'minimum' => 0 ),
	);

	register_rest_route(
		$ns,
		'/items',
		array(
			array(
				'methods'             => 'GET',
				'permission_callback' => 'cmb_rest_can_edit',
				'callback'            => function () {
					return cmb_rest_nocache(
						array(
							'version'    => cmb_get_version(),
							'blackout'   => cmb_is_blackout(),
							'categories' => cmb_get_categories(),
							'items'      => cmb_get_items( true ),
						)
					);
				},
			),
			array(
				'methods'             => 'POST',
				'permission_callback' => 'cmb_rest_can_edit',
				'args'                => $item_args,
				'callback'            => function ( WP_REST_Request $req ) {
					return cmb_create_local_item( cmb_rest_changes( $req ) );
				},
			),
		)
	);

	register_rest_route(
		$ns,
		'/items/(?P<id>\d+)',
		array(
			array(
				'methods'             => 'PATCH, PUT, POST',
				'permission_callback' => 'cmb_rest_can_edit',
				'args'                => $item_args,
				'callback'            => function ( WP_REST_Request $req ) {
					return cmb_update_item( (int) $req['id'], cmb_rest_changes( $req ) );
				},
			),
			array(
				'methods'             => 'DELETE',
				'permission_callback' => 'cmb_rest_can_edit',
				'callback'            => function ( WP_REST_Request $req ) {
					return cmb_remove_item( (int) $req['id'] );
				},
			),
		)
	);

	register_rest_route(
		$ns,
		'/reorder',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'cmb_rest_can_edit',
			'args'                => array(
				'ids' => array(
					'type'     => 'array',
					'items'    => array( 'type' => 'integer' ),
					'required' => true,
				),
			),
			'callback'            => function ( WP_REST_Request $req ) {
				return array( 'ordered' => cmb_reorder_items( (array) $req['ids'] ) );
			},
		)
	);

	register_rest_route(
		$ns,
		'/sold-out/reset',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'cmb_rest_can_edit',
			'callback'            => function () {
				return array( 'cleared' => cmb_reset_sold_out() );
			},
		)
	);

	register_rest_route(
		$ns,
		'/blackout',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'cmb_rest_can_edit',
			'args'                => array(
				'on' => array(
					'type'     => 'boolean',
					'required' => true,
				),
			),
			'callback'            => function ( WP_REST_Request $req ) {
				$on = cmb_set_blackout( (bool) $req['on'] );
				return cmb_rest_nocache(
					array(
						'blackout' => $on,
						'version'  => cmb_get_version(),
					)
				);
			},
		)
	);

	register_rest_route(
		$ns,
		'/categories',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'cmb_rest_can_edit',
			'callback'            => function () {
				return cmb_get_categories();
			},
		)
	);

	register_rest_route(
		$ns,
		'/sync',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'cmb_rest_can_manage',
			'callback'            => function () {
				$result = cmb_run_square_sync();
				if ( empty( $result['ok'] ) ) {
					return new WP_Error( 'cmb_sync_failed', $result['message'], array( 'status' => 502 ) );
				}
				return $result;
			},
		)
	);
}

/**
 * Only the fields actually sent in the request.
 */
function cmb_rest_changes( WP_REST_Request $req ) {
	$changes = array();
	$params  = $req->get_json_params();
	$params  = is_array( $params ) ? $params : array();
	$params  = array_merge( $req->get_body_params(), $params );
	foreach ( array( 'name', 'description', 'price_cents', 'sold_out', 'hidden', 'order', 'category_id', 'reset_name', 'reset_price', 'image_id', 'image_portrait_id' ) as $key ) {
		if ( array_key_exists( $key, $params ) ) {
			$changes[ $key ] = $req->get_param( $key ); // Sanitized/validated by the route args.
		}
	}
	return $changes;
}
