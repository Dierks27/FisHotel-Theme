<?php
/**
 * An order joins a customer's open order or combined box only while that box
 * is open to it (theme 1.36.0, with Batch Manager 10.41). Runs the theme's
 * real files on the stand-in checkout of tests/lib/checkout-stubs.php.
 * No WordPress, no database.
 *
 *   php tests/fish-notice-join-test.php
 *
 * The rule lives in Batch Manager (FisHotel_Delivery_Rules: an order never
 * ships on the day it is placed — it may join a box only before 00:00 on the
 * box's ship day, in the shop's time zone; the minutes, the time zones,
 * daylight saving and the two filters that can make it stricter are tested
 * there, tests/fish-notice-test.php). The theme asks
 * it through fishotel_delivery_day_open_to(), which is stood in for here with
 * the same rule on a held clock. A box ships the day before its delivery day.
 *
 * Every checkout place must ask the same question: the card, the delivery
 * day handed to the order form, the $0.00 shipping line, the "Shipping
 * combined" notice, the save (address, "rides with" mark), the combining
 * after payment and the pay page's day. When the box is closed the customer
 * gets the ordinary picker and shipping, one plain line saying why, and
 * staff get one note on the paid order.
 *
 * The file runs itself a second time without the Batch rule
 * (FH_TEST_NO_BATCH): then only the start of the ship day closes a box.
 *
 * Every order, customer, address, day and price here is invented.
 *
 * @package FisHotel
 */

// FH_TEST_REAL_BATCH=<Batch Manager folder>: this file runs once more on
// Batch Manager's REAL rule (includes/class-delivery-rules.php) instead of
// the stand-in below, in the shop's time zone. The first run starts it when
// FISHOTEL_BATCH_DIR names a Batch Manager checkout; without one it says so.
$real_batch = (string) getenv( 'FH_TEST_REAL_BATCH' );
if ( '' !== $real_batch ) {
	function wp_timezone() { return new DateTimeZone( 'America/Chicago' ); }
}

require __DIR__ . '/lib/checkout-stubs.php';

$GLOBALS['fh_now']        = null;  // the shop clock (America/Chicago), set by at()
$GLOBALS['fh_batch_fish'] = null;  // what Batch says about the cart: null = ask the shipping class only
$GLOBALS['fh_hours']      = 0;
$GLOBALS['fh_from']       = '00:00';

if ( '' !== $real_batch ) {
	require $real_batch . '/includes/class-delivery-rules.php';
	/** The shop's product categories: product 777 is an invoice. */
	function has_term( $terms, $taxonomy, $id ) {
		$cats = [ 777 => [ 'invoices' ] ];
		return isset( $cats[ (int) $id ] ) && (bool) array_intersect( (array) $terms, $cats[ (int) $id ] );
	}
	FisHotel_Delivery_Rules::set_clock( function () { return $GLOBALS['fh_now']; } );
} elseif ( ! getenv( 'FH_TEST_NO_BATCH' ) ) {
	/** Batch Manager 10.41's answer, on the test's clock: may a new order still go in a box with this delivery day? */
	function fishotel_delivery_day_open_to( $delivery_ymd, $fish, $now = null ) {
		$tz = new DateTimeZone( 'America/Chicago' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $delivery_ymd ) ) {
			return false;
		}
		$ship = DateTimeImmutable::createFromFormat( '!Y-m-d', $delivery_ymd, $tz )->modify( '-1 day' );
		if ( $fish ) {
			list( $h, $m ) = array_map( 'intval', explode( ':', $GLOBALS['fh_from'] ) );
			$last = $ship->setTime( $h, $m )->getTimestamp() - 3600 * $GLOBALS['fh_hours'] - 1;
		} else {
			$last = $ship->getTimestamp() - 1;
		}
		return $GLOBALS['fh_now']->getTimestamp() <= $last;
	}
	/** Batch's answer to "does this cart / order hold a live fish" (its fish categories). */
	class FisHotel_Delivery_Rules {
		const FISH_NOTICE_HOURS = 0;
		public static function fish_notice_hours() { return $GLOBALS['fh_hours']; }
		public static function cart_holds_fish() { return (bool) $GLOBALS['fh_batch_fish']; }
		public static function order_holds_fish( $order ) { return ! empty( $order->d['batch_fish'] ); }
	}
}

/** Set the shop clock: local time in the shop's zone. The site's day follows it. */
function at( $local ) {
	$GLOBALS['fh_now']   = new DateTimeImmutable( $local, new DateTimeZone( 'America/Chicago' ) );
	$GLOBALS['fh_today'] = $GLOBALS['fh_now']->format( 'Y-m-d' );
}

function has_note( WC_Order $order, $needle ) {
	foreach ( $order->notes as $note ) {
		if ( false !== strpos( (string) $note, $needle ) ) {
			return true;
		}
	}
	return false;
}
function notes_with( WC_Order $order, $needle ) {
	return array_values( array_filter( $order->notes, static function ( $n ) use ( $needle ) { return false !== strpos( (string) $n, $needle ); } ) );
}
function joins( array $t, $host, $day ) {
	return $host === $t['host'] && 0.0 === $t['cost'] && false !== strpos( $t['label'], 'Piggybacking on order #' . $host ) && $day === $t['day'] && false !== strpos( $t['card'], 'existing order #' . $host );
}
/** Closed: the ordinary picker (no day handed over), the ordinary price, no card, no order named on the shipping line. */
function closed( array $t ) {
	return 0 === $t['host'] && 59.99 === $t['cost'] && 'UPS Overnight' === $t['label'] && '' === $t['day'] && '' === $t['card'];
}
function the_line( $num ) { return 'Your order #' . $num . ' ships too soon to add to, so this order ships on its own.'; }
function gone_line( $num ) { return 'Your order #' . $num . ' can no longer be added to, so this order ships on its own.'; }
/** WooCommerce's session, as far as the checkout's "draw the page again" asks it. */
class FH_Test_Session {
	public $data = [];
	public function set( $k, $v ) { $this->data[ $k ] = $v; }
	public function get( $k, $d = null ) { return isset( $this->data[ $k ] ) ? $this->data[ $k ] : $d; }
	public function __isset( $k ) { return isset( $this->data[ $k ] ); }
}
/** "Place order" pressed on a page drawn earlier: the form posts back what the page held. Returns [ errors, page drawn again ]. */
function press_place_order( array $posted ) {
	$GLOBALS['fh_notices'] = [];
	FisHotel_Reorder_Checkout_Lock::forget();
	FisHotel_Checkout_Reuse::forget();
	WC()->session = new FH_Test_Session();
	$_POST = $posted;
	if ( method_exists( 'FisHotel_Reorder_Checkout_Lock', 'refuse_when_box_changed' ) ) {
		FisHotel_Reorder_Checkout_Lock::refuse_when_box_changed();
	}
	$_POST  = [];
	$errors = [];
	foreach ( $GLOBALS['fh_notices'] as $n ) {
		if ( 'error' === $n['type'] ) {
			$errors[] = $n['notice'];
		}
	}
	return [ $errors, true === WC()->session->get( 'reload_checkout' ) ];
}
/** What the card's form field posts: the open order the page said this order joins. */
function posted_joins( $card ) {
	return preg_match( '/name="fishotel_joins_order" value="(\d+)"/', $card, $m ) ? [ 'fishotel_joins_order' => $m[1] ] : [];
}

$no_batch = (bool) getenv( 'FH_TEST_NO_BATCH' );
$id       = 9000;
$cust     = 300;

/**
 * One case: a customer with a combined box arriving Thursday December 10
 * (it ships Wednesday December 9 = S), the checkout at $now.
 *
 * @return array [ told, box id, customer, first order id ]
 */
function box_case( $now, $cart = 'premium', $box_day = '2026-12-10' ) {
	global $id, $cust;
	$cust++;
	$id += 10;
	at( '2026-11-20 10:00' ); // the box was made well before
	$box = open_box( $id + 1, $id + 2, $cust, home( $cust ), $box_day );
	at( $now );
	$t = told( $cust, 'c' . $cust . '@example.test', home( $cust ), $cart );
	return [ $t, $box, $cust, $id ];
}

if ( '' !== $real_batch ) {
	echo "On Batch Manager's real rule (America/Chicago)\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 12:00' );
	check( 'Tue Dec 8 12:00 (the day before S): joins', joins( $t, $base + 2, '2026-12-10' ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 23:59' );
	check( 'Tue Dec 8 23:59: joins', joins( $t, $base + 2, '2026-12-10' ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-09 00:00' );
	check( 'Wed Dec 9 00:00 (S has begun): does not', closed( $t ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-09 12:00' );
	check( 'Wed Dec 9 12:00: does not', closed( $t ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 23:30 UTC' );
	check( 'Tue Dec 8 23:30 UTC is 17:30 at the shop: joins', joins( $t, $base + 2, '2026-12-10' ), json_encode( [ $t['host'], $t['cost'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-09 05:59 UTC' );
	check( 'Wed Dec 9 05:59 UTC is Tue 23:59 at the shop: joins (a UTC calendar would say Wednesday)', joins( $t, $base + 2, '2026-12-10' ), json_encode( [ $t['host'], $t['cost'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-09 06:30 UTC' );
	check( 'Wed Dec 9 06:30 UTC is 00:30 at the shop: does not', closed( $t ), json_encode( [ $t['host'], $t['cost'] ] ) );
	echo "\nOn the real rule: placed Monday, a box that ships Tuesday (delivery Wednesday Dec 9)\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-07 12:00', 'premium', '2026-12-09' );
	check( 'Mon Dec 7 12:00: joins the box that ships Tue Dec 8', joins( $t, $base + 2, '2026-12-09' ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-07 23:59', 'premium', '2026-12-09' );
	check( 'Mon Dec 7 23:59: joins', joins( $t, $base + 2, '2026-12-09' ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 00:00', 'premium', '2026-12-09' );
	check( 'Tue Dec 8 00:00: does not (it ships today)', closed( $t ) && false !== strpos( $t['notices'], the_line( $base + 2 ) ), json_encode( [ $t['host'], $t['cost'], $t['notices'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 12:00', 'premium', '2026-12-09' );
	check( 'Tue Dec 8 12:00: does not', closed( $t ), json_encode( [ $t['host'], $t['cost'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-07 12:00', '', '2026-12-09' );
	check( 'dry goods, Mon Dec 7 12:00: joins too (the same rule)', $base + 2 === $t['host'] && 0.0 === $t['cost'], json_encode( [ $t['host'], $t['cost'] ] ) );

	echo "\nA paid invoice whose fish lines have no shop product (only the invoice named on each line)\n";
	$GLOBALS['fh_cart_product'] = 777;
	list( $t, $box, $c, $base ) = box_case( '2026-12-09 00:30', '' );
	check( 'the cart holds the invoice: too soon, ordinary shipping, the plain line', closed( $t ) && false !== strpos( $t['notices'], the_line( $base + 2 ) ), json_encode( [ $t['host'], $t['cost'], $t['notices'] ] ) );
	$line = new WC_Order_Item_Product( [ 'id' => 1, 'name' => 'Sample Invoice Fish', 'class' => '', 'meta' => [ '_fh_invoice_fish' => 1, '_fh_invoice_product_id' => 777 ] ] );
	$inv  = place( $base + 3, $t, '', [ 'items' => [ 1 => $line ] ] ); // no day of its own (an invoice paid without one)
	pay( $base + 3 );
	check( 'after payment it is NOT put in the box that ships today (it holds fish)', 0 === box_of( $base + 3 ) && [ $base + 1, $base + 2 ] === box_orders( $box ), json_encode( [ box_of( $base + 3 ) ] ) );
	check( '… and staff get the fish note (it cannot ship on the day it is placed)', 1 === count( notes_with( $inv, 'ships too soon' ) ) && false !== strpos( implode( ' ', $inv->notes ), 'cannot ship on the day it is placed' ), json_encode( $inv->notes ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 12:00', '' );
	check( 'the day before S (Tue Dec 8 12:00): the invoice joins', joins( $t, $base + 2, '2026-12-10' ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-06 09:00', '' );
	check( 'with notice (Sun Dec 6): the invoice joins as today', joins( $t, $base + 2, '2026-12-10' ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
	$line = new WC_Order_Item_Product( [ 'id' => 1, 'name' => 'Sample Invoice Fish', 'class' => '', 'meta' => [ '_fh_invoice_fish' => 1, '_fh_invoice_product_id' => 777 ] ] );
	place( $base + 3, $t, '', [ 'items' => [ 1 => $line ] ] );
	pay( $base + 3 );
	check( '… and is in the box after payment', $box === box_of( $base + 3 ) );
	$GLOBALS['fh_cart_product'] = 0;
	finish();
}

if ( ! $no_batch ) {

	echo "Placed 3 days before S (Sunday Dec 6, 00:00): joins, as today\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-06 00:00' );
	check( 'card, $0.00 "Piggybacking", the box\'s day handed over', joins( $t, $base + 2, '2026-12-10' ), json_encode( [ $t['host'], $t['cost'], $t['label'], $t['day'] ] ) );
	check( 'no "too soon" line', false === strpos( $t['notices'], 'too soon' ), $t['notices'] );
	place( $base + 3, $t );
	pay( $base + 3 );
	check( 'after paying: in the box', $box === box_of( $base + 3 ) );

	echo "\nPlaced the day before S (Tuesday Dec 8, 23:59): joins\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 23:59' );
	check( 'card, $0.00, the box\'s day', joins( $t, $base + 2, '2026-12-10' ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
	place( $base + 3, $t );
	pay( $base + 3 );
	check( 'after paying (same minute): in the box', $box === box_of( $base + 3 ) );

	echo "\nPlaced on S itself (Wednesday Dec 9, 00:00): does NOT join\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-09 00:00' );
	check( 'no card, ordinary shipping $59.99 with its own label, no day handed over (the ordinary list)', closed( $t ), json_encode( [ $t['host'], $t['cost'], $t['label'], $t['day'], $t['card'] ] ) );
	check( 'one plain line says why, naming the customer\'s order', false !== strpos( $t['notices'], the_line( $base + 2 ) ), $t['notices'] );
	check( 'no "Shipping combined" notice', false === strpos( $t['notices'], 'Shipping combined' ) );
	check( 'the line never says "release"', false === stripos( $t['notices'], 'releas' ) );
	$new = place( $base + 3, $t, '2026-12-15' );
	check( 'saved: not marked as riding with an order, the day the customer picked, its own shipping', '' === (string) $new->get_meta( '_fishotel_piggyback_of' ) && '2026-12-15' === $new->get_meta( '_fishotel_shipping_date' ) && 59.99 === (float) $new->get_shipping_total() );
	$made = boxes_made();
	pay( $base + 3 );
	check( 'after paying: NOT put in the box, no box made', 0 === box_of( $base + 3 ) && [ $base + 1, $base + 2 ] === box_orders( $box ) && $made === boxes_made() );
	$n = notes_with( $new, 'ships too soon' );
	check( 'staff get ONE note on the new order', 1 === count( $n ), json_encode( $new->notes ) );
	$note = isset( $n[0] ) ? $n[0] : '';
	check( 'it names the order and the combined box it did not join', false !== strpos( $note, '#' . ( $base + 2 ) ) && false !== strpos( $note, '#FF-' . $box ), $note );
	check( 'it says how to combine by hand if there is still time', false !== strpos( $note, 'Combine Orders' ) && false !== strpos( $note, 'ships on its own' ), $note );
	check( 'it says an order with live fish cannot ship on the day it is placed', false !== strpos( $note, 'cannot ship on the day it is placed' ) && false === strpos( $note, '0 hours' ), $note );
	check( 'staff only, no "release"', [] === $new->customer_notes && false === stripos( $note, 'releas' ) );
	pay( $base + 3 );
	check( 'the payment reported twice: still one note', 1 === count( notes_with( $new, 'ships too soon' ) ) );

	echo "\nPlaced at 12:00 the day before S (Tuesday Dec 8): joins\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 12:00' );
	check( 'card, $0.00, the box\'s day, no "too soon" line', joins( $t, $base + 2, '2026-12-10' ) && false === strpos( $t['notices'], 'too soon' ), json_encode( [ $t['host'], $t['cost'], $t['day'], $t['notices'] ] ) );
	place( $base + 3, $t );
	pay( $base + 3 );
	check( 'in the box after payment', $box === box_of( $base + 3 ) );

	echo "\nA box that ships Tuesday (delivery Wednesday Dec 9): placed Monday joins, placed Tuesday does not\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-07 12:00', 'premium', '2026-12-09' );
	check( 'Mon Dec 7 12:00: joins', joins( $t, $base + 2, '2026-12-09' ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-07 23:59', 'premium', '2026-12-09' );
	check( 'Mon Dec 7 23:59: joins', joins( $t, $base + 2, '2026-12-09' ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 00:00', 'premium', '2026-12-09' );
	check( 'Tue Dec 8 00:00: does not, the plain line', closed( $t ) && false !== strpos( $t['notices'], the_line( $base + 2 ) ), json_encode( [ $t['host'], $t['cost'], $t['notices'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 12:00', 'premium', '2026-12-09' );
	check( 'Tue Dec 8 12:00: does not', closed( $t ), json_encode( [ $t['host'], $t['cost'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 00:00' );
	check( 'Tue Dec 8 00:00: the box that ships Wednesday (delivery Dec 10) is open', joins( $t, $base + 2, '2026-12-10' ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );

	echo "\nPlaced at 12:00 on S (Wednesday Dec 9, the box is being packed): does not join\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-09 12:00' );
	check( 'ordinary picker and shipping, the plain line', closed( $t ) && false !== strpos( $t['notices'], the_line( $base + 2 ) ), json_encode( [ $t['host'], $t['cost'], $t['day'], $t['notices'] ] ) );
	place( $base + 3, $t, '2026-12-15' );
	pay( $base + 3 );
	check( 'not combined after payment', 0 === box_of( $base + 3 ) );

	echo "\nThe box's delivery day has passed (Friday Dec 11)\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-11 09:00' );
	check( 'no card, no $0.00, the customer picks; a plain line that does not say "too soon"', closed( $t ) && false !== strpos( $t['notices'], gone_line( $base + 2 ) ) && false === strpos( $t['notices'], 'too soon' ), json_encode( [ $t['host'], $t['cost'], $t['day'], $t['card'], $t['notices'] ] ) );
	$gone = place( $base + 3, $t, '2026-12-15' );
	pay( $base + 3 );
	check( 'not combined after payment', 0 === box_of( $base + 3 ) );
	$note = implode( ' ', $gone->notes );
	check( 'the staff note says the box\'s ship day has passed and does not ask whether it was packed', false !== strpos( $note, 'ship day has passed' ) && false === strpos( $note, 'has not been packed yet' ), $note );

	echo "\nThe checkout at 23:58 said it joins; the payment arrives at 00:01\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 23:58' );
	$late = place( $base + 3, $t );
	check( 'told it joins: $0.00 and marked', 0.0 === (float) $late->get_shipping_total() && ( $base + 2 ) === (int) $late->get_meta( '_fishotel_piggyback_of' ) );
	at( '2026-12-09 00:01' );
	pay( $base + 3 );
	check( 'the combining after payment asks the same rule: not put in the box', 0 === box_of( $base + 3 ) );
	check( 'ONE staff note, which also says no shipping was charged', 1 === count( notes_with( $late, 'ships too soon' ) ) && 0 === count( notes_with( $late, 'was not put in a box' ) ) && false !== strpos( implode( ' ', $late->notes ), 'no shipping' ), json_encode( $late->notes ) );
	check( '… and that its own delivery day (the box\'s, December 10) is now too soon for it: staff choose a new day', false !== strpos( implode( ' ', $late->notes ), 'Thursday, December 10, 2026, is now too soon for it' ) && false !== strpos( implode( ' ', $late->notes ), 'choose a new delivery day' ), json_encode( $late->notes ) );
	check( '… and never says it ships "on its own delivery day" (that day is the too-soon one)', false === strpos( implode( ' ', $late->notes ), 'on its own delivery day' ), json_encode( $late->notes ) );

	echo "\nThe checkout page was drawn at 23:50 (joins); Place order is pressed at 00:10\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 23:50' );
	check( 'the card holds the open order it joins in the form', [ 'fishotel_joins_order' => (string) ( $base + 2 ) ] === posted_joins( $t['card'] ), $t['card'] );
	$posted = posted_joins( $t['card'] ) + [ 'fishotel_shipping_date' => '2026-12-10' ];
	list( $errors, $reload ) = press_place_order( $posted );
	check( 'pressed at 23:55, still in time: nothing refused, the page is not drawn again', [] === $errors && ! $reload, json_encode( [ $errors, $reload ] ) );
	at( '2026-12-09 00:10' );
	list( $errors, $reload ) = press_place_order( $posted );
	check( 'pressed at 00:10: refused with one plain line naming the order, and the page is drawn again (ordinary days and shipping)', 1 === count( $errors ) && false !== strpos( $errors[0], 'Your order #' . ( $base + 2 ) . ' now ships too soon to add to, so this order ships on its own.' ) && $reload, json_encode( [ $errors, $reload ] ) );
	$t2 = told( $c, 'c' . $c . '@example.test', home( $c ) );
	check( '… the page drawn again: no card, ordinary shipping, the plain line', closed( $t2 ) && false !== strpos( $t2['notices'], the_line( $base + 2 ) ), json_encode( [ $t2['host'], $t2['cost'], $t2['notices'] ] ) );
	list( $errors, $reload ) = press_place_order( [ 'fishotel_shipping_date' => '2026-12-15' ] );
	check( '… placing it from the new page (no card posted) is not refused here', [] === $errors && ! $reload, json_encode( [ $errors, $reload ] ) );

	echo "\nDry goods: the page was drawn at 23:50 the day before S ($0.00, joins); Place order at 00:10 on S\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 23:50', '' );
	check( 'the page said it joins at $0.00', $base + 2 === $t['host'] && 0.0 === $t['cost'], json_encode( [ $t['host'], $t['cost'] ] ) );
	at( '2026-12-09 00:10' );
	list( $errors, $reload ) = press_place_order( posted_joins( $t['card'] ) );
	check( 'refused and drawn again, so ordinary shipping is shown before it is charged', 1 === count( $errors ) && $reload, json_encode( [ $errors, $reload ] ) );

	echo "\nA visitor who is not logged in posts an order number: nothing is refused and no order is named\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-09 12:00' );
	visitor( 0, 'c' . $c . '@example.test', home( $c ) );
	list( $errors, $reload ) = press_place_order( [ 'fishotel_joins_order' => (string) ( $base + 2 ) ] );
	check( 'no error, no order number, no redraw', [] === $errors && ! $reload, json_encode( [ $errors, $reload ] ) );

	echo "\nA combined box's own day counts, not the days its orders carry\n";
	list( $t, $box, $c, $base ) = box_case( '2026-11-20 10:00', 'premium', '2026-12-17' );
	wc_get_order( $base + 1 )->update_meta_data( '_fishotel_shipping_date', '2026-12-10' );
	wc_get_order( $base + 2 )->update_meta_data( '_fishotel_shipping_date', '2026-12-10' );
	at( '2026-12-09 00:30' );
	$t = told( $c, 'c' . $c . '@example.test', home( $c ) );
	check( 'box day Dec 17 (time enough), its orders still say Dec 10: joins, with the box\'s day', joins( $t, $base + 2, '2026-12-17' ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-11-20 10:00', 'premium', '2026-12-10' );
	wc_get_order( $base + 1 )->update_meta_data( '_fishotel_shipping_date', '2026-12-17' );
	wc_get_order( $base + 2 )->update_meta_data( '_fishotel_shipping_date', '2026-12-17' );
	at( '2026-12-09 00:30' );
	$t = told( $c, 'c' . $c . '@example.test', home( $c ) );
	check( 'box day Dec 10 (too soon), its orders say Dec 17: does not join', closed( $t ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
	list( $t, $box, $c, $base ) = box_case( '2026-11-20 10:00', 'premium', '2026-12-10' );
	wc_get_order( $box )->delete_meta_data( '_fishotel_shipping_date' );
	wc_get_order( $base + 1 )->update_meta_data( '_fishotel_shipping_date', '2026-12-10' );
	wc_get_order( $base + 2 )->update_meta_data( '_fishotel_shipping_date', '2026-12-10' );
	at( '2026-12-09 00:30' );
	$t = told( $c, 'c' . $c . '@example.test', home( $c ) );
	check( 'a box with no day of its own: its order\'s day (Dec 10, too soon) counts: does not join', closed( $t ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
	place( $base + 3, $t, '2026-12-15' );
	pay( $base + 3 );
	check( '… and is not put in that box after payment', 0 === box_of( $base + 3 ) );

	echo "\nTwo open orders to the same address: the newer ships too soon, the older is still open\n";
	$cust++;
	$c = $cust;
	at( '2026-11-20 10:00' );
	fh_order( 9901, 'ship', [ 'customer' => $c, 'address' => home( $c ), 'meta' => [ '_fishotel_shipping_date' => '2026-12-17' ] ] );
	fh_order( 9902, 'ship', [ 'customer' => $c, 'address' => home( $c ), 'meta' => [ '_fishotel_shipping_date' => '2026-12-10' ] ] );
	at( '2026-12-09 00:30' );
	$t = told( $c, 'c' . $c . '@example.test', home( $c ) );
	check( 'the one with notice is offered: card #9901, $0.00, its day December 17', joins( $t, 9901, '2026-12-17' ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
	check( 'no "too soon" line (another box was offered)', false === strpos( $t['notices'], 'too soon' ), $t['notices'] );
	place( 9903, $t );
	pay( 9903 );
	$b = box_of( 9903 );
	check( 'after paying: in one box with #9901, not with #9902', $b > 0 && $b === box_of( 9901 ) && 0 === box_of( 9902 ), json_encode( [ $b, box_of( 9901 ), box_of( 9902 ) ] ) );

	echo "\nNot logged in, holding the e-mail of a customer whose box ships too soon\n";
	list( $t0, $box, $c, $base ) = box_case( '2026-12-06 00:00' ); // just to make the box
	at( '2026-12-09 00:30' );
	$t = told( 0, 'c' . $c . '@example.test', home( $c ) );
	check( 'nothing shown: no card, no line, no order named, ordinary shipping', closed( $t ) && '[]' === $t['notices'], json_encode( [ $t['host'], $t['cost'], $t['notices'] ] ) );

	echo "\nA paid invoice (Batch counts it as fish; its product ships in no overnight class)\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-09 00:30', '' );
	$GLOBALS['fh_batch_fish'] = true;
	$t = told( $c, 'c' . $c . '@example.test', home( $c ), '' );
	check( 'too soon for an invoice: ordinary shipping, the plain line', closed( $t ) && false !== strpos( $t['notices'], the_line( $base + 2 ) ), json_encode( [ $t['host'], $t['cost'], $t['notices'] ] ) );
	$inv = place( $base + 3, $t, '', [ 'batch_fish' => true ] );
	pay( $base + 3 );
	check( 'the paid invoice is not put in the box', 0 === box_of( $base + 3 ) && 1 === count( notes_with( $inv, 'ships too soon' ) ) );
	$GLOBALS['fh_batch_fish'] = null;
	list( $t, $box, $c, $base ) = box_case( '2026-12-06 09:00', '' );
	$GLOBALS['fh_batch_fish'] = true;
	$t = told( $c, 'c' . $c . '@example.test', home( $c ), '' );
	check( 'an invoice with notice joins as today', joins( $t, $base + 2, '2026-12-10' ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
	place( $base + 3, $t, '', [ 'batch_fish' => true ] );
	pay( $base + 3 );
	check( '… and is in the box after payment', $box === box_of( $base + 3 ) );
	$GLOBALS['fh_batch_fish'] = null;

	echo "\nDry goods only (no live fish): joins until the ship day starts\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 23:59', '' );
	check( '23:59 the day before S: joins, $0.00, the box\'s day on the card', $base + 2 === $t['host'] && 0.0 === $t['cost'] && 'Thursday, December 10, 2026' === $t['card_day'], json_encode( [ $t['host'], $t['cost'], $t['card_day'] ] ) );
	$dry = place( $base + 3, [ 'day' => '' ] + $t );
	pay( $base + 3 );
	check( '… and is in the box after payment', $box === box_of( $base + 3 ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-09 00:00', '' );
	check( '00:00 on S: the box has closed to every order: ordinary shipping, the plain line', 0 === $t['host'] && 59.99 === $t['cost'] && '' === $t['card'] && false !== strpos( $t['notices'], the_line( $base + 2 ) ), json_encode( [ $t['host'], $t['cost'], $t['notices'] ] ) );
	place( $base + 3, [ 'day' => '' ] + $t );
	pay( $base + 3 );
	check( '… and is not put in it after payment', 0 === box_of( $base + 3 ) );

	echo "\nA box that ships in three days still takes a fish order (unchanged)\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-06 12:00' );
	check( 'joins', joins( $t, $base + 2, '2026-12-10' ) );

	echo "\nThe pay page asks the same: the day of the customer's open box is taken only while the box is open to it\n";
	list( $t, $box, $c, $base ) = box_case( '2026-12-09 00:30' );
	$unpaid = fh_order( $base + 5, 'ship', [ 'customer' => $c, 'address' => home( $c ), 'status' => 'pending', 'meta' => [ '_fishotel_shipping_date' => '2026-11-24' ] ] );
	check( 'Wed Dec 9 00:30: no day from the box (it ships today)', '' === FisHotel_Fulfillment::day_for_next_order( $unpaid ), FisHotel_Fulfillment::day_for_next_order( $unpaid ) );
	at( '2026-12-08 23:59' );
	check( 'Tue Dec 8 23:59: the box\'s day, December 10', '2026-12-10' === FisHotel_Fulfillment::day_for_next_order( $unpaid ), FisHotel_Fulfillment::day_for_next_order( $unpaid ) );

	echo "\nA stricter notice set through the two numbers (24 hours before 09:00 on the ship day)\n";
	$GLOBALS['fh_from']  = '09:00';
	$GLOBALS['fh_hours'] = 24;
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 08:59' );
	check( 'Tue Dec 8 08:59: joins', joins( $t, $base + 2, '2026-12-10' ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 09:01' );
	check( 'Tue Dec 8 09:01: does not', closed( $t ) );
	list( $t, $box, $c, $base ) = box_case( '2026-12-08 09:01' );
	$note_new = place( $base + 3, $t, '2026-12-15' );
	pay( $base + 3 );
	check( '… and the staff note then gives the notice in hours', false !== strpos( implode( ' ', $note_new->notes ), '24 hours of notice' ), json_encode( $note_new->notes ) );
	$GLOBALS['fh_from']  = '00:00';
	$GLOBALS['fh_hours'] = 0;

	echo "\nStaff still combine by hand: the scan and Force combine are not asked about the clock\n";
	$src = (string) file_get_contents( dirname( __DIR__ ) . '/inc/order-fulfillment/class-fishotel-fulfillment.php' );
	foreach ( [ 'handle_force_combine', 'handle_combine_selected', 'scan_combinable_groups', 'create_fulfillment', 'add_source' ] as $fn ) {
		$at   = strpos( $src, 'function ' . $fn . '(' );
		$next = false === $at ? false : strpos( $src, "\n\t}\n", $at );
		$body = ( false === $at || false === $next ) ? '' : substr( $src, $at, $next - $at );
		check( $fn . '() (staff, or the step after the decision) never asks the clock', '' !== $body && false === strpos( $body, 'takes_new_order' ) && false === strpos( $body, 'holds_fish' ) && false === strpos( $body, 'delivery_day_open_to' ) );
	}

	echo "\nOn Batch Manager's real rule, run in its own process\n";
	$batch_dir = (string) getenv( 'FISHOTEL_BATCH_DIR' );
	if ( '' !== $batch_dir && is_file( $batch_dir . '/includes/class-delivery-rules.php' ) ) {
		$out = [];
		$rc  = 1;
		exec( 'FH_TEST_REAL_BATCH=' . escapeshellarg( $batch_dir ) . ' ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' 2>&1', $out, $rc );
		check( 'the same answers on the real rule, in the shop\'s time zone', 0 === $rc, implode( ' | ', $out ) );
	} else {
		echo "  (not run: set FISHOTEL_BATCH_DIR to a Batch Manager 10.41 folder to run it)\n";
	}

	echo "\nWithout the Batch rule (an older Batch Manager), run in its own process\n";
	$out = [];
	$rc  = 1;
	exec( 'FH_TEST_NO_BATCH=1 ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' 2>&1', $out, $rc );
	check( 'only the start of the ship day closes a box', 0 === $rc, implode( ' | ', $out ) );
	finish();
}

/* ---- Without Batch Manager's rule ---------------------------------- */
echo "Without the Batch rule\n";
list( $t, $box, $c, $base ) = box_case( '2026-12-08 12:00' );
check( '12:00 the day before S: still joins (no notice without Batch Manager 10.41)', joins( $t, $base + 2, '2026-12-10' ), json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
list( $t, $box, $c, $base ) = box_case( '2026-12-09 12:00' );
check( '12:00 on S: does not join', closed( $t ) && false !== strpos( $t['notices'], the_line( $base + 2 ) ), json_encode( [ $t['host'], $t['cost'], $t['notices'] ] ) );
place( $base + 3, $t, '2026-12-15' );
pay( $base + 3 );
check( '… and is not combined after payment', 0 === box_of( $base + 3 ) );
finish();
