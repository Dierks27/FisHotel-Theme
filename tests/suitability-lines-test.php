<?php
/**
 * Test for the typed "Aquarium Suitability" line (v1.34.0,
 * inc/product-facts.php): the product page's "About This Fish" text never
 * shows it — any capitalisation, with or without a bullet or bold, also
 * when it is one line of a paragraph — through the same pure rules as the
 * other labelled lines (prose() and rich()). The stored description is
 * never changed: the line is left out of what is printed. Everything else
 * in the text stays. No WordPress, no database.
 *
 *   php tests/suitability-lines-test.php
 *
 * All fish and text below are invented.
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );

require_once dirname( __DIR__ ) . '/inc/product-facts.php';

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

$F = 'FisHotel_Product_Facts';

echo "the rule for one line\n";
$has = method_exists( $F, 'always_hidden' );
check( 'FisHotel_Product_Facts::always_hidden() exists', $has );
$hidden = [
	'Aquarium Suitability: Hardy',
	'aquarium suitability: hardy',
	'AQUARIUM SUITABILITY: HARDY',
	'Aquarium Suitability - Moderate',
	'Aquarium Suitability – Expert only',
	'Aquarium Suitability | Hardy',
	"Aquarium Suitability\tHardy",
	'• Aquarium Suitability: Hardy',
	'* Aquarium Suitability: Hardy',
	'- Aquarium Suitability: Hardy',
	'** Aquarium Suitability:** Hardy',
	'Aquarium  Suitability:Hardy',
	'Aquarium Suitability Index: 4 of 5',
	'Aquarium Suitability Rating: 3',
	'Aquarium Suitability:',
	'Aquarium Suitability',
];
foreach ( $hidden as $line ) {
	check( 'hidden: ' . j( $line ), $has && true === $F::always_hidden( $line ) );
}
$kept = [
	'Aquarium suitability is good for a first fish.',
	'Its aquarium suitability: see below — no, this line starts with other words',
	'Suitability: Hardy',
	'Temperament: Peaceful',
	'Hardy in the aquarium.',
	'',
];
foreach ( $kept as $line ) {
	check( 'kept: ' . j( $line ), $has && false === $F::always_hidden( $line ) );
}

echo "prose() — the plain text\n";
$cases = [
	[ "<p>A calm goby.</p>\n<p>Aquarium Suitability: Hardy</p>\n<p>Eats mysis.</p>", "A calm goby.\n\nEats mysis." ],
	[ "<p>A calm goby.<br>Aquarium Suitability: Hardy<br>Eats mysis.</p>", "A calm goby.\nEats mysis." ],
	[ "<p>A calm goby.<br><strong>Aquarium suitability:</strong> Moderate<br>Eats mysis.</p>", "A calm goby.\nEats mysis." ],
	[ "<ul><li>Aquarium Suitability: Hardy</li><li>Grows slowly</li></ul>", 'Grows slowly' ],
	[ "<p>Aquarium Suitability:</p><p>Hardy</p><p>Eats mysis and brine shrimp every day.</p>", 'Eats mysis and brine shrimp every day.' ],
	[ "<p>Aquarium Suitability:</p><p>This fish settles in well with peaceful tankmates of its own size.</p>", 'This fish settles in well with peaceful tankmates of its own size.' ],
	[ "<p>Aquarium suitability is good for a first fish.</p>", 'Aquarium suitability is good for a first fish.' ],
];
foreach ( $cases as $i => $c ) {
	$got = $F::prose( $c[0], [] );
	check( 'prose case ' . ( $i + 1 ), $got === $c[1], 'got ' . j( $got ) );
}
// Filled-field rule unchanged next to it.
$got = $F::prose( "<p>Temperament: Peaceful<br>Aquarium Suitability: Hardy<br>Eats mysis.</p>", [] );
check( 'an empty field keeps its own labelled line', $got === "Temperament: Peaceful\nEats mysis.", j( $got ) );
$got = $F::prose( "<p>Temperament: Peaceful<br>Aquarium Suitability: Hardy<br>Eats mysis.</p>", [ 'temperament' ] );
check( 'a filled field hides its line as before', $got === 'Eats mysis.', j( $got ) );

echo "rich() — the text with its formatting\n";
$r = $F::rich( "<p>A calm goby.<br>Aquarium Suitability: Hardy<br>Eats <em>mysis</em>.</p>\n<p>Second paragraph.</p>", [] );
check( 'a line inside a paragraph goes, the paragraph stays', $r['html'] === '<p>A calm goby.<br>Eats <em>mysis</em>.</p><p>Second paragraph.</p>', j( $r['html'] ) );
check( 'not the plain fallback', false === $r['plain'] );
$r = $F::rich( "<p>One.</p><p><strong>AQUARIUM SUITABILITY:</strong> Moderate</p><p>Two.</p>", [] );
check( 'a bold label in its own paragraph', $r['html'] === '<p>One.</p><p>Two.</p>', j( $r['html'] ) );
$r = $F::rich( "<ul><li>Grows slowly</li><li>• Aquarium Suitability: Hardy</li><li>Reef safe</li></ul>", [] );
check( 'a list item goes, the list stays', $r['html'] === '<ul><li>Grows slowly</li><li>Reef safe</li></ul>', j( $r['html'] ) );
$r = $F::rich( "<p>Aquarium Suitability:<br>Hardy</p><p>Eats mysis.</p>", [] );
check( 'the label alone and its one-word answer under it both go', $r['html'] === '<p>Eats mysis.</p>', j( $r['html'] ) );
$r = $F::rich( "<p>Aquarium Suitability: Hardy</p>", [] );
check( 'a description that is only that line prints nothing', $r['html'] === '', j( $r['html'] ) );
$r = $F::rich( "<blockquote><p>Fun Facts:</p><p>Night Owl: sleeps in a cocoon.</p><p>Aquarium Suitability: Hardy</p></blockquote>", [] );
check( 'not turned into a fun fact', 1 === count( $r['fun_facts'] ) && false === strpos( j( $r ), 'Suitability' ), j( $r ) );
$r = $F::rich( "<p>Aquarium suitability is good for a first fish.</p>", [] );
check( 'a sentence that only starts with the words stays', $r['html'] === '<p>Aquarium suitability is good for a first fish.</p>', j( $r['html'] ) );

echo "the stored text is never changed\n";
$src = file_get_contents( dirname( __DIR__ ) . '/inc/product-facts.php' );
check( 'product-facts.php writes no post content', false === strpos( $src, 'wp_update_post' ) && false === strpos( $src, "'post_content' =>" ) );
check( 'the copy plan never offers the line as a fact', ! isset( $F::copy_plan( "Aquarium Suitability: Hardy\nTemperament: Peaceful", [] )['habitat'] ) );
check( 'the old-style test does not count it', false === $F::is_old_style( "Aquarium Suitability: Hardy\nTemperament: Peaceful", [] ) );

echo $failures ? "\n$failures FAILED\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
