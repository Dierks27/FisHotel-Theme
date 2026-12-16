<?php
/**
 * The EverythingAquatic lines move forward by themselves (theme 1.36.2,
 * ShipTracker 1.10.2). Loads inc/order-fulfillment/class-fishotel-ea-status.php
 * against stand-ins for WordPress and WooCommerce. No WordPress, no database.
 *
 *   php tests/ea-auto-status-test.php
 *
 * fst_waiting_cost_saved ( order id, now, before ):
 *   - a cost SET: every supplier line of the order that is Not Sent becomes
 *     Sent, with the time; Sent and Confirmed lines keep status and time;
 *   - a cost removed (now = null): nothing changes;
 *   - a combined (fulfillment) order: the supplier lines of its source
 *     orders, and no other order's line; a line that is no supplier line
 *     never gets the meta.
 * fst_tracking_added ( rows, result, args ):
 *   - each row's covered supplier lines (line_item_ids; null = all of the
 *     row's order) become Confirmed, with the time; a line already
 *     Confirmed keeps its old time; lines not covered stay as they are;
 *   - an id that is not a line of the row's order is left alone;
 *   - nothing ever moves backward — also when a removed box's cost waits
 *     again (fst_waiting_cost_saved after Confirmed); bad input changes nothing.
 *
 * All orders, items and products here are invented.
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
error_reporting( E_ALL );
ini_set( 'display_errors', '1' );

$failures = 0;
function check( $label, $ok, $detail = '' ) {
	global $failures;
	if ( $ok ) {
		echo "  ok   $label\n";
	} else {
		$failures++;
		echo "  FAIL $label" . ( '' !== $detail ? " — $detail" : '' ) . "\n";
	}
}

// ── Stand-ins ───────────────────────────────────────────────────────────
$GLOBALS['actions']   = [];
$GLOBALS['item_meta'] = []; // item id => [ key => value ]
$GLOBALS['now']       = '2026-12-16 10:15:00';
$GLOBALS['writes']    = 0;

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['actions'][ $hook ] = [ $callback, $priority, $args ];
}
function add_filter() {}
function __( $text, $domain = '' ) { return $text; }
function current_time( $type ) { return $GLOBALS['now']; }
function wc_update_order_item_meta( $item_id, $key, $value ) {
	$GLOBALS['writes']++;
	$GLOBALS['item_meta'][ (int) $item_id ][ $key ] = $value;
	return true;
}

class WC_Order_Item_Product {
	private $id;
	private $product_id;
	public function __construct( $id, $product_id ) { $this->id = $id; $this->product_id = $product_id; }
	public function get_id() { return $this->id; }
	public function get_product_id() { return $this->product_id; }
	public function get_variation_id() { return 0; }
	public function get_meta( $key ) {
		return isset( $GLOBALS['item_meta'][ $this->id ][ $key ] ) ? $GLOBALS['item_meta'][ $this->id ][ $key ] : '';
	}
}
class WC_Order {
	private $id;
	private $items = [];
	public function __construct( $id, array $items ) {
		$this->id = $id;
		foreach ( $items as $item_id => $product_id ) {
			$this->items[ $item_id ] = new WC_Order_Item_Product( $item_id, $product_id );
		}
	}
	public function get_id() { return $this->id; }
	public function get_items( $type = 'line_item' ) { return $this->items; }
}

// Products 501–503 are supplier (EverythingAquatic) medications; 601 is a fish.
function fishotel_is_ea_fulfilled_product( $product_id, $variation_id = 0 ) {
	return in_array( (int) $product_id, [ 501, 502, 503 ], true );
}
$GLOBALS['orders'] = [
	7001 => new WC_Order( 7001, [ 9001 => 501, 9002 => 502, 9003 => 503, 9004 => 601 ] ),
	7002 => new WC_Order( 7002, [ 9011 => 501, 9012 => 601 ] ),
	// A combined order: its own copied lines, and two source orders.
	7100 => new WC_Order( 7100, [ 9150 => 501 ] ),
	7101 => new WC_Order( 7101, [ 9101 => 501, 9102 => 601 ] ),
	7102 => new WC_Order( 7102, [ 9103 => 502 ] ),
	// Another customer's order, not in the combined box.
	7103 => new WC_Order( 7103, [ 9104 => 501 ] ),
];
function wc_get_order( $id ) {
	return isset( $GLOBALS['orders'][ (int) $id ] ) ? $GLOBALS['orders'][ (int) $id ] : false;
}
function fishotel_is_fulfillment( $order ) { return $order instanceof WC_Order && 7100 === $order->get_id(); }
function fishotel_fulfillment_get_sources( $order ) { return 7100 === $order->get_id() ? [ 7101, 7102 ] : []; }

function status( $item_id ) {
	return isset( $GLOBALS['item_meta'][ $item_id ]['_fishotel_ea_status'] ) ? $GLOBALS['item_meta'][ $item_id ]['_fishotel_ea_status'] : null;
}
function status_at( $item_id ) {
	return isset( $GLOBALS['item_meta'][ $item_id ]['_fishotel_ea_status_at'] ) ? $GLOBALS['item_meta'][ $item_id ]['_fishotel_ea_status_at'] : null;
}
function set_status( $item_id, $status, $at ) {
	$GLOBALS['item_meta'][ $item_id ] = [ '_fishotel_ea_status' => $status, '_fishotel_ea_status_at' => $at ];
}
function reset_meta() {
	$GLOBALS['item_meta'] = [];
	$GLOBALS['writes']    = 0;
}
$waiting = [ 'label_cost' => '12.50', 'label_source' => 'EverythingAquatic', 'date' => '2026-12-16 10:15:00', 'by' => 1 ];

require_once dirname( __DIR__ ) . '/inc/order-fulfillment/class-fishotel-ea-status.php';
FisHotel_EA_Status::init();

/** Run a hook the way WordPress would: the callback with the registered number of arguments. */
function fire( $hook, array $args ) {
	if ( ! isset( $GLOBALS['actions'][ $hook ] ) ) {
		return false;
	}
	list( $callback, , $count ) = $GLOBALS['actions'][ $hook ];
	call_user_func_array( $callback, array_slice( $args, 0, $count ) );
	return true;
}

echo "The two hooks\n";
check( 'fst_waiting_cost_saved is hooked with its three arguments', isset( $GLOBALS['actions']['fst_waiting_cost_saved'] ) && 3 === $GLOBALS['actions']['fst_waiting_cost_saved'][2] );
check( 'fst_tracking_added is hooked with its three arguments', isset( $GLOBALS['actions']['fst_tracking_added'] ) && 3 === $GLOBALS['actions']['fst_tracking_added'][2] );
check( 'both name methods of the class', isset( $GLOBALS['actions']['fst_waiting_cost_saved'], $GLOBALS['actions']['fst_tracking_added'] )
	&& is_callable( $GLOBALS['actions']['fst_waiting_cost_saved'][0] ) && is_callable( $GLOBALS['actions']['fst_tracking_added'][0] ) );

echo "\nA cost saved: Not Sent becomes Sent\n";
reset_meta();
set_status( 9002, 'sent', '2026-12-10 08:00:00' );
set_status( 9003, 'confirmed', '2026-12-11 09:00:00' );
fire( 'fst_waiting_cost_saved', [ 7001, $waiting, null ] );
check( 'a line with no status yet (Not Sent) is Sent', 'sent' === status( 9001 ), (string) status( 9001 ) );
check( 'with the time', '2026-12-16 10:15:00' === status_at( 9001 ), (string) status_at( 9001 ) );
check( 'a Sent line keeps its status and its time', 'sent' === status( 9002 ) && '2026-12-10 08:00:00' === status_at( 9002 ) );
check( 'a Confirmed line keeps its status and its time', 'confirmed' === status( 9003 ) && '2026-12-11 09:00:00' === status_at( 9003 ) );
check( 'the fish line never gets the meta', null === status( 9004 ) && null === status_at( 9004 ) );
check( 'another order is untouched', null === status( 9011 ) );

reset_meta();
set_status( 9001, 'not_sent', '2026-12-09 07:00:00' );
fire( 'fst_waiting_cost_saved', [ 7001, $waiting, $waiting ] );
check( 'a stored Not Sent moves too (a changed cost)', 'sent' === status( 9001 ) && '2026-12-16 10:15:00' === status_at( 9001 ) );

reset_meta();
set_status( 9001, 'something-else', '2026-12-09 07:00:00' );
fire( 'fst_waiting_cost_saved', [ 7001, $waiting, null ] );
check( 'a status the panel reads as Not Sent moves to Sent', 'sent' === status( 9001 ) );

echo "\nA cost removed: nothing changes\n";
reset_meta();
set_status( 9002, 'sent', '2026-12-10 08:00:00' );
fire( 'fst_waiting_cost_saved', [ 7001, null, $waiting ] );
check( 'no line is written', 0 === $GLOBALS['writes'], (string) $GLOBALS['writes'] );
check( 'Not Sent stays Not Sent, Sent stays Sent', null === status( 9001 ) && 'sent' === status( 9002 ) );

echo "\nA combined order: its source orders' supplier lines\n";
reset_meta();
fire( 'fst_waiting_cost_saved', [ 7100, $waiting, null ] );
check( 'the first source order\'s supplier line is Sent', 'sent' === status( 9101 ) );
check( 'the second source order\'s supplier line is Sent', 'sent' === status( 9103 ) );
check( 'the source order\'s fish line is not touched', null === status( 9102 ) );
check( 'the combined order\'s own copied line is not touched (the panel lists the sources)', null === status( 9150 ) );
check( 'another customer\'s order is not touched', null === status( 9104 ) );

echo "\nNothing to act on\n";
reset_meta();
fire( 'fst_waiting_cost_saved', [ 999999, $waiting, null ] );
fire( 'fst_waiting_cost_saved', [ 0, $waiting, null ] );
fire( 'fst_waiting_cost_saved', [ 'abc', $waiting, null ] );
fire( 'fst_waiting_cost_saved', [ 7001, 'not an array', null ] );
check( 'an order that does not exist, or no cost array: nothing written', 0 === $GLOBALS['writes'], (string) $GLOBALS['writes'] );

echo "\nTracking added: the lines in the box are Confirmed\n";
reset_meta();
set_status( 9001, 'sent', '2026-12-10 08:00:00' );
set_status( 9002, 'sent', '2026-12-10 08:00:00' );
fire( 'fst_tracking_added', [ [ [ 'order_id' => 7001, 'shipment_id' => 41, 'tracking_number' => '1ZTEST0000000001', 'line_item_ids' => [ 9001 ] ] ], [], [] ] );
check( 'the ticked supplier line is Confirmed', 'confirmed' === status( 9001 ) );
check( 'with the time', '2026-12-16 10:15:00' === status_at( 9001 ) );
check( 'the supplier line not in this box (a backorder) stays Sent, with its time', 'sent' === status( 9002 ) && '2026-12-10 08:00:00' === status_at( 9002 ) );

reset_meta();
set_status( 9001, 'sent', '2026-12-10 08:00:00' );
set_status( 9003, 'confirmed', '2026-12-11 09:00:00' );
fire( 'fst_tracking_added', [ [ [ 'order_id' => 7001, 'shipment_id' => 42, 'tracking_number' => '1ZTEST0000000002', 'line_item_ids' => null ] ], [], [] ] );
check( 'a row that covers the whole order: every supplier line is Confirmed', 'confirmed' === status( 9001 ) && 'confirmed' === status( 9002 ) );
check( 'Not Sent jumps to Confirmed with the time', '2026-12-16 10:15:00' === status_at( 9002 ) );
check( 'an already Confirmed line keeps its old time', '2026-12-11 09:00:00' === status_at( 9003 ) );
check( 'the fish line never gets the meta', null === status( 9004 ) );

reset_meta();
fire( 'fst_tracking_added', [ [
	[ 'order_id' => 7101, 'shipment_id' => 43, 'tracking_number' => '1ZTEST0000000003', 'line_item_ids' => [ 9101, 9102 ] ],
	[ 'order_id' => 7102, 'shipment_id' => 44, 'tracking_number' => '1ZTEST0000000003', 'line_item_ids' => null ],
], [], [] ] );
check( 'two rows of two source orders: both supplier lines Confirmed', 'confirmed' === status( 9101 ) && 'confirmed' === status( 9103 ) );
check( 'the fish line in the box gets no meta', null === status( 9102 ) );
check( 'the combined order\'s own line and another order are not touched', null === status( 9150 ) && null === status( 9104 ) );

reset_meta();
fire( 'fst_tracking_added', [ [ [ 'order_id' => 7001, 'shipment_id' => 45, 'tracking_number' => '1ZTEST0000000004', 'line_item_ids' => [ 9104, '9011' ] ] ], [], [] ] );
check( 'ids that are lines of other orders are left alone', null === status( 9104 ) && null === status( 9011 ) && 0 === $GLOBALS['writes'] );

reset_meta();
fire( 'fst_tracking_added', [ [ [ 'order_id' => 7002, 'shipment_id' => 46, 'tracking_number' => '1ZTEST0000000005', 'line_item_ids' => [ '9011' ] ] ], [], [] ] );
check( 'an id sent as text is read as the number', 'confirmed' === status( 9011 ) );

echo "\nNothing moves backward\n";
reset_meta();
set_status( 9001, 'confirmed', '2026-12-11 09:00:00' );
fire( 'fst_waiting_cost_saved', [ 7001, $waiting, null ] );
check( 'a cost saved after Confirmed leaves it Confirmed, with its time', 'confirmed' === status( 9001 ) && '2026-12-11 09:00:00' === status_at( 9001 ) );

echo "\nA box removed, its cost waiting again (ShipTracker 1.10.2 fires fst_waiting_cost_saved with before = null)\n";
reset_meta();
set_status( 9001, 'confirmed', '2026-12-11 09:00:00' );
set_status( 9002, 'confirmed', '2026-12-11 09:00:00' );
set_status( 9003, 'sent', '2026-12-10 08:00:00' );
fire( 'fst_waiting_cost_saved', [ 7001, $waiting, null ] );
check( 'Confirmed lines are not moved back: status and time kept', 'confirmed' === status( 9001 ) && 'confirmed' === status( 9002 ) && '2026-12-11 09:00:00' === status_at( 9001 ) );
check( 'a Sent line keeps its status and time', 'sent' === status( 9003 ) && '2026-12-10 08:00:00' === status_at( 9003 ) );

echo "\nBad input changes nothing\n";
reset_meta();
fire( 'fst_tracking_added', [ 'not rows', [], [] ] );
fire( 'fst_tracking_added', [ [ 'not a row', [ 'shipment_id' => 3 ], [ 'order_id' => 999999, 'line_item_ids' => null ], [ 'order_id' => 7001, 'line_item_ids' => 'all' ] ], [], [] ] );
check( 'no line written', 0 === $GLOBALS['writes'], (string) $GLOBALS['writes'] );

echo "\n" . ( $failures ? "$failures FAILED\n" : "all passed\n" );
exit( $failures ? 1 : 0 );
