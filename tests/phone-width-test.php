<?php
/**
 * Test for phone widths (v1.34.0): on a phone 320–414px wide no shop page
 * scrolls sideways. What pushed them wider (found in a browser at 320, 360,
 * 390 and 414px on a copy of the site):
 *
 *   - category / shop / tag / search: the sort drop-down sat on one row
 *     with the count and the category buttons (assets/css/main.css);
 *   - cart and checkout: the shipping line's note ("Shipping — Piggybacking
 *     on order #…") could not wrap, and the cart's one column was as wide
 *     as that note (assets/css/woocommerce.css);
 *   - My Account: the page's one column was as wide as its widest word
 *     row (assets/css/my-account.css).
 *
 * Every new rule sits inside "@media (max-width: 767px)", so 768px and
 * wider print exactly as before. The browser check is in the build notes;
 * this test reads the stylesheets as text.
 *
 *   php tests/phone-width-test.php
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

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

$root = dirname( __DIR__ );

/** The text of every "@media (max-width: 767px)" block of a stylesheet. */
function phone_blocks( $css ) {
	$css = preg_replace( '~/\*.*?\*/~s', '', $css );
	preg_match_all( '/@media\s*\(\s*max-width:\s*767px\s*\)\s*\{((?:[^{}]*\{[^{}]*\})*[^{}]*)\}/', $css, $m );
	return implode( "\n", $m[1] );
}
/** Declarations for one selector inside a block of rules. */
function rule( $block, $selector ) {
	$out = [];
	preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $block, $m, PREG_SET_ORDER );
	foreach ( $m as $r ) {
		if ( ! in_array( $selector, array_map( 'trim', explode( ',', $r[1] ) ), true ) ) continue;
		foreach ( explode( ';', $r[2] ) as $d ) {
			if ( strpos( $d, ':' ) === false ) continue;
			list( $k, $v ) = array_map( 'trim', explode( ':', $d, 2 ) );
			$out[ strtolower( $k ) ] = $v;
		}
	}
	return $out;
}
/** The same stylesheet with its phone blocks taken out. */
function without_phone( $css ) {
	$css = preg_replace( '~/\*.*?\*/~s', '', $css );
	return preg_replace( '/@media\s*\(\s*max-width:\s*767px\s*\)\s*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/', '', $css );
}

echo "shop, category, tag and search: the header row\n";
$main  = file_get_contents( $root . '/assets/css/main.css' );
$phone = phone_blocks( $main );
$inner = rule( $phone, '.fh-shop-header__inner' );
check( 'the count, the buttons and the sort drop-down wrap onto more rows', 'wrap' === ( $inner['flex-wrap'] ?? '' ) );
$sort = rule( $phone, '.fh-shop-sort' );
check( 'the sort drop-down is never wider than the row', '100%' === ( $sort['max-width'] ?? '' ) && '0' === ( $sort['min-width'] ?? '' ) );
$filters = rule( $phone, '.fh-shop-filters' );
check( 'the category buttons take a row of their own', '1 1 100%' === ( $filters['flex'] ?? '' ) );
check( 'none of it outside the phone block', false === strpos( without_phone( $main ), 'flex: 1 1 100%' ) );

echo "cart and checkout\n";
$woo   = file_get_contents( $root . '/assets/css/woocommerce.css' );
$phone = phone_blocks( $woo );
check( 'the cart column may shrink below its widest line', 'minmax(0, 1fr)' === ( rule( $phone, '.fh-cart-layout' )['grid-template-columns'] ?? '' ) );
check( 'and so may each card in it', '0' === ( rule( $phone, '.fh-cart-layout > *' )['min-width'] ?? '' ) );
check( 'the cart\'s shipping note wraps', 'normal' === ( rule( $phone, '.fh-cart-ledger__sub' )['white-space'] ?? '' ) );
check( 'the checkout\'s shipping note wraps', 'normal' === ( rule( $phone, '.fh-statement-ledger__label-sub' )['white-space'] ?? '' ) );
$title = rule( $phone, '.fh-cart-item__title' );
check( 'a long fish name in the cart breaks inside a word rather than push the page wider ("Yellowbanded Butterflyfish" at 320px)', 'anywhere' === ( $title['overflow-wrap'] ?? '' ) && '0' === ( $title['min-width'] ?? '' ), json_encode( $title ) );
check( 'wider screens keep the notes on one line as before', false === strpos( without_phone( $woo ), 'minmax(0, 1fr)' ) );

echo "My Account\n";
$acc   = file_get_contents( $root . '/assets/css/my-account.css' );
$phone = phone_blocks( $acc );
check( 'the account column may shrink below its widest row', 'minmax(0, 1fr)' === ( rule( $phone, '.fh-account-shell' )['grid-template-columns'] ?? '' ) );
check( 'and so may the menu and the content', '0' === ( rule( $phone, '.fh-account-shell > *' )['min-width'] ?? '' ) );

echo $failures ? "\n$failures FAILED\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
