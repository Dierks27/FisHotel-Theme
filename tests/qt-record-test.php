<?php
/**
 * Test for inc/qt-record.php — real quarantine dates on a fish page
 * (v1.32.0), and the observation words of the Coming Soon panel
 * (fishotel_cs_render_arrival_panel() in inc/coming-soon.php).
 *
 *  - clean(): only the keys of the contract are copied; one date that
 *    breaks a rule makes the whole answer null;
 *  - plan(): which box(es) a fish that can be bought prints — the 1.31.0
 *    box, no box, one green box, or one box per size that follows the pick;
 *  - the words: never more than one date on a line, never more than two
 *    lines; "Released" is the sale date; no size name without dates;
 *  - panel_plan() and the panel: "In Observation" only when the answer says
 *    so for this very moment; every other case prints the 1.31.0 panel byte
 *    for byte (a frozen copy of it is at the bottom of this file);
 *  - line_not_released(): the cart and checkout pill;
 *  - render() on fake products: Misc asked once, never for a product that
 *    cannot be bought; with Misc missing, nothing changes;
 *  - the source: the theme reaches Misc through one function in one file,
 *    adds nothing to the variations data or REST, and prints no class
 *    outside the list.
 *
 * No WordPress, no database, no clock: "today" is 11-28-26 and the site's
 * zone is America/Chicago. Every fish, size and date below is invented.
 *
 *   php tests/qt-record-test.php
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );

$NO_MISC = in_array( '--no-misc', $argv, true ); // the run without the Misc plugin (see the end)

$GLOBALS['now']   = gmmktime( 18, 0, 0, 11, 28, 2026 ); // 11-28-26, 12:00 noon in Chicago
$GLOBALS['zone']  = new DateTimeZone( 'America/Chicago' );
$GLOBALS['facts'] = [];
$GLOBALS['asks']  = [];
$GLOBALS['fish']  = [ 501, 502, 503, 504, 505, 506 ];
$GLOBALS['vars']  = [];

function add_action() {}
function add_filter() {}
function __( $t, $d = '' ) { return $t; }
function _n( $one, $many, $n, $d = '' ) { return 1 === (int) $n ? $one : $many; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $t ) { return (string) $t; }
function esc_html_e( $t, $d = '' ) { echo esc_html( $t ); }
function esc_html__( $t, $d = '' ) { return esc_html( $t ); }
function wp_kses_post( $t ) { return (string) $t; }
function wp_kses( $t, $allowed ) { return (string) $t; }
function home_url( $p = '' ) { return 'https://shop.example' . $p; }
function current_time( $type, $gmt = false ) { return $GLOBALS['now']; }
function wp_date( $format, $ts = null ) {
	$d = new DateTime( '@' . ( null === $ts ? $GLOBALS['now'] : (int) $ts ) );
	$d->setTimezone( $GLOBALS['zone'] );
	return $d->format( $format );
}
function sanitize_title( $t ) { return trim( preg_replace( '/[^a-z0-9_]+/', '-', strtolower( (string) $t ) ), '-' ); }
function wc_clean( $v ) { return is_string( $v ) ? trim( $v ) : $v; }
function wp_unslash( $v ) { return $v; }
function wc_attribute_label( $name ) { return 'pa_size' === $name ? 'Size' : ucfirst( (string) $name ); }
function taxonomy_exists( $t ) { return 'pa_size' === $t; }
function get_term_by( $field, $value, $tax ) {
	$names = [ '1-2' => '1–2"', '2-3' => '2–3"', '3-4' => '3–4"', 'medium' => 'Medium' ];
	return isset( $names[ $value ] ) ? (object) [ 'name' => $names[ $value ] ] : false;
}
function is_wp_error( $x ) { return false; }
function get_the_terms( $id, $tax ) {
	return in_array( (int) $id, $GLOBALS['fish'], true ) ? [ (object) [ 'slug' => 'quarantined-fish' ] ] : [ (object) [ 'slug' => 'medications' ] ];
}
function wp_list_pluck( $list, $field ) { return array_map( function ( $o ) use ( $field ) { return $o->$field; }, $list ); }
function get_post_meta( $id, $key, $single = false ) { return ''; }
function wc_get_product( $id ) { return isset( $GLOBALS['vars'][ $id ] ) ? $GLOBALS['vars'][ $id ] : false; }
class FisHotel_Admin_Settings {
	public static function get( $k ) {
		$v = [ 'fh_qt_line_1' => '14 days observation', 'fh_qt_line_2' => '+ 14 days treatment' ];
		return isset( $v[ $k ] ) ? $v[ $k ] : '';
	}
	public static function defaults() { return []; }
}
class WC_Product {
	public $id; public $type; public $in_stock = true; public $backorders = false;
	public $attrs = []; public $defaults = []; public $price = '<span class="amount">$64.00</span>';
	public function __construct( $id, $type = 'simple' ) { $this->id = $id; $this->type = $type; }
	public function get_id() { return $this->id; }
	public function is_type( $t ) { return $t === $this->type; }
	public function is_in_stock() { return $this->in_stock; }
	public function backorders_allowed() { return $this->backorders; }
	public function get_variation_attributes() { return $this->attrs; }
	public function get_variation_default_attribute( $name ) { return isset( $this->defaults[ $name ] ) ? $this->defaults[ $name ] : ''; }
	public function get_price_html() { return $this->price; }
	public function get_stock_quantity() { return 3; }
	public function get_children() { return []; }
	public function get_available_variations() { return []; }
	public function get_attributes() { return $this->attrs; }
}
if ( ! $NO_MISC ) {
	function fishotel_cleanroom_public_facts( $id ) {
		$GLOBALS['asks'][] = (int) $id;
		if ( isset( $GLOBALS['facts'][ $id ] ) && $GLOBALS['facts'][ $id ] instanceof Exception ) {
			throw $GLOBALS['facts'][ $id ];
		}
		return isset( $GLOBALS['facts'][ $id ] ) ? $GLOBALS['facts'][ $id ] : null;
	}
	function fishotel_cleanroom_size_key( $v ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( trim( (string) $v ) ) ), '-' ); }
	// Misc 0.46.28+: whether the quarantine dates are shown (the switch).
	$GLOBALS['dates_shown'] = true;
	function fishotel_cleanroom_dates_shown() { return $GLOBALS['dates_shown']; }
}

require_once dirname( __DIR__ ) . '/inc/us-dates.php';
require_once dirname( __DIR__ ) . '/inc/template-functions.php';
require_once dirname( __DIR__ ) . '/inc/coming-soon.php';
require_once dirname( __DIR__ ) . '/inc/qt-record.php';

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

$R     = 'FisHotel_QT_Record';
$TODAY = '2026-11-28';

/** One answer. */
function ans( $state, $c0 = null, $c1 = null, $r0 = null, $r1 = null ) {
	return [ 'state' => $state, 'checkin_from' => $c0, 'checkin_to' => null === $c1 ? $c0 : $c1, 'release_from' => $r0, 'release_to' => null === $r1 ? $r0 : $r1 ];
}
function rel( $c0, $r0, $c1 = null, $r1 = null ) { return ans( 'released', $c0, $c1, $r0, $r1 ); }
function bare( $state ) { return ans( $state ); }
function facts( $all, $sizes = [], $unsized = false ) { return [ 'all' => $all, 'sizes' => $sizes, 'unsized' => $unsized ]; }
function one_size( $extra = [] ) { return array_merge( [ 'buyable' => true, 'sized' => false, 'sizes' => [], 'dates_allowed' => true, 'picked' => '' ], $extra ); }
function sizes_page( $keys, $extra = [] ) {
	$labels = [ '1-2' => '1–2"', '2-3' => '2–3"', '3-4' => '3–4"', 'medium' => 'Medium' ];
	$sizes  = [];
	foreach ( $keys as $k ) {
		$sizes[] = [ 'key' => $k, 'value' => $k, 'tag' => 'Size ' . ( isset( $labels[ $k ] ) ? $labels[ $k ] : $k ) ];
	}
	return array_merge( one_size( [ 'sized' => true, 'sizes' => $sizes ] ), $extra );
}
/** A face's lines as words: "Checked in 2026-10-05 | Released 2026-11-03". */
function words( $face ) {
	return implode( ' | ', array_map( function ( $l ) { return $l[0] . ( null !== $l[1] ? ' ' . $l[1] : '' ); }, $face['lines'] ) );
}
/** The visible text of some HTML, tags dropped, spaces folded. */
function text( $html ) { return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) ); }
function badge131( $id ) { ob_start(); fishotel_render_purchase_badge( $id ); return ob_get_clean(); }
function forget() { $p = new ReflectionProperty( 'FisHotel_QT_Record', 'asked' ); $p->setAccessible( true ); $p->setValue( null, [] ); $GLOBALS['asks'] = []; }

if ( $NO_MISC ) {
	// ── Without the Misc plugin (run by the main test below) ─────────────
	$p = new WC_Product( 501 );
	check( 'no Misc: the buy box is the 1.31.0 box (render() gives null)', null === $R::render( $p, [], false ) );
	check( 'no Misc: the panel is the 1.31.0 panel', null === $R::panel( 501, gmmktime( 15, 0, 0, 12, 5, 2026 ) ) );
	check( 'no Misc: every cart line keeps its pill', false === $R::line_not_released( 501, 0 ) );
	exit( $failures ? 1 : 0 );
}

// ── 1, 4, 5, 6, 16, 17: clean() ──────────────────────────────────────────
echo "clean(): the allow-list and the date rules\n";
check( '1 no answer, null, or no "all": today', 'today' === $R::plan( null, one_size(), $TODAY )['shape'] && 'today' === $R::plan( [], one_size(), $TODAY )['shape'] && 'today' === $R::plan( [ 'sizes' => [] ], one_size(), $TODAY )['shape'] );
check( '4 released with no check-in: dropped', null === $R::clean( facts( ans( 'released', null, null, '2026-11-03' ) ), $TODAY ) );
check( '5 released with no release day: dropped', null === $R::clean( facts( ans( 'released', '2026-10-05' ) ), $TODAY ) );
check( '6 mixed: today', 'today' === $R::plan( facts( bare( 'mixed' ) ), one_size(), $TODAY )['shape'] );

$dirty = facts( array_merge( rel( '2026-10-05', '2026-11-03' ), [ 'tank' => 'Room B / T-12', 'qty_live' => 31, 'stay_id' => 9001, 'live_total' => 37, 'supplier' => 'Coral Coast Imports', 'reason' => 'checked', 'cleared_date' => '2026-10-19', 'sale_ready_date' => '2026-11-03', 'sale_date_source' => 'own' ] ), [ 'medium' => array_merge( rel( '2026-10-05', '2026-11-03' ), [ 'tank' => 'T-12' ] ) ] );
$dirty['tank']     = 'Room B';
$dirty['groups']   = [ 9001 ];
$dirty['unsized']  = 'yes';
$c = $R::clean( $dirty, $TODAY );
check( '16 only the contract keys, at every level', [ 'all', 'sizes', 'unsized' ] === array_keys( $c ) && $R::KEYS === array_keys( $c['all'] ) && $R::KEYS === array_keys( $c['sizes']['medium'] ), j( $c ) );
check( '16 nothing private survives', false === strpos( j( $c ), 'Room' ) && false === strpos( j( $c ), 'Coral' ) && false === strpos( j( $c ), '9001' ) && false === strpos( j( $c ), '2026-10-19' ) && false === strpos( j( $c ), '31' ) );
check( '16 "unsized" is true only for a real true', false === $c['unsized'] && true === $R::clean( facts( bare( 'mixed' ), [], true ), $TODAY )['unsized'] );

$bad = [
	'not YYYY-MM-DD'                          => rel( '10-05-26', '2026-11-03' ),
	'not a real day (11-31)'                  => rel( '2026-10-05', '2026-11-31' ),
	'only checkin_from'                       => [ 'state' => 'released', 'checkin_from' => '2026-10-05', 'checkin_to' => null, 'release_from' => '2026-11-03', 'release_to' => '2026-11-03' ],
	'only release_to'                         => [ 'state' => 'released', 'checkin_from' => '2026-10-05', 'checkin_to' => '2026-10-05', 'release_from' => null, 'release_to' => '2026-11-03' ],
	'_from after _to'                         => rel( '2026-10-09', '2026-11-08', '2026-10-05' ),
	'a check-in after today'                  => ans( 'observation', '2026-11-29', null, '2026-12-28' ),
	'released: release day after today'       => rel( '2026-10-05', '2026-11-29' ),
	'released: 27 days after check-in'        => rel( '2026-10-05', '2026-11-01' ),
	'observation: no check-in'                => ans( 'observation', null, null, '2026-12-05' ),
	'observation: no release day'             => ans( 'observation', '2026-11-07' ),
	'observation: release before today'       => ans( 'observation', '2026-10-01', null, '2026-11-27' ),
	'observation: 15 days ahead'              => ans( 'observation', '2026-11-07', null, '2026-12-13' ),
	'observation: two release days'           => ans( 'observation', '2026-11-07', null, '2026-12-05', '2026-12-06' ),
	'observation: 27 days after checkin_to'   => ans( 'observation', '2026-11-01', '2026-11-09', '2026-12-05' ),
	'a date on in_quarantine'                 => ans( 'in_quarantine', '2026-11-07' ),
	'a date on waiting'                       => ans( 'waiting', null, null, '2026-12-05' ),
	'a date on mixed'                         => ans( 'mixed', '2026-11-07' ),
	'a state not on the list'                 => [ 'state' => 'cleared' ],
	'a number as a date'                      => rel( 20261005, '2026-11-03' ),
];
foreach ( $bad as $why => $answer ) {
	check( "17 null: $why", null === $R::clean( facts( $answer ), $TODAY ) );
	check( "17 null in a size too: $why", null === $R::clean( facts( rel( '2026-10-05', '2026-11-03' ), [ 'medium' => $answer ] ), $TODAY ) );
}
check( '17 released 28 days after check-in passes', null !== $R::clean( facts( rel( '2026-10-06', '2026-11-03' ) ), $TODAY ) );
check( '17 observation today and 14 days ahead pass', null !== $R::clean( facts( ans( 'observation', '2026-10-30', null, '2026-11-28' ) ), $TODAY ) && null !== $R::clean( facts( ans( 'observation', '2026-11-14', null, '2026-12-12' ) ), $TODAY ) );
$k = $R::clean( facts( bare( 'mixed' ), [ 'Medium' => bare( 'waiting' ), '1/2' => bare( 'waiting' ), 'ok-1' => bare( 'mixed' ) ] ), $TODAY );
check( '17 a size key that is not [a-z0-9-]+ is dropped', [ 'ok-1' ] === array_keys( $k['sizes'] ), j( $k ) );

// ── 2, 3, 7: one-size fish ───────────────────────────────────────────────
echo "plan(): a one-size fish\n";
$p = $R::plan( facts( rel( '2026-10-05', '2026-11-03' ) ), one_size(), $TODAY );
check( '2 released: one box, "Received" + "Finished QT" (the owner\'s words), no size name', 'one' === $p['shape'] && 'Received 2026-10-05 | Finished QT 2026-11-03' === words( $p['face'] ) && '' === $p['face']['tag'], j( $p ) );
$html = $R::face_html( $p['face'], false );
check( '2 the days are written MM-DD-YY in <time datetime="Y-m-d">', false !== strpos( $html, '<span class="fh-qt-cert__k">Received</span> <time datetime="2026-10-05">10-05-26</time><br>' ) && false !== strpos( $html, '<span class="fh-qt-cert__k">Finished QT</span> <time datetime="2026-11-03">11-03-26</time>' ), $html );
check( '2 the 1.31.0 header (no size name)', false !== strpos( $html, '<div class="fh-qt-cert__header">' ) && false === strpos( $html, '--sized' ) && false === strpos( $html, '__titles' ) && 'Quarantine Complete Received 10-05-26 Finished QT 11-03-26' === text( str_replace( '&#10003;', '', $html ) ), text( $html ) );

$p = $R::plan( facts( rel( '2026-10-01', '2026-11-03', '2026-10-09', '2026-11-08' ) ), one_size(), $TODAY );
check( '3 different check-ins and sale days: "Received on different days" / "All finished QT by" the later', 'Received on different days | All finished QT by 2026-11-08' === words( $p['face'] ), words( $p['face'] ) );
$p = $R::plan( facts( rel( '2026-10-01', '2026-11-03', '2026-10-01', '2026-11-08' ) ), one_size(), $TODAY );
check( '3 same check-in, different sale days: "Received <day>" / "All finished QT by <later>"', 'Received 2026-10-01 | All finished QT by 2026-11-08' === words( $p['face'] ) );
$p = $R::plan( facts( rel( '2026-10-01', '2026-11-08', '2026-10-09', '2026-11-08' ) ), one_size(), $TODAY );
check( '3 different check-ins, same sale day: "Received on different days" / "Finished QT <day>"', 'Received on different days | Finished QT 2026-11-08' === words( $p['face'] ) );
$most = 0;
foreach ( [ rel( '2026-10-01', '2026-11-03', '2026-10-09', '2026-11-08' ), rel( '2026-10-01', '2026-11-03' ), rel( '2026-10-01', '2026-11-08', '2026-10-09' ) ] as $a ) {
	$h = $R::face_html( $R::plan( facts( $a ), one_size(), $TODAY )['face'], false );
	preg_match( '~<div class="fh-qt-cert__protocol">(.*?)</div>~s', $h, $m );
	foreach ( explode( '<br>', $m[1] ) as $line ) { $most = max( $most, substr_count( $line, '<time' ) ); }
	check( '3 no box has more than two lines', substr_count( $m[1], '<br>' ) <= 1 );
}
check( '3 no line holds two dates', 1 === $most );
foreach ( [ 'in_quarantine', 'waiting', 'observation' ] as $st ) {
	$a = 'observation' === $st ? ans( 'observation', '2026-11-07', null, '2026-12-05' ) : bare( $st );
	check( "7/66 $st on a one-size fish: no box", 'none' === $R::plan( facts( $a ), one_size(), $TODAY )['shape'] );
	check( "7/67 $st with backorders on: still no box", 'none' === $R::plan( facts( $a ), one_size( [ 'dates_allowed' => false ] ), $TODAY )['shape'] );
}
check( '15 backorders on with a released answer: today', 'today' === $R::plan( facts( rel( '2026-10-05', '2026-11-03' ) ), one_size( [ 'dates_allowed' => false ] ), $TODAY )['shape'] );
check( '15 not buyable: today', 'today' === $R::plan( facts( rel( '2026-10-05', '2026-11-03' ) ), one_size( [ 'buyable' => false ] ), $TODAY )['shape'] );

// ── 8–14: fish with sizes ────────────────────────────────────────────────
echo "plan(): a fish with sizes\n";
$three = facts( rel( '2026-10-02', '2026-11-27', '2026-10-30' ), [ '1-2' => rel( '2026-10-02', '2026-11-13' ), '2-3' => rel( '2026-10-16', '2026-11-20' ), '3-4' => rel( '2026-10-30', '2026-11-27' ) ] );
$p = $R::plan( $three, sizes_page( [ '1-2', '2-3', '3-4' ] ), $TODAY );
check( '8 three released sizes, different days: follow with four boxes', 'follow' === $p['shape'] && 4 === count( $p['faces'] ), j( $p ) );
check( '8 the first: key "", no size name, "Every size finished QT by" the latest, "Pick a size to see its dates"', '' === $p['faces'][0]['key'] && '' === $p['faces'][0]['tag'] && 'Every size finished QT by 2026-11-27 | Pick a size to see its dates' === words( $p['faces'][0] ) );
check( '8 then one box per size with its name and dates', 'Size 1–2"' === $p['faces'][1]['tag'] && 'Received 2026-10-02 | Finished QT 2026-11-13' === words( $p['faces'][1] ) && '3-4' === $p['faces'][3]['key'] );
check( '19 nothing picked: the first box is current, exactly one', true === $p['faces'][0]['current'] && 1 === count( array_filter( array_column( $p['faces'], 'current' ) ) ) );
$p = $R::plan( $three, sizes_page( [ '1-2', '2-3', '3-4' ], [ 'picked' => '2-3' ] ), $TODAY );
check( '19 opened on 2–3": its box is current, exactly one', true === $p['faces'][2]['current'] && 1 === count( array_filter( array_column( $p['faces'], 'current' ) ) ) );

$same = facts( rel( '2026-10-02', '2026-11-13' ), [ '1-2' => rel( '2026-10-02', '2026-11-13' ), '2-3' => rel( '2026-10-02', '2026-11-13' ), '3-4' => rel( '2026-10-02', '2026-11-13' ) ] );
$p = $R::plan( $same, sizes_page( [ '1-2', '2-3', '3-4' ] ), $TODAY );
check( '9 same lines for every size: one box, name "All sizes"', 'one' === $p['shape'] && 'All sizes' === $p['face']['tag'] && 'Received 2026-10-02 | Finished QT 2026-11-13' === words( $p['face'] ) );

$two_r = facts( bare( 'mixed' ), [ '1-2' => rel( '2026-10-02', '2026-11-13' ), '2-3' => rel( '2026-10-16', '2026-11-20' ) ] );
$p = $R::plan( $two_r, sizes_page( [ '1-2', '2-3', '3-4' ] ), $TODAY );
check( '10 two released and one with no answer: follow, three boxes, the first is today\'s', 'follow' === $p['shape'] && 3 === count( $p['faces'] ) && 'today' === $p['faces'][0]['look'] && [ '', '1-2', '2-3' ] === array_column( $p['faces'], 'key' ), j( $p ) );
$p = $R::plan( $two_r, sizes_page( [ '1-2', '2-3', '3-4' ], [ 'picked' => '3-4' ] ), $TODAY );
check( '10 opened on the size with no answer: the first (today\'s) box is current', true === $p['faces'][0]['current'] );

foreach ( [ 'in_quarantine' => bare( 'in_quarantine' ), 'waiting' => bare( 'waiting' ), 'observation' => ans( 'observation', '2026-11-07', null, '2026-12-05' ) ] as $st => $a ) {
	$f = facts( bare( 'mixed' ), [ '1-2' => rel( '2026-10-02', '2026-11-13' ), '2-3' => $a ] );
	check( "12 one size $st: no box", 'none' === $R::plan( $f, sizes_page( [ '1-2', '2-3' ] ), $TODAY )['shape'] );
	check( "12 one size $st, backorders on: no box", 'none' === $R::plan( $f, sizes_page( [ '1-2', '2-3' ], [ 'dates_allowed' => false ] ), $TODAY )['shape'] );
	check( "12 the $st size is out of stock (not on the page): it does not count", 'one' === $R::plan( $f, sizes_page( [ '1-2' ] ), $TODAY )['shape'] );
}
$p = $R::plan( facts( rel( '2026-10-02', '2026-11-13' ), [ 'medium' => rel( '2026-10-02', '2026-11-13' ) ] ), sizes_page( [ 'medium' ] ), $TODAY );
check( '13 one size in stock, released: one box named "Size Medium"', 'one' === $p['shape'] && 'Size Medium' === $p['face']['tag'] );
$html = $R::face_html( $p['face'], false );
check( '13 the sized header', false !== strpos( $html, '<div class="fh-qt-cert__header fh-qt-cert__header--sized">' ) && false !== strpos( $html, '<span class="fh-qt-cert__for">Size Medium</span>' ) && false === strpos( $html, 'data-fh-qt-face' ) );
check( '13 one size in stock, no answer: today', 'today' === $R::plan( facts( bare( 'mixed' ) ), sizes_page( [ 'medium' ] ), $TODAY )['shape'] );
check( 'all sizes with no answer: today', 'today' === $R::plan( facts( bare( 'mixed' ), [] ), sizes_page( [ '1-2', '2-3' ] ), $TODAY )['shape'] );

$uns = facts( bare( 'mixed' ), [ '1-2' => rel( '2026-10-02', '2026-11-13' ), '2-3' => rel( '2026-10-02', '2026-11-13' ) ], true );
check( '14 unsized: today, the per-size answers ignored', 'today' === $R::plan( $uns, sizes_page( [ '1-2', '2-3' ] ), $TODAY )['shape'] );
foreach ( [ 'in_quarantine', 'waiting' ] as $st ) {
	check( "14 unsized with all $st: no box", 'none' === $R::plan( facts( bare( $st ), [], true ), sizes_page( [ '1-2', '2-3' ] ), $TODAY )['shape'] );
}
check( '14 unsized with all observation: no box', 'none' === $R::plan( facts( ans( 'observation', '2026-11-07', null, '2026-12-05' ), [], true ), sizes_page( [ '1-2', '2-3' ] ), $TODAY )['shape'] );
check( 'a variable fish whose sizes are "any": the whole-product answer', 'one' === $R::plan( facts( rel( '2026-10-05', '2026-11-03' ) ), one_size(), $TODAY )['shape'] );
check( 'backorders on: R counts as U, the sizes give today', 'today' === $R::plan( $three, sizes_page( [ '1-2', '2-3', '3-4' ], [ 'dates_allowed' => false ] ), $TODAY )['shape'] );

// ── 11: no box without dates carries a size name ─────────────────────────
echo "no size name without dates; the 1.31.0 box byte for byte\n";
$cases = [ $three, $two_r, $same, $uns, facts( rel( '2026-10-05', '2026-11-03' ) ), facts( bare( 'mixed' ) ) ];
$named_without_dates = 0;
foreach ( $cases as $f ) {
	foreach ( [ sizes_page( [ '1-2', '2-3', '3-4' ] ), one_size() ] as $pg ) {
		$p = $R::plan( $f, $pg, $TODAY );
		$fs = 'follow' === $p['shape'] ? $p['faces'] : ( 'one' === $p['shape'] ? [ $p['face'] ] : [] );
		foreach ( $fs as $face ) {
			$dated = false;
			foreach ( $face['lines'] as $l ) { $dated = $dated || null !== $l[1]; }
			if ( '' !== $face['tag'] && ( ! $dated || 'today' === $face['look'] ) ) { $named_without_dates++; }
		}
	}
}
check( '11 no box without dates carries a size name, in any plan', 0 === $named_without_dates );

// ── render() on fake products ────────────────────────────────────────────
echo "render(): the page\n";
$simple = new WC_Product( 501 );
forget();
$GLOBALS['facts'][501] = facts( rel( '2026-10-05', '2026-11-03' ) );
$out = $R::render( $simple, [], false );
check( 'a one-size released fish: the green box', is_string( $out ) && false !== strpos( $out, 'Finished QT</span> <time datetime="2026-11-03">11-03-26</time>' ) );
check( 'Misc asked once per page', [ 501 ] === $GLOBALS['asks'] && null !== $R::render( $simple, [], false ) && [ 501 ] === $GLOBALS['asks'] );
forget();
$GLOBALS['facts'][501] = null;
check( '18 null answer: render() gives null (the template prints the 1.31.0 box)', null === $R::render( $simple, [], false ) );
forget();
$GLOBALS['facts'][501] = new Exception( 'boom' );
check( 'Misc throws: the 1.31.0 box', null === $R::render( $simple, [], false ) );
forget();
$GLOBALS['facts'][501] = facts( bare( 'waiting' ) );
check( '66 buyable, not released: no box at all ("")', '' === $R::render( $simple, [], false ) );
forget();
check( '15 cannot be bought: the 1.31.0 box, Misc not asked', null === $R::render( $simple, [], true ) && [] === $GLOBALS['asks'] );
$sold = new WC_Product( 501 ); $sold->in_stock = false;
check( '15 sold out: the 1.31.0 box, Misc not asked', null === $R::render( $sold, [], false ) && [] === $GLOBALS['asks'] );
$var = new WC_Product( 502, 'variable' );
$var->attrs = [ 'pa_size' => [ '1-2', '2-3', '3-4' ] ];
check( '15 a variable fish with no size in stock: the 1.31.0 box, Misc not asked', null === $R::render( $var, [], false ) && [] === $GLOBALS['asks'] );
$vdata = [
	[ 'variation_id' => 601, 'attributes' => [ 'attribute_pa_size' => '1-2' ], 'is_in_stock' => true, 'backorders_allowed' => false ],
	[ 'variation_id' => 602, 'attributes' => [ 'attribute_pa_size' => '2-3' ], 'is_in_stock' => true, 'backorders_allowed' => false ],
	[ 'variation_id' => 603, 'attributes' => [ 'attribute_pa_size' => '3-4' ], 'is_in_stock' => true, 'backorders_allowed' => false ],
];
forget();
$GLOBALS['facts'][502] = $three;
$out = $R::render( $var, $vdata, false );
check( 'three sizes: the follow wrapper names the size select', 0 === strpos( trim( $out ), '<div class="fh-qt-follow" data-fh-qt-follow data-fh-qt-attr="attribute_pa_size">' ), substr( $out, 0, 160 ) );
check( 'three sizes: one face per size, keyed by the size button\'s value', 1 === substr_count( $out, 'data-fh-qt-face=""' ) && 1 === substr_count( $out, 'data-fh-qt-face="1-2"' ) && 1 === substr_count( $out, 'data-fh-qt-face="3-4"' ) );
check( '19 exactly one is-current, on the first box', 1 === substr_count( $out, 'is-current' ) && false !== strpos( $out, '<div class="fh-qt-cert is-current" data-fh-qt-face="">' ) );
check( 'the size name as the button shows it', false !== strpos( $out, '<span class="fh-qt-cert__for">Size 2–3&quot;</span>' ) );
$_REQUEST['attribute_pa_size'] = '3-4';
forget();
$out = $R::render( $var, $vdata, false );
check( '19 ?attribute_pa_size=3-4: that box is current, exactly one', 1 === substr_count( $out, 'is-current' ) && false !== strpos( $out, '<div class="fh-qt-cert is-current" data-fh-qt-face="3-4">' ) );
unset( $_REQUEST['attribute_pa_size'] );
$var->defaults = [ 'pa_size' => '2-3' ];
forget();
$out = $R::render( $var, $vdata, false );
check( '19 the default size: that box is current', false !== strpos( $out, '<div class="fh-qt-cert is-current" data-fh-qt-face="2-3">' ) );
$var->defaults = [];
forget();
$GLOBALS['facts'][502] = $two_r;
$out = $R::render( $var, $vdata, false );
$first = substr( $out, strpos( $out, '<div class="fh-qt-cert is-current" data-fh-qt-face="">' ) );
$first = substr( $first, 0, strpos( $first, '</div>' . "\n    " ) );
$b131  = badge131( 502 );
check( '11/18 the first box is today\'s: the bytes of fishotel_render_purchase_badge() but its opening tag',
	false !== strpos( $out, str_replace( '<div class="fh-qt-cert">', '<div class="fh-qt-cert is-current" data-fh-qt-face="">', $b131 ) ) && 1 === substr_count( $b131, '<div class="fh-qt-cert">' ), $out );
check( '11 today\'s box carries no size name', false === strpos( $first, 'fh-qt-cert__for' ) );
$vback = $vdata; $vback[1]['backorders_allowed'] = true;
forget();
$GLOBALS['facts'][502] = $three;
check( 'one size with backorders: today', null === $R::render( $var, $vback, false ) );
$any = $vdata; $any[2]['attributes']['attribute_pa_size'] = '';
forget();
$GLOBALS['facts'][502] = facts( rel( '2026-10-05', '2026-11-03' ), [ '1-2' => bare( 'waiting' ) ] );
$out = $R::render( $var, $any, false );
check( 'a size set to "any": the whole-product answer, no size name', is_string( $out ) && false !== strpos( $out, 'Finished QT' ) && false === strpos( $out, 'fh-qt-cert__for' ) );
forget();
$GLOBALS['facts'][502] = facts( rel( '2026-10-05', '2026-11-03' ), [ '1-2' => rel( '2026-10-05', '2026-11-03' ) ] );
$out = $R::render( $var, [ $vdata[0] ], false );
check( 'one size in stock: its own box, no wrapper', false === strpos( $out, 'fh-qt-follow' ) && false !== strpos( $out, 'Size 1–2&quot;' ) );

// ── 20, 25, 67: the cart pill ────────────────────────────────────────────
echo "line_not_released(): the cart and checkout pill\n";
$v601 = new WC_Product( 601, 'variation' ); $v601->attrs = [ 'pa_size' => '1-2' ];
$v602 = new WC_Product( 602, 'variation' ); $v602->attrs = [ 'pa_size' => '2-3' ];
$GLOBALS['vars'] = [ 601 => $v601, 602 => $v602 ];
forget();
$GLOBALS['facts'][502] = facts( bare( 'waiting' ), [ '1-2' => rel( '2026-10-02', '2026-11-13' ), '2-3' => bare( 'in_quarantine' ) ] );
check( '20 the line\'s own size in_quarantine: no pill', true === $R::line_not_released( 502, 602 ) );
check( '20 the line\'s own size released: the pill', false === $R::line_not_released( 502, 601 ) );
forget();
$GLOBALS['facts'][502] = facts( bare( 'waiting' ), [ '1-2' => rel( '2026-10-02', '2026-11-13' ) ], true );
check( '20 unsized: the whole product decides (waiting: no pill)', true === $R::line_not_released( 502, 601 ) );
foreach ( [ 'in_quarantine' => bare( 'in_quarantine' ), 'waiting' => bare( 'waiting' ), 'observation' => ans( 'observation', '2026-11-07', null, '2026-12-05' ) ] as $st => $a ) {
	forget();
	$GLOBALS['facts'][501] = facts( $a );
	check( "20/67 a one-size fish $st: no pill", true === $R::line_not_released( 501, 0 ) );
}
foreach ( [ 'released' => rel( '2026-10-05', '2026-11-03' ), 'mixed' => bare( 'mixed' ) ] as $st => $a ) {
	forget();
	$GLOBALS['facts'][501] = facts( $a );
	check( "20 $st: the pill", false === $R::line_not_released( 501, 0 ) );
}
forget();
$GLOBALS['facts'][501] = null;
check( '20 no answer (Misc off, switch off): the pill', false === $R::line_not_released( 501, 0 ) );
forget();
$GLOBALS['facts'][501] = facts( ans( 'waiting', '2026-11-07' ) );
check( '20 an answer that fails clean(): the pill', false === $R::line_not_released( 501, 0 ) );

// Review of 1.35.0, finding 4: the pill's words follow the switch, and a sticker is no fish.
echo "cart_pill(): the words of the cart and checkout pill\n";
check( 'cart_pill() exists', method_exists( $R, 'cart_pill' ) );
if ( method_exists( $R, 'cart_pill' ) ) {
	forget();
	$GLOBALS['facts'][501] = facts( rel( '2026-10-05', '2026-11-03' ) );
	$GLOBALS['dates_shown'] = true;
	check( 'dates shown: a ready fish says "Finished QT"', 'Finished QT' === $R::cart_pill( 501, [ 'variation_id' => 0 ] ) );
	check( 'dates shown: a free sticker line gets no pill (it is no fish)', '' === $R::cart_pill( 501, [ 'variation_id' => 0, 'fh_sticker' => 'free' ] ) );
	check( 'dates shown: not a quarantined fish (dry goods): no pill', '' === $R::cart_pill( 777, [] ) );
	forget();
	$GLOBALS['facts'][501] = facts( bare( 'in_quarantine' ) );
	check( 'dates shown: a fish still in QT: no pill', '' === $R::cart_pill( 501, [] ) );
	forget();
	$GLOBALS['facts'][501] = null;
	$GLOBALS['dates_shown'] = false;
	check( 'switch off: "QT Complete", as before 1.35.0', 'QT Complete' === $R::cart_pill( 501, [] ) );
	check( 'switch off: the sticker line keeps its old pill too (the site exactly as before)', 'QT Complete' === $R::cart_pill( 501, [ 'fh_sticker' => 'free' ] ) );
	$GLOBALS['dates_shown'] = true;
}

// ── 63, 64, 65, 68: the Coming Soon panel ────────────────────────────────
echo "the Coming Soon panel\n";
$moment = gmmktime( 15, 0, 0, 12, 5, 2026 ); // Sat 12-05-26 9:00 AM CST
$cs     = new WC_Product( 503 );
$obsf   = facts( ans( 'observation', '2026-11-07', null, '2026-12-05' ) );
function panel_now( $product, $ts, $obs ) { ob_start(); fishotel_cs_render_arrival_panel( $product, $ts, $obs ); return ob_get_clean(); }
function panel_131( $product, $ts ) { ob_start(); fishotel_cs_render_arrival_panel_131( $product, $ts ); return ob_get_clean(); }
// The owner's words since 1.35.0 (review finding 5): no customer reads "release", so the one 1.31.0 phrase that
// said it reads "available when ready"; every other byte of the 1.31.0 panel stays.
function panel_131w( $product, $ts ) { return str_replace( 'available at release', 'available when ready', panel_131( $product, $ts ) ); }
forget();
$GLOBALS['facts'][503] = $obsf;
$obs = $R::panel( 503, $moment );
check( 'panel_plan(): observation on the moment\'s day gives the check-in line', is_array( $obs ) && '<span class="fh-arrival-panel__k">Received</span> <time datetime="2026-11-07">11-07-26</time>' === $obs['checkin_line'], j( $obs ) );
$html = panel_now( $cs, $moment, $obs );
$t    = text( $html );
$order = [ 'In Observation', 'Received 11-07-26', 'Finished QT', 'Sat 12-05-26 · 9:00 AM CST', 'Days', 'Notify Me When Ready' ];
$pos = -1; $in_order = true;
foreach ( $order as $w ) { $at = strpos( $t, $w ); $in_order = $in_order && false !== $at && $at > $pos; $pos = false === $at ? $pos : $at; }
check( '63 in this order: In Observation, Received 11-07-26, Finished QT, Sat 12-05-26 · 9:00 AM CST, the countdown, Notify Me When Ready', $in_order, $t );
check( 'the observation panel (a quarantine panel the customer reads) never says "release"', false === stripos( $t, 'releas' ) && false === stripos( (string) preg_replace( '/<[^>]*>/', ' ', $html ), 'releas' ), $t );
check( '63 data-fh-countdown is the stored moment, as 1.31.0', 1 === substr_count( $html, 'data-fh-countdown="' . $moment . '"' ) && false !== strpos( panel_131( $cs, $moment ), 'data-fh-countdown="' . $moment . '"' ) );
check( '63 "Arriving Soon" and "on Arrival" are gone from it', false === strpos( $t, 'Arriving Soon' ) && false === strpos( $t, 'on Arrival' ) );
check( '63 the moment is printed once, as a <time>', 1 === substr_count( $html, '<time datetime="2026-12-05T15:00:00+00:00">Sat 12-05-26 · 9:00 AM CST</time>' ) && false === strpos( $t, 'Saturday' ) );
check( '63 the countdown digits are 1.31.0\'s', false !== strpos( $html, '<span data-d>6</span> Days' ) && false !== strpos( $html, '<span data-h>21</span> Hours' ) );
check( 'the observation panel prints "Finished QT" in a class the overrides do not hide', false === strpos( $html, 'release-date' ) && false !== strpos( $html, '<div class="fh-arrival-panel__record">' ) );

// Two customer words (the owner, on the invoice: "we change that 'Ready to Ship' to simply 'Finished QT'"): the fish page's
// box, the Coming Soon observation panel and the cart pill say only Received and Finished QT, and Finished QT is the
// READY day (the stored sale day / the Coming Soon moment). Never "Ready to ship", "release", "cleared" or "checked in".
echo "two customer words: Received and Finished QT\n";
$two_words = [];
foreach ( [
	$R::plan( facts( rel( '2026-10-05', '2026-11-03' ) ), one_size(), $TODAY ),
	$R::plan( facts( rel( '2026-10-01', '2026-11-03', '2026-10-09', '2026-11-08' ) ), one_size(), $TODAY ),
	$R::plan( $three, sizes_page( [ '1-2', '2-3', '3-4' ] ), $TODAY ),
	$R::plan( $same, sizes_page( [ '1-2', '2-3', '3-4' ] ), $TODAY ),
] as $pl ) {
	foreach ( isset( $pl['faces'] ) ? $pl['faces'] : [ $pl['face'] ] as $fc ) {
		if ( 'green' === $fc['look'] ) {
			$two_words[] = $R::face_html( $fc, isset( $pl['faces'] ) );
		}
	}
}
$two_words[] = $html; // the Coming Soon observation panel
$two_words[] = panel_now( $cs, $moment, null );
$two_words[] = (string) $R::cart_pill( 501, [] );
$tw_all = implode( "\n", $two_words );
check( 'fish page box, Coming Soon panel, cart pill: no "Ready to ship", "release", "cleared" or "checked in" (text and attributes)', ! preg_match( '/ready to ship|releas|cleared|checked[\s-]*in/i', html_entity_decode( (string) preg_replace( '/data-fh-countdown="\d+"/', '', $tw_all ), ENT_QUOTES, 'UTF-8' ) ), $tw_all );
check( 'the fish page box: "Finished QT" is the stored sale day (the ready day)', false !== strpos( $two_words[0], '<span class="fh-qt-cert__k">Finished QT</span> <time datetime="2026-11-03">11-03-26</time>' ), $two_words[0] );
check( 'the Coming Soon observation panel: "Finished QT" over the ready moment', 1 === preg_match( '~<span class="fh-arrival-panel__k">Finished QT</span> <time datetime="2026-12-05T15:00:00\+00:00">Sat 12-05-26~', $html ), $html );
// The real Clean Room day is never printed: an answer that (wrongly) carried it is cut to the contract's keys.
forget();
$leak = rel( '2026-10-05', '2026-11-03' );
$leak['finished_qt'] = '2026-10-21';
$leak['cleared']     = '2026-10-21';
$GLOBALS['facts'][501] = facts( $leak, [], false );
$leak_out = (string) $R::render( $simple, [], false );
$cl = $R::clean( facts( $leak ), $TODAY );
check( 'an answer carrying a Clean Room day: the box prints only Received and Finished QT (the ready day), never the Clean Room day', false !== strpos( $leak_out, 'Finished QT</span> <time datetime="2026-11-03">' ) && ! preg_match( '/2026-10-21|10-21/', $leak_out . j( $cl ) ), $leak_out . j( $cl ) );
forget();

$panel_cases = [
	'no answer'                       => null,
	'mixed'                           => facts( bare( 'mixed' ) ),
	'waiting'                         => facts( bare( 'waiting' ) ),
	'in_quarantine'                   => facts( bare( 'in_quarantine' ) ),
	'released'                        => facts( rel( '2026-10-05', '2026-11-03' ) ),
	'observation on another day'      => facts( ans( 'observation', '2026-11-07', null, '2026-12-06' ) ),
	'observation failing clean()'     => facts( ans( 'observation', '2026-11-07', null, '2026-12-01', '2026-12-05' ) ),
];
foreach ( $panel_cases as $why => $f ) {
	forget();
	$GLOBALS['facts'][503] = $f;
	$o = $R::panel( 503, $moment );
	check( "64 $why: the 1.31.0 panel, byte for byte (but \"available when ready\")", null === $o && panel_131w( $cs, $moment ) === panel_now( $cs, $moment, $o ) );
}
check( '64 the panel outside observation never says "release" to a customer (it said "3 available at release")', false === stripos( text( panel_now( $cs, $moment, null ) ), 'releas' ) && false !== strpos( text( panel_now( $cs, $moment, null ) ), '3 available when ready' ), text( panel_now( $cs, $moment, null ) ) );
check( '64 no third argument at all: byte for byte (but "available when ready") 1.31.0', panel_131w( $cs, $moment ) === ( function () use ( $cs, $moment ) { ob_start(); fishotel_cs_render_arrival_panel( $cs, $moment ); return ob_get_clean(); } )() );
$var_cs = new WC_Product( 504, 'variable' );
check( '64 a non-fish product (no $obs): byte for byte (but "available when ready") 1.31.0', panel_131w( $var_cs, $moment ) === panel_now( $var_cs, $moment, null ) );
check( '64 junk for $obs: byte for byte (but "available when ready") 1.31.0', panel_131w( $cs, $moment ) === panel_now( $cs, $moment, [ 'tank' => 'T-12' ] ) && panel_131w( $cs, $moment ) === panel_now( $cs, $moment, 'In Observation' ) );

// Release morning: today 12-05-26 08:00 CST, the moment 09:00 still ahead.
$keep = $GLOBALS['now'];
$GLOBALS['now'] = gmmktime( 14, 0, 0, 12, 5, 2026 );
forget();
$GLOBALS['facts'][503] = facts( ans( 'observation', '2026-11-07', null, '2026-12-05' ) );
check( '68 today 12-05-26 08:00, moment 09:00: the observation panel', is_array( $R::panel( 503, $moment ) ) );
check( '68 the same answer on a page that can be bought: no box', 'none' === $R::plan( $GLOBALS['facts'][503], one_size(), '2026-12-05' )['shape'] );
$GLOBALS['now'] = gmmktime( 15, 0, 1, 12, 6, 2026 );
forget();
check( 'the day after: the stale observation answer is dropped by the calendar (1.31.0 panel)', null === $R::panel( 503, $moment + 86400 ) );
$GLOBALS['now'] = $keep;

// 65: no printed date but the answer's own days and the moment.
$printed_ok = true;
$seen = [];
foreach ( [ facts( rel( '2026-10-01', '2026-11-03', '2026-10-09', '2026-11-08' ) ), $three, $two_r, $same ] as $f ) {
	foreach ( [ sizes_page( [ '1-2', '2-3', '3-4' ] ), one_size() ] as $pg ) {
		$p = $R::plan( $f, $pg, $TODAY );
		$fs = 'follow' === $p['shape'] ? $p['faces'] : ( 'one' === $p['shape'] ? [ $p['face'] ] : [] );
		$own = [];
		foreach ( array_merge( [ $f['all'] ], array_values( $f['sizes'] ) ) as $a ) {
			foreach ( array_slice( $R::KEYS, 1 ) as $k ) { if ( null !== $a[ $k ] ) { $own[] = $a[ $k ]; } }
		}
		foreach ( $fs as $face ) {
			if ( 'green' !== $face['look'] ) { continue; }
			preg_match_all( '~<time datetime="([^"]+)">([^<]+)</time>~', $R::face_html( $face, true ), $m, PREG_SET_ORDER );
			foreach ( $m as $hit ) {
				$seen[] = $hit[1];
				$printed_ok = $printed_ok && in_array( $hit[1], $own, true ) && FisHotel_Theme_US_Dates::show( $hit[1] ) === $hit[2];
			}
		}
	}
}
preg_match_all( '~<time datetime="([^"]+)">~', panel_now( $cs, $moment, $obs ), $m );
check( '65 every <time> in a box is one of the answer\'s own days, written by the US-date helper', $printed_ok && count( $seen ) > 10 );
check( '65 the panel prints the check-in day and the moment, nothing else', [ '2026-11-07', '2026-12-05T15:00:00+00:00' ] === $m[1] );
check( '65 the cleared date is never a key that reaches the page', ! in_array( 'cleared_date', $R::KEYS, true ) );

// ── 21–24, 70: the source ────────────────────────────────────────────────
echo "the source\n";
$root  = dirname( __DIR__ );
$files = [];
$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	$path = str_replace( '\\', '/', substr( (string) $f, strlen( $root ) + 1 ) );
	if ( preg_match( '~^(vendor|tests|node_modules|\.git)/~', $path ) || ! preg_match( '/\.(php|js)$/', $path ) ) { continue; }
	$files[ $path ] = file_get_contents( (string) $f );
}
$public = $old = $rest = $avail = [];
foreach ( $files as $path => $src ) {
	if ( false !== strpos( $src, 'fishotel_cleanroom_public_facts' ) ) { $public[] = $path; }
	if ( false !== strpos( $src, 'fishotel_cleanroom_product_facts' ) || false !== strpos( $src, 'fishotel_product_qt_facts' ) ) { $old[] = $path; }
	if ( false !== strpos( $src, 'woocommerce_available_variation' ) ) { $avail[] = $path; }
	if ( false !== strpos( $src, 'register_rest_route' ) ) { $rest[] = $path; }
}
check( '21 fishotel_cleanroom_public_facts appears in exactly one theme file, inc/qt-record.php', [ 'inc/qt-record.php' ] === $public, j( $public ) );
check( '21 no theme file names fishotel_cleanroom_product_facts or fishotel_product_qt_facts', [] === $old, j( $old ) );
check( '22 no filter on woocommerce_available_variation', [] === $avail, j( $avail ) );
check( '22 no new register_rest_route (only the Compatibility Guide\'s)', [ 'inc/compatibility-guide-rest.php' ] === $rest, j( $rest ) );

$qt_src = $files['inc/qt-record.php'];
$cs_src = $files['inc/coming-soon.php'];
check( '24 qt-record.php prints no HTML comment', false === strpos( $qt_src, '<!--' ) && false === strpos( $cs_src, '<!--' ) );
$allowed = [ 'fh-qt-cert', 'is-current', 'fh-qt-cert__header', 'fh-qt-cert__header--sized', 'fh-qt-cert__check', 'fh-qt-cert__titles', 'fh-qt-cert__title', 'fh-qt-cert__for', 'fh-qt-cert__protocol', 'fh-qt-cert__k', 'fh-qt-follow', 'fh-arrival-panel__k', 'fh-arrival-panel__record' ];
forget();
$GLOBALS['facts'][502] = $three;
$all_html = (string) $R::render( $var, $vdata, false );
forget();
$GLOBALS['facts'][502] = $two_r;
$all_html .= (string) $R::render( $var, $vdata, false );
$all_html .= $R::face_html( $R::plan( facts( rel( '2026-10-02', '2026-11-13' ), [ 'medium' => rel( '2026-10-02', '2026-11-13' ) ] ), sizes_page( [ 'medium' ] ), $TODAY )['face'], false );
$obs_html  = panel_now( $cs, $moment, $obs );
$base_html = panel_131( $cs, $moment ) . badge131( 501 );
preg_match_all( '~class="([^"]*)"~', $base_html, $m );
$old_classes = [];
foreach ( $m[1] as $cl ) { foreach ( preg_split( '/\s+/', $cl ) as $one ) { $old_classes[ $one ] = true; } }
$new = [];
preg_match_all( '~class="([^"]*)"~', $all_html . $obs_html, $m );
foreach ( $m[1] as $cl ) { foreach ( preg_split( '/\s+/', trim( $cl ) ) as $one ) { if ( ! isset( $old_classes[ $one ] ) && ! in_array( $one, $allowed, true ) ) { $new[] = $one; } } }
check( '24 no class outside the list and the 1.31.0 panel\'s and box\'s own', [] === $new, j( $new ) );
preg_match_all( '~\s([a-z-]+)(?==|[\s>])~', preg_replace( [ '~>[^<]*<~', '~="[^"]*"~' ], [ '><', '=""' ], $all_html . $obs_html ), $m );
$attrs = array_values( array_unique( $m[1] ) );
sort( $attrs );
$ok_attrs = [ 'class', 'data-fh-qt-attr', 'data-fh-qt-face', 'data-fh-qt-follow', 'datetime', 'data-d', 'data-h', 'data-m', 'data-fh-countdown', 'aria-hidden', 'href' ];
check( '24 no attribute outside the list and the 1.31.0 panel\'s own', [] === array_values( array_diff( $attrs, $ok_attrs ) ), j( array_values( array_diff( $attrs, $ok_attrs ) ) ) );

$css = file_get_contents( $root . '/assets/css/woocommerce.css' );
$new_css_classes = [];
foreach ( [ 'fh-qt-cert__k', 'fh-qt-cert__header--sized', 'fh-qt-cert__titles', 'fh-qt-cert__for', 'fh-qt-follow', 'fh-arrival-panel__k', 'fh-arrival-panel__record' ] as $cl ) {
	if ( false === strpos( $css, '.' . $cl ) ) { $new_css_classes[] = "missing $cl"; }
}
$bad_words = [];
foreach ( array_merge( $allowed, [ 'fh-qt-cert__k' ] ) as $cl ) {
	foreach ( [ 'coming-soon', 'ComingSoon', 'release-date', 'ribbon', 'cs-countdown', 'cs-notify', 'cs-panel' ] as $w ) {
		if ( false !== stripos( $cl, $w ) ) { $bad_words[] = $cl; }
	}
}
check( '70 every new class is styled in woocommerce.css', [] === $new_css_classes, j( $new_css_classes ) );
check( '70 no new class contains a word the Coming Soon overrides hide', [] === $bad_words, j( $bad_words ) );

$tf     = $files['inc/template-functions.php'];
$tf_fn  = substr( $tf, strpos( $tf, 'function fishotel_render_purchase_badge(' ) );
$tf_fn  = substr( $tf_fn, 0, strpos( $tf_fn, "\n}\n" ) + 3 );
check( '23 fishotel_render_purchase_badge() is the 1.31.0 function (its md5)', '38f3a3aa1dec4f6925be30e41db2cb99' === md5( $tf_fn ), md5( $tf_fn ) );

$pdp = $files['woocommerce/single-product.php'];
check( 'the template keeps the literal 1.31.0 box call', 1 === substr_count( $pdp, '            fishotel_render_purchase_badge( $product_id );' . "\n        }\n        ?>" ) );
check( 'the template keeps the literal 1.31.0 panel call', 1 === substr_count( $pdp, 'fishotel_cs_render_arrival_panel( $product, $cs_release_ts );' ) );
check( 'the template asks FisHotel_QT_Record for a fish only, with $is_unavailable', false !== strpos( $pdp, "( \$is_fish && ! \$is_gift_card && class_exists( 'FisHotel_QT_Record' ) )" ) && false !== strpos( $pdp, 'FisHotel_QT_Record::render( $product, $variations_data, $is_unavailable )' ) && false !== strpos( $pdp, "( \$is_fish && class_exists( 'FisHotel_QT_Record' ) )\n                ? FisHotel_QT_Record::panel( \$product_id, \$cs_release_ts )" ) );
foreach ( [ 'woocommerce/cart/cart.php', 'woocommerce/checkout/review-order.php' ] as $tpl ) {
	$src = $files[ $tpl ];
	check( "25 $tpl: the pill's words come from FisHotel_QT_Record::cart_pill() (the switch decides them)", 1 === substr_count( $src, 'FisHotel_QT_Record::cart_pill( $product_id, $cart_item )' ) && 1 === substr_count( $src, "<?php if ( '' !== \$qt_pill ) : ?>" ) && 1 === substr_count( $src, 'esc_html( $qt_pill )' ) );
}
$js = $files['assets/js/main.js'];
$early = strpos( $js, "if (typeof window === 'undefined' || typeof document === 'undefined') return;" );
check( 'main.js: the follow script sits after the early return (node never reaches it)', false !== $early && strpos( $js, 'function fhQtSync(' ) > $early && false === strpos( $js, 'fetch(' ) );
check( 'main.js: the countdown no longer reloads at zero; at most twice — 20 s and 6 minutes after — guarded by sessionStorage', false !== strpos( $js, 'var ARRIVAL_RELOAD_EARLY = 20;' ) && false !== strpos( $js, 'var ARRIVAL_RELOAD_AFTER = 360;' ) && 1 === substr_count( $js, 'window.location.reload()' ) && false !== strpos( $js, "'fhCsReloaded:'" ) );

// ── without the Misc plugin, in a second php ─────────────────────────────
echo "without the Misc plugin\n";
$out = [];
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --no-misc 2>&1', $out, $rc );
foreach ( $out as $line ) { echo $line . "\n"; }
check( 'the run without fishotel_cleanroom_public_facts() passes', 0 === $rc );

echo "\n" . ( $failures ? "$failures FAILED" : 'all passed' ) . "\n";
exit( $failures ? 1 : 0 );

/**
 * The 1.31.0 panel, frozen: fishotel_cs_render_arrival_panel() as theme
 * 1.31.0 shipped it (inc/coming-soon.php), renamed. Never edit.
 */
function fishotel_cs_render_arrival_panel_131( $product, $release_ts ) {
	$date_line = wp_date( 'l, F j · g:i A T', $release_ts );

	$now = current_time( 'timestamp', true );
	$diff = max( 0, $release_ts - $now );
	$days = (int) floor( $diff / 86400 );
	$hours = (int) floor( ( $diff % 86400 ) / 3600 );
	$mins = (int) floor( ( $diff % 3600 ) / 60 );

	$price_html = $product->get_price_html();
	$stock_qty  = fishotel_cs_total_stock( $product );
	$avail_line = $price_html;
	if ( $stock_qty > 0 ) {
		$avail_line .= ' <span class="fh-arrival-panel__avail-sep">·</span> ' . sprintf(
			/* translators: %d is stock count */
			esc_html( _n( '%d available at release', '%d available at release', $stock_qty, 'fishotel' ) ),
			$stock_qty
		);
	}

	$sizes      = fishotel_cs_size_options( $product );
	$notify_url = home_url( '/newsletter/' );
	?>
	<div class="fh-arrival-panel" data-fh-countdown="<?php echo esc_attr( $release_ts ); ?>">
		<div class="fh-arrival-panel__eyebrow">Arriving Soon</div>
		<div class="fh-arrival-panel__date"><?php echo esc_html( $date_line ); ?></div>
		<div class="fh-arrival-panel__countdown">
			<span class="fh-arrival-panel__seg"><span data-d><?php echo (int) $days; ?></span> Days</span>
			<span class="fh-arrival-panel__bullet" aria-hidden="true">·</span>
			<span class="fh-arrival-panel__seg"><span data-h><?php echo (int) $hours; ?></span> Hours</span>
			<span class="fh-arrival-panel__bullet" aria-hidden="true">·</span>
			<span class="fh-arrival-panel__seg"><span data-m><?php echo (int) $mins; ?></span> Min</span>
		</div>
		<div class="fh-arrival-panel__avail"><?php echo wp_kses_post( $avail_line ); ?></div>
		<?php if ( ! empty( $sizes ) ) : ?>
		<div class="fh-arrival-panel__sizes">
			<span class="fh-arrival-panel__sizes-label">Sizes</span>
			<?php foreach ( $sizes as $size ) : ?>
				<span class="fh-arrival-panel__bullet" aria-hidden="true">·</span>
				<span class="fh-arrival-panel__seg<?php echo empty( $size['available'] ) ? ' unavailable' : ''; ?>"><?php echo esc_html( $size['label'] ); ?></span>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
		<a href="<?php echo esc_url( $notify_url ); ?>" class="fh-btn fh-btn--ghost fh-btn--full fh-arrival-panel__btn">
			<?php esc_html_e( 'Notify Me on Arrival', 'fishotel' ); ?>
		</a>
	</div>
	<?php
}
