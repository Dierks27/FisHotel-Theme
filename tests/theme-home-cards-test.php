<?php
/**
 * Theme home (v1.36.0): the card page opens every theme page.
 *
 *   php tests/theme-home-cards-test.php
 *
 * The FisHotel Misc "One FisHotel menu" gives the theme one entry,
 * "FisHotel Theme (website look)", which opens this card page; its twelve
 * pages are reached from the cards. Until 1.35 the grid had no card for
 * Cart Page or Checkout Page, so with the menu on those two pages could not
 * be reached by clicking. This renders the real Theme home through a few
 * WordPress stand-ins and checks:
 *   - every page in FisHotel_Admin_Settings::pages() (but Theme home itself)
 *     has exactly one card, linking to admin.php?page=<its slug>;
 *   - the cards keep the sidebar's order, Cart and Checkout after Product;
 *   - each card's title is the page's own title;
 *   - the heading stays "FisHotel Theme" and the line under it says
 *     "website look", the words the menu entry uses;
 *   - someone who may not manage options is refused, as before.
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

$GLOBALS['fh_can'] = true;
function add_action() { return true; }
function add_filter() { return true; }
function current_user_can( $cap ) { return (bool) $GLOBALS['fh_can']; }
function esc_html__( $s, $d = '' ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return str_replace( '&', '&#038;', (string) $s ); }
function admin_url( $p = '' ) { return 'https://shop.test/wp-admin/' . $p; }
class FH_Cards_Die extends Exception {}
function wp_die( $m = '' ) { throw new FH_Cards_Die( (string) $m ); }

require_once dirname( __DIR__ ) . '/inc/admin-settings.php';

$failures = 0;
$passes   = 0;
function check( $label, $ok, $detail = '' ) {
	global $failures, $passes;
	if ( $ok ) {
		$passes++;
		echo "  ok   $label\n";
	} else {
		$failures++;
		echo "  FAIL $label" . ( '' !== $detail ? " — $detail" : '' ) . "\n";
	}
}

function fh_cards_render() {
	ob_start();
	try {
		FisHotel_Admin_Settings::render_dashboard();
	} catch ( FH_Cards_Die $e ) {
		ob_end_clean();
		return [ 'died' => $e->getMessage() ];
	}
	return [ 'html' => ob_get_clean() ];
}

echo "\nTheme home has a card for every theme page\n";
$out  = fh_cards_render();
$html = $out['html'] ?? '';
check( 'it renders', '' !== $html, $out['died'] ?? '' );
preg_match_all( '~<a class="fh-dash-card" href="https://shop\.test/wp-admin/admin\.php\?page=([a-z0-9-]+)">\s*<strong>([^<]*)</strong>~', $html, $m );
$card_slugs  = $m[1];
$card_titles = array_combine( $m[1], $m[2] );

$pages = FisHotel_Admin_Settings::pages();
unset( $pages['fishotel-theme'] );
$want = array_keys( $pages );
foreach ( $want as $slug ) {
	check( "a card for $slug", 1 === count( array_keys( $card_slugs, $slug, true ) ), 'cards: ' . implode( ', ', $card_slugs ) );
}
check( 'no card for a page that does not exist', [] === array_values( array_diff( $card_slugs, $want ) ), implode( ', ', array_diff( $card_slugs, $want ) ) );
check( 'the cards keep the sidebar order', $want === $card_slugs, implode( ', ', $card_slugs ) );
check( 'Cart Page and Checkout Page come right after Product Page',
	array_slice( $card_slugs, 2, 3 ) === [ 'fishotel-product', 'fishotel-cart', 'fishotel-checkout' ] );
check( 'Cart card title is the page title', 'Cart Page' === ( $card_titles['fishotel-cart'] ?? null ) );
check( 'Checkout card title is the page title', 'Checkout Page' === ( $card_titles['fishotel-checkout'] ?? null ) );
check( 'Cart card says what is on the page (presets)', (bool) preg_match( '~page=fishotel-cart">\s*<strong>Cart Page</strong>\s*<span>[^<]*presets[^<]*</span>~', $html ) );
check( 'Checkout card says what is on the page (delivery date heading)', (bool) preg_match( '~page=fishotel-checkout">\s*<strong>Checkout Page</strong>\s*<span>[^<]*DELIVERY DATE[^<]*</span>~', $html ) );

echo "\nThe heading and the words the menu uses\n";
check( 'heading stays "FisHotel Theme"', false !== strpos( $html, '<h1>FisHotel Theme</h1>' ) );
check( 'the line under it says "website look"', (bool) preg_match( '~</h1>\s*<p[^>]*>[^<]*website look~i', $html ) );

echo "\nOnly people who may manage options\n";
$GLOBALS['fh_can'] = false;
$out = fh_cards_render();
check( 'refused', isset( $out['died'] ) && false !== strpos( $out['died'], 'permission' ) );

echo "\n$passes passed, $failures failed\n";
exit( $failures ? 1 : 0 );
