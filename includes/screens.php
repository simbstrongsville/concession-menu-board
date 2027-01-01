<?php
/**
 * Screens: one per TV. Each has a fixed address the Raspberry Pi opens once:
 *
 *   https://your-site/menu-board/{screen-slug}/
 *   (fallback without pretty links: https://your-site/?cmb_screen={screen-slug})
 *
 * What a screen shows is set in wp-admin (Menu Board > Screens) and can be
 * changed at any time; the TV picks up the change within seconds.
 *
 * Screen meta (prefixed _cmb_):
 *   screen_type      'menu' | 'media'
 *   headline         string   Title at the top of a menu screen (blank = none).
 *   section_ids      int[]    Sections to show (empty = all), in board order.
 *   sold_out_mode    'mark' | 'hide'
 *   footer           '' (by layout) | 'message' | 'payment'  Footer of a screen with pictures.
 *   menu_photos      '' | 'belt' | 'wall'  Item pictures on a menu screen.
 *   media_ids        int[]    Photos/videos for a media screen, in order.
 *   item_photos      bool     Also show item photos with name and price.
 *   slide_seconds    int      How long each photo stays up.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'cmb_register_screen_type' );

function cmb_register_screen_type() {
	register_post_type(
		'cmb_screen',
		array(
			'labels'       => array(
				'name'          => __( 'Screens', 'concession-menu-board' ),
				'singular_name' => __( 'Screen', 'concession-menu-board' ),
				'add_new_item'  => __( 'Add Screen', 'concession-menu-board' ),
				'edit_item'     => __( 'Edit Screen', 'concession-menu-board' ),
				'all_items'     => __( 'Screens', 'concession-menu-board' ),
			),
			'public'       => false,
			'show_ui'      => true,
			'show_in_menu' => 'edit.php?post_type=cmb_item',
			'supports'     => array( 'title' ),
			'capabilities' => array(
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
			),
			'map_meta_cap' => false,
			'show_in_rest' => false,
			'rewrite'      => false,
		)
	);

	add_rewrite_rule( '^menu-board/sw\.js$', 'index.php?cmb_sw=1', 'top' );
	add_rewrite_rule( '^menu-board/([^/]+)/?$', 'index.php?cmb_screen=$matches[1]', 'top' );
}

add_filter(
	'query_vars',
	function ( $vars ) {
		$vars[] = 'cmb_screen';
		$vars[] = 'cmb_sw';
		return $vars;
	}
);

// Don't let WordPress "fix" these addresses (it would add a slash to sw.js).
add_filter(
	'redirect_canonical',
	function ( $redirect ) {
		return ( get_query_var( 'cmb_sw' ) || get_query_var( 'cmb_screen' ) ) ? false : $redirect;
	}
);

// Plugin updated by uploading a new zip: activation doesn't run, so refresh rewrites here.
add_action(
	'init',
	function () {
		if ( get_option( 'cmb_rewrite_version' ) !== CMB_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'cmb_rewrite_version', CMB_VERSION );
		}
	},
	99
);

// Screen edits change what TVs show.
add_action( 'save_post_cmb_screen', 'cmb_bump_version' );

function cmb_screen_url( $screen ) {
	$screen = get_post( $screen );
	if ( get_option( 'permalink_structure' ) ) {
		return home_url( '/menu-board/' . $screen->post_name . '/' );
	}
	return add_query_arg( 'cmb_screen', $screen->post_name, home_url( '/' ) );
}

function cmb_get_screen_by_slug( $slug ) {
	$posts = get_posts(
		array(
			'post_type'      => 'cmb_screen',
			'name'           => sanitize_title( $slug ),
			'post_status'    => 'publish',
			'posts_per_page' => 1,
		)
	);
	return $posts ? $posts[0] : null;
}

function cmb_get_screen_config( $screen ) {
	$id   = $screen->ID;
	$type = get_post_meta( $id, '_cmb_screen_type', true );
	$secs = (int) get_post_meta( $id, '_cmb_slide_seconds', true );
	return array(
		'slug'          => $screen->post_name,
		'name'          => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
		'type'          => 'media' === $type ? 'media' : 'menu',
		'headline'      => (string) get_post_meta( $id, '_cmb_headline', true ),
		'section_ids'   => array_values( array_filter( array_map( 'intval', (array) get_post_meta( $id, '_cmb_section_ids', true ) ) ) ),
		'sold_out_mode' => 'hide' === get_post_meta( $id, '_cmb_sold_out_mode', true ) ? 'hide' : 'mark',
		'menu_photos'   => cmb_menu_photos( get_post_meta( $id, '_cmb_menu_photos', true ) ),
		'footer'        => cmb_screen_footer( get_post_meta( $id, '_cmb_footer', true ) ),
		'media_ids'     => array_values( array_filter( array_map( 'intval', (array) get_post_meta( $id, '_cmb_media_ids', true ) ) ) ),
		'item_photos'   => (bool) get_post_meta( $id, '_cmb_item_photos', true ),
		'slide_seconds' => $secs > 0 ? $secs : 8,
		'photo_captions' => '0' !== (string) get_post_meta( $id, '_cmb_photo_captions', true ), // On unless turned off.
		'photo_prices'  => '0' !== (string) get_post_meta( $id, '_cmb_photo_prices', true ), // On unless turned off.
		'photo_zoom'    => '0' !== (string) get_post_meta( $id, '_cmb_photo_zoom', true ), // On unless turned off.
		'transition'    => cmb_screen_transition( get_post_meta( $id, '_cmb_transition', true ) ),
	);
}

/**
 * Transitions between photos. "random" (the default) picks a different one
 * each time from the rest of the list.
 */
function cmb_transitions() {
	return array(
		'random' => __( 'Random mix', 'concession-menu-board' ),
		'fade'   => __( 'Fade', 'concession-menu-board' ),
		'slide'  => __( 'Slide in', 'concession-menu-board' ),
		'zoom'   => __( 'Zoom', 'concession-menu-board' ),
		'wipe'   => __( 'Wipe', 'concession-menu-board' ),
	);
}

/**
 * Ways a menu screen can show item pictures next to its lists.
 */
function cmb_menu_photo_layouts() {
	return array(
		''     => __( 'No pictures', 'concession-menu-board' ),
		'belt' => __( 'Conveyor belt: pictures glide along the bottom (good for food and drinks)', 'concession-menu-board' ),
		'wall' => __( 'Picture wall: the list with a picture of every item beside it (good for candy)', 'concession-menu-board' ),
	);
}

/**
 * What the footer of a screen with pictures says.
 */
function cmb_screen_footers() {
	return array(
		''        => __( 'Automatic: the message with the conveyor belt, "We accept" with the picture wall', 'concession-menu-board' ),
		'message' => __( 'The footer message from Settings', 'concession-menu-board' ),
		'payment' => __( '"We accept" and the payment types', 'concession-menu-board' ),
	);
}

function cmb_screen_footer( $value ) {
	return array_key_exists( (string) $value, cmb_screen_footers() ) ? (string) $value : '';
}

function cmb_menu_photos( $value ) {
	return array_key_exists( (string) $value, cmb_menu_photo_layouts() ) ? (string) $value : '';
}

function cmb_screen_transition( $value ) {
	return array_key_exists( (string) $value, cmb_transitions() ) ? (string) $value : 'random';
}

function cmb_brand() {
	$s    = cmb_settings();
	$logo = $s['brand_logo_id'] ? wp_get_attachment_image_url( (int) $s['brand_logo_id'], 'full' ) : '';
	$closed = $s['closed_image_id'] ? cmb_full_image_url( (int) $s['closed_image_id'] ) : '';
	return array(
		'logo'    => $logo ? $logo : '',
		'closed_image' => $closed ? $closed : CMB_URL . 'assets/closed-sign.webp?ver=' . rawurlencode( CMB_VERSION ),
		'bg'      => $s['brand_bg'],
		'panel'   => $s['brand_panel'],
		'text'    => $s['brand_text'],
		'accent'  => $s['brand_accent'],
		'soldout' => $s['brand_soldout'],
		'footer_message' => (string) $s['footer_message'],
		'payment' => array(
			'label' => (string) $s['payment_label'],
			'types' => array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $s['payment_types'] ) ) ) ),
		),
	);
}

/**
 * Everything one TV needs, in one response.
 */
function cmb_build_screen_payload( $screen ) {
	$config = cmb_get_screen_config( $screen );
	$menu   = cmb_build_menu();
	if ( '' === $config['footer'] ) {
		$config['footer'] = 'wall' === $config['menu_photos'] ? 'payment' : 'message';
	}

	// Keep only this screen's sections, in the order chosen... board order wins.
	if ( $config['section_ids'] ) {
		$menu['sections'] = array_values(
			array_filter(
				$menu['sections'],
				function ( $s ) use ( $config ) {
					return in_array( (int) $s['id'], $config['section_ids'], true );
				}
			)
		);
	}
	if ( 'hide' === $config['sold_out_mode'] ) {
		foreach ( $menu['sections'] as &$section ) {
			$section['items'] = array_values(
				array_filter(
					$section['items'],
					function ( $i ) {
						return ! $i['sold_out'];
					}
				)
			);
		}
		unset( $section );
		$menu['sections'] = array_values(
			array_filter(
				$menu['sections'],
				function ( $s ) {
					return (bool) $s['items'];
				}
			)
		);
	}

	$slides = array();
	if ( 'media' === $config['type'] ) {
		foreach ( $config['media_ids'] as $att_id ) {
			$mime = (string) get_post_mime_type( $att_id );
			$url  = 0 === strpos( $mime, 'image/' ) ? cmb_full_image_url( $att_id ) : wp_get_attachment_url( $att_id );
			if ( ! $url ) {
				continue;
			}
			$slides[] = array(
				'kind' => 0 === strpos( $mime, 'video/' ) ? 'video' : 'image',
				'url'  => $url,
			);
		}
		if ( $config['item_photos'] ) {
			foreach ( $menu['sections'] as $section ) {
				foreach ( $section['items'] as $item ) {
					if ( $item['image'] && ! $item['sold_out'] ) {
						$slides[] = array(
							'kind'  => 'item',
							'url'   => $item['image'],
							'url_portrait' => $item['image_portrait'],
							'name'  => $item['name'],
							'price' => $item['price_display'],
						);
					}
				}
			}
		}
	}

	return array(
		'version'       => $menu['version'],
		'asset_version' => CMB_VERSION,
		'blackout'      => cmb_is_blackout(),
		'screen'        => $config,
		'brand'         => cmb_brand(),
		'sections'      => 'menu' === $config['type'] ? $menu['sections'] : array(),
		'slides'        => $slides,
	);
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'cmb/v1',
			'/screen/(?P<slug>[a-z0-9_-]+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_REST_Request $req ) {
					$screen = cmb_get_screen_by_slug( $req['slug'] );
					if ( ! $screen ) {
						return new WP_Error( 'cmb_no_screen', __( 'No screen with that address.', 'concession-menu-board' ), array( 'status' => 404 ) );
					}
					return cmb_rest_nocache( cmb_build_screen_payload( $screen ) );
				},
			)
		);
	}
);

/* ------------------------------------------------------------------ */
/* The page the TV loads                                               */
/* ------------------------------------------------------------------ */

add_action(
	'template_redirect',
	function () {
		if ( get_query_var( 'cmb_sw' ) ) {
			cmb_output_service_worker();
			exit;
		}
		$slug = get_query_var( 'cmb_screen' );
		if ( ! $slug ) {
			return;
		}
		$screen = cmb_get_screen_by_slug( $slug );
		if ( ! $screen ) {
			status_header( 404 );
			nocache_headers();
			echo '<!doctype html><meta charset="utf-8"><title>Screen not found</title><body style="background:#000;color:#fff;font:3vw sans-serif;display:grid;place-items:center;height:100vh;margin:0">';
			echo esc_html__( 'No screen with this address. Check Menu Board > Screens in WordPress.', 'concession-menu-board' );
			exit;
		}
		cmb_output_screen_page( $screen );
		exit;
	}
);

function cmb_output_screen_page( $screen ) {
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	$payload = cmb_build_screen_payload( $screen );
	$boot    = array(
		'slug'       => $screen->post_name,
		'screenApi'  => rest_url( 'cmb/v1/screen/' . $screen->post_name ),
		'versionApi' => rest_url( 'cmb/v1/version' ),
		'swUrl'      => get_option( 'permalink_structure' ) ? home_url( '/menu-board/sw.js' ) : '',
		'swScope'    => home_url( '/menu-board/' ),
		'pollMs'     => 5000,
		'initial'    => $payload,
	);
	$css = CMB_URL . 'assets/display.css?ver=' . rawurlencode( CMB_VERSION );
	$js  = CMB_URL . 'assets/display.js?ver=' . rawurlencode( CMB_VERSION );
	?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html( get_the_title( $screen ) ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( $css ); ?>">
</head>
<body class="cmb-screen cmb-type-<?php echo esc_attr( $payload['screen']['type'] ); ?>">
<div id="cmb-root"></div>
<div id="cmb-status" aria-hidden="true"></div>
<script>window.CMB_BOOT = <?php echo wp_json_encode( $boot ); ?>;</script>
<script src="<?php echo esc_url( $js ); ?>"></script>
</body>
</html>
	<?php
}

/**
 * Service worker, served from /menu-board/sw.js so it can control every
 * screen page. It keeps a copy of the page, its CSS/JS, the last data and the
 * photos/videos, so a TV keeps running (and survives a reboot) with no network.
 */
function cmb_output_service_worker() {
	header( 'Content-Type: application/javascript; charset=utf-8' );
	header( 'Cache-Control: no-cache' );
	header( 'Service-Worker-Allowed: /' );
	$file = CMB_DIR . 'assets/sw.js';
	$js   = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	echo str_replace( '__CMB_VERSION__', esc_js( CMB_VERSION ), $js ); // phpcs:ignore WordPress.Security.EscapeOutput
}
