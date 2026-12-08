<?php
/**
 * Test for a fish card that cannot be bought (v1.34.0, inc/card-price.php
 * and template-parts/product/fish-card.php).
 *
 * The product page calls a simple or variable product that is not
 * purchasable "unavailable" (single-product.php, v1.31.2) and shows "Not
 * available right now". Its card on the shop grid printed an empty price
 * row, so the cards did not line up. Now the card's footer says
 * "Unavailable" and, when a price is still known, "Last price $X" in a
 * muted style — never "Add to cart", nothing to buy. The last price is the
 * lowest regular price still stored on the product or on any of its sizes
 * (WooCommerce keeps it on a size that is switched off or sold out), else
 * the price the theme remembered when a price box was emptied. No price
 * ever: "Unavailable" alone. No WordPress, no database for the rules; the
 * template is read as text.
 *
 *   php tests/card-unavailable-test.php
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
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_html__' ) ) { function esc_html__( $t, $d = '' ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); } }
if ( ! function_exists( '__' ) ) { function __( $t, $d = '' ) { return $t; } }
$GLOBALS['hooks'] = [];
if ( ! function_exists( 'add_action' ) ) { function add_action( $hook, $cb = null ) { $GLOBALS['hooks'][] = $hook; } }
// WordPress stand-ins for render() and remember(); invented products only.
$GLOBALS['meta']    = [];
$GLOBALS['updated'] = [];
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['meta'][ (int) $id ][ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['updated'][] = [ (int) $id, $key, $value ]; $GLOBALS['meta'][ (int) $id ][ $key ] = $value; return true; }
function get_post_type( $id ) { return in_array( (int) $id, [ 56, 57 ], true ) ? 'product_variation' : 'product'; }
function wp_get_post_parent_id( $id ) { return 56 === (int) $id ? 55 : ( 57 === (int) $id ? 58 : 0 ); }
function get_the_terms( $id, $tax ) { return [ (object) [ 'slug' => 'simple' ] ]; }
function wc_format_decimal( $v ) { return (string) $v; }
function wc_price( $v ) { return '$' . number_format( (float) $v, 2 ); }
class Test_Card_Product {
	public $type; public $children; public $regular; public $meta;
	function __construct( $type, $children = [], $regular = '', $meta = [] ) { $this->type = $type; $this->children = $children; $this->regular = $regular; $this->meta = $meta; }
	function is_type( $t ) { return $this->type === $t; }
	function get_children() { return $this->children; }
	function get_regular_price( $context = 'view' ) { return $this->regular; }
	function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
}

$root = dirname( __DIR__ );
$file = $root . '/inc/card-price.php';
check( 'inc/card-price.php exists', file_exists( $file ) );
if ( file_exists( $file ) ) {
	require_once $file;
}
$C   = 'FisHotel_Card_Price';
$has = class_exists( $C );
check( 'class FisHotel_Card_Price', $has );

echo "the last price\n";
if ( $has ) {
	check( 'no candidates: none', null === $C::last_price( [] ) );
	check( 'empty and zero values are not a price', null === $C::last_price( [ '', null, '0', 0, 'abc', '-5' ] ) );
	check( 'one stored price', [ 'amount' => 129.0, 'many' => false ] === $C::last_price( [ '', '129' ] ), j( $C::last_price( [ '', '129' ] ) ) );
	check( 'the lowest of several, marked "many"', [ 'amount' => 89.5, 'many' => true ] === $C::last_price( [ '129', '89.50', '129' ] ), j( $C::last_price( [ '129', '89.50', '129' ] ) ) );
	check( 'the same price twice is one price', [ 'amount' => 45.0, 'many' => false ] === $C::last_price( [ '45', '45.00' ] ) );
	check( 'the remembered price is used only when nothing is stored', [ 'amount' => 60.0, 'many' => false ] === $C::pick( [], '60' ) && [ 'amount' => 70.0, 'many' => false ] === $C::pick( [ '70' ], '60' ) );
	check( 'nothing stored, nothing remembered: none', null === $C::pick( [ '' ], '' ) );
	check( 'nothing stored or remembered: the Batch plugin\'s Selling Price (kept when the price box is emptied)', [ 'amount' => 75.0, 'many' => false ] === $C::pick( [ '' ], '', '75' ), j( $C::pick( [ '' ], '', '75' ) ) );
	check( 'the price boxes and the remembered price come before the Selling Price', [ 'amount' => 70.0, 'many' => false ] === $C::pick( [ '70' ], '', '75' ) && [ 'amount' => 60.0, 'many' => false ] === $C::pick( [], '60', '75' ) );
	check( 'a Selling Price of 0 or blank is no price', null === $C::pick( [], '', '0' ) && null === $C::pick( [], '', '' ) );
}

echo "render(): where the price is read\n";
if ( $has ) {
	$GLOBALS['meta'][ 61 ] = [ '_regular_price' => '129' ];
	$GLOBALS['meta'][ 62 ] = [ '_regular_price' => '' ];
	$html = $C::render( new Test_Card_Product( 'variable', [ 61, 62 ] ) );
	check( 'a fish in sizes: a switched-off or sold-out size\'s price box', false !== strpos( $html, 'Last listed $129.00' ), $html );
	$html = $C::render( new Test_Card_Product( 'simple', [], '' , [ '_fishotel_selling_price' => '75' ] ) );
	check( 'a fish whose price box was emptied before 1.34.0: the Selling Price Batch kept', false !== strpos( $html, 'Last listed $75.00' ), $html );
	$html = $C::render( new Test_Card_Product( 'simple', [], '' ) );
	check( 'never priced: "Unavailable" alone', false === strpos( $html, 'Last listed' ) && false !== strpos( $html, '>Unavailable<' ), $html );
}

echo "the footer\n";
if ( $has ) {
	$none = $C::footer_html( null, '' );
	check( 'no price ever: "Unavailable" alone', false !== strpos( $none, '>Unavailable<' ) && false === strpos( $none, 'Last listed' ), $none );
	$one = $C::footer_html( [ 'amount' => 129.0, 'many' => false ], '<span class="woocommerce-Price-amount amount">$129.00</span>' );
	check( '"Unavailable" and "Last listed $129.00" (never "Last price": that reads as a final offer)', false !== strpos( $one, '>Unavailable<' ) && false !== strpos( $one, 'Last listed <span class="woocommerce-Price-amount amount">$129.00</span>' ) && false === strpos( $one, 'Last price' ), $one );
	$many = $C::footer_html( [ 'amount' => 89.5, 'many' => true ], '$89.50' );
	check( 'several sizes: "Last listed from $89.50"', false !== strpos( $many, 'Last listed from $89.50' ), $many );
	foreach ( [ $none, $one, $many ] as $html ) {
		check( 'sits in the price row (same class), muted modifier', 0 === strpos( $html, '<span class="fh-fish-card__price fh-fish-card__price--unavailable">' ) );
		check( 'nothing to buy: no button, no form, no add-to-cart', ! preg_match( '/add.to.cart|<button|<form|<a\b|href=/i', $html ), $html );
	}
}

echo "remembering a price box that is emptied\n";
if ( $has ) {
	check( 'a size\'s price box emptied: remembered', true === $C::should_remember( '_regular_price', 'product_variation', '', '129' ) );
	check( 'a simple product\'s price box emptied: remembered', true === $C::should_remember( '_regular_price', 'product', 'simple', '45' ) );
	check( 'a variable parent\'s synced price is not (WooCommerce rewrites it on every save)', false === $C::should_remember( '_regular_price', 'product', 'variable', '45' ) );
	check( 'other meta: no', false === $C::should_remember( '_price', 'product_variation', '', '45' ) && false === $C::should_remember( '_sale_price', 'product_variation', '', '45' ) );
	check( 'an empty or zero value: no', false === $C::should_remember( '_regular_price', 'product_variation', '', '' ) && false === $C::should_remember( '_regular_price', 'product_variation', '', '0' ) );
	check( 'a post that is no product: no', false === $C::should_remember( '_regular_price', 'post', '', '45' ) );

	$C::init();
	check( 'remember() listens to delete_post_meta, and knows which products are being deleted', in_array( 'delete_post_meta', $GLOBALS['hooks'], true ) && in_array( 'before_delete_post', $GLOBALS['hooks'], true ) && in_array( 'deleted_post', $GLOBALS['hooks'], true ), j( $GLOBALS['hooks'] ) );
	$GLOBALS['updated'] = [];
	$C::remember( [ 1 ], 55, '_regular_price', '45' );
	check( 'a simple product\'s price box emptied: kept on the product', [ [ 55, '_fh_last_price', '45' ] ] === $GLOBALS['updated'], j( $GLOBALS['updated'] ) );
	$GLOBALS['updated'] = [];
	$C::deleting_start( 55 );
	$C::remember( [ 2 ], 55, '_regular_price', '45' );
	$C::remember( [ 3 ], 56, '_regular_price', '50' );
	check( 'a product deleted for good (its sizes too): nothing written back while its meta is removed', [] === $GLOBALS['updated'], j( $GLOBALS['updated'] ) );
	$C::remember( [ 4 ], 57, '_regular_price', '30' );
	check( '… while a size of another fish deleted at the same time is still remembered', [ [ 58, '_fh_last_price', '30' ] ] === $GLOBALS['updated'], j( $GLOBALS['updated'] ) );
	$C::deleting_end( 55 );
	$GLOBALS['updated'] = [];
	$C::remember( [ 5 ], 56, '_regular_price', '50' );
	check( 'after the deletion the product is remembered again as usual', [ [ 55, '_fh_last_price', '50' ] ] === $GLOBALS['updated'], j( $GLOBALS['updated'] ) );
}

echo "the card template\n";
$card = file_get_contents( $root . '/template-parts/product/fish-card.php' );
check( 'the card asks FisHotel_Card_Price for an unavailable product', false !== strpos( $card, 'FisHotel_Card_Price::is_unavailable( $product )' ) );
check( 'and prints its footer in place of the empty price row', false !== strpos( $card, 'FisHotel_Card_Price::render( $product )' ) );
check( 'the Coming Soon line still wins', strpos( $card, 'fishotel_cs_render_card_line' ) < strpos( $card, 'FisHotel_Card_Price::render' ) );
check( 'every other card keeps its price row as before', false !== strpos( $card, '<span class="fh-fish-card__price"><?php echo $product->get_price_html(); ?></span>' ) );
$src = file_exists( $file ) ? file_get_contents( $file ) : '';
check( 'the rule is the product page\'s: simple or variable, not purchasable', false !== strpos( $src, "in_array( \$product->get_type(), [ 'simple', 'variable' ], true )" ) && false !== strpos( $src, '! $product->is_purchasable()' ) );
check( 'a gift card, a Coming Soon fish and an Amazon medication are not "unavailable"', false !== strpos( $src, "'_gift_card'" ) && false !== strpos( $src, 'fishotel_cs_release_ts' ) && false !== strpos( $src, 'fishotel_med_is_amazon_panel' ) );
check( 'the module is loaded (a live line of functions.php, not a comment)', in_array( "'/inc/card-price.php'", array_column( array_filter( token_get_all( (string) file_get_contents( $root . '/functions.php' ) ), 'is_array' ), 1 ), true ) );

echo "the muted style\n";
$css = file_get_contents( $root . '/assets/css/main.css' );
check( 'a muted price row for an unavailable card', (bool) preg_match( '/\.fh-fish-card__price--unavailable\s*\{[^}]*color:/', $css ) );

echo $failures ? "\n$failures FAILED\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
