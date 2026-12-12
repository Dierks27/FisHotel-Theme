<?php
/**
 * A stand-in checkout for the combined-box tests (tests/combined-box-join-test.php,
 * tests/invoice-box-join-test.php). Not a test: the CI step runs tests/*.php only.
 *
 * It walks an order the way the shop does, with the theme's real files:
 *
 *   told( … )   what the checkout tells the customer BEFORE paying: which
 *               open order the new one ships with, the shipping price and
 *               its label, the delivery day on the card, the notices;
 *   place( … )  the order the checkout then saves (the address stamped on
 *               it, the "rides with" mark, the day the form posted);
 *   pay( … )    the payment hook, as woocommerce_payment_complete calls it.
 *
 * No WordPress, no database. Every order, customer, address, day and price
 * is invented. "Today" is held at Tuesday, December 1, 2026.
 *
 * @package FisHotel
 */

require __DIR__ . '/pickup-stubs.php';

$GLOBALS['fh_page'] = 'checkout';
function is_checkout() { return 'checkout' === $GLOBALS['fh_page']; }
function is_cart() { return 'cart' === $GLOBALS['fh_page']; }
$GLOBALS['fh_notices'] = [];
function wc_add_notice( $msg, $type = 'success' ) { $GLOBALS['fh_notices'][] = [ 'notice' => $msg, 'type' => $type ]; }
function wc_get_notices( $type = '' ) { return $GLOBALS['fh_notices']; }
function esc_attr_e( $s, $domain = null ) { echo esc_attr( $s ); }
if ( ! function_exists( 'wp_timezone' ) ) {
	function wp_timezone() { return new DateTimeZone( 'UTC' ); }
}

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
/** The cart: one line. 'premium' = a live fish (ships overnight); '' = dry goods or an invoice. */
class FH_Cart {
	public $class;
	public function __construct( $class = 'premium' ) { $this->class = $class; }
	/** product_id: the shop product of the line (0 unless a test sets $GLOBALS['fh_cart_product']). */
	public function get_cart() {
		// A test may put its own products in the cart: $GLOBALS['fh_cart_products'] = [ WC_Product, … ].
		if ( ! empty( $GLOBALS['fh_cart_products'] ) ) {
			return array_map( static function ( $p ) { return [ 'product_id' => $p->get_id(), 'data' => $p ]; }, $GLOBALS['fh_cart_products'] );
		}
		return [ [ 'product_id' => isset( $GLOBALS['fh_cart_product'] ) ? (int) $GLOBALS['fh_cart_product'] : 0, 'data' => new WC_Product( $this->class ) ] ];
	}
	/** As WooCommerce answers it: true when any line's product needs shipping (is not Virtual). */
	public function needs_shipping() {
		foreach ( $this->get_cart() as $line ) {
			if ( $line['data']->needs_shipping() ) {
				return true;
			}
		}
		return false;
	}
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

/** ShipTracker's rows per order id: [ (object) [ 'line_item_ids' => '[701,702]' ], … ]. */
class FST_Shipment {
	public static $rows = [];
	public static function get_by_order( $order_id ) { return isset( self::$rows[ (int) $order_id ] ) ? self::$rows[ (int) $order_id ] : []; }
}

$theme = dirname( dirname( __DIR__ ) );
require_once $theme . '/inc/customer/class-fishotel-self-serve-date.php'; // the real fishotel_get_effective_delivery_date()
require_once $theme . '/inc/order-fulfillment/pickup.php';
require_once $theme . '/inc/order-fulfillment/reorder-helpers.php';
require_once $theme . '/inc/order-fulfillment/class-fishotel-reorder-checkout-lock.php';
require_once $theme . '/inc/order-fulfillment/class-fishotel-checkout-reuse.php';
require_once $theme . '/inc/order-fulfillment/class-fishotel-fulfillment.php';

/**
 * Who is at the checkout: the account id (0 = a visitor who is not logged
 * in), the e-mail WooCommerce holds for them, the address they typed, and
 * what is in the cart.
 */
function visitor( $logged_in_as, $session_email, array $address, $cart_class = 'premium' ) {
	$GLOBALS['fh_user_id'] = (int) $logged_in_as;
	$GLOBALS['fh_notices'] = [];
	// A new page load: nothing looked up earlier is remembered.
	FisHotel_Reorder_Checkout_Lock::forget();
	FisHotel_Checkout_Reuse::forget();
	$GLOBALS['fh_wc']      = (object) [
		'customer' => new FH_Customer( (int) $logged_in_as, $session_email, $address ),
		'cart'     => new FH_Cart( $cart_class ),
	];
	return [ 'address' => $address['address_1'], 'address_1' => $address['address_1'], 'city' => $address['city'], 'state' => $address['state'], 'postcode' => $address['postcode'], 'country' => $address['country'] ];
}

function card_html() {
	ob_start();
	FisHotel_Reorder_Checkout_Lock::render_summary_card();
	return (string) ob_get_clean();
}
function box_of( $id ) { return (int) wc_get_order( $id )->get_meta( '_fishotel_fulfilled_by_order' ); }
function box_day( $box_id ) { return (string) wc_get_order( $box_id )->get_meta( '_fishotel_shipping_date' ); }
function box_orders( $box_id ) { $ids = FisHotel_Fulfillment::get_sources( $box_id ); sort( $ids ); return $ids; }
function boxes_made() { return count( $GLOBALS['fh_wrappers'] ); }
function words_day( $ymd ) { return '' === (string) $ymd ? '' : gmdate( 'l, F j, Y', strtotime( $ymd ) ); }

/**
 * The delivery day the checkout hands the customer from their open order
 * (shown on the card, posted by the hidden field), '' when the customer
 * picks a day themselves. The Batch plugin asks the theme for this; before
 * the theme had one answer for it, the plugin read the open order's own day
 * (and dropped a day that had passed).
 */
function day_from_open_order() {
	if ( method_exists( 'FisHotel_Reorder_Checkout_Lock', 'inherited_delivery_day' ) ) {
		return (string) FisHotel_Reorder_Checkout_Lock::inherited_delivery_day();
	}
	$anchor = FisHotel_Reorder_Checkout_Lock::anchor_order();
	$day    = $anchor instanceof WC_Order ? (string) fishotel_get_effective_delivery_date( $anchor ) : '';
	return ( '' !== $day && $day < wp_date( 'Y-m-d' ) ) ? '' : $day;
}

/**
 * Everything the checkout tells this customer before they pay.
 *
 * @return array{host:int,cost:float,label:string,card:string,card_day:string,day:string,notices:string,dest:array}
 */
function told( $customer, $email, array $address, $cart_class = 'premium' ) {
	$dest  = visitor( $customer, $email, $address, $cart_class );
	$sent  = FisHotel_Reorder_Checkout_Lock::force_package_destination( [ [ 'destination' => $dest ] ] );
	$dest  = $sent[0]['destination'];
	$rates = FisHotel_Checkout_Reuse::maybe_zero_shipping( [ 'flat_rate:1' => new WC_Shipping_Rate( 'flat_rate:1', 'UPS Overnight', 59.99, 'flat_rate' ) ], [ 'destination' => $dest ] );
	FisHotel_Checkout_Reuse::maybe_notice();
	$host = FisHotel_Checkout_Reuse::host_order_for_cart( $dest );
	$card = card_html();
	$day  = '';
	if ( preg_match( '/Requested delivery<\/span>\s*<span class="fh-reorder-lock__value">([^<]+)</', $card, $m ) ) {
		$day = trim( $m[1] );
	}
	return [
		'host'     => $host instanceof WC_Order ? $host->get_id() : 0,
		'cost'     => (float) $rates['flat_rate:1']->get_cost(),
		'label'    => (string) $rates['flat_rate:1']->get_label(),
		'card'     => $card,
		'card_day' => $day,
		'day'      => day_from_open_order(),
		'notices'  => json_encode( $GLOBALS['fh_notices'] ),
		'dest'     => $dest,
	];
}

/**
 * The order the checkout saves for whoever told() was just called for.
 * $picked = the day the customer chose on the picker; it is only used when
 * the checkout did not hand them a day from their open order. $more: items,
 * methods, status, meta for special cases (a pickup, an invoice).
 */
function place( $id, array $told, $picked = '', array $more = [] ) {
	$customer = (int) $GLOBALS['fh_user_id'];
	$day      = '' !== $told['day'] ? $told['day'] : $picked;
	$data     = $more + [
		'id'       => $id,
		'status'   => 'pending',
		'customer' => $customer,
		'email'    => WC()->customer->get_billing_email(),
		'address'  => WC()->customer->address,
		'items'    => [ $id * 10 + 1 => new WC_Order_Item_Product( [ 'id' => $id * 10 + 1, 'name' => 'Sample Fish', 'class' => WC()->cart->class ] ) ],
		'methods'  => [ new WC_Order_Item_Shipping( 'flat_rate' ) ],
		'shipping' => $told['cost'],
		'meta'     => [],
	];
	if ( '' !== $day && ! isset( $data['meta']['_fishotel_pickup'] ) ) {
		$data['meta'] += [ '_fishotel_shipping_date' => $day ];
	}
	$order = new FH_New_Order( $data );
	FisHotel_Reorder_Checkout_Lock::enforce_order_shipping( $order, [] );
	FisHotel_Checkout_Reuse::mark_piggyback( $order, [] );
	// The confirmation e-mail is built when the order turns Processing, before
	// the payment hook: it names the day the order carries at that moment.
	$GLOBALS['fh_emailed'][ $id ] = (string) fishotel_get_effective_delivery_date( $order );
	return $order;
}

/** The day the confirmation e-mail of an order named. */
function emailed_day( $id ) { return isset( $GLOBALS['fh_emailed'][ $id ] ) ? $GLOBALS['fh_emailed'][ $id ] : ''; }

/** The gateway reports the payment: Processing, then the payment hook. */
function pay( $id ) {
	$order = wc_get_order( $id );
	$order->set_status( 'processing' );
	$GLOBALS['fh_emailed'][ $id ] = (string) fishotel_get_effective_delivery_date( $order );
	FisHotel_Fulfillment::maybe_auto_create( $id );
	return $order;
}

/** A customer's two paid orders already in one combined box. Returns the box id. */
function open_box( $first_id, $second_id, $customer, array $address, $day = '2026-12-08' ) {
	$email = 'c' . $customer . '@example.test';
	fh_order( $first_id, 'ship', [ 'customer' => $customer, 'email' => $email, 'address' => $address, 'meta' => [ '_fishotel_shipping_date' => $day ] ] );
	$second = fh_order( $second_id, 'ship', [ 'customer' => $customer, 'email' => $email, 'address' => $address, 'meta' => [ '_fishotel_shipping_date' => $day, '_fishotel_piggyback_of' => $first_id ] ] );
	$second->d['shipping'] = 0; // it rode with the first: no shipping charge
	return (int) FisHotel_Fulfillment::create_fulfillment( [ $first_id, $second_id ] );
}

/** An invented home address per customer, so no two test customers share one. */
function home( $n ) {
	return [ 'first_name' => 'Sam', 'last_name' => 'Example' . $n, 'address_1' => $n . ' Sample Lane', 'address_2' => '', 'city' => 'Sampleton', 'state' => 'MN', 'postcode' => '55000', 'country' => 'US' ];
}
