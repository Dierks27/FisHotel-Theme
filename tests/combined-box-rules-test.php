<?php
/**
 * The rules a combined box keeps — what the checkout says, and what the
 * payment step then does, agree. Runs the theme's real files on the
 * stand-in checkout of tests/lib/checkout-stubs.php. No WordPress, no
 * database.
 *
 *   php tests/combined-box-rules-test.php
 *
 *   - a box keeps the day its customer was told: an order with another
 *     delivery day is not put in it by itself, and staff are told;
 *   - an order is put in a box by itself once, when it is first paid or
 *     first turns Processing — not again when its status changes later;
 *   - the order the card names is the order the shipping line names, and
 *     the card looks past an order that can no longer take another;
 *   - only orders of one account to one address share a box; the newest
 *     open box is the one joined; a box that has left takes no order;
 *   - two payments of one customer never build two boxes at once;
 *   - with combining switched off, staff are told about an order the
 *     checkout said combines.
 *
 * Every order, customer, address, day and price here is invented.
 * "Today" is Tuesday, December 1, 2026.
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
function private_call( $class, $method, array $args = [] ) {
	$m = new ReflectionMethod( $class, $method );
	$m->setAccessible( true );
	return $m->invokeArgs( null, $args );
}
/** A new page load for the payment step: nothing it remembered is kept. */
function new_request() {
	if ( method_exists( 'FisHotel_Fulfillment', 'forget' ) ) {
		FisHotel_Fulfillment::forget();
	} else {
		foreach ( [ 'handled', 'waiting' ] as $name ) {
			$p = new ReflectionProperty( 'FisHotel_Fulfillment', $name );
			$p->setAccessible( true );
			$p->setValue( null, [] );
		}
	}
	FisHotel_Reorder_Checkout_Lock::forget();
	FisHotel_Checkout_Reuse::forget();
}
/** An order that was placed and never paid: its own day, its own shipping charge. */
function unpaid( $id, $customer, array $address, $day, array $more = [] ) {
	return fh_order( $id, 'ship', $more + [ 'customer' => $customer, 'email' => 'c' . $customer . '@example.test', 'address' => $address, 'status' => 'pending', 'meta' => [ '_fishotel_shipping_date' => $day ] ] );
}
function flag_of( WC_Order $order ) {
	return [ (string) $order->get_meta( '_fishotel_combine_skipped_reason' ), (int) $order->get_meta( '_fishotel_combine_skipped_with_order_id' ) ];
}
function shutdown_hooks() {
	$n = 0;
	foreach ( $GLOBALS['fh_hooks'] as $h ) {
		if ( 'shutdown' === $h[0] ) {
			$n++;
		}
	}
	return $n;
}

/* ---- 1. A box keeps the day its customer was told ---------------------- */

echo "An old unpaid order with another delivery day is paid while a box is open\n";
$box = open_box( 7101, 7102, 71, home( 71 ), '2026-12-16' );
$old = unpaid( 7103, 71, home( 71 ), '2026-12-10' );
$made = boxes_made();
pay( 7103 );
check( 'the paid order is not put in the box by itself', 0 === box_of( 7103 ) && [ 7101, 7102 ] === box_orders( $box ) );
check( 'the box keeps the day its customer was told (December 16)', '2026-12-16' === box_day( $box ), box_day( $box ) );
check( 'the paid order keeps its own day (December 10)', '2026-12-10' === (string) $old->get_meta( '_fishotel_shipping_date' ) );
check( 'no second box is made', $made === boxes_made() );
check( 'one note tells staff: both days, and what to do', has_note( $old, 'delivery days differ' ) && has_note( $old, '12-10-26' ) && has_note( $old, '12-16-26' ) && has_note( $old, 'What to do' ), json_encode( $old->notes ) );
check( 'the note is for staff only', [] === $old->customer_notes );
check( 'the order screen gets the yellow box, pointing at the customer\'s open order', [ 'delivery_day_differs', 7102 ] === flag_of( $old ), json_encode( flag_of( $old ) ) );
check( 'the yellow box is shown for this reason too', method_exists( 'FisHotel_Fulfillment', 'combine_skip_reason' ) && 'delivery_day_differs' === FisHotel_Fulfillment::combine_skip_reason( $old ) );
check( 'nothing was written on the box about a moved day', ! has_note( wc_get_order( $box ), 'Delivery date moved' ) );

echo "\nThe same with one open order and no box yet\n";
$first = fh_order( 7201, 'ship', [ 'customer' => 72, 'address' => home( 72 ), 'meta' => [ '_fishotel_shipping_date' => '2026-12-16' ] ] );
$old   = unpaid( 7202, 72, home( 72 ), '2026-12-10' );
$made  = boxes_made();
pay( 7202 );
check( 'no box is made of two orders with different days', 0 === box_of( 7202 ) && 0 === box_of( 7201 ) && $made === boxes_made() );
check( 'the first order keeps the day its customer was told', '2026-12-16' === (string) $first->get_meta( '_fishotel_shipping_date' ) && [] === $first->notes, json_encode( $first->notes ) );
check( 'staff are told on the paid order', has_note( $old, 'delivery days differ' ) && [ 'delivery_day_differs', 7201 ] === flag_of( $old ), json_encode( $old->notes ) );

echo "\nThe same day: joined as before\n";
$box = open_box( 7301, 7302, 73, home( 73 ), '2026-12-16' );
unpaid( 7303, 73, home( 73 ), '2026-12-16' );
pay( 7303 );
check( 'an order with the box\'s own day joins it', $box === box_of( 7303 ) && '2026-12-16' === box_day( $box ) );
unpaid( 7304, 73, home( 73 ), '' );
wc_get_order( 7304 )->delete_meta_data( '_fishotel_shipping_date' );
pay( 7304 );
check( 'an order with no day (dry goods) joins it and the box keeps its day', $box === box_of( 7304 ) && '2026-12-16' === box_day( $box ) );

echo "\nThree open orders, two days: only the orders that agree share the new box\n";
$a = fh_order( 7401, 'ship', [ 'customer' => 74, 'address' => home( 74 ), 'meta' => [ '_fishotel_shipping_date' => '2026-12-16' ] ] );
$b = fh_order( 7402, 'ship', [ 'customer' => 74, 'address' => home( 74 ), 'meta' => [ '_fishotel_shipping_date' => '2026-12-10' ] ] );
unpaid( 7403, 74, home( 74 ), '2026-12-10' );
pay( 7403 );
$box = box_of( 7403 );
check( 'the paid order and the open order with the same day share a box', $box > 0 && [ 7402, 7403 ] === box_orders( $box ), json_encode( $box ? box_orders( $box ) : [] ) );
check( 'the order with the other day stays as it was', 0 === box_of( 7401 ) && '2026-12-16' === (string) $a->get_meta( '_fishotel_shipping_date' ) );

echo "\nA saved day that is not a date never becomes a box's day\n";
check( 'the day a box keeps ignores "12/08/2026"', '2026-12-09' === fishotel_day_a_box_keeps( [ '12/08/2026', '2026-12-09' ] ), fishotel_day_a_box_keeps( [ '12/08/2026', '2026-12-09' ] ) );
check( 'only unreadable days: no day', '' === fishotel_day_a_box_keeps( [ '12/08/2026', 'soon' ] ) );
check( 'today has not passed; yesterday has', false === fishotel_day_has_passed( '2026-12-01' ) && true === fishotel_day_has_passed( '2026-11-30' ) );

/* ---- 2. Once per order ------------------------------------------------- */

echo "\nAn order is put in a box by itself once\n";
$box  = open_box( 7501, 7502, 75, home( 75 ) );
$t    = told( 75, 'c75@example.test', home( 75 ) );
$held = place( 7503, $t, '', [ 'status' => 'on-hold' ] );
$held->set_status( 'processing' );
FisHotel_Fulfillment::join_when_page_is_done( 7503, $held );
FisHotel_Fulfillment::run_waiting_joins();
check( 'set to Processing the first time: it joins the box (as built)', $box === box_of( 7503 ) );
FisHotel_Fulfillment::delete_fulfillment( $box ); // staff want these shipped apart
check( 'staff delete the box: the three orders are on their own', 0 === box_of( 7501 ) && 0 === box_of( 7502 ) && 0 === box_of( 7503 ) );
new_request();
$made = boxes_made();
$held->set_status( 'on-hold' );   // held for weather
$held->set_status( 'processing' ); // and set back
FisHotel_Fulfillment::join_when_page_is_done( 7503, $held );
FisHotel_Fulfillment::run_waiting_joins();
check( 'set back to Processing later: no box is made again by itself', 0 === box_of( 7503 ) && 0 === box_of( 7502 ) && $made === boxes_made(), 'boxes ' . $made . ' -> ' . boxes_made() );

echo "\nThe set-to-Processing step leaves alone what is not its business\n";
new_request();
$before = shutdown_hooks();
$boxed  = open_box( 7511, 7512, 76, home( 76 ) );
FisHotel_Fulfillment::join_when_page_is_done( 7512, wc_get_order( 7512 ) );
check( 'an order already in a box is not queued', $before === shutdown_hooks() );
FisHotel_Fulfillment::join_when_page_is_done( $boxed, wc_get_order( $boxed ) );
check( 'a box itself is not queued', $before === shutdown_hooks() );
$plain = fh_order( 7513, 'ship', [ 'customer' => 76, 'address' => home( 76 ) ] );
FisHotel_Fulfillment::join_when_page_is_done( 7513, $plain );
check( 'an order the checkout never said combines is not queued', $before === shutdown_hooks() );

/* ---- 3. The card, the shipping line and the box name one order --------- */

echo "\nThe newest open order can take no more (every line packed); an older open order can\n";
$open   = fh_order( 7601, 'ship', [ 'customer' => 77, 'address' => home( 77 ), 'meta' => [ '_fishotel_shipping_date' => '2026-12-08' ] ] );
$packed = fh_order( 7602, 'ship', [ 'customer' => 77, 'address' => home( 77 ), 'items' => [ 76021 => new WC_Order_Item_Product( [ 'id' => 76021, 'name' => 'Sample Fish', 'class' => 'premium', 'meta' => [ '_fishotel_line_status' => 'shipped' ] ] ) ] ] );
$t      = told( 77, 'c77@example.test', home( 77 ) );
check( 'shipping is $0 with the older open order (as before)', 0.0 === $t['cost'] && 7601 === $t['host'], json_encode( [ $t['cost'], $t['host'] ] ) );
check( 'the card is shown and names that same order', false !== strpos( $t['card'], 'existing order #7601' ), $t['card'] );
check( 'the card shows that order\'s day and hands it to the order form', 'Tuesday, December 8, 2026' === $t['card_day'] && '2026-12-08' === $t['day'], $t['card_day'] . ' / ' . $t['day'] );
$new = place( 7603, $t, '2026-12-15' );
pay( 7603 );
check( 'the paid order shares a box with it, on the day the customer was shown', box_of( 7603 ) > 0 && box_of( 7603 ) === box_of( 7601 ) && '2026-12-08' === box_day( box_of( 7603 ) ) && '2026-12-08' === emailed_day( 7603 ) );

echo "\nA fish order and a newer dry-goods order are open; the cart holds a fish\n";
fh_order( 7611, 'ship', [ 'customer' => 78, 'address' => home( 78 ), 'meta' => [ '_fishotel_shipping_date' => '2026-12-09' ] ] );
fh_order( 7612, 'ship', [ 'customer' => 78, 'address' => home( 78 ), 'meta' => [], 'items' => [ 76121 => new WC_Order_Item_Product( [ 'id' => 76121, 'name' => 'Sample Net', 'class' => '' ] ) ] ] );
wc_get_order( 7612 )->delete_meta_data( '_fishotel_shipping_date' );
$t = told( 78, 'c78@example.test', home( 78 ) );
check( 'the shipping line names the fish order (it carries the cart)', 7611 === $t['host'] && false !== strpos( $t['label'], '#7611' ), $t['label'] );
check( 'the card names the same order, not another', false !== strpos( $t['card'], 'existing order #7611' ) && false === strpos( $t['card'], '#7612' ), $t['card'] );
check( 'the "Shipping combined" notice names it too', false !== strpos( $t['notices'], '(#7611)' ), $t['notices'] );

/* ---- 4. Who shares a box ---------------------------------------------- */

echo "\nOne account, two addresses\n";
fh_order( 7701, 'ship', [ 'customer' => 79, 'address' => home( 79 ) ] );
$away = fh_order( 7702, 'ship', [ 'customer' => 79, 'address' => home( 790 ), 'status' => 'pending' ] );
$made = boxes_made();
pay( 7702 );
check( 'orders to two addresses are never put in one box', 0 === box_of( 7702 ) && 0 === box_of( 7701 ) && $made === boxes_made() );
check( 'the paid order says so and gets the yellow box', has_note( $away, 'shipping address differs from order #7701' ) && [ 'shipping_address_mismatch', 7701 ] === flag_of( $away ), json_encode( $away->notes ) );

echo "\nTwo open boxes of one customer\n";
$older = open_box( 7801, 7802, 80, home( 80 ) );
$newer = open_box( 7803, 7804, 80, home( 80 ) );
$t     = told( 80, 'c80@example.test', home( 80 ) );
place( 7805, $t );
pay( 7805 );
check( 'the new order joins the box of the newest open order', $newer === box_of( 7805 ) && [ 7801, 7802 ] === box_orders( $older ), 'box ' . box_of( 7805 ) );

echo "\nWhat counts as a box that takes orders\n";
$plain = fh_order( 7901, 'ship', [ 'customer' => 81, 'address' => home( 81 ) ] );
check( 'an ordinary order is not a combined box', false === fishotel_box_takes_orders( 7901 ) && false === fishotel_box_takes_orders( $plain ) );
check( 'a number that is no order is not a box', false === fishotel_box_takes_orders( 123456 ) );
$box = open_box( 7911, 7912, 82, home( 82 ) );
check( 'an open box takes orders', true === fishotel_box_takes_orders( $box ) );
FST_Shipment::$rows[ $box ] = [ (object) [ 'line_item_ids' => json_encode( array_keys( wc_get_order( $box )->get_items() ) ) ] ];
check( 'a box with a ShipTracker shipment for everything in it takes none', false === fishotel_box_takes_orders( $box ) );
$t = told( 82, 'c82@example.test', home( 82 ) );
check( '… and the checkout then promises nothing: no card, shipping at its price', '' === $t['card'] && 59.99 === $t['cost'] && 0 === $t['host'], json_encode( [ $t['cost'], $t['host'] ] ) );
FST_Shipment::$rows = [];

/* ---- 5. Who is asking -------------------------------------------------- */

echo "\nWho the checkout looks an open order up for\n";
$GLOBALS['fh_user_id']   = 61;
$GLOBALS['fh_logged_in'] = false;
check( 'a user id without a log-in is nobody', 0 === fishotel_reorder_customer_id() );
unset( $GLOBALS['fh_logged_in'] );
check( 'the logged-in account is the customer', 61 === fishotel_reorder_customer_id() );
$GLOBALS['fh_user_id'] = 0;
check( 'the $0 rule finds no open order for "no account"', [] === private_call( 'FisHotel_Checkout_Reuse', 'existing_unshipped_orders', [ 0 ] ) );
check( 'the payment step finds no open order for "no account"', [] === private_call( 'FisHotel_Fulfillment', 'open_orders_of', [ 0, 0 ] ) );

/* ---- 6. Two payments at once ------------------------------------------- */

echo "\nTwo payments of one customer at the same moment\n";
class FH_Lock_DB {
	public $asked = [];
	public $answer = '1';
	public function prepare( $sql, ...$args ) { return vsprintf( str_replace( [ '%s', '%d' ], [ "'%s'", '%d' ], $sql ), $args ); }
	public function get_var( $sql ) { $this->asked[] = $sql; return $this->answer; }
}
$GLOBALS['wpdb'] = new FH_Lock_DB();
fh_order( 8101, 'ship', [ 'customer' => 84, 'address' => home( 84 ) ] );
$t = told( 84, 'c84@example.test', home( 84 ) );
place( 8102, $t );
pay( 8102 );
$asked = $GLOBALS['wpdb']->asked;
check( 'the payment step takes a lock for that customer before it looks', isset( $asked[0] ) && false !== strpos( $asked[0], 'GET_LOCK' ) && false !== strpos( $asked[0], 'fishotel_box_84' ), json_encode( $asked ) );
check( 'and gives it back when it is done', 2 === count( $asked ) && false !== strpos( $asked[1], 'RELEASE_LOCK' ) && false !== strpos( $asked[1], 'fishotel_box_84' ), json_encode( $asked ) );
check( 'the order is in its box all the same', box_of( 8102 ) > 0 && box_of( 8102 ) === box_of( 8101 ) );
$GLOBALS['wpdb']         = new FH_Lock_DB();
$GLOBALS['wpdb']->answer = '0'; // the lock could not be had in time
$t                       = told( 84, 'c84@example.test', home( 84 ) );
place( 8103, $t );
pay( 8103 );
check( 'a lock that cannot be had never stops the order from being boxed', box_of( 8103 ) > 0 && box_of( 8103 ) === box_of( 8101 ) );
check( 'a lock that was not had is not given back', 1 === count( $GLOBALS['wpdb']->asked ), json_encode( $GLOBALS['wpdb']->asked ) );
$GLOBALS['wpdb'] = new FH_Lock_DB();
$guest           = fh_order( 8104, 'ship', [ 'customer' => 0, 'email' => 'nobody84@example.test', 'address' => home( 84 ) ] );
FisHotel_Fulfillment::maybe_auto_create( 8104 );
check( 'an order placed without logging in joins nothing, so no lock is taken', [] === $GLOBALS['wpdb']->asked );
unset( $GLOBALS['wpdb'] );

/* ---- 7. Combining switched off ----------------------------------------- */

echo "\nCombining orders by itself is switched off (the option)\n";
new_request();
fh_order( 8201, 'ship', [ 'customer' => 85, 'address' => home( 85 ) ] );
$t   = told( 85, 'c85@example.test', home( 85 ) );
$new = place( 8202, $t );
check( 'the checkout said the order ships with #8201 and charged no shipping', 8201 === $t['host'] && 0.0 === $t['cost'] );
$GLOBALS['fh_options']['fishotel_auto_fulfillment'] = '0';
$made = boxes_made();
pay( 8202 );
check( 'no box is made', 0 === box_of( 8202 ) && $made === boxes_made() );
check( 'staff get one note: which order the customer was told about, no shipping charged, what to do', 1 === count( $new->notes ) && has_note( $new, '#8201' ) && has_note( $new, 'charged no shipping' ) && has_note( $new, 'switched off' ) && has_note( $new, 'What to do' ), json_encode( $new->notes ) );
check( 'the note is for staff only', [] === $new->customer_notes );
pay( 8202 );
check( 'the note is written once', 1 === count( $new->notes ) );
$quiet = fh_order( 8203, 'ship', [ 'customer' => 86, 'address' => home( 86 ) ] );
pay( 8203 );
check( 'an order the checkout made no promise to gets no note', [] === $quiet->notes );
unset( $GLOBALS['fh_options']['fishotel_auto_fulfillment'] );

finish();
