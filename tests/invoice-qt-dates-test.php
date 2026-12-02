<?php
/**
 * Test for quarantine dates beside the fish lines of an invoice (v1.34.0,
 * inc/invoice-qt-dates.php).
 *
 * A customer who pre-bought a fish looks at the invoice, not the shop. Each
 * fish line of an invoice shows that fish's check-in day and its release
 * day ("Released …", or "Expected release …" while it is in observation),
 * from the SAME source as the fish pages: the Clean Room's stored answer
 * through FisHotel_QT_Record (inc/qt-record.php), so the same switch
 * ("Show real quarantine dates on fish pages", Misc's Clean Room settings)
 * turns them on and off. Switch off, Misc missing, no record, a fish the
 * line cannot be matched to, a state with no dates: nothing extra, byte
 * for byte. Dates are written MM-DD-YY. Nothing but the state's days is
 * ever shown (no batch, supplier, tank, cost).
 *
 * Places: the invoice's own page (its list of lines), the cart and the
 * checkout (one "Quarantine dates" row under the invoice), the order
 * confirmation and My Account order view and the customer e-mails (under
 * each fish line, woocommerce_order_item_meta_end), the PDF invoice (WP
 * Overnight's wpo_wcpdf_after_item_meta). Stubs stand in for WordPress,
 * WooCommerce and Misc; all fish and data are invented.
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
function add_action() {}
function add_filter() {}
// The invoice dates' own gate (parked, v1.34.0): off unless a filter turns it on.
$GLOBALS['gate'] = null; // null = no filter added
function apply_filters( $hook, $value ) { return ( 'fishotel_invoice_qt_dates' === $hook && null !== $GLOBALS['gate'] ) ? $GLOBALS['gate'] : $value; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function __( $t, $d = '' ) { return $t; }
function wp_date( $f, $ts = null ) { return '2026-11-28'; }
$GLOBALS['doing'] = [];
function doing_action( $h ) { return in_array( $h, $GLOBALS['doing'], true ); }
$GLOBALS['switch'] = false;
$GLOBALS['asked']  = 0;
$GLOBALS['facts']  = [
	// Blue Example Tang: released, one day each.
	101 => [ 'all' => [ 'state' => 'released', 'checkin_from' => '2026-10-30', 'checkin_to' => '2026-10-30', 'release_from' => '2026-11-27', 'release_to' => '2026-11-27' ], 'sizes' => [], 'unsized' => false ],
	// Example Firefish: in observation, release ahead.
	102 => [ 'all' => [ 'state' => 'observation', 'checkin_from' => '2026-11-07', 'checkin_to' => '2026-11-07', 'release_from' => '2026-12-05', 'release_to' => '2026-12-05' ], 'sizes' => [], 'unsized' => false ],
	// Example Wrasse: in a QT tank (no dates in the record).
	103 => [ 'all' => [ 'state' => 'in_quarantine', 'checkin_from' => null, 'checkin_to' => null, 'release_from' => null, 'release_to' => null ], 'sizes' => [], 'unsized' => false ],
	// Sized Example Angel: two sizes released on different days.
	104 => [ 'all' => [ 'state' => 'released', 'checkin_from' => '2026-10-16', 'checkin_to' => '2026-10-30', 'release_from' => '2026-11-13', 'release_to' => '2026-11-27' ],
		'sizes' => [ '1-2' => [ 'state' => 'released', 'checkin_from' => '2026-10-16', 'checkin_to' => '2026-10-16', 'release_from' => '2026-11-13', 'release_to' => '2026-11-13' ],
			'2-3-5' => [ 'state' => 'released', 'checkin_from' => '2026-10-30', 'checkin_to' => '2026-10-30', 'release_from' => '2026-11-27', 'release_to' => '2026-11-27' ] ], 'unsized' => false ],
	// Twin Example Goby (two products share the name) and Example Coral Frag (not a fish): dated, never shown.
	107 => [ 'all' => [ 'state' => 'released', 'checkin_from' => '2026-09-01', 'checkin_to' => '2026-09-01', 'release_from' => '2026-10-01', 'release_to' => '2026-10-01' ], 'sizes' => [], 'unsized' => false ],
	108 => [ 'all' => [ 'state' => 'released', 'checkin_from' => '2026-09-02', 'checkin_to' => '2026-09-02', 'release_from' => '2026-10-02', 'release_to' => '2026-10-02' ], 'sizes' => [], 'unsized' => false ],
	109 => [ 'all' => [ 'state' => 'released', 'checkin_from' => '2026-09-03', 'checkin_to' => '2026-09-03', 'release_from' => '2026-10-03', 'release_to' => '2026-10-03' ], 'sizes' => [], 'unsized' => false ],
	// Example Pair & Goby: a name with "&" in it.
	110 => [ 'all' => [ 'state' => 'released', 'checkin_from' => '2026-10-30', 'checkin_to' => '2026-10-30', 'release_from' => '2026-11-27', 'release_to' => '2026-11-27' ], 'sizes' => [], 'unsized' => false ],
	// A record that breaks the contract (a cost in it, a bad date): nothing.
	106 => [ 'all' => [ 'state' => 'released', 'checkin_from' => 'soon', 'checkin_to' => '2026-10-30', 'release_from' => '2026-11-27', 'release_to' => '2026-11-27', 'cost' => 12 ], 'sizes' => [], 'unsized' => false ],
];
function fishotel_cleanroom_public_facts( $id ) {
	$GLOBALS['asked']++;
	return $GLOBALS['switch'] && isset( $GLOBALS['facts'][ $id ] ) ? $GLOBALS['facts'][ $id ] : null;
}
function fishotel_cleanroom_size_key( $v ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $v ) ), '-' ); }
$GLOBALS['titles'] = [
	'blue example tang'   => [ 101 ],
	'example firefish'    => [ 102 ],
	'example wrasse'      => [ 103 ],
	'sized example angel' => [ 104 ],
	'twin example goby'   => [ 107, 108 ],  // two fish with one name: cannot tell which
	'example coral frag'  => [ 109 ],       // not a fish
	'broken example fish' => [ 106 ],
	'example pair & goby' => [ 110 ],
];
$GLOBALS['queries'] = 0;
function get_posts( $args ) {
	$GLOBALS['queries']++;
	$key = strtolower( trim( preg_replace( '/\s+/', ' ', (string) ( $args['title'] ?? '' ) ) ) );
	return isset( $GLOBALS['titles'][ $key ] ) ? array_slice( $GLOBALS['titles'][ $key ], 0, (int) ( $args['numberposts'] ?? 5 ) ) : [];
}
function get_post_type( $id ) { return in_array( (int) $id, [ 201, 202 ], true ) ? 'product_variation' : 'product'; }
function fishotel_is_quarantined_fish( $id ) { return in_array( (int) $id, [ 101, 102, 103, 104, 106, 107, 108, 110 ], true ); }
function get_the_terms( $id, $tax ) { return in_array( (int) $id, [ 900, 901 ], true ) ? [ (object) [ 'slug' => 'invoices' ] ] : [ (object) [ 'slug' => 'quarantined-fish' ] ]; }

class WC_Data {}
class WC_Product extends WC_Data {
	public $id; public $name; public $type; public $parent; public $meta; public $desc; public $attrs;
	function __construct( $id, $name, $type = 'simple', $parent = 0, $meta = [], $desc = '', $attrs = [] ) { $this->id = $id; $this->name = $name; $this->type = $type; $this->parent = $parent; $this->meta = $meta; $this->desc = $desc; $this->attrs = $attrs; }
	function get_id() { return $this->id; }
	function get_name() { return $this->name; }
	function is_type( $t ) { return $this->type === $t; }
	function get_parent_id() { return $this->parent; }
	function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
	function get_description() { return $this->desc; }
	function get_attributes() { return $this->attrs; }
}
$GLOBALS['products'] = [
	900 => new WC_Product( 900, 'exhandle Invoice (11/20/26)', 'simple', 0, [], "<ul>\n<li>Blue Example Tang x1 — \$90</li>\n<li>Example Firefish x2 — \$12</li>\n<li>Example Wrasse x1 — \$82</li>\n<li>Invented Basslet x1 — \$15</li>\n<li>Credit: lost fish — -\$34</li>\n</ul>" ),
	201 => new WC_Product( 201, 'Sized Example Angel - 1-2"', 'variation', 104, [], '', [ 'pa_size' => '1-2' ] ),
	202 => new WC_Product( 202, 'Sized Example Angel - 2-3.5"', 'variation', 104, [], '', [ 'pa_size' => '2-3-5' ] ),
	104 => new WC_Product( 104, 'Sized Example Angel', 'variable' ),
	101 => new WC_Product( 101, 'Blue Example Tang' ),
	901 => new WC_Product( 901, 'examp Invoice (11/21/26)', 'simple', 0, [], "<ul>\n<li>Example Pair &amp; Goby x1 — \$20</li>\n</ul>" ),
];
function wc_get_product( $id ) { return $GLOBALS['products'][ (int) $id ] ?? null; }
class WC_Order_Item extends WC_Data {
	public $id; public $name; public $pid; public $vid; public $meta;
	function __construct( $id, $name, $pid = 0, $vid = 0, $meta = [] ) { $this->id = $id; $this->name = $name; $this->pid = $pid; $this->vid = $vid; $this->meta = $meta; }
	function get_id() { return $this->id; }
	function get_name() { return $this->name; }
	function get_product_id() { return $this->pid; }
	function get_variation_id() { return $this->vid; }
	function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
}
class WC_Order_Item_Product extends WC_Order_Item {}
class WC_Order { public $items = []; function get_item( $id ) { return $this->items[ $id ] ?? false; } }

$root = dirname( __DIR__ );
require_once $root . '/inc/us-dates.php';
require_once $root . '/inc/qt-record.php';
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
$Q = 'FisHotel_QT_Record';
check( 'FisHotel_QT_Record::answer(), ::available() and ::forget() (the one door to Misc)', method_exists( $Q, 'answer' ) && method_exists( $Q, 'available' ) && method_exists( $Q, 'forget' ) );

$today = '2026-11-28';
echo "the words, pure\n";
$l = $D::lines_for( $GLOBALS['facts'][101], '', $today );
check( 'released: check-in day and release day', [ [ 'Checked in', '2026-10-30' ], [ 'Released', '2026-11-27' ] ] === $l, j( $l ) );
check( 'as text, MM-DD-YY', 'Checked in 10-30-26 · Released 11-27-26' === $D::text( $l ), $D::text( $l ) );
check( 'as HTML', '<span class="fh-inv-qt"><span class="fh-inv-qt__k">Checked in</span> <span class="fh-inv-qt__d">10-30-26</span> · <span class="fh-inv-qt__k">Released</span> <span class="fh-inv-qt__d">11-27-26</span></span>' === $D::html( $l ), $D::html( $l ) );
$l = $D::lines_for( $GLOBALS['facts'][102], '', $today );
check( 'in observation: "Expected release"', 'Checked in 11-07-26 · Expected release 12-05-26' === $D::text( (array) $l ), j( $l ) );
check( 'in a QT tank (no dates in the record): nothing', null === $D::lines_for( $GLOBALS['facts'][103], '', $today ) );
foreach ( [ 'waiting', 'mixed' ] as $s ) {
	check( "$s: nothing", null === $D::lines_for( [ 'all' => [ 'state' => $s, 'checkin_from' => null, 'checkin_to' => null, 'release_from' => null, 'release_to' => null ], 'sizes' => [], 'unsized' => false ], '', $today ) );
}
check( 'no record: nothing', null === $D::lines_for( null, '', $today ) );
check( 'a record outside the contract: nothing', null === $D::lines_for( $GLOBALS['facts'][106], '', $today ) );
$l = $D::lines_for( $GLOBALS['facts'][104], '', $today );
check( 'no size on the line, sizes on different days: the whole product, no false single day', 'Checked in on different days · All released by 11-27-26' === $D::text( (array) $l ), j( $l ) );
check( 'the line\'s own size', 'Checked in 10-16-26 · Released 11-13-26' === $D::text( (array) $D::lines_for( $GLOBALS['facts'][104], '1-2', $today ) ) );
check( 'a size the record does not know: nothing', null === $D::lines_for( $GLOBALS['facts'][104], '5', $today ) );
$st = $GLOBALS['facts'][101]; $st['all']['release_to'] = '2026-12-20'; $st['all']['release_from'] = '2026-12-20';
check( 'a "released" day after today: nothing (FisHotel_QT_Record::clean())', null === $D::lines_for( $st, '', $today ) );
check( 'names compare without case, extra spaces or a different dash', $D::name_key( '  Blue  EXAMPLE   Tang ' ) === $D::name_key( 'blue example tang' ) );

echo "the invoice's own page: its list\n";
$list = "<ul><li>Blue Example Tang x1 — \$90</li><li>Invented Basslet x1 — \$15</li><li>Credit: lost fish — -\$34</li></ul>";
$got  = $D::annotate_list( $list, function ( $name ) { return 'Blue Example Tang' === $name ? '<span class="fh-inv-qt">D</span>' : ''; } );
check( 'a fish line gets its dates inside its own item; the others are untouched', "<ul><li>Blue Example Tang x1 — \$90 <span class=\"fh-inv-qt\">D</span></li><li>Invented Basslet x1 — \$15</li><li>Credit: lost fish — -\$34</li></ul>" === $got, $got );
check( 'no dates for any line: the same bytes', $list === $D::annotate_list( $list, function () { return ''; } ) );

echo "switch OFF (as on the live site today): nothing new anywhere, even with the invoice gate on\n";
$GLOBALS['switch'] = false;
$GLOBALS['gate']   = true;
$inv   = $GLOBALS['products'][900];
$rich  = "<ul><li>Blue Example Tang x1 — \$90</li><li>Example Firefish x2 — \$12</li></ul>";
check( 'invoice page: the description unchanged', $rich === $D::product_description( $rich, $inv ) );
check( 'cart / checkout: no row added', [ [ 'key' => 'Includes', 'value' => 'x' ] ] === $D::cart_item( [ [ 'key' => 'Includes', 'value' => 'x' ] ], [ 'data' => $inv ] ) );
$fish = new WC_Order_Item_Product( 11, 'Blue Example Tang', 0, 0, [ '_fh_invoice_fish' => 1, '_fh_invoice_product_id' => 900 ] );
check( 'order page / e-mail: nothing printed', '' === out( function () use ( $D, $fish ) { $D::order_item( 11, $fish, new WC_Order(), false ); } ) );
check( 'plain-text e-mail: nothing printed', '' === out( function () use ( $D, $fish ) { $D::order_item( 11, $fish, new WC_Order(), true ); } ) );
check( 'PDF invoice: nothing printed', '' === out( function () use ( $D, $fish ) { $D::pdf_item( 'invoice', [ 'item_id' => 11, 'item' => $fish ], new WC_Order() ); } ) );

echo "fish-page switch ON, invoice dates not turned on (the default while parked)\n";
$GLOBALS['gate'] = null;
check( 'the invoice dates have a gate of their own, off by default', method_exists( $D, 'enabled' ) && false === $D::enabled() );
check( '… a filter, never the fish-page switch alone', false !== strpos( (string) @file_get_contents( $file ), "apply_filters( 'fishotel_invoice_qt_dates', false )" ) );
$GLOBALS['switch']  = true;
$GLOBALS['asked']   = 0;
$GLOBALS['queries'] = 0;
$Q::forget();
$D::forget();
check( 'invoice page: the description unchanged', $rich === $D::product_description( $rich, $inv ) );
check( 'cart / checkout: no row added', [ [ 'key' => 'Includes', 'value' => 'x' ] ] === $D::cart_item( [ [ 'key' => 'Includes', 'value' => 'x' ] ], [ 'data' => $inv ] ) );
check( 'order page / e-mail: nothing printed', '' === out( function () use ( $D, $fish ) { $D::order_item( 11, $fish, new WC_Order(), false ); } ) );
check( 'plain-text e-mail: nothing printed', '' === out( function () use ( $D, $fish ) { $D::order_item( 11, $fish, new WC_Order(), true ); } ) );
check( 'PDF invoice: nothing printed', '' === out( function () use ( $D, $fish ) { $D::pdf_item( 'invoice', [ 'item_id' => 11, 'item' => $fish ], new WC_Order() ); } ) );
check( 'nothing looked up: no name search, no question to Misc', 0 === $GLOBALS['queries'] && 0 === $GLOBALS['asked'], $GLOBALS['queries'] . ' / ' . $GLOBALS['asked'] );

echo "switch ON and the invoice dates turned on (how it will look once Misc answers per line)\n";
$GLOBALS['gate'] = true;
$GLOBALS['switch'] = true;
$Q::forget();
$D::forget();
$html = $D::product_description( $rich, $inv );
check( 'invoice page: each fish line with its dates', "<ul><li>Blue Example Tang x1 — \$90 <span class=\"fh-inv-qt\"><span class=\"fh-inv-qt__k\">Checked in</span> <span class=\"fh-inv-qt__d\">10-30-26</span> · <span class=\"fh-inv-qt__k\">Released</span> <span class=\"fh-inv-qt__d\">11-27-26</span></span></li><li>Example Firefish x2 — \$12 <span class=\"fh-inv-qt\"><span class=\"fh-inv-qt__k\">Checked in</span> <span class=\"fh-inv-qt__d\">11-07-26</span> · <span class=\"fh-inv-qt__k\">Expected release</span> <span class=\"fh-inv-qt__d\">12-05-26</span></span></li></ul>" === $html, $html );
check( 'a page that is no invoice is never touched', $rich === $D::product_description( $rich, $GLOBALS['products'][101] ) );

$rows = $D::cart_item( [ [ 'key' => 'Includes', 'value' => 'x' ] ], [ 'data' => $inv ] );
check( 'cart / checkout: one "Quarantine dates" row after Includes', 2 === count( $rows ) && 'Quarantine dates' === $rows[1]['key'], j( $rows ) );
$v = $rows[1]['value'] ?? '';
check( '… naming each dated fish, one per line', false !== strpos( $v, '<span class="fh-inv-qt__name">Blue Example Tang</span> <span class="fh-inv-qt">' ) && false !== strpos( $v, '</span></span><span class="fh-inv-qt-line"><span class="fh-inv-qt__name">Example Firefish</span>' ), $v );
check( '… and no line for a fish without dates or without a product', false === strpos( $v, 'Wrasse' ) && false === strpos( $v, 'Basslet' ) && false === strpos( $v, 'Credit' ) );
$amp = $D::cart_item( [], [ 'data' => $GLOBALS['products'][901] ] );
check( 'a fish name is escaped in the cart row', isset( $amp[0]['value'] ) && false !== strpos( $amp[0]['value'], 'Example Pair &amp; Goby</span>' ) && false === strpos( $amp[0]['value'], 'Pair & Goby' ), j( $amp ) );
check( 'a cart line that is no invoice: untouched', [] === $D::cart_item( [], [ 'data' => $GLOBALS['products'][101] ] ) );

$page = out( function () use ( $D, $fish ) { $D::order_item( 11, $fish, new WC_Order(), false ); } );
check( 'order page: the dates under the fish line', '<div class="fh-inv-qt-line"><span class="fh-inv-qt"><span class="fh-inv-qt__k">Checked in</span> <span class="fh-inv-qt__d">10-30-26</span> · <span class="fh-inv-qt__k">Released</span> <span class="fh-inv-qt__d">11-27-26</span></span></div>' === $page, $page );
$GLOBALS['doing'] = [ 'woocommerce_email_order_details' ];
$mail = out( function () use ( $D, $fish ) { $D::order_item( 11, $fish, new WC_Order(), false ); } );
check( 'HTML e-mail: the same words, styled inline (e-mails carry no stylesheet)', false !== strpos( $mail, 'style="' ) && false !== strpos( $mail, '10-30-26' ) && false !== strpos( $mail, '11-27-26' ), $mail );
$plain = out( function () use ( $D, $fish ) { $D::order_item( 11, $fish, new WC_Order(), true ); } );
check( 'plain-text e-mail: one plain line', "\nChecked in 10-30-26 · Released 11-27-26" === $plain, j( $plain ) );
$GLOBALS['doing'] = [];
$GLOBALS['gate'] = null;
check( 'the gate off again: the order page prints nothing', '' === out( function () use ( $D, $fish ) { $D::order_item( 11, $fish, new WC_Order(), false ); } ) );
$GLOBALS['gate'] = true;

$sized = new WC_Order_Item_Product( 12, 'Sized Example Angel', 104, 201, [ '_fh_invoice_fish' => 1, '_fh_invoice_product_id' => 900 ] );
check( 'a line with a product and size of its own (written by the invoice\'s lines): that size\'s days', false !== strpos( out( function () use ( $D, $sized ) { $D::order_item( 12, $sized, new WC_Order(), true ); } ), 'Checked in 10-16-26 · Released 11-13-26' ) );

$plainfish = new WC_Order_Item_Product( 13, 'Blue Example Tang', 101, 0, [] );
check( 'an ordinary shop order line (no invoice): nothing — dates belong to invoices', '' === out( function () use ( $D, $plainfish ) { $D::order_item( 13, $plainfish, new WC_Order(), false ); } ) );
foreach ( [ 'Twin Example Goby' => 'two fish share the name', 'Example Coral Frag' => 'not a fish', 'Invented Basslet' => 'no product of that name', 'Example Wrasse' => 'in a QT tank: no dates' ] as $name => $why ) {
	$it = new WC_Order_Item_Product( 14, $name, 0, 0, [ '_fh_invoice_fish' => 1, '_fh_invoice_product_id' => 900 ] );
	check( "nothing for \"$name\" ($why)", '' === out( function () use ( $D, $it ) { $D::order_item( 14, $it, new WC_Order(), false ); } ) );
}

$kept = new WC_Order_Item_Product( 15, 'exhandle Invoice (11/20/26)', 900, 0, [ '_fh_invoice_product_id' => 900, '_fh_invoice_lines' => json_encode( [
	[ 'name' => 'Blue Example Tang', 'qty' => 1, 'price' => 90, 'kind' => 'fish', 'product_id' => 0 ],
	[ 'name' => 'Example Wrasse', 'qty' => 1, 'price' => 82, 'kind' => 'fish', 'product_id' => 0 ],
	[ 'name' => 'Credit: lost fish', 'qty' => 1, 'price' => -34, 'kind' => 'credit', 'product_id' => 0 ],
] ) ] );
$k = out( function () use ( $D, $kept ) { $D::order_item( 15, $kept, new WC_Order(), false ); } );
check( 'an invoice kept as one line: each dated fish named under it', false !== strpos( $k, '<span class="fh-inv-qt__name">Blue Example Tang</span>' ) && false === strpos( $k, 'Wrasse' ) && false === strpos( $k, 'Credit' ), $k );

$pdf = out( function () use ( $D, $fish ) { $D::pdf_item( 'invoice', [ 'item_id' => 11, 'item' => $fish ], new WC_Order() ); } );
check( 'PDF invoice: the dates under the fish line', false !== strpos( $pdf, 'Checked in 10-30-26 · Released 11-27-26' ), $pdf );
$o = new WC_Order(); $o->items[11] = $fish;
check( 'PDF invoice: the line found by its id when the plugin passes no object', false !== strpos( out( function () use ( $D, $o ) { $D::pdf_item( 'invoice', [ 'item_id' => 11 ], $o ); } ), '10-30-26' ) );
check( 'PDF packing slip: unchanged', '' === out( function () use ( $D, $fish ) { $D::pdf_item( 'packing-slip', [ 'item_id' => 11, 'item' => $fish ], new WC_Order() ); } ) );

echo "nothing private, one look-up per name\n";
$all = $v . $page . $mail . $pdf . $k;
check( 'only the state\'s days are shown: no tank, batch, supplier, cost, count', ! preg_match( '/tank|batch|supplier|cost|\$|group|count/i', strip_tags( $all ) ), strip_tags( $all ) );
$before = $GLOBALS['queries'];
out( function () use ( $D, $fish ) { $D::order_item( 11, $fish, new WC_Order(), false ); $D::order_item( 11, $fish, new WC_Order(), false ); } );
check( 'a name is looked up once per request', $GLOBALS['queries'] === $before );
$src = file_get_contents( $file );
check( 'Misc is reached only through FisHotel_QT_Record::answer()', false === strpos( $src, 'fishotel_cleanroom_public_facts(' ) && false !== strpos( $src, 'FisHotel_QT_Record::answer(' ) );
check( 'the module is loaded', false !== strpos( file_get_contents( $root . '/functions.php' ), "'/inc/invoice-qt-dates.php'" ) );
$pdp = file_get_contents( $root . '/woocommerce/single-product.php' );
check( '<span> is allowed in a description only when dates were added to it', 1 === preg_match( "/if \\( ! empty\\( \\\$pdp_desc_dated \\) \\) \\{\\s*\\\$pdp_rich_tags\\['span'\\]/", $pdp ) && 1 === substr_count( $pdp, "\$pdp_rich_tags['span']" ) );
check( 'the invoice page passes its description through product_description()', false !== strpos( $pdp, 'FisHotel_Invoice_QT_Dates::product_description( $pdp_desc_html, $product )' ) );

echo $failures ? "\n$failures FAILED\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
