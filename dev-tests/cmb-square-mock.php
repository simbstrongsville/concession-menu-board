<?php
/**
 * DEV ONLY: answers Square API calls from local fixture files.
 * Option cmb_dev_mutations (array) lets tests change the catalog:
 *   price:<variation_id>=<cents>, remove:<item_id>, rename:<item_id>=<name>
 */
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( false === strpos( $url, 'connect.squareup' ) ) {
		return $pre;
	}
	$dir = '/home/claude/cmb/dev/fixtures/';
	if ( 'Bearer test-token' !== ( $args['headers']['Authorization'] ?? '' ) ) {
		return array( 'response' => array( 'code' => 401, 'message' => 'Unauthorized' ), 'body' => json_encode( array( 'errors' => array( array( 'detail' => 'This request could not be authorized.' ) ) ) ), 'headers' => array(), 'cookies' => array() );
	}
	$parts = wp_parse_url( $url );
	parse_str( $parts['query'] ?? '', $q );
	if ( false !== strpos( $parts['path'], '/v2/orders/search' ) ) {
		$req   = json_decode( $args['body'], true );
		$start = strtotime( $req['query']['filter']['date_time_filter']['closed_at']['start_at'] );
		update_option( 'cmb_dev_orders_calls', (int) get_option( 'cmb_dev_orders_calls', 0 ) + 1 );
		$m  = function ( $c ) { return array( 'amount' => $c, 'currency' => 'USD' ); };
		$li = function ( $vid, $name, $qty, $each ) use ( $m ) { $o = array( 'quantity' => (string) $qty, 'name' => $name, 'variation_name' => 'Regular', 'total_money' => $m( $qty * $each ) ); if ( $vid ) $o['catalog_object_id'] = $vid; return $o; };
		$t  = function ( $type, $amt, $tip = 0 ) use ( $m ) { $o = array( 'type' => $type, 'amount_money' => $m( $amt ) ); if ( $tip ) $o['tip_money'] = $m( $tip ); return $o; };
		$orders = array(
			array( 'line_items' => array( $li( 'TESTID01', 'Hotdog', 2, 300 ), $li( 'TESTID02', 'Water', 1, 300 ) ), 'tenders' => array( $t( 'CASH', 900 ) ) ),
			array( 'line_items' => array( $li( 'TESTID03', 'Popcorn', 1, 200 ) ), 'tenders' => array( $t( 'CARD', 250, 50 ) ) ),
			array( 'line_items' => array( $li( 'TESTID04', 'Pizza : Cheese', 3, 300 ) ), 'tenders' => array( $t( 'CARD', 1000, 100 ) ) ),
			array( 'line_items' => array( $li( 'TESTID05', 'Coke : Regular', 2, 400 ) ), 'tenders' => array( $t( 'CASH', 800 ) ) ),
			array( 'line_items' => array( $li( 'TESTID06', 'Nachos & Cheese', 1, 300 ), $li( 'TESTID03', 'Popcorn', 2, 200 ) ), 'tenders' => array( $t( 'CARD', 700 ) ), 'refunds' => array( array( 'id' => 'R1', 'status' => 'COMPLETED', 'amount_money' => $m( 200 ) ) ) ),
			array( 'returns' => array( array( 'return_line_items' => array( $li( 'TESTID03', 'Popcorn', 1, 200 ) ) ) ), 'refunds' => array( array( 'id' => 'R1', 'status' => 'COMPLETED', 'amount_money' => $m( 200 ) ) ) ),
			array( 'line_items' => array( array( 'quantity' => '1', 'item_type' => 'CUSTOM_AMOUNT', 'total_money' => $m( 500 ) ) ), 'tenders' => array( $t( 'OTHER', 500 ) ) ),
			array( 'line_items' => array( $li( 'TESTID01', 'Hotdog', 1, 300 ) ), 'tenders' => array( $t( 'CASH', 100 ), $t( 'CARD', 200 ) ) ),
		);
		for ( $i = 0; $i < (int) get_option( 'cmb_dev_orders_extra', 0 ); $i++ ) {
			$orders[] = array( 'line_items' => array( $li( 'TESTID02', 'Water', 1, 300 ) ), 'tenders' => array( $t( 'CASH', 300 ) ) );
		}
		$in = in_array( 'TESTID07', $req['location_ids'], true );
		foreach ( $orders as $i => &$o ) { $o['id'] = 'O' . $i; $o['state'] = 'COMPLETED'; $o['location_id'] = 'TESTID07'; $o['closed_at'] = gmdate( 'Y-m-d\TH:i:s\Z', $start + 18 * 3600 + $i * 300 ); }
		unset( $o );
		$body = json_encode( array( 'orders' => $in ? $orders : array() ) );
	} elseif ( false !== strpos( $parts['path'], '/v2/locations' ) ) {
		$body = file_get_contents( $dir . 'locations.json' );
	} else {
		$types = explode( ',', $q['types'] ?? '' );
		$page  = ( ( $q['cursor'] ?? '' ) === 'PAGE2' ) ? 2 : 1;
		$data  = json_decode( file_get_contents( $dir . "catalog-page$page.json" ), true );
		$data['objects'] = array_values( array_filter( $data['objects'], function ( $o ) use ( $types ) { return in_array( $o['type'], $types, true ); } ) );
		foreach ( (array) get_option( 'cmb_dev_mutations', array() ) as $m ) {
			list( $op, $rest ) = explode( ':', $m, 2 );
			foreach ( $data['objects'] as $i => &$o ) {
				if ( 'ITEM' !== $o['type'] ) continue;
				if ( 'remove' === $op && $o['id'] === $rest ) unset( $data['objects'][ $i ] );
				if ( 'rename' === $op ) { list( $id, $name ) = explode( '=', $rest, 2 ); if ( $o['id'] === $id ) $o['item_data']['name'] = $name; }
				if ( 'price' === $op ) { list( $vid, $c ) = explode( '=', $rest, 2 ); foreach ( $o['item_data']['variations'] as &$v ) { if ( $v['id'] === $vid ) $v['item_variation_data']['price_money']['amount'] = (int) $c; } unset( $v ); }
			}
			unset( $o );
		}
		$data['objects'] = array_values( $data['objects'] );
		if ( 1 === $page && in_array( 'ITEM', $types, true ) ) {
			$data['cursor'] = 'PAGE2';
		} else {
			unset( $data['cursor'] );
		}
		if ( ! in_array( 'ITEM', $types, true ) && 1 === $page ) { // CATEGORY-only request: serve page 2's categories directly.
			$p2 = json_decode( file_get_contents( $dir . 'catalog-page2.json' ), true );
			$data['objects'] = array_values( array_filter( $p2['objects'], function ( $o ) use ( $types ) { return in_array( $o['type'], $types, true ); } ) );
			unset( $data['cursor'] );
		}
		$body = json_encode( $data );
	}
	return array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'body' => $body, 'headers' => array(), 'cookies' => array() );
}, 10, 3 );
