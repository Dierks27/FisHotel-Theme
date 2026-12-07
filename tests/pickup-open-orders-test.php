<?php
/**
 * Local pickup (theme v1.33.0) and the customer's open orders: the
 * open-order list, the newest-order look-up, the $0 "riding along" rule
 * and the combined box. Runs the real files against the stand-ins of
 * tests/lib/pickup-stubs.php. No WordPress, no database.
 *
 *   php tests/pickup-open-orders-test.php
 *
 * A pickup order is one that carries order meta _fishotel_pickup = '1', or
 * whose shipping line is one of WooCommerce's two pickup methods
 * (local_pickup, pickup_location). The customer collects it, so:
 *   - it is never an "open order" another checkout can ride on: not in the
 *     open-order list, never the order a new checkout is locked to;
 *   - the look-up of the newest open order finds an older open order behind
 *     a pickup, and behind an order whose box has already left;
 *   - the $0 rule never changes a pickup rate, and
 *     FisHotel_Checkout_Reuse::host_order_for_cart() gives the same answer
 *     the $0 rule acts on;
 *   - a new order that is a pickup is not stamped as riding with another;
 *   - a pickup is never folded into a combined box: not on payment, not by
 *     hand, not by "force combine", not by the scan tool.
 *
 * Every order, customer, address and price here is invented.
 *
 * @package FisHotel
 */

require __DIR__ . '/lib/pickup-stubs.php';

$theme = dirname( __DIR__ );

// The page being served, and WooCommerce's session objects.
$GLOBALS['fh_page'] = 'checkout';
function is_checkout() { return 'checkout' === $GLOBALS['fh_page']; }
function is_cart() { return 'cart' === $GLOBALS['fh_page']; }
$GLOBALS['fh_notices'] = [];
function wc_add_notice( $msg, $type = 'success' ) { $GLOBALS['fh_notices'][] = [ 'notice' => $msg, 'type' => $type ]; }
function wc_get_notices( $type = '' ) { return $GLOBALS['fh_notices']; }

class FH_Customer {
	public $id;
	public $email;
	public $address;
	public function __construct( $id, $email, array $address ) { $this->id = $id; $this->email = $email; $this->address = $address; }
	public function get_id() { return $this->id; }
	public function get_billing_email() { return $this->email; }
	public function get_shipping_address_1() { return $this->address['address_1']; }
	public function get_shipping_city() { return $this->address['city']; }
	public function get_shipping_state() { return $this->address['state']; }
	public function get_shipping_postcode() { return $this->address['postcode']; }
	public function get_shipping_country() { return $this->address['country']; }
}
class FH_Cart {
	public $classes;
	public function __construct( array $classes ) { $this->classes = $classes; }
	public function get_cart() {
		return array_map( static function ( $class ) { return [ 'data' => new WC_Product( $class ) ]; }, $this->classes );
	}
	public function needs_shipping() { return true; }
}
$GLOBALS['fh_wc'] = null;
function WC() { return $GLOBALS['fh_wc']; }

/** Sign a customer in with a cart: 'premium' is a live fish, '' dry goods. */
function shopper( $customer_id, array $cart_classes = [ 'premium' ], $address = null ) {
	$address               = null === $address ? fh_address() : $address;
	$GLOBALS['fh_user_id'] = (int) $customer_id; // logged in (v1.34.1: an open order is only found for the logged-in customer)
	$GLOBALS['fh_wc'] = (object) [
		'customer' => new FH_Customer( $customer_id, 'c' . $customer_id . '@example.test', $address ),
		'cart'     => new FH_Cart( $cart_classes ),
	];
	return [ 'address' => $address['address_1'], 'city' => $address['city'], 'state' => $address['state'], 'postcode' => $address['postcode'], 'country' => $address['country'] ];
}

// ShipTracker: a row covering every line means the box has left.
$GLOBALS['fh_boxes_out'] = [];
class FST_Shipment {
	public static function get_by_order( $order_id ) {
		if ( empty( $GLOBALS['fh_boxes_out'][ (int) $order_id ] ) ) {
			return [];
		}
		$order = wc_get_order( $order_id );
		return [ (object) [ 'id' => 1, 'order_id' => (int) $order_id, 'line_item_ids' => json_encode( array_keys( $order->get_items() ) ) ] ];
	}
}

if ( file_exists( $theme . '/inc/order-fulfillment/pickup.php' ) ) {
	require_once $theme . '/inc/order-fulfillment/pickup.php';
}
require_once $theme . '/inc/order-fulfillment/reorder-helpers.php';
require_once $theme . '/inc/order-fulfillment/class-fishotel-reorder-checkout-lock.php';
require_once $theme . '/inc/order-fulfillment/class-fishotel-checkout-reuse.php';
require_once $theme . '/inc/order-fulfillment/class-fishotel-fulfillment.php';
require_once $theme . '/inc/order-fulfillment/class-fishotel-order-fulfillment.php';

/** The rates WooCommerce would hand the $0 rule for a fish cart in a pickup state. */
function rates() {
	return [
		'flat_rate:1'           => new WC_Shipping_Rate( 'flat_rate:1', 'UPS Overnight', 59.99, 'flat_rate' ),
		'local_pickup:fishotel' => new WC_Shipping_Rate( 'local_pickup:fishotel', 'Local pickup', 0, 'local_pickup' ),
		'pickup_location:0'     => new WC_Shipping_Rate( 'pickup_location:0', 'Collect at the shop', 0, 'pickup_location' ),
	];
}
function zero_rule( array $destination ) {
	return FisHotel_Checkout_Reuse::maybe_zero_shipping( rates(), [ 'destination' => $destination ] );
}
function private_call( $class, $method, array $args = [] ) {
	$m = new ReflectionMethod( $class, $method );
	$m->setAccessible( true );
	return $m->invokeArgs( null, $args );
}

/* ---- 1. The open-order list ----------------------------------------- */

echo "The open-order list\n";
// Customer 11, oldest to newest: a shipped fish order, then two kinds of pickup.
fh_order( 5101, 'ship', [ 'customer' => 11 ] );
fh_order( 5102, 'pickup', [ 'customer' => 11 ] );
fh_order( 5105, 'pickup-mark', [ 'customer' => 11, 'status' => 'on-hold' ] );
$list = fh_ids( fishotel_get_open_unshipped_orders_for_customer( 11 ) );
check( 'a pickup with the marker is not an open order', ! in_array( 5102, $list, true ), json_encode( $list ) );
check( 'nor an unpaid (on-hold) one with the marker and no shipping line', ! in_array( 5105, $list, true ) );
check( 'the shipped order is still open', [ 5101 ] === $list, json_encode( $list ) );
// Customer 19: orders with only a Local pickup line and no marker. Without the Batch plugin's answer they stay open
// orders exactly as on theme 1.32.1 (review: nothing else changed, finding 1); Batch 10.39, switched on, marks them.
fh_order( 5106, 'ship', [ 'customer' => 19 ] );
fh_order( 5103, 'pickup-line', [ 'customer' => 19 ] );
fh_order( 5104, 'pickup-block', [ 'customer' => 19 ] );
$list = fh_ids( fishotel_get_open_unshipped_orders_for_customer( 19 ) );
sort( $list );
check( 'without the Batch plugin, a bare Local pickup line (either id) is an open order, as before', [ 5103, 5104, 5106 ] === $list, json_encode( $list ) );

echo "\nThe newest open order (what a new checkout is locked to)\n";
$newest = fishotel_get_open_unshipped_order_for_customer( 11 );
check( 'an older shipped order behind two pickups is found', $newest instanceof WC_Order && 5101 === $newest->get_id(), $newest instanceof WC_Order ? (string) $newest->get_id() : 'none' );
// Customer 12: only pickups.
fh_order( 5111, 'pickup', [ 'customer' => 12 ] );
check( 'a customer with only a pickup open has no open order', null === fishotel_get_open_unshipped_order_for_customer( 12 ) );
// Customer 13: the newest order's box has left, an older one is still to go. The $0 shipping rule and the
// payment step always looked past the order whose box has left and used the older one; the card did not, so
// a customer could be charged $0, pick a day of their own and be boxed for another day. From 1.34.1 the
// look-up passes over an order that can take no more, like a pickup, so all three use the same order.
fh_order( 5121, 'ship', [ 'customer' => 13 ] );
fh_order( 5122, 'ship', [ 'customer' => 13 ] );
$GLOBALS['fh_boxes_out'][5122] = true;
$newest = fishotel_get_open_unshipped_order_for_customer( 13 );
check( 'the newest order\'s box has left: the older order that is still to go is the open order', $newest instanceof WC_Order && 5121 === $newest->get_id(), $newest instanceof WC_Order ? (string) $newest->get_id() : 'none' );
check( '… the same order the $0 shipping rule uses', [ 5121 ] === fh_ids( fishotel_get_open_unshipped_orders_for_customer( 13 ) ) );
// Customer 10: newest a pickup, then an order whose box has left, then an older open one.
fh_order( 5125, 'ship', [ 'customer' => 10 ] );
fh_order( 5126, 'ship', [ 'customer' => 10 ] );
fh_order( 5127, 'pickup', [ 'customer' => 10 ] );
$GLOBALS['fh_boxes_out'][5126] = true;
$found = fishotel_get_open_unshipped_order_for_customer( 10 );
check( 'a pickup and an order whose box has left are both passed over', $found instanceof WC_Order && 5125 === $found->get_id(), $found instanceof WC_Order ? (string) $found->get_id() : 'none' );
// Customer 14: every order's box has left.
fh_order( 5128, 'ship', [ 'customer' => 14 ] );
$GLOBALS['fh_boxes_out'][5128] = true;
check( 'when every box has left there is no open order', null === fishotel_get_open_unshipped_order_for_customer( 14 ) );
// An order placed without an account is never looked up by its e-mail (v1.34.1; tests/open-order-login-test.php).
fh_order( 5131, 'ship', [ 'customer' => 0, 'email' => 'guest@example.test' ] );
fh_order( 5132, 'pickup', [ 'customer' => 0, 'email' => 'guest@example.test' ] );
check( 'asked with an e-mail address: no open order', null === fishotel_get_open_unshipped_order_for_customer( 'guest@example.test' ) );

/* ---- 2. The $0 rule -------------------------------------------------- */

echo "\nThe \$0 rule, a fish cart, with an open shipped fish order to the same address (customer 11)\n";
$dest  = shopper( 11 );
$rates = zero_rule( $dest );
check( 'the shipping rate is $0 and says which order it rides with', 0 === $rates['flat_rate:1']->get_cost() && false !== strpos( $rates['flat_rate:1']->get_label(), '#5101' ), $rates['flat_rate:1']->get_label() );
check( 'the pickup rate is left alone: its label is "Local pickup"', 'Local pickup' === $rates['local_pickup:fishotel']->get_label(), $rates['local_pickup:fishotel']->get_label() );
check( 'its taxes are not touched either', [ 1 => 1.0 ] === $rates['local_pickup:fishotel']->taxes );
check( 'the block checkout\'s pickup rate is left alone too', 'Collect at the shop' === $rates['pickup_location:0']->get_label() && [ 1 => 1.0 ] === $rates['pickup_location:0']->taxes );
$host = is_callable( [ 'FisHotel_Checkout_Reuse', 'host_order_for_cart' ] ) ? FisHotel_Checkout_Reuse::host_order_for_cart( $dest ) : 'missing';
check( 'host_order_for_cart() names that order', $host instanceof WC_Order && 5101 === $host->get_id(), is_object( $host ) ? (string) $host->get_id() : var_export( $host, true ) );

echo "\nThe \$0 rule and host_order_for_cart() agree, case by case\n";
/**
 * One case: is the flat rate set to $0, and does host_order_for_cart() name an order?
 *
 * @return array [ zeroed, host order id or 0 ]
 */
function riding( $customer_id, array $cart, $address = null ) {
	$dest  = shopper( $customer_id, $cart, $address );
	$rates = zero_rule( $dest );
	$host  = FisHotel_Checkout_Reuse::host_order_for_cart( $dest );
	return [ 0 === $rates['flat_rate:1']->get_cost(), $host instanceof WC_Order ? $host->get_id() : 0 ];
}
check( 'no open order at all: full price, no host', [ false, 0 ] === riding( 20, [ 'premium' ] ) );
check( 'only a pickup open (customer 12): full price, no host', [ false, 0 ] === riding( 12, [ 'premium' ] ), json_encode( riding( 12, [ 'premium' ] ) ) );
// Customer 14: an open dry-goods order cannot carry live fish.
fh_order( 5141, 'ship', [ 'customer' => 14, 'items' => [ 51411 => new WC_Order_Item_Product( [ 'id' => 51411, 'name' => 'Fish Food', 'class' => '' ] ) ] ] );
check( 'an open dry-goods order and a fish cart: full price, no host (pickup can be offered)', [ false, 0 ] === riding( 14, [ 'premium' ] ), json_encode( riding( 14, [ 'premium' ] ) ) );
// Customer 15: the same open order carries a dry-goods cart.
fh_order( 5151, 'ship', [ 'customer' => 15, 'items' => [ 51511 => new WC_Order_Item_Product( [ 'id' => 51511, 'name' => 'Fish Food', 'class' => '' ] ) ] ] );
check( 'an open dry-goods order and a dry-goods cart: $0, host named', [ true, 5151 ] === riding( 15, [ '' ] ), json_encode( riding( 15, [ '' ] ) ) );
// Customer 16: the open order goes to another address (lock switched off by its own constant is not needed: no anchor match is forced here).
fh_order( 5161, 'ship', [ 'customer' => 16, 'address' => fh_address( '98 Other Road', 'WI' ) ] );
$differs = shopper( 16, [ 'premium' ] );
check( 'an open order to another address, asked about this address: full price, no host',
	59.99 === zero_rule( $differs )['flat_rate:1']->get_cost() && null === FisHotel_Checkout_Reuse::host_order_for_cart( $differs ) );
// Customer 17: a pickup newer than a shipped fish order — the shipped one hosts.
fh_order( 5171, 'ship', [ 'customer' => 17 ] );
fh_order( 5172, 'pickup', [ 'customer' => 17 ] );
check( 'a shipped order behind a newer pickup: $0, the shipped order is the host', [ true, 5171 ] === riding( 17, [ 'premium' ] ), json_encode( riding( 17, [ 'premium' ] ) ) );
// Switched off.
fh_order( 5181, 'ship', [ 'customer' => 18 ] );
$GLOBALS['fh_options']['fishotel_checkout_reuse'] = '0';
check( 'the $0 rule switched off: full price, no host', [ false, 0 ] === riding( 18, [ 'premium' ] ) );
unset( $GLOBALS['fh_options']['fishotel_checkout_reuse'] );
shopper( 11 );
check( 'asked with no destination: the customer\'s own shipping address is used', FisHotel_Checkout_Reuse::host_order_for_cart() instanceof WC_Order );

echo "\nThe \"rides with order #N\" mark on the new order\n";
shopper( 11 );
$new_shipped = fh_order( 5191, 'ship', [ 'customer' => 11, 'status' => 'pending' ] );
FisHotel_Checkout_Reuse::mark_piggyback( $new_shipped, [] );
check( 'a new shipped order is marked as riding with #5101', 5101 === (int) $new_shipped->get_meta( '_fishotel_piggyback_of' ) );
$new_pickup = fh_order( 5192, 'pickup', [ 'customer' => 11, 'status' => 'pending' ] );
FisHotel_Checkout_Reuse::mark_piggyback( $new_pickup, [] );
check( 'a new pickup order is never marked as riding with another', '' === (string) $new_pickup->get_meta( '_fishotel_piggyback_of' ), (string) $new_pickup->get_meta( '_fishotel_piggyback_of' ) );
unset( $GLOBALS['fh_orders'][5191], $GLOBALS['fh_orders'][5192] );

/* ---- 3. The combined box -------------------------------------------- */

/** The combined box an order was folded into, 0 when none. */
function box_of( $id ) { return (int) wc_get_order( $id )->get_meta( '_fishotel_fulfilled_by_order' ); }

echo "\nFolding on payment\n";
// Customer 31: two shipped orders — the control: they are folded.
fh_order( 5301, 'ship', [ 'customer' => 31 ] );
fh_order( 5302, 'ship', [ 'customer' => 31 ] );
FisHotel_Fulfillment::maybe_auto_create( 5302 );
check( 'two shipped orders of one customer are folded into one box, as before', box_of( 5301 ) > 0 && box_of( 5301 ) === box_of( 5302 ) );
// Customer 32: an open pickup, a new shipped order is paid.
fh_order( 5311, 'pickup', [ 'customer' => 32 ] );
fh_order( 5312, 'ship', [ 'customer' => 32 ] );
$wrappers = count( $GLOBALS['fh_wrappers'] );
FisHotel_Fulfillment::maybe_auto_create( 5312 );
check( 'an open pickup and a new shipped order: nothing is folded', 0 === box_of( 5311 ) && 0 === box_of( 5312 ) && count( $GLOBALS['fh_wrappers'] ) === $wrappers );
check( 'the pickup keeps its pickup day', '2026-12-05' === wc_get_order( 5311 )->get_meta( '_fishotel_pickup_date' ) );
check( 'the shipped order keeps its delivery date', '2026-12-08' === wc_get_order( 5312 )->get_meta( '_fishotel_shipping_date' ) );
// Customer 33: an open shipped order, a new pickup is paid.
fh_order( 5321, 'ship', [ 'customer' => 33 ] );
fh_order( 5322, 'pickup', [ 'customer' => 33 ] );
FisHotel_Fulfillment::maybe_auto_create( 5322 );
check( 'an open shipped order and a new pickup: nothing is folded', 0 === box_of( 5321 ) && 0 === box_of( 5322 ) && count( $GLOBALS['fh_wrappers'] ) === $wrappers );
check( 'no "address differs" flag is raised for it', '' === (string) wc_get_order( 5322 )->get_meta( '_fishotel_combine_skipped_reason' ) && [] === wc_get_order( 5322 )->notes );
// Customer 34: two pickups stay two pickups.
fh_order( 5331, 'pickup', [ 'customer' => 34 ] );
fh_order( 5332, 'pickup', [ 'customer' => 34 ] );
FisHotel_Fulfillment::maybe_auto_create( 5332 );
check( 'two pickups stay two separate pickups', 0 === box_of( 5331 ) && 0 === box_of( 5332 ) && count( $GLOBALS['fh_wrappers'] ) === $wrappers );
// Customer 35: two shipped orders and a pickup: only the shipped ones fold.
fh_order( 5341, 'ship', [ 'customer' => 35 ] );
fh_order( 5342, 'pickup', [ 'customer' => 35 ] );
fh_order( 5343, 'ship', [ 'customer' => 35 ] );
FisHotel_Fulfillment::maybe_auto_create( 5343 );
check( 'two shipped orders and a pickup: the shipped two are folded, the pickup is not', box_of( 5341 ) > 0 && box_of( 5341 ) === box_of( 5343 ) && 0 === box_of( 5342 ) );
// A pickup paid later never joins the box that exists.
fh_order( 5344, 'pickup', [ 'customer' => 35 ] );
FisHotel_Fulfillment::maybe_auto_create( 5344 );
check( 'a pickup paid later does not join that box', 0 === box_of( 5344 ) );

echo "\nThe two doors every combine goes through\n";
fh_order( 5351, 'ship', [ 'customer' => 36 ] );
fh_order( 5352, 'pickup', [ 'customer' => 36 ] );
fh_order( 5353, 'ship', [ 'customer' => 36 ] );
$wrappers = count( $GLOBALS['fh_wrappers'] );
check( 'making a box from a shipped order and a pickup is refused: no box at all', null === FisHotel_Fulfillment::create_fulfillment( [ 5351, 5352 ] ) && count( $GLOBALS['fh_wrappers'] ) === $wrappers && 0 === box_of( 5351 ) );
$box = FisHotel_Fulfillment::create_fulfillment( [ 5351, 5353 ] );
check( 'a box of the two shipped orders is made (control)', $box > 0 && $box === box_of( 5351 ) );
check( 'adding the pickup to that box is refused', false === FisHotel_Fulfillment::add_source( $box, 5352 ) && 0 === box_of( 5352 ) );

echo "\nCombining by hand (the Combine Orders box)\n";
fh_order( 5361, 'ship', [ 'customer' => 37 ] );
fh_order( 5362, 'pickup', [ 'customer' => 37 ] );
fh_order( 5363, 'ship', [ 'customer' => 37 ] );
check( 'folding a pickup into a shipped order is refused', 'err_pickup' === private_call( 'FisHotel_Order_Fulfillment', 'validate_combine', [ 5361, 5362 ] ), var_export( private_call( 'FisHotel_Order_Fulfillment', 'validate_combine', [ 5361, 5362 ] ), true ) );
check( 'folding a shipped order into a pickup is refused', 'err_pickup' === private_call( 'FisHotel_Order_Fulfillment', 'validate_combine', [ 5362, 5361 ] ) );
check( 'two shipped orders may be combined (control)', '' === private_call( 'FisHotel_Order_Fulfillment', 'validate_combine', [ 5361, 5363 ] ) );
$found = private_call( 'FisHotel_Order_Fulfillment', 'customer_combinable_orders', [ wc_get_order( 5361 ) ] );
sort( $found );
check( 'the search under "Combine into this order" does not offer the pickup', [ 5363 ] === $found, json_encode( $found ) );
$_GET = [ 'fishotel_combine_msg' => 'err_pickup', 'fishotel_combine_order' => '5362' ];
ob_start();
private_call( 'FisHotel_Order_Fulfillment', 'render_combine_notice' );
$notice = html_entity_decode( strip_tags( (string) ob_get_clean() ), ENT_QUOTES, 'UTF-8' );
check( 'the refusal says which order and what to do', 'Order #5362 is a local pickup. Untick Local pickup on it first if it is going in a box.' === $notice, $notice );
$_GET = [];

echo "\nForce combine (the yellow \"address mismatch\" box)\n";
class FH_Redirect extends Exception {}
function wp_safe_redirect( $url ) { throw new FH_Redirect( $url ); }
function check_admin_referer( $action ) { return true; }
function wp_die( $message = '' ) { throw new FH_Redirect( 'died' ); }
/** Press "Force combine anyway" on an order; the page it sends the browser to. */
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
// Customer 38: the new shipped order was flagged against an order that is a pickup.
fh_order( 5371, 'pickup', [ 'customer' => 38 ] );
fh_order( 5372, 'ship', [ 'customer' => 38, 'address' => fh_address( '98 Other Road' ), 'meta' => [ '_fishotel_combine_skipped_reason' => 'shipping_mismatch', '_fishotel_combine_skipped_with_order_id' => 5371 ] ] );
$wrappers = count( $GLOBALS['fh_wrappers'] );
$to       = force_combine( 5372 );
check( 'nothing is folded', 0 === box_of( 5371 ) && 0 === box_of( 5372 ) && count( $GLOBALS['fh_wrappers'] ) === $wrappers );
check( 'the page says why', false !== strpos( $to, 'fishotel_combine_msg=err_pickup' ) && false !== strpos( $to, 'fishotel_combine_order=5371' ), $to );
check( 'an order note says why', 1 === count( array_filter( wc_get_order( 5372 )->notes, static function ( $n ) { return false !== strpos( $n, 'local pickup' ) && false !== strpos( $n, '#5371' ); } ) ), json_encode( wc_get_order( 5372 )->notes ) );
// Customer 39: two shipped orders — the control.
fh_order( 5381, 'ship', [ 'customer' => 39 ] );
fh_order( 5382, 'ship', [ 'customer' => 39, 'address' => fh_address( '98 Other Road' ), 'meta' => [ '_fishotel_combine_skipped_reason' => 'shipping_mismatch', '_fishotel_combine_skipped_with_order_id' => 5381 ] ] );
force_combine( 5382 );
check( 'two shipped orders are still force-combined (control)', box_of( 5381 ) > 0 && box_of( 5381 ) === box_of( 5382 ) );

echo "\nThe scan tool (Scan for Combinable Orders)\n";
// Customer 40: a shipped order and a pickup — not a group. Customer 41: two shipped and a pickup.
fh_order( 5391, 'ship', [ 'customer' => 40 ] );
fh_order( 5392, 'pickup', [ 'customer' => 40 ] );
fh_order( 5401, 'ship', [ 'customer' => 41 ] );
fh_order( 5402, 'pickup-mark', [ 'customer' => 41 ] );
fh_order( 5403, 'ship', [ 'customer' => 41 ] );
$groups = [];
foreach ( FisHotel_Fulfillment::scan_combinable_groups() as $group ) {
	$ids = $group['orders'];
	sort( $ids );
	$groups[ $group['key'] ] = $ids;
}
check( 'a shipped order and a pickup of one customer are not listed as a group', ! isset( $groups['cid:40'] ), json_encode( $groups ) );
check( 'two shipped orders and a pickup: the group is the two shipped orders', isset( $groups['cid:41'] ) && [ 5401, 5403 ] === $groups['cid:41'], json_encode( isset( $groups['cid:41'] ) ? $groups['cid:41'] : null ) );
$all = [];
foreach ( $groups as $ids ) {
	$all = array_merge( $all, $ids );
}
check( 'no pickup order is in any group', [] === array_values( array_filter( $all, static function ( $id ) { return fishotel_theme_is_pickup_order( wc_get_order( $id ) ); } ) ) );

finish();
