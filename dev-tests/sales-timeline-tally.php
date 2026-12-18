<?php
define('ABSPATH','/'); 
function __($s){return $s;} function add_action(){} function add_filter(){} function wp_timezone(){return new DateTimeZone('UTC');}
function get_posts(){return array();} function wp_json_encode($x){return json_encode($x);}
require $argv[1];
$tz=new DateTimeZone('America/New_York');
$li=function($vid,$n,$q){return array('catalog_object_id'=>$vid,'name'=>$n,'quantity'=>(string)$q,'total_money'=>array('amount'=>300*$q));};
$orders=array(
 array('closed_at'=>'2026-12-17T23:02:00Z','line_items'=>array($li('H','Hotdog',2),$li('W','Water',1))),
 array('closed_at'=>'2026-12-17T23:04:59Z','line_items'=>array($li('H','Hotdog',1))),
 array('closed_at'=>'2026-12-17T23:35:10Z','line_items'=>array($li('H','Hotdog',1))),
 array('closed_at'=>'2026-12-17T23:36:00Z','returns'=>array(array('return_line_items'=>array($li('H','Hotdog',1))))),
);
$r=cmb_sales_tally($orders,$tz);
echo json_encode($r['items']),"\n";
// 18:00 local = slot 216; 18:35 = 223
$h=$r['items'][0];
echo ($h['times']===array(array(216,3)) && $h['qty']===3) ? "PASS\n" : "FAIL\n";
