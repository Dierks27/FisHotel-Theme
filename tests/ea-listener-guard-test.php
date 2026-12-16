<?php
/**
 * The theme's two ShipTracker listeners never throw at ShipTracker's caller
 * (theme 1.36.2, round 2). fst_waiting_cost_saved and fst_tracking_added
 * run inside ShipTracker's save; whatever goes wrong in them is caught
 * (\Throwable), written to WooCommerce's log (source fishotel-ea-status) and
 * nothing is printed. A line that can be moved before the failure keeps its
 * move; nothing else changes.
 *
 *   php tests/ea-listener-guard-test.php
 *
 * Loads inc/order-fulfillment/class-fishotel-ea-status.php against
 * stand-ins for WordPress and WooCommerce. No WordPress, no database. All
 * orders and items here are invented.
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
$GLOBALS['item_meta'] = [];
$GLOBALS['logged']    = [];

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['actions'][ $hook ] = [ $callback, $priority, $args ];
}
function add_filter() {}
function __( $text, $domain = '' ) { return $text; }
function current_time( $type ) { return '2026-12-16 10:15:00'; }
function wc_update_order_item_meta( $item_id, $key, $value ) {
	if ( 9666 === (int) $item_id ) {
		throw new RuntimeException( 'item meta table is gone' );
	}
	$GLOBALS['item_meta'][ (int) $item_id ][ $key ] = $value;
	return true;
}
class Test_Logger {
	public function error( $message, $context = [] ) {
		$GLOBALS['logged'][] = [ 'error', $message, $context ];
	}
	public function log( $level, $message, $context = [] ) {
		$GLOBALS['logged'][] = [ $level, $message, $context ];
	}
}
function wc_get_logger() { return new Test_Logger(); }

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
function fishotel_is_ea_fulfilled_product( $product_id, $variation_id = 0 ) {
	return 501 === (int) $product_id;
}
$GLOBALS['orders'] = [
	7001 => new WC_Order( 7001, [ 9001 => 501, 9666 => 501, 9002 => 501 ] ),
];
function wc_get_order( $id ) {
	if ( 7666 === (int) $id ) {
		throw new Error( 'the order store failed' ); // An Error, not an Exception.
	}
	return isset( $GLOBALS['orders'][ (int) $id ] ) ? $GLOBALS['orders'][ (int) $id ] : false;
}
function fishotel_is_fulfillment( $order ) { return false; }
function fishotel_fulfillment_get_sources( $order ) { return []; }

require_once dirname( __DIR__ ) . '/inc/order-fulfillment/class-fishotel-ea-status.php';
FisHotel_EA_Status::init();

/** Run a hook the way ShipTracker's caller would; what reaches it comes back. */
function fire( $hook, array $args ) {
	list( $callback, , $count ) = $GLOBALS['actions'][ $hook ];
	ob_start();
	$thrown = null;
	try {
		call_user_func_array( $callback, array_slice( $args, 0, $count ) );
	} catch ( \Throwable $e ) {
		$thrown = $e;
	}
	$printed = ob_get_clean();
	return [ $thrown, $printed ];
}
$waiting = [ 'label_cost' => '12.50', 'label_source' => 'EverythingAquatic', 'date' => '2026-12-16 10:15:00', 'by' => 1 ];

echo "fst_waiting_cost_saved\n";
$GLOBALS['logged'] = [];
list( $thrown, $printed ) = fire( 'fst_waiting_cost_saved', [ 7666, $waiting, null ] );
check( 'an Error inside (the order store) does not reach the caller', null === $thrown, $thrown ? get_class( $thrown ) . ': ' . $thrown->getMessage() : '' );
check( 'nothing is printed', '' === $printed, $printed );
check( 'it is written to the log once', 1 === count( $GLOBALS['logged'] ), (string) count( $GLOBALS['logged'] ) );
$entry = isset( $GLOBALS['logged'][0] ) ? $GLOBALS['logged'][0] : [ '', '', [] ];
check( 'as an error, under source fishotel-ea-status', 'error' === $entry[0] && isset( $entry[2]['source'] ) && 'fishotel-ea-status' === $entry[2]['source'], json_encode( $entry ) );
check( 'naming the hook, the order and what went wrong', false !== strpos( $entry[1], 'fst_waiting_cost_saved' ) && false !== strpos( $entry[1], '7666' ) && false !== strpos( $entry[1], 'the order store failed' ), $entry[1] );

$GLOBALS['logged']    = [];
$GLOBALS['item_meta'] = [];
list( $thrown, $printed ) = fire( 'fst_waiting_cost_saved', [ 7001, $waiting, null ] );
check( 'an exception writing one line does not reach the caller', null === $thrown );
check( 'nothing is printed', '' === $printed, $printed );
check( 'the line before it was moved (Sent)', isset( $GLOBALS['item_meta'][9001]['_fishotel_ea_status'] ) && 'sent' === $GLOBALS['item_meta'][9001]['_fishotel_ea_status'] );
check( 'logged once', 1 === count( $GLOBALS['logged'] ) && false !== strpos( $GLOBALS['logged'][0][1], 'item meta table is gone' ) );

echo "\nfst_tracking_added\n";
$GLOBALS['logged'] = [];
list( $thrown, $printed ) = fire( 'fst_tracking_added', [ [ [ 'order_id' => 7666, 'shipment_id' => 41, 'tracking_number' => '1ZTEST0000000041', 'line_item_ids' => null ] ], [], [] ] );
check( 'an Error inside does not reach the caller', null === $thrown, $thrown ? get_class( $thrown ) . ': ' . $thrown->getMessage() : '' );
check( 'nothing is printed', '' === $printed, $printed );
check( 'logged once, naming the hook', 1 === count( $GLOBALS['logged'] ) && false !== strpos( $GLOBALS['logged'][0][1], 'fst_tracking_added' ), json_encode( $GLOBALS['logged'] ) );

$GLOBALS['logged']    = [];
$GLOBALS['item_meta'] = [];
list( $thrown, $printed ) = fire( 'fst_tracking_added', [ [ [ 'order_id' => 7001, 'shipment_id' => 42, 'tracking_number' => '1ZTEST0000000042', 'line_item_ids' => null ] ], [], [] ] );
check( 'an exception writing a line does not reach the caller', null === $thrown );
check( 'the line before it was Confirmed', isset( $GLOBALS['item_meta'][9001]['_fishotel_ea_status'] ) && 'confirmed' === $GLOBALS['item_meta'][9001]['_fishotel_ea_status'] );

echo "\nWithout a failure nothing is logged\n";
$GLOBALS['logged']    = [];
$GLOBALS['orders'][7002] = new WC_Order( 7002, [ 9011 => 501 ] );
fire( 'fst_waiting_cost_saved', [ 7002, $waiting, null ] );
fire( 'fst_tracking_added', [ [ [ 'order_id' => 7002, 'shipment_id' => 43, 'tracking_number' => '1ZTEST0000000043', 'line_item_ids' => null ] ], [], [] ] );
check( 'no log entry', 0 === count( $GLOBALS['logged'] ) );
check( 'the line moved as before (Confirmed)', 'confirmed' === $GLOBALS['item_meta'][9011]['_fishotel_ea_status'] );

echo "\n" . ( $failures ? "$failures FAILED\n" : "all passed\n" );
exit( $failures ? 1 : 0 );
