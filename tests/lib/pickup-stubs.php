<?php
/**
 * Stand-ins for WordPress and WooCommerce shared by the local pickup tests
 * (tests/pickup-*.php). Not a test: the CI step runs tests/*.php only.
 * No WordPress, no database. Every order, customer, address and price a
 * test builds from these is invented.
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
error_reporting( E_ALL );
ini_set( 'display_errors', '1' );

$GLOBALS['fh_failures'] = 0;
function check( $label, $ok, $detail = '' ) {
	if ( $ok ) {
		echo "  ok   $label\n";
	} else {
		$GLOBALS['fh_failures']++;
		echo "  FAIL $label" . ( '' !== (string) $detail ? " — $detail" : '' ) . "\n";
	}
}
function finish() {
	echo "\n" . ( $GLOBALS['fh_failures'] ? $GLOBALS['fh_failures'] . " FAILED\n" : "all passed\n" );
	exit( $GLOBALS['fh_failures'] ? 1 : 0 );
}

/* ---- WordPress ------------------------------------------------------ */

$GLOBALS['fh_options']    = [];
$GLOBALS['fh_hooks']      = [];
$GLOBALS['fh_removed']    = [];
$GLOBALS['fh_caps']       = [ 'edit_shop_orders' => true, 'manage_woocommerce' => true ];
$GLOBALS['fh_nonce_ok']   = true;

function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['fh_options'] ) ? $GLOBALS['fh_options'][ $key ] : $default;
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['fh_hooks'][] = [ $hook, $callback, $priority, $args ]; }
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['fh_hooks'][] = [ $hook, $callback, $priority, $args ]; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $s ) { return (string) $s; }
function esc_html__( $s, $domain = null ) { return esc_html( $s ); }
function esc_attr__( $s, $domain = null ) { return esc_attr( $s ); }
function esc_html_e( $s, $domain = null ) { echo esc_html( $s ); }
function __( $s, $domain = null ) { return $s; }
function _n( $single, $plural, $number, $domain = null ) { return 1 === (int) $number ? $single : $plural; }
function absint( $n ) { return abs( (int) $n ); }
function wp_unslash( $v ) { return $v; }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function date_i18n( $format, $time = false ) { return gmdate( $format, false === $time ? time() : $time ); }
function current_user_can( $cap ) { return ! empty( $GLOBALS['fh_caps'][ $cap ] ); }
function delete_transient( $key ) { return true; }
function wc_format_decimal( $n ) { return number_format( (float) $n, 2, '.', '' ); }
function admin_url( $path = '' ) { return 'https://shop.test/wp-admin/' . $path; }
function add_query_arg( $key, $value = null, $url = null ) {
	if ( is_array( $key ) ) {
		$url  = $value;
		$args = $key;
	} else {
		$args = [ $key => $value ];
	}
	return $url . ( false === strpos( (string) $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
}
function remove_meta_box( $id, $screen, $context ) { $GLOBALS['fh_removed'][] = [ $id, $screen, $context ]; }

// The site's day. Held still so a test never depends on the day it is run:
// Tuesday, December 1, 2026 unless a test sets another.
$GLOBALS['fh_today'] = '2026-12-01';
if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( $format, $timestamp = null ) { return gmdate( $format, null === $timestamp ? strtotime( $GLOBALS['fh_today'] . ' 12:00:00 UTC' ) : $timestamp ); }
}

// Who is logged in: 0 = a visitor who is not logged in. An open order is
// only ever looked up for the logged-in customer (v1.34.1).
$GLOBALS['fh_user_id'] = 0;
function is_user_logged_in() { return isset( $GLOBALS['fh_logged_in'] ) ? (bool) $GLOBALS['fh_logged_in'] : (int) $GLOBALS['fh_user_id'] > 0; }
function get_current_user_id() { return (int) $GLOBALS['fh_user_id']; }

/** A refund of an order: only its shipping lines matter here. */
class WC_Order_Refund {
	private $shipping;
	public function __construct( $shipping_refunded ) { $this->shipping = (float) $shipping_refunded; }
	public function get_items( $type = 'line_item' ) { return 'shipping' === $type ? [ new FH_Refund_Line( $this->shipping ) ] : []; }
}
class FH_Refund_Line {
	private $total;
	public function __construct( $total ) { $this->total = $total; }
	public function get_total() { return -1 * $this->total; }
}

class WP_Error {
	private $code;
	private $message;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }

/* ---- WooCommerce ---------------------------------------------------- */

class WC_Product {
	private $class;
	private $flags;
	/**
	 * $flags (all optional): 'gift_card' => true (the gift card plugin's
	 * product meta _gift_card = 'yes'), 'virtual' => true (WooCommerce's
	 * Virtual tick box: needs no shipping), 'id' => product id.
	 */
	public function __construct( $shipping_class = '', array $flags = [] ) { $this->class = $shipping_class; $this->flags = $flags; }
	public function get_shipping_class() { return $this->class; }
	public function get_id() { return isset( $this->flags['id'] ) ? (int) $this->flags['id'] : 0; }
	public function get_meta( $key ) { return ( '_gift_card' === $key && ! empty( $this->flags['gift_card'] ) ) ? 'yes' : ''; }
	public function is_virtual() { return ! empty( $this->flags['virtual'] ); }
	public function needs_shipping() { return ! $this->is_virtual(); }
	/** 'parent' => the parent product's id (a variation); 'name' => its name. */
	public function get_parent_id() { return isset( $this->flags['parent'] ) ? (int) $this->flags['parent'] : 0; }
	public function is_type( $type ) { return in_array( ! empty( $this->flags['parent'] ) ? 'variation' : 'simple', (array) $type, true ); }
	public function get_name() { return isset( $this->flags['name'] ) ? (string) $this->flags['name'] : 'Product'; }
}

class WC_Order_Item_Product {
	private $data;
	private $meta = [];
	public function __construct( array $data = [] ) {
		$this->data = $data + [ 'id' => 0, 'name' => 'Item', 'qty' => 1, 'class' => '', 'subtotal' => 0, 'meta' => [] ];
		$this->meta = $this->data['meta'];
	}
	public function get_id() { return $this->data['id']; }
	public function get_name() { return $this->data['name']; }
	public function set_name( $v ) { $this->data['name'] = $v; }
	public function get_quantity() { return $this->data['qty']; }
	public function set_quantity( $v ) { $this->data['qty'] = $v; }
	public function get_product_id() { return isset( $this->data['product'] ) && $this->data['product'] instanceof WC_Product ? $this->data['product']->get_id() : 0; }
	public function set_product_id( $v ) {}
	public function get_variation_id() { return 0; }
	public function set_variation_id( $v ) {}
	public function get_tax_class() { return ''; }
	public function set_tax_class( $v ) {}
	public function get_subtotal() { return $this->data['subtotal']; }
	public function set_subtotal( $v ) { $this->data['subtotal'] = $v; }
	public function get_total() { return $this->data['subtotal']; }
	public function set_total( $v ) {}
	public function get_total_tax() { return 0; }
	public function get_meta( $key ) { return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : ''; }
	/** As WooCommerce hands item meta over: objects with get_data() = [ key, value ]. */
	public function get_meta_data() {
		$out = [];
		foreach ( $this->meta as $key => $value ) {
			$out[] = new FH_Item_Meta( $key, $value );
		}
		return $out;
	}
	public function add_meta_data( $key, $value ) { $this->meta[ $key ] = $value; }
	/** 'product' => a WC_Product a test made (a gift card, a virtual product); else a product of shipping class 'class'. */
	public function get_product() { return isset( $this->data['product'] ) ? $this->data['product'] : new WC_Product( $this->data['class'] ); }
}

/** One piece of item meta, as WC_Order_Item::get_meta_data() returns it. */
class FH_Item_Meta {
	private $key;
	private $value;
	public function __construct( $key, $value ) { $this->key = $key; $this->value = $value; }
	public function get_data() { return [ 'key' => $this->key, 'value' => $this->value ]; }
}

/** One shipping line of an order: only its method id matters here. */
class WC_Order_Item_Shipping {
	private $method_id;
	public function __construct( $method_id ) { $this->method_id = $method_id; }
	public function get_method_id() { return $this->method_id; }
}

class WC_Shipping_Rate {
	public $id;
	public $label;
	public $cost;
	public $method_id;
	public $taxes = [ 1 => 1.0 ];
	public function __construct( $id, $label, $cost, $method_id ) {
		$this->id        = $id;
		$this->label     = $label;
		$this->cost      = $cost;
		$this->method_id = $method_id;
	}
	public function get_id() { return $this->id; }
	public function get_method_id() { return $this->method_id; }
	public function get_label() { return $this->label; }
	public function set_label( $v ) { $this->label = $v; }
	public function get_cost() { return $this->cost; }
	public function set_cost( $v ) { $this->cost = $v; }
	public function set_taxes( $v ) { $this->taxes = $v; }
}

/**
 * An order. Built with fh_order(); `new WC_Order()` with no arguments is
 * what the combined-box code does to make a wrapper, and gets the next id.
 */
class WC_Order {
	public $d;
	public $notes = [];
	public $customer_notes = [];
	public $saves = 0;
	public $log   = [];

	public function __construct( $data = null ) {
		$this->d = ( is_array( $data ) ? $data : [] ) + [
			'id'       => 0,
			'status'   => 'pending',
			'customer' => 0,
			'email'    => '',
			'address'  => [],
			'items'    => [],
			'methods'  => [],
			'meta'     => [],
			'shipping' => 0,
			'type'     => 'shop_order',
		];
		if ( ! $this->d['id'] ) {
			$this->d['id'] = ++$GLOBALS['fh_next_order_id'];
			$GLOBALS['fh_wrappers'][] = $this->d['id'];
		}
		$GLOBALS['fh_orders'][ $this->d['id'] ] = $this;
	}
	public function get_id() { return $this->d['id']; }
	public function get_order_number() { return (string) $this->d['id']; }
	public function get_type() { return $this->d['type']; }
	public function get_status() { return $this->d['status']; }
	public function has_status( $statuses ) { return in_array( $this->d['status'], (array) $statuses, true ); }
	public function set_status( $status ) { $this->d['status'] = preg_replace( '/^wc-/', '', (string) $status ); }
	public function update_status( $status, $note = '', $manual = false ) {
		$this->log[]       = [ 'update_status', $status, $note ];
		$this->d['status'] = preg_replace( '/^wc-/', '', (string) $status );
		if ( '' !== (string) $note ) {
			$this->notes[] = $note;
		}
		foreach ( $GLOBALS['fh_status_hooks'] as $callback ) {
			call_user_func( $callback, $this->get_id(), $this );
		}
		return true;
	}
	public function get_meta( $key ) { return isset( $this->d['meta'][ $key ] ) ? $this->d['meta'][ $key ] : ''; }
	public function update_meta_data( $key, $value ) { $this->d['meta'][ $key ] = $value; }
	public function delete_meta_data( $key ) { unset( $this->d['meta'][ $key ] ); }
	public function save() { $this->saves++; return $this->get_id(); }
	public function add_order_note( $note, $is_customer_note = 0, $added_by_user = false ) {
		$this->notes[] = $note;
		if ( $is_customer_note ) {
			$this->customer_notes[] = $note; // a note the customer is sent and can read
		}
		return 1;
	}
	public function get_items( $type = 'line_item' ) { return $this->d['items']; }
	public function add_item( $item ) { $this->d['items'][] = $item; }
	public function get_item( $item_id ) {
		foreach ( $this->d['items'] as $key => $item ) {
			if ( (int) $key === (int) $item_id || ( is_object( $item ) && method_exists( $item, 'get_id' ) && (int) $item->get_id() === (int) $item_id ) ) {
				return $item;
			}
		}
		return false;
	}
	public function get_shipping_methods() { return $this->d['methods']; }
	public function get_customer_id() { return $this->d['customer']; }
	public function set_customer_id( $id ) { $this->d['customer'] = $id; }
	public function set_created_via( $via ) {}
	public function get_billing_email() { return $this->d['email']; }
	public function get_billing_last_name() { return isset( $this->d['address']['last_name'] ) ? $this->d['address']['last_name'] : ''; }
	// 'billing' is only set by a test that needs a billing address different from the shipping one.
	private function bill( $key ) { $b = isset( $this->d['billing'] ) ? $this->d['billing'] : $this->d['address']; return isset( $b[ $key ] ) ? $b[ $key ] : ''; }
	public function get_billing_postcode() { return $this->bill( 'postcode' ); }
	public function get_billing_address_1() { return $this->bill( 'address_1' ); }
	public function get_billing_city() { return $this->bill( 'city' ); }
	public function get_address( $type = 'billing' ) { return ( 'billing' === $type && isset( $this->d['billing'] ) ) ? $this->d['billing'] : $this->d['address']; }
	public function set_address( $address, $type = 'billing' ) { $this->d['address'] = $address; }
	private function part( $key ) { return isset( $this->d['address'][ $key ] ) ? $this->d['address'][ $key ] : ''; }
	public function get_shipping_first_name() { return $this->part( 'first_name' ); }
	public function get_shipping_last_name() { return $this->part( 'last_name' ); }
	public function get_shipping_address_1() { return $this->part( 'address_1' ); }
	public function get_shipping_address_2() { return $this->part( 'address_2' ); }
	public function get_shipping_city() { return $this->part( 'city' ); }
	public function get_shipping_state() { return $this->part( 'state' ); }
	public function get_shipping_postcode() { return $this->part( 'postcode' ); }
	public function get_shipping_country() { return $this->part( 'country' ); }
	public function get_formatted_shipping_full_name() { return trim( $this->part( 'first_name' ) . ' ' . $this->part( 'last_name' ) ); }
	public function get_formatted_billing_full_name() { return $this->get_formatted_shipping_full_name(); }
	public function get_subtotal() { return 10.0; }
	public function set_total( $total ) { $this->d['total'] = (float) $total; }
	public function get_total() { return isset( $this->d['total'] ) ? $this->d['total'] : 0.0; }
	public function get_total_refunded() { return 0.0; }
	public function get_shipping_total() { return $this->d['shipping']; }
	public function get_total_shipping_refunded() { return 0; }
	public function get_refunds() { return isset( $this->d['refunds'] ) ? $this->d['refunds'] : []; }
	/** null = not paid. A test sets 'paid'; otherwise Processing / Completed orders count as paid. */
	public function get_date_paid() { return array_key_exists( 'paid', $this->d ) ? $this->d['paid'] : ( in_array( $this->d['status'], [ 'processing', 'completed', 'shipped' ], true ) ? '2026-11-30' : null ); }
	public function remove_item( $item_id ) { unset( $this->d['items'][ $item_id ] ); }
	public function delete( $force = false ) { unset( $GLOBALS['fh_orders'][ $this->d['id'] ] ); return true; }
	public function get_qty_refunded_for_item( $item_id ) { return 0; }
	public function get_edit_order_url() { return 'https://shop.test/wp-admin/admin.php?page=wc-orders&action=edit&id=' . $this->get_id(); }
}

$GLOBALS['fh_orders']        = [];
$GLOBALS['fh_wrappers']      = [];
$GLOBALS['fh_next_order_id'] = 90000;
$GLOBALS['fh_status_hooks']  = [];

/** An invented home address; every order of one test customer uses the same one unless told otherwise. */
function fh_address( $street = '12 Sample Lane', $state = 'MN' ) {
	return [ 'first_name' => 'Sam', 'last_name' => 'Example', 'address_1' => $street, 'address_2' => '', 'city' => 'Sampleton', 'state' => $state, 'postcode' => '55000', 'country' => 'US' ];
}

/**
 * Make an order. $how: 'ship' (a flat-rate line), 'pickup' (the marker and
 * a Local pickup line, as a checkout pickup has), 'pickup-line' (the line
 * only: an order placed before the marker existed), 'pickup-block' (the
 * block checkout's method id) or 'pickup-mark' (the marker only: a
 * hand-made order with no shipping line).
 */
function fh_order( $id, $how, array $more = [] ) {
	$data = $more + [
		'id'       => $id,
		'status'   => 'processing',
		'customer' => 7,
		'address'  => fh_address(),
		'items'    => [ $id * 10 + 1 => new WC_Order_Item_Product( [ 'id' => $id * 10 + 1, 'name' => 'Yellow Tang', 'class' => 'premium' ] ) ],
		'meta'     => [],
	];
	if ( ! isset( $data['email'] ) ) {
		$data['email'] = 'c' . $data['customer'] . '@example.test';
	}
	switch ( $how ) {
		case 'pickup':
			$data['methods'] = [ new WC_Order_Item_Shipping( 'local_pickup' ) ];
			$data['meta']   += [ '_fishotel_pickup' => '1', '_fishotel_pickup_date' => '2026-12-05' ];
			break;
		case 'pickup-line':
			$data['methods'] = [ new WC_Order_Item_Shipping( 'local_pickup' ) ];
			break;
		case 'pickup-block':
			$data['methods'] = [ new WC_Order_Item_Shipping( 'pickup_location' ) ];
			break;
		case 'pickup-mark':
			$data['methods'] = [];
			$data['meta']   += [ '_fishotel_pickup' => '1' ];
			break;
		default:
			$data['methods'] = [ new WC_Order_Item_Shipping( 'flat_rate' ) ];
			$data['meta']   += [ '_fishotel_shipping_date' => '2026-12-08' ];
			$data['shipping'] = 59.99;
	}
	return new WC_Order( $data );
}

function wc_get_order( $id ) {
	if ( $id instanceof WC_Order ) {
		return $id;
	}
	return isset( $GLOBALS['fh_orders'][ (int) $id ] ) ? $GLOBALS['fh_orders'][ (int) $id ] : false;
}

/** As WooCommerce answers it: newest first (the highest id here), filtered by status and customer. */
function wc_get_orders( $args ) {
	$orders = $GLOBALS['fh_orders'];
	krsort( $orders );
	$statuses = isset( $args['status'] ) ? array_map( static function ( $s ) { return preg_replace( '/^wc-/', '', $s ); }, (array) $args['status'] ) : null;
	$out      = [];
	foreach ( $orders as $order ) {
		if ( null !== $statuses && ! in_array( $order->get_status(), $statuses, true ) ) {
			continue;
		}
		if ( isset( $args['customer_id'] ) && (int) $args['customer_id'] !== (int) $order->get_customer_id() ) {
			continue;
		}
		if ( isset( $args['billing_email'] ) && strtolower( $args['billing_email'] ) !== strtolower( $order->get_billing_email() ) ) {
			continue;
		}
		if ( isset( $args['exclude'] ) && in_array( $order->get_id(), (array) $args['exclude'], true ) ) {
			continue;
		}
		$out[] = ( isset( $args['return'] ) && 'ids' === $args['return'] ) ? $order->get_id() : $order;
		if ( isset( $args['limit'] ) && $args['limit'] > 0 && count( $out ) >= $args['limit'] ) {
			break;
		}
	}
	return $out;
}

/** The ids of a list of orders. */
function fh_ids( $orders ) {
	return array_map( static function ( $o ) { return $o instanceof WC_Order ? $o->get_id() : (int) $o; }, (array) $orders );
}
