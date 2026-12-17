<?php
/**
 * Live sales tally: https://your-site/menu-board/sales/
 * (fallback without pretty links: https://your-site/?cmb_sales=1)
 *
 * One screen with today's number of sales, how many of each product sold, and
 * the money by cash, card, tips and grand total. Data is read from Square's
 * Orders API (search only; nothing is ever written to Square) and cached for
 * a few seconds so several people watching doesn't multiply the calls.
 *
 * Who can see it: anyone with the cmb_view_sales capability (Administrators),
 * plus Menu Editors when "Menu Editors can see sales" is ticked in settings.
 */

defined( 'ABSPATH' ) || exit;

define( 'CMB_SALES_CACHE_SECONDS', 15 );

// Registered before the screens' catch-all /menu-board/<slug>/ rule.
add_action(
	'init',
	function () {
		add_rewrite_rule( '^menu-board/sales/?$', 'index.php?cmb_sales=1', 'top' );
	},
	5
);

add_filter(
	'query_vars',
	function ( $vars ) {
		$vars[] = 'cmb_sales';
		return $vars;
	}
);

add_filter(
	'redirect_canonical',
	function ( $redirect ) {
		return get_query_var( 'cmb_sales' ) ? false : $redirect;
	}
);

function cmb_sales_url() {
	return get_option( 'permalink_structure' ) ? home_url( '/menu-board/sales/' ) : add_query_arg( 'cmb_sales', '1', home_url( '/' ) );
}

/**
 * Private no-login link: /menu-board/sales/?key=<secret>. Off unless a key
 * has been made in settings; making a new key turns the old link off.
 */
function cmb_sales_key_ok( $key ) {
	$settings = cmb_settings();
	$saved    = (string) $settings['sales_key'];
	return '' !== $saved && is_string( $key ) && '' !== $key && hash_equals( $saved, $key );
}

function cmb_sales_secret_url() {
	$settings = cmb_settings();
	return $settings['sales_key'] ? add_query_arg( 'key', rawurlencode( $settings['sales_key'] ), cmb_sales_url() ) : '';
}

// Optional: let Menu Editors see the tally.
add_filter(
	'user_has_cap',
	function ( $allcaps ) {
		// Administrators always can, even before their role picks up the new capability.
		if ( ! empty( $allcaps['manage_options'] ) || ! empty( $allcaps[ CMB_CAP_MANAGE ] ) ) {
			$allcaps[ CMB_CAP_SALES ] = true;
		}
		if ( ! empty( $allcaps[ CMB_CAP_EDIT ] ) && empty( $allcaps[ CMB_CAP_SALES ] ) ) {
			$settings = cmb_settings();
			if ( ! empty( $settings['sales_for_editors'] ) ) {
				$allcaps[ CMB_CAP_SALES ] = true;
			}
		}
		return $allcaps;
	}
);

// wp-admin menu link.
add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'edit.php?post_type=cmb_item', __( 'Sales tally', 'concession-menu-board' ), __( 'Sales tally', 'concession-menu-board' ), CMB_CAP_SALES, 'cmb-sales', '__return_null' );
	},
	21
);
add_action(
	'admin_init',
	function () {
		if ( isset( $_GET['page'] ) && 'cmb-sales' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_safe_redirect( cmb_sales_url() );
			exit;
		}
	}
);

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'cmb/v1',
			'/sales',
			array(
				'methods'             => 'GET',
				'callback'            => 'cmb_rest_sales',
				'permission_callback' => function ( WP_REST_Request $request ) {
					return current_user_can( CMB_CAP_SALES ) || cmb_sales_key_ok( $request->get_param( 'key' ) );
				},
				'args'                => array(
					'date'     => array(
						'type'    => 'string',
						'default' => '',
						'pattern' => '^(\d{4}-\d{2}-\d{2})?$',
					),
					'key'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'location' => array(
						'type'    => 'string',
						'default' => 'board',
						'pattern' => '^[A-Za-z0-9_-]{1,64}$',
					),
				),
			)
		);
	}
);

function cmb_rest_sales( WP_REST_Request $request ) {
	$summary = cmb_sales_summary( (string) $request['date'], (string) $request['location'] );
	if ( is_wp_error( $summary ) ) {
		$summary->add_data( array( 'status' => 502 ) );
		return $summary;
	}
	return cmb_rest_nocache( $summary );
}

/**
 * Square locations, cached for a few hours.
 *
 * @return array|WP_Error
 */
function cmb_sales_locations() {
	$cached = get_transient( 'cmb_sales_locations' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$locations = cmb_square_locations();
	if ( is_wp_error( $locations ) ) {
		return $locations;
	}
	set_transient( 'cmb_sales_locations', $locations, 6 * HOUR_IN_SECONDS );
	return $locations;
}

/**
 * Location choices for the page. "board" = the locations picked in settings
 * (every location when none are picked).
 */
function cmb_sales_location_choices( array $locations ) {
	$settings = cmb_settings();
	$board    = array_values( array_filter( (array) $settings['location_ids'] ) );
	$names    = array();
	foreach ( $locations as $loc ) {
		$names[ $loc['id'] ] = $loc['name'];
	}
	$board_names = array();
	foreach ( $board as $id ) {
		$board_names[] = isset( $names[ $id ] ) ? $names[ $id ] : $id;
	}
	$choices = array();
	if ( $board ) {
		$choices[] = array(
			'key'   => 'board',
			'label' => implode( ' + ', $board_names ),
			'ids'   => $board,
		);
	}
	$active = array();
	foreach ( $locations as $loc ) {
		if ( 'INACTIVE' !== $loc['status'] ) {
			$active[] = $loc['id'];
		}
	}
	if ( count( $active ) > 1 || ! $board ) {
		$choices[] = array(
			'key'   => 'all',
			'label' => __( 'All locations', 'concession-menu-board' ),
			'ids'   => array_slice( $active, 0, 10 ), // Square allows 10 per search.
		);
	}
	foreach ( $locations as $loc ) {
		if ( 'INACTIVE' === $loc['status'] || ( 1 === count( $board ) && $board[0] === $loc['id'] ) ) {
			continue;
		}
		$choices[] = array(
			'key'   => $loc['id'],
			'label' => $loc['name'],
			'ids'   => array( $loc['id'] ),
		);
	}
	return $choices;
}

/**
 * Totals for one day.
 *
 * @param string $date     YYYY-MM-DD in the location's time zone; '' = today.
 * @param string $location 'board', 'all' or a Square location id.
 * @return array|WP_Error
 */
function cmb_sales_summary( $date, $location = 'board' ) {
	$locations = cmb_sales_locations();
	if ( is_wp_error( $locations ) ) {
		return $locations;
	}
	$choices = cmb_sales_location_choices( $locations );
	$choice  = null;
	foreach ( $choices as $c ) {
		if ( $c['key'] === $location ) {
			$choice = $c;
		}
	}
	if ( ! $choice ) {
		$choice = $choices ? $choices[0] : null;
	}
	if ( ! $choice || ! $choice['ids'] ) {
		return new WP_Error( 'cmb_no_locations', __( 'No Square locations found.', 'concession-menu-board' ) );
	}

	// Day boundaries in the location's own time zone.
	$tz_name = '';
	foreach ( $locations as $loc ) {
		if ( $loc['id'] === $choice['ids'][0] && ! empty( $loc['timezone'] ) ) {
			$tz_name = $loc['timezone'];
		}
	}
	try {
		$tz = $tz_name ? new DateTimeZone( $tz_name ) : wp_timezone();
	} catch ( Exception $e ) {
		$tz = wp_timezone();
	}
	$now   = new DateTimeImmutable( 'now', $tz );
	$today = $now->format( 'Y-m-d' );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		$date = $today;
	}
	$start = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $tz );
	if ( ! $start ) {
		$start = DateTimeImmutable::createFromFormat( '!Y-m-d', $today, $tz );
		$date  = $today;
	}
	$end = $start->modify( '+1 day' );

	$cache_key = 'cmb_sales_' . md5( $date . '|' . implode( ',', $choice['ids'] ) );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		$cached['choices'] = cmb_sales_public_choices( $choices );
		return $cached;
	}

	$orders = array();
	$cursor = null;
	$pages  = 0;
	do {
		$body = array(
			'location_ids' => $choice['ids'],
			'limit'        => 500,
			'query'        => array(
				'filter' => array(
					'state_filter'     => array( 'states' => array( 'COMPLETED' ) ),
					'date_time_filter' => array(
						'closed_at' => array(
							'start_at' => $start->format( DATE_RFC3339 ),
							'end_at'   => $end->format( DATE_RFC3339 ),
						),
					),
				),
				'sort'   => array(
					'sort_field' => 'CLOSED_AT',
					'sort_order' => 'ASC',
				),
			),
		);
		if ( $cursor ) {
			$body['cursor'] = $cursor;
		}
		$res = cmb_square_search( '/v2/orders/search', $body );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		foreach ( isset( $res['orders'] ) ? $res['orders'] : array() as $order ) {
			$orders[] = $order;
		}
		$cursor = isset( $res['cursor'] ) ? $res['cursor'] : null;
		$pages++;
	} while ( $cursor && $pages < 50 );

	$summary = cmb_sales_tally( $orders );

	$summary['date']        = $date;
	$summary['is_today']    = $date === $today;
	$summary['today']       = $today;
	$summary['timezone']    = $tz->getName();
	$summary['location']    = $choice['key'];
	$summary['location_label'] = $choice['label'];
	$summary['fetched_at']  = gmdate( 'c' );
	$summary['refresh_seconds'] = CMB_SALES_CACHE_SECONDS;

	// Past days don't change much: keep them longer.
	set_transient( $cache_key, $summary, $summary['is_today'] ? CMB_SALES_CACHE_SECONDS : 5 * MINUTE_IN_SECONDS );
	$summary['choices'] = cmb_sales_public_choices( $choices );
	return $summary;
}

function cmb_sales_public_choices( array $choices ) {
	return array_map(
		function ( $c ) {
			return array(
				'key'   => $c['key'],
				'label' => $c['label'],
			);
		},
		$choices
	);
}

function cmb_sales_money( $m ) {
	return isset( $m['amount'] ) ? (int) $m['amount'] : 0;
}

/**
 * Add up a list of Square orders. Amounts are in cents.
 */
function cmb_sales_tally( array $orders ) {
	$out = array(
		'orders'    => 0,
		'items_sold' => 0,
		'cash'      => 0,
		'card'      => 0,
		'other'     => 0,
		'tips'      => 0,
		'refunds'   => 0,
		'total'     => 0,
		'last_sale' => null,
		'items'     => array(),
	);
	$items        = array();
	$refund_seen  = array();
	$variation_ids = array();

	$add_item = function ( $li, $sign ) use ( &$items, &$variation_ids ) {
		$qty = isset( $li['quantity'] ) ? (float) $li['quantity'] : 0;
		if ( $qty <= 0 ) {
			return 0;
		}
		$vid  = isset( $li['catalog_object_id'] ) ? (string) $li['catalog_object_id'] : '';
		$name = isset( $li['name'] ) && '' !== $li['name'] ? $li['name'] : __( 'Custom amount', 'concession-menu-board' );
		$var  = isset( $li['variation_name'] ) ? trim( $li['variation_name'] ) : '';
		if ( '' !== $var && 0 !== strcasecmp( $var, 'Regular' ) ) {
			$name .= ' (' . $var . ')';
		}
		$key = $vid ? $vid : 'n:' . strtolower( $name );
		if ( ! isset( $items[ $key ] ) ) {
			$items[ $key ] = array(
				'name'  => $name,
				'qty'   => 0,
				'cents' => 0,
			);
		}
		$items[ $key ]['qty']   += $sign * $qty;
		$items[ $key ]['cents'] += $sign * cmb_sales_money( isset( $li['total_money'] ) ? $li['total_money'] : array() );
		if ( $vid ) {
			$variation_ids[ $vid ] = true;
		}
		return $sign * $qty;
	};

	foreach ( $orders as $order ) {
		$lines = isset( $order['line_items'] ) ? $order['line_items'] : array();
		if ( $lines ) {
			$out['orders']++;
			if ( ! empty( $order['closed_at'] ) && ( ! $out['last_sale'] || $order['closed_at'] > $out['last_sale'] ) ) {
				$out['last_sale'] = $order['closed_at'];
			}
		}
		foreach ( $lines as $li ) {
			$out['items_sold'] += $add_item( $li, 1 );
		}
		// Items handed back in an itemized refund.
		foreach ( isset( $order['returns'] ) ? $order['returns'] : array() as $ret ) {
			foreach ( isset( $ret['return_line_items'] ) ? $ret['return_line_items'] : array() as $li ) {
				$out['items_sold'] += $add_item( $li, -1 );
			}
		}
		foreach ( isset( $order['tenders'] ) ? $order['tenders'] : array() as $t ) {
			$amount = cmb_sales_money( isset( $t['amount_money'] ) ? $t['amount_money'] : array() );
			$tip    = cmb_sales_money( isset( $t['tip_money'] ) ? $t['tip_money'] : array() );
			$type   = isset( $t['type'] ) ? $t['type'] : 'OTHER';
			if ( 'NO_SALE' === $type ) {
				continue;
			}
			$out['tips'] += $tip;
			$sale         = $amount - $tip; // A tender's amount includes its tip.
			if ( 'CASH' === $type ) {
				$out['cash'] += $sale;
			} elseif ( 'CARD' === $type || 'WALLET' === $type ) {
				$out['card'] += $sale;
			} else {
				$out['other'] += $sale;
			}
		}
		foreach ( isset( $order['refunds'] ) ? $order['refunds'] : array() as $r ) {
			$status = isset( $r['status'] ) ? $r['status'] : '';
			$id     = isset( $r['id'] ) ? $r['id'] : md5( wp_json_encode( $r ) );
			if ( isset( $refund_seen[ $id ] ) || in_array( $status, array( 'REJECTED', 'FAILED' ), true ) ) {
				continue;
			}
			$refund_seen[ $id ] = true;
			$out['refunds']    += cmb_sales_money( isset( $r['amount_money'] ) ? $r['amount_money'] : array() );
		}
	}

	// Show products under their board names (e.g. a renamed "Lemonade").
	if ( $variation_ids ) {
		$posts = get_posts(
			array(
				'post_type'      => 'cmb_item',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => -1,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => '_cmb_square_variation_id',
						'value'   => array_keys( $variation_ids ),
						'compare' => 'IN',
					),
				),
			)
		);
		foreach ( $posts as $post ) {
			$vid = get_post_meta( $post->ID, '_cmb_square_variation_id', true );
			if ( isset( $items[ $vid ] ) ) {
				$items[ $vid ]['name'] = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
			}
		}
	}

	$items = array_values(
		array_filter(
			$items,
			function ( $i ) {
				return $i['qty'] > 0;
			}
		)
	);
	usort(
		$items,
		function ( $a, $b ) {
			return $b['qty'] <=> $a['qty'] ?: strcasecmp( $a['name'], $b['name'] );
		}
	);
	foreach ( $items as &$i ) {
		$i['qty'] = round( $i['qty'], 3 ) == (int) $i['qty'] ? (int) $i['qty'] : round( $i['qty'], 3 ); // phpcs:ignore Universal.Operators.StrictComparisons
	}
	unset( $i );

	$out['items_sold'] = round( $out['items_sold'], 3 ) == (int) $out['items_sold'] ? (int) $out['items_sold'] : round( $out['items_sold'], 3 ); // phpcs:ignore Universal.Operators.StrictComparisons
	$out['items']      = $items;
	$out['total']      = $out['cash'] + $out['card'] + $out['other'] + $out['tips'] - $out['refunds'];
	return $out;
}

add_action(
	'template_redirect',
	function () {
		if ( ! get_query_var( 'cmb_sales' ) ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' ); // Don't leak the secret link to other sites.
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( cmb_sales_key_ok( $key ) ) {
			cmb_output_sales_page( $key );
			exit;
		}
		if ( '' !== $key ) {
			status_header( 403 );
			echo '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><body style="font:16px system-ui;padding:2em">';
			echo esc_html__( 'This sales link is no longer valid. Ask an administrator for the current link.', 'concession-menu-board' );
			exit;
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( cmb_sales_url() ) );
			exit;
		}
		if ( ! current_user_can( CMB_CAP_SALES ) ) {
			status_header( 403 );
			echo '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><body style="font:16px system-ui;padding:2em">';
			echo esc_html__( 'Your account is not allowed to see sales. Ask an administrator.', 'concession-menu-board' );
			echo ' <a href="' . esc_url( wp_logout_url( cmb_sales_url() ) ) . '">' . esc_html__( 'Log out', 'concession-menu-board' ) . '</a>';
			exit;
		}
		cmb_output_sales_page();
		exit;
	},
	4
);

function cmb_output_sales_page( $key = '' ) {
	header( 'Content-Type: text/html; charset=utf-8' );
	$b    = cmb_brand();
	$boot = $key
		? array(
			'api'  => rest_url( 'cmb/v1/sales' ),
			'key'  => $key,
			'logo' => $b['logo'],
		)
		: array(
			'api'    => rest_url( 'cmb/v1/sales' ),
			'nonce'  => wp_create_nonce( 'wp_rest' ),
			'logo'   => $b['logo'],
			'back'   => current_user_can( CMB_CAP_EDIT ) ? cmb_manage_url() : '',
			'logout' => wp_logout_url( cmb_sales_url() ),
		);
	$css = CMB_URL . 'assets/sales.css?ver=' . rawurlencode( CMB_VERSION );
	$js  = CMB_URL . 'assets/sales.js?ver=' . rawurlencode( CMB_VERSION );
	?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<meta name="theme-color" content="<?php echo esc_attr( $b['bg'] ); ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Sales">
<?php if ( $b['logo'] ) : ?>
<link rel="apple-touch-icon" href="<?php echo esc_url( $b['logo'] ); ?>">
<link rel="icon" href="<?php echo esc_url( $b['logo'] ); ?>">
<?php endif; ?>
<title><?php esc_html_e( 'Sales tally', 'concession-menu-board' ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( $css ); ?>">
<style>:root{--brand:<?php echo esc_html( $b['panel'] ); ?>;--brand-dark:<?php echo esc_html( $b['bg'] ); ?>}</style>
</head>
<body>
<div id="app"><p class="loading"><?php esc_html_e( 'Loading…', 'concession-menu-board' ); ?></p></div>
<script>window.CMB_SALES = <?php echo wp_json_encode( $boot ); ?>;</script>
<script src="<?php echo esc_url( $js ); ?>"></script>
</body>
</html>
	<?php
}
