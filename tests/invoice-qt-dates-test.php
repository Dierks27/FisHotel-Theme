<?php
/**
 * Test for quarantine dates beside the fish lines of an invoice (v1.35.0,
 * inc/invoice-qt-dates.php).
 *
 * A customer who pre-bought a fish looks at the invoice, not the shop. Each
 * fish line of an invoice shows THAT customer's fish's own days: when it was
 * checked in, its expected release while it is in quarantine, "Released"
 * once out. The days come from the FisHotel Misc plugin's per-line answer
 * (0.46.28 and later): fishotel_cleanroom_order_dates( order id ) and
 * fishotel_cleanroom_invoice_dates( invoice product id ), one question per
 * order / invoice. Misc answers null while its switch "Show real quarantine
 * dates on fish pages" is off: then nothing new is printed anywhere and no
 * page header changes. Misc 0.46.27 or older (the functions missing): nothing.
 * The fish-page answer (fishotel_cleanroom_public_facts) and products found
 * by name are never used: that is what showed another group's days in
 * 1.34.0. Dates are written MM-DD-YY. E-mails and the PDF never print an
 * "Expected release" (they cannot be updated). Nothing but dates and plain
 * words is ever printed.
 *
 * Places: the invoice's own page (<li>, <br> and <p> lines), the cart (one
 * "Quarantine dates" row), the checkout (a full-width row of its own under
 * the invoice), the order confirmation and My Account order view, the
 * customer e-mails (HTML and plain), the PDF invoice. Stubs stand in for
 * WordPress, WooCommerce and Misc; all fish and data are invented.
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
function a( $name, $state, $in, $exp = null, $rel = null ) { return [ 'name' => $name, 'state' => $state, 'checked_in' => (array) $in, 'expected_release' => $exp, 'released_on' => $rel ]; }
$GLOBALS['invoice_answers'] = [
	900 => [
		'1' => a( 'Blue Example Tang', 'released', '2026-10-30', null, '2026-11-27' ),
		'2' => a( 'Example Firefish', 'in_quarantine', '2026-11-07', '2026-12-05' ),
		'4' => a( 'Example Wrasse', 'checked_in', '2026-11-10' ),
		// 5 (Invented Basslet): no entry — no group known.
		'6' => a( 'Example Pair &amp; Goby', 'released', '2026-10-30', null, '2026-11-27' ),
	],
	904 => [], // hand-made, before payment: Misc knows no group
];
$GLOBALS['invoice_answers'][902] = $GLOBALS['invoice_answers'][900];
$GLOBALS['invoice_answers'][903] = $GLOBALS['invoice_answers'][900];
$GLOBALS['order_answers'] = [
	500 => [
		'11'   => a( 'Blue Example Tang', 'released', '2026-10-30', null, '2026-11-27' ),
		'12'   => a( 'Example Firefish', 'in_quarantine', '2026-11-07', '2026-12-05' ),
		'13'   => a( 'Blue Example Tang', 'released', '2026-10-30', null, '2026-11-27' ), // an ordinary shop line: never printed
		'14'   => a( 'Another Name', 'released', '2026-10-30', null, '2026-11-27' ),      // name differs from the line
		'15:1' => a( 'Blue Example Tang', 'released', [ '2026-10-20', '2026-10-30' ], null, '2026-11-27' ),
		'15:2' => a( 'Example Wrasse', 'in_quarantine', [ '2026-10-20', '2026-10-25', '2026-11-07' ], '2026-12-05' ),
		'16'   => a( 'Example Damsel', 'in_quarantine', '2026-11-07', null ),
		'17'   => a( 'Example Goby', 'in_quarantine', '2026-11-01', '2026-11-20' ),        // expected day already past
		'18'   => a( 'Example Hawk', 'released', '2026-10-30', null, '2026-12-20' ),       // "released" in the future: broken
		'19'   => array_merge( a( 'Example Clown', 'released', '2026-10-30', null, '2026-11-27' ), [ 'tank' => 'QT-3' ] ), // outside the contract
		'20'   => a( 'Example Chromis', 'released', 'soon', null, '2026-11-27' ),          // a bad date
		'21:0' => a( 'Example Tang & <Co>', 'released', '2026-10-30', null, '2026-11-27' ), // a name to escape
		'21:1' => a( 'Another Wrasse', 'released', '2026-10-30', null, '2026-11-27' ),      // not row 1's name
	],
	501 => [ '11' => a( 'Blue Example Tang', 'released', '2026-10-30', null, '2026-11-27' ) ],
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
$need = [ 'available', 'clean', 'pairs', 'text', 'html', 'annotate_list', 'cart_item', 'checkout_row', 'order_item', 'pdf_item', 'product_description', 'no_cache', 'forget', 'mini_cart_start', 'mini_cart_end' ];
$missing = array_values( array_filter( $need, function ( $m ) use ( $D ) { return ! method_exists( $D, $m ); } ) );
check( 'the module has its parts (' . implode( ', ', $need ) . ')', ! $missing, 'missing: ' . implode( ', ', $missing ) );
check( 'FisHotel_Invoice_Lines::raw_fish_rows() (each fish row with its raw JSON index)', method_exists( 'FisHotel_Invoice_Lines', 'raw_fish_rows' ) );
if ( $missing || ! method_exists( 'FisHotel_Invoice_Lines', 'raw_fish_rows' ) ) {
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
function all_places() {
	global $D, $inv, $rich, $o500, $fish, $fire;
	$p = [];
	$p['invoice page'] = $D::product_description( $rich, $inv );
	$p['cart']         = j( $D::cart_item( [ [ 'key' => 'Includes', 'value' => 'x' ] ], [ 'data' => $inv ] ) );
	$p['checkout']     = $D::checkout_row( [ 'data' => $inv ] );
	$p['order page']   = out( function () use ( $D, $fish, $fire, $o500 ) { $D::order_item( 11, $fish, $o500, false ); $D::order_item( 12, $fire, $o500, false ); } );
	$GLOBALS['doing'] = [ 'woocommerce_email_order_details' ];
	$p['e-mail']       = out( function () use ( $D, $fish, $fire, $o500 ) { $D::order_item( 11, $fish, $o500, false ); $D::order_item( 12, $fire, $o500, false ); } );
	$p['plain e-mail'] = out( function () use ( $D, $fish, $fire, $o500 ) { $D::order_item( 11, $fish, $o500, true ); $D::order_item( 12, $fire, $o500, true ); } );
	$GLOBALS['doing'] = [];
	$p['PDF']          = out( function () use ( $D, $fish, $fire, $o500 ) { $D::pdf_item( 'invoice', [ 'item_id' => 11, 'item' => $fish ], $o500 ); $D::pdf_item( 'invoice', [ 'item_id' => 12, 'item' => $fire ], $o500 ); } );
	$GLOBALS['is_product'] = true; $GLOBALS['queried'] = 900;
	$before = $GLOBALS['nocache'];
	$D::no_cache();
	$p['headers'] = $GLOBALS['nocache'] - $before;
	$GLOBALS['is_product'] = false;
	return $p;
}
function nothing_new( array $p ) {
	global $rich;
	return $rich === $p['invoice page'] && j( [ [ 'key' => 'Includes', 'value' => 'x' ] ] ) === $p['cart'] && '' === $p['checkout']
		&& '' === $p['order page'] && '' === $p['e-mail'] && '' === $p['plain e-mail'] && '' === $p['PDF'] && 0 === $p['headers'];
}

echo "1. Misc 0.46.27 or older (no per-line answer): nothing anywhere, nothing looked up\n";
check( 'not available', false === $D::available() );
$GLOBALS['gate'] = true;
$p = all_places();
check( 'invoice page, cart, checkout, order page, e-mails, PDF: unchanged; no cache header', nothing_new( $p ), j( $p ) );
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
check( 'invoice page, cart, checkout, order page, e-mails, PDF: unchanged; no cache header', nothing_new( $p ), j( $p ) );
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

echo "3. the words, pure\n";
$c = $D::clean( a( 'Blue Example Tang', 'released', '2026-10-30', null, '2026-11-27' ), 'Blue Example Tang', $today );
check( 'clean(): a released answer kept', is_array( $c ), j( $c ) );
$page  = $D::pairs( (array) $c, 'page' );
$email = $D::pairs( (array) $c, 'email' );
check( 'released, web page', 'Quarantine: Checked in 10-30-26 · Released 11-27-26' === $D::text( $page, 'Quarantine:' ), $D::text( $page, 'Quarantine:' ) );
check( 'released, e-mail / PDF', 'Quarantine: checked in 10-30-26 · released 11-27-26' === $D::text( $email, 'Quarantine:' ), $D::text( $email, 'Quarantine:' ) );
$q = (array) $D::clean( a( 'Example Firefish', 'in_quarantine', '2026-11-07', '2026-12-05' ), 'Example Firefish', $today );
check( 'in quarantine, web page: "Expected release"', 'Quarantine: Checked in 11-07-26 · Expected release 12-05-26' === $D::text( $D::pairs( $q, 'page' ), 'Quarantine:' ), $D::text( $D::pairs( $q, 'page' ), 'Quarantine:' ) );
check( 'in quarantine, e-mail / PDF: the check-in day only, never "Expected"', 'Quarantine: checked in 11-07-26' === $D::text( $D::pairs( $q, 'email' ), 'Quarantine:' ), $D::text( $D::pairs( $q, 'email' ), 'Quarantine:' ) );
$n = (array) $D::clean( a( 'Example Damsel', 'in_quarantine', '2026-11-07', null ), 'Example Damsel', $today );
check( 'in quarantine with no expected day: checked in only', 'Quarantine: Checked in 11-07-26' === $D::text( $D::pairs( $n, 'page' ), 'Quarantine:' ) );
$k = (array) $D::clean( a( 'Example Wrasse', 'checked_in', '2026-11-10' ), 'Example Wrasse', $today );
check( 'checked in (records cannot vouch for more): checked in only', 'Quarantine: Checked in 11-10-26' === $D::text( $D::pairs( $k, 'page' ), 'Quarantine:' ) );
$past = (array) $D::clean( a( 'Example Goby', 'in_quarantine', '2026-11-01', '2026-11-20' ), 'Example Goby', $today );
check( 'an expected day already past is not printed', 'Quarantine: Checked in 11-01-26' === $D::text( $D::pairs( $past, 'page' ), 'Quarantine:' ), j( $past ) );
$html = $D::html( $page, 'Quarantine:' );
check( 'as HTML: each "label date" pair one no-wrap unit', 2 === substr_count( $html, 'class="fh-inv-qt__pair"' ) && 'Quarantine: Checked in 10-30-26 · Released 11-27-26' === seen( $html ), $html );
check( 'as HTML: the lead is the word "Quarantine:"', false !== strpos( $html, '<span class="fh-inv-qt__q">Quarantine:</span>' ), $html );

echo "4. more than one check-in day\n";
$two = (array) $D::clean( a( 'Blue Example Tang', 'released', [ '2026-10-30', '2026-10-20' ], null, '2026-11-27' ), 'Blue Example Tang', $today );
check( 'two days, oldest first; "All released by"', 'Quarantine: Checked in 10-20-26 and 10-30-26 · All released by 11-27-26' === $D::text( $D::pairs( $two, 'page' ), 'Quarantine:' ), $D::text( $D::pairs( $two, 'page' ), 'Quarantine:' ) );
check( '… e-mail words', 'Quarantine: checked in 10-20-26 and 10-30-26 · all released by 11-27-26' === $D::text( $D::pairs( $two, 'email' ), 'Quarantine:' ) );
$three = (array) $D::clean( a( 'Example Wrasse', 'in_quarantine', [ '2026-10-20', '2026-10-25', '2026-11-07' ], '2026-12-05' ), 'Example Wrasse', $today );
check( 'three days: first to last', 'Quarantine: Checked in 10-20-26 to 11-07-26 · Expected release 12-05-26' === $D::text( $D::pairs( $three, 'page' ), 'Quarantine:' ), $D::text( $D::pairs( $three, 'page' ), 'Quarantine:' ) );

echo "5. what is never printed\n";
check( 'the answer\'s name differs from the line: nothing', null === $D::clean( a( 'Another Name', 'released', '2026-10-30', null, '2026-11-27' ), 'Blue Example Tang', $today ) );
check( 'names compare without case, spaces, dashes or entities', is_array( $D::clean( a( 'Example Pair &amp; Goby', 'released', '2026-10-30', null, '2026-11-27' ), '  example  PAIR & goby ', $today ) ) );
check( 'a key outside the contract (a tank): nothing', null === $D::clean( array_merge( a( 'X', 'released', '2026-10-30', null, '2026-11-27' ), [ 'tank' => 'QT-3' ] ), 'X', $today ) );
check( 'a bad date: nothing', null === $D::clean( a( 'X', 'released', 'soon', null, '2026-11-27' ), 'X', $today ) );
check( 'a "released" day in the future: nothing', null === $D::clean( a( 'X', 'released', '2026-10-30', null, '2026-12-20' ), 'X', $today ) );
check( 'a check-in day in the future: nothing', null === $D::clean( a( 'X', 'checked_in', '2026-12-01' ), 'X', $today ) );
check( 'released before it was checked in: nothing', null === $D::clean( a( 'X', 'released', '2026-11-20', null, '2026-11-10' ), 'X', $today ) );
check( 'no check-in day: nothing', null === $D::clean( a( 'X', 'checked_in', [] ), 'X', $today ) );
check( 'an unknown state: nothing', null === $D::clean( a( 'X', 'observation', '2026-10-30' ), 'X', $today ) );
check( 'not an array: nothing', null === $D::clean( 'released', 'X', $today ) );
$rows = FisHotel_Invoice_Lines::raw_fish_rows( $json900 );
check( 'raw_fish_rows(): fish only, keyed by the raw JSON index (a nameless row before the fish counts)', [ 1, 2, 4, 5, 6 ] === array_keys( $rows ) && 'Blue Example Tang' === $rows[1]['name'], j( array_keys( $rows ) ) );
check( 'raw_fish_rows(): unusable JSON gives nothing', [] === FisHotel_Invoice_Lines::raw_fish_rows( '{' ) && [] === FisHotel_Invoice_Lines::raw_fish_rows( '' ) );

echo "6. the invoice's own page: <li>, <br> and <p> lines\n";
$mark = function ( $k, $name ) { return '<span class="fh-inv-qt">D' . $k . '</span>'; };
$li = "<ul><li>Blue Example Tang x1 — \$90</li><li>Credit: lost fish — -\$34</li><li>Example Firefish x2 — \$12</li></ul>";
check( '<li>: the k-th fish line gets its dates; credits and notes untouched', "<ul><li>Blue Example Tang x1 — \$90 <span class=\"fh-inv-qt\">D0</span></li><li>Credit: lost fish — -\$34</li><li>Example Firefish x2 — \$12 <span class=\"fh-inv-qt\">D1</span></li></ul>" === $D::annotate_list( $li, $mark ), $D::annotate_list( $li, $mark ) );
$br = "<p>Blue Example Tang x1 — \$90<br>Credit: lost fish — -\$34<br>Example Firefish x2 — \$12</p><p>Thanks!</p>";
check( '<br> lines', "<p>Blue Example Tang x1 — \$90 <span class=\"fh-inv-qt\">D0</span><br>Credit: lost fish — -\$34<br>Example Firefish x2 — \$12 <span class=\"fh-inv-qt\">D1</span></p><p>Thanks!</p>" === $D::annotate_list( $br, $mark ), $D::annotate_list( $br, $mark ) );
$pp = "<p><strong>Blue Example Tang</strong> x1 — \$90</p><p>Example Firefish x2 — \$12</p>";
check( '<p> lines (bold kept)', "<p><strong>Blue Example Tang</strong> x1 — \$90 <span class=\"fh-inv-qt\">D0</span></p><p>Example Firefish x2 — \$12 <span class=\"fh-inv-qt\">D1</span></p>" === $D::annotate_list( $pp, $mark ), $D::annotate_list( $pp, $mark ) );
foreach ( [ $li, $br, $pp ] as $h ) {
	check( 'no dates for any line: the same bytes', $h === $D::annotate_list( $h, function () { return ''; } ) );
}

echo "   switch ON, Misc 0.46.28\n";
$GLOBALS['switch'] = true;
$D::forget();
$GLOBALS['order_asked'] = $GLOBALS['invoice_asked'] = [];
$html = $D::product_description( $rich, $inv );
$s    = seen( $html );
check( 'invoice page: Blue Example Tang with its own released days', false !== strpos( $s, 'Blue Example Tang x1 — $90 Quarantine: Checked in 10-30-26 · Released 11-27-26' ), $s );
check( 'invoice page: Example Firefish still in quarantine: "Expected release"', false !== strpos( $s, 'Example Firefish x2 — $12 Quarantine: Checked in 11-07-26 · Expected release 12-05-26' ), $s );
check( 'invoice page: Example Wrasse checked in only', false !== strpos( $s, 'Example Wrasse x1 — $82 Quarantine: Checked in 11-10-26' ) );
check( 'invoice page: a fish Misc has no group for: nothing', false !== strpos( $s, 'Invented Basslet x1 — $15 Example Pair' ) );
check( 'invoice page: a name with "&" matched and escaped', false !== strpos( $s, 'Pair & Goby x1 — $20 Quarantine: Checked in 10-30-26' ) && false === strpos( $html, 'Pair & Goby' ) );
check( 'the decoy group\'s days (10-20-26, 11-17-26) are never printed', false === strpos( $s, '10-20-26' ) && false === strpos( $s, '11-17-26' ) );
check( 'credit line untouched', false !== strpos( $html, '<li>Credit: lost fish — -$34</li>' ), $html );
$GLOBALS['products'][902]->desc = "Blue Example Tang x1 — \$90<br>\nExample Firefish x2 — \$12<br />\nCredit: lost fish — -\$34";
$GLOBALS['products'][903]->desc = "<p>Blue Example Tang x1 — \$90</p><p>Example Firefish x2 — \$12</p>";
foreach ( [ 902 => '<br>', 903 => '<p>' ] as $id => $kind ) {
	$r = FisHotel_Product_Facts::rich( $GLOBALS['products'][ $id ]->desc, [] )['html'];
	$s = seen( $D::product_description( $r, $GLOBALS['products'][ $id ] ) );
	check( "an invoice written with $kind lines gets its dates", false !== strpos( $s, 'Blue Example Tang x1 — $90 Quarantine: Checked in 10-30-26 · Released 11-27-26' ) && false !== strpos( $s, 'Expected release 12-05-26' ), $s );
}
$swap = "<ul><li>Example Firefish x2 — \$12</li><li>Blue Example Tang x1 — \$90</li></ul>";
check( 'a description whose fish are in another order than the JSON: the name check stops wrong days', false === strpos( seen( $D::product_description( $swap, $inv ) ), 'Quarantine' ) );
$hand = $GLOBALS['products'][904];
$hr   = "<ul><li>Blue Example Tang x1 — \$90</li></ul>";
check( 'a hand-made invoice (Misc knows no group yet): nothing', $hr === $D::product_description( $hr, $hand ) );
check( 'a page that is no invoice: untouched, Misc not asked for it', $rich === $D::product_description( $rich, $GLOBALS['products'][101] ) && ! in_array( 101, $GLOBALS['invoice_asked'], true ) );

echo "7. page cache on an invoice page\n";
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

echo "8. cart and checkout\n";
$rows = $D::cart_item( [ [ 'key' => 'Includes', 'value' => 'x' ] ], [ 'data' => $inv ] );
check( 'cart: one "Quarantine dates" row after Includes', 2 === count( $rows ) && 'Quarantine dates' === $rows[1]['key'], j( $rows ) );
$v = $rows[1]['value'] ?? '';
check( '… each dated fish named, as a block of its own', 4 === substr_count( $v, 'class="fh-inv-qt-line"' ) && false !== strpos( seen( $v ), 'Blue Example Tang: Checked in 10-30-26 · Released 11-27-26' ), $v );
check( '… a name is escaped', false !== strpos( $v, 'Example Pair &amp; Goby:' ) && false === strpos( $v, 'Pair & Goby' ) );
check( '… no line for a fish without dates', false === strpos( $v, 'Basslet' ) && false === strpos( $v, 'Credit' ) );
$GLOBALS['is_cart'] = false;
check( 'checkout (not the cart page): no row in the narrow item column', [] === $D::cart_item( [], [ 'data' => $inv ] ) );
$GLOBALS['is_cart'] = true;
$GLOBALS['ajax'] = true;
check( 'cart fragments (AJAX): nothing', [] === $D::cart_item( [], [ 'data' => $inv ] ) );
$GLOBALS['ajax'] = false;
$GLOBALS['doing'] = [ 'woocommerce_before_mini_cart' ];
$D::mini_cart_start();
check( 'mini-cart: nothing', [] === $D::cart_item( [], [ 'data' => $inv ] ) );
$D::mini_cart_end();
$GLOBALS['doing'] = [];
check( 'after the mini-cart the cart row is back', 1 === count( $D::cart_item( [], [ 'data' => $inv ] ) ) );
check( 'a cart line that is no invoice: untouched', [] === $D::cart_item( [], [ 'data' => $GLOBALS['products'][101] ] ) );
$GLOBALS['is_cart'] = false;
$row = $D::checkout_row( [ 'data' => $inv ] );
check( 'checkout row: "Quarantine dates" and each dated fish', 0 === strpos( seen( $row ), 'Quarantine dates Blue Example Tang: Checked in 10-30-26 · Released 11-27-26' ) && false !== strpos( seen( $row ), 'Example Firefish: Checked in 11-07-26 · Expected release 12-05-26' ), seen( $row ) );
check( 'checkout row: nothing for a hand-made invoice or a non-invoice', '' === $D::checkout_row( [ 'data' => $hand ] ) && '' === $D::checkout_row( [ 'data' => $GLOBALS['products'][101] ] ) && '' === $D::checkout_row( [] ) );
$tpl = (string) file_get_contents( $root . '/woocommerce/checkout/review-order.php' );
check( 'review-order.php prints the row full width under the item, only when there are dates', 1 === preg_match( '~if \( \'\' !== \$qt_row \) :.*?<tr class="fh-statement-item__qt">\s*<td colspan="3">~s', $tpl ) && false !== strpos( $tpl, 'FisHotel_Invoice_QT_Dates::checkout_row( $cart_item )' ) );
check( 'review-order.php: the item row is untouched when there is no date row', false !== strpos( $tpl, "( '' !== \$qt_row ? ' fh-statement-item--qt' : '' )" ) );
$GLOBALS['is_cart'] = true;

echo "   order confirmation, My Account, e-mails, PDF\n";
$pg = out( function () use ( $D, $fish, $o500 ) { $D::order_item( 11, $fish, $o500, false ); } );
check( 'order page: the dates under the fish line, starting "Quarantine:"', 'Quarantine: Checked in 10-30-26 · Released 11-27-26' === seen( $pg ) && 0 === strpos( $pg, '<div class="fh-inv-qt-line">' ), $pg );
$pf = out( function () use ( $D, $fire, $o500 ) { $D::order_item( 12, $fire, $o500, false ); } );
check( 'order page: in quarantine, "Expected release" (read fresh)', 'Quarantine: Checked in 11-07-26 · Expected release 12-05-26' === seen( $pf ), $pf );
$GLOBALS['doing'] = [ 'woocommerce_email_order_details' ];
$m1 = out( function () use ( $D, $fish, $o500 ) { $D::order_item( 11, $fish, $o500, false ); } );
$m2 = out( function () use ( $D, $fire, $o500 ) { $D::order_item( 12, $fire, $o500, false ); } );
check( 'HTML e-mail: past days, styled inline', 'Quarantine: checked in 10-30-26 · released 11-27-26' === seen( $m1 ) && false !== strpos( $m1, 'style="' ), $m1 );
check( 'HTML e-mail: each "label date" pair kept on one line (a date never breaks at its dashes)', 2 === substr_count( $m1, '<span style="white-space:nowrap">' ) && false !== strpos( $m1, '<span style="white-space:nowrap">released 11-27-26</span>' ), $m1 );
check( 'HTML e-mail: in quarantine, the check-in day only', 'Quarantine: checked in 11-07-26' === seen( $m2 ), $m2 );
$pl1 = out( function () use ( $D, $fish, $o500 ) { $D::order_item( 11, $fish, $o500, true ); } );
$pl2 = out( function () use ( $D, $fire, $o500 ) { $D::order_item( 12, $fire, $o500, true ); } );
check( 'plain e-mail: one plain line each', "\nQuarantine: checked in 10-30-26 · released 11-27-26" === $pl1 && "\nQuarantine: checked in 11-07-26" === $pl2, j( [ $pl1, $pl2 ] ) );
$GLOBALS['doing'] = [];
$GLOBALS['did'] = [ 'woocommerce_email_header' => 1 ];
$m3 = out( function () use ( $D, $fire, $o500 ) { $D::order_item( 12, $fire, $o500, false ); } );
check( 'inside any e-mail body (header sent, footer not yet): e-mail words', 'Quarantine: checked in 11-07-26' === seen( $m3 ), $m3 );
$GLOBALS['did'] = [];
$pdf1 = out( function () use ( $D, $fish, $o500 ) { $D::pdf_item( 'invoice', [ 'item_id' => 11, 'item' => $fish ], $o500 ); } );
$pdf2 = out( function () use ( $D, $o500 ) { $D::pdf_item( 'invoice', [ 'item_id' => 12 ], $o500 ); } );
check( 'PDF invoice: past days', 'Quarantine: checked in 10-30-26 · released 11-27-26' === seen( $pdf1 ), $pdf1 );
check( 'PDF invoice: each pair kept on one line too', 2 === substr_count( $pdf1, '<span style="white-space:nowrap">' ), $pdf1 );
check( 'PDF invoice: the line found by its id; in quarantine, the check-in day only', 'Quarantine: checked in 11-07-26' === seen( $pdf2 ), $pdf2 );
check( 'PDF packing slip: unchanged', '' === out( function () use ( $D, $fish, $o500 ) { $D::pdf_item( 'packing-slip', [ 'item_id' => 11, 'item' => $fish ], $o500 ); } ) );
$noexp = $m1 . $m2 . $m3 . $pl1 . $pl2 . $pdf1 . $pdf2;
check( '"Expected" is never in an e-mail or the PDF', false === stripos( $noexp, 'expected' ) );

$shop = new WC_Order_Item_Product( 13, 'Blue Example Tang', 101, [] );
check( 'an ordinary shop line (no invoice): nothing, even if keyed', '' === out( function () use ( $D, $shop, $o500 ) { $D::order_item( 13, $shop, $o500, false ); } ) );
$other = new WC_Order_Item_Product( 14, 'Blue Example Tang', 0, [ '_fh_invoice_fish' => 1 ] );
check( 'an answer whose name is not the line\'s: nothing', '' === out( function () use ( $D, $other, $o500 ) { $D::order_item( 14, $other, $o500, false ); } ) );
foreach ( [ 18 => 'Example Hawk', 19 => 'Example Clown', 20 => 'Example Chromis' ] as $id => $name ) {
	$it = new WC_Order_Item_Product( $id, $name, 0, [ '_fh_invoice_fish' => 1 ] );
	check( "a broken answer ($name): nothing", '' === out( function () use ( $D, $it, $o500 ) { $D::order_item( $it->id, $it, $o500, false ); } ) );
}
$kept = new WC_Order_Item_Product( 15, 'exhandle Invoice (11/20/26)', 900, [ '_fh_invoice_product_id' => 900, '_fh_invoice_lines' => json_encode( [
	[ 'name' => 'Credit: lost fish', 'qty' => 1, 'price' => -34, 'kind' => 'credit', 'product_id' => 0 ],
	[ 'name' => 'Blue Example Tang', 'qty' => 1, 'price' => 90, 'kind' => 'fish', 'product_id' => 0 ],
	[ 'name' => 'Example Wrasse', 'qty' => 1, 'price' => 82, 'kind' => 'fish', 'product_id' => 0 ],
] ) ] );
$kp = out( function () use ( $D, $kept, $o500 ) { $D::order_item( 15, $kept, $o500, false ); } );
check( 'an invoice kept as one line: each fish by "item:n" (a credit before it counts), named', false !== strpos( seen( $kp ), 'Quarantine (Blue Example Tang): Checked in 10-20-26 and 10-30-26 · All released by 11-27-26' ) && false !== strpos( seen( $kp ), 'Quarantine (Example Wrasse): Checked in 10-20-26 to 11-07-26 · Expected release 12-05-26' ), seen( $kp ) );
check( '… the credit gets nothing', false === strpos( $kp, 'Credit' ) );

echo "   review fixes: a scheduled run, escaping, a kept-whole row's name\n";
$GLOBALS['cron'] = true;
$cr = out( function () use ( $D, $fire, $o500 ) { $D::order_item( 12, $fire, $o500, false ); } );
check( 'an e-mail sent by a scheduled run: e-mail words, never "Expected release"', 'Quarantine: checked in 11-07-26' === seen( $cr ) && false === stripos( $cr, 'expected' ) && false !== strpos( $cr, 'style="' ), $cr );
$GLOBALS['cron'] = false;
$esc = new WC_Order_Item_Product( 21, 'exhandle Invoice (11/21/26)', 900, [ '_fh_invoice_product_id' => 900, '_fh_invoice_lines' => json_encode( [
	[ 'name' => 'Example Tang &amp; &lt;Co&gt;', 'qty' => 1, 'price' => 90, 'kind' => 'fish', 'product_id' => 0 ],
	[ 'name' => 'Example Wrasse', 'qty' => 1, 'price' => 82, 'kind' => 'fish', 'product_id' => 0 ],
] ) ] );
$GLOBALS['doing'] = [ 'woocommerce_email_order_details' ];
$em = out( function () use ( $D, $esc, $o500 ) { $D::order_item( 21, $esc, $o500, false ); } );
$GLOBALS['doing'] = [];
$pe = out( function () use ( $D, $esc, $o500 ) { $D::pdf_item( 'invoice', [ 'item_id' => 21, 'item' => $esc ], $o500 ); } );
$wp = out( function () use ( $D, $esc, $o500 ) { $D::order_item( 21, $esc, $o500, false ); } );
check( 'HTML e-mail: a fish name with & and < > is escaped', false !== strpos( $em, 'Quarantine (Example Tang &amp; &lt;Co&gt;):' ) && false === strpos( $em, '<Co>' ), $em );
check( 'PDF: the same name escaped', false !== strpos( $pe, 'Example Tang &amp; &lt;Co&gt;' ) && false === strpos( $pe, '<Co>' ), $pe );
check( 'web page: the same name escaped', false !== strpos( $wp, 'Example Tang &amp; &lt;Co&gt;' ) && false === strpos( $wp, '<Co>' ), $wp );
check( 'kept as one line: an answer whose name is not its row\'s gets nothing (row 1)', false === strpos( seen( $em . $pe . $wp ), 'Wrasse' ) && 1 === substr_count( seen( $wp ), 'Quarantine' ), seen( $wp ) );

echo "9. one question per order / invoice, never a fulfillment copy\n";
$D::forget();
$GLOBALS['order_asked'] = $GLOBALS['invoice_asked'] = [];
out( function () use ( $D, $fish, $fire, $kept, $o500, $inv, $rich ) {
	$D::order_item( 11, $fish, $o500, false ); $D::order_item( 12, $fire, $o500, false ); $D::order_item( 15, $kept, $o500, false );
	$D::pdf_item( 'invoice', [ 'item_id' => 11, 'item' => $fish ], $o500 );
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

echo "   nothing private\n";
$all = $v . $row . $pg . $pf . $m1 . $m2 . $pl1 . $pdf1 . $kp . $D::product_description( $rich, $inv );
check( 'only dates and plain words: no tank, batch, supplier, cost, count, group', ! preg_match( '/tank|batch|supplier|cost|group|count|qt-\d/i', seen( $all ) ), seen( $all ) );
$src = (string) file_get_contents( $file );
check( 'no name look-up and no fish-page answer in the module', false === strpos( $src, 'get_posts(' ) && false === strpos( $src, 'fishotel_cleanroom_public_facts' ) && false === strpos( $src, 'FisHotel_QT_Record::answer(' ) && false === strpos( $src, 'product_for_name' ) );
check( 'Misc asked only through its two per-line functions', false !== strpos( $src, 'fishotel_cleanroom_order_dates(' ) && false !== strpos( $src, 'fishotel_cleanroom_invoice_dates(' ) );
check( 'the module is loaded', false !== strpos( (string) file_get_contents( $root . '/functions.php' ), "'/inc/invoice-qt-dates.php'" ) );
$pdp = (string) file_get_contents( $root . '/woocommerce/single-product.php' );
check( '<span> is allowed in a description only when dates were added to it', 1 === preg_match( "/if \\( ! empty\\( \\\$pdp_desc_dated \\) \\) \\{\\s*\\\$pdp_rich_tags\\['span'\\]/", $pdp ) && 1 === substr_count( $pdp, "\$pdp_rich_tags['span']" ) );
check( 'the invoice page passes its description through product_description()', false !== strpos( $pdp, 'FisHotel_Invoice_QT_Dates::product_description( $pdp_desc_html, $product )' ) );

echo "10. CSS: phone rules only for phones, a pair never breaks\n";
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
$pair_nowrap = false; $stack = false; $bad = [];
foreach ( $rules as $r ) {
	list( $mq, $sel, $body ) = $r;
	if ( false !== strpos( $sel, '.fh-inv-qt__pair' ) && '' === $mq && false !== strpos( $body, 'white-space: nowrap' ) ) { $pair_nowrap = true; }
	if ( false !== strpos( $sel, '.fh-inv-qt__pair' ) && false !== strpos( $body, 'display: block' ) ) {
		$stack = true;
		if ( false === strpos( $mq, 'max-width: 480px' ) ) { $bad[] = $sel; }
	}
	if ( '' !== $mq && ! preg_match( '/max-width: (767|480)px/', $mq ) ) { $bad[] = $mq . ' ' . $sel; }
}
check( 'a "label date" pair never breaks inside (white-space: nowrap)', $pair_nowrap, j( $rules ) );
check( 'pairs stack one per line only at 480px and narrower', $stack && ! $bad, j( $bad ) );
$phone = '';
foreach ( $rules as $r ) {
	if ( false !== strpos( $r[0], 'max-width: 480px' ) ) { $phone .= $r[1] . ' {' . $r[2] . '} '; }
}
foreach ( [ '.fh-story__prose', '.woocommerce-table--order-details' ] as $place ) {
	check( "at 480px and narrower the pairs stack (no dangling \" · \") on $place", 1 === preg_match( '/' . preg_quote( $place, '/' ) . ' \.fh-inv-qt__pair[^{]*\{[^}]*display: block/', $phone ) && 1 === preg_match( '/' . preg_quote( $place, '/' ) . ' \.fh-inv-qt__sep[^{]*\{[^}]*display: none/', $phone ), $phone );
}
check( 'the checkout dates row has rules of its own', (bool) array_filter( $rules, function ( $r ) { return false !== strpos( $r[1], 'fh-statement-item__qt' ); } ) );

echo $failures ? "\n$failures FAILED\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
