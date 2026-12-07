<?php
/**
 * A logged-in customer's next order joins their open combined box — and
 * what the checkout tells them before paying is what is then saved.
 * Runs the theme's real files on the stand-in checkout of
 * tests/lib/checkout-stubs.php. No WordPress, no database.
 *
 *   php tests/combined-box-join-test.php
 *
 * The promise the checkout makes to a logged-in customer with an open
 * order: "ships with your open order #…", no shipping charge, the same
 * delivery day. This test walks that promise through to the paid order:
 *
 *   - the second, the third and the fourth order all end in ONE box;
 *   - the day on the card, the day in the confirmation e-mail and the day
 *     the box keeps are the same day;
 *   - a box that has shipped, was closed, or has every line packed takes no
 *     new order — and then the checkout does not say it combines and
 *     charges shipping as usual;
 *   - a local pickup never joins; an order on hold joins when it is paid;
 *   - a day that has passed is never handed to the customer as their day,
 *     and never kept by a box when a real day was chosen;
 *   - the switches that turn combining off still turn it off;
 *   - a visitor who is not logged in is told nothing and joins nothing.
 *
 * Every order, customer, address, day and price here is invented.
 * "Today" is Tuesday, December 1, 2026.
 *
 * @package FisHotel
 */

// The whole-checkout switch is a constant: the test runs itself a second time with it set.
if ( getenv( 'FH_TEST_LOCK_OFF' ) ) {
	define( 'FISHOTEL_REORDER_CHECKOUT_LOCK_OFF', true );
}

require __DIR__ . '/lib/checkout-stubs.php';

function has_note( WC_Order $order, $needle ) {
	foreach ( $order->notes as $note ) {
		if ( false !== strpos( (string) $note, $needle ) ) {
			return true;
		}
	}
	return false;
}

if ( getenv( 'FH_TEST_LOCK_OFF' ) ) {
	echo "The whole re-order lock switched off (FISHOTEL_REORDER_CHECKOUT_LOCK_OFF)\n";
	$box = open_box( 9101, 9102, 91, home( 91 ) );
	$t   = told( 91, 'c91@example.test', home( 91 ) );
	check( 'no card, no open order named, shipping at its price', '' === $t['card'] && 0 === $t['host'] && 59.99 === $t['cost'] && 'UPS Overnight' === $t['label'], json_encode( $t ) );
	check( 'no delivery day handed over: the customer picks one', '' === $t['day'] );
	$new = place( 9103, $t, '2026-12-08' );
	check( 'the new order is not marked as riding with another order', '' === (string) $new->get_meta( '_fishotel_piggyback_of' ) );
	pay( 9103 );
	check( 'auto-combine is a separate switch and still on: the paid order joins the box', $box === box_of( 9103 ) );
	check( 'the second shipping charge is listed for staff to refund ("Shipping refund pending")', 1 === count( FisHotel_Fulfillment::duplicate_shipping_sources( wc_get_order( $box ) ) ) );
	finish();
}

/* ---- 1. Second, third and fourth order -------------------------------- */

echo "Second order: the customer has one open order (as before)\n";
fh_order( 7001, 'ship', [ 'customer' => 61, 'email' => 'c61@example.test', 'address' => home( 61 ) ] );
$t = told( 61, 'c61@example.test', home( 61 ) );
check( 'the checkout names the open order', 7001 === $t['host'] && false !== strpos( $t['card'], 'existing order #7001' ), json_encode( $t ) );
check( 'shipping is $0, "Piggybacking on order #7001"', 0.0 === $t['cost'] && false !== strpos( $t['label'], 'Piggybacking on order #7001' ), $t['label'] );
check( 'the card shows the open order\'s day, and that day is handed to the order form', 'Tuesday, December 8, 2026' === $t['card_day'] && '2026-12-08' === $t['day'], $t['card_day'] . ' / ' . $t['day'] );
$second = place( 7002, $t );
pay( 7002 );
$box = box_of( 7002 );
check( 'after paying: the two orders are in one box', $box > 0 && $box === box_of( 7001 ) && [ 7001, 7002 ] === box_orders( $box ) );
check( 'the box keeps the day the customer was shown and e-mailed', '2026-12-08' === box_day( $box ) && '2026-12-08' === emailed_day( 7002 ), box_day( $box ) . ' / ' . emailed_day( 7002 ) );
$made = boxes_made();

echo "\nThird order: the first two are in one box that has not shipped\n";
$t = told( 61, 'c61@example.test', home( 61 ) );
check( 'the checkout names the newest open order', 7002 === $t['host'] && false !== strpos( $t['card'], 'existing order #7002' ), json_encode( $t['host'] ) );
check( 'shipping is $0, "Piggybacking on order #7002"', 0.0 === $t['cost'] && false !== strpos( $t['label'], 'Piggybacking on order #7002' ), $t['label'] );
check( 'the "Shipping combined" notice names the order', false !== strpos( $t['notices'], 'unshipped order (#7002)' ), $t['notices'] );
check( 'the card shows the box\'s day, and that day is handed to the order form', 'Tuesday, December 8, 2026' === $t['card_day'] && '2026-12-08' === $t['day'], $t['card_day'] . ' / ' . $t['day'] );
$third = place( 7003, $t );
check( 'saved as told: $0 shipping, marked as riding with #7002, day December 8', 0.0 === (float) $third->get_shipping_total() && 7002 === (int) $third->get_meta( '_fishotel_piggyback_of' ) && '2026-12-08' === $third->get_meta( '_fishotel_shipping_date' ) );
pay( 7003 );
check( 'after paying: the third order is in the SAME box', $box === box_of( 7003 ), 'box of #7003: ' . box_of( 7003 ) . ', the box: ' . $box );
check( 'the box lists all three orders', [ 7001, 7002, 7003 ] === box_orders( $box ), json_encode( box_orders( $box ) ) );
check( 'no second box was made', $made === boxes_made(), 'boxes: ' . boxes_made() );
check( 'the box holds the third order\'s line', 3 === count( wc_get_order( $box )->get_items() ), (string) count( wc_get_order( $box )->get_items() ) );
check( 'card day = e-mailed day = the day the box keeps', '2026-12-08' === box_day( $box ) && '2026-12-08' === emailed_day( 7003 ) && '2026-12-08' === fishotel_get_effective_delivery_date( $third ), box_day( $box ) . ' / ' . emailed_day( 7003 ) . ' / ' . fishotel_get_effective_delivery_date( $third ) );
check( 'the order and the box each say so in a note', has_note( $third, 'Added to fulfillment #FF-' . $box ) && has_note( wc_get_order( $box ), 'Added order #7003' ) );
check( 'no "not put in a box" note on an order that did join', ! has_note( $third, 'was not put in a box' ), json_encode( $third->notes ) );
pay( 7003 );
check( 'the payment reported a second time changes nothing', [ 7001, 7002, 7003 ] === box_orders( $box ) && 3 === count( wc_get_order( $box )->get_items() ) && $made === boxes_made() );

echo "\nFourth order\n";
$t = told( 61, 'c61@example.test', home( 61 ) );
check( 'the checkout names the newest open order, $0 shipping, the box\'s day', 7003 === $t['host'] && 0.0 === $t['cost'] && '2026-12-08' === $t['day'] && 'Tuesday, December 8, 2026' === $t['card_day'], json_encode( [ $t['host'], $t['cost'], $t['day'], $t['card_day'] ] ) );
place( 7004, $t );
pay( 7004 );
check( 'after paying: all four orders in the one box, no second box', [ 7001, 7002, 7003, 7004 ] === box_orders( $box ) && $box === box_of( 7004 ) && $made === boxes_made(), json_encode( box_orders( $box ) ) . ' boxes: ' . boxes_made() );
check( 'the box still keeps December 8', '2026-12-08' === box_day( $box ) );
check( 'the customer paid shipping once: nothing for staff to refund', [] === FisHotel_Fulfillment::duplicate_shipping_sources( wc_get_order( $box ) ) );

echo "\nA dry-goods order while the box is open (no day asked for at the checkout)\n";
$t = told( 61, 'c61@example.test', home( 61 ), '' );
check( 'told: ships with #7004, $0 shipping, the card shows the box\'s day', 7004 === $t['host'] && 0.0 === $t['cost'] && 'Tuesday, December 8, 2026' === $t['card_day'], json_encode( [ $t['host'], $t['cost'], $t['card_day'] ] ) );
$dry = place( 7005, [ 'day' => '' ] + $t ); // dry goods: the order form has no day field
pay( 7005 );
check( 'after paying: in the box, and its day is the day the card showed', $box === box_of( 7005 ) && '2026-12-08' === fishotel_get_effective_delivery_date( $dry ) && '2026-12-08' === box_day( $box ), box_of( 7005 ) . ' / ' . fishotel_get_effective_delivery_date( $dry ) );

/* ---- 2. A box that takes no more orders ------------------------------- */

function not_told( array $t ) {
	return '' === $t['card'] && 0 === $t['host'] && 59.99 === $t['cost'] && 'UPS Overnight' === $t['label'] && '[]' === $t['notices'] && '' === $t['day'];
}

echo "\nThe box was closed (its status is Shipped) while its orders still read Processing\n";
$box62 = open_box( 7011, 7012, 62, home( 62 ) );
wc_get_order( $box62 )->set_status( 'shipped' );
$t = told( 62, 'c62@example.test', home( 62 ) );
check( 'the checkout does not say the order combines: no card, no notice, no order named', '' === $t['card'] && '[]' === $t['notices'] && 0 === $t['host'], $t['card'] . $t['notices'] );
check( 'shipping at its price, the label unchanged', 59.99 === $t['cost'] && 'UPS Overnight' === $t['label'], $t['label'] . ' ' . $t['cost'] );
check( 'no day is handed over: the customer picks one', '' === $t['day'], $t['day'] );
$new = place( 7013, $t, '2026-12-10' );
check( 'the new order is not marked as riding with another order', '' === (string) $new->get_meta( '_fishotel_piggyback_of' ), (string) $new->get_meta( '_fishotel_piggyback_of' ) );
$made = boxes_made();
pay( 7013 );
check( 'after paying: it joined nothing and no box was made', 0 === box_of( 7013 ) && [ 7011, 7012 ] === box_orders( $box62 ) && $made === boxes_made() );
check( 'it keeps the day the customer picked and its own shipping charge', '2026-12-10' === $new->get_meta( '_fishotel_shipping_date' ) && 59.99 === (float) $new->get_shipping_total() );

echo "\nThe box has left (ShipTracker has a shipment covering every line of its orders)\n";
$box63 = open_box( 7021, 7022, 63, home( 63 ) );
FST_Shipment::$rows[7021] = [ (object) [ 'line_item_ids' => '[70211]' ] ];
FST_Shipment::$rows[7022] = [ (object) [ 'line_item_ids' => '[70221]' ] ];
$t = told( 63, 'c63@example.test', home( 63 ) );
check( 'not told it combines, shipping at its price, no day handed over', not_told( $t ), json_encode( [ $t['host'], $t['cost'], $t['label'], $t['notices'], $t['day'] ] ) );
place( 7023, $t, '2026-12-10' );
$made = boxes_made();
pay( 7023 );
check( 'after paying: it joined nothing and no box was made', 0 === box_of( 7023 ) && [ 7021, 7022 ] === box_orders( $box63 ) && $made === boxes_made() );

echo "\nThe box is fully packed: every line of its orders is marked shipped, the box not yet marked Shipped\n";
$box78 = open_box( 7171, 7172, 78, home( 78 ) );
foreach ( [ 7171, 7172 ] as $packed ) {
	foreach ( wc_get_order( $packed )->get_items() as $line ) {
		$line->add_meta_data( '_fishotel_line_status', 'shipped' );
	}
}
$t = told( 78, 'c78@example.test', home( 78 ) );
check( 'not told it combines, shipping at its price, no day handed over', not_told( $t ), json_encode( [ $t['host'], $t['cost'], $t['label'], $t['notices'], $t['day'] ] ) );
place( 7173, $t, '2026-12-10' );
$made = boxes_made();
pay( 7173 );
check( 'after paying: it joined nothing and no box was made', 0 === box_of( 7173 ) && [ 7171, 7172 ] === box_orders( $box78 ) && $made === boxes_made() );

echo "\nThe same, with the marks on the box's own lines\n";
$box64 = open_box( 7031, 7032, 64, home( 64 ) );
foreach ( wc_get_order( $box64 )->get_items() as $line ) {
	$line->add_meta_data( '_fishotel_line_status', 'shipped' );
}
$t = told( 64, 'c64@example.test', home( 64 ) );
check( 'not told it combines, shipping at its price, no day handed over', not_told( $t ), json_encode( [ $t['host'], $t['cost'], $t['label'], $t['notices'], $t['day'] ] ) );
place( 7033, $t, '2026-12-10' );
$made = boxes_made();
pay( 7033 );
check( 'after paying: it joined nothing and no box was made', 0 === box_of( 7033 ) && [ 7031, 7032 ] === box_orders( $box64 ) && $made === boxes_made() );

echo "\nHalf of the box has left: one order shipped, the other still to come\n";
$box65 = open_box( 7041, 7042, 65, home( 65 ) );
FST_Shipment::$rows[7041] = [ (object) [ 'line_item_ids' => '[70411]' ] ];
$t = told( 65, 'c65@example.test', home( 65 ) );
check( 'the order still to come hosts the new one: told #7042, $0 shipping', 7042 === $t['host'] && 0.0 === $t['cost'], json_encode( [ $t['host'], $t['cost'] ] ) );
place( 7043, $t );
pay( 7043 );
check( 'after paying: in the box', $box65 === box_of( 7043 ), (string) box_of( 7043 ) );

echo "\nThe box closes between the checkout page and the payment\n";
$box66 = open_box( 7051, 7052, 66, home( 66 ) );
$t     = told( 66, 'c66@example.test', home( 66 ) );
$late  = place( 7053, $t );
check( 'the customer was told #7052 and charged no shipping', 7052 === (int) $late->get_meta( '_fishotel_piggyback_of' ) && 0.0 === (float) $late->get_shipping_total() );
wc_get_order( $box66 )->set_status( 'shipped' );
pay( 7053 );
check( 'the order joined nothing', 0 === box_of( 7053 ) );
$mine = array_values( array_filter( $late->notes, static function ( $n ) { return false !== strpos( (string) $n, 'was not put in a box' ); } ) );
check( 'staff get one note on the order', 1 === count( $mine ), json_encode( $late->notes ) );
$note = isset( $mine[0] ) ? (string) $mine[0] : '';
check( 'the note names the order the customer was told about and says no shipping was charged', false !== strpos( $note, '#7052' ) && false !== strpos( $note, 'no shipping' ), $note );
check( 'the note says what to do', false !== strpos( $note, 'pack this order with it' ) && false !== strpos( $note, 'ships on its own' ), $note );
check( 'the note is for staff only', [] === $late->customer_notes );
check( 'the note never uses the words "release" or "released"', false === stripos( $note, 'releas' ) );
pay( 7053 );
check( 'the payment reported twice: still one note', 1 === count( array_filter( $late->notes, static function ( $n ) { return false !== strpos( (string) $n, 'was not put in a box' ); } ) ) );

/* ---- 3. Local pickup -------------------------------------------------- */

echo "\nLocal pickup while a box is open\n";
$box67 = open_box( 7061, 7062, 67, home( 67 ) );
$t     = told( 67, 'c67@example.test', home( 67 ) );
$pick  = place( 7063, $t, '', [ 'methods' => [ new WC_Order_Item_Shipping( 'local_pickup' ) ], 'shipping' => 0, 'meta' => [ '_fishotel_pickup' => '1', '_fishotel_pickup_date' => '2026-12-09' ] ] );
check( 'a pickup is not marked as riding with another order', '' === (string) $pick->get_meta( '_fishotel_piggyback_of' ) );
pay( 7063 );
check( 'a paid pickup joins no box', 0 === box_of( 7063 ) && [ 7061, 7062 ] === box_orders( $box67 ) );
check( 'and gets no "not put in a box" note', ! has_note( $pick, 'was not put in a box' ) );
$t = told( 67, 'c67@example.test', home( 67 ) );
check( 'the next order to ship: the pickup is passed over, the boxed order is named', 7062 === $t['host'] && 0.0 === $t['cost'], json_encode( [ $t['host'], $t['cost'] ] ) );
place( 7064, $t );
pay( 7064 );
check( 'after paying: in the box; the pickup still is not', $box67 === box_of( 7064 ) && 0 === box_of( 7063 ) && [ 7061, 7062, 7064 ] === box_orders( $box67 ), json_encode( box_orders( $box67 ) ) );

/* ---- 4. On hold ------------------------------------------------------- */

echo "\nAn open order that is On hold hosts the next orders (as before), and the third joins too\n";
fh_order( 7071, 'ship', [ 'customer' => 68, 'email' => 'c68@example.test', 'address' => home( 68 ), 'status' => 'on-hold' ] );
$t = told( 68, 'c68@example.test', home( 68 ) );
check( 'told: ships with the On hold order, $0 shipping', 7071 === $t['host'] && 0.0 === $t['cost'] );
place( 7072, $t );
pay( 7072 );
$box68 = box_of( 7072 );
check( 'second order: one box with the On hold order', $box68 > 0 && [ 7071, 7072 ] === box_orders( $box68 ) );
$t = told( 68, 'c68@example.test', home( 68 ) );
place( 7073, $t );
pay( 7073 );
check( 'third order: the same box', $box68 === box_of( 7073 ) && [ 7071, 7072, 7073 ] === box_orders( $box68 ), json_encode( box_orders( $box68 ) ) );

echo "\nThe new order itself is On hold (not paid yet), then staff set it to Processing\n";
$box69 = open_box( 7081, 7082, 69, home( 69 ) );
$t     = told( 69, 'c69@example.test', home( 69 ) );
$held  = place( 7083, $t, '', [ 'status' => 'on-hold' ] );
check( 'told: ships with #7082, $0 shipping', 7082 === (int) $held->get_meta( '_fishotel_piggyback_of' ) && 0.0 === (float) $held->get_shipping_total() );
check( 'while it is not paid it is in no box', 0 === box_of( 7083 ) && [ 7081, 7082 ] === box_orders( $box69 ) );
$hooked = array_values( array_filter( $GLOBALS['fh_hooks'], static function ( $h ) { return 'woocommerce_order_status_processing' === $h[0] && is_array( $h[1] ) && 'FisHotel_Fulfillment' === $h[1][0]; } ) );
FisHotel_Fulfillment::init();
$hooked = array_values( array_filter( $GLOBALS['fh_hooks'], static function ( $h ) { return 'woocommerce_order_status_processing' === $h[0] && is_array( $h[1] ) && 'FisHotel_Fulfillment' === $h[1][0]; } ) );
check( 'the theme listens for an order turning Processing', 1 <= count( $hooked ), 'no hook on woocommerce_order_status_processing' );
$held->set_status( 'processing' );
foreach ( $hooked as $h ) {
	call_user_func( $h[1], 7083, $held );
}
check( 'nothing is changed in the middle of the status change itself (the order screen is still saving)', 0 === box_of( 7083 ) );
if ( method_exists( 'FisHotel_Fulfillment', 'run_waiting_joins' ) ) {
	FisHotel_Fulfillment::run_waiting_joins(); // what runs when the page has finished
}
check( 'once the page has finished: the order is in the box it was told about', $box69 === box_of( 7083 ) && [ 7081, 7082, 7083 ] === box_orders( $box69 ), 'box of #7083: ' . box_of( 7083 ) );
$plain = fh_order( 7084, 'ship', [ 'customer' => 69, 'email' => 'c69@example.test', 'address' => home( 69 ), 'status' => 'on-hold' ] );
$plain->set_status( 'processing' );
foreach ( $hooked as $h ) {
	call_user_func( $h[1], 7084, $plain );
}
if ( method_exists( 'FisHotel_Fulfillment', 'run_waiting_joins' ) ) {
	FisHotel_Fulfillment::run_waiting_joins();
}
check( 'an order the checkout never said combines (made by hand, set to Processing by hand) is left alone, as before', 0 === box_of( 7084 ) );

/* ---- 5. The delivery day ---------------------------------------------- */

echo "\nThe open box's day has passed (November 24; today is December 1)\n";
$box70 = open_box( 7091, 7092, 70, home( 70 ), '2026-11-24' );
$t     = told( 70, 'c70@example.test', home( 70 ) );
check( 'told: ships with #7092, $0 shipping', 7092 === $t['host'] && 0.0 === $t['cost'] );
check( 'the card does not show the passed day', '' === $t['card_day'] && false === strpos( $t['card'], 'November 24' ), $t['card_day'] );
check( 'the card does not say the delivery date is taken from the open order', false === strpos( $t['card'], 'delivery date' ) && false !== strpos( $t['card'], 'shipping address from your existing order #7092' ), wp_strip_all_tags( $t['card'] ) );
check( 'no day is handed over: the customer picks one', '' === $t['day'] );
$new = place( 7093, $t, '2026-12-09' );
pay( 7093 );
check( 'after paying: in the box', $box70 === box_of( 7093 ) );
check( 'the box keeps the day the customer picked and was e-mailed, not the passed one', '2026-12-09' === box_day( $box70 ) && '2026-12-09' === emailed_day( 7093 ), box_day( $box70 ) . ' / ' . emailed_day( 7093 ) );
check( 'the box says in a note that its day moved, and from which day', has_note( wc_get_order( $box70 ), 'Delivery date moved to 12-09-26' ) && has_note( wc_get_order( $box70 ), '11-24-26' ), json_encode( wc_get_order( $box70 )->notes ) );

echo "\nSecond order, and the one open order's day has passed\n";
fh_order( 7101, 'ship', [ 'customer' => 71, 'email' => 'c71@example.test', 'address' => home( 71 ), 'meta' => [ '_fishotel_shipping_date' => '2026-11-24' ] ] );
$t = told( 71, 'c71@example.test', home( 71 ) );
check( 'the card shows no day and no day is handed over', '' === $t['card_day'] && '' === $t['day'], $t['card_day'] . ' / ' . $t['day'] );
place( 7102, $t, '2026-12-09' );
pay( 7102 );
$box71 = box_of( 7102 );
check( 'one box with the open order', $box71 > 0 && [ 7101, 7102 ] === box_orders( $box71 ) );
check( 'the new box keeps the day the customer picked and was e-mailed', '2026-12-09' === box_day( $box71 ) && '2026-12-09' === emailed_day( 7102 ), box_day( $box71 ) );

echo "\nAn old unpaid order with a passed day is paid while a box with a real day is open\n";
$box72 = open_box( 7111, 7112, 72, home( 72 ), '2026-12-09' );
fh_order( 7113, 'ship', [ 'customer' => 72, 'email' => 'c72@example.test', 'address' => home( 72 ), 'status' => 'pending', 'meta' => [ '_fishotel_shipping_date' => '2026-11-24' ] ] );
pay( 7113 );
check( 'it joins the box', $box72 === box_of( 7113 ) );
check( 'the box is not moved to a day that has passed', '2026-12-09' === box_day( $box72 ), box_day( $box72 ) );

echo "\nAn open order of the customer is on its own beside their box (same day), and the customer orders again\n";
$box73 = open_box( 7121, 7122, 73, home( 73 ), '2026-12-09' );
$alone = fh_order( 7123, 'ship', [ 'customer' => 73, 'email' => 'c73@example.test', 'address' => home( 73 ), 'meta' => [ '_fishotel_shipping_date' => '2026-12-09', '_fishotel_piggyback_of' => 7122 ] ] );
$alone->d['shipping'] = 0;
$made = boxes_made();
$t    = told( 73, 'c73@example.test', home( 73 ) );
check( 'told: ships with the newest open order #7123, $0 shipping', 7123 === $t['host'] && 0.0 === $t['cost'] );
check( 'the day shown and handed over is the day the box will keep: December 9', '2026-12-09' === $t['day'] && 'Wednesday, December 9, 2026' === $t['card_day'], $t['day'] . ' / ' . $t['card_day'] );
place( 7124, $t );
pay( 7124 );
check( 'after paying: the new order AND the order that was on its own are in the customer\'s box', $box73 === box_of( 7124 ) && $box73 === box_of( 7123 ) && [ 7121, 7122, 7123, 7124 ] === box_orders( $box73 ), json_encode( box_orders( $box73 ) ) . ' box of #7124: ' . box_of( 7124 ) );
check( 'no second box was made', $made === boxes_made(), 'boxes: ' . boxes_made() );
check( 'card day = e-mailed day = the day the box keeps', '2026-12-09' === box_day( $box73 ) && '2026-12-09' === emailed_day( 7124 ), box_day( $box73 ) . ' / ' . emailed_day( 7124 ) );

echo "\nThe same, but the order on its own was told another day (December 10; the box keeps December 9)\n";
$box89 = open_box( 7181, 7182, 89, home( 89 ), '2026-12-09' );
$alone = fh_order( 7183, 'ship', [ 'customer' => 89, 'email' => 'c89@example.test', 'address' => home( 89 ), 'meta' => [ '_fishotel_shipping_date' => '2026-12-10' ] ] );
$t     = told( 89, 'c89@example.test', home( 89 ) );
check( 'the day shown and handed over is the box\'s day: December 9', '2026-12-09' === $t['day'] && 'Wednesday, December 9, 2026' === $t['card_day'], $t['day'] . ' / ' . $t['card_day'] );
place( 7184, $t );
pay( 7184 );
check( 'the new order joins the box', $box89 === box_of( 7184 ) && '2026-12-09' === box_day( $box89 ) );
check( 'the order with the other day is not moved to a day its customer was not told', 0 === box_of( 7183 ) && '2026-12-10' === (string) $alone->get_meta( '_fishotel_shipping_date' ) && [] === $alone->notes, json_encode( $alone->notes ) );

/* ---- 6. The switches -------------------------------------------------- */

echo "\nAuto-combine switched off (option fishotel_auto_fulfillment = 0)\n";
$box74 = open_box( 7131, 7132, 74, home( 74 ) );
$GLOBALS['fh_options']['fishotel_auto_fulfillment'] = '0';
$t   = told( 74, 'c74@example.test', home( 74 ) );
$off = place( 7133, $t );
pay( 7133 );
check( 'a paid third order is put in no box', 0 === box_of( 7133 ) && [ 7131, 7132 ] === box_orders( $box74 ) );
check( 'staff get one note, for them only: the checkout said it combines, and combining is switched off', 1 === count( $off->notes ) && has_note( $off, 'switched off' ) && has_note( $off, '#7132' ) && [] === $off->customer_notes, json_encode( $off->notes ) );
unset( $GLOBALS['fh_options']['fishotel_auto_fulfillment'] );

echo "\nThe $0 shipping rule switched off (option fishotel_checkout_reuse = 0)\n";
$box75 = open_box( 7141, 7142, 75, home( 75 ) );
$GLOBALS['fh_options']['fishotel_checkout_reuse'] = '0';
$t = told( 75, 'c75@example.test', home( 75 ) );
check( 'shipping at its price, no open order named on the shipping line, no "Shipping combined" notice', 59.99 === $t['cost'] && 'UPS Overnight' === $t['label'] && 0 === $t['host'] && '[]' === $t['notices'], json_encode( [ $t['cost'], $t['label'], $t['host'], $t['notices'] ] ) );
$new = place( 7143, $t );
check( 'the new order is not marked as riding with another order', '' === (string) $new->get_meta( '_fishotel_piggyback_of' ) );
pay( 7143 );
check( 'auto-combine is a separate switch and still on: the paid order joins the box', $box75 === box_of( 7143 ) );
check( 'the second shipping charge is listed for staff to refund ("Shipping refund pending")', 1 === count( FisHotel_Fulfillment::duplicate_shipping_sources( wc_get_order( $box75 ) ) ) );
unset( $GLOBALS['fh_options']['fishotel_checkout_reuse'] );

echo "\nThe whole re-order lock switched off (a constant: run in a process of its own)\n";
$out = [];
$rc  = 1;
exec( 'FH_TEST_LOCK_OFF=1 ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' 2>&1', $out, $rc );
check( 'no card, no $0 shipping, no day handed over; the paid order still joins the box', 0 === $rc, implode( ' | ', array_filter( $out, static function ( $l ) { return false !== strpos( $l, 'FAIL' ); } ) ) );

/* ---- 7. Not logged in ------------------------------------------------- */

echo "\nA visitor who is not logged in, holding the e-mail of a customer with an open box\n";
$box76 = open_box( 7151, 7152, 76, home( 76 ) );
$t     = told( 0, 'c76@example.test', home( 76 ) );
check( 'told nothing: no card, no notice, no order named, shipping at its price, no day', not_told( $t ), json_encode( [ $t['host'], $t['cost'], $t['label'], $t['notices'], $t['day'] ] ) );
$guest = place( 7153, $t, '2026-12-10' );
$made  = boxes_made();
pay( 7153 );
check( 'after paying: it joined nothing, no box was made, the box is untouched', 0 === box_of( 7153 ) && [ 7151, 7152 ] === box_orders( $box76 ) && $made === boxes_made() );
check( 'it keeps its own day and shipping charge', '2026-12-10' === $guest->get_meta( '_fishotel_shipping_date' ) && 59.99 === (float) $guest->get_shipping_total() );
check( 'one staff-only note, as before', 1 === count( $guest->notes ) && [] === $guest->customer_notes && has_note( $guest, 'without logging in' ), json_encode( $guest->notes ) );

$look_up = new ReflectionMethod( 'FisHotel_Fulfillment', 'open_orders_of' );
$look_up->setAccessible( true );
check( 'the look-up of open orders answers for an account only: asked without one, it finds none', [] === $look_up->invoke( null, 0, 0 ), json_encode( $look_up->invoke( null, 0, 0 ) ) );
check( '… and for account 76 it finds the two orders in the open box', [ 7152, 7151 ] === $look_up->invoke( null, 76, 0 ), json_encode( $look_up->invoke( null, 76, 0 ) ) );

echo "\nAnother logged-in customer with the same street address\n";
$t = told( 77, 'c77@example.test', home( 76 ) );
check( 'another account\'s box is never theirs: told nothing', not_told( $t ) );
place( 7161, $t, '2026-12-10' );
pay( 7161 );
check( 'and joins nothing', 0 === box_of( 7161 ) && [ 7151, 7152 ] === box_orders( $box76 ) );

finish();
