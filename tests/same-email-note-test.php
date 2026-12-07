<?php
/**
 * The staff-only note on a paid order whose e-mail address is also on
 * another customer's open order. Runs the theme's real files on the
 * stand-in checkout of tests/lib/checkout-stubs.php. No WordPress, no
 * database.
 *
 *   php tests/same-email-note-test.php
 *
 * Such an order is never put in a box with the other order by itself.
 * Staff get one note that only they can read: which open order, whether
 * the address is the same, and how to combine by hand. This test holds
 * when the note is written, when it is not, and what it says.
 *
 * Every order, customer, address, day and price here is invented.
 *
 * @package FisHotel
 */

require __DIR__ . '/lib/checkout-stubs.php';

function note_of( WC_Order $order ) { return implode( ' || ', array_map( 'strval', $order->notes ) ); }
function flag_of( WC_Order $order ) {
	return [ (string) $order->get_meta( '_fishotel_combine_skipped_reason' ), (int) $order->get_meta( '_fishotel_combine_skipped_with_order_id' ) ];
}
/** An order placed and paid without logging in. */
function guest_paid( $id, $email, array $address, array $more = [] ) {
	$order = fh_order( $id, 'ship', $more + [ 'customer' => 0, 'email' => $email, 'address' => $address ] );
	FisHotel_Fulfillment::maybe_auto_create( $id );
	return $order;
}

echo "Paid without logging in; an open order with that e-mail goes to another address\n";
fh_order( 5101, 'ship', [ 'customer' => 0, 'email' => 'a@example.test', 'address' => home( 51 ) ] );
$paid = guest_paid( 5102, 'a@example.test', home( 510 ) );
check( 'one staff-only note names the open order and says the address is different', 1 === count( $paid->notes ) && false !== strpos( note_of( $paid ), '#5101' ) && false !== strpos( note_of( $paid ), 'different shipping address' ) && [] === $paid->customer_notes, note_of( $paid ) );
check( 'the order screen also gets the yellow box, pointing at that order', [ 'shipping_address_mismatch', 5101 ] === flag_of( $paid ), json_encode( flag_of( $paid ) ) );

echo "\nPaid without logging in; the same address\n";
fh_order( 5111, 'ship', [ 'customer' => 0, 'email' => 'b@example.test', 'address' => home( 52 ) ] );
$paid = guest_paid( 5112, 'b@example.test', home( 52 ) );
check( 'the note says the address is the same; no yellow box (nothing was skipped for an address)', false !== strpos( note_of( $paid ), 'the same shipping address' ) && [ '', 0 ] === flag_of( $paid ), note_of( $paid ) );
check( 'the note says the order keeps its own address, day and shipping charge', false !== strpos( note_of( $paid ), 'keeps its own address, delivery day and shipping charge' ), note_of( $paid ) );

echo "\nThe other order's box has already left\n";
$left = fh_order( 5121, 'ship', [ 'customer' => 0, 'email' => 'c@example.test', 'address' => home( 53 ) ] );
FST_Shipment::$rows[5121] = [ (object) [ 'line_item_ids' => json_encode( array_keys( $left->get_items() ) ) ] ];
$paid = guest_paid( 5122, 'c@example.test', home( 53 ) );
check( 'no note: there is nothing left to combine with', [] === $paid->notes, note_of( $paid ) );
FST_Shipment::$rows = [];

echo "\nThe other order is a local pickup\n";
fh_order( 5131, 'pickup', [ 'customer' => 0, 'email' => 'd@example.test', 'address' => home( 54 ) ] );
$paid = guest_paid( 5132, 'd@example.test', home( 54 ) );
check( 'no note: a pickup is never combined', [] === $paid->notes, note_of( $paid ) );

echo "\nThe open order holds only a billing address, and the new order ships to that street\n";
fh_order( 5141, 'ship', [ 'customer' => 0, 'email' => 'e@example.test', 'address' => [], 'billing' => home( 55 ) ] );
$paid = guest_paid( 5142, 'e@example.test', home( 55 ) );
check( 'the note says the address is the same', false !== strpos( note_of( $paid ), 'Open order #5141 has the same e-mail address and the same shipping address' ), note_of( $paid ) );
check( 'no yellow "address mismatch" box', [ '', 0 ] === flag_of( $paid ), json_encode( flag_of( $paid ) ) );
fh_order( 5143, 'ship', [ 'customer' => 0, 'email' => 'e2@example.test', 'address' => [], 'billing' => home( 56 ) ] );
$paid = guest_paid( 5144, 'e2@example.test', home( 560 ) );
check( 'a billing-only open order at another street is still "different"', false !== strpos( note_of( $paid ), 'different shipping address' ), note_of( $paid ) );

echo "\nA new account pays an order; an open order placed without an account has the same e-mail\n";
fh_order( 5151, 'ship', [ 'customer' => 0, 'email' => 'f@example.test', 'address' => home( 57 ) ] );
$mine = fh_order( 5152, 'ship', [ 'customer' => 157, 'email' => 'f@example.test', 'address' => home( 57 ) ] );
$made = boxes_made();
FisHotel_Fulfillment::maybe_auto_create( 5152 );
check( 'the two are not put in one box', 0 === box_of( 5152 ) && 0 === box_of( 5151 ) && $made === boxes_made() );
check( 'staff get one note that names the open order', 1 === count( $mine->notes ) && false !== strpos( note_of( $mine ), '#5151' ), note_of( $mine ) );
check( 'the note says why: that order does not belong to this customer\'s account', false !== strpos( note_of( $mine ), 'does not belong to this customer\'s account' ) && false === strpos( note_of( $mine ), 'this order was placed without logging in' ), note_of( $mine ) );
check( 'the note says how to combine by hand', false !== strpos( note_of( $mine ), 'Combine Orders' ), note_of( $mine ) );
check( 'the note is for staff only', [] === $mine->customer_notes );
check( 'the open order is not touched', [] === wc_get_order( 5151 )->notes );
FisHotel_Fulfillment::maybe_auto_create( 5152 );
check( 'the note is written once', 1 === count( $mine->notes ) );

echo "\nAn account with its own open order (as before)\n";
fh_order( 5161, 'ship', [ 'customer' => 158, 'email' => 'g@example.test', 'address' => home( 58 ) ] );
$mine = fh_order( 5162, 'ship', [ 'customer' => 158, 'email' => 'g@example.test', 'address' => home( 58 ) ] );
FisHotel_Fulfillment::maybe_auto_create( 5162 );
check( 'the two share a box and no "same e-mail" note is written about the account\'s own order', box_of( 5162 ) > 0 && box_of( 5162 ) === box_of( 5161 ) && false === strpos( note_of( $mine ), 'e-mail' ), note_of( $mine ) );

echo "\nAn account's order to another address than the account's own open order\n";
fh_order( 5181, 'ship', [ 'customer' => 160, 'email' => 'i@example.test', 'address' => home( 60 ) ] );
$mine = fh_order( 5182, 'ship', [ 'customer' => 160, 'email' => 'i@example.test', 'address' => home( 600 ) ] );
FisHotel_Fulfillment::maybe_auto_create( 5182 );
check( 'it gets the "shipping address differs" note it always got', false !== strpos( note_of( $mine ), 'Auto-combine skipped: shipping address differs from order #5181' ), note_of( $mine ) );
check( 'and no "same e-mail" note: the other order is the account\'s own', 1 === count( $mine->notes ) && false === strpos( note_of( $mine ), 'e-mail address alone' ), note_of( $mine ) );

echo "\nPaid without logging in, but the checkout had given it the open order's address and \$0.00 shipping (placed before this version)\n";
fh_order( 5171, 'ship', [ 'customer' => 0, 'email' => 'h@example.test', 'address' => home( 59 ) ] );
$old = fh_order( 5172, 'ship', [ 'customer' => 0, 'email' => 'h@example.test', 'address' => home( 59 ), 'meta' => [ '_fishotel_shipping_date' => '2026-12-08', '_fishotel_piggyback_of' => 5171 ] ] );
$old->d['shipping'] = 0;
FisHotel_Fulfillment::maybe_auto_create( 5172 );
check( 'it is left on its own', 0 === box_of( 5172 ) );
check( 'the note does not claim a shipping charge it never had', false === strpos( note_of( $old ), 'keeps its own address, delivery day and shipping charge' ), note_of( $old ) );
check( 'the note says no shipping was charged and whose address it carries, and to check both', false !== strpos( note_of( $old ), 'charged no shipping' ) && false !== strpos( note_of( $old ), 'address of open order #5171' ) && false !== strpos( note_of( $old ), 'Check both' ), note_of( $old ) );
check( 'one note only', 1 === count( $old->notes ), note_of( $old ) );

finish();
