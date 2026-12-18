<?php
$fails = 0;
function ok( $cond, $msg ) { global $fails; echo ( $cond ? "PASS " : "FAIL " ) . $msg . "\n"; if ( ! $cond ) $fails++; }
function find( $name ) { foreach ( cmb_get_items( true ) as $i ) if ( $i['name'] === $name ) return $i; return null; }

delete_option( 'cmb_dev_mutations' );
update_option( 'cmb_settings', array(
	'access_token' => 'test-token', 'environment' => 'production',
	'location_ids' => array( 'TESTID07', 'TESTID08' ),
	'board_category_ids' => array( 'TESTID09','TESTID10','TESTID11','TESTID12','TESTID13','TESTID14' ),
	'skip_patterns' => "Vol -", 'auto_sync' => 1 ) );

$r = cmb_run_square_sync();
print_r( $r );
ok( $r['ok'] && $r['created'] > 30, 'first sync creates items' );
ok( null === find( 'Vol - HOT DOG' ), 'Vol - items skipped' );
ok( null === find( 'Membership : $10' ), 'items only at other locations skipped' );
$hd = find( 'Hotdog' );
ok( $hd && 300 === $hd['price_cents'] && ! $hd['hidden'], 'Hotdog $3 on board' );
$g = find( 'Gatorade' );
ok( $g && $g['hidden'], 'uncategorized Gatorade imported hidden' );
ok( find( 'Nachos Supreme (Small)' ) && 650 === find( 'Nachos Supreme (Large)' )['price_cents'], 'multi-variation split' );
ok( 'https://example.com/pulled-pork.jpg' === find( 'Pulled Pork' )['image'], 'image from IMAGE object' );
$coffee = find( 'Coffee' );
$terms = wp_get_object_terms( $coffee['id'], 'cmb_category', array( 'fields' => 'names' ) );
ok( array( 'Drinks' ) === $terms, 'Coffee in first board category (Drinks)' );

// Second sync: idempotent.
$r2 = cmb_run_square_sync();
ok( 0 === $r2['created'] && 0 === $r2['updated'] && 0 === $r2['removed'], 'second sync changes nothing' );

// Local overrides survive; Square changes flow when not overridden.
$v0 = cmb_get_version();
cmb_update_item( $hd['id'], array( 'price_cents' => 350, 'sold_out' => true ) );
ok( cmb_get_version() !== $v0, 'edit bumps version' );
$pop = find( 'Popcorn' );
cmb_update_item( $pop['id'], array( 'name' => 'Fresh Popcorn' ) );
update_option( 'cmb_dev_mutations', array( 'price:TESTID01=275', 'rename:TESTID15=Hot Dog', 'remove:TESTID16' ) );
$r3 = cmb_run_square_sync();
$hd = cmb_get_item( $hd['id'] );
ok( 350 === $hd['price_cents'] && 275 === $hd['square_price_cents'], 'local price kept, Square price recorded' );
ok( 'Hot Dog' === $hd['name'], 'Square rename flows when name not overridden' );
ok( $hd['sold_out'], 'sold out untouched by sync' );
ok( 'Fresh Popcorn' === cmb_get_item( $pop['id'] )['name'], 'local name kept' );
ok( 1 === $r3['removed'] && cmb_get_item( find( 'Pulled Pork' )['id'] )['square_removed'], 'removed from Square flagged' );

// Board payload.
$menu = cmb_build_menu();
$names = array(); foreach ( $menu['sections'] as $s ) foreach ( $s['items'] as $i ) $names[] = $i['name'];
ok( ! in_array( 'Pulled Pork', $names, true ) && ! in_array( 'Gatorade', $names, true ), 'menu excludes removed and hidden' );
ok( in_array( 'Hot Dog', $names, true ), 'menu includes Hot Dog' );
echo 'Sections: ' . implode( ', ', wp_list_pluck( $menu['sections'], 'name' ) ) . "\n";

// Reset price, return item.
cmb_update_item( $hd['id'], array( 'reset_price' => true ) );
ok( 275 === cmb_get_item( $hd['id'] )['price_cents'] && ! cmb_get_item( $hd['id'] )['price_override'], 'reset price to Square' );
delete_option( 'cmb_dev_mutations' );
$r4 = cmb_run_square_sync();
ok( ! cmb_get_item( find( 'Pulled Pork' )['id'] )['square_removed'], 'item back in Square is restored' );
ok( 1 === cmb_reset_sold_out(), 'reset sold out clears 1' );

// Local item lifecycle.
$local = cmb_create_local_item( array( 'name' => 'Walking Taco', 'price_cents' => 500 ) );
ok( ! is_wp_error( $local ) && 'local' === $local['source'] && 500 === $local['price_cents'], 'create local item' );
$res = cmb_remove_item( $local['id'] );
ok( $res['removed'] && null === cmb_get_item( $local['id'] ), 'delete local item' );
$res = cmb_remove_item( $g['id'] );
ok( ! $res['removed'] && $res['hidden'], 'remove Square item hides it' );

// Bad token.
$s = cmb_settings(); $s['access_token'] = 'wrong'; update_option( 'cmb_settings', $s );
$bad = cmb_run_square_sync();
ok( ! $bad['ok'] && false !== strpos( $bad['message'], 'authorized' ), 'bad token reported' );
$s['access_token'] = 'test-token'; update_option( 'cmb_settings', $s );

echo $fails ? "\n$fails FAILED\n" : "\nALL PASSED\n";
