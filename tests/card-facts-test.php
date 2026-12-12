<?php
/**
 * Test for inc/card-facts.php — the one quiet line on a fish's shop card
 * (v1.31.0): "Grows to 8"" and "Reef safe", read from the fish's own Max
 * Length and Reef Safe fields.
 *
 *  - which words each Reef Safe value prints, and that anything else
 *    prints nothing;
 *  - how the free-text Max Length is read: every inch mark becomes ",
 *    brackets and "up to" go, and a size with no unit (or a long one)
 *    prints nothing at all;
 *  - a fish with neither fact has no line; a product that is not a fish
 *    has no new markup;
 *  - where the line is printed (the shop card only, never "More
 *    Available Now"), and that drawing it asks the database nothing new.
 *
 * No WordPress, no database. Every fish and size below is invented.
 *
 *   php tests/card-facts-test.php
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['meta']      = [];
$GLOBALS['fish']      = [];
$GLOBALS['meta_asks'] = [];
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function get_post_meta( $id, $key, $single = false ) {
	$GLOBALS['meta_asks'][] = $key;
	return $GLOBALS['meta'][ $id ][ $key ] ?? '';
}
function fishotel_is_quarantined_fish( $id = null ) { return in_array( (int) $id, $GLOBALS['fish'], true ); }

require_once dirname( __DIR__ ) . '/inc/card-facts.php';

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
/** The visible words of a line, facts joined by " | ". */
function words( $html ) {
	preg_match_all( '~<span class="fh-fish-card__fact[^"]*">(.*?)</span>~s', $html, $m );
	return implode( ' | ', array_map( function ( $t ) { return html_entity_decode( $t, ENT_QUOTES, 'UTF-8' ); }, $m[1] ) );
}

$C = 'FisHotel_Card_Facts';

// ── Max Length → the size on the card ───────────────────────────────────
echo "size\n";
$sizes = [
	// typed                                  => printed
	'8 inches (20 cm)'                        => 'Grows to 8"',
	'3.3 inches (8.5 cm)'                     => 'Grows to 3.3"',
	'Up to 12.5 inches'                       => 'Grows to 12.5"',
	'up to 4 in'                              => 'Grows to 4"',
	'5 in.'                                   => 'Grows to 5"',
	'3.5"'                                    => 'Grows to 3.5"',
	"6\u{201D}"                               => 'Grows to 6"',
	"7\u{2033}"                               => 'Grows to 7"',
	"4.5''"                                   => 'Grows to 4.5"',
	'1 inch'                                  => 'Grows to 1"',
	'2 Inches'                                => 'Grows to 2"',
	'Maximum 9 inches'                        => 'Grows to 9"',
	'Max. 9 inches'                           => 'Grows to 9"',
	'Max length: 10 in'                       => 'Grows to 10"',
	'About 3 inches.'                         => 'Grows to 3"',
	'Approx. 14 inches'                       => 'Grows to 14"',
	'~2.5 inches'                             => 'Grows to 2.5"',
	'3-4 inches'                              => 'Grows to 3-4"',
	'20 cm'                                   => 'Grows to 20 cm',
	'20cm [8 in]'                             => 'Grows to 20cm',
	'45 mm'                                   => 'Grows to 45 mm',
	'  8   inches  '                          => 'Grows to 8"',
	'<b>8 inches</b>'                         => 'Grows to 8"',
	'8&quot;'                                 => 'Grows to 8"',
	// v1.31.0 review: a space before a typed inch mark is dropped, so every
	// card writes it the same way; a script's or a style's text is removed
	// with its tags and never reaches the card.
	'8 "'                                     => 'Grows to 8"',
	'8 &quot;'                                => 'Grows to 8"',
	'3 - 4 "'                                 => 'Grows to 3 - 4"',
	'<b>8 in</b><script>x</script>'           => 'Grows to 8"',
	'<script>var a = 1;</script>6 in'         => 'Grows to 6"',
	'<style>b { color: red }</style>5 cm'     => 'Grows to 5 cm',
	// v1.31.0 review: a half (or a quarter) is part of the number, and two
	// curly apostrophes or two primes (what a word processor makes of '')
	// are an inch mark too.
	"5\u{00BD} in"                            => "Grows to 5\u{00BD}\"",
	"5 \u{00BD} inches"                       => "Grows to 5 \u{00BD}\"",
	"3\u{00BC}\""                             => "Grows to 3\u{00BC}\"",
	"8\u{2019}\u{2019}"                       => 'Grows to 8"',
	"8\u{2032}\u{2032}"                       => 'Grows to 8"',
	"\u{00BD} in"                             => "Grows to \u{00BD}\"",
	"8\u{2019}"                               => '',
	// No unit, no digit, or too long: nothing at all.
	'8'                                       => '',
	'12.5'                                    => '',
	'Large'                                   => '',
	'inches'                                  => '',
	'Males to 2.5 inches, females smaller'    => '',
	'8 inches in the wild, less in a tank'    => '',
	'5 individuals'                           => '',
	'3 months'                                => '',
	'(20 cm)'                                 => '',
	''                                        => '',
	'   '                                     => '',
];
foreach ( $sizes as $typed => $printed ) {
	$got = $C::size( $typed );
	check( j( $typed ) . ' → ' . ( '' === $printed ? 'nothing' : $printed ), $printed === $got, j( $got ) );
}
check( 'null and a number are read like text', '' === $C::size( null ) && '' === $C::size( 8 ) );
$all_marks = true;
foreach ( $sizes as $typed => $printed ) {
	$got = $C::size( $typed );
	if ( '' !== $got && preg_match( '/inch|\bin\b|[\x{2033}\x{201D}\x{2019}\x{2032}\']/u', $got ) ) {
		$all_marks = false;
	}
}
check( 'every inch mark that is printed is the same one: "', $all_marks );
check( 'no printed size is longer than "Grows to" + 16 characters', ! array_filter( array_map( [ $C, 'size' ], array_keys( $sizes ) ), function ( $s ) { return strlen( $s ) > strlen( 'Grows to ' ) + 16; } ) );
check( 'the word is "Grows to" (the other choice, "Max", reads as the biggest size on sale)', 'Grows to' === $C::SIZE_WORD );

// ── Reef Safe → the words on the card ───────────────────────────────────
echo "reef\n";
check( 'yes → Reef safe', [ 'key' => 'yes', 'label' => 'Reef safe' ] === $C::reef( 'yes' ) );
check( 'caution → Reef safe with caution', [ 'key' => 'caution', 'label' => 'Reef safe with caution' ] === $C::reef( 'caution' ) );
check( 'no → Not reef safe', [ 'key' => 'no', 'label' => 'Not reef safe' ] === $C::reef( 'no' ) );
check( 'capitals and spaces around a stored value are forgiven', 'Reef safe' === ( $C::reef( ' Yes ' )['label'] ?? '' ) );
check( 'not set, or any other value: nothing', null === $C::reef( '' ) && null === $C::reef( 'maybe' ) && null === $C::reef( 'With Caution' ) && null === $C::reef( null ) && null === $C::reef( '1' ) );

// ── The line ────────────────────────────────────────────────────────────
echo "the line\n";
$line = $C::html( true, '8 inches (20 cm)', 'yes' );
check( 'Max Length and Reef Safe = Yes: Grows to 8" and Reef safe', 'Grows to 8" | Reef safe' === words( $line ), words( $line ) );
check( 'the markup is the design\'s: one div, one span per fact, the reef span carries its state',
	1 === substr_count( $line, '<div class="fh-fish-card__facts">' )
	&& false !== strpos( $line, '<span class="fh-fish-card__fact">Grows to 8&quot;</span>' )
	&& false !== strpos( $line, '<span class="fh-fish-card__fact fh-fish-card__fact--reef fh-fish-card__fact--reef-yes">Reef safe</span>' ),
	$line
);
check( 'With Caution', 'Grows to 4.5" | Reef safe with caution' === words( $C::html( true, '4.5 inches', 'caution' ) ) && false !== strpos( $C::html( true, '4.5 inches', 'caution' ), 'fh-fish-card__fact--reef-caution' ) );
check( 'No', 'Grows to 12.5" | Not reef safe' === words( $C::html( true, 'Up to 12.5 inches', 'no' ) ) && false !== strpos( $C::html( true, 'Up to 12.5 inches', 'no' ), 'fh-fish-card__fact--reef-no' ) );
check( 'only Max Length', 'Grows to 3.5"' === words( $C::html( true, '3.5"', '' ) ) && false === strpos( $C::html( true, '3.5"', '' ), '--reef' ) );
check( 'only Reef Safe', 'Reef safe' === words( $C::html( true, '', 'yes' ) ) );
check( 'a size with no unit leaves the reef fact alone on the line', 'Reef safe' === words( $C::html( true, '8', 'yes' ) ) );
check( 'a Reef Safe value that is not yes / no / caution prints nothing for reef', 'Grows to 8"' === words( $C::html( true, '8 in', 'sometimes' ) ) );
check( 'neither: no line at all (no dash, no "unknown", no empty row)', '' === $C::html( true, '', '' ) && '' === $C::html( true, 'Large', 'maybe' ) );
check( 'not a fish: nothing, whatever its fields hold', '' === $C::html( false, '8 inches', 'yes' ) );
$every = '';
foreach ( $sizes as $typed => $printed ) {
	foreach ( [ 'yes', 'no', 'caution', '', 'x' ] as $reef ) {
		$every .= $C::html( true, $typed, $reef );
	}
}
check( 'no line ever says unknown, n/a, a dash or a question mark', ! preg_match( '/unknown|n\/a|>\s*[-–—?]\s*</i', $every ) );
check( 'nothing but the facts is in the markup: no data attribute, no id, no link, no script', ! preg_match( '/data-|\bid=|<a\b|<script|style=/i', $every ) );

// ── fishotel_card_facts(): the fish's two fields, and only those ────────
echo "fishotel_card_facts()\n";
$GLOBALS['fish']      = [ 11, 12, 13 ];
$GLOBALS['meta'][11]  = [ '_fh_max_length' => '8 inches (20 cm)', '_fh_reef_safe' => 'yes', '_fh_notes' => 'STAFF-NOTE-MARKER', '_fh_region' => 'Red Sea', '_fh_foods_feeding' => 'CARE-MARKER' ];
$GLOBALS['meta'][12]  = [ '_fh_notes' => 'STAFF-NOTE-MARKER' ];
$GLOBALS['meta'][13]  = [ '_fh_max_length' => '<script>alert(1)</script>4 in', '_fh_reef_safe' => 'caution' ];
$GLOBALS['meta'][20]  = [ '_fh_max_length' => '8 inches', '_fh_reef_safe' => 'yes' ]; // a medication someone filled fish fields on
$GLOBALS['meta_asks'] = [];
$out = fishotel_card_facts( 11 );
check( 'a fish with both facts', 'Grows to 8" | Reef safe' === words( $out ), $out );
check( 'it reads Max Length and Reef Safe and no other field', [ '_fh_max_length', '_fh_reef_safe' ] === $GLOBALS['meta_asks'], j( $GLOBALS['meta_asks'] ) );
check( 'staff notes, region and care text are not on the card', false === strpos( $out, 'MARKER' ) && false === strpos( $out, 'Red Sea' ) );
check( 'a fish with neither fact: an empty string', '' === fishotel_card_facts( 12 ) );
$out13 = fishotel_card_facts( 13 );
check( 'typed markup never reaches the card (the script and its text go; the size after it is kept)', false === strpos( $out13, '<script' ) && false === strpos( $out13, 'alert' ) && 'Grows to 4" | Reef safe with caution' === words( $out13 ), $out13 );
$GLOBALS['meta_asks'] = [];
check( 'not a fish (medication, food, gift card, sticker, invoice, dry goods): an empty string', '' === fishotel_card_facts( 20 ) );
check( 'and its fields are not even read', [] === $GLOBALS['meta_asks'] );
check( 'no product: an empty string', '' === fishotel_card_facts( 0 ) );

// ── Where it is printed ─────────────────────────────────────────────────
echo "where\n";
$root = dirname( __DIR__ );
$card = file_get_contents( $root . '/template-parts/product/fish-card.php' );
check( 'the shop card calls it once, right after the Latin line and before the price',
	1 === substr_count( $card, 'fishotel_card_facts(' )
	&& strpos( $card, 'fh-fish-card__latin' ) < strpos( $card, 'fishotel_card_facts(' )
	&& strpos( $card, 'fishotel_card_facts(' ) < strpos( $card, 'fh-fish-card__footer' )
);
check( 'the call is guarded, so the card still draws if the file is missing', false !== strpos( $card, "function_exists( 'fishotel_card_facts' )" ) );
$pdp = file_get_contents( $root . '/woocommerce/single-product.php' );
check( '"More Available Now" on the fish page carries no facts line', false === strpos( $pdp, 'fishotel_card_facts' ) && false === strpos( $pdp, 'fh-fish-card__facts' ) );
$other = [];
foreach ( [ 'archive-product.php', 'search.php', 'front-page.php', 'inc/shop-load-more.php', 'inc/template-functions.php', 'parts', 'inc/compatibility-guide-rest.php' ] as $rel ) {
	$paths = is_dir( "$root/$rel" ) ? glob( "$root/$rel/*.php" ) : [ "$root/$rel" ];
	foreach ( $paths as $p ) {
		if ( false !== strpos( (string) file_get_contents( $p ), 'fishotel_card_facts' ) ) {
			$other[] = $rel;
		}
	}
}
check( 'no other template prints it: shop, category, Load More, home and search all go through the one card', [] === $other, j( $other ) );
$src = file_get_contents( $root . '/inc/card-facts.php' );
check( 'drawing a card asks the database nothing new: no query, no product load, no term look-up, no option',
	! preg_match( '/\b(WP_Query|get_posts|wc_get_product|wc_get_products|get_terms|get_the_terms|wp_get_post_terms|wp_get_object_terms|get_option|\$wpdb|get_post\s*\()/', $src )
);
check( 'nothing is stored and nothing typed is changed', ! preg_match( '/\b(update_post_meta|add_post_meta|delete_post_meta|update_option|wp_update_post)\b/', $src ) );
check( 'no Clean Room data, no REST route, no JSON', ! preg_match( '/cleanroom|register_rest_route|json_encode/i', $src ) );
check( 'loaded by functions.php (a live line, not a comment)', in_array( "'/inc/card-facts.php'", array_column( array_filter( token_get_all( (string) file_get_contents( $root . '/functions.php' ) ), 'is_array' ), 1 ), true ) );

// ── The styles ──────────────────────────────────────────────────────────
echo "styles\n";
$css = file_get_contents( $root . '/assets/css/main.css' );
check( 'the line is 11px in the body grey, under the Latin name', (bool) preg_match( '/\.fh-fish-card__facts \{[^}]*font-size: 11px;[^}]*color: var\(--fh-text-2\);/s', $css ) );
check( 'a fact never breaks in the middle; the second fact drops to a second line on a narrow card', (bool) preg_match( '/\.fh-fish-card__facts \{[^}]*flex-wrap: wrap;/s', $css ) && (bool) preg_match( '/\.fh-fish-card__fact \{\s*white-space: nowrap;/', $css ) );
check( 'the price line is pinned to the bottom of the tile, so a row stays level', (bool) preg_match( '/\.fh-fish-card-wrap > \.fh-fish-card \.fh-fish-card__footer \{\s*margin-top: auto;/', $css ) );
check( 'the pin is scoped to the shop card (the Build-a-Tank tool has its own .fh-fish-card)', false === strpos( $css, "\n.fh-fish-card__footer {\n  margin-top: auto" ) && (bool) preg_match( '/\.fh-fish-card-wrap > \.fh-fish-card \{\s*display: flex;\s*flex-direction: column;/', $css ) );
check( 'green dot = yes, amber dot = with caution, amber ring = no',
	(bool) preg_match( '/\.fh-fish-card__fact--reef::before \{[^}]*background: var\(--fh-green\);/s', $css )
	&& (bool) preg_match( '/\.fh-fish-card__fact--reef-caution::before \{\s*background: var\(--fh-amber\);/', $css )
	&& (bool) preg_match( '/\.fh-fish-card__fact--reef-no::before \{[^}]*background: transparent;[^}]*box-shadow: inset 0 0 0 1\.5px var\(--fh-amber\);/s', $css )
);
check( 'no new font, image or script in the new CSS', ! preg_match( '/\.fh-fish-card__fact[^{}]*\{[^}]*(url\(|@import|font-family)/', $css ) );

echo "\n" . ( $failures ? "$failures FAILED" : 'all passed' ) . "\n";
exit( $failures ? 1 : 0 );
