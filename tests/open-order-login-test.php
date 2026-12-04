<?php
/**
 * A customer's open order is used at the checkout only when that customer
 * is logged in (theme v1.34.1). Runs the real files against the stand-ins
 * of tests/lib/pickup-stubs.php. No WordPress, no database.
 *
 *   php tests/open-order-login-test.php
 *
 * The rule: an e-mail address typed into a form proves nothing. So
 *   - the open-order look-up answers for a customer account only, never
 *     for an e-mail address;
 *   - a visitor who is not logged in gets no card, no notice naming an
 *     order, no forced shipping fields, no $0 shipping line, no mark on the
 *     new order and keeps the address they typed — whatever e-mail is in
 *     their session;
 *   - an order paid without logging in is never put in a box with another
 *     order by itself: it stays its own order and gets a note only staff
 *     can read, naming the open order with the same e-mail and saying how
 *     to combine the two by hand;
 *   - a logged-in customer with their own open order gets exactly what
 *     they got before: the card, the forced address, $0 shipping, the mark,
 *     and the two orders in one box after payment.
 *
 * Every order, customer, address and price here is invented.
 *
 * @package FisHotel
 */

require __DIR__ . '/lib/pickup-stubs.php';

$theme = dirname( __DIR__ );

$GLOBALS['fh_page'] = 'checkout';
function is_checkout() { return 'checkout' === $GLOBALS['fh_page']; }
function is_cart() { return 'cart' === $GLOBALS['fh_page']; }
$GLOBALS['fh_notices'] = [];
function wc_add_notice( $msg, $type = 'success' ) { $GLOBALS['fh_notices'][] = [ 'notice' => $msg, 'type' => $type ]; }
function wc_get_notices( $type = '' ) { return $GLOBALS['fh_notices']; }
function esc_attr_e( $s, $domain = null ) { echo esc_attr( $s ); }
function fishotel_get_effective_delivery_date( $order ) { return (string) $order->get_meta( '_fishotel_shipping_date' ); }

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
	public function get_cart() { return [ [ 'data' => new WC_Product( 'premium' ) ] ]; }
	public function needs_shipping() { return true; }
}
$GLOBALS['fh_wc'] = null;
function WC() { return $GLOBALS['fh_wc']; }

/** A new order as the checkout hands it over: setters for the shipping address. */
class FH_New_Order extends WC_Order {
	private function put( $key, $value ) { $this->d['address'][ $key ] = $value; }
	public function set_shipping_first_name( $v ) { $this->put( 'first_name', $v ); }
	public function set_shipping_last_name( $v ) { $this->put( 'last_name', $v ); }
	public function set_shipping_company( $v ) { $this->put( 'company', $v ); }
	public function set_shipping_address_1( $v ) { $this->put( 'address_1', $v ); }
	public function set_shipping_address_2( $v ) { $this->put( 'address_2', $v ); }
	public function set_shipping_city( $v ) { $this->put( 'city', $v ); }
	public function set_shipping_state( $v ) { $this->put( 'state', $v ); }
	public function set_shipping_postcode( $v ) { $this->put( 'postcode', $v ); }
	public function set_shipping_country( $v ) { $this->put( 'country', $v ); }
}

class FST_Shipment {
	public static function get_by_order( $order_id ) { return []; }
}

/**
 * Who is at the checkout. $logged_in_as = the account id, 0 for a visitor
 * who is not logged in. $session_email = the e-mail WooCommerce holds for
 * this visitor (however it got there). $session_id =
 * the customer id WooCommerce's session object reports (0 for a visitor).
 */
function visitor( $logged_in_as, $session_email, array $address, $session_id = null ) {
	$GLOBALS['fh_user_id'] = (int) $logged_in_as;
	$GLOBALS['fh_notices'] = [];
	$GLOBALS['fh_wc']      = (object) [
		'customer' => new FH_Customer( null === $session_id ? (int) $logged_in_as : (int) $session_id, $session_email, $address ),
		'cart'     => new FH_Cart(),
	];
	return [ 'address' => $address['address_1'], 'address_1' => $address['address_1'], 'city' => $address['city'], 'state' => $address['state'], 'postcode' => $address['postcode'], 'country' => $address['country'] ];
}

require_once $theme . '/inc/order-fulfillment/pickup.php';
require_once $theme . '/inc/order-fulfillment/reorder-helpers.php';
require_once $theme . '/inc/order-fulfillment/class-fishotel-reorder-checkout-lock.php';
require_once $theme . '/inc/order-fulfillment/class-fishotel-checkout-reuse.php';
require_once $theme . '/inc/order-fulfillment/class-fishotel-fulfillment.php';
require_once $theme . '/inc/order-fulfillment/class-fishotel-order-fulfillment.php';

function private_call( $class, $method, array $args = [] ) {
	$m = new ReflectionMethod( $class, $method );
	$m->setAccessible( true );
	return $m->invokeArgs( null, $args );
}
function rate() { return new WC_Shipping_Rate( 'flat_rate:1', 'UPS Overnight', 59.99, 'flat_rate' ); }
function card_html() {
	ob_start();
	FisHotel_Reorder_Checkout_Lock::render_summary_card();
	return (string) ob_get_clean();
}
function box_of( $id ) { return (int) wc_get_order( $id )->get_meta( '_fishotel_fulfilled_by_order' ); }
/** Everything the checkout would hand the visitor, as one string to search. */
function everything_shown( array $dest ) {
	$rates   = FisHotel_Checkout_Reuse::maybe_zero_shipping( [ 'flat_rate:1' => rate() ], [ 'destination' => $dest ] );
	$fields  = '';
	foreach ( FisHotel_Reorder_Checkout_Lock::SHIPPING_KEYS as $key ) {
		$fields .= '|' . FisHotel_Reorder_Checkout_Lock::force_field_value( '', $key );
	}
	$packages = FisHotel_Reorder_Checkout_Lock::force_package_destination( [ [ 'destination' => $dest ] ] );
	FisHotel_Checkout_Reuse::maybe_notice();
	return card_html() . $fields . json_encode( $packages ) . $rates['flat_rate:1']->get_label() . '|' . $rates['flat_rate:1']->get_cost()
		. json_encode( $GLOBALS['fh_notices'] ) . json_encode( FisHotel_Reorder_Checkout_Lock::body_class( [] ) );
}

// The invented customers.
$home_a  = fh_address( '12 Sample Lane', 'MN' );              // customer 51 (has an account)
$home_g  = [ 'first_name' => 'Robin', 'last_name' => 'Madeup', 'address_1' => '40 Pretend Street', 'address_2' => '', 'city' => 'Mockville', 'state' => 'WI', 'postcode' => '53000', 'country' => 'US' ]; // a customer who ordered without an account
$home_s  = [ 'first_name' => 'Sam', 'last_name' => 'Visitor', 'address_1' => '9 Nowhere Loop', 'address_2' => '', 'city' => 'Fakeville', 'state' => 'IA', 'postcode' => '50000', 'country' => 'US' ];   // the visitor's own address
$account = fh_order( 6101, 'ship', [ 'customer' => 51, 'email' => 'account@example.test', 'address' => $home_a ] );
$guest   = fh_order( 6102, 'ship', [ 'customer' => 0, 'email' => 'guest@example.test', 'address' => $home_g, 'meta' => [ '_fishotel_shipping_date' => '2026-12-09' ] ] );

/* ---- 1. The look-up -------------------------------------------------- */

echo "The open-order look-up answers for a customer account only\n";
check( 'asked with an e-mail address of a customer who ordered without an account: no order', null === fishotel_get_open_unshipped_order_for_customer( 'guest@example.test' ) );
check( 'asked with the e-mail address of an account holder: no order', null === fishotel_get_open_unshipped_order_for_customer( 'account@example.test' ) );
check( 'the list of open orders, asked with an e-mail address: empty', [] === fishotel_get_open_unshipped_orders_for_customer( 'guest@example.test' ) );
check( 'the candidates, asked with an e-mail address: empty', [] === fishotel_open_order_candidates( 'guest@example.test', 10 ) );
check( 'asked with nothing, 0 or a negative number: no order', null === fishotel_get_open_unshipped_order_for_customer( '' ) && null === fishotel_get_open_unshipped_order_for_customer( 0 ) && null === fishotel_get_open_unshipped_order_for_customer( -51 ) );
$own = fishotel_get_open_unshipped_order_for_customer( 51 );
check( 'asked with the account id: the account\'s open order (as before)', $own instanceof WC_Order && 6101 === $own->get_id() );
check( 'the account\'s list (as before)', [ 6101 ] === fh_ids( fishotel_get_open_unshipped_orders_for_customer( 51 ) ) );
check( 'there is one way to ask who the customer is: fishotel_reorder_customer_id()', function_exists( 'fishotel_reorder_customer_id' ) );
if ( function_exists( 'fishotel_reorder_customer_id' ) ) {
	$GLOBALS['fh_user_id'] = 0;
	check( '… 0 for a visitor who is not logged in', 0 === fishotel_reorder_customer_id() );
	$GLOBALS['fh_user_id'] = 51;
	check( '… the account id for a logged-in customer', 51 === fishotel_reorder_customer_id() );
	$GLOBALS['fh_user_id'] = 0;
}

/* ---- 2. A visitor who is not logged in -------------------------------- */

$secrets = [
	'guest@example.test'   => [ '6102', '40 Pretend Street', 'Mockville', '53000', 'Madeup', 'December 9', '2026-12-09' ],
	'account@example.test' => [ '6101', '12 Sample Lane', 'Sampleton', '55000', 'Example', 'December 8', '2026-12-08' ],
];
foreach ( $secrets as $typed => $needles ) {
	echo "\nNot logged in, the session holds $typed (the visitor typed their own address)\n";
	$dest = visitor( 0, $typed, $home_s );
	check( 'no open order is found for the checkout', null === FisHotel_Reorder_Checkout_Lock::anchor_order() );
	check( 'the card prints nothing', '' === card_html(), card_html() );
	$shown = everything_shown( $dest );
	$found = array_values( array_filter( $needles, static function ( $n ) use ( $shown ) { return false !== strpos( $shown, $n ); } ) );
	check( 'the page holds nothing of any other order', [] === $found, json_encode( $found ) );
	check( 'no notice at all is queued', [] === $GLOBALS['fh_notices'], json_encode( $GLOBALS['fh_notices'] ) );
	$rates = FisHotel_Checkout_Reuse::maybe_zero_shipping( [ 'flat_rate:1' => rate() ], [ 'destination' => $dest ] );
	check( 'shipping stays at its price, the label unchanged', 59.99 === $rates['flat_rate:1']->get_cost() && 'UPS Overnight' === $rates['flat_rate:1']->get_label(), $rates['flat_rate:1']->get_label() . ' ' . $rates['flat_rate:1']->get_cost() );
	check( 'the same whatever address is in the form', 59.99 === FisHotel_Checkout_Reuse::maybe_zero_shipping( [ 'flat_rate:1' => rate() ], [ 'destination' => visitor( 0, $typed, 'guest@example.test' === $typed ? $home_g : $home_a ) ] )['flat_rate:1']->get_cost() );
	$dest = visitor( 0, $typed, $home_s );
	check( 'host_order_for_cart() names no order (the Batch plugin reads this)', null === FisHotel_Checkout_Reuse::host_order_for_cart( $dest ) );
	$tagged = FisHotel_Checkout_Reuse::tag_packages( [ [ 'destination' => $dest ] ] );
	check( 'the shipping package is tagged "none"', 'none' === $tagged[0]['fishotel_reuse'], $tagged[0]['fishotel_reuse'] );
	$sent = FisHotel_Reorder_Checkout_Lock::force_package_destination( [ [ 'destination' => $dest ] ] );
	check( 'the shipping package keeps the address the visitor typed', $dest === $sent[0]['destination'] );
	check( '"Ship to a different address" is not forced on', false === FisHotel_Reorder_Checkout_Lock::force_ship_to_different( false ) );
	$fields = FisHotel_Reorder_Checkout_Lock::lock_shipping_fields( [ 'shipping' => [ 'shipping_address_1' => [ 'label' => 'Street' ] ] ] );
	check( 'the shipping boxes are not locked', ! isset( $fields['shipping']['shipping_address_1']['custom_attributes'] ) );
	$new = new FH_New_Order( [ 'id' => 'guest@example.test' === $typed ? 6201 : 6202, 'status' => 'pending', 'customer' => 0, 'email' => $typed, 'address' => $home_s ] );
	FisHotel_Reorder_Checkout_Lock::enforce_order_shipping( $new, [] );
	FisHotel_Checkout_Reuse::mark_piggyback( $new, [] );
	check( 'the new order keeps the address the visitor typed', $home_s === $new->get_address( 'shipping' ), json_encode( $new->get_address( 'shipping' ) ) );
	check( 'the new order is not marked as riding with another order', '' === (string) $new->get_meta( '_fishotel_piggyback_of' ), (string) $new->get_meta( '_fishotel_piggyback_of' ) );
	unset( $GLOBALS['fh_orders'][ $new->get_id() ] );
}

echo "\nNot logged in, but the session object reports a customer id (it must not count)\n";
$dest = visitor( 0, 'account@example.test', $home_a, 51 );
check( 'no open order is found', null === FisHotel_Reorder_Checkout_Lock::anchor_order() );
check( 'shipping stays at its price', 59.99 === FisHotel_Checkout_Reuse::maybe_zero_shipping( [ 'flat_rate:1' => rate() ], [ 'destination' => $dest ] )['flat_rate:1']->get_cost() );
check( 'the card prints nothing', '' === card_html() );

/* ---- 3. The logged-in customer with their own open order -------------- */

echo "\nLogged in as customer 51, who has open order #6101 (exactly as before)\n";
$dest   = visitor( 51, 'account@example.test', $home_a );
$anchor = FisHotel_Reorder_Checkout_Lock::anchor_order();
check( 'their open order is found', $anchor instanceof WC_Order && 6101 === $anchor->get_id() );
$card = card_html();
check( 'the card names the order', false !== strpos( $card, 'existing order #6101' ), $card );
check( 'the card shows the name, street, town and ZIP', false !== strpos( $card, 'Sam Example' ) && false !== strpos( $card, '12 Sample Lane' ) && false !== strpos( $card, 'Sampleton, MN 55000' ), $card );
check( 'the card shows the delivery day', false !== strpos( $card, 'Tuesday, December 8, 2026' ), $card );
$rates = FisHotel_Checkout_Reuse::maybe_zero_shipping( [ 'flat_rate:1' => rate() ], [ 'destination' => $dest ] );
check( 'shipping is $0 and the line says which order it rides with', 0 === $rates['flat_rate:1']->get_cost() && false !== strpos( $rates['flat_rate:1']->get_label(), 'Piggybacking on order #6101' ), $rates['flat_rate:1']->get_label() );
FisHotel_Checkout_Reuse::maybe_notice();
check( 'the "Shipping combined" notice names the order', 1 === count( $GLOBALS['fh_notices'] ) && false !== strpos( $GLOBALS['fh_notices'][0]['notice'], 'unshipped order (#6101)' ), json_encode( $GLOBALS['fh_notices'] ) );
check( 'the shipping boxes are filled from the open order', '12 Sample Lane' === FisHotel_Reorder_Checkout_Lock::force_field_value( '', 'shipping_address_1' ) && '55000' === FisHotel_Reorder_Checkout_Lock::force_field_value( '', 'shipping_postcode' ) );
check( 'the page gets the "locked" class', [ 'fh-reorder-checkout-locked' ] === FisHotel_Reorder_Checkout_Lock::body_class( [] ) );
$host = FisHotel_Checkout_Reuse::host_order_for_cart( $dest );
check( 'host_order_for_cart() names the order', $host instanceof WC_Order && 6101 === $host->get_id() );
$new = new FH_New_Order( [ 'id' => 6203, 'status' => 'pending', 'customer' => 51, 'email' => 'account@example.test', 'address' => fh_address( '98 Other Road', 'WI' ), 'methods' => [ new WC_Order_Item_Shipping( 'flat_rate' ) ] ] );
FisHotel_Reorder_Checkout_Lock::enforce_order_shipping( $new, [] );
FisHotel_Checkout_Reuse::mark_piggyback( $new, [] );
check( 'the new order gets the open order\'s address', '12 Sample Lane' === $new->get_shipping_address_1() && 'MN' === $new->get_shipping_state() );
check( 'the new order is marked as riding with #6101', 6101 === (int) $new->get_meta( '_fishotel_piggyback_of' ) );
unset( $GLOBALS['fh_orders'][6203] );

echo "\nLogged in as customer 52, whose account e-mail is the one on another person's order placed without an account\n";
$dest = visitor( 52, 'guest@example.test', $home_g );
check( 'that order is not theirs: no open order, as before', null === FisHotel_Reorder_Checkout_Lock::anchor_order() );
check( 'shipping stays at its price, as before', 59.99 === FisHotel_Checkout_Reuse::maybe_zero_shipping( [ 'flat_rate:1' => rate() ], [ 'destination' => $dest ] )['flat_rate:1']->get_cost() );
check( 'the card prints nothing', '' === card_html() );

/* ---- 4. After payment ------------------------------------------------- */

echo "\nAn order paid without logging in, same e-mail and same address as an open order placed without an account\n";
visitor( 0, '', $home_s );
$paid     = fh_order( 6301, 'ship', [ 'customer' => 0, 'email' => 'guest@example.test', 'address' => $home_g, 'meta' => [ '_fishotel_shipping_date' => '2026-12-16' ] ] );
$wrappers = count( $GLOBALS['fh_wrappers'] );
FisHotel_Fulfillment::maybe_auto_create( 6301 );
check( 'the two orders are not put in one box', 0 === box_of( 6301 ) && 0 === box_of( 6102 ) && count( $GLOBALS['fh_wrappers'] ) === $wrappers );
check( 'the new order keeps its own delivery day', '2026-12-16' === $paid->get_meta( '_fishotel_shipping_date' ) );
check( 'the open order is not touched: no note, same day', [] === $guest->notes && '2026-12-09' === $guest->get_meta( '_fishotel_shipping_date' ), json_encode( $guest->notes ) );
check( 'the new order gets exactly one note', 1 === count( $paid->notes ), json_encode( $paid->notes ) );
$note = isset( $paid->notes[0] ) ? (string) $paid->notes[0] : '';
check( 'the note is for staff only (never sent to the customer)', '' !== $note && [] === $paid->customer_notes, json_encode( $paid->customer_notes ) );
check( 'the note names the open order', false !== strpos( $note, '#6102' ), $note );
check( 'the note says the order was placed without logging in', false !== strpos( $note, 'without logging in' ), $note );
check( 'the note says the shipping address is the same', false !== strpos( $note, 'same shipping address' ), $note );
check( 'the note says how to combine by hand: the Combine Orders box', false !== strpos( $note, 'Combine Orders' ) && false !== strpos( $note, 'Combine' ), $note );
check( 'the note says the pair is on the Scan Combinable screen', false !== strpos( $note, 'Scan Combinable' ), $note );
check( 'the note says what happens to the delivery day and the second shipping charge after combining', false !== strpos( $note, 'earlier of the delivery days' ) && false !== strpos( $note, 'tell the customer' ) && false !== strpos( $note, 'Shipping refund pending' ), $note );
check( 'the note never uses the words "release" or "released"', false === stripos( $note, 'releas' ), $note );
FisHotel_Fulfillment::maybe_auto_create( 6301 );
check( 'paid a second time round (a gateway that reports twice): still one note, still no box', 1 === count( $paid->notes ) && 0 === box_of( 6301 ) );
$groups = [];
foreach ( FisHotel_Fulfillment::scan_combinable_groups() as $group ) {
	$ids = $group['orders'];
	sort( $ids );
	$groups[ $group['key'] ] = $ids;
}
check( 'Scan Combinable does list the pair, for staff to combine (two orders placed without an account, same e-mail)', isset( $groups['email:guest@example.test'] ) && [ 6102, 6301 ] === $groups['email:guest@example.test'], json_encode( $groups ) );
check( 'the Combine Orders box on the order screen offers the open order too', in_array( 6102, private_call( 'FisHotel_Order_Fulfillment', 'customer_combinable_orders', [ $paid ] ), true ) );
check( 'combining the two by hand is allowed', '' === private_call( 'FisHotel_Order_Fulfillment', 'validate_combine', [ 6102, 6301 ] ) );

echo "\nAn order paid without logging in, the e-mail of an account holder with an open order, another address\n";
$paid2    = fh_order( 6302, 'ship', [ 'customer' => 0, 'email' => 'account@example.test', 'address' => $home_s ] );
$wrappers = count( $GLOBALS['fh_wrappers'] );
FisHotel_Fulfillment::maybe_auto_create( 6302 );
check( 'not put in a box with the account holder\'s order', 0 === box_of( 6302 ) && 0 === box_of( 6101 ) && count( $GLOBALS['fh_wrappers'] ) === $wrappers );
$note2 = isset( $paid2->notes[0] ) ? (string) $paid2->notes[0] : '';
check( 'one staff-only note naming the open order', 1 === count( $paid2->notes ) && false !== strpos( $note2, '#6101' ) && [] === $paid2->customer_notes, json_encode( $paid2->notes ) );
check( 'the note says the shipping address is different', false !== strpos( $note2, 'different shipping address' ), $note2 );
check( 'the note does not send staff to Scan Combinable (that screen pairs an account order only with the same account\'s orders)', false === strpos( $note2, 'Scan Combinable' ), $note2 );
check( 'the note points to the Combine Orders box', false !== strpos( $note2, 'Combine Orders' ), $note2 );
check( 'the account holder\'s order is not touched', [] === $account->notes );

echo "\nAn order paid without logging in, nobody else has that e-mail on an open order\n";
$paid3 = fh_order( 6303, 'ship', [ 'customer' => 0, 'email' => 'nobody@example.test', 'address' => $home_s ] );
FisHotel_Fulfillment::maybe_auto_create( 6303 );
check( 'no note, no box', [] === $paid3->notes && 0 === box_of( 6303 ) );

echo "\nA logged-in customer's paid order and their own open order (exactly as before)\n";
$mine = fh_order( 6304, 'ship', [ 'customer' => 51, 'email' => 'account@example.test', 'address' => $home_a ] );
FisHotel_Fulfillment::maybe_auto_create( 6304 );
check( 'the two orders of the account are put in one box', box_of( 6304 ) > 0 && box_of( 6304 ) === box_of( 6101 ) );
check( 'the order paid without logging in is still on its own', 0 === box_of( 6302 ) );
$other = fh_order( 6305, 'ship', [ 'customer' => 52, 'email' => 'guest@example.test', 'address' => $home_g ] );
FisHotel_Fulfillment::maybe_auto_create( 6305 );
check( 'an account\'s paid order is never joined to another person\'s order by e-mail (as before)', 0 === box_of( 6305 ) && 0 === box_of( 6102 ) );
check( 'staff get one note on it, for them only, naming the open order with that e-mail (tests/same-email-note-test.php)', 1 === count( $other->notes ) && false !== strpos( (string) $other->notes[0], '#6102' ) && [] === $other->customer_notes, json_encode( $other->notes ) );

finish();
