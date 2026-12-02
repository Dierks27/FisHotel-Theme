<?php
/**
 * Test for the tags on a shop card's photo (v1.34.0, assets/css/main.css
 * and assets/css/woocommerce.css): "In stock — Ready to ship", "Only 3
 * left", "Last one", "Sold out", the older status tags and "Arriving Soon"
 * sit on a SOLID background, so they read the same over a light photo and
 * a dark one: every text at least 4.5:1 against its own background, and
 * the same size and place as before. No browser: the stylesheets are read
 * as text and the colours worked out here (WCAG 2 contrast).
 *
 *   php tests/card-tags-contrast-test.php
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
$main = file_get_contents( $root . '/assets/css/main.css' );
$woo  = file_get_contents( $root . '/assets/css/woocommerce.css' );

/** Declarations of every rule whose selector list holds exactly $selector, outside @media, later ones winning. */
function decls( $css, $selector ) {
	$css = preg_replace( '~/\*.*?\*/~s', '', $css );
	// Drop @media blocks (one level of nesting is all these files use).
	$css = preg_replace( '/@media[^{]*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/', '', $css );
	$out = [];
	preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER );
	foreach ( $m as $rule ) {
		$sels = array_map( 'trim', explode( ',', $rule[1] ) );
		if ( ! in_array( $selector, $sels, true ) ) {
			continue;
		}
		foreach ( explode( ';', $rule[2] ) as $d ) {
			if ( strpos( $d, ':' ) === false ) continue;
			list( $k, $v ) = array_map( 'trim', explode( ':', $d, 2 ) );
			$out[ strtolower( $k ) ] = $v;
		}
	}
	return $out;
}
$vars = [];
if ( preg_match( '/:root\s*\{([^}]*)\}/', $main, $rm ) ) {
	preg_match_all( '/(--[\w-]+)\s*:\s*([^;]+);/', $rm[1], $vm, PREG_SET_ORDER );
	foreach ( $vm as $v ) $vars[ $v[1] ] = trim( $v[2] );
}
/** A colour → [ r, g, b, a ] (0-255, alpha 0-1), or null. */
function rgba( $value, $vars ) {
	$value = trim( (string) $value );
	if ( preg_match( '/^var\((--[\w-]+)\)$/', $value, $m ) ) {
		return isset( $vars[ $m[1] ] ) ? rgba( $vars[ $m[1] ], $vars ) : null;
	}
	if ( preg_match( '/^#([0-9a-f]{6})$/i', $value, $m ) ) {
		return [ hexdec( substr( $m[1], 0, 2 ) ), hexdec( substr( $m[1], 2, 2 ) ), hexdec( substr( $m[1], 4, 2 ) ), 1.0 ];
	}
	if ( preg_match( '/^#([0-9a-f]{3})$/i', $value, $m ) ) {
		return [ hexdec( str_repeat( $m[1][0], 2 ) ), hexdec( str_repeat( $m[1][1], 2 ) ), hexdec( str_repeat( $m[1][2], 2 ) ), 1.0 ];
	}
	if ( preg_match( '/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*(?:,\s*([\d.]+)\s*)?\)$/', $value, $m ) ) {
		return [ (int) $m[1], (int) $m[2], (int) $m[3], isset( $m[4] ) ? (float) $m[4] : 1.0 ];
	}
	return null;
}
function lum( $c ) {
	$f = function ( $v ) { $v /= 255; return $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 ); };
	return 0.2126 * $f( $c[0] ) + 0.7152 * $f( $c[1] ) + 0.0722 * $f( $c[2] );
}
function ratio( $a, $b ) {
	$l1 = lum( $a ); $l2 = lum( $b );
	return ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 );
}

$base = decls( $main, '.fh-fish-card__stock' );
$tags = [
	'In stock (.fh-fish-card__stock)'     => [ $main, '.fh-fish-card__stock' ],
	'Only N left (data-state="low")'      => [ $main, '.fh-fish-card__stock[data-state="low"]' ],
	'Last one (data-state="last")'        => [ $main, '.fh-fish-card__stock[data-state="last"]' ],
	'Sold out (data-state="soldout")'     => [ $main, '.fh-fish-card__stock[data-state="soldout"]' ],
	'status tag: available'               => [ $main, '.fh-fish-card__status--available' ],
	'status tag: in quarantine'           => [ $main, '.fh-fish-card__status--qt' ],
	'status tag: reserved'                => [ $main, '.fh-fish-card__status--reserved' ],
	'Arriving Soon (.fh-cs-badge)'        => [ $woo, '.fh-cs-badge' ],
];
foreach ( $tags as $label => $t ) {
	echo "$label\n";
	$d = decls( $t[0], $t[1] );
	if ( 0 === strpos( $t[1], '.fh-fish-card__stock[' ) ) {
		$d = array_merge( $base, $d );
	}
	$bg = isset( $d['background'] ) ? $d['background'] : ( isset( $d['background-color'] ) ? $d['background-color'] : '' );
	$fg = isset( $d['color'] ) ? $d['color'] : '';
	$b  = rgba( $bg, $vars );
	$f  = rgba( $fg, $vars );
	check( 'a background colour is set', null !== $b, $bg );
	check( 'the background is solid (no see-through)', null !== $b && $b[3] >= 1.0, $bg );
	check( 'the text colour is solid', null !== $f && $f[3] >= 1.0, $fg );
	if ( $b && $f ) {
		$r = ratio( $f, $b );
		check( sprintf( 'text contrast %.2f:1 is at least 4.5:1', $r ), $r >= 4.5 );
	}
}

echo "same size and place\n";
check( 'stock tag: 9px (a bit bigger than the 7px of before), bottom 10px, left 10px, padding 5px 10px', '9px' === ( $base['font-size'] ?? '' ) && '10px' === ( $base['bottom'] ?? '' ) && '10px' === ( $base['left'] ?? '' ) && '5px 10px' === ( $base['padding'] ?? '' ) && 'absolute' === ( $base['position'] ?? '' ) );
$cs = decls( $woo, '.fh-cs-badge' );
check( 'Arriving Soon: 11px, top 12px, right 12px, padding 4px 10px', '11px' === ( $cs['font-size'] ?? '' ) && '12px' === ( $cs['top'] ?? '' ) && '12px' === ( $cs['right'] ?? '' ) && '4px 10px' === ( $cs['padding'] ?? '' ) );
$st = decls( $main, '.fh-fish-card__status' );
check( 'status tags: 9px like the stock tag, bottom 10px, left 10px', '9px' === ( $st['font-size'] ?? '' ) && '10px' === ( $st['bottom'] ?? '' ) && '10px' === ( $st['left'] ?? '' ) );

echo $failures ? "\n$failures FAILED\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
