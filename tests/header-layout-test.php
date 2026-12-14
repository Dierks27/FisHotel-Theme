<?php
/**
 * Test for the desktop header's layout A (v1.36.1): the left menu's links
 * end next to the logo and the right menu's links begin next to it, the
 * same distance on both sides; the account / cart icons stay at the far
 * right and keep their 20px left margin; the link next to the logo opens
 * its dropdown away from the logo. All of it only inside
 * "@media (min-width: 769px)", so the phone / tablet drawer is untouched.
 *
 * Fails when:
 *   - the header rules go back to 1.36.0's (the two menus' auto margins or
 *     the two dropdown rules are gone or changed);
 *   - the icons lose their 20px left margin, or a rule gives them an auto
 *     margin;
 *   - one of the trial body classes (fh-nav-hug, fh-nav-spread,
 *     fh-nav-justify) is anywhere in the theme;
 *   - a layout-A rule sits outside the desktop media query;
 *   - any other rule touches the icons' left margin, or a later rule sets
 *     the header menus' margins (that would bring 1.36.0's layout back);
 *   - at 769–1100px the scrolled header's logo no longer keeps its place,
 *     so the links would slide sideways as the header shrinks.
 *
 * The browser check is tests/header-layout-browser.test.js (skipped where
 * Playwright is not installed) and the build notes; this test reads the
 * stylesheet and the scripts as text.
 *
 *   php tests/header-layout-test.php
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

/**
 * Every style rule of a stylesheet with the at-rules it sits in.
 *
 * @return array<int, array{media: string, selectors: string[], decls: array<string, string>}>
 */
function header_layout_rules( $css ) {
	$css   = preg_replace( '~/\*.*?\*/~s', '', $css );
	$rules = array();
	$stack = array();
	$buf   = '';
	$len   = strlen( $css );
	for ( $i = 0; $i < $len; $i++ ) {
		$c = $css[ $i ];
		if ( '{' === $c ) {
			$head = trim( $buf );
			$buf  = '';
			if ( '' !== $head && '@' === $head[0] ) {
				$stack[] = preg_replace( '/\s+/', ' ', $head );
				continue;
			}
			$end  = strpos( $css, '}', $i );
			$body = substr( $css, $i + 1, $end - $i - 1 );
			$i    = $end;
			$decls = array();
			foreach ( explode( ';', $body ) as $d ) {
				$parts = explode( ':', $d, 2 );
				if ( 2 === count( $parts ) ) {
					$decls[ strtolower( trim( $parts[0] ) ) ] = preg_replace( '/\s+/', ' ', trim( $parts[1] ) );
				}
			}
			$rules[] = array(
				'media'     => implode( ' / ', $stack ),
				'selectors' => array_map(
					static function ( $s ) {
						return preg_replace( '/\s+/', ' ', trim( $s ) );
					},
					explode( ',', $head )
				),
				'decls'     => $decls,
			);
		} elseif ( '}' === $c ) {
			array_pop( $stack );
			$buf = '';
		} elseif ( ';' === $c && '' !== trim( $buf ) && '@' === ltrim( $buf )[0] ) {
			$buf = ''; // @import / @charset.
		} else {
			$buf .= $c;
		}
	}
	return $rules;
}

/** Rules that name this exact selector. */
function header_layout_find( $rules, $selector ) {
	$out = array();
	foreach ( $rules as $r ) {
		if ( in_array( $selector, $r['selectors'], true ) ) {
			$out[] = $r;
		}
	}
	return $out;
}

$css   = (string) file_get_contents( $root . '/assets/css/main.css' );
$rules = header_layout_rules( $css );
check( 'main.css was read and parsed', count( $rules ) > 100, count( $rules ) . ' rules' );

$desktop = '@media (min-width: 769px)';

// 1. The links hug the logo: auto margin on each menu's outer side.
$a_rules = array(
	'.site-header__nav--left > .site-header__menu'  => array( 'margin-left', 'auto' ),
	'.site-header__nav--right > .site-header__menu' => array( 'margin-right', 'auto' ),
);
foreach ( $a_rules as $sel => $want ) {
	$found = header_layout_find( $rules, $sel );
	$hit   = array_values(
		array_filter(
			$found,
			static function ( $r ) use ( $want ) {
				return isset( $r['decls'][ $want[0] ] ) && $want[1] === $r['decls'][ $want[0] ];
			}
		)
	);
	check( "$sel { {$want[0]}: {$want[1]} } is there", 1 === count( $hit ), count( $hit ) . ' found' );
	foreach ( $found as $r ) {
		check( "$sel only inside $desktop", $desktop === $r['media'], 'in "' . $r['media'] . '"' );
	}
}

// Nothing else turns the base menus back the 1.36.0 way on desktop: the auto
// margins must come after the "NAV FIXES" margin: 0 (same weight, later wins).
$pos_fix  = strpos( $css, '.site-header__nav .site-header__menu {' );
$pos_hug  = strpos( $css, '.site-header__nav--left > .site-header__menu' );
check( 'the layout-A margins come after the menus\' margin: 0', false !== $pos_fix && false !== $pos_hug && $pos_hug > $pos_fix );

// No rule after the layout-A block sets a margin on the header menus
// themselves (e.g. a later ".site-header__nav .site-header__menu { margin: 0 }"
// would win and bring 1.36.0's layout back).
$a_index = null;
foreach ( $rules as $i => $r ) {
	if ( array_intersect( array( '.site-header__nav--left > .site-header__menu', '.site-header__nav--right > .site-header__menu' ), $r['selectors'] ) ) {
		$a_index = $i;
	}
}
$later = array();
if ( null !== $a_index ) {
	foreach ( array_slice( $rules, $a_index + 1 ) as $r ) {
		foreach ( $r['selectors'] as $s ) {
			if ( ! preg_match( '/\.site-header__menu$/', $s ) ) {
				continue; // only the menu itself, not its links or panels.
			}
			foreach ( $r['decls'] as $prop => $val ) {
				if ( preg_match( '/^margin(-left|-right|-inline|-inline-start|-inline-end)?$/', $prop ) ) {
					$later[] = "$s { $prop: $val }" . ( '' !== $r['media'] ? " in \"{$r['media']}\"" : '' );
				}
			}
		}
	}
}
check( 'no rule after the layout-A block sets the header menus\' margins', null !== $a_index && array() === $later, implode( '; ', $later ) );

// 2. The icons keep their 20px and nothing gives them an auto margin.
$icons = header_layout_find( $rules, '.site-header__icons' );
$base  = array_values(
	array_filter(
		$icons,
		static function ( $r ) {
			return '' === $r['media'];
		}
	)
);
check( '.site-header__icons has one base rule', 1 === count( $base ), count( $base ) . ' found' );
check( '.site-header__icons keeps margin-left: 20px', isset( $base[0]['decls']['margin-left'] ) && '20px' === $base[0]['decls']['margin-left'], isset( $base[0]['decls']['margin-left'] ) ? $base[0]['decls']['margin-left'] : 'none' );
$moved = array();
foreach ( $rules as $r ) {
	foreach ( $r['selectors'] as $s ) {
		if ( false === strpos( $s, 'site-header__icons' ) ) {
			continue;
		}
		foreach ( $r['decls'] as $prop => $val ) {
			if ( ! preg_match( '/^margin(-left|-inline|-inline-start)?$/', $prop ) ) {
				continue;
			}
			// The one base rule may set margin-left: 20px; nothing else may
			// touch the icons' left margin (any value, any selector, any query).
			if ( '' === $r['media'] && '.site-header__icons' === $s && 'margin-left' === $prop && '20px' === $val ) {
				continue;
			}
			$moved[] = "$s { $prop: $val }" . ( '' !== $r['media'] ? " in \"{$r['media']}\"" : '' );
		}
	}
}
check( 'no other rule touches the icons\' left margin', array() === $moved, implode( '; ', $moved ) );

// 2b. At 769–1100px (tagline hidden) the logo box is as wide as the logo
// picture. When the header shrinks on scroll the picture keeps its 60px place
// in the layout and is drawn smaller, so the links next to it stay put.
$tablet = '@media (min-width: 769px) and (max-width: 1100px)';
foreach ( array( '.site-header--compact .site-logo__img', '.site-header--compact .site-logo .custom-logo-link img', '.site-header--compact .site-logo .custom-logo' ) as $sel ) {
	$held = array_values(
		array_filter(
			header_layout_find( $rules, $sel ),
			static function ( $r ) use ( $tablet ) {
				return $tablet === $r['media'];
			}
		)
	);
	$d = isset( $held[0] ) ? $held[0]['decls'] : array();
	check(
		"$sel keeps 60px and is drawn at 0.75 inside $tablet",
		1 === count( $held ) && isset( $d['height'], $d['transform'] ) && '60px !important' === $d['height'] && 'scale(0.75)' === $d['transform'],
		json_encode( $d )
	);
}

// 3. The link next to the logo opens away from it (desktop only).
$dd = array(
	'.site-header__nav--left .site-header__menu > li:last-child:nth-child(-n+4) > .sub-menu' => array( 'auto', '0' ),
	'.site-header__nav--left .site-header__menu > li:nth-child(4) > .sub-menu'               => array( 'auto', '0' ),
	'.site-header__nav--right .site-header__menu > li:first-child > .sub-menu'               => array( '0', 'auto' ),
);
foreach ( $dd as $sel => $want ) {
	$found = header_layout_find( $rules, $sel );
	check( "$sel is there once", 1 === count( $found ), count( $found ) . ' found' );
	if ( 1 === count( $found ) ) {
		$d = $found[0]['decls'];
		check( "$sel → left: {$want[0]}; right: {$want[1]}", isset( $d['left'], $d['right'] ) && $want[0] === $d['left'] && $want[1] === $d['right'], json_encode( $d ) );
		check( "$sel only inside $desktop", $desktop === $found[0]['media'], 'in "' . $found[0]['media'] . '"' );
	}
}
// The hidden 5th link is still hidden (so "the last link shown" is the 4th).
$fifth = header_layout_find( $rules, '.site-header__nav--left .site-header__menu li:nth-child(n+5)' );
check( 'a 5th left link is still hidden', 1 === count( $fifth ) && isset( $fifth[0]['decls']['display'] ) && 'none' === $fifth[0]['decls']['display'] );

// 4. No rule that names the header's menus, icons or panels carries the
// layout outside the desktop query: every rule added for layout A (the five
// selectors above) is inside it, and no rule outside it gives the two menus
// an auto margin.
foreach ( $rules as $r ) {
	foreach ( $r['selectors'] as $s ) {
		if ( preg_match( '/site-header__nav--(left|right)\s*>?\s*\.site-header__menu$/', $s ) && $desktop !== $r['media'] ) {
			check( "$s outside the desktop query", false, 'in "' . $r['media'] . '"' );
		}
		if ( false !== strpos( $s, 'site-header__menu' ) && '' === $r['media'] ) {
			foreach ( $r['decls'] as $prop => $val ) {
				if ( 0 === strpos( $prop, 'margin' ) && false !== strpos( $val, 'auto' ) ) {
					check( "$s has an auto margin outside the desktop query", false, "$prop: $val" );
				}
			}
		}
	}
}

// 5. The three trial body classes are not part of the theme.
$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
$trial = array();
foreach ( $it as $f ) {
	$path = $f->getPathname();
	if ( preg_match( '~/(\.git|vendor|node_modules)/~', $path ) || ! preg_match( '/\.(php|css|js|json|html)$/', $path ) || __FILE__ === $path ) {
		continue;
	}
	if ( preg_match( '/fh-nav-(hug|spread|justify)/', (string) file_get_contents( $path ) ) ) {
		$trial[] = substr( $path, strlen( $root ) + 1 );
	}
}
check( 'no trial body class (fh-nav-hug / fh-nav-spread / fh-nav-justify) in the theme', array() === $trial, implode( ', ', $trial ) );
check( 'main.css has no space-evenly / space-between on the header menus', ! preg_match( '/site-header__menu[^{]*\{[^}]*space-(evenly|between)/', $css ) );

// 6. The dropdown placement script is there, bound without jQuery, desktop only.
$js = (string) file_get_contents( $root . '/assets/js/main.js' );
check( 'main.js exports navPanelPlace', 1 === preg_match( '/module\.exports\s*=\s*\{[^}]*navPanelPlace/', $js ) );
check( 'main.js places a panel on mouseover and focusin', false !== strpos( $js, "addEventListener('mouseover', onNavEnter)" ) && false !== strpos( $js, "addEventListener('focusin', onNavEnter)" ) );
check( 'main.js places panels only at desktop widths', false !== strpos( $js, "matchMedia('(min-width: 769px)')" ) );

echo $failures ? "\n{$failures} failed.\n" : "\nAll passed.\n";
exit( $failures ? 1 : 0 );
