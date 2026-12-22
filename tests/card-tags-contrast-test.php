<?php
/**
 * Test for the colours of the tag line on a shop card (v1.37.0,
 * assets/css/main.css): "In Stock — Ready to Ship", "Only 3 left in stock",
 * "Last one — Just 1 left", "Sold Out" and "Arriving Soon" stand under the
 * picture straight on the card's tile, with no box of their own. The tile
 * is a white tint over the page's grey, stronger while the mouse is on the
 * card; every tag must be at least 4.5:1 on both. No browser: the
 * stylesheet is read as text and the colours worked out here (WCAG 2
 * contrast). Until 1.36.2 the tags sat on the picture in solid boxes.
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

/** A see-through colour laid over a solid one, in whole steps as a screen paints it. */
function over( $top, $under ) {
	$out = [];
	for ( $i = 0; $i < 3; $i++ ) $out[] = (int) round( $top[ $i ] * $top[3] + $under[ $i ] * ( 1 - $top[3] ) );
	$out[] = 1.0;
	return $out;
}

echo "the tile\n";
$page  = rgba( 'var(--fh-bg)', $vars );
$tiles = [];
foreach ( [ 'at rest' => '.fh-fish-card', 'under the mouse' => '.fh-fish-card:hover' ] as $when => $sel ) {
	$d    = decls( $main, $sel );
	$tint = rgba( isset( $d['background'] ) ? $d['background'] : '', $vars );
	check( "$when: a tint over the page grey", null !== $tint && null !== $page );
	if ( $tint && $page ) $tiles[ $when ] = over( $tint, $page );
}
check( 'at rest #2a2a2a, under the mouse #323232', [ 'at rest' => [ 42, 42, 42, 1.0 ], 'under the mouse' => [ 50, 50, 50, 1.0 ] ] === $tiles, json_encode( $tiles ) );

$base = decls( $main, '.fh-fish-card__tag' );
$tags = [
	'In stock'      => '.fh-fish-card__tag',
	'Only N left'   => '.fh-fish-card__tag[data-state="low"]',
	'Last one'      => '.fh-fish-card__tag[data-state="last"]',
	'Sold out'      => '.fh-fish-card__tag[data-state="soldout"]',
	'Arriving Soon' => '.fh-fish-card__tag[data-state="arriving"]',
];
$seen = [];
foreach ( $tags as $label => $sel ) {
	echo "$label\n";
	$own = decls( $main, $sel );
	$d   = array_merge( $base, $own );
	$f   = rgba( isset( $own['color'] ) ? $own['color'] : '', $vars );
	check( 'a solid colour of its own', null !== $f && $f[3] >= 1.0 && ! in_array( $f, $seen, true ) );
	$seen[] = $f;
	check( 'no box, no background, no border, not laid over anything', ! array_intersect( [ 'background', 'background-color', 'border', 'box-shadow', 'padding', 'position' ], array_keys( $d ) ), implode( ', ', array_keys( $d ) ) );
	foreach ( $tiles as $when => $tile ) {
		$r = $f ? ratio( $f, $tile ) : 0;
		check( sprintf( '%s: %.2f:1 is at least 4.5:1', $when, $r ), $r >= 4.5 );
	}
}

echo $failures ? "\n$failures FAILED\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
