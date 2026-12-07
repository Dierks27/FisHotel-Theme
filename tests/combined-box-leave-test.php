<?php
/**
 * An order leaves a combined box — and what the box then says about its
 * shipping charge. Runs the theme's real files on the stand-in checkout
 * of tests/lib/checkout-stubs.php. No WordPress, no database.
 *
 *   php tests/combined-box-leave-test.php
 *
 *   - a cancelled order is taken out of its open box: its items leave the
 *     box's list, so they are not packed and get no tracking number;
 *   - the shipping charge of a cancelled or refunded order is not the
 *     box's shipping charge, and staff are told when nobody has paid
 *     shipping on a box any more;
 *   - an order that is On hold and not paid yet is pointed out on the box.
 *
 * Every order, customer, address, day and price here is invented.
 *
 * @package FisHotel
 */

require __DIR__ . '/lib/checkout-stubs.php';

function has_note( WC_Order $order, $needle ) {
	foreach ( $order->notes as $note ) {
		if ( false !== strpos( (string) $note, $needle ) ) {
			return true;
		}
	}
	return false;
}
/** The order ids the lines on a box's list came from. */
function line_owners( $box_id ) {
	$ids = [];
	foreach ( wc_get_order( $box_id )->get_items() as $item ) {
		$ids[] = (int) $item->get_meta( '_fishotel_source_order' );
	}
	sort( $ids );
	return $ids;
}
/** Staff set an order to Cancelled on its own screen. */
function cancel( $id ) {
	$order = wc_get_order( $id );
	$order->set_status( 'cancelled' );
	if ( method_exists( 'FisHotel_Fulfillment', 'source_cancelled' ) ) {
		FisHotel_Fulfillment::source_cancelled( $id, $order );
	}
	return $order;
}
function refunded( $id ) {
	if ( method_exists( 'FisHotel_Fulfillment', 'note_box_shipping_after_refund' ) ) {
		FisHotel_Fulfillment::note_box_shipping_after_refund( $id, 0 );
	}
}

/* ---- 1. A cancelled order leaves its open box --------------------------- */

echo "An order in an open box is cancelled (it rode for \$0.00)\n";
$box   = open_box( 8301, 8302, 87, home( 87 ) );
$gone  = cancel( 8302 );
$b     = wc_get_order( $box );
check( 'the box no longer lists it', [ 8301 ] === box_orders( $box ), json_encode( box_orders( $box ) ) );
check( 'its items are off the box\'s list', [ 8301 ] === line_owners( $box ), json_encode( line_owners( $box ) ) );
check( 'the order is no longer marked as being in the box', 0 === box_of( 8302 ) );
check( 'the order says so, for staff only', has_note( $gone, 'Taken out of combined box #FF-' . $box ) && [] === $gone->customer_notes, json_encode( $gone->notes ) );
check( 'the box says so and what it means', has_note( $b, 'Order #8302 was cancelled' ) && has_note( $b, 'taken out of this box' ), json_encode( $b->notes ) );
check( 'the box is still open and still paid for: no shipping warning', $b->has_status( 'fulfillment' ) && ! has_note( $b, 'No shipping is paid' ) );
check( 'the other order is untouched', $box === box_of( 8301 ) );
check( 'the theme listens for an order turning Cancelled', false !== strpos( (string) file_get_contents( dirname( __DIR__ ) . '/inc/order-fulfillment/class-fishotel-fulfillment.php' ), "add_action( 'woocommerce_order_status_cancelled', [ __CLASS__, 'source_cancelled' ]" ) );

$src = (string) file_get_contents( dirname( __DIR__ ) . '/inc/order-fulfillment/class-fishotel-fulfillment.php' );
preg_match_all( '/__\(\s*\'([^\']*releas[^\']*)\'|esc_html_e\(\s*\'([^\']*releas[^\']*)\'/i', $src, $m );
check( 'no words on the box screens or in a box note say "release" / "released"', [] === array_filter( array_merge( $m[1], $m[2] ) ), json_encode( array_filter( array_merge( $m[1], $m[2] ) ) ) );

echo "\nThe order that paid the box's shipping is cancelled\n";
$box = open_box( 8311, 8312, 88, home( 88 ) );
cancel( 8311 );
$b = wc_get_order( $box );
check( 'it leaves the box', [ 8312 ] === box_orders( $box ) && [ 8312 ] === line_owners( $box ) );
check( 'the box warns: nobody has paid shipping on it now, and what to do', has_note( $b, 'No shipping is paid on this box now' ) && has_note( $b, '#8311' ) && has_note( $b, 'What to do' ), json_encode( $b->notes ) );
check( 'the words "release" and "released" are not used', false === stripos( json_encode( $b->notes ), 'releas' ) );

echo "\nPart of the cancelled order was already packed\n";
$box = open_box( 8321, 8322, 89, home( 89 ) );
foreach ( wc_get_order( $box )->get_items() as $item ) {
	if ( 8322 === (int) $item->get_meta( '_fishotel_source_order' ) ) {
		$item->add_meta_data( '_fishotel_line_status', 'shipped' );
	}
}
cancel( 8322 );
$b = wc_get_order( $box );
check( 'nothing is taken off the list by itself', [ 8321, 8322 ] === box_orders( $box ) && [ 8321, 8322 ] === line_owners( $box ) );
check( 'the box tells staff to look', has_note( $b, 'Order #8322 was cancelled' ) && has_note( $b, 'already' ) && has_note( $b, 'What to do' ), json_encode( $b->notes ) );

echo "\nPart of the cancelled order was refunded earlier (the box holds that refund)\n";
$box = open_box( 8325, 8326, 189, home( 189 ) );
/** A refund the theme mirrored onto the box for a refund on one of its orders. */
class FH_Mirrored_Refund extends WC_Order_Refund {
	private $of;
	public function __construct( $of ) { parent::__construct( 0 ); $this->of = $of; }
	public function get_meta( $key ) { return '_fishotel_mirror_source_order_id' === $key ? $this->of : ''; }
}
wc_get_order( $box )->d['refunds'] = [ new FH_Mirrored_Refund( 8326 ) ];
cancel( 8326 );
$b = wc_get_order( $box );
check( 'nothing is taken off the list by itself (the box\'s refund records stay whole)', [ 8325, 8326 ] === box_orders( $box ) && [ 8325, 8326 ] === line_owners( $box ) );
check( 'the box tells staff to look', has_note( $b, 'Order #8326 was cancelled' ) && has_note( $b, 'What to do' ), json_encode( $b->notes ) );
cancel( 8325 );
check( 'an order of that box with no refund on it still leaves', [ 8326 ] === box_orders( $box ), json_encode( box_orders( $box ) ) );

echo "\nThe box has already shipped\n";
$box = open_box( 8331, 8332, 90, home( 90 ) );
wc_get_order( $box )->set_status( 'shipped' );
$notes = count( wc_get_order( $box )->notes );
cancel( 8332 );
check( 'a box that has left is not changed', [ 8331, 8332 ] === box_orders( $box ) && $notes === count( wc_get_order( $box )->notes ) && $box === box_of( 8332 ) );

echo "\nEvery order in the box is cancelled\n";
$box = open_box( 8341, 8342, 91, home( 91 ) );
cancel( 8341 );
cancel( 8342 );
$b = wc_get_order( $box );
check( 'the empty box is closed as Cancelled and says why', [] === box_orders( $box ) && $b->has_status( 'cancelled' ) && has_note( $b, 'Every order in this box was cancelled' ), $b->get_status() . ' ' . json_encode( $b->notes ) );

/* ---- 2. Whose shipping charge is the box's ------------------------------ */

echo "\nTwo orders in a box each paid shipping; one of them is Cancelled (a box from before this version)\n";
$box = open_box( 8351, 8352, 92, home( 92 ) );
wc_get_order( 8352 )->d['shipping'] = 59.99;
check( 'with both alive, one of the two charges is listed to refund (as before)', 1 === count( FisHotel_Fulfillment::duplicate_shipping_sources( wc_get_order( $box ) ) ) );
wc_get_order( 8351 )->set_status( 'cancelled' ); // no hook: the order was cancelled before the update
check( 'the live order\'s charge is the box\'s charge: nothing is listed to refund', [] === FisHotel_Fulfillment::duplicate_shipping_sources( wc_get_order( $box ) ) );
wc_get_order( 8351 )->set_status( 'refunded' );
check( 'the same when that order is Refunded', [] === FisHotel_Fulfillment::duplicate_shipping_sources( wc_get_order( $box ) ) );

echo "\nThe order that paid the box's shipping is refunded in full\n";
$box   = open_box( 8361, 8362, 93, home( 93 ) );
$payer = wc_get_order( 8361 );
$payer->set_status( 'refunded' );
$payer->d['refunds'] = [ new WC_Order_Refund( 59.99 ) ];
refunded( 8361 );
$b = wc_get_order( $box );
check( 'the box warns: nobody has paid shipping on it now, and what to do', has_note( $b, 'No shipping is paid on this box now' ) && has_note( $b, '#8361' ) && has_note( $b, 'What to do' ), json_encode( $b->notes ) );
$n = count( $b->notes );
refunded( 8361 );
check( 'the warning is written once', $n === count( $b->notes ) );

echo "\nOnly a fish is refunded on the order that paid the shipping\n";
$box   = open_box( 8371, 8372, 94, home( 94 ) );
$payer = wc_get_order( 8371 );
$payer->d['refunds'] = [ new WC_Order_Refund( 0 ) ];
refunded( 8371 );
check( 'the shipping is still paid: no warning', ! has_note( wc_get_order( $box ), 'No shipping is paid' ) );

echo "\nAn order whose shipping was never charged is refunded (it rode for \$0.00)\n";
$box = open_box( 8381, 8382, 95, home( 95 ) );
wc_get_order( 8382 )->set_status( 'refunded' );
refunded( 8382 );
check( 'the box\'s shipping is still paid by the other order: no warning', ! has_note( wc_get_order( $box ), 'No shipping is paid' ) );

echo "\nNo order in the box was ever charged shipping (free shipping); one of them is refunded\n";
$box = open_box( 8391, 8392, 99, home( 99 ) );
wc_get_order( 8391 )->d['shipping'] = 0;
wc_get_order( 8392 )->set_status( 'refunded' );
refunded( 8392 );
check( 'nothing changed about the box\'s shipping: no warning', ! has_note( wc_get_order( $box ), 'No shipping is paid' ), json_encode( wc_get_order( $box )->notes ) );

/* ---- 3. An order that is not paid yet ----------------------------------- */

echo "\nThe open order is On hold and not paid yet (a check on its way); the next order is paid\n";
fh_order( 8401, 'ship', [ 'customer' => 96, 'address' => home( 96 ), 'status' => 'on-hold', 'paid' => null ] );
$t = told( 96, 'c96@example.test', home( 96 ) );
place( 8402, $t );
pay( 8402 );
$box = box_of( 8402 );
check( 'the two share a box (as before)', $box > 0 && [ 8401, 8402 ] === box_orders( $box ) );
$b = wc_get_order( $box );
check( 'the box points the unpaid order out and says what to do', has_note( $b, 'Order #8401 is On hold and not paid yet' ) && has_note( $b, 'What to do' ), json_encode( $b->notes ) );
check( 'the paid order is not pointed out', ! has_note( $b, 'Order #8402 is On hold' ) );

echo "\nThe open order is On hold but paid (held for weather)\n";
fh_order( 8411, 'ship', [ 'customer' => 97, 'address' => home( 97 ), 'status' => 'on-hold', 'paid' => '2026-11-30' ] );
$t = told( 97, 'c97@example.test', home( 97 ) );
place( 8412, $t );
pay( 8412 );
check( 'nothing is pointed out', box_of( 8412 ) > 0 && ! has_note( wc_get_order( box_of( 8412 ) ), 'not paid yet' ) );

echo "\nAn unpaid On hold order joins a box that already exists\n";
$box = open_box( 8421, 8422, 98, home( 98 ) );
fh_order( 8423, 'ship', [ 'customer' => 98, 'address' => home( 98 ), 'status' => 'on-hold', 'paid' => null ] );
$t = told( 98, 'c98@example.test', home( 98 ) );
place( 8424, $t );
pay( 8424 );
check( 'it is pointed out on that box too', [ 8421, 8422, 8423, 8424 ] === box_orders( $box ) && has_note( wc_get_order( $box ), 'Order #8423 is On hold and not paid yet' ), json_encode( wc_get_order( $box )->notes ) );

finish();
