<?php
/**
 * Local pickup (theme v1.33.0): "Collected — complete the order", the
 * hook that marks a pickup completed any other way, and hiding
 * ShipTracker's "FisHotel Pickup" side box. Runs the real
 * inc/order-fulfillment/pickup.php against the stand-ins of
 * tests/lib/pickup-stubs.php and a stand-in for ShipTracker's public
 * service. No WordPress, no database.
 *
 *   php tests/pickup-collected-test.php
 *   php tests/pickup-collected-test.php --batch=yes   (the Batch plugin answers "is it a pickup?")
 *
 * ShipTracker's service is FisHotel_ShipTracker::instance()->order
 * ->set_ship_mode( $order_id, $args ): the same in 1.9.18 and 1.10.x
 * (it returns an array, or a WP_Error with the reason). Collected:
 *   - calls it with mode `local` and the packing exactly as the box sent
 *     it, and with NO date (the service then stamps now, in the site's
 *     time zone);
 *   - when it answers with an error, shows that message and does not
 *     complete the order;
 *   - otherwise completes the order with the note "Local pickup collected.";
 *   - is for a paid (Processing) pickup only: not an unpaid one, not a
 *     finished one, not a shipped order, not a combined box;
 *   - works with ShipTracker switched off: the order is completed, nothing
 *     is marked.
 * A pickup set to Completed any other way gets the same mark, without
 * packing; if ShipTracker refuses, an order note says so and nothing else
 * happens. A shipped order is never touched.
 *
 * Every order, customer and price here is invented.
 *
 * @package FisHotel
 */

require __DIR__ . '/lib/pickup-stubs.php';

$theme      = dirname( __DIR__ );
$with_batch = in_array( '--batch=yes', $argv, true );

// ── The parent also runs itself once with the Batch plugin's helpers there.
if ( ! $with_batch && ! in_array( '--no-child', $argv, true ) && function_exists( 'exec' ) ) {
	$GLOBALS['fh_child'] = [ 'out' => [], 'code' => 1 ];
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --batch=yes 2>&1', $GLOBALS['fh_child']['out'], $GLOBALS['fh_child']['code'] );
}

if ( $with_batch ) {
	// The Batch plugin (10.39): its answer wins over the theme's own reading.
	$GLOBALS['fh_batch_pickups'] = [];
	function fishotel_is_pickup_order( $order ) { return in_array( $order->get_id(), $GLOBALS['fh_batch_pickups'], true ); }
	function fishotel_pickup_date( $order ) { return '2026-12-12'; }
}

/* ---- ShipTracker's public service ----------------------------------- */

class FH_ST_Order_Service {
	public $calls = [];
	public $error = null; // a WP_Error to answer with
	public function set_ship_mode( $order_id, array $args ) {
		$this->calls[] = [ $order_id, $args ];
		if ( $this->error ) {
			return $this->error;
		}
		$order = wc_get_order( $order_id );
		$order->log[] = [ 'set_ship_mode', $args ];
		$order->update_meta_data( '_fst_ship_mode', $args['mode'] );
		$order->save();
		return [ 'message' => 'Marked as a local pickup.', 'order_id' => $order_id, 'mode' => 'local' ];
	}
}
final class FisHotel_ShipTracker {
	public static $plugin = null;
	public $order         = null;
	public static function instance() { return self::$plugin; }
}
/** Switch ShipTracker on (a fresh service) or off; returns the service. */
function shiptracker( $on = true ) {
	if ( ! $on ) {
		FisHotel_ShipTracker::$plugin = null;
		return null;
	}
	FisHotel_ShipTracker::$plugin        = new FisHotel_ShipTracker();
	FisHotel_ShipTracker::$plugin->order = new FH_ST_Order_Service();
	return FisHotel_ShipTracker::$plugin->order;
}

/* ---- wp-admin's request helpers ------------------------------------- */

class FH_Json extends Exception {
	public $success;
	public $data;
	public $status;
	public function __construct( $success, $data, $status ) {
		parent::__construct( 'json' );
		$this->success = $success;
		$this->data    = $data;
		$this->status  = $status;
	}
}
function wp_send_json_success( $data = null, $status = 200 ) { throw new FH_Json( true, $data, $status ); }
function wp_send_json_error( $data = null, $status = 200 ) { throw new FH_Json( false, $data, $status ); }
$GLOBALS['fh_nonce_checked'] = [];
function check_ajax_referer( $action, $arg = false, $die = true ) {
	$GLOBALS['fh_nonce_checked'][] = $action;
	if ( ! $GLOBALS['fh_nonce_ok'] ) {
		throw new FH_Json( false, 'bad nonce', 403 );
	}
	return 1;
}
function fishotel_is_fulfillment( $order ) { return $order instanceof WC_Order && '1' === (string) $order->get_meta( '_fishotel_is_fulfillment' ); }

if ( file_exists( $theme . '/inc/order-fulfillment/pickup.php' ) ) {
	require_once $theme . '/inc/order-fulfillment/pickup.php';
}
if ( ! class_exists( 'FisHotel_Theme_Pickup' ) ) {
	check( 'inc/order-fulfillment/pickup.php defines FisHotel_Theme_Pickup', false );
	finish();
}

// The status hook is on WooCommerce's "became Completed" action.
FisHotel_Theme_Pickup::init();
foreach ( $GLOBALS['fh_hooks'] as $hook ) {
	if ( 'woocommerce_order_status_completed' === $hook[0] ) {
		$GLOBALS['fh_status_hooks'][] = $hook[1];
	}
}
function hooked( $name ) {
	return array_values( array_filter( $GLOBALS['fh_hooks'], static function ( $h ) use ( $name ) { return $h[0] === $name; } ) );
}
/** Press the button: what the browser gets back. */
function press( array $post ) {
	$_POST = $post;
	try {
		FisHotel_Theme_Pickup::ajax_collected();
	} catch ( FH_Json $e ) {
		$_POST = [];
		return [ 'success' => $e->success, 'data' => $e->data, 'status' => $e->status ];
	}
	$_POST = [];
	return null;
}
function mark( $id ) { return (string) wc_get_order( $id )->get_meta( '_fst_ship_mode' ); }
function status( $id ) { return wc_get_order( $id )->get_status(); }

if ( $with_batch ) {
	echo "With the Batch plugin there\n";
	// Batch says 6201 is a pickup although nothing on the order says so, and 6202 is not although its line says so.
	fh_order( 6201, 'ship' );
	fh_order( 6202, 'pickup-line' );
	$GLOBALS['fh_batch_pickups'] = [ 6201 ];
	check( 'the Batch plugin\'s answer is the theme\'s answer: yes', true === fishotel_theme_is_pickup_order( wc_get_order( 6201 ) ) );
	check( 'the Batch plugin\'s answer is the theme\'s answer: no', false === fishotel_theme_is_pickup_order( wc_get_order( 6202 ) ) );
	check( 'the pickup day is the Batch plugin\'s too', '2026-12-12' === fishotel_theme_pickup_date( wc_get_order( 6201 ) ) );
	$st = shiptracker();
	$r  = FisHotel_Theme_Pickup::collect( 6201 );
	check( 'Collected goes by it', true === $r['ok'] && 'completed' === status( 6201 ) && 1 === count( $st->calls ) );
	finish();
}

echo "Is it a pickup? (the theme's own reading, without the Batch plugin)\n";
check( 'the marker _fishotel_pickup = 1', true === fishotel_theme_is_pickup_order( fh_order( 6001, 'pickup-mark' ) ) );
// Review (nothing else changed), finding 1: without the Batch plugin (or with 10.38) a bare Local pickup line
// made an existing order a pickup in the theme the moment it was installed. Only Batch 10.39, switched on,
// says such an order is a pickup (its fishotel_is_pickup_order(), above); the theme alone reads the marker.
check( 'a Local pickup shipping line alone: NOT a pickup without the Batch plugin (as theme 1.32.1)', false === fishotel_theme_is_pickup_order( fh_order( 6002, 'pickup-line' ) ) );
check( 'the block checkout\'s pickup line alone: not either', false === fishotel_theme_is_pickup_order( fh_order( 6003, 'pickup-block' ) ) );
check( 'a shipped order: no', false === fishotel_theme_is_pickup_order( fh_order( 6004, 'ship' ) ) );
check( 'a marker of 0 or "yes" is not the marker', false === fishotel_theme_is_pickup_order( fh_order( 6005, 'ship', [ 'meta' => [ '_fishotel_pickup' => '0' ] ] ) ) && false === fishotel_theme_is_pickup_order( fh_order( 6006, 'ship', [ 'meta' => [ '_fishotel_pickup' => 'yes' ] ] ) ) );
check( 'an order id is looked up', true === fishotel_theme_is_pickup_order( 6001 ) && false === fishotel_theme_is_pickup_order( 6004 ) );
check( 'nothing, or an id that is no order: no', false === fishotel_theme_is_pickup_order( null ) && false === fishotel_theme_is_pickup_order( 999999 ) );
check( 'the pickup day is the order\'s _fishotel_pickup_date', '2026-12-05' === fishotel_theme_pickup_date( fh_order( 6007, 'pickup' ) ) );
check( 'no day, or something that is not a date: none', '' === fishotel_theme_pickup_date( wc_get_order( 6001 ) ) && '' === fishotel_theme_pickup_date( fh_order( 6008, 'pickup', [ 'meta' => [ '_fishotel_pickup_date' => 'soon' ] ] ) ) );

echo "\nCollected on a paid pickup\n";
$st        = shiptracker();
$order     = fh_order( 6101, 'pickup' );
$materials = '{"lines":[{"supply_id":3,"qty":"4"}],"foam_cost":"0.00","paper_cost":"0.00"}';
$result    = FisHotel_Theme_Pickup::collect( 6101, [ 'materials' => $materials ] );
check( 'it succeeds', true === $result['ok'], json_encode( $result ) );
check( 'ShipTracker\'s service is called once, for this order', 1 === count( $st->calls ) && 6101 === $st->calls[0][0] );
check( 'with mode "local" and the packing exactly as sent', isset( $st->calls[0][1]['mode'], $st->calls[0][1]['materials'] ) && 'local' === $st->calls[0][1]['mode'] && $materials === $st->calls[0][1]['materials'], json_encode( $st->calls ) );
check( 'and with no date: ShipTracker stamps now, in the site\'s time zone', ! array_key_exists( 'date', $st->calls[0][1] ) && [ 'materials', 'mode' ] === fh_sorted_keys( $st->calls[0][1] ), json_encode( array_keys( $st->calls[0][1] ) ) );
check( 'the order is Completed', 'completed' === status( 6101 ) );
check( 'with the note "Local pickup collected."', in_array( 'Local pickup collected.', $order->notes, true ), json_encode( $order->notes ) );
check( 'marked first, completed second', [ 'set_ship_mode', 'update_status' ] === array_column( $order->log, 0 ), json_encode( array_column( $order->log, 0 ) ) );
check( 'the "became Completed" hook did not mark it a second time', 1 === count( $st->calls ) );
function fh_sorted_keys( array $a ) { $k = array_keys( $a ); sort( $k ); return $k; }

$st = shiptracker();
fh_order( 6102, 'pickup' );
FisHotel_Theme_Pickup::collect( 6102 );
check( 'with no packing sent, none is passed (ShipTracker then leaves the packing alone)', 1 === count( $st->calls ) && [ 'mode' => 'local' ] === $st->calls[0][1], json_encode( $st->calls ) );
$st = shiptracker();
fh_order( 6103, 'pickup-mark' );
check( 'a pickup made by hand (the marker, no shipping line) can be collected too', true === FisHotel_Theme_Pickup::collect( 6103 )['ok'] && 'completed' === status( 6103 ) && 'local' === mark( 6103 ) );
$st = shiptracker();
fh_order( 6104, 'pickup-line' );
check( 'an order with only a Local pickup line (no Batch answer) is not collected: nothing marked, not completed', false === FisHotel_Theme_Pickup::collect( 6104 )['ok'] && 'processing' === status( 6104 ) && [] === $st->calls );

echo "\nShipTracker refuses\n";
$st        = shiptracker();
$st->error = new WP_Error( 'fst_order_has_shipments', 'This order has a label of its own. Remove its tracking first.' );
$order     = fh_order( 6111, 'pickup' );
$result    = FisHotel_Theme_Pickup::collect( 6111, [ 'materials' => $materials ] );
check( 'its message is the answer', false === $result['ok'] && 'This order has a label of its own. Remove its tracking first.' === $result['message'], json_encode( $result ) );
check( 'the order is NOT completed', 'processing' === status( 6111 ) );
check( 'nothing was written to it: no note, no status change', [] === $order->notes && [] === $order->log );
$st->error = new WP_Error( 'fst_invalid_ship_mode', 'Other orders went in this order\'s box, so it cannot be a local pickup.' );
check( 'the same for "other orders went in this order\'s box"', 'Other orders went in this order\'s box, so it cannot be a local pickup.' === FisHotel_Theme_Pickup::collect( 6111 )['message'] && 'processing' === status( 6111 ) );
$st->error = new WP_Error( 'fst_invalid_materials', 'Unknown supply.' );
check( 'and for an unknown supply in the packing', 'Unknown supply.' === FisHotel_Theme_Pickup::collect( 6111, [ 'materials' => '{"lines":[{"supply_id":999,"qty":"1"}]}' ] )['message'] && 'processing' === status( 6111 ) );

echo "\nWho it is for\n";
$st = shiptracker();
fh_order( 6121, 'pickup', [ 'status' => 'on-hold' ] );
$result = FisHotel_Theme_Pickup::collect( 6121 );
check( 'an unpaid (on-hold) pickup: refused, "not paid yet"', false === $result['ok'] && false !== stripos( $result['message'], 'not paid yet' ) && 'on-hold' === status( 6121 ), json_encode( $result ) );
fh_order( 6122, 'pickup', [ 'status' => 'completed' ] );
fh_order( 6123, 'pickup', [ 'status' => 'cancelled' ] );
check( 'a completed or cancelled pickup: refused, nothing changes', false === FisHotel_Theme_Pickup::collect( 6122 )['ok'] && false === FisHotel_Theme_Pickup::collect( 6123 )['ok'] && 'cancelled' === status( 6123 ) );
$shipped = fh_order( 6124, 'ship' );
$result  = FisHotel_Theme_Pickup::collect( 6124 );
check( 'a shipped order: refused, untouched', false === $result['ok'] && 'processing' === status( 6124 ) && [] === $shipped->notes && [] === $shipped->log && '' === mark( 6124 ), json_encode( $result ) );
fh_order( 6125, 'pickup-mark', [ 'meta' => [ '_fishotel_pickup' => '1', '_fishotel_is_fulfillment' => '1' ], 'status' => 'processing' ] );
check( 'a combined box: refused', false === FisHotel_Theme_Pickup::collect( 6125 )['ok'] && 'processing' === status( 6125 ) );
check( 'an order that does not exist: refused', false === FisHotel_Theme_Pickup::collect( 999999 )['ok'] );
check( 'ShipTracker was not asked in any of these', [] === $st->calls, json_encode( $st->calls ) );

echo "\nShipTracker switched off\n";
shiptracker( false );
$order  = fh_order( 6131, 'pickup' );
$result = FisHotel_Theme_Pickup::collect( 6131, [ 'materials' => $materials ] );
check( 'the order is completed all the same', true === $result['ok'] && 'completed' === status( 6131 ) && in_array( 'Local pickup collected.', $order->notes, true ) );
check( 'nothing is marked', '' === mark( 6131 ) );
// An older ShipTracker: the plugin is there, the service is not.
FisHotel_ShipTracker::$plugin        = new FisHotel_ShipTracker();
FisHotel_ShipTracker::$plugin->order = new stdClass();
fh_order( 6132, 'pickup' );
check( 'a ShipTracker without the service: the same', true === FisHotel_Theme_Pickup::collect( 6132 )['ok'] && 'completed' === status( 6132 ) );

echo "\nThe button's request (wp-admin: action fishotel_pickup_collected)\n";
check( 'the action is registered for signed-in staff only', 1 === count( hooked( 'wp_ajax_fishotel_pickup_collected' ) ) && [] === hooked( 'wp_ajax_nopriv_fishotel_pickup_collected' ) );
$st = shiptracker();
fh_order( 6141, 'pickup' );
$answer = press( [ 'order_id' => '6141', 'nonce' => 'n', 'materials' => $materials ] );
check( 'it answers with success and a message', is_array( $answer ) && true === $answer['success'] && ! empty( $answer['data']['message'] ), json_encode( $answer ) );
check( 'the nonce checked is this order\'s own', in_array( 'fishotel_pickup_collected_6141', $GLOBALS['fh_nonce_checked'], true ), json_encode( $GLOBALS['fh_nonce_checked'] ) );
check( 'the packing posted is what ShipTracker got', 'completed' === status( 6141 ) && $materials === $st->calls[0][1]['materials'] );
fh_order( 6142, 'pickup' );
press( [ 'order_id' => '6142', 'nonce' => 'n', 'date' => '2026-01-01', 'mode' => 'with_order', 'with_order_id' => '6141' ] );
check( 'a posted date, mode or other order is ignored', [ 'mode' => 'local' ] === $st->calls[1][1], json_encode( $st->calls[1][1] ) );
$st->error = new WP_Error( 'fst_order_has_shipments', 'This order has a label of its own. Remove its tracking first.' );
fh_order( 6143, 'pickup' );
$answer = press( [ 'order_id' => '6143', 'nonce' => 'n' ] );
check( 'ShipTracker\'s refusal is sent back as the error', false === $answer['success'] && 'This order has a label of its own. Remove its tracking first.' === $answer['data'] && 'processing' === status( 6143 ), json_encode( $answer ) );
$st->error = null;
$GLOBALS['fh_caps']['edit_shop_orders'] = false;
fh_order( 6144, 'pickup' );
$answer = press( [ 'order_id' => '6144', 'nonce' => 'n' ] );
check( 'someone who may not edit orders: refused (403), nothing done', false === $answer['success'] && 403 === $answer['status'] && 'processing' === status( 6144 ) );
$GLOBALS['fh_caps']['edit_shop_orders'] = true;
$GLOBALS['fh_nonce_ok']                 = false;
$answer                                 = press( [ 'order_id' => '6144', 'nonce' => 'x' ] );
check( 'a wrong nonce: refused, nothing done', false === $answer['success'] && 'processing' === status( 6144 ) );
$GLOBALS['fh_nonce_ok'] = true;

echo "\nA pickup set to Completed any other way (the orders list, the status box)\n";
$st    = shiptracker();
$order = fh_order( 6151, 'pickup' );
$order->update_status( 'completed' );
check( 'ShipTracker is asked for the same mark, without packing and without a date', 1 === count( $st->calls ) && [ 6151, [ 'mode' => 'local' ] ] === $st->calls[0], json_encode( $st->calls ) );
check( 'the order is marked', 'local' === mark( 6151 ) );
$st    = shiptracker();
$order = fh_order( 6152, 'pickup', [ 'meta' => [ '_fishotel_pickup' => '1', '_fst_ship_mode' => 'local' ] ] );
$order->update_status( 'completed' );
check( 'an order already marked is not marked again (its day and packing stay)', [] === $st->calls );
$st        = shiptracker();
$st->error = new WP_Error( 'fst_order_has_shipments', 'This order has a label of its own. Remove its tracking first.' );
$order     = fh_order( 6153, 'pickup' );
$order->update_status( 'completed' );
check( 'ShipTracker refuses: the order stays Completed', 'completed' === status( 6153 ) && '' === mark( 6153 ) );
$said = array_values( array_filter( $order->notes, static function ( $n ) { return false !== strpos( $n, 'This order has a label of its own. Remove its tracking first.' ); } ) );
check( 'and one order note says why — nothing else happens', 1 === count( $said ) && 1 === count( $order->notes ) && [ 'update_status' ] === array_column( $order->log, 0 ), json_encode( $order->notes ) );
$st      = shiptracker();
$shipped = fh_order( 6154, 'ship' );
$shipped->update_status( 'completed' );
check( 'a shipped order set to Completed: ShipTracker is not asked, nothing is written', [] === $st->calls && [] === $shipped->notes && '' === mark( 6154 ) );
$wrapper = fh_order( 6155, 'pickup-mark', [ 'meta' => [ '_fishotel_pickup' => '1', '_fishotel_is_fulfillment' => '1' ] ] );
$wrapper->update_status( 'completed' );
check( 'a combined box set to Completed: not asked either', [] === $st->calls );
shiptracker( false );
$order = fh_order( 6156, 'pickup' );
$order->update_status( 'completed' );
check( 'ShipTracker switched off: nothing happens, no note', [] === $order->notes && 'completed' === status( 6156 ) );

echo "\nShipTracker's \"FisHotel Pickup\" side box (its button sends a carrier-style \"ready\" e-mail)\n";
$hide = hooked( 'add_meta_boxes' );
check( 'the theme acts after ShipTracker added it (ShipTracker: add_meta_boxes, priority 10)', 1 === count( $hide ) && $hide[0][2] > 10 && 2 === $hide[0][3], json_encode( array_map( static function ( $h ) { return [ $h[2], $h[3] ]; }, $hide ) ) );
$GLOBALS['fh_removed'] = [];
call_user_func( $hide[0][1], 'woocommerce_page_wc-orders', wc_get_order( 6101 ) );
check( 'on a pickup order it is taken off the side column of that screen', [ [ 'fst-pickup', 'woocommerce_page_wc-orders', 'side' ] ] === $GLOBALS['fh_removed'], json_encode( $GLOBALS['fh_removed'] ) );
$GLOBALS['fh_removed'] = [];
call_user_func( $hide[0][1], 'shop_order', wc_get_order( 6103 ) );
check( 'also on the older order screen, and for a pickup known by its shipping line', [ [ 'fst-pickup', 'shop_order', 'side' ] ] === $GLOBALS['fh_removed'] );
$GLOBALS['fh_removed'] = [];
call_user_func( $hide[0][1], 'woocommerce_page_wc-orders', wc_get_order( 6124 ) );
call_user_func( $hide[0][1], 'product', null );
call_user_func( $hide[0][1], 'woocommerce_page_wc-orders', new stdClass() );
check( 'on a shipped order, or a screen that is no order, nothing is removed', [] === $GLOBALS['fh_removed'] );

if ( isset( $GLOBALS['fh_child'] ) ) {
	echo "\n" . implode( "\n", $GLOBALS['fh_child']['out'] ) . "\n";
	check( 'the run with the Batch plugin there passed', 0 === $GLOBALS['fh_child']['code'] );
}

finish();
