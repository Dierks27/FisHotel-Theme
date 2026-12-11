<?php
/**
 * Gift cards and other items that are not shipped stay out of combined
 * boxes (Fulfillment orders). Runs the theme's real files on the stand-in
 * checkout of tests/lib/checkout-stubs.php. No WordPress, no database.
 *
 *   php tests/gift-cards-out-of-boxes-test.php
 *
 * The rule (reorder-helpers.php, fishotel_line_ships_in_box()): a line has
 * nothing to put in a box when its product is a gift card (the gift card
 * plugin's product meta _gift_card = 'yes'), when its product needs no
 * shipping (WooCommerce's Virtual tick box), or when staff marked the line
 * "never ships" (_fishotel_line_status = 'na'). A line with no product of
 * its own (an invoice's fish) ships, as before.
 *
 *   - An order with nothing to ship never joins a box: not offered at the
 *     checkout, not combined after paying, not listed by Scan Combinable,
 *     and combining it by hand is refused with one plain sentence.
 *   - An order with fish (or dry goods) AND a gift card joins its box as
 *     before, but only its shippable lines are copied onto the box, and
 *     the box's total counts only those lines.
 *   - Boxes made before this rule that hold a gift card line, or an order
 *     with nothing to ship, are listed for staff, read only.
 *
 * Every order, customer, address, day, product and price here is invented.
 * "Today" is Tuesday, December 1, 2026.
 *
 * @package FisHotel
 */

require __DIR__ . '/lib/checkout-stubs.php';
require_once dirname( __DIR__ ) . '/inc/order-fulfillment/class-fishotel-order-fulfillment.php';

/* The shop's products by id (a variation's parent is looked up here). */
$GLOBALS['fh_products'] = [];
function wc_get_product( $id ) { return isset( $GLOBALS['fh_products'][ (int) $id ] ) ? $GLOBALS['fh_products'][ (int) $id ] : false; }
function get_the_terms( $id, $taxonomy ) { return false; }
/* What the code writes to WooCommerce's log. */
$GLOBALS['fh_logged'] = [];
class FH_Logger {
	public function __call( $level, $args ) { $GLOBALS['fh_logged'][] = $level . ': ' . (string) $args[0]; }
}
function wc_get_logger() { return new FH_Logger(); }
// The invoice module (its "is this an invoice product" answer) and the box e-mail.
if ( ! class_exists( 'WC_Order_Item' ) ) {
	class WC_Order_Item {}
}
require_once dirname( __DIR__ ) . '/inc/invoice-lines.php';
if ( ! defined( 'WEEK_IN_SECONDS' ) ) {
	define( 'WEEK_IN_SECONDS', 604800 );
}
require_once dirname( __DIR__ ) . '/inc/email/class-fishotel-consolidated-shipping-email.php';

class FH_Redirect extends Exception {}
function wp_safe_redirect( $url ) { throw new FH_Redirect( $url ); }
function check_admin_referer( $action ) { return true; }
function wp_die( $message = '' ) { throw new FH_Redirect( 'died' ); }
if ( ! function_exists( 'wc_price' ) ) {
	function wc_price( $n ) { return '$' . number_format( (float) $n, 2 ); }
}
function wc_get_price_decimals() { return 2; }
$GLOBALS['fh_refunds_made'] = [];
function wc_create_refund( array $args ) { $GLOBALS['fh_refunds_made'][] = $args; return new WP_Error( 'test', 'not made in this test' ); }

function private_call( $class, $method, array $args = [] ) {
	$m = new ReflectionMethod( $class, $method );
	$m->setAccessible( true );
	return $m->invokeArgs( null, $args );
}
function force_combine( $order_id ) {
	$_GET = [ 'order_id' => (string) $order_id ];
	try {
		FisHotel_Fulfillment::handle_force_combine();
	} catch ( FH_Redirect $e ) {
		$_GET = [];
		return $e->getMessage();
	}
	$_GET = [];
	return '';
}

/* Products. */
function gift_card( $id = 701 ) { return new WC_Product( '', [ 'id' => $id, 'gift_card' => true, 'virtual' => true ] ); }
function physical_gift_card( $id = 702 ) { return new WC_Product( '', [ 'id' => $id, 'gift_card' => true ] ); }
function virtual_product( $id = 703 ) { return new WC_Product( '', [ 'id' => $id, 'virtual' => true ] ); }
function fish_product( $id = 704 ) { return new WC_Product( 'premium', [ 'id' => $id ] ); }
function dry_product( $id = 705 ) { return new WC_Product( '', [ 'id' => $id ] ); }

/** One order line. */
function line( $id, $name, WC_Product $product, $subtotal = 0, array $meta = [] ) {
	return new WC_Order_Item_Product( [ 'id' => $id, 'name' => $name, 'product' => $product, 'subtotal' => $subtotal, 'meta' => $meta ] );
}

/** What the checkout tells a customer with these products in the cart. */
function told_cart( $customer, array $address, array $products ) {
	$GLOBALS['fh_cart_products'] = $products;
	$t = told( $customer, 'c' . $customer . '@example.test', $address, $products[0]->get_shipping_class() );
	return $t;
}
/** Place and pay an order with these lines, as the checkout would save it. */
function buy( $id, array $t, array $lines, $picked = '' ) {
	$items = [];
	foreach ( $lines as $l ) {
		$items[ $l->get_id() ] = $l;
	}
	place( $id, $t, $picked, [ 'items' => $items ] );
	$GLOBALS['fh_cart_products'] = [];
	return pay( $id );
}
/** The names of the box's lines that came from one order. */
function box_lines( $box_id, $source_id ) {
	$names = [];
	foreach ( wc_get_order( $box_id )->get_items() as $l ) {
		if ( (int) $l->get_meta( '_fishotel_source_order' ) === (int) $source_id ) {
			$names[] = $l->get_name();
		}
	}
	return $names;
}
function notes_about_boxes( WC_Order $o ) {
	return array_values( array_filter( $o->notes, static function ( $n ) {
		return false !== stripos( (string) $n, 'box' ) || false !== stripos( (string) $n, 'combine' ) || false !== stripos( (string) $n, 'fulfillment' );
	} ) );
}

/* ---- 0. The one rule ------------------------------------------------ */

echo "The one rule: which lines go in a box\n";
check( 'a gift card line has nothing to put in a box', false === fishotel_line_ships_in_box( line( 1, 'Gift Card $50', gift_card() ) ) );
check( 'a gift card without the Virtual tick has nothing to put in a box either', false === fishotel_line_ships_in_box( line( 2, 'Gift Card $25', physical_gift_card() ) ) );
check( 'a virtual product that is not a gift card has nothing to put in a box', false === fishotel_line_ships_in_box( line( 3, 'Sample Video Consult', virtual_product() ) ) );
check( 'a line staff marked "never ships" (N/A) has nothing to put in a box', false === fishotel_line_ships_in_box( line( 4, 'Sample Food', dry_product(), 0, [ '_fishotel_line_status' => 'na' ] ) ) );
check( 'a fish ships', true === fishotel_line_ships_in_box( line( 5, 'Sample Tang', fish_product() ) ) );
check( 'dry goods ship', true === fishotel_line_ships_in_box( line( 6, 'Sample Net', dry_product() ) ) );
check( 'an invoice fish line (no product of its own) ships', true === fishotel_line_ships_in_box( new WC_Order_Item_Product( [ 'id' => 7, 'name' => 'Sample Goby', 'product' => false, 'meta' => [ '_fh_invoice_fish' => '1' ] ] ) ) );
check( 'an invoice line whose product has the Virtual tick still ships (its fish are in it)', true === fishotel_line_ships_in_box( line( 8, 'Invoice for Sam Example', virtual_product( 706 ), 0, [ '_fh_invoice_lines' => '[{"name":"Sample Goby","qty":1}]' ] ) ) );
check( '… and so does an itemised invoice fish line with such a product', true === fishotel_line_ships_in_box( line( 9, 'Sample Goby', virtual_product( 707 ), 0, [ '_fh_invoice_fish' => '1' ] ) ) );
fh_order( 100, 'ship', [ 'customer' => 99, 'items' => [ 1001 => line( 1001, 'Gift Card $50', gift_card() ), 1002 => line( 1002, 'Gift Card $25', gift_card() ) ] ] );
fh_order( 101, 'ship', [ 'customer' => 99, 'items' => [ 1011 => line( 1011, 'Gift Card $50', gift_card() ), 1012 => line( 1012, 'Sample Tang', fish_product() ) ] ] );
check( 'an order of gift cards only has nothing to ship', true === fishotel_order_has_nothing_to_ship( wc_get_order( 100 ) ) );
check( 'an order with a fish and a gift card has something to ship', false === fishotel_order_has_nothing_to_ship( wc_get_order( 101 ) ) );
check( 'an order with no lines is not called "nothing to ship" (left as it was)', false === fishotel_order_has_nothing_to_ship( new WC_Order( [ 'id' => 102, 'items' => [] ] ) ) );

/* ---- 1. A gift card only, while the customer's box is open ------------- */

echo "\nLogged in, two orders already in one open box, only a gift card in the cart\n";
$box  = open_box( 2001, 2002, 21, home( 21 ) );
$made = boxes_made();
$t    = told_cart( 21, home( 21 ), [ gift_card() ] );
check( 'no "ships with your order" card, no order named', '' === $t['card'] && 0 === $t['host'], wp_strip_all_tags( $t['card'] ) );
check( 'no notice about combining', '[]' === $t['notices'], $t['notices'] );
check( 'no delivery day handed over from the box', '' === $t['day'], $t['day'] );
check( 'no $0.00 "Piggybacking" shipping line', 59.99 === $t['cost'] && 'UPS Overnight' === $t['label'], $t['label'] . ' ' . $t['cost'] );
$gc = buy( 2003, $t, [ line( 20031, 'Gift Card $50', gift_card(), 50 ) ] );
check( 'the new order is not marked as riding with the open order', '' === (string) $gc->get_meta( '_fishotel_piggyback_of' ) );
check( 'after paying: it is in no box, the box still holds the two orders, no box was made', 0 === box_of( 2003 ) && [ 2001, 2002 ] === box_orders( $box ) && $made === boxes_made(), json_encode( box_orders( $box ) ) );
check( 'no staff note about boxes on the gift card order', [] === notes_about_boxes( $gc ), json_encode( $gc->notes ) );
check( 'the box has no gift card line', [] === box_lines( $box, 2003 ) );
check( 'the gift card order keeps its line', 1 === count( $gc->get_items() ) );
pay( 2003 );
check( 'the payment reported a second time changes nothing', 0 === box_of( 2003 ) && $made === boxes_made() );

echo "\nThe same with a gift card that has no Virtual tick\n";
$box22 = open_box( 2101, 2102, 22, home( 22 ) );
$t     = told_cart( 22, home( 22 ), [ physical_gift_card() ] );
check( 'not offered: no card, no order named', '' === $t['card'] && 0 === $t['host'] );
buy( 2103, $t, [ line( 21031, 'Gift Card $25', physical_gift_card(), 25 ) ] );
check( 'not combined', 0 === box_of( 2103 ) && [ 2101, 2102 ] === box_orders( $box22 ) );

/* ---- 2. A fish and a gift card, while the box is open ------------------- */

echo "\nLogged in, an open box, a fish AND a gift card in the cart\n";
$box23 = open_box( 2201, 2202, 23, home( 23 ) );
$made  = boxes_made();
$t     = told_cart( 23, home( 23 ), [ fish_product(), gift_card() ] );
check( 'offered as before: the card names the newest open order, $0 shipping, the box\'s day', 2202 === $t['host'] && 0.0 === $t['cost'] && '2026-12-08' === $t['day'], json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
$mixed = buy( 2203, $t, [ line( 22031, 'Sample Tang', fish_product(), 80 ), line( 22032, 'Gift Card $50', gift_card(), 50 ) ] );
check( 'after paying: it joins the SAME box, no second box', $box23 === box_of( 2203 ) && [ 2201, 2202, 2203 ] === box_orders( $box23 ) && $made === boxes_made() );
check( 'the box holds the fish line only', [ 'Sample Tang' ] === box_lines( $box23, 2203 ), json_encode( box_lines( $box23, 2203 ) ) );
check( 'the box\'s total counts the fish, not the gift card', '80.00' === (string) wc_get_order( $box23 )->get_meta( '_fishotel_fulfillment_total' ), (string) wc_get_order( $box23 )->get_meta( '_fishotel_fulfillment_total' ) );
check( 'the customer\'s own order still has both lines', 2 === count( $mixed->get_items() ) );

echo "\nA fish and a gift card, and a box is made (no box yet)\n";
fh_order( 2301, 'ship', [ 'customer' => 24, 'email' => 'c24@example.test', 'address' => home( 24 ), 'items' => [ 23011 => line( 23011, 'Sample Wrasse', fish_product(), 60 ) ] ] );
$t = told_cart( 24, home( 24 ), [ fish_product(), gift_card() ] );
buy( 2302, $t, [ line( 23021, 'Sample Tang', fish_product(), 80 ), line( 23022, 'Gift Card $50', gift_card(), 50 ) ] );
$box24 = box_of( 2302 );
check( 'one box with both orders', $box24 > 0 && [ 2301, 2302 ] === box_orders( $box24 ) );
check( 'its lines: the two fish, no gift card', [ 'Sample Wrasse' ] === box_lines( $box24, 2301 ) && [ 'Sample Tang' ] === box_lines( $box24, 2302 ), json_encode( [ box_lines( $box24, 2301 ), box_lines( $box24, 2302 ) ] ) );
check( 'its total: 60 + 80', '140.00' === (string) wc_get_order( $box24 )->get_meta( '_fishotel_fulfillment_total' ), (string) wc_get_order( $box24 )->get_meta( '_fishotel_fulfillment_total' ) );

/* ---- 3. Two gift-card-only orders ------------------------------------- */

echo "\nTwo gift-card-only orders of one customer, nothing else open\n";
$made = boxes_made();
$t    = told_cart( 25, home( 25 ), [ gift_card() ] );
buy( 2401, $t, [ line( 24011, 'Gift Card $50', gift_card(), 50 ) ] );
$t = told_cart( 25, home( 25 ), [ gift_card() ] );
check( 'the second checkout is not told it ships with the first', '' === $t['card'] && 0 === $t['host'] );
buy( 2402, $t, [ line( 24021, 'Gift Card $25', gift_card(), 25 ) ] );
check( 'no box is made of them', 0 === box_of( 2401 ) && 0 === box_of( 2402 ) && $made === boxes_made() );
$groups = [];
foreach ( FisHotel_Fulfillment::scan_combinable_groups() as $g ) {
	$groups[ $g['key'] ] = $g['orders'];
}
check( 'Scan Combinable does not list them', ! isset( $groups['cid:25'] ), json_encode( $groups ) );

echo "\nA fish order after a gift-card-only order\n";
$t = told_cart( 25, home( 25 ), [ fish_product() ] );
check( 'the gift card order is not an open order to ship with: no card, shipping at its price', '' === $t['card'] && 0 === $t['host'] && 59.99 === $t['cost'] );
buy( 2403, $t, [ line( 24031, 'Sample Tang', fish_product(), 80 ) ], '2026-12-10' );
check( 'the fish order is in no box with the gift cards', 0 === box_of( 2403 ) && $made === boxes_made() );

/* ---- 4. A gift card with no open order (unchanged) --------------------- */

echo "\nA gift card, and the customer has no open order (as before)\n";
$t = told_cart( 26, home( 26 ), [ gift_card() ] );
check( 'nothing told: no card, no notice, no day, shipping line as it was', '' === $t['card'] && '[]' === $t['notices'] && '' === $t['day'] && 59.99 === $t['cost'] && 'UPS Overnight' === $t['label'] );
$o = buy( 2501, $t, [ line( 25011, 'Gift Card $50', gift_card(), 50 ) ] );
check( 'in no box, no note', 0 === box_of( 2501 ) && [] === $o->notes, json_encode( $o->notes ) );

/* ---- 5. A virtual product that is not a gift card ---------------------- */

echo "\nA virtual product that is not a gift card, with an open box\n";
$box27 = open_box( 2601, 2602, 27, home( 27 ) );
$t     = told_cart( 27, home( 27 ), [ virtual_product() ] );
check( 'not offered', '' === $t['card'] && 0 === $t['host'] && 59.99 === $t['cost'] );
buy( 2603, $t, [ line( 26031, 'Sample Video Consult', virtual_product(), 30 ) ] );
check( 'not combined', 0 === box_of( 2603 ) && [ 2601, 2602 ] === box_orders( $box27 ) );

/* ---- 6. Dry goods only (as before) ------------------------------------- */

echo "\nDry goods only, with an open box (as before)\n";
$box28 = open_box( 2701, 2702, 28, home( 28 ) );
$t     = told_cart( 28, home( 28 ), [ dry_product() ] );
check( 'offered: the card names the open order, $0 shipping', 2702 === $t['host'] && 0.0 === $t['cost'] && false !== strpos( $t['card'], 'existing order #2702' ) );
buy( 2703, $t, [ line( 27031, 'Sample Net', dry_product(), 12 ) ] );
check( 'joins the box with its line', $box28 === box_of( 2703 ) && [ 'Sample Net' ] === box_lines( $box28, 2703 ) );

/* ---- 7. A paid invoice ------------------------------------------------- */

echo "\nAn invoice paid on the pay page\n";
$box29 = open_box( 2801, 2802, 29, home( 29 ) );
fh_order( 2803, 'ship', [ 'customer' => 29, 'email' => 'c29@example.test', 'address' => home( 29 ), 'status' => 'pending', 'meta' => [], 'items' => [ 28031 => line( 28031, 'Gift Card $100', gift_card(), 100 ) ] ] );
check( 'an invoice for a gift card only: the pay page is handed no box day', '' === FisHotel_Fulfillment::day_for_next_order( wc_get_order( 2803 ) ) );
pay( 2803 );
check( 'paid: it joins no box', 0 === box_of( 2803 ) && [ 2801, 2802 ] === box_orders( $box29 ) );
fh_order( 2804, 'ship', [ 'customer' => 29, 'email' => 'c29@example.test', 'address' => home( 29 ), 'status' => 'pending', 'meta' => [], 'items' => [
	28041 => new WC_Order_Item_Product( [ 'id' => 28041, 'name' => 'Sample Goby', 'product' => false, 'subtotal' => 40, 'meta' => [ '_fh_invoice_fish' => '1' ] ] ),
	28042 => line( 28042, 'Gift Card $20', gift_card(), 20 ),
] ] );
check( 'an invoice with fish and a gift card: the pay page is handed the box\'s day', '2026-12-08' === FisHotel_Fulfillment::day_for_next_order( wc_get_order( 2804 ) ) );
pay( 2804 );
check( 'paid: it joins the box with its fish line only', $box29 === box_of( 2804 ) && [ 'Sample Goby' ] === box_lines( $box29, 2804 ), json_encode( box_lines( $box29, 2804 ) ) );

/* ---- 8. The never-the-same-day rule is still asked ----------------------- */

echo "\nA fish and a gift card, and the box ships too soon (its ship day has begun)\n";
$box30 = open_box( 2901, 2902, 30, home( 30 ), '2026-12-02' );
$t     = told_cart( 30, home( 30 ), [ fish_product(), gift_card() ] );
check( 'not offered: the box ships too soon for a fish', '' === $t['card'] && 0 === $t['host'] && 59.99 === $t['cost'] );
check( 'the one "ships too soon" line is shown, as before', false !== strpos( $t['notices'], 'ships too soon' ), $t['notices'] );
$t = told_cart( 30, home( 30 ), [ gift_card() ] );
check( 'a gift card only: no "ships too soon" line either (there is nothing to ship)', '[]' === $t['notices'], $t['notices'] );

/* ---- 9. Combining by hand --------------------------------------------- */

echo "\nCombining by hand\n";
fh_order( 3001, 'ship', [ 'customer' => 31, 'items' => [ 30011 => line( 30011, 'Sample Tang', fish_product(), 80 ) ] ] );
fh_order( 3002, 'ship', [ 'customer' => 31, 'items' => [ 30021 => line( 30021, 'Gift Card $50', gift_card(), 50 ) ] ] );
fh_order( 3003, 'ship', [ 'customer' => 31, 'items' => [ 30031 => line( 30031, 'Sample Net', dry_product(), 12 ) ] ] );
check( '"Combine" with a gift-card-only order is refused', 'err_nothing_to_ship' === private_call( 'FisHotel_Order_Fulfillment', 'validate_combine', [ 3001, 3002 ] ) );
check( '… either way round', 'err_nothing_to_ship' === private_call( 'FisHotel_Order_Fulfillment', 'validate_combine', [ 3002, 3001 ] ) );
check( 'two orders that ship may be combined (control)', '' === private_call( 'FisHotel_Order_Fulfillment', 'validate_combine', [ 3001, 3003 ] ) );
$found = private_call( 'FisHotel_Order_Fulfillment', 'customer_combinable_orders', [ wc_get_order( 3001 ) ] );
sort( $found );
check( 'the search under "Combine into this order" does not offer the gift card order', [ 3003 ] === $found, json_encode( $found ) );
$_GET = [ 'fishotel_combine_msg' => 'err_nothing_to_ship', 'fishotel_combine_order' => '3002' ];
ob_start();
private_call( 'FisHotel_Order_Fulfillment', 'render_combine_notice' );
$notice = html_entity_decode( strip_tags( (string) ob_get_clean() ), ENT_QUOTES, 'UTF-8' );
$_GET   = [];
check( 'the refusal is one plain sentence naming the order', 'Order #3002 has nothing to put in a box (only gift cards or other items that are not shipped), so it is not combined.' === $notice, $notice );
$made = boxes_made();
check( 'making a box with it is refused: no box at all', null === FisHotel_Fulfillment::create_fulfillment( [ 3001, 3002 ] ) && $made === boxes_made() && 0 === box_of( 3001 ) );
$b31 = FisHotel_Fulfillment::create_fulfillment( [ 3001, 3003 ] );
check( 'adding it to an open box is refused', $b31 > 0 && false === FisHotel_Fulfillment::add_source( $b31, 3002 ) && 0 === box_of( 3002 ) );
fh_order( 3004, 'ship', [ 'customer' => 32, 'items' => [ 30041 => line( 30041, 'Sample Tang', fish_product() ) ] ] );
fh_order( 3005, 'ship', [ 'customer' => 32, 'address' => fh_address( '98 Other Road' ), 'items' => [ 30051 => line( 30051, 'Gift Card $50', gift_card() ) ], 'meta' => [ '_fishotel_combine_skipped_reason' => 'shipping_mismatch', '_fishotel_combine_skipped_with_order_id' => 3004 ] ] );
$made = boxes_made();
$to   = force_combine( 3005 );
check( 'Force combine with a gift-card-only order is refused', 0 === box_of( 3004 ) && 0 === box_of( 3005 ) && $made === boxes_made() );
check( 'the page says why', false !== strpos( $to, 'fishotel_combine_msg=err_nothing_to_ship' ) && false !== strpos( $to, 'fishotel_combine_order=3005' ), $to );
check( 'a staff note says why', 1 === count( array_filter( wc_get_order( 3005 )->notes, static function ( $n ) { return false !== strpos( $n, 'nothing to put in a box' ); } ) ), json_encode( wc_get_order( 3005 )->notes ) );

/* ---- 10. A refund of a gift card line on an order in a box ------------- */

echo "\nA gift card line refunded on an order that is in a box\n";
class FH_Line_Refund extends WC_Order_Refund {
	public $lines;
	public $amount;
	public function __construct( array $lines, $amount ) { parent::__construct( 0 ); $this->lines = $lines; $this->amount = $amount; }
	public function get_items( $type = 'line_item' ) { return 'line_item' === $type ? $this->lines : []; }
	public function get_meta( $key ) { return ''; }
	public function get_amount() { return $this->amount; }
}
$refunded_line = new WC_Order_Item_Product( [ 'id' => 1, 'name' => 'Gift Card $50', 'subtotal' => -50, 'meta' => [ '_refunded_item_id' => 22032 ] ] );
$GLOBALS['fh_orders'][77001] = new FH_Line_Refund( [ $refunded_line ], 50 );
FisHotel_Fulfillment::mirror_refund_to_fulfillment( 2203, 77001 );
unset( $GLOBALS['fh_orders'][77001] ); // a refund is not an order of the order lists
check( 'the box is not refunded for a gift card it never held', [] === $GLOBALS['fh_refunds_made'], json_encode( $GLOBALS['fh_refunds_made'] ) );
check( 'the box gets one note saying why', 1 === count( array_filter( wc_get_order( $box23 )->notes, static function ( $n ) { return false !== strpos( $n, 'not in this box' ) && false !== strpos( $n, '#2203' ); } ) ), json_encode( wc_get_order( $box23 )->notes ) );

/* ---- 11. Boxes made before this rule: a read-only list ----------------- */

echo "\nBoxes made before this rule\n";
$old = new WC_Order( [ 'id' => 3101, 'status' => 'fulfillment', 'meta' => [ '_fishotel_is_fulfillment' => '1', '_fishotel_fulfillment_sources' => '3102,3103' ], 'items' => [
	1 => line( 31011, 'Sample Tang', fish_product(), 80, [ '_fishotel_source_order' => 3102 ] ),
	2 => line( 31012, 'Gift Card $50', gift_card(), 50, [ '_fishotel_source_order' => 3103 ] ),
] ] );
fh_order( 3102, 'ship', [ 'customer' => 33, 'meta' => [ '_fishotel_fulfilled_by_order' => 3101 ] ] );
fh_order( 3103, 'ship', [ 'customer' => 33, 'meta' => [ '_fishotel_fulfilled_by_order' => 3101 ], 'items' => [ 31031 => line( 31031, 'Gift Card $50', gift_card(), 50 ) ] ] );
new WC_Order( [ 'id' => 3201, 'status' => 'fulfillment', 'meta' => [ '_fishotel_is_fulfillment' => '1', '_fishotel_fulfillment_sources' => '3202,3203' ], 'items' => [
	1 => line( 32011, 'Sample Tang', fish_product(), 80, [ '_fishotel_source_order' => 3202 ] ),
	2 => line( 32012, 'Sample Net', dry_product(), 12, [ '_fishotel_source_order' => 3203 ] ),
] ] );
$shipped_old = new WC_Order( [ 'id' => 3301, 'status' => 'shipped', 'meta' => [ '_fishotel_is_fulfillment' => '1' ], 'items' => [ 1 => line( 33011, 'Gift Card $50', gift_card(), 50 ) ] ] );
$saves_before = $old->saves;
$items_before = count( $old->get_items() );
$list         = FisHotel_Fulfillment::open_boxes_with_nothing_to_ship();
$ids          = array_map( static function ( $row ) { return $row['box_id']; }, $list );
check( 'the open box holding a gift card line is listed', in_array( 3101, $ids, true ), json_encode( $ids ) );
check( 'a box without one is not listed', ! in_array( 3201, $ids, true ) );
check( 'a box that has already shipped is not listed', ! in_array( 3301, $ids, true ) );
$row = null;
foreach ( $list as $r ) {
	if ( 3101 === $r['box_id'] ) {
		$row = $r;
	}
}
check( 'the entry names the gift card line and the order with nothing to ship, with a link to the box', null !== $row && [ 'Gift Card $50' ] === $row['lines'] && [ '3103' ] === $row['orders'] && false !== strpos( $row['url'], 'id=3101' ), json_encode( $row ) );
check( 'listing changes nothing on the box', $saves_before === $old->saves && $items_before === count( $old->get_items() ) && [] === $old->notes );
ob_start();
FisHotel_Fulfillment::render_nothing_to_ship_list( $list );
$html = (string) ob_get_clean();
$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
check( 'the list links to the box', 1 === preg_match( '/<a href="[^"]*action=edit[^"]*id=3101">Box #3101<\/a>/', $html ), $html );
check( 'the list says what to do with buttons that exist', false !== strpos( $text, 'Delete Fulfillment' ) && false !== strpos( $text, 'Combine' ), $text );
check( 'and how to put three or more orders back in one box (Scan Combinable, Combine Selected — Combine Orders takes two)', false !== strpos( $text, 'Scan Combinable' ) && false !== strpos( $text, 'Combine Selected' ), $text );
ob_start();
FisHotel_Fulfillment::render_nothing_to_ship_list( [] );
check( 'nothing is printed when no box holds one', '' === trim( (string) ob_get_clean() ) );

/* ---- 12. A visitor who is not logged in -------------------------------- */

echo "\nA visitor who is not logged in, with a gift card, and the e-mail of a customer whose box is open\n";
$box34 = open_box( 3401, 3402, 34, home( 34 ) );
$t     = told_cart( 0, home( 34 ), [ gift_card() ] );
check( 'told nothing new: no card, no notice, no day, shipping line as it was', '' === $t['card'] && '[]' === $t['notices'] && '' === $t['day'] && 0 === $t['host'] && 59.99 === $t['cost'] && 'UPS Overnight' === $t['label'] );

/* ---- 13. A gift card sold with choices (a variable product) ------------ */

echo "\nA gift card sold as a variable product (the flag is on the parent product)\n";
$GLOBALS['fh_products'][720] = new WC_Product( '', [ 'id' => 720, 'gift_card' => true ] );
$gc_variation = new WC_Product( '', [ 'id' => 721, 'parent' => 720 ] );
check( 'a line of one of its choices has nothing to put in a box, even without the Virtual tick', false === fishotel_line_ships_in_box( line( 41, 'Gift Card - $50', $gc_variation ) ) );
$GLOBALS['fh_products'][722] = new WC_Product( 'premium', [ 'id' => 722 ] );
check( 'a choice of an ordinary product still ships (control)', true === fishotel_line_ships_in_box( line( 42, 'Sample Tang - Medium', new WC_Product( 'premium', [ 'id' => 723, 'parent' => 722 ] ) ) ) );
$box40 = open_box( 4001, 4002, 40, home( 40 ) );
$t     = told_cart( 40, home( 40 ), [ $gc_variation ] );
check( 'at the checkout: not offered the open order, no $0.00 line', '' === $t['card'] && 0 === $t['host'] && 59.99 === $t['cost'] );
buy( 4003, $t, [ line( 40031, 'Gift Card - $50', $gc_variation, 50 ) ] );
check( 'after paying: in no box', 0 === box_of( 4003 ) && [ 4001, 4002 ] === box_orders( $box40 ) );

/* ---- 14. An invoice product with the Virtual tick ---------------------- */

echo "\nA customer's invoice whose product has the Virtual tick (and no invoice line flags)\n";
check( 'it ships: an invoice holds fish', true === fishotel_line_ships_in_box( line( 43, 'Invoice for Sam Example', new WC_Product( '', [ 'id' => 724, 'virtual' => true, 'name' => 'Invoice for Sam Example' ] ) ) ) );
check( 'another product with the Virtual tick does not (control)', false === fishotel_line_ships_in_box( line( 44, 'Sample Video Consult', new WC_Product( '', [ 'id' => 725, 'virtual' => true, 'name' => 'Sample Video Consult' ] ) ) ) );

/* ---- 15. The payment step does not even try ---------------------------- */

echo "\nA gift-card-only order paid while the customer has one loose fish order\n";
fh_order( 4101, 'ship', [ 'customer' => 41, 'email' => 'c41@example.test', 'address' => home( 41 ), 'items' => [ 41011 => line( 41011, 'Sample Tang', fish_product(), 80 ) ] ] );
$GLOBALS['fh_logged'] = [];
$made = boxes_made();
$t    = told_cart( 41, home( 41 ), [ gift_card() ] );
buy( 4102, $t, [ line( 41021, 'Gift Card $50', gift_card(), 50 ) ] );
check( 'no box is made', 0 === box_of( 4101 ) && 0 === box_of( 4102 ) && $made === boxes_made() );
check( 'the payment step does not try to make one (no "refused" line in the log)', [] === array_filter( $GLOBALS['fh_logged'], static function ( $l ) { return false !== stripos( $l, 'refused' ); } ), json_encode( $GLOBALS['fh_logged'] ) );

/* ---- 16. Force combine: the OTHER order has nothing to ship ------------ */

echo "\nForce combine from a fish order whose flagged partner is a gift-card-only order\n";
fh_order( 4201, 'ship', [ 'customer' => 42, 'items' => [ 42011 => line( 42011, 'Gift Card $50', gift_card() ) ] ] );
fh_order( 4202, 'ship', [ 'customer' => 42, 'address' => fh_address( '97 Other Road' ), 'items' => [ 42021 => line( 42021, 'Sample Tang', fish_product() ) ], 'meta' => [ '_fishotel_combine_skipped_reason' => 'shipping_mismatch', '_fishotel_combine_skipped_with_order_id' => 4201 ] ] );
$made = boxes_made();
$to   = force_combine( 4202 );
check( 'refused: no box', 0 === box_of( 4201 ) && 0 === box_of( 4202 ) && $made === boxes_made() );
check( 'the page names the gift card order', false !== strpos( $to, 'fishotel_combine_msg=err_nothing_to_ship' ) && false !== strpos( $to, 'fishotel_combine_order=4201' ), $to );
check( 'a staff note on the fish order says why', 1 === count( array_filter( wc_get_order( 4202 )->notes, static function ( $n ) { return false !== strpos( $n, '#4201 has nothing to put in a box' ); } ) ), json_encode( wc_get_order( 4202 )->notes ) );

/* ---- 17. The staff list: only open boxes, words escaped, the cut said --- */

echo "\nThe staff list, asked about one box\n";
$shipped_box = new WC_Order( [ 'id' => 4301, 'status' => 'shipped', 'meta' => [ '_fishotel_is_fulfillment' => '1', '_fishotel_fulfillment_sources' => '' ], 'items' => [ 1 => line( 43011, 'Gift Card $50', gift_card(), 50 ) ] ] );
check( 'a box that has already left is not listed, even asked about by itself', [] === FisHotel_Fulfillment::open_boxes_with_nothing_to_ship( $shipped_box ) );
$odd = new WC_Order( [ 'id' => 4302, 'status' => 'fulfillment', 'meta' => [ '_fishotel_is_fulfillment' => '1', '_fishotel_fulfillment_sources' => '' ], 'items' => [ 1 => line( 43021, 'Gift Card <b>Big</b> & "Small"', gift_card(), 50 ) ] ] );
$rows = FisHotel_Fulfillment::open_boxes_with_nothing_to_ship( $odd );
ob_start();
FisHotel_Fulfillment::render_nothing_to_ship_list( $rows );
$html = (string) ob_get_clean();
check( 'a product name is printed as text, never as page code', false === strpos( $html, '<b>Big</b>' ) && false !== strpos( $html, '&lt;b&gt;Big&lt;/b&gt;' ), $html );
unset( $GLOBALS['fh_orders'][4302], $GLOBALS['fh_orders'][4301] );

echo "\nMore open boxes than the list reads\n";
for ( $i = 0; $i < FisHotel_Fulfillment::NOTHING_TO_SHIP_LIST_MAX + 1; $i++ ) {
	new WC_Order( [ 'id' => 600000 + $i, 'status' => 'fulfillment', 'meta' => [ '_fishotel_is_fulfillment' => '1', '_fishotel_fulfillment_sources' => '' ], 'items' => [ 1 => line( 6000000 + $i, 'Sample Tang', fish_product(), 80 ) ] ] );
}
$rows = FisHotel_Fulfillment::open_boxes_with_nothing_to_ship();
check( 'the list knows it stopped early', true === FisHotel_Fulfillment::$nothing_to_ship_list_cut );
ob_start();
FisHotel_Fulfillment::render_nothing_to_ship_list( $rows, FisHotel_Fulfillment::$nothing_to_ship_list_cut );
$text = html_entity_decode( wp_strip_all_tags( (string) ob_get_clean() ), ENT_QUOTES, 'UTF-8' );
check( 'and the page says so', false !== strpos( $text, 'Only the newest 200 open boxes were looked at' ), $text );
for ( $i = 0; $i < FisHotel_Fulfillment::NOTHING_TO_SHIP_LIST_MAX + 1; $i++ ) {
	unset( $GLOBALS['fh_orders'][ 600000 + $i ] );
}
FisHotel_Fulfillment::open_boxes_with_nothing_to_ship();
check( 'with fewer boxes it does not say so', false === FisHotel_Fulfillment::$nothing_to_ship_list_cut );

/* ---- 18. A box made before the update keeps its total in step ---------- */

echo "\nA box made before the update (it holds a copied gift card line) when an order leaves it\n";
$oldbox = new WC_Order( [ 'id' => 4401, 'status' => 'fulfillment', 'meta' => [ '_fishotel_is_fulfillment' => '1', '_fishotel_fulfillment_sources' => '4402,4403,4404' ], 'items' => [
	1 => line( 44011, 'Sample Tang', fish_product(), 80, [ '_fishotel_source_order' => 4402, '_fishotel_source_line_item_id' => 44021 ] ),
	2 => line( 44012, 'Gift Card $50', gift_card(), 50, [ '_fishotel_source_order' => 4402, '_fishotel_source_line_item_id' => 44022 ] ),
	3 => line( 44013, 'Sample Wrasse', fish_product(), 60, [ '_fishotel_source_order' => 4403, '_fishotel_source_line_item_id' => 44031 ] ),
	4 => line( 44014, 'Sample Goby', fish_product(), 30, [ '_fishotel_source_order' => 4404, '_fishotel_source_line_item_id' => 44041 ] ),
] ] );
fh_order( 4402, 'ship', [ 'customer' => 44, 'meta' => [ '_fishotel_fulfilled_by_order' => 4401 ], 'items' => [ 44021 => line( 44021, 'Sample Tang', fish_product(), 80 ), 44022 => line( 44022, 'Gift Card $50', gift_card(), 50 ) ] ] );
fh_order( 4403, 'ship', [ 'customer' => 44, 'meta' => [ '_fishotel_fulfilled_by_order' => 4401 ], 'items' => [ 44031 => line( 44031, 'Sample Wrasse', fish_product(), 60 ) ] ] );
fh_order( 4404, 'ship', [ 'customer' => 44, 'meta' => [ '_fishotel_fulfilled_by_order' => 4401 ], 'items' => [ 44041 => line( 44041, 'Sample Goby', fish_product(), 30 ) ] ] );
check( 'its total is worked out with the gift card it holds: 80 + 50 + 60 + 30', 220.0 === FisHotel_Fulfillment::calculate_aggregate_total( $oldbox ), (string) FisHotel_Fulfillment::calculate_aggregate_total( $oldbox ) );
check( 'a new box\'s total leaves the gift card out (control: box made above)', '80.00' === (string) wc_get_order( $box23 )->get_meta( '_fishotel_fulfillment_total' ) );

/* ---- 19. The customer's "combined box shipped" e-mail ------------------- */

echo "\nThe customer's e-mail for a combined box\n";
$mixed_lines = [ 51 => line( 51, 'Sample Tang', fish_product(), 80 ), 52 => line( 52, 'Gift Card $50', gift_card(), 50 ) ];
check( 'it lists what is in the box: the gift card is left out', [ 51 ] === array_keys( FisHotel_Consolidated_Shipping_Email::box_lines_only( $mixed_lines ) ) );
$only_gc = [ 53 => line( 53, 'Gift Card $50', gift_card(), 50 ) ];
check( 'an order of gift cards only has nothing in the box', [] === FisHotel_Consolidated_Shipping_Email::box_lines_only( $only_gc ) );
check( 'lines that all ship are listed as before', [ 54, 55 ] === array_keys( FisHotel_Consolidated_Shipping_Email::box_lines_only( [ 54 => line( 54, 'Sample Tang', fish_product() ), 55 => line( 55, 'Sample Net', dry_product() ) ] ) ) );

finish();
