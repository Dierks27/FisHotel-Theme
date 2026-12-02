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
if ( ! function_exists( 'add_action' ) ) { function add_action() {} }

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
}

echo "the footer\n";
if ( $has ) {
	$none = $C::footer_html( null, '' );
	check( 'no price ever: "Unavailable" alone', false !== strpos( $none, '>Unavailable<' ) && false === strpos( $none, 'Last price' ), $none );
	$one = $C::footer_html( [ 'amount' => 129.0, 'many' => false ], '<span class="woocommerce-Price-amount amount">$129.00</span>' );
	check( '"Unavailable" and "Last price $129.00"', false !== strpos( $one, '>Unavailable<' ) && false !== strpos( $one, 'Last price <span class="woocommerce-Price-amount amount">$129.00</span>' ), $one );
	$many = $C::footer_html( [ 'amount' => 89.5, 'many' => true ], '$89.50' );
	check( 'several sizes: "Last price from $89.50"', false !== strpos( $many, 'Last price from $89.50' ), $many );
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
check( 'the module is loaded', false !== strpos( file_get_contents( $root . '/functions.php' ), "'/inc/card-price.php'" ) );

echo "the muted style\n";
$css = file_get_contents( $root . '/assets/css/main.css' );
check( 'a muted price row for an unavailable card', (bool) preg_match( '/\.fh-fish-card__price--unavailable\s*\{[^}]*color:/', $css ) );

echo $failures ? "\n$failures FAILED\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
