<?php
/**
 * Test for quarantine dates beside the fish lines of an invoice (v1.35.0,
 * inc/invoice-qt-dates.php).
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
 * The look (the owner: "the dates are too much … place them in mini
 * capsules"): ONE small pill per fish line, under the name, on web pages only
 * — "✓ Released 11-27" (gold), "In QT · out 12-05" (blue), "In QT since
 * 11-07" (blue), "Checked in 11-10" (grey). Days MM-DD, "-YY" only when the
 * year is not this one. The full words and full MM-DD-YY days are in the
 * pill's title and in a screen-reader text. Several check-in days collapse
 * into the one pill. The checkout and the cart print the invoice's lines one
 * per row with the pills in a column of their own, in place of the
 * "Includes:" list. Customer e-mails (HTML and plain) and the PDF invoice
 * print NO dates at all, whatever the mode.
 *
 * Places: the invoice's own page (<li>, <br> and <p> lines), the cart, the
 * checkout (the full-width row under the invoice), the order confirmation and
 * My Account order view. Stubs stand in for WordPress, WooCommerce and Misc;
 * all fish and data are invented.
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
$need = [ 'available', 'clean', 'short_day', 'pill_words', 'pill', 'annotate_list', 'cart_item', 'checkout_row', 'includes_key', 'order_item', 'product_description', 'no_cache', 'forget', 'mini_cart_start', 'mini_cart_end' ];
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

echo "3. the pill's words, pure\n";
check( 'a day this year: MM-DD', '11-27' === $D::short_day( '2026-11-27', $today ) && '12-05' === $D::short_day( '2026-12-05', $today ) );
check( 'a day in another year: MM-DD-YY', '01-05-27' === $D::short_day( '2027-01-05', $today ) && '12-20-25' === $D::short_day( '2025-12-20', $today ) );
$c = $D::clean( a( 'Blue Example Tang', 'released', '2026-10-30', null, '2026-11-27' ), 'Blue Example Tang', $today );
check( 'clean(): a released answer kept', is_array( $c ), j( $c ) );
$w = $D::pill_words( (array) $c, $today );
check( 'released: gold, "✓ Released 11-27"', 'released' === $w['tone'] && [ '✓ Released', '11-27' ] === $w['short'], j( $w ) );
check( '… title: the full words, full days', 'Checked in 10-30-26 · released 11-27-26' === $w['long'], $w['long'] );
$q = (array) $D::clean( a( 'Example Firefish', 'in_quarantine', '2026-11-07', '2026-12-05' ), 'Example Firefish', $today );
$w = $D::pill_words( $q, $today );
check( 'in quarantine: blue, "In QT · out 12-05"', 'qt' === $w['tone'] && [ 'In QT ·', 'out 12-05' ] === $w['short'] && 'Checked in 11-07-26 · expected release 12-05-26' === $w['long'], j( $w ) );
$n = (array) $D::clean( a( 'Example Damsel', 'in_quarantine', [ '2026-11-07', '2026-11-01' ], null ), 'Example Damsel', $today );
$w = $D::pill_words( $n, $today );
check( 'in quarantine with no expected day: "In QT since" the first check-in day', 'qt' === $w['tone'] && [ 'In QT', 'since 11-01' ] === $w['short'] && 'Checked in 11-01-26 and 11-07-26 · still in quarantine' === $w['long'], j( $w ) );
$k = (array) $D::clean( a( 'Example Wrasse', 'checked_in', [ '2026-11-10', '2026-10-28' ] ), 'Example Wrasse', $today );
$w = $D::pill_words( $k, $today );
check( 'checked in only (shipped, never released): grey, the last check-in day', 'in' === $w['tone'] && [ 'Checked in', '11-10' ] === $w['short'] && 'Checked in 10-28-26 and 11-10-26' === $w['long'], j( $w ) );
$past = (array) $D::clean( a( 'Example Goby', 'in_quarantine', '2026-11-01', '2026-11-20' ), 'Example Goby', $today );
check( 'an expected day already past is never shown', [ 'In QT', 'since 11-01' ] === $D::pill_words( $past, $today )['short'], j( $D::pill_words( $past, $today ) ) );
$next = (array) $D::clean( a( 'Example Hawk', 'in_quarantine', '2026-11-20', '2027-01-05' ), 'Example Hawk', $today );
check( 'an expected day next year carries its year', [ 'In QT ·', 'out 01-05-27' ] === $D::pill_words( $next, $today )['short'] );

echo "4. several check-in days collapse into one pill\n";
$two = (array) $D::clean( a( 'Blue Example Tang', 'released', [ '2026-10-30', '2026-10-20' ], null, '2026-11-27' ), 'Blue Example Tang', $today );
$w   = $D::pill_words( $two, $today );
check( 'two days: one pill, "✓ Released 11-27"; the title names both days, oldest first', [ '✓ Released', '11-27' ] === $w['short'] && 'Checked in 10-20-26 and 10-30-26 · all released by 11-27-26' === $w['long'], j( $w ) );
$three = (array) $D::clean( a( 'Example Wrasse', 'in_quarantine', [ '2026-10-20', '2026-10-25', '2026-11-07' ], '2026-12-05' ), 'Example Wrasse', $today );
$w     = $D::pill_words( $three, $today );
check( 'three days: one pill, the title says first to last', [ 'In QT ·', 'out 12-05' ] === $w['short'] && 'Checked in 10-20-26 to 11-07-26 · expected release 12-05-26' === $w['long'], j( $w ) );
$h = $D::pill( $three, $today );
check( 'one pill, no check-in day on it (they are in the title)', 1 === substr_count( $h, 'class="fh-inv-qt-pill ' ) && false === strpos( strip_tags( preg_replace( '~<span class="fh-sr-only">.*?</span>~', '', $h ) ), '10-20' ), $h );

echo "5. the pill as HTML: aria, title\n";
$h = $D::pill( (array) $c, $today );
check( 'a span with the tone class', 0 === strpos( $h, '<span class="fh-inv-qt-pill fh-inv-qt-pill--released"' ), $h );
check( 'title: the full words', false !== strpos( $h, 'title="Checked in 10-30-26 · released 11-27-26"' ), $h );
check( 'the short words are hidden from screen readers, in two parts that never break inside (the state, the day) …', false !== strpos( $h, '<span class="fh-inv-qt-pill__text" aria-hidden="true"><span class="fh-inv-qt-pill__p">✓ Released</span> <span class="fh-inv-qt-pill__p">11-27</span></span>' ), $h );
check( '… in quarantine: "In QT ·" then "out 12-05" (a narrow cell wraps the pill between them, never inside a date)', false !== strpos( $D::pill( $q, $today ), '<span class="fh-inv-qt-pill__p">In QT ·</span> <span class="fh-inv-qt-pill__p">out 12-05</span>' ), $D::pill( $q, $today ) );
check( '… which read the whole sentence instead', false !== strpos( $h, '<span class="fh-sr-only">Quarantine: checked in 10-30-26, released 11-27-26</span>' ), $h );
check( 'what a sighted reader sees: "✓ Released 11-27"', '✓ Released 11-27' === seen( preg_replace( '~<span class="fh-sr-only">.*?</span>~', '', $h ) ), $h );
check( 'no "Quarantine:" label line, no bold', false === strpos( $h, 'fh-inv-qt__q' ) && false === stripos( $h, '<strong' ) );
check( 'grey and blue tones', false !== strpos( $D::pill( $k, $today ), 'fh-inv-qt-pill--in' ) && false !== strpos( $D::pill( $q, $today ), 'fh-inv-qt-pill--qt' ) );

echo "6. what is never printed\n";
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
check( 'raw_rows(): every named row (credits, notes too) by its raw index', [ 1, 2, 3, 4, 5, 6 ] === array_keys( FisHotel_Invoice_Lines::raw_rows( $json900 ) ) && 'credit' === FisHotel_Invoice_Lines::raw_rows( $json900 )[3]['kind'] );
check( 'raw_fish_rows(): unusable JSON gives nothing', [] === FisHotel_Invoice_Lines::raw_fish_rows( '{' ) && [] === FisHotel_Invoice_Lines::raw_fish_rows( '' ) );

echo "7. the invoice's own page: <li>, <br> and <p> lines\n";
$mark = function ( $k, $name ) { return '<span class="fh-inv-qt">D' . $k . '</span>'; };
$li = "<ul><li>Blue Example Tang x1 — \$90</li><li>Credit: lost fish — -\$34</li><li>Example Firefish x2 — \$12</li></ul>";
check( '<li>: the k-th fish line gets its pill; credits and notes untouched', "<ul><li>Blue Example Tang x1 — \$90 <span class=\"fh-inv-qt\">D0</span></li><li>Credit: lost fish — -\$34</li><li>Example Firefish x2 — \$12 <span class=\"fh-inv-qt\">D1</span></li></ul>" === $D::annotate_list( $li, $mark ), $D::annotate_list( $li, $mark ) );
$br = "<p>Blue Example Tang x1 — \$90<br>Credit: lost fish — -\$34<br>Example Firefish x2 — \$12</p><p>Thanks!</p>";
check( '<br> lines', "<p>Blue Example Tang x1 — \$90 <span class=\"fh-inv-qt\">D0</span><br>Credit: lost fish — -\$34<br>Example Firefish x2 — \$12 <span class=\"fh-inv-qt\">D1</span></p><p>Thanks!</p>" === $D::annotate_list( $br, $mark ), $D::annotate_list( $br, $mark ) );
$pp = "<p><strong>Blue Example Tang</strong> x1 — \$90</p><p>Example Firefish x2 — \$12</p>";
check( '<p> lines (bold kept)', "<p><strong>Blue Example Tang</strong> x1 — \$90 <span class=\"fh-inv-qt\">D0</span></p><p>Example Firefish x2 — \$12 <span class=\"fh-inv-qt\">D1</span></p>" === $D::annotate_list( $pp, $mark ), $D::annotate_list( $pp, $mark ) );
foreach ( [ $li, $br, $pp ] as $h ) {
	check( 'no dates for any line: the same bytes', $h === $D::annotate_list( $h, function () { return ''; } ) );
}
/** What a sighted reader sees (the screen-reader text left out). */
function looks( $html ) { return seen( str_replace( '<span class="fh-inv-qt-list__', ' <span class="fh-inv-qt-list__', preg_replace( '~<span class="fh-sr-only">.*?</span>~s', '', (string) $html ) ) ); }

echo "   switch ON, Misc 0.46.28\n";
$GLOBALS['switch'] = true;
$D::forget();
$GLOBALS['order_asked'] = $GLOBALS['invoice_asked'] = [];
$html = $D::product_description( $rich, $inv );
$s    = looks( $html );
check( 'invoice page: Blue Example Tang, one gold pill', false !== strpos( $s, 'Blue Example Tang x1 — $90 ✓ Released 11-27 Example Firefish' ) && false !== strpos( $html, 'fh-inv-qt-pill--released' ), $s );
check( 'invoice page: Example Firefish still in quarantine: "In QT · out 12-05"', false !== strpos( $s, 'Example Firefish x2 — $12 In QT · out 12-05' ), $s );
check( 'invoice page: Example Wrasse checked in only (grey)', false !== strpos( $s, 'Example Wrasse x1 — $82 Checked in 11-10' ) && false !== strpos( $html, 'fh-inv-qt-pill--in' ), $s );
check( 'invoice page: a fish Misc has no group for: nothing', false !== strpos( $s, 'Invented Basslet x1 — $15 Example Pair' ) );
check( 'invoice page: a name with "&" matched and escaped', false !== strpos( $s, 'Pair & Goby x1 — $20 ✓ Released 11-27' ) && false === strpos( $html, 'Pair & Goby' ) );
check( 'invoice page: the pill sits in a block of its own under the line (span.fh-inv-qt)', 4 === substr_count( $html, '<span class="fh-inv-qt"><span class="fh-inv-qt-pill ' ), $html );
check( 'invoice page: no "Quarantine:" label, no full-year date on the line', false === strpos( $s, 'Quarantine' ) && false === strpos( $s, '-26' ), $s );
check( 'the decoy group\'s days (10-20-26, 11-17-26) are never printed', false === strpos( $html, '10-20' ) && false === strpos( $html, '11-17' ) );
check( 'credit line untouched', false !== strpos( $html, '<li>Credit: lost fish — -$34</li>' ), $html );
$GLOBALS['products'][902]->desc = "Blue Example Tang x1 — \$90<br>\nExample Firefish x2 — \$12<br />\nCredit: lost fish — -\$34";
$GLOBALS['products'][903]->desc = "<p>Blue Example Tang x1 — \$90</p><p>Example Firefish x2 — \$12</p>";
foreach ( [ 902 => '<br>', 903 => '<p>' ] as $id => $kind ) {
	$r = FisHotel_Product_Facts::rich( $GLOBALS['products'][ $id ]->desc, [] )['html'];
	$s = looks( $D::product_description( $r, $GLOBALS['products'][ $id ] ) );
	check( "an invoice written with $kind lines gets its pills", false !== strpos( $s, 'Blue Example Tang x1 — $90 ✓ Released 11-27' ) && false !== strpos( $s, 'In QT · out 12-05' ), $s );
}
$swap = "<ul><li>Example Firefish x2 — \$12</li><li>Blue Example Tang x1 — \$90</li></ul>";
check( 'a description whose fish are in another order than the JSON: the name check stops wrong days', false === strpos( $D::product_description( $swap, $inv ), 'fh-inv-qt' ) );
$hand = $GLOBALS['products'][904];
$hr   = "<ul><li>Blue Example Tang x1 — \$90</li></ul>";
check( 'a hand-made invoice (Misc knows no group yet): nothing', $hr === $D::product_description( $hr, $hand ) );
check( 'a page that is no invoice: untouched, Misc not asked for it', $rich === $D::product_description( $rich, $GLOBALS['products'][101] ) && ! in_array( 101, $GLOBALS['invoice_asked'], true ) );
$pdp = (string) file_get_contents( $root . '/woocommerce/single-product.php' );
check( 'the page lets the pill keep its class, title and aria-hidden (and nothing else), only when dates were added', 1 === preg_match( "/if \\( ! empty\\( \\\$pdp_desc_dated \\) \\) \\{\\s*\\\$pdp_rich_tags\\['span'\\] = \\[ 'class' => true, 'title' => true, 'aria-hidden' => true \\];/", $pdp ) && 1 === substr_count( $pdp, "\$pdp_rich_tags['span']" ) );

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

echo "9. checkout and cart: the invoice's lines, one per row, pills in their own column\n";
$GLOBALS['is_cart'] = false;
$row = $D::checkout_row( [ 'data' => $inv ] );
check( 'checkout: one list, no "Quarantine dates" heading', 0 === strpos( $row, '<div class="fh-inv-qt-list">' ) && false === stripos( $row, 'Quarantine dates' ) && false === strpos( $row, 'fh-inv-qt-block' ), $row );
$names = [];
preg_match_all( '~<span class="fh-inv-qt-list__name( fh-inv-qt-list__name--full)?">(.*?)</span>~', $row, $mm, PREG_SET_ORDER );
foreach ( $mm as $m ) { $names[] = ( $m[1] ? 'FULL ' : '' ) . html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' ); }
check( 'every line of the invoice in order: fish "Name × qty", the credit across both columns', [ 'Blue Example Tang × 1', 'Example Firefish × 2', 'FULL Credit: lost fish', 'Example Wrasse × 1', 'Invented Basslet × 1', 'Example Pair & Goby × 1' ] === $names, j( $names ) );
check( 'each fish line has a pill cell (empty for a fish with no dates), so the pills line up', 5 === substr_count( $row, '<span class="fh-inv-qt-list__pill">' ) && false !== strpos( $row, 'Invented Basslet × 1</span><span class="fh-inv-qt-list__pill"></span>' ), $row );
check( 'the pills: gold, blue, grey, gold', 4 === substr_count( $row, 'class="fh-inv-qt-pill ' ) && false !== strpos( looks( $row ), 'Blue Example Tang × 1 ✓ Released 11-27 Example Firefish × 2 In QT · out 12-05' ), looks( $row ) );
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

echo "10. order confirmation and My Account: a pill under the fish line\n";
foreach ( [ 'view-order', 'order-received' ] as $ep ) {
	$GLOBALS['endpoint'] = $ep;
	$pg = out( function () use ( $D, $fish, $o500 ) { $D::order_item( 11, $fish, $o500, false ); } );
	check( "$ep: one gold pill in a block under the name", 0 === strpos( $pg, '<div class="fh-inv-qt"><span class="fh-inv-qt-pill fh-inv-qt-pill--released"' ) && '✓ Released 11-27' === looks( $pg ), $pg );
}
$pf = out( function () use ( $D, $fire, $o500 ) { $D::order_item( 12, $fire, $o500, false ); } );
check( 'in quarantine: "In QT · out 12-05" (read fresh)', 'In QT · out 12-05' === looks( $pf ), $pf );
$kept = new WC_Order_Item_Product( 15, 'exhandle Invoice (11/20/26)', 900, [ '_fh_invoice_product_id' => 900, '_fh_invoice_lines' => json_encode( [
	[ 'name' => 'Credit: lost fish', 'qty' => 1, 'price' => -34, 'kind' => 'credit', 'product_id' => 0 ],
	[ 'name' => 'Blue Example Tang', 'qty' => 1, 'price' => 90, 'kind' => 'fish', 'product_id' => 0 ],
	[ 'name' => 'Example Wrasse', 'qty' => 1, 'price' => 82, 'kind' => 'fish', 'product_id' => 0 ],
] ) ] );
$kp = out( function () use ( $D, $kept, $o500 ) { $D::order_item( 15, $kept, $o500, false ); } );
check( 'an invoice kept as one line: each dated fish named, with its pill (several days collapsed)', 0 === strpos( $kp, '<div class="fh-inv-qt-list">' ) && 'Blue Example Tang × 1 ✓ Released 11-27 Example Wrasse × 1 In QT · out 12-05' === looks( $kp ), looks( $kp ) );
check( '… the titles keep the days', false !== strpos( $kp, 'title="Checked in 10-20-26 and 10-30-26 · all released by 11-27-26"' ) && false !== strpos( $kp, 'title="Checked in 10-20-26 to 11-07-26 · expected release 12-05-26"' ), $kp );
check( '… the credit gets nothing', false === strpos( $kp, 'Credit' ) );
$esc = new WC_Order_Item_Product( 21, 'exhandle Invoice (11/21/26)', 900, [ '_fh_invoice_product_id' => 900, '_fh_invoice_lines' => json_encode( [
	[ 'name' => 'Example Tang &amp; &lt;Co&gt;', 'qty' => 1, 'price' => 90, 'kind' => 'fish', 'product_id' => 0 ],
	[ 'name' => 'Example Wrasse', 'qty' => 1, 'price' => 82, 'kind' => 'fish', 'product_id' => 0 ],
] ) ] );
$wp = out( function () use ( $D, $esc, $o500 ) { $D::order_item( 21, $esc, $o500, false ); } );
check( 'a fish name with & and < > is escaped', false !== strpos( $wp, 'Example Tang &amp; &lt;Co&gt; × 1' ) && false === strpos( $wp, '<Co>' ), $wp );
check( 'kept as one line: an answer whose name is not its row\'s gets nothing (row 1)', false === strpos( $wp, 'Wrasse' ) && 1 === substr_count( $wp, 'class="fh-inv-qt-pill ' ), $wp );
$shop = new WC_Order_Item_Product( 13, 'Blue Example Tang', 101, [] );
check( 'an ordinary shop line (no invoice): nothing, even if keyed', '' === out( function () use ( $D, $shop, $o500 ) { $D::order_item( 13, $shop, $o500, false ); } ) );
$other = new WC_Order_Item_Product( 14, 'Blue Example Tang', 0, [ '_fh_invoice_fish' => 1 ] );
check( 'an answer whose name is not the line\'s: nothing', '' === out( function () use ( $D, $other, $o500 ) { $D::order_item( 14, $other, $o500, false ); } ) );
foreach ( [ 18 => 'Example Hawk', 19 => 'Example Clown', 20 => 'Example Chromis' ] as $id => $name ) {
	$it = new WC_Order_Item_Product( $id, $name, 0, [ '_fh_invoice_fish' => 1 ] );
	check( "a broken answer ($name): nothing", '' === out( function () use ( $D, $it, $o500 ) { $D::order_item( $it->id, $it, $o500, false ); } ) );
}
$GLOBALS['endpoint'] = '';

echo "11. e-mails and the PDF invoice: no dates at all, whatever the mode\n";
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
check( 'only dates and plain words: no tank, batch, supplier, cost, count, group', ! preg_match( '/tank|batch|supplier|cost|group|count|qt-\d/i', seen( $all ) ), seen( $all ) );
check( 'no name look-up and no fish-page answer in the module', false === strpos( $src, 'get_posts(' ) && false === strpos( $src, 'fishotel_cleanroom_public_facts' ) && false === strpos( $src, 'FisHotel_QT_Record::answer(' ) && false === strpos( $src, 'product_for_name' ) );
check( 'Misc asked only through its two per-line functions', false !== strpos( $src, 'fishotel_cleanroom_order_dates(' ) && false !== strpos( $src, 'fishotel_cleanroom_invoice_dates(' ) );
check( 'the module is loaded', false !== strpos( (string) file_get_contents( $root . '/functions.php' ), "'/inc/invoice-qt-dates.php'" ) );
check( 'the invoice page passes its description through product_description()', false !== strpos( $pdp, 'FisHotel_Invoice_QT_Dates::product_description( $pdp_desc_html, $product )' ) );

echo "13. CSS: small quiet pills from the theme's colours, wrapping cleanly\n";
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
$pill = decl( $rules, '.fh-inv-qt-pill' );
check( 'the pill: inline-block, a capsule on one line (radius = half its 18px height), 11px', 'inline-block' === ( $pill['display'] ?? '' ) && '9px' === ( $pill['border-radius'] ?? '' ) && '11px' === ( $pill['font-size'] ?? '' ), j( $pill ) );
check( 'the pill: not bold (500), a 16px line', '500' === ( $pill['font-weight'] ?? '' ) && '16px' === ( $pill['line-height'] ?? '' ), j( $pill ) );
check( 'a pill is never wider than its cell: it may wrap, but only between its two parts', '100%' === ( $pill['max-width'] ?? '' ) && 'normal' === ( $pill['white-space'] ?? '' ), j( $pill ) );
check( 'a part never breaks, so a date never splits at its dashes (white-space: nowrap)', 'nowrap' === ( decl( $rules, '.fh-inv-qt-pill__p' )['white-space'] ?? '' ), j( decl( $rules, '.fh-inv-qt-pill__p' ) ) );
$contained = decl( $rules, '.woocommerce-table--order-details .fh-inv-qt' );
check( 'order confirmation and My Account: a pill never makes the product column wider, so the price column stays where it is with no dates (contain: inline-size)', 'inline-size' === ( $contained['contain'] ?? '' ) && 'inline-size' === ( decl( $rules, '.woocommerce-table--order-details .fh-inv-qt-list' )['contain'] ?? '' ), j( $contained ) );
check( 'an invoice written with <br> lines: the <br> right after a pill is hidden (the pill already ends the line), so no empty line follows it', 'none' === ( decl( $rules, '.fh-story__prose .fh-inv-qt + br' )['display'] ?? '' ) );
check( 'the block under the name: a small gap only', 'block' === ( decl( $rules, '.fh-inv-qt' )['display'] ?? '' ) && '3px' === ( decl( $rules, '.fh-inv-qt' )['margin-top'] ?? '' ), j( decl( $rules, '.fh-inv-qt' ) ) );
$list = decl( $rules, '.fh-inv-qt-list' );
check( 'the list: two columns, the names give way, the pills are never broken (never pushes the price)', 'grid' === ( $list['display'] ?? '' ) && 'minmax(0, max-content) max-content' === ( $list['grid-template-columns'] ?? '' ), j( $list ) );
$phone_list = '';
foreach ( $rules as $r ) {
	if ( false !== strpos( $r[0], 'max-width: 480px' ) ) { $phone_list .= $r[1] . ' {' . $r[2] . '} '; }
}
check( 'on a phone (480px and narrower) the list is one column: each pill under its name, no empty pill cell', 1 === preg_match( '/\.fh-inv-qt-list \{[^}]*grid-template-columns: minmax\(0, 1fr\)/', $phone_list ) && 1 === preg_match( '/\.fh-inv-qt-list__pill:empty \{[^}]*display: none/', $phone_list ), $phone_list );
check( 'a long name breaks inside a word only when it must, never letter by letter ("anywhere")', 'break-word' === ( decl( $rules, '.fh-inv-qt-list__name' )['overflow-wrap'] ?? '' ) && false === strpos( j( $rules ), 'anywhere' ) );
check( 'credits and notes span both columns', '1 / -1' === ( decl( $rules, '.fh-inv-qt-list__name--full' )['grid-column'] ?? '' ) );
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
foreach ( [ 'released' => 'gold', 'qt' => 'blue', 'in' => 'grey' ] as $tone => $word ) {
	$d  = decl( $rules, '.fh-inv-qt-pill--' . $tone );
	$ok = isset( $d['color'], $d['background'], $d['border-color'] ) && rgb( $d['color'] ) && rgb( $d['background'] );
	$worst = $ok ? min( contrast( $d['color'], $d['background'], '#1a1a1a' ), contrast( $d['color'], $d['background'], '#383838' ) ) : 0;
	check( sprintf( '%s pill: its own colours, contrast at least 4.5:1 on the lightest card (#383838): %.2f', $word, $worst ), $ok && $worst >= 4.5, j( $d ) );
}
check( 'gold is the theme\'s gold, blue the theme\'s blue', '#deb96a' === strtolower( decl( $rules, '.fh-inv-qt-pill--released' )['color'] ?? '' ) && false !== strpos( decl( $rules, '.fh-inv-qt-pill--qt' )['background'] ?? '', '74, 157, 184' ) );
$bad = [];
foreach ( $rules as $r ) {
	if ( '' !== $r[0] && ! preg_match( '/max-width: (767|480)px/', $r[0] ) ) { $bad[] = $r[0] . ' ' . $r[1]; }
	if ( preg_match( '/fh-inv-qt__(q|pair|sep)\b|fh-inv-qt-block|fh-inv-qt-line/', $r[1] ) ) { $bad[] = 'old: ' . $r[1]; }
}
check( 'the old "Quarantine:" label, pair, dot and block rules are gone; no odd @media', ! $bad, j( $bad ) );
check( 'the checkout list row has rules of its own', (bool) array_filter( $rules, function ( $r ) { return false !== strpos( $r[1], 'fh-statement-item__qt' ); } ) );

echo $failures ? "\n$failures FAILED\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
