<?php
/**
 * A logged-in customer pays an invoice while their combined box is open:
 * the invoice's order joins that box, with its fish lines, and what the
 * checkout told the customer before paying is what is then saved.
 * Runs the theme's real files on the stand-in checkout of
 * tests/lib/checkout-stubs.php. No WordPress, no database.
 *
 *   php tests/invoice-box-join-test.php
 *
 * An invoice is a hidden product the customer adds to the cart and checks
 * out. Its order carries one line per fish (lines with no product of their
 * own, flagged with hidden item meta the pick list reads).
 *
 * Every order, customer, address, day, fish and price here is invented.
 * "Today" is Tuesday, December 1, 2026.
 *
 * @package FisHotel
 */

require __DIR__ . '/lib/checkout-stubs.php';

// The invoice module: only its list of hidden line flags is used here.
if ( ! class_exists( 'WC_Order_Item' ) ) {
	class WC_Order_Item {}
}
function wc_get_product( $id ) { return 880 === (int) $id ? new WC_Product( '' ) : false; }
require_once dirname( __DIR__ ) . '/inc/invoice-lines.php';

/** The lines of a paid invoice's order, as the theme itemises them: one per fish. */
function invoice_lines( $order_id ) {
	$lines = [];
	foreach ( [ [ 'Sample Royal Gramma', 2 ], [ 'Mock Yellow Goby', 1 ] ] as $i => $fish ) {
		$line_id           = $order_id * 10 + $i + 1;
		$lines[ $line_id ] = new WC_Order_Item_Product( [
			'id'   => $line_id,
			'name' => $fish[0],
			'qty'  => $fish[1],
			'meta' => [ '_fh_invoice_fish' => '1', '_fh_invoice_product_id' => 880, '_fh_invoice_title' => 'Invoice for Sam Example' ],
		] );
	}
	return $lines;
}
function box_line_names( $box_id, $source_id ) {
	$names = [];
	foreach ( wc_get_order( $box_id )->get_items() as $line ) {
		if ( (int) $line->get_meta( '_fishotel_source_order' ) === (int) $source_id ) {
			$names[] = $line->get_name() . ' x' . $line->get_quantity() . ( '1' === (string) $line->get_meta( '_fh_invoice_fish' ) && 880 === (int) $line->get_meta( '_fh_invoice_product_id' ) ? ' [invoice fish]' : '' );
		}
	}
	return $names;
}

/* ---- 1. An invoice paid while a box is open --------------------------- */

echo "Logged in, two orders already in one box that has not shipped, an invoice in the cart\n";
$box = open_box( 8001, 8002, 81, home( 81 ) );
$made = boxes_made();
$t    = told( 81, 'c81@example.test', home( 81 ), '' ); // an invoice ships in the invoice product's class
check( 'the checkout names the newest open order', 8002 === $t['host'] && false !== strpos( $t['card'], 'existing order #8002' ), json_encode( $t['host'] ) );
check( 'shipping is $0, "Piggybacking on order #8002"', 0.0 === $t['cost'] && false !== strpos( $t['label'], 'Piggybacking on order #8002' ), $t['label'] );
check( 'the card shows the box\'s day, and that day is handed to the order form', 'Tuesday, December 8, 2026' === $t['card_day'] && '2026-12-08' === $t['day'], $t['card_day'] . ' / ' . $t['day'] );
$invoice = place( 8003, $t, '', [ 'items' => invoice_lines( 8003 ) ] );
check( 'saved as told: $0 shipping, marked as riding with #8002, day December 8', 0.0 === (float) $invoice->get_shipping_total() && 8002 === (int) $invoice->get_meta( '_fishotel_piggyback_of' ) && '2026-12-08' === $invoice->get_meta( '_fishotel_shipping_date' ) );
pay( 8003 );
check( 'after paying: the invoice\'s order is in the SAME box', $box === box_of( 8003 ), 'box of #8003: ' . box_of( 8003 ) . ', the box: ' . $box );
check( 'the box lists all three orders and no second box was made', [ 8001, 8002, 8003 ] === box_orders( $box ) && $made === boxes_made(), json_encode( box_orders( $box ) ) . ' boxes: ' . boxes_made() );
check( 'the box holds the invoice\'s fish lines, still flagged as invoice fish for the pick list', [ 'Sample Royal Gramma x2 [invoice fish]', 'Mock Yellow Goby x1 [invoice fish]' ] === box_line_names( $box, 8003 ), json_encode( box_line_names( $box, 8003 ) ) );
check( 'card day = e-mailed day = the day the box keeps', '2026-12-08' === box_day( $box ) && '2026-12-08' === emailed_day( 8003 ) && '2026-12-08' === fishotel_get_effective_delivery_date( $invoice ), box_day( $box ) . ' / ' . emailed_day( 8003 ) . ' / ' . fishotel_get_effective_delivery_date( $invoice ) );
check( 'the customer paid shipping once: nothing for staff to refund', [] === FisHotel_Fulfillment::duplicate_shipping_sources( wc_get_order( $box ) ) );
pay( 8003 );
check( 'the payment reported a second time changes nothing', [ 8001, 8002, 8003 ] === box_orders( $box ) && 2 === count( box_line_names( $box, 8003 ) ) );

echo "\nA second invoice, then a shop order: everything in the one box\n";
$t = told( 81, 'c81@example.test', home( 81 ), '' );
check( 'the checkout names the invoice\'s order, the newest one', 8003 === $t['host'] && 0.0 === $t['cost'] && '2026-12-08' === $t['day'], json_encode( [ $t['host'], $t['cost'], $t['day'] ] ) );
place( 8004, $t, '', [ 'items' => invoice_lines( 8004 ) ] );
pay( 8004 );
$t = told( 81, 'c81@example.test', home( 81 ) );
place( 8005, $t );
pay( 8005 );
check( 'five orders, one box', [ 8001, 8002, 8003, 8004, 8005 ] === box_orders( $box ) && $made === boxes_made(), json_encode( box_orders( $box ) ) );

/* ---- 2. An invoice paid while one order is open (as before) ------------ */

echo "\nLogged in, one open order, an invoice in the cart (as before)\n";
fh_order( 8011, 'ship', [ 'customer' => 82, 'email' => 'c82@example.test', 'address' => home( 82 ) ] );
$t = told( 82, 'c82@example.test', home( 82 ), '' );
check( 'told: ships with #8011, $0 shipping, December 8', 8011 === $t['host'] && 0.0 === $t['cost'] && '2026-12-08' === $t['day'] );
place( 8012, $t, '', [ 'items' => invoice_lines( 8012 ) ] );
pay( 8012 );
$box82 = box_of( 8012 );
check( 'after paying: one box with the open order, on the day the customer was shown', $box82 > 0 && [ 8011, 8012 ] === box_orders( $box82 ) && '2026-12-08' === box_day( $box82 ) );

/* ---- 3. The box takes no more orders ---------------------------------- */

echo "\nAn invoice in the cart, and the customer's box has shipped\n";
$box83 = open_box( 8021, 8022, 83, home( 83 ) );
wc_get_order( $box83 )->set_status( 'shipped' );
$t = told( 83, 'c83@example.test', home( 83 ), '' );
check( 'the checkout does not say the invoice combines: no card, no notice, no order named', '' === $t['card'] && '[]' === $t['notices'] && 0 === $t['host'], wp_strip_all_tags( $t['card'] ) . $t['notices'] );
check( 'shipping at its price, the label unchanged, no day handed over', 59.99 === $t['cost'] && 'UPS Overnight' === $t['label'] && '' === $t['day'], $t['label'] . ' ' . $t['cost'] . ' ' . $t['day'] );
$new = place( 8023, $t, '2026-12-10', [ 'items' => invoice_lines( 8023 ) ] );
$made = boxes_made();
pay( 8023 );
check( 'after paying: it joined nothing, no box was made, it keeps its own day and shipping charge', 0 === box_of( 8023 ) && [ 8021, 8022 ] === box_orders( $box83 ) && $made === boxes_made() && '2026-12-10' === $new->get_meta( '_fishotel_shipping_date' ) && 59.99 === (float) $new->get_shipping_total() );

/* ---- 4. Not logged in ------------------------------------------------- */

echo "\nAn invoice paid by a visitor who is not logged in, with the e-mail of a customer whose box is open\n";
$box84 = open_box( 8031, 8032, 84, home( 84 ) );
$t     = told( 0, 'c84@example.test', home( 84 ), '' );
check( 'told nothing: no card, no notice, no order named, shipping at its price, no day', '' === $t['card'] && '[]' === $t['notices'] && 0 === $t['host'] && 59.99 === $t['cost'] && 'UPS Overnight' === $t['label'] && '' === $t['day'], json_encode( [ $t['host'], $t['cost'], $t['label'], $t['notices'], $t['day'] ] ) );
$guest = place( 8033, $t, '2026-12-10', [ 'items' => invoice_lines( 8033 ) ] );
pay( 8033 );
check( 'after paying: it joined nothing and the box is untouched', 0 === box_of( 8033 ) && [ 8031, 8032 ] === box_orders( $box84 ) && [] === box_line_names( $box84, 8033 ) );
check( 'one staff-only note on the invoice\'s order, as before', 1 === count( $guest->notes ) && [] === $guest->customer_notes && false !== strpos( (string) $guest->notes[0], 'without logging in' ), json_encode( $guest->notes ) );

finish();
