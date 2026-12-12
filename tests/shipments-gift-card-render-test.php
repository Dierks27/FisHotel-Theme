<?php
/**
 * A gift card (or another line that is not shipped) on the Shipments box
 * (theme v1.36.0). Renders the real class and template against stand-ins
 * for WordPress, WooCommerce and ShipTracker 1.9.18. No WordPress, no
 * database.
 *
 *   php tests/shipments-gift-card-render-test.php
 *
 * ShipTracker marks an order Shipped only when every line of it is in a
 * shipment, so the gift card line of an order with fish stays in the Add
 * Shipment form. It says it is not in the box and that it goes with the
 * order's tracking number (data-not-shipped="1": the form's script sends
 * it along with a ticked line of the same order), and it counts no fish
 * bag (data-fish="0"). Without the theme's rule loaded the form is as
 * before.
 *
 * Each rendering runs in a child process:
 *
 *   php tests/shipments-gift-card-render-test.php --scene=box --rule=on
 *
 * All orders, customers, boxes and products here are invented.
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

$opts = [ 'scene' => '', 'rule' => 'on', 'theme' => dirname( __DIR__ ) ];
foreach ( array_slice( $argv, 1 ) as $arg ) {
	if ( preg_match( '/^--(scene|rule|theme)=(.+)$/', $arg, $m ) ) {
		$opts[ $m[1] ] = $m[2];
	}
}

if ( '' === $opts['scene'] ) {
	$failures = 0;
	function check( $label, $ok, $detail = '' ) {
		global $failures;
		if ( $ok ) {
			echo "  ok   $label\n";
		} else {
			$failures++;
			echo "  FAIL $label" . ( $detail !== '' ? " — $detail" : '' ) . "\n";
		}
	}
	if ( ! function_exists( 'exec' ) ) {
		echo "skip (exec() is unavailable)\n";
		exit( 0 );
	}
	function render( $scene, $rule = 'on' ) {
		$output = [];
		$code   = 1;
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --scene=' . escapeshellarg( $scene ) . ' --rule=' . escapeshellarg( $rule ) . ' --theme=' . escapeshellarg( $GLOBALS['opts']['theme'] ) . ' 2>&1', $output, $code );
		$html = implode( "\n", $output );
		check( "$scene / rule $rule renders", 0 === $code && false !== strpos( $html, 'class="fishotel-shipments-metabox"' ) && false === strpos( $html, 'Warning' ) && false === strpos( $html, 'Notice' ) && false === strpos( $html, 'Fatal' ), substr( $html, 0, 400 ) );
		return $html;
	}
	/** The <li> of the Add Shipment form for one order line. */
	function item_li( $html, $item_id ) {
		return preg_match( '/<li class="[^"]*">\s*<label>\s*<input type="checkbox"\s+class="fhsm-line-item-check"\s+name="line_item_ids\[\]"\s+value="' . $item_id . '".*?<\/li>/s', $html, $m ) ? $m[0] : '';
	}
	function words( $html ) {
		return trim( preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	echo "A combined box: one order with a fish and a gift card, one with a fish\n";
	$html = render( 'box' );
	$gc   = item_li( $html, 9202 );
	$fish = item_li( $html, 9201 );
	check( 'the gift card line is in the form', '' !== $gc, substr( $html, (int) strpos( $html, 'fhsm-item-checkboxes' ), 1200 ) );
	check( 'it is marked as not in the box', false !== strpos( $gc, 'data-not-shipped="1"' ) && false !== strpos( $gc, 'fhsm-line-item-not-shipped' ), $gc );
	check( 'it says so, plainly', false !== strpos( words( $gc ), 'not in the box (a gift card or another item that is not shipped) — it goes with this order\'s tracking number, so the order can be marked Shipped' ), words( $gc ) );
	check( 'it counts no fish bag', false !== strpos( $gc, 'data-fish="0"' ), $gc );
	check( 'it can still be ticked by hand', false === strpos( $gc, 'disabled' ), $gc );
	check( 'the fish line is as before', '' !== $fish && false === strpos( $fish, 'data-not-shipped' ) && false === strpos( $fish, 'fhsm-line-item-not-shipped' ) && false !== strpos( $fish, 'data-fish="2"' ), $fish );

	$css = (string) file_get_contents( $GLOBALS['opts']['theme'] . '/assets/css/admin-shipments.css' );
	check( 'the sentence is shown in ordinary letters (not the small capitals of "[shipped]")', 1 === preg_match( '/\.fhsm-covered-note\.fhsm-not-shipped-note[^{]*\{[^}]*text-transform:\s*none/', $css ) );

	echo "\nThe same box without the theme's rule loaded\n";
	$off = render( 'box', 'off' );
	check( 'nothing is marked', false === strpos( $off, 'data-not-shipped' ) && false === strpos( $off, 'fhsm-line-item-not-shipped' ) );

	echo "\nAn order of fish only\n";
	$plain = render( 'plain' );
	check( 'nothing is marked', false === strpos( $plain, 'data-not-shipped' ) && false === strpos( $plain, 'not in the box' ) );
	check( 'the box is — to the character — the box without the rule', $plain === render( 'plain', 'off' ) );

	echo "\n" . ( $failures ? "$failures FAILED\n" : "all passed\n" );
	exit( $failures ? 1 : 0 );
}

// ── A child: one scene, printed ─────────────────────────────────────────

define( 'ABSPATH', __DIR__ . '/' );
define( 'FISHOTEL_THEME_DIR', rtrim( $opts['theme'], '/' ) );
error_reporting( E_ALL );
ini_set( 'display_errors', '1' );

// WordPress.
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return str_replace( [ '&', "'" ], [ '&#038;', '&#039;' ], (string) $url ); }
function __( $text, $domain = '' ) { return $text; }
function _n( $single, $plural, $number, $domain = '' ) { return 1 === (int) $number ? $single : $plural; }
function esc_html__( $text, $domain = '' ) { return esc_html( $text ); }
function esc_attr__( $text, $domain = '' ) { return esc_attr( $text ); }
function esc_html_e( $text, $domain = '' ) { echo esc_html( $text ); }
function esc_attr_e( $text, $domain = '' ) { echo esc_attr( $text ); }
function wp_json_encode( $data ) { return json_encode( $data ); }
function wp_kses_post( $html ) { return $html; }
function selected( $selected, $current = true, $display = true ) {
	$out = (string) $selected === (string) $current ? " selected='selected'" : '';
	if ( $display ) {
		echo $out;
	}
	return $out;
}
function disabled( $disabled, $current = true, $display = true ) {
	$out = (string) $disabled === (string) $current ? " disabled='disabled'" : '';
	if ( $display ) {
		echo $out;
	}
	return $out;
}
function wp_nonce_field( $action, $name ) { echo '<input type="hidden" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="nonce">'; }
function wp_create_nonce( $action ) { return 'nonce-' . $action; }
function admin_url( $path = '' ) { return 'https://shop.test/wp-admin/' . $path; }
function get_option( $name, $default = false ) { return 'date_format' === $name ? 'F j, Y' : $default; }
function date_i18n( $format, $time ) { return gmdate( $format, $time ); }
function human_time_diff( $from ) { return '2 hours'; }
function get_woocommerce_currency_symbol() { return '&#36;'; }
function wc_price( $amount ) { return '<span class="amount">$' . number_format( (float) $amount, 2 ) . '</span>'; }
function add_action() {}
function add_filter() {}

// WooCommerce.
class WC_Product {
	private $gift;
	public function __construct( $gift ) { $this->gift = $gift; }
	public function get_meta( $key ) { return '_gift_card' === $key && $this->gift ? 'yes' : ''; }
	public function needs_shipping() { return ! $this->gift; }
	public function get_parent_id() { return 0; }
}
class WC_Order_Item_Product {
	private $name;
	private $qty;
	private $gift;
	public function __construct( $name, $qty, $gift = false ) { $this->name = $name; $this->qty = $qty; $this->gift = $gift; }
	public function get_product() { return new WC_Product( $this->gift ); }
	public function get_name() { return $this->name; }
	public function get_quantity() { return $this->qty; }
	public function get_meta( $key ) { return ''; }
	public function get_product_id() { return 0; }
	public function get_variation_id() { return 0; }
}
class WC_Order_Item_Shipping {
	private $method_id;
	public function __construct( $method_id ) { $this->method_id = $method_id; }
	public function get_method_id() { return $this->method_id; }
}
class WC_Order {
	private $id;
	private $items = [];
	private $meta;
	private $status;
	private $method;
	public function __construct( $id, $status, $method, array $items, array $meta = [] ) {
		$this->id     = $id;
		$this->status = $status;
		$this->method = $method;
		$this->meta   = $meta;
		foreach ( $items as $item_id => $item ) {
			$this->items[ $item_id ] = new WC_Order_Item_Product( $item[0], $item[1], ! empty( $item[2] ) );
		}
	}
	public function get_id() { return $this->id; }
	public function get_order_number() { return (string) $this->id; }
	public function get_status() { return $this->status; }
	public function has_status( $statuses ) { return in_array( $this->status, (array) $statuses, true ); }
	public function get_items( $type = 'line_item' ) { return $this->items; }
	public function get_shipping_methods() { return [ new WC_Order_Item_Shipping( $this->method ) ]; }
	public function get_meta( $key ) { return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : ''; }
	public function get_qty_refunded_for_item( $item_id ) { return 0; }
	public function get_shipping_total() { return isset( $this->meta['shipping'] ) ? $this->meta['shipping'] : '0.00'; }
	public function get_total_shipping_refunded() { return 0; }
	public function get_edit_order_url() { return 'https://shop.test/wp-admin/admin.php?page=wc-orders&action=edit&id=' . $this->id; }
	public function get_formatted_billing_full_name() { return 'Sam Example'; }
}

$orders = [
	// The combined box and its two orders.
	7200 => new WC_Order( 7200, 'fulfillment', 'flat_rate', [ 92011 => [ 'Sample Tang', 2 ], 92021 => [ 'Sample Wrasse', 1 ] ], [ 'shipping' => '0.00', '_fishotel_shipping_date' => '2026-12-08' ] ),
	7201 => new WC_Order( 7201, 'processing', 'flat_rate', [ 9201 => [ 'Sample Tang', 2 ], 9202 => [ 'Gift Card $50', 1, true ] ], [ 'shipping' => '45.00', '_fishotel_shipping_date' => '2026-12-08', '_fishotel_fulfilled_by_order' => 7200 ] ),
	7202 => new WC_Order( 7202, 'processing', 'flat_rate', [ 9203 => [ 'Sample Wrasse', 1 ] ], [ 'shipping' => '0.00', '_fishotel_shipping_date' => '2026-12-08', '_fishotel_fulfilled_by_order' => 7200 ] ),
	// An order of fish only.
	7300 => new WC_Order( 7300, 'processing', 'flat_rate', [ 9301 => [ 'Sample Goby', 1 ] ], [ 'shipping' => '45.00', '_fishotel_shipping_date' => '2026-12-08' ] ),
];
const SCENES = [ 'box' => 7200, 'plain' => 7300 ];

function wc_get_order( $id ) {
	global $orders;
	return isset( $orders[ (int) $id ] ) ? $orders[ (int) $id ] : false;
}
function fishotel_is_fulfillment( $order ) { return 7200 === $order->get_id(); }
function fishotel_fulfillment_get_sources( $order ) { return 7200 === $order->get_id() ? [ 7201, 7202 ] : []; }

// ShipTracker 1.9.18: packing and "How it went out", no letters.
class FST_Settings {
	public static function get_standard_boxes() {
		return [
			[ 'name' => 'Cube 12', 'length' => '12', 'width' => '12', 'height' => '12', 'dims' => '12x12x12', 'foam_cost' => '1.80', 'paper_cost' => '0.40' ],
		];
	}
	public static function get_label_sources() { return [ 'Partner A' ]; }
}
class FST_Shipment {
	public static function get_by_order( $order_id ) { return []; }
	public static function get_order_boxes( $order_ids ) { return []; }
	public static function get_box_cost( $tracking_number ) { return null; }
}
class FST_Carrier {
	public static function get_status_color( $status ) { return '#2271b1'; }
	public static function get_status_label( $status ) { return ucwords( str_replace( '_', ' ', $status ) ); }
}
class FST_Order {
	public function set_ship_mode( $order_id, array $args ) { return []; }
}
class FST_Ship_Mode {
	public static function describe( $order ) {
		$mode = (string) $order->get_meta( '_fst_ship_mode' );
		$date = (string) $order->get_meta( '_fst_ship_mode_date' );
		return [ 'mode' => '' === $mode ? 'label' : $mode, 'with_order_id' => null, 'with_order_number' => null, 'date' => '' === $date ? null : $date, 'materials' => null, 'materials_total' => null ];
	}
	public static function get_riders_of( $order_id ) { return []; }
	public static function host_order_ids( $order ) { return [ $order->get_id() ]; }
}
class FST_Supplies {
	const SUPPLIES = [
		[ 'id' => 3, 'name' => 'Fish bag', 'unit' => 'each', 'counted' => true, 'role' => 'fish_bag', 'box_name' => '', 'price_each' => '0.1100', 'on_hand' => '412.00', 'recount_needed' => false, 'low' => false ],
		[ 'id' => 6, 'name' => 'Cube 12 box', 'unit' => 'each', 'counted' => true, 'role' => 'box', 'box_name' => 'Cube 12', 'price_each' => '1.2500', 'on_hand' => '18.00', 'recount_needed' => false, 'low' => false ],
	];
	public static function get_supplies() { return self::SUPPLIES; }
	public static function order_pack_action( $order ) { return ''; }
	public static function get_box_materials( $tracking_number ) { return null; }
	public static function fish_count( $order, $item_ids = null ) {
		$count = 0;
		foreach ( $order instanceof WC_Order ? $order->get_items() : [] as $item_id => $item ) {
			if ( null === $item_ids || in_array( (int) $item_id, array_map( 'intval', $item_ids ), true ) ) {
				$count += $item->get_quantity();
			}
		}
		return $count;
	}
	public static function get_default_materials( $fish_count, $action ) {
		$boxes = [];
		foreach ( FST_Settings::get_standard_boxes() as $box ) {
			$boxes[] = [ 'name' => $box['name'], 'dims' => $box['dims'], 'materials' => [ 'lines' => [], 'foam_cost' => $box['foam_cost'], 'paper_cost' => $box['paper_cost'] ] ];
		}
		return [ 'boxes' => $boxes, 'custom' => [ 'lines' => [ [ 'supply_id' => 3, 'qty' => (string) $fish_count ] ], 'foam_cost' => '0.00', 'paper_cost' => '0.00' ] ];
	}
}

if ( ! isset( SCENES[ $opts['scene'] ] ) ) {
	fwrite( STDERR, "unknown scene\n" );
	exit( 2 );
}

if ( 'on' === $opts['rule'] ) {
	require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/reorder-helpers.php';
}
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-shipment-cost.php';
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-packing-prefill.php';
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-shipments-metabox.php';

FisHotel_Shipments_Metabox::render( $orders[ SCENES[ $opts['scene'] ] ] );
