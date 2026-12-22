<?php
/**
 * Test for the tag line of a shop card (v1.37.0): "In Stock — Ready to
 * Ship", "Only 3 left in stock", "Last one — Just 1 left", "Sold Out" and
 * "Arriving Soon" are one quiet line under the picture, above the name.
 *
 *  - nothing is printed on the picture any more; the line is the first
 *    thing in the card's body, on the shop card and on the related
 *    products of a product page, and every card has it;
 *  - which card has a tag is the rule of before;
 *  - each stock tag carries a long and a short wording and the stylesheet
 *    shows exactly one, never on two lines;
 *  - 'state' and 'text' of fishotel_stock_badge_label() are what they were
 *    (the product page and main.js read them).
 *
 * The two templates are really run, with stand-ins for WordPress and
 * WooCommerce; the stylesheet is read as text. The clock is held still.
 * Every product is invented. No browser, no database.
 *
 *   php tests/card-tag-line-test.php
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}
if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );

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

// ── Stand-ins ───────────────────────────────────────────────────────────
define( 'TEST_NOW', 1000000000 );
$GLOBALS['arrives'] = []; // product id => timestamp
$GLOBALS['shop']    = []; // product id => WC_Product
function add_action() {}
function add_filter() {}
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $t ) { return (string) $t; }
function wp_kses_post( $t ) { return (string) $t; }
function current_time( $type, $gmt = 0 ) { return TEST_NOW; }
function wp_date( $format, $ts ) { return gmdate( $format, $ts ); }
function get_post_meta( $id, $key, $single = false ) { return '_fh_release_datetime' === $key && isset( $GLOBALS['arrives'][ $id ] ) ? $GLOBALS['arrives'][ $id ] : ''; }
function get_the_terms( $id, $tax ) { return [ (object) [ 'slug' => 'liquid' ], (object) [ 'slug' => 'ich' ] ]; }
function is_wp_error( $x ) { return false; }
function wp_list_pluck( $list, $field ) { return array_map( function ( $o ) use ( $field ) { return $o->$field; }, $list ); }
function the_permalink() { echo 'https://shop.test/product/'; }
function the_title() { echo esc_html( $GLOBALS['product']->name ); }
function do_action( $hook ) { echo '<i data-hook="' . esc_attr( $hook ) . '"></i>'; }
function fishotel_product_thumbnail( $id, $size ) { echo '<img src="picture.jpg" alt="">'; }
function get_post( $id ) { return (object) [ 'ID' => $id ]; }
function setup_postdata( $p ) {}
function wp_reset_postdata() {}
function wc_get_product( $id ) { return isset( $GLOBALS['shop'][ $id ] ) ? $GLOBALS['shop'][ $id ] : false; }
function wc_get_related_products( $id, $n ) { return array_keys( $GLOBALS['shop'] ); }
class WC_Product {
	public $id; public $name; public $in_stock; public $max; public $type; public $buyable;
	function __construct( $id, $in_stock = true, $max = -1, $type = 'simple', $buyable = true ) {
		$this->id = $id; $this->name = "Test Fish $id"; $this->in_stock = $in_stock; $this->max = $max; $this->type = $type; $this->buyable = $buyable;
	}
	function get_id() { return $this->id; }
	function get_name() { return $this->name; }
	function get_permalink() { return 'https://shop.test/product/'; }
	function is_in_stock() { return $this->in_stock; }
	function is_type( $t ) { return $t === $this->type; }
	function get_max_purchase_quantity() { return $this->max; }
	function is_purchasable() { return $this->buyable; }
	function get_short_description() { return 'Piscis testus'; }
	function get_price_html() { return '$10.00'; }
}

$root = dirname( __DIR__ );
require_once $root . '/inc/template-functions.php';
require_once $root . '/inc/coming-soon.php';

/** The shop card of a product, as the template prints it. */
function card( $p ) {
	$GLOBALS['product'] = $p;
	ob_start();
	( function () { global $product; include dirname( __DIR__ ) . '/template-parts/product/fish-card.php'; } )();
	return ob_get_clean();
}
/** The related-products section of the product page, as single-product.php prints it. */
function related( $products ) {
	$GLOBALS['shop'] = [];
	foreach ( $products as $p ) $GLOBALS['shop'][ $p->id ] = $p;
	$src  = file_get_contents( dirname( __DIR__ ) . '/woocommerce/single-product.php' );
	$from = strpos( $src, "<?php\n\$related_ids = " );
	$to   = strpos( $src, "<?php do_action( 'woocommerce_after_single_product' ); ?>" );
	if ( false === $from || false === $to ) return '';
	$product_id = 1;
	ob_start();
	eval( '?>' . substr( $src, $from, $to - $from ) );
	return ob_get_clean();
}
function dom( $html ) {
	$d = new DOMDocument();
	libxml_use_internal_errors( true );
	$d->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
	libxml_clear_errors();
	return new DOMXPath( $d );
}
function cls( $c ) { return "contains(concat(' ',normalize-space(@class),' '),' $c ')"; }
/** What the page shows of one card: the tag's state and its wordings (null = no tag), and where things are. */
function read_card( $html ) {
	$x    = dom( $html );
	$tags = $x->query( '//*[' . cls( 'fh-fish-card__tag' ) . ']' );
	$out  = [ 'tags' => $tags->length, 'state' => null, 'long' => null, 'short' => null, 'words' => '' ];
	if ( $tags->length ) {
		$t = $tags->item( 0 );
		$out['state'] = $t->getAttribute( 'data-state' );
		$out['words'] = trim( $t->textContent );
		foreach ( [ 'long', 'short' ] as $k ) {
			$n = $x->query( './/*[' . cls( "fh-fish-card__tag-$k" ) . ']', $t );
			$out[ $k ] = 1 === $n->length ? $n->item( 0 )->textContent : null;
		}
	}
	$lines = $x->query( '//*[' . cls( 'fh-fish-card__body' ) . ']/*[1][' . cls( 'fh-fish-card__tag-line' ) . ']' );
	$out['lines']      = $x->query( '//*[' . cls( 'fh-fish-card__tag-line' ) . ']' )->length;
	$out['line_first'] = 1 === $lines->length;
	$out['name_next']  = 1 === $x->query( '//*[' . cls( 'fh-fish-card__tag-line' ) . ']/following-sibling::*[1][' . cls( 'fh-fish-card__name' ) . ']' )->length;
	$out['in_line']    = $x->query( '//*[' . cls( 'fh-fish-card__tag-line' ) . ']/*[' . cls( 'fh-fish-card__tag' ) . ']' )->length;
	$picture = $x->query( '//*[' . cls( 'fh-fish-card__image' ) . ']' );
	$out['on_picture'] = 1 === $picture->length ? trim( $picture->item( 0 )->textContent ) : 'no picture box';
	$inside = [];
	if ( $picture->length ) foreach ( $picture->item( 0 )->childNodes as $n ) if ( XML_ELEMENT_NODE === $n->nodeType ) $inside[] = $n->nodeName . $n->getAttribute( 'data-hook' );
	$out['picture_holds'] = $inside;
	return $out;
}

// ── The words ───────────────────────────────────────────────────────────
echo "fishotel_stock_badge_label()\n";
/** The function of 1.36.2, for 'state' and 'text'. */
function label_1362( $in_stock, $max_qty ) {
	if ( '' === $max_qty ) $max_qty = -1;
	$max_qty = (int) $max_qty;
	if ( ! $in_stock || $max_qty === 0 ) return [ 'state' => 'soldout', 'text' => 'Sold Out' ];
	if ( $max_qty === 1 ) return [ 'state' => 'last', 'text' => 'Last one — Just 1 left' ];
	if ( $max_qty >= 2 && $max_qty < 5 ) return [ 'state' => 'low', 'text' => 'Only ' . $max_qty . ' left in stock' ];
	return [ 'state' => 'in-stock', 'text' => 'In Stock — Ready to Ship' ];
}
$short = [ 'soldout' => 'Sold out', 'last' => 'Last one', 'in-stock' => 'Ready to ship' ];
$bad   = [];
$badsh = [];
foreach ( [ true, false, 1, 0, '', null ] as $in ) {
	foreach ( [ '', null, -1, 0, 1, 2, 3, 4, 5, 6, 40, '0', '1', '3', '12', '-1', 2.0 ] as $max ) {
		$now = fishotel_stock_badge_label( $in, $max );
		$was = label_1362( $in, $max );
		if ( [ 'state' => $now['state'], 'text' => $now['text'] ] !== $was ) $bad[] = [ $in, $max, $now ];
		$want = 'low' === $was['state'] ? 'Only ' . (int) $max . ' left' : $short[ $was['state'] ];
		if ( ! isset( $now['short'] ) || $want !== $now['short'] ) $badsh[] = [ $in, $max, $now ];
	}
}
check( "'state' and 'text' are those of 1.36.2 for every input", [] === $bad, j( $bad ) );
check( "'short': Ready to ship / Only N left / Last one / Sold out", [] === $badsh, j( array_slice( $badsh, 0, 3 ) ) );
$js = file_get_contents( $root . '/assets/js/main.js' );
check( 'main.js still says the same long words', false !== strpos( $js, "'Sold Out'" ) && false !== strpos( $js, "'Last one — Just 1 left'" ) && false !== strpos( $js, "'Only ' + q + ' left in stock'" ) && false !== strpos( $js, "'In Stock — Ready to Ship'" ) );
$pdp = file_get_contents( $root . '/woocommerce/single-product.php' );
check( "the product page's own badge prints 'text', never 'short'", false !== strpos( $pdp, "\$stock_badge['text']" ) && false === strpos( $pdp, "['short']" ) );

// ── The shop card ───────────────────────────────────────────────────────
$cards = [
	// label => [ product, state, long, short ]
	'in stock, not counted'       => [ new WC_Product( 11 ), 'in-stock', 'In Stock — Ready to Ship', 'Ready to ship' ],
	'5 in stock'                  => [ new WC_Product( 12, true, 5 ), 'in-stock', 'In Stock — Ready to Ship', 'Ready to ship' ],
	'4 in stock'                  => [ new WC_Product( 13, true, 4 ), 'low', 'Only 4 left in stock', 'Only 4 left' ],
	'3 in stock'                  => [ new WC_Product( 14, true, 3 ), 'low', 'Only 3 left in stock', 'Only 3 left' ],
	'2 in stock'                  => [ new WC_Product( 15, true, 2 ), 'low', 'Only 2 left in stock', 'Only 2 left' ],
	'1 in stock'                  => [ new WC_Product( 16, true, 1 ), 'last', 'Last one — Just 1 left', 'Last one' ],
	'none in stock'               => [ new WC_Product( 17, false, 0 ), 'soldout', 'Sold Out', 'Sold out' ],
	'in sizes, some in stock'     => [ new WC_Product( 18, true, 1, 'variable' ), 'in-stock', 'In Stock — Ready to Ship', 'Ready to ship' ],
	'in sizes, none in stock'     => [ new WC_Product( 19, false, 3, 'variable' ), 'soldout', 'Sold Out', 'Sold out' ],
	'cannot be bought: no tag'    => [ new WC_Product( 20, true, 3, 'simple', false ), null, null, null ],
	'coming arrival: that tag'    => [ new WC_Product( 21, true, 3 ), 'arriving', null, null ],
	'coming, cannot be bought'    => [ new WC_Product( 22, true, 3, 'simple', false ), 'arriving', null, null ],
	'arrival day already passed'  => [ new WC_Product( 23, true, 3 ), 'low', 'Only 3 left in stock', 'Only 3 left' ],
];
$GLOBALS['arrives'] = [ 21 => TEST_NOW + 5 * 86400, 22 => TEST_NOW + 30 * 86400, 23 => TEST_NOW - 60 ];
foreach ( $cards as $label => $c ) {
	echo "shop card: $label\n";
	$html = card( $c[0] );
	$r    = read_card( $html );
	check( null === $c[1] ? 'no tag' : 'one tag, state ' . $c[1], ( null === $c[1] ? 0 : 1 ) === $r['tags'] && $c[1] === $r['state'], j( $r ) );
	check( 'the long and the short wording', $c[2] === $r['long'] && $c[3] === $r['short'], j( $r ) );
	if ( 'arriving' === $c[1] ) check( 'the words are "Arriving Soon", once', 'Arriving Soon' === $r['words'] && 1 === substr_count( $html, 'Arriving Soon' ), $r['words'] );
	check( 'the tag line: one, first in the body, the name right after it', 1 === $r['lines'] && $r['line_first'] && $r['name_next'], j( $r ) );
	check( 'the tag is in that line', $r['tags'] === $r['in_line'] );
	check( 'on the picture: the picture and the hook after it, no words', '' === $r['on_picture'] && [ 'img', 'iwoocommerce_before_shop_loop_item_title' ] === $r['picture_holds'], j( [ $r['on_picture'], $r['picture_holds'] ] ) );
}
echo "the rest of the shop card\n";
$html = card( new WC_Product( 14, true, 3 ) );
preg_match_all( '/data-hook="([^"]+)"/', $html, $m );
check( 'the four hooks, in the order of before', [ 'woocommerce_before_shop_loop_item', 'woocommerce_before_shop_loop_item_title', 'woocommerce_after_shop_loop_item_title', 'woocommerce_after_shop_loop_item' ] === $m[1], j( $m[1] ) );
check( 'the Medications filter\'s attributes', false !== strpos( $html, '<div class="fh-fish-card-wrap product" data-product-id="14" data-fh-cats="liquid,ich">' ) );
foreach ( [ 'archive-product.php', 'search.php', 'front-page.php', 'inc/shop-load-more.php' ] as $f ) {
	check( "$f draws its cards with the one template", false !== strpos( file_get_contents( "$root/$f" ), "get_template_part( 'template-parts/product/fish-card' )" ) );
}

// ── The related products of a product page ──────────────────────────────
echo "related products\n";
$html = related( [ new WC_Product( 31, true, 3 ), new WC_Product( 21, true, 3 ), new WC_Product( 32, false, 0 ) ] );
$x    = dom( $html );
$wraps = $x->query( '//*[' . cls( 'fh-fish-card-wrap' ) . ']' );
check( 'three cards', 3 === $wraps->length, (string) $wraps->length );
foreach ( $wraps as $i => $w ) {
	$r    = read_card( $w->ownerDocument->saveHTML( $w ) );
	$want = 1 === $i ? [ 1, 'arriving', 'Arriving Soon' ] : [ 0, null, '' ];
	check( 'card ' . ( $i + 1 ) . ( 1 === $i ? ': "Arriving Soon"' : ': no stock tag, as before' ), $want === [ $r['tags'], $r['state'], $r['words'] ], j( $r ) );
	check( 'card ' . ( $i + 1 ) . ': the tag line first in the body, the name right after it', 1 === $r['lines'] && $r['line_first'] && $r['name_next'] && $r['in_line'] === $r['tags'], j( $r ) );
	check( 'card ' . ( $i + 1 ) . ': nothing on the picture', '' === $r['on_picture'] && [ 'img', 'iwoocommerce_before_shop_loop_item_title' ] === $r['picture_holds'], j( $r['picture_holds'] ) );
}
$line = '<span class="fh-fish-card__tag" data-state="arriving">Arriving Soon</span>';
check( 'the same "Arriving Soon" markup on both cards', 1 === substr_count( $html, $line ) && 1 === substr_count( card( new WC_Product( 21 ) ), $line ) );

// ── The stylesheet ──────────────────────────────────────────────────────
echo "styles\n";
$css  = preg_replace( '~/\*.*?\*/~s', '', file_get_contents( $root . '/assets/css/main.css' ) );
$woo  = preg_replace( '~/\*.*?\*/~s', '', file_get_contents( $root . '/assets/css/woocommerce.css' ) );
$rule = function ( $sel ) use ( $css ) { return preg_match( '/(?:^|[}\n])' . preg_quote( $sel, '/' ) . '\s*\{([^}]*)\}/', $css, $m ) ? preg_replace( '/\s+/', ' ', $m[1] ) : ''; };
check( 'the words never break onto a second line', false !== strpos( $rule( '.fh-fish-card__tag' ), 'white-space: nowrap' ) );
check( 'and nothing gives that back anywhere', 1 === preg_match_all( '/\.fh-fish-card__tag[^{}]*\{[^}]*white-space/', $css . $woo ) );
check( 'the words are not cut off either (no overflow, no ellipsis)', ! preg_match( '/\.fh-fish-card__tag[^{}]*\{[^}]*(overflow|text-overflow)/', $css ) );
check( 'a 6px round dot in the colour of the words', (bool) preg_match( '/width: 6px; height: 6px;.*border-radius: 50%; background: currentColor/', $rule( '.fh-fish-card__tag::before' ) ), $rule( '.fh-fish-card__tag::before' ) );
check( 'the theme\'s small capitals', (bool) preg_match( '/font-weight: 800;.*letter-spacing: 1\.5px;.*text-transform: uppercase/', $rule( '.fh-fish-card__tag' ) ) && false !== strpos( $rule( '.fh-fish-card__tag-line' ), 'font-size: 9px' ) );
check( 'the long wording is hidden until the card has room (so an old browser shows the short one)', false !== strpos( $rule( '.fh-fish-card__tag-long' ), 'display: none' ) );
check( 'the line is the container that is asked', false !== strpos( $rule( '.fh-fish-card__tag-line' ), 'container-type: inline-size' ) );
$swap = preg_match( '/@container \(min-width: (\d+)em\) \{\s*\.fh-fish-card__tag-long \{ display: inline; \}\s*\.fh-fish-card__tag-short \{ display: none; \}\s*\}/', $css, $m ) ? (int) $m[1] * 9 : 0;
check( 'with room, both change together: long shown, short hidden', $swap > 0 );
check( 'room means more than the 183px of the widest long wording and its dot', $swap > 183 && $swap < 200, "{$swap}px" );
check( 'the space is kept on a card with no tag', false !== strpos( $rule( '.fh-fish-card__tag-line' ), 'min-height: 1.6em' ) && false !== strpos( $rule( '.fh-fish-card__tag-line' ), 'line-height: 1.6;' ) );
check( 'and goes from a grid where no card has one, in a rule of its own (a browser without :has() drops only that)', false !== strpos( $rule( '.fh-product-grid:not(:has(.fh-fish-card__tag)) .fh-fish-card__tag-line' ), 'display: none' ) );
$php = $pdp . file_get_contents( $root . '/template-parts/product/fish-card.php' ) . file_get_contents( $root . '/inc/coming-soon.php' );
foreach ( [ 'fh-fish-card__stock', 'fh-fish-card__status', 'fh-fish-card__days', 'fh-cs-badge' ] as $old ) {
	check( "nothing of the old .$old is left", false === strpos( $css . $woo . $php, $old ) );
}

echo $failures ? "\n$failures FAILED\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
