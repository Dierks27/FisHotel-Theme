<?php
/**
 * Test for the quarantine days beside the fish lines of an invoice (v1.35.0,
 * inc/invoice-qt-dates.php): Received · Finished QT · and where the fish
 * came from.
 *
 * A customer who pre-bought a fish looks at the invoice, not the shop. Each
 * fish line of an invoice shows THAT customer's fish's own days. The days
 * come from the FisHotel Misc plugin's per-line answer (0.46.28 and later):
 * fishotel_cleanroom_order_dates( order id ) and
 * fishotel_cleanroom_invoice_dates( invoice product id ), one question per
 * order / invoice. Misc answers null while its switch "Show real quarantine
 * dates on fish pages" is off: then nothing new is printed anywhere and no
 * page header changes. Misc 0.46.27 or older (the functions missing): nothing.
 * The fish-page answer (fishotel_cleanroom_public_facts) and products found
 * by name are never used: that is what showed another group's days in 1.34.0.
 *
 * The owner's words: "Customer should see the Received Date - Finished QT
 * Date - And the Release Date - Just that simple... Also the location of
 * origin", and, on a plan that greyed a day still to come: "No - just put
 * all of the ones that we discussed on there. Don't even change it." So
 * every dated fish line shows ONE row of small capsules in the same look.
 * Then, on the three-day row: "we change that 'Ready to Ship' to simply
 * 'Finished QT'. Then we will only have two dates", and on the mock-up:
 * "Yes switch to that - keep the origin". So: "Received 11-10",
 * "Finished QT 12-08", "From Invented Isle" (the origin only when Misc gives
 * one). The Finished QT capsule's day is the READY-TO-SHIP day (Misc's ready /
 * ready_planned). The real Clean Room day (finished_qt / finished_qt_planned
 * in Misc's answer, the staff "Finished QT") never reaches a customer page:
 * not in text, titles, attributes or JSON (section 15).
 * A day still to come is the planned day: the look does not change, only the
 * title and the screen-reader text add "(planned)". The word "release" is in
 * nothing a customer reads. Days MM-DD, "-YY" only when the year is not this
 * one. Customer e-mails (HTML and plain) and the PDF invoice print NO dates
 * and no origin at all, whatever the mode.
 *
 * Places: the invoice's own page (<li>, <br> and <p> lines), the cart, the
 * checkout (the full-width row under the invoice), the order confirmation and
 * My Account order view. Stubs stand in for WordPress, WooCommerce and Misc;
 * all fish, places and data are invented.
 *
 *   php tests/invoice-qt-dates-test.php
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}
if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );

// ── Stubs ───────────────────────────────────────────────────────────────
$GLOBALS['hooks'] = [];
function add_action( $hook, $cb = null ) { $GLOBALS['hooks'][] = $hook; }
function add_filter( $hook, $cb = null ) { $GLOBALS['hooks'][] = $hook; }
$GLOBALS['gate'] = null; // null = no filter added
function apply_filters( $hook, $value ) { return ( 'fishotel_invoice_qt_dates' === $hook && null !== $GLOBALS['gate'] ) ? $GLOBALS['gate'] : $value; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function __( $t, $d = '' ) { return $t; }
function wp_date( $f, $ts = null ) { return '2026-11-28'; }
$GLOBALS['doing'] = [];
function doing_action( $h ) { return in_array( $h, $GLOBALS['doing'], true ); }
$GLOBALS['did'] = [];
function did_action( $h ) { return $GLOBALS['did'][ $h ] ?? 0; }
$GLOBALS['ajax'] = false;
function wp_doing_ajax() { return $GLOBALS['ajax']; }
function wp_doing_cron() { return ! empty( $GLOBALS['cron'] ); }
$GLOBALS['endpoint'] = ''; // the WooCommerce endpoint of the page being printed ('' = none)
function is_wc_endpoint_url( $e = false ) { return false === $e ? '' !== $GLOBALS['endpoint'] : $GLOBALS['endpoint'] === $e; }
$GLOBALS['is_cart'] = true;
function is_cart() { return $GLOBALS['is_cart']; }
$GLOBALS['is_product'] = false;
$GLOBALS['queried']    = 0;
function is_product() { return $GLOBALS['is_product']; }
function get_queried_object_id() { return $GLOBALS['queried']; }
$GLOBALS['nocache'] = 0;
function nocache_headers() { $GLOBALS['nocache']++; }
$GLOBALS['get_posts'] = 0;
function get_posts( $args ) { $GLOBALS['get_posts']++; return []; }
function get_post_type( $id ) { return 'product'; }
function fishotel_is_quarantined_fish( $id ) { return in_array( (int) $id, [ 101, 102 ], true ); }
function get_the_terms( $id, $tax ) { return ( (int) $id >= 900 ) ? [ (object) [ 'slug' => 'invoices' ] ] : [ (object) [ 'slug' => 'quarantined-fish' ] ]; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }

// The fish-page answer (Misc 0.46.24+): a FREE decoy group of Blue Example
// Tang, released on other days. 1.34.0 printed this under a paid line.
$GLOBALS['public_asked'] = 0;
function fishotel_cleanroom_public_facts( $id ) {
	$GLOBALS['public_asked']++;
	return [ 'all' => [ 'state' => 'released', 'checkin_from' => '2026-10-20', 'checkin_to' => '2026-10-20', 'release_from' => '2026-11-17', 'release_to' => '2026-11-17' ], 'sizes' => [], 'unsized' => false ];
}

class WC_Data {}
class WC_Product extends WC_Data {
	public $id; public $name; public $type; public $parent; public $meta; public $desc;
	function __construct( $id, $name, $type = 'simple', $parent = 0, $meta = [], $desc = '' ) { $this->id = $id; $this->name = $name; $this->type = $type; $this->parent = $parent; $this->meta = $meta; $this->desc = $desc; }
	function get_id() { return $this->id; }
	function get_name() { return $this->name; }
	function is_type( $t ) { return $this->type === $t; }
	function get_parent_id() { return $this->parent; }
	function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
	function get_description() { return $this->desc; }
}
class WC_Order_Item extends WC_Data {
	public $id; public $name; public $pid; public $meta; public $order_id;
	function __construct( $id, $name, $pid = 0, $meta = [], $order_id = 500 ) { $this->id = $id; $this->name = $name; $this->pid = $pid; $this->meta = $meta; $this->order_id = $order_id; }
	function get_id() { return $this->id; }
	function get_name() { return $this->name; }
	function get_product_id() { return $this->pid; }
	function get_variation_id() { return 0; }
	function get_order_id() { return $this->order_id; }
	function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
}
class WC_Order_Item_Product extends WC_Order_Item {}
class WC_Order_Item_Fee extends WC_Order_Item {}
class WC_Order {
	public $id; public $status; public $meta; public $items = [];
	function __construct( $id, $status = 'on-hold', $meta = [] ) { $this->id = $id; $this->status = $status; $this->meta = $meta; }
	function get_id() { return $this->id; }
	function get_status() { return $this->status; }
	function has_status( $s ) { return in_array( $this->status, (array) $s, true ); }
	function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
	function get_item( $id ) { return $this->items[ $id ] ?? false; }
}

// Invoices (all invented). 900: built in the Invoices section, with the
// JSON the Invoices section writes (a nameless row first: raw index 1 is
// the first fish). 902: the same fish written as <br> lines. 903: as <p>
// lines. 904: hand-made (no JSON).
$json900 = json_encode( [
	[ 'name' => '', 'qty' => 1, 'price' => 0 ],
	[ 'name' => 'Blue Example Tang', 'qty' => 1, 'price' => 90, 'kind' => 'fish' ],
	[ 'name' => 'Example Firefish', 'qty' => 2, 'price' => 12, 'kind' => 'fish' ],
	[ 'name' => 'Credit: lost fish', 'qty' => 1, 'price' => -34, 'kind' => 'credit' ],
	[ 'name' => 'Example Wrasse', 'qty' => 1, 'price' => 82, 'kind' => 'fish' ],
	[ 'name' => 'Invented Basslet', 'qty' => 1, 'price' => 15, 'kind' => 'fish' ],
	[ 'name' => 'Example Pair &amp; Goby', 'qty' => 1, 'price' => 20, 'kind' => 'fish' ],
] );
$desc900 = "<ul>\n<li>Blue Example Tang x1 — \$90</li>\n<li>Example Firefish x2 — \$12</li>\n<li>Credit: lost fish — -\$34</li>\n<li>Example Wrasse x1 — \$82</li>\n<li>Invented Basslet x1 — \$15</li>\n<li>Example Pair &amp; Goby x1 — \$20</li>\n</ul>";
$GLOBALS['products'] = [
	900 => new WC_Product( 900, 'exhandle Invoice (11/20/26)', 'simple', 0, [ '_fh_invoice_lines' => $json900 ], $desc900 ),
	902 => new WC_Product( 902, 'exbr Invoice (11/21/26)', 'simple', 0, [ '_fh_invoice_lines' => $json900 ], '' ),
	903 => new WC_Product( 903, 'expara Invoice (11/21/26)', 'simple', 0, [ '_fh_invoice_lines' => $json900 ], '' ),
	904 => new WC_Product( 904, 'exhand Invoice (11/22/26)', 'simple', 0, [], "<ul><li>Blue Example Tang x1 — \$90</li></ul>" ),
	101 => new WC_Product( 101, 'Blue Example Tang' ),
];
function wc_get_product( $id ) { return $GLOBALS['products'][ (int) $id ] ?? null; }

// The Misc per-line answer (0.46.28), defined further down (first: Misc 0.46.27).
$GLOBALS['switch'] = false;
$GLOBALS['order_asked']   = [];
$GLOBALS['invoice_asked'] = [];
/**
 * A Misc line answer: Received, the Ready to ship day (reached or planned) and the origin. $ready set = state
 * "ready". $fin / $finp are the group's Clean Room day (reached / planned): Misc no longer sends it (the owner's
 * "wiggle room"), so a() leaves it out; a_old() is the answer of a Misc from before, which still carried it.
 */
function a( $name, $in, $fin = null, $finp = null, $ready = null, $readyp = null, $origin = [], $state = null ) {
	return [ 'name' => $name, 'state' => $state ?: ( $ready ? 'ready' : 'in_quarantine' ), 'checked_in' => (array) $in, 'ready' => $ready, 'ready_planned' => $readyp, 'origin' => $origin ];
}
function a_old( $name, $in, $fin = null, $finp = null, $ready = null, $readyp = null, $origin = [], $state = null ) {
	return [ 'name' => $name, 'state' => $state ?: ( $ready ? 'ready' : 'in_quarantine' ), 'checked_in' => (array) $in, 'finished_qt' => $fin, 'finished_qt_planned' => $finp, 'ready' => $ready, 'ready_planned' => $readyp, 'origin' => $origin ];
}
$GLOBALS['invoice_answers'] = [
	900 => [
		'1' => a( 'Blue Example Tang', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [ 'Invented Isle' ] ),
		'2' => a( 'Example Firefish', '2026-11-07', null, '2026-11-30', null, '2026-12-05' ),
		'4' => a( 'Example Wrasse', [ '2026-11-03', '2026-10-25' ], '2026-11-20', null, null, '2026-12-09', [ 'Invented Isle', 'Coral Bay', 'Lagoon Reef' ] ),
		// 5 (Invented Basslet): no entry — no group known.
		'6' => a( 'Example Pair &amp; Goby', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [ 'Coral Bay' ] ),
	],
	904 => [], // hand-made, before payment: Misc knows no group
];
$GLOBALS['invoice_answers'][902] = $GLOBALS['invoice_answers'][900];
$GLOBALS['invoice_answers'][903] = $GLOBALS['invoice_answers'][900];
$GLOBALS['order_answers'] = [
	500 => [
		'11'   => a( 'Blue Example Tang', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [ 'Invented Isle' ] ),
		'12'   => a( 'Example Firefish', '2026-11-07', null, '2026-11-30', null, '2026-12-05' ),
		'13'   => a( 'Blue Example Tang', '2026-10-30', '2026-11-14', null, '2026-11-27' ), // an ordinary shop line: never printed
		'14'   => a( 'Another Name', '2026-10-30', '2026-11-14', null, '2026-11-27' ),      // name differs from the line
		'15:1' => a( 'Blue Example Tang', [ '2026-10-20', '2026-10-30' ], '2026-11-14', null, '2026-11-27' ),
		'15:2' => a( 'Example Wrasse', [ '2026-10-20', '2026-10-25', '2026-11-07' ], null, '2026-11-30', null, '2026-12-05', [ 'Coral Bay' ] ),
		'16'   => a( 'Example Damsel', '2026-11-07', null, null, null, '2026-12-05' ),         // no plan: no Finished QT day
		'18'   => a( 'Example Hawk', '2026-10-30', '2026-11-14', null, '2026-12-20' ),       // "ready" in the future: broken
		'19'   => array_merge( a( 'Example Clown', '2026-10-30', '2026-11-14', null, '2026-11-27' ), [ 'tank' => 'QT-3' ] ), // outside the contract
		'20'   => a( 'Example Chromis', 'soon', '2026-11-14', null, '2026-11-27' ),          // a bad date
		'21:0' => a( 'Example Tang & <Co>', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [ 'Isle <b>&</b> Reef' ] ), // a name and a place to escape
		'21:1' => a( 'Another Wrasse', '2026-10-30', '2026-11-14', null, '2026-11-27' ),      // not row 1's name
	],
	501 => [ '11' => a( 'Blue Example Tang', '2026-10-30', '2026-11-14', null, '2026-11-27' ) ],
];
$GLOBALS['misc_throws'] = false;

$root = dirname( __DIR__ );
require_once $root . '/inc/us-dates.php';
require_once $root . '/inc/qt-record.php';
require_once $root . '/inc/product-facts.php';
require_once $root . '/inc/invoice-lines.php';
$file = $root . '/inc/invoice-qt-dates.php';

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
function j( $v ) { return json_encode( $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); }
function out( $fn ) { ob_start(); $fn(); return ob_get_clean(); }
/** What a reader sees. */
function seen( $html ) { return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( preg_replace( '~<br\s*/?>|</(?:li|p|div)>~i', ' ', (string) $html ) ), ENT_QUOTES, 'UTF-8' ) ) ); }
/** What a sighted reader sees (the screen-reader text left out). */
function looks( $html ) { return seen( str_replace( [ '<span class="fh-inv-qt-list__', '<span class="fh-inv-qt-pill"' ], [ ' <span class="fh-inv-qt-list__', ' <span class="fh-inv-qt-pill"' ], preg_replace( '~<span class="fh-sr-only">.*?</span>~s', '', (string) $html ) ) ); }
/** What a screen reader says (the visible short words left out). */
function said( $html ) { preg_match_all( '~<span class="fh-sr-only">(.*?)</span>~s', (string) $html, $m ); return seen( implode( ' ', $m[1] ) ); }
/** Every title. */
function titles( $html ) { preg_match_all( '~title="([^"]*)"~', (string) $html, $m ); return array_map( function ( $t ) { return html_entity_decode( $t, ENT_QUOTES, 'UTF-8' ); }, $m[1] ); }

check( 'inc/invoice-qt-dates.php exists', file_exists( $file ) );
if ( file_exists( $file ) ) {
	require_once $file;
}
$D = 'FisHotel_Invoice_QT_Dates';
if ( ! class_exists( $D ) ) {
	check( 'class FisHotel_Invoice_QT_Dates', false );
	echo "\n$failures FAILED\n";
	exit( 1 );
}
$need = [ 'available', 'clean', 'short_day', 'pill_words', 'pills', 'annotate_list', 'cart_item', 'checkout_row', 'includes_key', 'order_item', 'product_description', 'no_cache', 'forget', 'mini_cart_start', 'mini_cart_end' ];
$missing = array_values( array_filter( $need, function ( $m ) use ( $D ) { return ! method_exists( $D, $m ); } ) );
check( 'the module has its parts (' . implode( ', ', $need ) . ')', ! $missing, 'missing: ' . implode( ', ', $missing ) );
check( 'FisHotel_Invoice_Lines::raw_fish_rows() and raw_rows() (rows with their raw JSON index)', method_exists( 'FisHotel_Invoice_Lines', 'raw_fish_rows' ) && method_exists( 'FisHotel_Invoice_Lines', 'raw_rows' ) );
if ( $missing || ! method_exists( 'FisHotel_Invoice_Lines', 'raw_fish_rows' ) || ! method_exists( 'FisHotel_Invoice_Lines', 'raw_rows' ) ) {
	echo "\n$failures FAILED\n";
	exit( 1 );
}
$today = '2026-11-28';

// Places, each as one string (used for "nothing anywhere" checks).
$inv  = $GLOBALS['products'][900];
$rich = FisHotel_Product_Facts::rich( $desc900, [] )['html'];
$o500 = new WC_Order( 500 );
$fish = new WC_Order_Item_Product( 11, 'Blue Example Tang', 0, [ '_fh_invoice_fish' => 1, '_fh_invoice_product_id' => 900 ] );
$fire = new WC_Order_Item_Product( 12, 'Example Firefish', 0, [ '_fh_invoice_fish' => 1, '_fh_invoice_product_id' => 900 ] );
$o500->items = [ 11 => $fish, 12 => $fire ];
$includes = [ [ 'key' => 'Includes', 'value' => 'Blue Example Tang × 1, Example Firefish × 2' ] ];
/** Both fish lines of order 500 through woocommerce_order_item_meta_end. */
function both_lines( $plain = false ) {
	global $D, $fish, $fire, $o500;
	return out( function () use ( $D, $fish, $fire, $o500, $plain ) { $D::order_item( 11, $fish, $o500, $plain ); $D::order_item( 12, $fire, $o500, $plain ); } );
}
function all_places() {
	global $D, $inv, $rich, $includes;
	$p = [];
	$p['invoice page'] = $D::product_description( $rich, $inv );
	$p['cart']         = j( $D::cart_item( $includes, [ 'data' => $inv ] ) );
	$p['checkout']     = $D::checkout_row( [ 'data' => $inv ] );
	$GLOBALS['endpoint'] = 'view-order';
	$p['order page']   = both_lines();
	$GLOBALS['endpoint'] = '';
	$p['headers'] = 0;
	$GLOBALS['is_product'] = true; $GLOBALS['queried'] = 900;
	$before = $GLOBALS['nocache'];
	$D::no_cache();
	$p['headers'] = $GLOBALS['nocache'] - $before;
	$GLOBALS['is_product'] = false;
	return $p;
}
function nothing_new( array $p ) {
	global $rich, $includes;
	return $rich === $p['invoice page'] && j( $includes ) === $p['cart'] && '' === $p['checkout'] && '' === $p['order page'] && 0 === $p['headers'];
}

echo "1. Misc 0.46.27 or older (no per-line answer): nothing anywhere, nothing looked up\n";
check( 'not available', false === $D::available() );
$GLOBALS['gate'] = true;
$p = all_places();
check( 'invoice page, cart, checkout, order page: unchanged; no cache header', nothing_new( $p ), j( $p ) );
check( 'no product looked up by name, the fish-page answer never asked', 0 === $GLOBALS['get_posts'] && 0 === $GLOBALS['public_asked'], $GLOBALS['get_posts'] . ' / ' . $GLOBALS['public_asked'] );
$GLOBALS['gate'] = null;

// Misc 0.46.28 arrives.
if ( true ) {
	function fishotel_cleanroom_order_dates( $order_id ) {
		$GLOBALS['order_asked'][] = (int) $order_id;
		if ( $GLOBALS['misc_throws'] ) {
			throw new RuntimeException( 'boom' );
		}
		return $GLOBALS['switch'] ? ( $GLOBALS['order_answers'][ (int) $order_id ] ?? [] ) : null;
	}
	function fishotel_cleanroom_invoice_dates( $product_id ) {
		$GLOBALS['invoice_asked'][] = (int) $product_id;
		return $GLOBALS['switch'] ? ( $GLOBALS['invoice_answers'][ (int) $product_id ] ?? [] ) : null;
	}
}

echo "2. Misc 0.46.28, switch OFF (as on the live site today): nothing new anywhere\n";
check( 'available (the filter defaults to on)', true === $D::available() );
$D::forget();
$p = all_places();
check( 'invoice page, cart, checkout, order page: unchanged; no cache header', nothing_new( $p ), j( $p ) );
check( '… and no name look-up, no fish-page answer', 0 === $GLOBALS['get_posts'] && 0 === $GLOBALS['public_asked'] );
check( 'DONOTCACHEPAGE not set', ! defined( 'DONOTCACHEPAGE' ) );

echo "   the emergency filter\n";
$GLOBALS['switch'] = true;
$GLOBALS['gate']   = false;
$D::forget();
$GLOBALS['order_asked'] = $GLOBALS['invoice_asked'] = [];
check( 'filter false: not available', false === $D::available() );
$p = all_places();
check( 'filter false: nothing anywhere, Misc never asked', nothing_new( $p ) && [] === $GLOBALS['order_asked'] && [] === $GLOBALS['invoice_asked'], j( $p ) );
$GLOBALS['gate'] = null;
check( 'the filter defaults to on', false !== strpos( (string) file_get_contents( $file ), "apply_filters( 'fishotel_invoice_qt_dates', true )" ) );

echo "3. clean(): the answer's shape, checked\n";
check( 'the keys the theme accepts: Received, the Ready to ship day and the origin — no Clean Room day', [ 'name', 'state', 'checked_in', 'ready', 'ready_planned', 'origin' ] === $D::ANSWER_KEYS, j( $D::ANSWER_KEYS ) );
$old = $D::clean( a_old( 'Blue Example Tang', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [ 'Invented Isle' ] ), 'Blue Example Tang', $today );
check( 'an answer from a Misc of before (it still carried the Clean Room day): kept the same, the Clean Room day thrown away unread', [ 'checked_in' => [ '2026-10-30' ], 'finished' => '2026-11-27', 'finished_planned' => false, 'origin' => [ 'Invented Isle' ] ] === $old && false === strpos( j( $old ), '11-14' ), j( $old ) );
check( '… whatever it held there (not a day, both set): still only the ready day', is_array( $D::clean( array_merge( a_old( 'X', '2026-10-30', null, null, '2026-11-27' ), [ 'finished_qt' => 'soon', 'finished_qt_planned' => [ 1 ] ] ), 'X', $today ) ) );
check( 'only one of the two old keys (no Misc ever sent that): nothing', null === $D::clean( array_merge( a( 'X', '2026-10-30', null, null, '2026-11-27' ), [ 'finished_qt' => null ] ), 'X', $today ) );
$c = $D::clean( a( 'Blue Example Tang', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [ 'Invented Isle' ] ), 'Blue Example Tang', $today );
check( 'clean(): a ready answer kept; "finished" is the READY day (11-27), the Clean Room day (11-14) is not kept at all', [ 'checked_in' => [ '2026-10-30' ], 'finished' => '2026-11-27', 'finished_planned' => false, 'origin' => [ 'Invented Isle' ] ] === $c, j( $c ) );
$q = $D::clean( a( 'Example Firefish', '2026-11-07', null, '2026-11-30', null, '2026-12-05' ), 'Example Firefish', $today );
check( 'clean(): in QT: the planned READY day kept as "finished", marked planned; the planned Clean Room day dropped', [ 'checked_in' => [ '2026-11-07' ], 'finished' => '2026-12-05', 'finished_planned' => true, 'origin' => [] ] === $q, j( $q ) );
$late = $D::clean( a( 'Example Goby', '2026-10-20', null, '2026-11-04', null, '2026-11-17' ), 'Example Goby', $today );
check( 'clean(): a planned day already past is still shown (planned, never dropped: no hole)', is_array( $late ) && '2026-11-17' === $late['finished'] && true === $late['finished_planned'] && false === strpos( j( $late ), '2026-11-04' ), j( $late ) );
$noplan = $D::clean( a( 'Example Damsel', '2026-11-07', null, null, null, '2026-12-05' ), 'Example Damsel', $today );
check( 'clean(): no Clean Room day from Misc (no plan applies): makes no difference, Finished QT is the ready day', is_array( $noplan ) && '2026-12-05' === $noplan['finished'] && true === $noplan['finished_planned'], j( $noplan ) );
$noready = $D::clean( a_old( 'Example Damsel', '2026-11-07', null, '2026-11-30', null, null ), 'Example Damsel', $today );
check( 'clean(): no ready day from Misc (set or planned): no Finished QT day, even with a Clean Room day', is_array( $noready ) && null === $noready['finished'] && false === strpos( j( $noready ), '2026-11-30' ), j( $noready ) );
$shipped = $D::clean( a( 'Example Wrasse', [ '2026-11-10', '2026-10-28' ], '2026-11-20', null, null, '2026-12-09', [], 'checked_in' ), 'Example Wrasse', $today );
check( 'clean(): a shipped line (state checked_in) keeps its days; the check-in days sorted', is_array( $shipped ) && [ '2026-10-28', '2026-11-10' ] === $shipped['checked_in'], j( $shipped ) );
check( 'the answer\'s name differs from the line: nothing', null === $D::clean( a( 'Another Name', '2026-10-30', '2026-11-14', null, '2026-11-27' ), 'Blue Example Tang', $today ) );
check( 'names compare without case, spaces, dashes or entities', is_array( $D::clean( a( 'Example Pair &amp; Goby', '2026-10-30', '2026-11-14', null, '2026-11-27' ), '  example  PAIR & goby ', $today ) ) );
check( 'a key outside the contract (a tank): nothing', null === $D::clean( array_merge( a( 'X', '2026-10-30', '2026-11-14', null, '2026-11-27' ), [ 'tank' => 'QT-3' ] ), 'X', $today ) );
check( 'the 0.46.28 answer of the first build (expected_release, released_on): nothing', null === $D::clean( [ 'name' => 'X', 'state' => 'released', 'checked_in' => [ '2026-10-30' ], 'expected_release' => null, 'released_on' => '2026-11-27' ], 'X', $today ) );
check( 'a bad date: nothing', null === $D::clean( a( 'X', 'soon', '2026-11-14', null, '2026-11-27' ), 'X', $today ) );
check( 'a "ready" day in the future: nothing', null === $D::clean( a( 'X', '2026-10-30', '2026-11-14', null, '2026-12-20' ), 'X', $today ) );
$odd = $D::clean( a( 'X', '2026-10-30', '2026-12-01', null, null, '2026-12-20' ), 'X', $today );
check( 'a Clean Room day in the future: it is never shown, so it does not hide the line; Finished QT is the ready day', is_array( $odd ) && '2026-12-20' === $odd['finished'] && false === strpos( j( $odd ), '2026-12-01' ), j( $odd ) );
check( 'a Ready to ship day both reached and planned: nothing', null === $D::clean( a( 'X', '2026-10-30', null, null, '2026-11-27', '2026-11-28' ), 'X', $today ) && null === $D::clean( a_old( 'X', '2026-10-30', null, null, '2026-11-27', '2026-11-28' ), 'X', $today ) );
check( 'ready before it was received: nothing', null === $D::clean( a( 'X', '2026-11-20', '2026-11-21', null, '2026-11-10' ), 'X', $today ) );
check( 'a check-in day in the future: nothing', null === $D::clean( a( 'X', '2026-12-01', null, null, null, '2026-12-29' ), 'X', $today ) );
check( 'no check-in day: nothing', null === $D::clean( a( 'X', [], null, null, null, '2026-12-29' ), 'X', $today ) );
check( 'an unknown state ("released" is no word of this answer any more): nothing', null === $D::clean( a( 'X', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [], 'released' ), 'X', $today ) );
check( 'state "ready" with no ready day, or a ready day with another state: nothing', null === $D::clean( a( 'X', '2026-10-30', '2026-11-14', null, null, '2026-12-01', [], 'ready' ), 'X', $today ) && null === $D::clean( a( 'X', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [], 'in_quarantine' ), 'X', $today ) );
check( 'an origin that is not a list of words: nothing', null === $D::clean( a( 'X', '2026-10-30', '2026-11-14', null, '2026-11-27', null, 'Fiji' ), 'X', $today ) && null === $D::clean( a( 'X', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [ [ 'Fiji' ] ] ), 'X', $today ) );
$o = $D::clean( a( 'X', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [ '  Coral  Bay ', 'coral bay', '', str_repeat( 'Lagoon ', 12 ) ] ), 'X', $today );
check( 'origins: trimmed, each once, blanks dropped, at most 40 characters each', is_array( $o ) && 2 === count( $o['origin'] ) && 'Coral Bay' === $o['origin'][0] && mb_strlen( $o['origin'][1] ) <= 40, j( $o ) );
check( 'not an array: nothing', null === $D::clean( 'ready', 'X', $today ) );
// Review of 1.35.0 (finding 3 and the guards no test caught: T2, T8, T9).
$t2 = $D::clean( a( 'X', '2026-11-15', '2026-11-10', null, null, '2026-12-13' ), 'X', $today );
$t2p = $D::clean( a( 'X', '2026-11-15', null, '2026-10-15', null, '2026-12-13' ), 'X', $today );
check( 'a Clean Room day (reached or planned) before the fish were received: not shown, the line keeps its ready day', is_array( $t2 ) && is_array( $t2p ) && '2026-12-13' === $t2['finished'] && '2026-12-13' === $t2p['finished'] && ! preg_match( '/2026-11-10|2026-10-15/', j( [ $t2, $t2p ] ) ), j( [ $t2, $t2p ] ) );
check( 'a ready day (reached) before the last check-in: nothing', null === $D::clean( a( 'X', [ '2026-10-20', '2026-11-20' ], null, null, '2026-11-10', null, [], 'ready' ), 'X', $today ) );
check( 'a planned Ready to ship day before the fish were received (a sale day typed too early): nothing', null === $D::clean( a( 'X', '2026-11-22', null, '2026-12-07', null, '2026-11-01' ), 'X', $today ) );
check( 'a planned Ready to ship day that is no date: nothing (T9)', null === $D::clean( a( 'X', '2026-11-07', null, null, null, '2026-13-01' ), 'X', $today ) && null === $D::clean( a( 'X', '2026-11-07', null, null, null, 'soon' ), 'X', $today ) );
check( 'a place that is a number or true: nothing (T8)', null === $D::clean( a( 'X', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [ 42 ] ), 'X', $today ) && null === $D::clean( a( 'X', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [ true ] ), 'X', $today ) );
$lp = $D::clean( a( 'X', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [ 'Invented and Extremely Long Lagoon Reef of the Southern Sea' ] ), 'X', $today );
$lp = is_array( $lp ) ? (string) $lp['origin'][0] : '';
check( 'a long place is cut at a word with "…" (never mid-word), at most 40 characters', mb_strlen( $lp ) <= 40 && '…' === mb_substr( $lp, -1 ) && 0 === strpos( 'Invented and Extremely Long Lagoon Reef of the Southern Sea', mb_substr( $lp, 0, -1 ) . ' ' ), $lp );
$mp = $D::clean( a( 'X', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [ 'Invented and Extremely Long Lagoon Reef…' ] ), 'X', $today );
check( 'a place Misc already cut is printed as it came (not cut again)', is_array( $mp ) && 'Invented and Extremely Long Lagoon Reef…' === $mp['origin'][0], j( $mp ) );

echo "4. the pills' words, pure: Received · Finished QT (the ready day) · From\n";
check( 'a day this year: MM-DD', '11-27' === $D::short_day( '2026-11-27', $today ) && '12-05' === $D::short_day( '2026-12-05', $today ) );
check( 'a day in another year: MM-DD-YY', '01-05-27' === $D::short_day( '2027-01-05', $today ) && '12-20-25' === $D::short_day( '2025-12-20', $today ) );
/** [ [ label, day words, title ], … ] of a clean answer. */
function words3( $clean ) {
	global $D, $today;
	return array_map( function ( $p ) { return [ $p['k'], $p['d'], $p['long'] ]; }, $D::pill_words( (array) $clean, $today ) );
}
check( 'ready: three pills in this order, Received · Finished QT (the ready day, 11-27) · From', [
	[ 'Received', '10-30', 'Received 10-30-26' ],
	[ 'Finished QT', '11-27', 'Finished QT 11-27-26' ],
	[ 'From', 'Invented Isle', 'From Invented Isle' ],
] === words3( $c ), j( words3( $c ) ) );
check( 'still in QT: the same pills, Finished QT the planned ready day; "(planned)" only in the title; no origin pill when Misc has none', [
	[ 'Received', '11-07', 'Received 11-07-26' ],
	[ 'Finished QT', '12-05', 'Finished QT 12-05-26 (planned)' ],
] === words3( $q ), j( words3( $q ) ) );
check( 'no "In QT" pill, no "out", no "since", no tick, no "Ready to ship": only the two names and From', ! preg_match( '/In QT|\bout\b|since|✓|Checked|Ready to ship/u', j( words3( $q ) ) . j( words3( $c ) ) . j( words3( $late ) ) ) );
check( 'no Clean Room day from Misc: still Received and Finished QT (the ready day)', [ [ 'Received', '11-07', 'Received 11-07-26' ], [ 'Finished QT', '12-05', 'Finished QT 12-05-26 (planned)' ] ] === words3( $noplan ), j( words3( $noplan ) ) );
check( 'no ready day from Misc: the Finished QT pill left out (never the Clean Room day in its place)', [ 'Received' ] === array_column( words3( $noready ), 0 ), j( words3( $noready ) ) );
$two = (array) $D::clean( a( 'Example Wrasse', [ '2026-11-03', '2026-10-25' ], '2026-11-20', null, null, '2026-12-09', [ 'Invented Isle', 'Coral Bay', 'Lagoon Reef' ] ), 'Example Wrasse', $today );
check( 'a line over groups: Received lists each day, oldest first; Finished QT the latest ready day Misc gives; the origins: two, then "+1"', [
	[ 'Received', '10-25 & 11-03', 'Received 10-25-26 and 11-03-26' ],
	[ 'Finished QT', '12-09', 'Finished QT 12-09-26 (planned)' ],
	[ 'From', 'Invented Isle, Coral Bay +1', 'From Invented Isle, Coral Bay and Lagoon Reef' ],
] === words3( $two ), j( words3( $two ) ) );
$three = (array) $D::clean( a( 'Example Wrasse', [ '2026-10-20', '2026-10-25', '2026-11-07' ], null, '2026-11-30', null, '2026-12-05', [ 'Coral Bay', 'Invented Isle' ] ), 'Example Wrasse', $today );
check( 'three check-in days: each listed; two origins joined with "&"', [ 'Received', '10-20, 10-25 & 11-07', 'Received 10-20-26, 10-25-26 and 11-07-26' ] === words3( $three )[0] && [ 'From', 'Coral Bay & Invented Isle', 'From Coral Bay and Invented Isle' ] === words3( $three )[2], j( words3( $three ) ) );
$next = (array) $D::clean( a( 'Example Hawk', '2026-11-20', null, '2026-12-06', null, '2027-01-05' ), 'Example Hawk', $today );
check( 'a day next year carries its year', [ 'Finished QT', '01-05-27', 'Finished QT 01-05-27 (planned)' ] === words3( $next )[1], j( words3( $next ) ) );
$gone = (array) $D::clean( a( 'Example Wrasse', [ '2026-10-25', '2026-11-03' ], null, '2026-11-26', null, '2026-12-01', [], 'checked_in' ), 'Example Wrasse', $today );
check( 'a shipped line (Misc gives the days as they stood the day it went): Finished QT is the ready day it shipped with', [ [ 'Received', '10-25 & 11-03', 'Received 10-25-26 and 11-03-26' ], [ 'Finished QT', '12-01', 'Finished QT 12-01-26 (planned)' ] ] === words3( $gone ), j( words3( $gone ) ) );
$gone_r = (array) $D::clean( a( 'Example Wrasse', '2026-10-25', '2026-11-12', null, '2026-11-25', null, [ 'Coral Bay' ] ), 'Example Wrasse', $today );
check( 'a shipped line that was ready: Finished QT is its reached ready day, never its Clean Room day', [ [ 'Received', '10-25', 'Received 10-25-26' ], [ 'Finished QT', '11-25', 'Finished QT 11-25-26' ], [ 'From', 'Coral Bay', 'From Coral Bay' ] ] === words3( $gone_r ), j( words3( $gone_r ) ) );

echo "5. the pills as HTML: one look for every pill, titles, screen readers\n";
$h = $D::pills( (array) $c, $today );
check( 'one row: span.fh-inv-qt-pills holding the three pills, in order', 0 === strpos( $h, '<span class="fh-inv-qt-pills">' ) && 3 === substr_count( $h, '<span class="fh-inv-qt-pill" ' ) && 'Received 10-30 Finished QT 11-27 From Invented Isle' === looks( $h ), looks( $h ) );
$hq = $D::pills( $q, $today );
$classes = [];
preg_match_all( '~class="(fh-inv-qt-pill[^"]*)"~', $h . $hq . $D::pills( $two, $today ), $mm );
check( 'ALWAYS THE SAME LOOK: a day reached and a day still to come carry exactly the same classes (no tone, no "planned", no lighter style)', [ 'fh-inv-qt-pill', 'fh-inv-qt-pill__d', 'fh-inv-qt-pill__k', 'fh-inv-qt-pill__text', 'fh-inv-qt-pill__w', 'fh-inv-qt-pills' ] === array_values( array_unique( ( function ( $a ) { sort( $a ); return $a; } )( $mm[1] ) ) ), j( array_values( array_unique( $mm[1] ) ) ) );
check( 'a pill: its label and its day; each date a piece that never breaks inside', false !== strpos( $h, '<span class="fh-inv-qt-pill" title="Finished QT 11-27-26"><span class="fh-inv-qt-pill__text" aria-hidden="true"><span class="fh-inv-qt-pill__k">Finished QT</span> <span class="fh-inv-qt-pill__d"><span class="fh-inv-qt-pill__w">11-27</span></span></span>' ), $h );
$h2 = $D::pills( $two, $today );
check( '… two Received days: each date its own unbreakable piece, the " & " between them may wrap; a place is plain words that may wrap (found at 390px: "Invented Isle & Lagoon Reef" ran out of its capsule)', false !== strpos( $h2, '<span class="fh-inv-qt-pill__d"><span class="fh-inv-qt-pill__w">10-25</span> &amp; <span class="fh-inv-qt-pill__w">11-03</span></span>' ) && false !== strpos( $h2, '<span class="fh-inv-qt-pill__d">Invented Isle, Coral Bay +1</span>' ), $h2 );
check( 'titles: the full dates, "(planned)" for a day still to come', [ 'Received 11-07-26', 'Finished QT 12-05-26 (planned)' ] === titles( $hq ), j( titles( $hq ) ) );
check( 'screen readers hear the full words once per pill', 'Received 11-07-26. Finished QT 12-05-26 (planned).' === said( $hq ), said( $hq ) );
check( 'what a sighted reader sees on a fish still in QT: the same two names and days', 'Received 11-07 Finished QT 12-05' === looks( $hq ), looks( $hq ) );
check( 'no "Quarantine:" label, no bold', false === strpos( $h, 'Quarantine' ) && false === stripos( $h, '<strong' ) );
$esc = (array) $D::clean( a( 'X', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [ 'Isle <b>&</b> "Reef"' ] ), 'X', $today );
$he  = $D::pills( $esc, $today );
check( 'an origin is plain words: tags gone, escaped once', false === strpos( $he, '<b>' ) && false !== strpos( $he, 'Isle &amp; &quot;Reef&quot;' ) && false === strpos( $he, '&amp;amp;' ), $he );
check( 'the title is escaped too: a quote in a place never ends the attribute (T17)', false !== strpos( $he, 'title="From Isle &amp; &quot;Reef&quot;"' ) && false !== strpos( $he, '<span class="fh-sr-only">From Isle &amp; &quot;Reef&quot;.</span>' ), $he );

echo "6. raw rows\n";
$rows = FisHotel_Invoice_Lines::raw_fish_rows( $json900 );
check( 'raw_fish_rows(): fish only, keyed by the raw JSON index (a nameless row before the fish counts)', [ 1, 2, 4, 5, 6 ] === array_keys( $rows ) && 'Blue Example Tang' === $rows[1]['name'], j( array_keys( $rows ) ) );
check( 'raw_rows(): every named row (credits, notes too) by its raw index', [ 1, 2, 3, 4, 5, 6 ] === array_keys( FisHotel_Invoice_Lines::raw_rows( $json900 ) ) && 'credit' === FisHotel_Invoice_Lines::raw_rows( $json900 )[3]['kind'] );
check( 'raw_fish_rows(): unusable JSON gives nothing', [] === FisHotel_Invoice_Lines::raw_fish_rows( '{' ) && [] === FisHotel_Invoice_Lines::raw_fish_rows( '' ) );

echo "7. the invoice's own page: <li>, <br> and <p> lines\n";
$mark = function ( $k, $name ) { return '<span class="fh-inv-qt">D' . $k . '</span>'; };
$li = "<ul><li>Blue Example Tang x1 — \$90</li><li>Credit: lost fish — -\$34</li><li>Example Firefish x2 — \$12</li></ul>";
check( '<li>: the k-th fish line gets its pills; credits and notes untouched', "<ul><li>Blue Example Tang x1 — \$90 <span class=\"fh-inv-qt\">D0</span></li><li>Credit: lost fish — -\$34</li><li>Example Firefish x2 — \$12 <span class=\"fh-inv-qt\">D1</span></li></ul>" === $D::annotate_list( $li, $mark ), $D::annotate_list( $li, $mark ) );
$br = "<p>Blue Example Tang x1 — \$90<br>Credit: lost fish — -\$34<br>Example Firefish x2 — \$12</p><p>Thanks!</p>";
check( '<br> lines', "<p>Blue Example Tang x1 — \$90 <span class=\"fh-inv-qt\">D0</span><br>Credit: lost fish — -\$34<br>Example Firefish x2 — \$12 <span class=\"fh-inv-qt\">D1</span></p><p>Thanks!</p>" === $D::annotate_list( $br, $mark ), $D::annotate_list( $br, $mark ) );
$pp = "<p><strong>Blue Example Tang</strong> x1 — \$90</p><p>Example Firefish x2 — \$12</p>";
check( '<p> lines (bold kept)', "<p><strong>Blue Example Tang</strong> x1 — \$90 <span class=\"fh-inv-qt\">D0</span></p><p>Example Firefish x2 — \$12 <span class=\"fh-inv-qt\">D1</span></p>" === $D::annotate_list( $pp, $mark ), $D::annotate_list( $pp, $mark ) );
foreach ( [ $li, $br, $pp ] as $hh ) {
	check( 'no dates for any line: the same bytes', $hh === $D::annotate_list( $hh, function () { return ''; } ) );
}

echo "   switch ON, Misc 0.46.28\n";
$GLOBALS['switch'] = true;
$D::forget();
$GLOBALS['order_asked'] = $GLOBALS['invoice_asked'] = [];
$html = $D::product_description( $rich, $inv );
$s    = looks( $html );
check( 'invoice page: Blue Example Tang: Received, Finished QT (the ready day), From', false !== strpos( $s, 'Blue Example Tang x1 — $90 Received 10-30 Finished QT 11-27 From Invented Isle Example Firefish' ), $s );
check( 'invoice page: Example Firefish still in QT: the same pills, the planned ready day', false !== strpos( $s, 'Example Firefish x2 — $12 Received 11-07 Finished QT 12-05 Credit' ), $s );
check( 'invoice page: Example Wrasse from two groups', false !== strpos( $s, 'Example Wrasse x1 — $82 Received 10-25 & 11-03 Finished QT 12-09 From Invented Isle, Coral Bay +1' ), $s );
check( 'invoice page: a fish Misc has no group for: nothing', false !== strpos( $s, 'Invented Basslet x1 — $15 Example Pair' ) );
check( 'invoice page: a name with "&" matched and escaped', false !== strpos( $s, 'Pair & Goby x1 — $20 Received 10-30' ) && false === strpos( $html, 'Pair & Goby' ) );
check( 'invoice page: the pills sit in a block of their own under the line (span.fh-inv-qt)', 4 === substr_count( $html, '<span class="fh-inv-qt"><span class="fh-inv-qt-pills">' ), $html );
check( 'invoice page: no "Quarantine:" label, no full-year date on the line', false === strpos( $s, 'Quarantine' ) && false === strpos( $s, '-26' ), $s );
check( 'the decoy group\'s days (10-20-26, 11-17-26) are never printed', false === strpos( $html, '10-20' ) && false === strpos( $html, '11-17' ) );
check( 'credit line untouched', false !== strpos( $html, '<li>Credit: lost fish — -$34</li>' ), $html );
$GLOBALS['products'][902]->desc = "Blue Example Tang x1 — \$90<br>\nExample Firefish x2 — \$12<br />\nCredit: lost fish — -\$34";
$GLOBALS['products'][903]->desc = "<p>Blue Example Tang x1 — \$90</p><p>Example Firefish x2 — \$12</p>";
foreach ( [ 902 => '<br>', 903 => '<p>' ] as $id => $kind ) {
	$r = FisHotel_Product_Facts::rich( $GLOBALS['products'][ $id ]->desc, [] )['html'];
	$s = looks( $D::product_description( $r, $GLOBALS['products'][ $id ] ) );
	check( "an invoice written with $kind lines gets its pills", false !== strpos( $s, 'Blue Example Tang x1 — $90 Received 10-30' ) && false !== strpos( $s, 'Finished QT 12-05' ), $s );
}
$swap = "<ul><li>Example Firefish x2 — \$12</li><li>Blue Example Tang x1 — \$90</li></ul>";
check( 'a description whose fish are in another order than the JSON: the name check stops wrong days', false === strpos( $D::product_description( $swap, $inv ), 'fh-inv-qt' ) );
$hand = $GLOBALS['products'][904];
$hr   = "<ul><li>Blue Example Tang x1 — \$90</li></ul>";
check( 'a hand-made invoice (Misc knows no group yet): nothing', $hr === $D::product_description( $hr, $hand ) );
check( 'a page that is no invoice: untouched, Misc not asked for it', $rich === $D::product_description( $rich, $GLOBALS['products'][101] ) && ! in_array( 101, $GLOBALS['invoice_asked'], true ) );
$pdp = (string) file_get_contents( $root . '/woocommerce/single-product.php' );
check( 'the page lets the pills keep their class, title and aria-hidden (and nothing else), only when dates were added', 1 === preg_match( "/if \\( ! empty\\( \\\$pdp_desc_dated \\) \\) \\{\\s*\\\$pdp_rich_tags\\['span'\\] = \\[ 'class' => true, 'title' => true, 'aria-hidden' => true \\];/", $pdp ) && 1 === substr_count( $pdp, "\$pdp_rich_tags['span']" ) );

echo "8. page cache on an invoice page\n";
$GLOBALS['is_product'] = true;
$GLOBALS['queried']    = 101;
$before = $GLOBALS['nocache'];
$D::no_cache();
check( 'an ordinary fish page: no cache header', $before === $GLOBALS['nocache'] && ! defined( 'DONOTCACHEPAGE' ) );
$GLOBALS['is_product'] = false;
$GLOBALS['queried']    = 900;
$D::no_cache();
check( 'not a product page: no cache header', $before === $GLOBALS['nocache'] && ! defined( 'DONOTCACHEPAGE' ) );
$GLOBALS['is_product'] = true;
$D::no_cache();
check( 'an invoice page with the switch on: nocache_headers() and DONOTCACHEPAGE', $before + 1 === $GLOBALS['nocache'] && defined( 'DONOTCACHEPAGE' ) && true === DONOTCACHEPAGE );
$GLOBALS['is_product'] = false;
check( 'hooked at template_redirect', in_array( 'template_redirect', $GLOBALS['hooks'], true ) );

echo "9. checkout and cart: the invoice's lines, each with its row of pills under it\n";
$GLOBALS['is_cart'] = false;
$row = $D::checkout_row( [ 'data' => $inv ] );
check( 'checkout: one list, no "Quarantine dates" heading', 0 === strpos( $row, '<div class="fh-inv-qt-list">' ) && false === stripos( $row, 'Quarantine dates' ) && false === strpos( $row, 'fh-inv-qt-block' ), $row );
$names = [];
preg_match_all( '~<span class="fh-inv-qt-list__name( fh-inv-qt-list__name--full)?">(.*?)</span>~', $row, $mm, PREG_SET_ORDER );
foreach ( $mm as $m ) { $names[] = ( $m[1] ? 'FULL ' : '' ) . html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' ); }
check( 'every line of the invoice in order: fish "Name × qty", the credit across', [ 'Blue Example Tang × 1', 'Example Firefish × 2', 'FULL Credit: lost fish', 'Example Wrasse × 1', 'Invented Basslet × 1', 'Example Pair & Goby × 1' ] === $names, j( $names ) );
check( 'each fish line has a pills cell (empty for a fish with no dates)', 5 === substr_count( $row, '<span class="fh-inv-qt-list__pill">' ) && false !== strpos( $row, 'Invented Basslet × 1</span><span class="fh-inv-qt-list__pill"></span>' ), $row );
check( 'the pills: every dated fish its row of the two days and the place', 4 === substr_count( $row, '<span class="fh-inv-qt-pills">' ) && false !== strpos( looks( $row ), 'Blue Example Tang × 1 Received 10-30 Finished QT 11-27 From Invented Isle Example Firefish × 2 Received 11-07 Finished QT 12-05' ), looks( $row ) );
check( 'a name is escaped once', false !== strpos( $row, 'Example Pair &amp; Goby × 1' ) && false === strpos( $row, '&amp;amp;' ) );
check( 'checkout: nothing for a hand-made invoice or a non-invoice', '' === $D::checkout_row( [ 'data' => $hand ] ) && '' === $D::checkout_row( [ 'data' => $GLOBALS['products'][101] ] ) && '' === $D::checkout_row( [] ) );
check( 'the "Includes" key the list stands in for', 'Includes' === $D::includes_key() );
$tpl = (string) file_get_contents( $root . '/woocommerce/checkout/review-order.php' );
check( 'review-order.php prints the list full width under the item, only when there are dates', 1 === preg_match( '~if \( \'\' !== \$qt_row \) :.*?<tr class="fh-statement-item__qt">\s*<td colspan="3">~s', $tpl ) && false !== strpos( $tpl, 'FisHotel_Invoice_QT_Dates::checkout_row( $cart_item )' ) );
check( 'review-order.php: the item row is untouched when there is no list', false !== strpos( $tpl, "( '' !== \$qt_row ? ' fh-statement-item--qt' : '' )" ) );
check( 'review-order.php: with the list, the "Includes:" line is left out of the narrow column', 1 === preg_match( "~if \\( '' !== \\\$qt_row && FisHotel_Invoice_QT_Dates::includes_key\\(\\) === \\(string\\) \\\$data_key \\) \\{\\s*continue;~", $tpl ) );
$GLOBALS['is_cart'] = true;

$rows = $D::cart_item( $includes, [ 'data' => $inv ] );
check( 'cart page: the "Includes" row becomes the list (no key, no heading)', 1 === count( $rows ) && '' === $rows[0]['key'] && 0 === strpos( $rows[0]['value'], '<div class="fh-inv-qt-list">' ), j( $rows ) );
check( '… the same list as the checkout', ( $rows[0]['value'] ?? '' ) === $row );
$other_rows = $D::cart_item( [ [ 'key' => 'Sticker', 'value' => 'Clownfish' ] ], [ 'data' => $inv ] );
check( 'cart page: another plugin\'s row stays; the list is added after it', 2 === count( $other_rows ) && 'Sticker' === $other_rows[0]['key'] && '' === $other_rows[1]['key'], j( $other_rows ) );
$GLOBALS['is_cart'] = false;
check( 'checkout (not the cart page): the filter changes nothing (review-order.php prints the list)', $includes === $D::cart_item( $includes, [ 'data' => $inv ] ) );
$GLOBALS['is_cart'] = true;
$GLOBALS['ajax'] = true;
check( 'cart fragments (AJAX): the "Includes" row as it was', $includes === $D::cart_item( $includes, [ 'data' => $inv ] ) );
$GLOBALS['ajax'] = false;
$GLOBALS['doing'] = [ 'woocommerce_before_mini_cart' ];
$D::mini_cart_start();
check( 'mini-cart: the "Includes" row as it was', $includes === $D::cart_item( $includes, [ 'data' => $inv ] ) );
$D::mini_cart_end();
$GLOBALS['doing'] = [];
check( 'after the mini-cart the list is back', '' === ( $D::cart_item( $includes, [ 'data' => $inv ] )[0]['key'] ?? 'x' ) );
check( 'a cart line that is no invoice: untouched', $includes === $D::cart_item( $includes, [ 'data' => $GLOBALS['products'][101] ] ) );
check( 'a hand-made invoice with no dates: the "Includes" row as it was', $includes === $D::cart_item( $includes, [ 'data' => $hand ] ) );

echo "10. order confirmation and My Account: the pills under the fish line\n";
foreach ( [ 'view-order', 'order-received' ] as $ep ) {
	$GLOBALS['endpoint'] = $ep;
	$pg = out( function () use ( $D, $fish, $o500 ) { $D::order_item( 11, $fish, $o500, false ); } );
	check( "$ep: the row of pills in a block under the name", 0 === strpos( $pg, '<div class="fh-inv-qt"><span class="fh-inv-qt-pills">' ) && 'Received 10-30 Finished QT 11-27 From Invented Isle' === looks( $pg ), $pg );
}
$pf = out( function () use ( $D, $fire, $o500 ) { $D::order_item( 12, $fire, $o500, false ); } );
check( 'still in QT: the same names, the planned ready day (read fresh)', 'Received 11-07 Finished QT 12-05' === looks( $pf ), $pf );
$kept = new WC_Order_Item_Product( 15, 'exhandle Invoice (11/20/26)', 900, [ '_fh_invoice_product_id' => 900, '_fh_invoice_lines' => json_encode( [
	[ 'name' => 'Credit: lost fish', 'qty' => 1, 'price' => -34, 'kind' => 'credit', 'product_id' => 0 ],
	[ 'name' => 'Blue Example Tang', 'qty' => 1, 'price' => 90, 'kind' => 'fish', 'product_id' => 0 ],
	[ 'name' => 'Example Wrasse', 'qty' => 1, 'price' => 82, 'kind' => 'fish', 'product_id' => 0 ],
] ) ] );
$kp = out( function () use ( $D, $kept, $o500 ) { $D::order_item( 15, $kept, $o500, false ); } );
check( 'an invoice kept as one line: each dated fish named, with its pills', 0 === strpos( $kp, '<div class="fh-inv-qt-list">' ) && 'Blue Example Tang × 1 Received 10-20 & 10-30 Finished QT 11-27 Example Wrasse × 1 Received 10-20, 10-25 & 11-07 Finished QT 12-05 From Coral Bay' === looks( $kp ), looks( $kp ) );
check( '… the titles keep the full days', in_array( 'Received 10-20-26 and 10-30-26', titles( $kp ), true ) && in_array( 'Received 10-20-26, 10-25-26 and 11-07-26', titles( $kp ), true ), j( titles( $kp ) ) );
check( '… the credit gets nothing', false === strpos( $kp, 'Credit' ) );
$esc = new WC_Order_Item_Product( 21, 'exhandle Invoice (11/21/26)', 900, [ '_fh_invoice_product_id' => 900, '_fh_invoice_lines' => json_encode( [
	[ 'name' => 'Example Tang &amp; &lt;Co&gt;', 'qty' => 1, 'price' => 90, 'kind' => 'fish', 'product_id' => 0 ],
	[ 'name' => 'Example Wrasse', 'qty' => 1, 'price' => 82, 'kind' => 'fish', 'product_id' => 0 ],
] ) ] );
$wp = out( function () use ( $D, $esc, $o500 ) { $D::order_item( 21, $esc, $o500, false ); } );
check( 'a fish name with & and < > is escaped; the place is plain words', false !== strpos( $wp, 'Example Tang &amp; &lt;Co&gt; × 1' ) && false === strpos( $wp, '<Co>' ) && false === strpos( $wp, '<b>' ) && false !== strpos( looks( $wp ), 'From Isle & Reef' ), $wp );
check( 'kept as one line: an answer whose name is not its row\'s gets nothing (row 1)', false === strpos( $wp, 'Wrasse' ) && 1 === substr_count( $wp, '<span class="fh-inv-qt-pills">' ), $wp );
$shop = new WC_Order_Item_Product( 13, 'Blue Example Tang', 101, [] );
check( 'an ordinary shop line (no invoice): nothing, even if keyed', '' === out( function () use ( $D, $shop, $o500 ) { $D::order_item( 13, $shop, $o500, false ); } ) );
$other = new WC_Order_Item_Product( 14, 'Blue Example Tang', 0, [ '_fh_invoice_fish' => 1 ] );
check( 'an answer whose name is not the line\'s: nothing', '' === out( function () use ( $D, $other, $o500 ) { $D::order_item( 14, $other, $o500, false ); } ) );
foreach ( [ 18 => 'Example Hawk', 19 => 'Example Clown', 20 => 'Example Chromis' ] as $id => $name ) {
	$it = new WC_Order_Item_Product( $id, $name, 0, [ '_fh_invoice_fish' => 1 ] );
	check( "a broken answer ($name): nothing", '' === out( function () use ( $D, $it, $o500 ) { $D::order_item( $it->id, $it, $o500, false ); } ) );
}
$dm = new WC_Order_Item_Product( 16, 'Example Damsel', 0, [ '_fh_invoice_fish' => 1 ] );
check( 'no Clean Room day (no plan applies): Received and Finished QT (the ready day)', 'Received 11-07 Finished QT 12-05' === looks( out( function () use ( $D, $dm, $o500 ) { $D::order_item( 16, $dm, $o500, false ); } ) ) );
$GLOBALS['endpoint'] = '';

echo "11. e-mails and the PDF invoice: no dates and no origin at all, whatever the mode\n";
$D::forget();
$GLOBALS['order_asked'] = [];
$modes = [
	'HTML e-mail (woocommerce_email_order_details)'      => function () { $GLOBALS['doing'] = [ 'woocommerce_email_order_details' ]; },
	'any e-mail body (header sent, footer not yet)'      => function () { $GLOBALS['did'] = [ 'woocommerce_email_header' => 1 ]; },
	'an e-mail sent by a scheduled run'                  => function () { $GLOBALS['cron'] = true; },
	'an e-mail sent while the order-received page loads' => function () { $GLOBALS['endpoint'] = 'order-received'; $GLOBALS['doing'] = [ 'woocommerce_email_order_details' ]; },
	'an e-mail sent while My Account loads'              => function () { $GLOBALS['endpoint'] = 'view-order'; $GLOBALS['did'] = [ 'woocommerce_email_header' => 2, 'woocommerce_email_footer' => 1 ]; },
	'an e-mail resent from wp-admin (no page endpoint)'  => function () {},
];
foreach ( $modes as $label => $setup ) {
	$setup();
	$html_mail  = both_lines( false ) . out( function () use ( $D, $kept, $o500 ) { $D::order_item( 15, $kept, $o500, false ); } );
	$plain_mail = both_lines( true );
	check( "$label: HTML and plain text print nothing", '' === $html_mail && '' === $plain_mail, j( [ $html_mail, $plain_mail ] ) );
	$GLOBALS['doing'] = []; $GLOBALS['did'] = []; $GLOBALS['cron'] = false; $GLOBALS['endpoint'] = '';
}
$GLOBALS['endpoint'] = 'view-order';
check( 'plain text on a page (never happens, but): nothing', '' === both_lines( true ) );
$GLOBALS['endpoint'] = '';
check( 'Misc is not even asked for an e-mail', [] === $GLOBALS['order_asked'], j( $GLOBALS['order_asked'] ) );
check( 'the PDF invoice hook is gone (WP Overnight prints the invoice as before 1.34.0)', ! in_array( 'wpo_wcpdf_after_item_meta', $GLOBALS['hooks'], true ) && ! method_exists( $D, 'pdf_item' ) && false === strpos( $src = (string) file_get_contents( $file ), 'wpo_wcpdf' ) );
check( 'no inline e-mail styling left in the module', false === strpos( $src, 'style="' ) && false === strpos( $src, "'email'" ) );
$mailers = '';
foreach ( [ '/inc/order-emails.php', '/inc/pdf-invoice.php' ] as $f ) {
	$mailers .= is_file( $root . $f ) ? (string) file_get_contents( $root . $f ) : '';
}
check( 'the theme\'s e-mail and PDF code never asks for the days or the origin', '' !== $mailers && false === strpos( $mailers, 'FisHotel_Invoice_QT_Dates' ) && false === strpos( $mailers, 'fishotel_cleanroom_order_dates' ) && ! preg_match( '/\borigins?\b/i', $mailers ) );

echo "12. one question per order / invoice, never a fulfillment copy\n";
$D::forget();
$GLOBALS['order_asked'] = $GLOBALS['invoice_asked'] = [];
$GLOBALS['endpoint'] = 'view-order';
out( function () use ( $D, $fish, $fire, $kept, $o500, $inv, $rich ) {
	$D::order_item( 11, $fish, $o500, false ); $D::order_item( 12, $fire, $o500, false ); $D::order_item( 15, $kept, $o500, false );
	$D::product_description( $rich, $inv ); $D::cart_item( [], [ 'data' => $inv ] ); $D::checkout_row( [ 'data' => $inv ] );
	$GLOBALS['is_product'] = true; $GLOBALS['queried'] = 900; $D::no_cache(); $GLOBALS['is_product'] = false;
} );
check( 'one question for the order', [ 500 ] === $GLOBALS['order_asked'], j( $GLOBALS['order_asked'] ) );
check( 'one question for the invoice', [ 900 ] === $GLOBALS['invoice_asked'], j( $GLOBALS['invoice_asked'] ) );
$copy = new WC_Order( 501, 'fulfillment', [ '_fishotel_is_fulfillment' => '1' ] );
$cf   = new WC_Order_Item_Product( 11, 'Blue Example Tang', 0, [ '_fh_invoice_fish' => 1 ], 501 );
check( 'a fulfillment (combined box) copy: nothing, Misc never asked', '' === out( function () use ( $D, $cf, $copy ) { $D::order_item( 11, $cf, $copy, false ); } ) && ! in_array( 501, $GLOBALS['order_asked'], true ) );
$plain_order = new WC_Order( 502 );
check( 'an ordinary order: Misc never asked', '' === out( function () use ( $D, $shop, $plain_order ) { $D::order_item( 13, $shop, $plain_order, false ); } ) && ! in_array( 502, $GLOBALS['order_asked'], true ) );
$D::forget();
$GLOBALS['misc_throws'] = true;
check( 'Misc fails: nothing, no error', '' === out( function () use ( $D, $fish, $o500 ) { $D::order_item( 11, $fish, $o500, false ); } ) );
$GLOBALS['misc_throws'] = false;
$D::forget();
$GLOBALS['endpoint'] = '';

echo "   nothing private\n";
$all = $row . $pg . $pf . $kp . $D::product_description( $rich, $inv );
check( 'only dates, the three names and the place: no tank, batch, supplier, cost, count, group', ! preg_match( '/tank|batch|supplier|cost|group|count|qt-\d/i', seen( $all ) ), seen( $all ) );
check( 'no name look-up and no fish-page answer in the module', false === strpos( $src, 'get_posts(' ) && false === strpos( $src, 'fishotel_cleanroom_public_facts' ) && false === strpos( $src, 'FisHotel_QT_Record::answer(' ) && false === strpos( $src, 'product_for_name' ) );
check( 'Misc asked only through its two per-line functions', false !== strpos( $src, 'fishotel_cleanroom_order_dates(' ) && false !== strpos( $src, 'fishotel_cleanroom_invoice_dates(' ) );
check( 'the module is loaded (a live line of functions.php, not a comment)', in_array( "'/inc/invoice-qt-dates.php'", array_column( array_filter( token_get_all( (string) file_get_contents( $root . '/functions.php' ) ), 'is_array' ), 1 ), true ) );
check( 'the invoice page passes its description through product_description()', false !== strpos( $pdp, 'FisHotel_Invoice_QT_Dates::product_description( $pdp_desc_html, $product )' ) );

echo "13. CSS: small calm capsules, one look, wrapping cleanly\n";
$css = (string) file_get_contents( $root . '/assets/css/woocommerce.css' );
// Each rule that names a dates class, with the @media it sits in ('' = none).
$rules = [];
$depth = 0; $media = ''; $buf = '';
for ( $i = 0, $len = strlen( $css ); $i < $len; $i++ ) {
	$ch = $css[ $i ];
	if ( '{' === $ch ) {
		$sel = trim( preg_replace( '~/\*.*?\*/~s', '', $buf ) );
		if ( 0 === strpos( $sel, '@media' ) ) { $media = $sel; $depth++; $buf = ''; continue; }
		$end  = strpos( $css, '}', $i );
		$body = substr( $css, $i + 1, $end - $i - 1 );
		if ( preg_match( '/fh-inv-qt|fh-statement-item(?:__|--)qt(?![a-z])/', $sel ) ) { $rules[] = [ $media, $sel, trim( $body ) ]; }
		$i = $end; $buf = ''; continue;
	}
	if ( '}' === $ch ) { if ( $depth > 0 ) { $depth--; $media = ''; } $buf = ''; continue; }
	$buf .= $ch;
}
/** The declarations of the rule whose selector list holds exactly $sel (outside @media). */
function decl( array $rules, $sel ) {
	foreach ( $rules as $r ) {
		if ( '' === $r[0] && in_array( $sel, array_map( 'trim', explode( ',', $r[1] ) ), true ) ) {
			$out = [];
			foreach ( explode( ';', $r[2] ) as $d ) {
				if ( false !== strpos( $d, ':' ) ) { list( $k, $v ) = array_map( 'trim', explode( ':', $d, 2 ) ); $out[ $k ] = $v; }
			}
			return $out;
		}
	}
	return [];
}
$row_css = decl( $rules, '.fh-inv-qt-pills' );
check( 'the row of pills: wraps between pills, a small gap, never wider than its cell', 'flex' === ( $row_css['display'] ?? '' ) && 'wrap' === ( $row_css['flex-wrap'] ?? '' ) && '' !== ( $row_css['gap'] ?? '' ) && '100%' === ( $row_css['max-width'] ?? '' ), j( $row_css ) );
$pill = decl( $rules, '.fh-inv-qt-pill' );
check( 'a pill: inline-block capsule (radius = half its 18px height), 11px, not bold, a 16px line', 'inline-block' === ( $pill['display'] ?? '' ) && '9px' === ( $pill['border-radius'] ?? '' ) && '11px' === ( $pill['font-size'] ?? '' ) && '500' === ( $pill['font-weight'] ?? '' ) && '16px' === ( $pill['line-height'] ?? '' ), j( $pill ) );
check( 'a pill never wider than its cell: it wraps between its label and its day, and between words of a long place, but never inside a date', '100%' === ( $pill['max-width'] ?? '' ) && 'normal' === ( $pill['white-space'] ?? '' ) && 'nowrap' === ( decl( $rules, '.fh-inv-qt-pill__k' )['white-space'] ?? '' ) && 'nowrap' === ( decl( $rules, '.fh-inv-qt-pill__w' )['white-space'] ?? '' ) && 'normal' === ( decl( $rules, '.fh-inv-qt-pill__d' )['white-space'] ?? '' ) && 'break-word' === ( decl( $rules, '.fh-inv-qt-pill__d' )['overflow-wrap'] ?? '' ), j( [ $pill, decl( $rules, '.fh-inv-qt-pill__d' ) ] ) );
check( 'ONE look: no tone or planned rule at all (no --released / --qt / --in / planned / opacity / dashed)', ! array_filter( $rules, function ( $r ) { return preg_match( '/fh-inv-qt-pill--|planned/', $r[1] ) || preg_match( '/opacity|dashed|dotted/', $r[2] ); } ) );
$contained = decl( $rules, '.woocommerce-table--order-details .fh-inv-qt' );
check( 'order confirmation and My Account: the pills never make the product column wider (contain: inline-size)', 'inline-size' === ( $contained['contain'] ?? '' ) && 'inline-size' === ( decl( $rules, '.woocommerce-table--order-details .fh-inv-qt-list' )['contain'] ?? '' ), j( $contained ) );
check( 'an invoice written with <br> lines: the <br> right after the pills is hidden', 'none' === ( decl( $rules, '.fh-story__prose .fh-inv-qt + br' )['display'] ?? '' ) );
check( 'the block under the name: a small gap only', 'block' === ( decl( $rules, '.fh-inv-qt' )['display'] ?? '' ) && '3px' === ( decl( $rules, '.fh-inv-qt' )['margin-top'] ?? '' ), j( decl( $rules, '.fh-inv-qt' ) ) );
$list = decl( $rules, '.fh-inv-qt-list' );
check( 'the list: one column, each fish name then its row of pills under it (never pushes the price)', 'flex' === ( $list['display'] ?? '' ) && 'column' === ( $list['flex-direction'] ?? '' ) && '0' === ( $list['min-width'] ?? '' ), j( $list ) );
check( 'an empty pills cell (a fish with no dates) takes no room', 'none' === ( decl( $rules, '.fh-inv-qt-list__pill:empty' )['display'] ?? '' ) );
check( 'a long name breaks inside a word only when it must ("break-word", never "anywhere")', 'break-word' === ( decl( $rules, '.fh-inv-qt-list__name' )['overflow-wrap'] ?? '' ) && false === strpos( j( $rules ), 'anywhere' ) );
/** Contrast of a text colour on a tint laid over a background (WCAG). */
function rgb( $c ) {
	if ( preg_match( '/^#([0-9a-f]{6})$/i', $c, $m ) ) { return [ hexdec( substr( $m[1], 0, 2 ) ), hexdec( substr( $m[1], 2, 2 ) ), hexdec( substr( $m[1], 4, 2 ) ), 1.0 ]; }
	if ( preg_match( '/^rgba\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*,\s*([\d.]+)\s*\)$/', $c, $m ) ) { return [ (int) $m[1], (int) $m[2], (int) $m[3], (float) $m[4] ]; }
	return null;
}
function lum( $c ) { $f = function ( $v ) { $v /= 255; return $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 ); }; return 0.2126 * $f( $c[0] ) + 0.7152 * $f( $c[1] ) + 0.0722 * $f( $c[2] ); }
function contrast( $fg, $tint, $bg ) {
	$b = rgb( $bg ); $t = rgb( $tint ); $a = $t[3];
	$mix = [ $t[0] * $a + $b[0] * ( 1 - $a ), $t[1] * $a + $b[1] * ( 1 - $a ), $t[2] * $a + $b[2] * ( 1 - $a ) ];
	$x = lum( rgb( $fg ) ); $y = lum( $mix );
	return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
}
$k_css = decl( $rules, '.fh-inv-qt-pill__k' );
foreach ( [ 'the label' => $k_css['color'] ?? ( $pill['color'] ?? '' ), 'the day' => $pill['color'] ?? '' ] as $what => $fg ) {
	$ok    = rgb( $fg ) && isset( $pill['background'] ) && rgb( $pill['background'] );
	$worst = $ok ? min( contrast( $fg, $pill['background'], '#1a1a1a' ), contrast( $fg, $pill['background'], '#383838' ) ) : 0;
	check( sprintf( '%s: contrast at least 4.5:1 on the darkest and the lightest card: %.2f', $what, $worst ), $ok && $worst >= 4.5, j( [ $fg, $pill ] ) );
}
$phone = '';
foreach ( $rules as $r ) {
	if ( false !== strpos( $r[0], 'max-width: 480px' ) ) { $phone .= $r[1] . ' {' . $r[2] . '} '; }
}
$bad = [];
foreach ( $rules as $r ) {
	if ( '' !== $r[0] && ! preg_match( '/max-width: (767|480)px/', $r[0] ) ) { $bad[] = $r[0] . ' ' . $r[1]; }
	if ( preg_match( '/fh-inv-qt__(q|pair|sep)\b|fh-inv-qt-block|fh-inv-qt-line|fh-inv-qt-pill__p\b/', $r[1] ) ) { $bad[] = 'old: ' . $r[1]; }
}
check( 'the old label, pair, dot, block and two-part rules are gone; no odd @media', ! $bad, j( $bad ) );
check( 'the checkout list row has rules of its own', (bool) array_filter( $rules, function ( $r ) { return false !== strpos( $r[1], 'fh-statement-item__qt' ); } ) );

echo "14. the word \"release\" is in nothing a customer reads\n";
$GLOBALS['switch'] = true;
$D::forget();
$GLOBALS['endpoint'] = 'view-order';
$read = $D::product_description( $rich, $inv ) . $D::checkout_row( [ 'data' => $inv ] ) . j( $D::cart_item( $includes, [ 'data' => $inv ] ) )
	. out( function () use ( $D, $fish, $fire, $kept, $esc, $dm, $o500 ) { foreach ( [ 11 => $fish, 12 => $fire, 15 => $kept, 21 => $esc, 16 => $dm ] as $id => $it ) { $D::order_item( $id, $it, $o500, false ); } } );
foreach ( [ $c, $q, $late, $noplan, $shipped, $two, $three, $next ] as $one ) {
	$read .= $D::pills( (array) $one, $today );
}
$GLOBALS['endpoint'] = '';
check( 'every page, title and screen-reader text of the dates: no "release" in any form', '' !== $read && false === stripos( html_entity_decode( $read, ENT_QUOTES, 'UTF-8' ), 'releas' ), $read );
check( '… and no "In QT", "out", "Checked in", "Expected", "Ready to ship" or "cleared" either', ! preg_match( '/In QT|\bout \d|Checked[\s-]*in|Expected|Ready to ship|cleared/iu', looks( $read ) . ' ' . implode( ' ', titles( $read ) ) . ' ' . said( $read ) . ' ' . html_entity_decode( $read, ENT_QUOTES, 'UTF-8' ) ), $read );
// The fish page's quarantine box and the cart pill (theme QT dates features), word by word.
$R = 'FisHotel_QT_Record';
$box = j( $R::lines( [ 'state' => 'released', 'checkin_from' => '2026-10-30', 'checkin_to' => '2026-10-30', 'release_from' => '2026-11-27', 'release_to' => '2026-11-27' ] ) )
	. j( $R::lines( [ 'state' => 'released', 'checkin_from' => '2026-10-20', 'checkin_to' => '2026-10-30', 'release_from' => '2026-11-17', 'release_to' => '2026-11-27' ] ) )
	. j( $R::every_size_lines( [ [ 'release_to' => '2026-11-27' ] ] ) );
check( 'the fish page\'s box: Received / Finished QT (All finished QT by, Every size finished QT by), never "release" or "ready to ship"', false !== strpos( $box, '"Received"' ) && false !== strpos( $box, '"Finished QT"' ) && false !== strpos( $box, '"All finished QT by"' ) && false !== strpos( $box, '"Received on different days"' ) && false !== strpos( $box, '"Every size finished QT by"' ) && false === stripos( $box, 'releas' ) && false === stripos( $box, 'ready to ship' ), $box );
/** String literals a customer could read in a file: words with a space or a capital, comments left out. */
function customer_strings( $path ) {
	$out = [];
	foreach ( token_get_all( (string) file_get_contents( $path ) ) as $t ) {
		if ( is_array( $t ) && in_array( $t[0], [ T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ], true ) && preg_match( '/releas|ready to ship|cleared|checked[\s-]*in/i', $t[1] ) && ! preg_match( '/^[\'"][a-z0-9_]*[\'"]$/', $t[1] ) && ! preg_match( '~^[\'"]/~', $t[1] ) ) { // not a key, not a pattern
			$out[] = trim( $t[1] );
		}
	}
	return $out;
}
$found = [];
foreach ( [ 'inc/invoice-qt-dates.php', 'inc/qt-record.php', 'inc/coming-soon.php', 'woocommerce/cart/cart.php', 'woocommerce/checkout/review-order.php' ] as $f ) {
	foreach ( customer_strings( $root . '/' . $f ) as $str ) { $found[] = "$f: $str"; }
}
check( 'no customer string with "release", "ready to ship", "cleared" or "checked in" in the invoice dates, the fish page\'s box, the Coming Soon panel or the cart and checkout templates', [] === $found, j( $found ) );
foreach ( [ 'woocommerce/cart/cart.php', 'woocommerce/checkout/review-order.php' ] as $f ) {
	$t = (string) file_get_contents( $root . '/' . $f );
	// Review finding 4: the words come from FisHotel_QT_Record::cart_pill() — "Finished QT" while the dates are
	// shown, "QT Complete" (as before 1.35.0) while they are not (tests/qt-record-test.php covers the words).
	check( "$f: the cart pill's words from cart_pill(), its look unchanged", false !== strpos( $t, "<span class=\"fh-cart-pill fh-cart-pill--qt\"><?php echo esc_html( \$qt_pill ); ?></span>" ) && false !== strpos( $t, 'FisHotel_QT_Record::cart_pill( $product_id, $cart_item )' ) );
}

echo "15. the real Clean Room day (the staff \"Finished QT\") never reaches a customer page\n";
// Every Clean Room day Misc hands over is set to a marker day used nowhere else: reached 11-13, planned 11-19.
// Then every place a customer reads is printed and scanned whole (text, titles, aria and data attributes, the
// cart's JSON, screen-reader text) for the marker in any way a day can be written.
$CR_DAYS = [ '2026-11-13', '2026-11-19' ];
/** Any way a customer could read one of these days. */
function cr_patterns( array $days ) {
	$out = [];
	foreach ( $days as $d ) {
		list( $y, $m, $dd ) = explode( '-', $d );
		$mon  = date( 'M', mktime( 0, 0, 0, (int) $m, 1, 2026 ) );
		$full = date( 'F', mktime( 0, 0, 0, (int) $m, 1, 2026 ) );
		foreach ( [ "$y-$m-$dd", "$m-$dd", "$m/$dd", (int) $m . '/' . (int) $dd, "$mon " . (int) $dd, "$full " . (int) $dd, (int) $dd . " $mon", "$y$m$dd", (string) mktime( 0, 0, 0, (int) $m, (int) $dd, (int) $y ) ] as $p ) {
			$out[] = $p;
		}
	}
	return array_values( array_unique( $out ) );
}
/** The answers as a Misc of before sent them: with a Clean Room day (reached once ready, else planned), marked. */
function cr_mark( $answers ) {
	$out = [];
	foreach ( (array) $answers as $k => $a ) {
		if ( is_array( $a ) && array_key_exists( 'ready', $a ) ) {
			$a['finished_qt']         = null !== $a['ready'] ? '2026-11-13' : null;
			$a['finished_qt_planned'] = null === $a['ready'] ? '2026-11-19' : null;
		}
		$out[ $k ] = $a;
	}
	return $out;
}
$keep_inv = $GLOBALS['invoice_answers'];
$keep_ord = $GLOBALS['order_answers'];
foreach ( $GLOBALS['invoice_answers'] as $id => $set ) { $GLOBALS['invoice_answers'][ $id ] = cr_mark( $set ); }
foreach ( $GLOBALS['order_answers'] as $id => $set ) { $GLOBALS['order_answers'][ $id ] = cr_mark( $set ); }
$marked = 0;
foreach ( array_merge( $GLOBALS['invoice_answers'][900], $GLOBALS['order_answers'][500] ) as $a ) {
	$marked += ( null !== ( $a['finished_qt'] ?? null ) ) + ( null !== ( $a['finished_qt_planned'] ?? null ) );
}
check( 'the answers carry Clean Room days, reached and planned (the scan is not empty)', $marked >= 8, (string) $marked );
$GLOBALS['switch'] = true;
$D::forget();
$GLOBALS['is_cart'] = true;
$pages = [];
$pages['invoice page'] = $D::product_description( $rich, $inv );
foreach ( [ 902, 903 ] as $id ) {
	$pages[ "invoice page $id" ] = $D::product_description( FisHotel_Product_Facts::rich( $GLOBALS['products'][ $id ]->desc, [] )['html'], $GLOBALS['products'][ $id ] );
}
$pages['cart (JSON)'] = j( $D::cart_item( $includes, [ 'data' => $inv ] ) ) . json_encode( $D::cart_item( $includes, [ 'data' => $inv ] ) );
$GLOBALS['is_cart'] = false;
$pages['checkout']    = $D::checkout_row( [ 'data' => $inv ] );
foreach ( [ 'view-order', 'order-received', 'order-pay' ] as $ep ) {
	$GLOBALS['endpoint'] = $ep;
	$D::forget();
	$pages[ $ep ] = out( function () use ( $D, $fish, $fire, $kept, $esc, $dm, $other, $o500 ) { foreach ( [ 11 => $fish, 12 => $fire, 15 => $kept, 21 => $esc, 16 => $dm, 14 => $other ] as $id => $it ) { $D::order_item( $id, $it, $o500, false ); } } );
}
$GLOBALS['endpoint'] = '';
$GLOBALS['is_cart'] = true;
foreach ( $GLOBALS['order_answers'][500] as $key => $a ) {
	$cl = $D::clean( $a, is_array( $a ) ? (string) ( $a['name'] ?? '' ) : '', $today );
	$pages[ "clean() $key" ] = j( $cl ) . ( is_array( $cl ) ? $D::pills( $cl, $today ) . j( $D::pill_words( $cl, $today ) ) : '' );
}
check( 'the places printed something to scan (the pills are there)', substr_count( implode( '', $pages ), 'fh-inv-qt-pill"' ) >= 12 && false !== strpos( $pages['invoice page'], 'Finished QT' ) && false !== strpos( $pages['view-order'], 'Finished QT' ), j( array_map( 'strlen', $pages ) ) );
$hits = [];
foreach ( $pages as $where => $html ) {
	$plain = html_entity_decode( (string) $html, ENT_QUOTES, 'UTF-8' );
	foreach ( cr_patterns( $CR_DAYS ) as $p ) {
		if ( false !== stripos( $plain, $p ) || false !== stripos( (string) $html, $p ) ) {
			$hits[] = "$where: $p";
		}
	}
}
check( 'no Clean Room day anywhere: invoice pages, cart (JSON), checkout, order received, My Account order, order pay, clean() and the pills (text, title, aria, data, JSON)', [] === $hits, j( $hits ) );
check( 'the pills print no data- attribute and no <time> (nothing hidden for a script to read)', ! preg_match( '/\bdata-[a-z-]+=|<time\b|<!--/i', implode( '', $pages ) ) );
check( 'clean() builds "finished" from the ready day only', 1 === preg_match( "/\\\$finished\\s*=\\s*null !== \\\$answer\\['ready'\\] \\? \\\$answer\\['ready'\\] : \\\$answer\\['ready_planned'\\];/", $src ) && ! preg_match( "/=\\s*null !== \\\$answer\\['finished_qt'\\] \\?/", $src ) );
$GLOBALS['invoice_answers'] = $keep_inv;
$GLOBALS['order_answers']   = $keep_ord;
$D::forget();

echo "16. review of the two days: a line that has left never shows a Finished QT day it did not reach; phones\n";
// Review finding 4: a fish shipped from the Spa on 12-03 read "Finished QT 12-18" weeks later. Once the order has
// left (Misc's own rule: status shipped or completed), only a ready day the fish REACHED is shown; a planned one
// is left out (Received and From stay). An order still here keeps its planned day.
check( 'the statuses that mean the order has left are Misc\'s (Reserve::LEFT_STATUSES): shipped, completed', defined( "$D::LEFT_STATUSES" ) && [ 'shipped', 'completed' ] === constant( "$D::LEFT_STATUSES" ) );
check( 'left_line() exists (pure)', method_exists( $D, 'left_line' ) );
if ( method_exists( $D, 'left_line' ) ) {
	$pl = $D::clean( a( 'Example Clown', '2026-11-20', null, '2026-12-05', null, '2026-12-18', [ 'Lagoon Reef' ] ), 'Example Clown', $today );
	$rl = $D::clean( a( 'Example Goby', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [ 'Sample Atoll' ] ), 'Example Goby', $today );
	$lp = $D::left_line( $pl );
	check( 'left_line(): a planned ready day is dropped; Received and From stay', is_array( $lp ) && null === $lp['finished'] && false === $lp['finished_planned'] && [ '2026-11-20' ] === $lp['checked_in'] && [ 'Lagoon Reef' ] === $lp['origin'], j( $lp ) );
	check( 'left_line(): a reached ready day is kept as it is', $rl === $D::left_line( $rl ), j( $D::left_line( $rl ) ) );
	check( '… and its pills: Received · From, no Finished QT word at all, not even in a title', 'Received 11-20 From Lagoon Reef' === looks( $D::pills( $lp, $today ) ) && false === strpos( $D::pills( $lp, $today ), 'Finished QT' ) );
}
$GLOBALS['switch'] = true;
$GLOBALS['order_answers'][510] = [
	'31'   => a( 'Example Clown', '2026-11-20', null, '2026-12-05', null, '2026-12-18', [ 'Lagoon Reef' ] ),
	'32'   => a( 'Example Goby', '2026-10-30', '2026-11-14', null, '2026-11-27', null, [ 'Sample Atoll' ] ),
	'33:0' => a( 'Example Clown', '2026-11-20', null, '2026-12-05', null, '2026-12-18' ),
	'33:1' => a( 'Example Goby', '2026-10-30', '2026-11-14', null, '2026-11-27' ),
];
$clown = new WC_Order_Item_Product( 31, 'Example Clown', 0, [ '_fh_invoice_fish' => 1 ], 510 );
$goby  = new WC_Order_Item_Product( 32, 'Example Goby', 0, [ '_fh_invoice_fish' => 1 ], 510 );
$whole = new WC_Order_Item_Product( 33, 'exleft Invoice (11/25/26)', 900, [ '_fh_invoice_product_id' => 900, '_fh_invoice_lines' => json_encode( [
	[ 'name' => 'Example Clown', 'qty' => 1, 'price' => 30, 'kind' => 'fish', 'product_id' => 0 ],
	[ 'name' => 'Example Goby', 'qty' => 1, 'price' => 30, 'kind' => 'fish', 'product_id' => 0 ],
] ) ], 510 );
$left_pages = [];
foreach ( [ 'shipped', 'completed', 'processing', 'on-hold' ] as $status ) {
	$ord = new WC_Order( 510, $status );
	foreach ( [ 'view-order', 'order-received' ] as $ep ) {
		$GLOBALS['endpoint'] = $ep;
		$D::forget();
		$c1 = out( function () use ( $D, $clown, $ord ) { $D::order_item( 31, $clown, $ord, false ); } );
		$g1 = out( function () use ( $D, $goby, $ord ) { $D::order_item( 32, $goby, $ord, false ); } );
		$w1 = out( function () use ( $D, $whole, $ord ) { $D::order_item( 33, $whole, $ord, false ); } );
		$left_pages[ "$status $ep" ] = $c1 . $g1 . $w1;
		if ( in_array( $status, [ 'shipped', 'completed' ], true ) ) {
			check( "order $status, $ep: a fish that left before its planned ready day shows Received and From only", 'Received 11-20 From Lagoon Reef' === looks( $c1 ), looks( $c1 ) );
			check( "order $status, $ep: a fish that left after its ready day keeps it", 'Received 10-30 Finished QT 11-27 From Sample Atoll' === looks( $g1 ), looks( $g1 ) );
			check( "order $status, $ep: an invoice kept as one line, the same rule per fish", 'Example Clown × 1 Received 11-20 Example Goby × 1 Received 10-30 Finished QT 11-27' === looks( $w1 ), looks( $w1 ) );
			check( "order $status, $ep: the planned day is in no title or screen-reader text either", false === strpos( $c1 . $w1, '12-18' ) );
		} else {
			check( "order $status (still here), $ep: the planned ready day is shown", 'Received 11-20 Finished QT 12-18 From Lagoon Reef' === looks( $c1 ) && false !== strpos( $w1, 'Finished QT 12-18' ), looks( $c1 ) );
		}
	}
}
$GLOBALS['endpoint'] = '';
$hits = [];
foreach ( $left_pages as $where => $html ) {
	foreach ( cr_patterns( [ '2026-11-14', '2026-12-05' ] ) as $p ) {
		if ( false !== stripos( html_entity_decode( $html, ENT_QUOTES, 'UTF-8' ), $p ) ) {
			$hits[] = "$where: $p";
		}
	}
}
check( 'left or not: the Clean Room days of these lines (11-14 reached, 12-05 planned) are on no page', [] === $hits && '' !== implode( '', $left_pages ), j( $hits ) );
unset( $GLOBALS['order_answers'][510] );
$D::forget();

// Review finding 5: on a phone, My Account's product column was so narrow that every capsule folded into a
// two-line box ("Received / 11-02"). On a phone, while the table holds capsules, the price column takes only
// the room its price needs, so the product column (and its capsules) gets the rest. With no capsules (dates
// switched off) nothing changes: the rule needs :has(.fh-inv-qt-pills).
/** The declarations of the rule in an @media holding $media whose selector list holds exactly $sel. */
function decl_in( array $rules, $media, $sel ) {
	foreach ( $rules as $r ) {
		if ( false !== strpos( $r[0], $media ) && in_array( $sel, array_map( 'trim', explode( ',', $r[1] ) ), true ) ) {
			$out = [];
			foreach ( explode( ';', $r[2] ) as $d ) {
				if ( false !== strpos( $d, ':' ) ) { list( $k, $v ) = array_map( 'trim', explode( ':', $d, 2 ) ); $out[ $k ] = $v; }
			}
			return $out;
		}
	}
	return [];
}
$narrow = decl_in( $rules, 'max-width: 767px', '.woocommerce-table--order-details:has(.fh-inv-qt-pills) .product-total' );
check( 'phones (767px and less), an order table with capsules: the price column only as wide as its price (width 1%, no wrap)', '1%' === ( $narrow['width'] ?? '' ) && 'nowrap' === ( $narrow['white-space'] ?? '' ), j( $narrow ) );
check( '… only while the table holds capsules: no rule widens or narrows an order table\'s columns without :has(.fh-inv-qt-pills)', ! array_filter( $rules, function ( $r ) { return preg_match( '/product-(total|name)/', $r[1] ) && false === strpos( $r[1], ':has(.fh-inv-qt-pills)' ); } ) );
$readme = (string) file_get_contents( $root . '/README.md' );
check( 'README (review nit): says the rule as the code has it — a ready day that came is never before the LAST check-in; a planned one never before the first', false !== strpos( $readme, 'a ready day that came never before the last check-in, a planned one never before the first' ) && false === strpos( $readme, 'no ready day, came or planned, before the first check-in' ) );
check( 'README: a line on an order that has left shows only a ready day it reached', false !== strpos( $readme, 'Once the order has left (shipped or completed), a line shows only a ready day its fish reached' ) );
check( '… and not on a wide screen (the 1440 layout is the approved one)', [] === decl( $rules, '.woocommerce-table--order-details:has(.fh-inv-qt-pills) .product-total' ) );

echo $failures ?"\n$failures FAILED\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
