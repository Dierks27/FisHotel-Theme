<?php
/**
 * Local pickup (theme v1.33.0) on the Shipments meta box. Renders the real
 * class and template against stand-ins for WordPress, WooCommerce and
 * ShipTracker 1.9.18 (packing and "How it went out"). No WordPress, no
 * database.
 *
 *   php tests/shipments-pickup-render-test.php
 *
 * On a pickup order (order meta _fishotel_pickup = '1', or a Local pickup
 * shipping line) with no shipment and no stored mark:
 *   - "How it went out" opens on "Local pickup — no label" (shown, not
 *     stored: nothing is saved until the button is pressed), with the
 *     pickup day and the bags the box already suggests;
 *   - the button reads "Collected — complete the order" and carries this
 *     order's own nonce; the plain Save is not offered while Local pickup
 *     is picked;
 *   - an unpaid (on-hold) pickup shows the same, with the button off and
 *     "Not paid yet";
 *   - a pickup with no day says so;
 *   - above the Add Shipment form: "This order is a local pickup. To ship
 *     it instead, see the date box.";
 *   - a collected pickup (Completed, marked by ShipTracker) reads as any
 *     marked local pickup does, with no button.
 * A shipped order's box is — to the character — the box without the
 * pickup code loaded, and so is a pickup's box when the theme's pickup
 * code is not there.
 *
 * Each rendering runs in a child process:
 *
 *   php tests/shipments-pickup-render-test.php --scene=pickup --pickup=on
 *
 * prints that scene's HTML (scenes: pickup, onhold, noday, done, ship;
 * pickup: on, off — "off" renders without inc/order-fulfillment/pickup.php).
 *
 * All orders, customers, boxes and fish here are invented.
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

$opts = [ 'scene' => '', 'pickup' => 'on', 'theme' => dirname( __DIR__ ) ];
foreach ( array_slice( $argv, 1 ) as $arg ) {
	if ( preg_match( '/^--(scene|pickup|theme)=(.+)$/', $arg, $m ) ) {
		$opts[ $m[1] ] = $m[2];
	}
}

// ── The parent: render every case in a child and look at the HTML ───────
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
	/** The HTML of one scene. */
	function render( $scene, $pickup = 'on' ) {
		$output = [];
		$code   = 1;
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --scene=' . escapeshellarg( $scene ) . ' --pickup=' . escapeshellarg( $pickup ) . ' --theme=' . escapeshellarg( $GLOBALS['opts']['theme'] ) . ' 2>&1', $output, $code );
		$html = implode( "\n", $output );
		check( "$scene / pickup code $pickup renders", 0 === $code && false !== strpos( $html, 'class="fishotel-shipments-metabox"' ) && false === strpos( $html, 'Warning' ) && false === strpos( $html, 'Notice' ) && false === strpos( $html, 'Fatal' ), substr( $html, 0, 400 ) );
		return $html;
	}
	/** The part of the HTML from one marker up to another. */
	function part( $html, $from, $to ) {
		$start = strpos( $html, $from );
		if ( false === $start ) {
			return '';
		}
		$end = strpos( $html, $to, $start );
		return false === $end ? substr( $html, $start ) : substr( $html, $start, $end - $start );
	}
	/** Text with tags and runs of white space collapsed. */
	function words( $html ) {
		return trim( preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) );
	}
	/** The option of "How it went out" that is selected. */
	function picked( $html ) {
		return preg_match( '/<option value="([a-z_]+)"\s*selected=\'selected\'>/', part( $html, 'id="fhsm-ship-mode"', '</select>' ), $m ) ? $m[1] : '';
	}
	/** The Collected button's tag, '' when there is none. */
	function collected_button( $html ) {
		return preg_match( '/<button[^>]*fhsm-pickup-collected[^>]*>/', $html, $m ) ? $m[0] : '';
	}

	echo "A paid pickup with its day, nothing marked yet\n";
	$html = render( 'pickup' );
	check( '"How it went out" opens on Local pickup', 'local' === picked( $html ), picked( $html ) );
	check( 'shown, not stored: the box keeps data-mode="label"', false !== strpos( $html, '<div class="fhsm-ship-mode" data-mode="label" data-pickup="1">' ), substr( $html, (int) strpos( $html, '<div class="fhsm-ship-mode"' ), 120 ) );
	check( 'the Local pickup part is open', false !== strpos( $html, '<div class="fhsm-ship-mode-local">' ) );
	check( 'with the bags the box already suggests (its packing block)', false !== strpos( part( $html, '<div class="fhsm-ship-mode-local">', '<div class="fhsm-ship-mode-with"' ), 'fhsm-pickup' ) && false !== strpos( part( $html, '<div class="fhsm-ship-mode-local">', '<div class="fhsm-ship-mode-with"' ), 'class="fhsm-packing' ) );
	$day = words( part( $html, '<p class="fhsm-pickup-day">', '</p>' ) );
	check( 'and the pickup day', 'Pickup day: Saturday, December 5, 2026' === $day, $day );
	$button = collected_button( $html );
	check( 'the button "Collected — complete the order"', '' !== $button && 'Collected — complete the order' === words( part( $html, $button, '</button>' ) ), $button );
	check( 'it is on', '' !== $button && false === strpos( $button, 'disabled' ) );
	check( 'it carries this order\'s own nonce', false !== strpos( $button, 'data-nonce="nonce-fishotel_pickup_collected_6101"' ), $button );
	check( 'the plain Save is hidden while Local pickup is picked', 1 === preg_match( '/<p class="fhsm-ship-mode-actions" hidden>/', $html ) );
	$above = words( part( $html, '<div class="fhsm-add-shipment">', '<h3>' ) );
	check( 'above Add Shipment: how to ship it instead', 'This order is a local pickup. To ship it instead, see the date box.' === $above, $above );
	check( 'that line is there once', 1 === substr_count( $html, 'This order is a local pickup.' ) );
	check( 'no "Adding a shipment takes the Local pickup mark off" (nothing is marked)', false === strpos( $html, 'fhsm-ship-mode-ends' ) );
	check( 'the Add Shipment form is still there', false !== strpos( $html, 'id="fhsm-save-shipment"' ) );

	echo "\nAn unpaid (on-hold) pickup\n";
	$html   = render( 'onhold' );
	$button = collected_button( $html );
	check( 'opens on Local pickup too', 'local' === picked( $html ) );
	check( 'the button is there but off', '' !== $button && false !== strpos( $button, 'disabled' ), $button );
	check( 'and says "Not paid yet"', 1 === preg_match( '/<span class="fhsm-pickup-unpaid">Not paid yet<\/span>/', $html ) );

	echo "\nA pickup with no day yet (marked, no day)\n";
	$html = render( 'noday' );
	check( 'opens on Local pickup', 'local' === picked( $html ) );
	$day = words( part( $html, '<p class="fhsm-pickup-day">', '</p>' ) );
	check( 'says the day is not chosen', 'Pickup day: not chosen yet — set it in the date box.' === $day, $day );
	check( 'Collected can still be pressed', '' !== collected_button( $html ) && false === strpos( collected_button( $html ), 'disabled' ) );

	echo "\nA collected pickup (Completed, marked by ShipTracker)\n";
	$html = render( 'done' );
	check( 'reads as a marked local pickup', false !== strpos( words( $html ), 'Local pickup — no label, so no label cost. Marked November 30, 2026.' ), words( part( $html, '<div class="fhsm-ship-mode"', '<p class="fhsm-ship-mode-pick">' ) ) );
	check( 'no Collected button', '' === collected_button( $html ) );
	check( 'no pickup day line', false === strpos( $html, 'fhsm-pickup-day' ) );
	check( 'no "To ship it instead, see the date box" over the form of a finished order (review: owner eyes, finding 11)', false === strpos( $html, 'To ship it instead' ) );

	echo "\nAn order with only a Local pickup line and no marker (no Batch answer): as theme 1.32.1\n";
	$html = render( 'lineonly' );
	check( 'not opened on Local pickup', 'local' !== picked( $html ), picked( $html ) );
	check( 'no Collected button and no pickup line', '' === collected_button( $html ) && false === strpos( $html, 'This order is a local pickup' ) );

	echo "\nA shipped order\n";
	$on  = render( 'ship', 'on' );
	$off = render( 'ship', 'off' );
	check( 'opens on "Shipped with a label", as before', 'label' === picked( $on ) );
	check( 'nothing of pickups on it (no button, no day, no line)', false === strpos( $on, 'fhsm-pickup-collected' ) && false === strpos( $on, 'fhsm-pickup-day' ) && false === strpos( $on, 'data-pickup' ) && false === strpos( $on, 'This order is a local pickup' ) );
	check( 'the box is — to the character — the box without the pickup code', $on === $off, 'lengths ' . strlen( $on ) . ' / ' . strlen( $off ) );

	echo "\nA pickup when the theme's pickup code is not loaded\n";
	$off = render( 'pickup', 'off' );
	check( 'the box of before: on "Shipped with a label", no button, no line', 'label' === picked( $off ) && '' === collected_button( $off ) && false === strpos( $off, 'data-pickup' ) && false === strpos( $off, 'This order is a local pickup' ) );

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
class WC_Order_Item_Product {
	private $name;
	private $qty;
	public function __construct( $name, $qty ) { $this->name = $name; $this->qty = $qty; }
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
			$this->items[ $item_id ] = new WC_Order_Item_Product( $item[0], $item[1] );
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

$pickup_meta = [ 'shipping' => '0.00', '_fishotel_pickup' => '1', '_fishotel_pickup_date' => '2026-12-05' ];
$orders      = [
	// A paid pickup with its day.
	6101 => new WC_Order( 6101, 'processing', 'local_pickup', [ 8101 => [ 'Yellow Tang', 2 ] ], $pickup_meta ),
	// The same, not paid yet.
	6102 => new WC_Order( 6102, 'on-hold', 'local_pickup', [ 8102 => [ 'Royal Gramma', 1 ] ], $pickup_meta ),
	// A pickup known by its shipping line only, with no day.
	6103 => new WC_Order( 6103, 'processing', 'local_pickup', [ 8103 => [ 'Firefish Goby', 1 ] ], [ 'shipping' => '0.00', '_fishotel_pickup' => '1' ] ),
	// A collected pickup: Completed, marked by ShipTracker.
	6104 => new WC_Order( 6104, 'completed', 'local_pickup', [ 8104 => [ 'Six Line Wrasse', 1 ] ], $pickup_meta + [ '_fst_ship_mode' => 'local', '_fst_ship_mode_date' => '2026-11-30 15:10:00' ] ),
	// A shipped order.
	6105 => new WC_Order( 6105, 'processing', 'flat_rate', [ 8105 => [ 'Coral Beauty Angelfish', 1 ] ], [ 'shipping' => '45.00', '_fishotel_shipping_date' => '2026-12-08' ] ),
	6106 => new WC_Order( 6106, 'processing', 'local_pickup', [ 8106 => [ 'Banggai Cardinal', 1 ] ], [ 'shipping' => '0.00', '_fishotel_shipping_date' => '2026-12-08' ] ),
];
const SCENES = [ 'pickup' => 6101, 'onhold' => 6102, 'noday' => 6103, 'done' => 6104, 'ship' => 6105, 'lineonly' => 6106 ];

function wc_get_order( $id ) {
	global $orders;
	return isset( $orders[ (int) $id ] ) ? $orders[ (int) $id ] : false;
}
function fishotel_is_fulfillment( $order ) { return false; }
function fishotel_fulfillment_get_sources( $order ) { return []; }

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

if ( 'on' === $opts['pickup'] && file_exists( FISHOTEL_THEME_DIR . '/inc/order-fulfillment/pickup.php' ) ) {
	require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/pickup.php';
}
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-shipment-cost.php';
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-packing-prefill.php';
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-shipments-metabox.php';

FisHotel_Shipments_Metabox::render( $orders[ SCENES[ $opts['scene'] ] ] );
