<?php
/**
 * Test for inc/product-layout.php — where each fact of a product goes on
 * its page (the "at a glance" row, the entries beside the description),
 * and what is printed when fields are empty: no lonely cell, no heading
 * with nothing under it, no empty band. Also the few things the product
 * page itself must keep doing. No WordPress, no database.
 *
 *   php tests/product-layout-test.php
 *
 * All products and facts below are invented.
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );

require_once dirname( __DIR__ ) . '/inc/product-layout.php';
require_once dirname( __DIR__ ) . '/inc/medication-store/listing-rules.php';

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
/** Labels of a list of [ label, html ] rows. */
function labels( array $rows ) { return array_column( $rows, 0 ); }

$L    = 'FisHotel_Product_Layout';
$yes  = '<span class="fh-spec-badge fh-spec-badge--green">&#10003; Yes</span>';
$warn = '<span class="fh-spec-badge fh-spec-badge--amber">&#9888; With Caution</span>';

// A fish with every field filled, as single-product.php builds its rows.
$full = [
	[ 'Scientific Name', 'Pseudolampris ignifer' ],
	[ 'Common Names',    'Ember Wrasse, Lantern Wrasse, Glowfin' ],
	[ 'Max Length',      '4.5&quot;' ],
	[ 'Min Tank Size',   '55 Gallons' ],
	[ 'Temperament',     'Peaceful' ],
	[ 'Reef Safe',       $yes ],
	[ 'Region',          'Red Sea' ],
];

// ── split() ─────────────────────────────────────────────────────────────
echo "split()\n";
$s = $L::split( $full, 'Pseudolampris ignifer' );
check( 'short facts are the glance cells, in row order', [ 'Max Length', 'Min Tank Size', 'Temperament', 'Reef Safe', 'Region' ] === labels( $s['glance'] ), j( labels( $s['glance'] ) ) );
check( 'Scientific Name equal to the line under the name is not printed again', [] === $s['before'], j( $s['before'] ) );
check( 'Common Names is the last entry, labelled "Also Known As"', [ [ 'Also Known As', 'Ember Wrasse, Lantern Wrasse, Glowfin' ] ] === $s['after'], j( $s['after'] ) );

$s = $L::split( $full, '<em>PSEUDOLAMPRIS   ignifer</em> ' );
check( 'the comparison ignores tags, capitals and spacing', [] === $s['before'] );
$s = $L::split( $full, 'A lovely wrasse' );
check( 'a Scientific Name that differs is the first entry, never a glance cell', [ 'Scientific Name' ] === labels( $s['before'] ) && ! in_array( 'Scientific Name', labels( $s['glance'] ), true ), j( $s ) );
$s = $L::split( $full, '' );
check( 'no line under the name → Scientific Name is an entry', [ 'Scientific Name' ] === labels( $s['before'] ) );

$c28 = str_repeat( 'x', 28 );
$c29 = str_repeat( 'x', 29 );
$s   = $L::split( [ [ 'Temperament', $c28 ], [ 'Max Length', '3&quot;' ], [ 'Min Tank Size', $c29 ] ] );
check( '28 characters fit the glance row, 29 do not', [ 'Temperament', 'Max Length' ] === labels( $s['glance'] ) && [ 'Min Tank Size' ] === labels( $s['before'] ), j( $s ) );
check( 'characters are counted, not bytes or entities', $L::is_short( [ 'Region', str_repeat( 'é', 28 ) ] ) && $L::is_short( [ 'Max Length', str_repeat( '&quot;', 28 ) ] ) && ! $L::is_short( [ 'Region', str_repeat( 'é', 29 ) ] ) );
check( 'the Reef Safe badge always counts as short', $L::is_short( [ 'Reef Safe', $warn ] ) );

$s = $L::split( [ [ 'Max Length', '12&quot;' ], [ 'Temperament', 'Peaceful; nervous for the first weeks, and best kept with calm tankmates.' ], [ 'Common Names', 'Sandtile' ] ] );
check( 'one short fact only → no glance row; it is an entry, in row order', [] === $s['glance'] && [ 'Max Length', 'Temperament' ] === labels( $s['before'] ) && [ 'Also Known As' ] === labels( $s['after'] ), j( $s ) );
$s = $L::split( [ [ 'Max Length', '12&quot;' ], [ 'Min Tank Size', '125 Gallons' ], [ 'Temperament', 'Peaceful; nervous for the first weeks, and best kept with calm tankmates.' ], [ 'Reef Safe', $warn ] ] );
check( 'a long fact is an entry, the short ones are the row', [ 'Max Length', 'Min Tank Size', 'Reef Safe' ] === labels( $s['glance'] ) && [ 'Temperament' ] === labels( $s['before'] ), j( $s ) );
$seen = array_merge( labels( $s['glance'] ), labels( $s['before'] ), labels( $s['after'] ) );
check( 'every fact is printed exactly once', 4 === count( $seen ) && 4 === count( array_unique( $seen ) ) );

check( 'no rows → nothing', [ 'glance' => [], 'before' => [], 'after' => [] ] === $L::split( [] ) );
check( 'a row with no value is skipped', [ 'glance' => [], 'before' => [], 'after' => [] ] === $L::split( [ [ 'Max Length', '' ], [ 'Region', '  ' ] ] ) );

// A food: its source is the line under the name, the rest are long.
$food = FisHotel_Med_Listing::spec_rows( [
	'food_source' => 'Whole krill and kelp',
	'best_for'    => 'Small community fish that feed at the surface and in mid water',
	'nutrition'   => 'Protein 46%, fat 9%, fibre 3%, moisture 8%',
	'additives'   => 'Vitamin C, garlic',
], false, true, false );
$s = $L::split( $food, 'Whole krill and kelp' );
check( 'food: Food Source under the name is not repeated; one short row is an entry', [] === $s['glance'] && [ 'Best For', 'Nutrition Value', 'Additives & Enrichments' ] === labels( $s['before'] ), j( $s ) );

// A medication: only what spec_rows() gives — Contains and Reef Safe.
$med = FisHotel_Med_Listing::spec_rows( [ 'active_ingredient' => 'Samplazole 99%', 'reef_safe' => 'no', 'best_for' => 'Flukes', 'treats' => 'Ich', 'use_in' => 'QT' ], true, false, false, [ 'no' => '<span class="fh-spec-badge fh-spec-badge--amber">&#10007; No</span>' ] );
$s   = $L::split( $med, '' );
check( 'medication: Contains and Reef Safe, nothing else, as the glance row', [ 'Contains', 'Reef Safe' ] === labels( $s['glance'] ) && [] === $s['before'] && [] === $s['after'], j( $s ) );

// ── care_notes() ────────────────────────────────────────────────────────
echo "care_notes()\n";
check( 'both notes, in order', [ [ 'Foods & Feeding', 'Mysis.' ], [ 'Habitat & Behavior', 'Rubble.' ] ] === $L::care_notes( 'Mysis.', 'Rubble.', false ) );
check( 'one note', [ [ 'Habitat & Behavior', 'Rubble.' ] ] === $L::care_notes( '', 'Rubble.', false ) );
check( 'none, and blank text is none', [] === $L::care_notes( '', "  \n", false ) );
check( 'never on a medication page, whatever is typed or defaulted', [] === $L::care_notes( 'Feed twice a day.', 'Reef.', true ) );

// ── link_tags() ─────────────────────────────────────────────────────────
echo "link_tags()\n";
$glance = $L::split( $full, 'Pseudolampris ignifer' )['glance'];
$plan   = $L::link_tags( $glance, [ 4 => 'Carnivore', 7 => 'peaceful', 9 => 'Reef Safe', 12 => 'RED SEA' ] );
check( 'Temperament, Reef Safe (Yes) and Region link to their tags', [ 2 => 7, 3 => 9, 4 => 12 ] === $plan['links'], j( $plan ) );
check( 'those pills are not printed; the others stay', [ 7, 9, 12 ] === $plan['drop'] );
$plan = $L::link_tags( $glance, [ 1 => 'Carnivore', 2 => 'Semi-aggressive', 3 => 'Caribbean' ] );
check( 'no tag says the same → nothing linked, nothing dropped', [ 'links' => [], 'drop' => [] ] === $plan );
$caution = [ [ 'Max Length', '3&quot;' ], [ 'Reef Safe', $warn ] ];
check( 'Reef Safe "With Caution" keeps the Reef Safe pill', [ 'links' => [], 'drop' => [] ] === $L::link_tags( $caution, [ 'Reef Safe' ] ) );
check( 'Max Length never matches a tag', [ 'links' => [], 'drop' => [] ] === $L::link_tags( [ [ 'Max Length', 'Peaceful' ], [ 'Min Tank Size', 'Red Sea' ] ], [ 'Peaceful', 'Red Sea' ] ) );
check( 'no glance row → every pill stays', [ 'links' => [], 'drop' => [] ] === $L::link_tags( [], [ 'Peaceful', 'Reef Safe' ] ) );
$plan = $L::link_tags( [ [ 'Temperament', 'Peaceful' ], [ 'Region', 'Peaceful' ] ], [ 'Peaceful' ] );
check( 'one tag is used for one cell only', [ 0 => 0 ] === $plan['links'] && [ 0 ] === $plan['drop'], j( $plan ) );

// ── top area ────────────────────────────────────────────────────────────
echo "top area\n";
check( 'Coming Soon has no buy form', true === $L::no_buy_form( true, false, false, false ) );
check( 'a fish that cannot be bought has no buy form', true === $L::no_buy_form( false, true, false, false ) );
check( 'a gift card and an Amazon medication print their own', false === $L::no_buy_form( false, true, true, false ) && false === $L::no_buy_form( false, true, false, true ) );
check( 'a product that can be bought has one', false === $L::no_buy_form( false, false, false, false ) );
check( 'glance row under the photo and buy box', 'fh-product-layout--facts-below' === $L::top_modifier( 5, false ) );
check( 'glance row beside the photo when there is no buy form', 'fh-product-layout--facts-beside' === $L::top_modifier( 2, true ) );
check( 'no glance row → no class', '' === $L::top_modifier( 1, false ) && '' === $L::top_modifier( 0, true ) );

// ── story heading ───────────────────────────────────────────────────────
echo "story_word()\n";
check( 'fish', 'Fish' === $L::story_word( true, false, '', false ) );
check( 'medication', 'Product' === $L::story_word( false, true, FisHotel_Med_Listing::about_word( true, false, false ), false ) );
check( 'medicated flake or pellet', 'Food' === $L::story_word( false, true, FisHotel_Med_Listing::about_word( true, true, true ), true ) );
check( 'in the Medications category with no other sign', 'Product' === $L::story_word( false, true, '', false ) );
check( 'food', 'Food' === $L::story_word( false, false, 'Food', true ) );
check( 'anything else → "Description"', '' === $L::story_word( false, false, '', false ) );
check( 'never "Medication"', ! in_array( 'Medication', [ $L::story_word( false, true, '', false ), $L::story_word( false, true, 'Product', false ) ], true ) );

// ── body(): every combination of filled and empty ───────────────────────
echo "body()\n";
$b = $L::body( [ 'has_text' => true, 'facts' => 3, 'before' => 0, 'care' => 2, 'after' => 1, 'is_fish' => true ] );
check( 'everything filled on a fish: the story, the card, the Dossier, both headings', $b['band'] && $b['story'] && $b['prose'] && $b['card'] && $b['details'] && $b['dossier_title'] && 'fh-pdp-body fh-pdp-body--flow' === $b['band_class'] && 'fh-dossier' === $b['dossier_class'], j( $b ) );
check( 'entries are h3 under "Fish Dossier"', 'h3' === $b['entry_tag'] );

// "Plan this fish's quarantine" is gone (v1.30.2): body() neither asks for
// the buttons nor answers where their heading goes.
$b = $L::body( [ 'has_text' => true, 'facts' => 0, 'before' => 0, 'care' => 0, 'after' => 0, 'has_tools' => true, 'is_fish' => true ] );
check( 'no plan_tag answer, and has_tools changes nothing', ! array_key_exists( 'plan_tag', $b ) && $b === $L::body( [ 'has_text' => true, 'facts' => 0, 'before' => 0, 'care' => 0, 'after' => 0, 'is_fish' => true ] ), j( $b ) );
check( 'a fish with a description only: one story, no Dossier column waiting for buttons', $b['story'] && ! $b['details'] && ! $b['lone'] && false === strpos( $b['dossier_class'], 'tools-only' ), j( $b ) );
check( 'body() never names the old tools-only column', false === strpos( file_get_contents( dirname( __DIR__ ) . '/inc/product-layout.php' ), 'tools-only' ) && false === strpos( file_get_contents( dirname( __DIR__ ) . '/inc/product-layout.php' ), 'has_tools' ) );

// ── A fish page: pieces that even themselves out (v1.30.2) ──────────────
echo "body(): a fish page\n";
foreach ( [ 0, 1, 2 ] as $care ) {
	$b = $L::body( [ 'has_text' => true, 'facts' => 0, 'before' => 0, 'care' => $care, 'after' => 0, 'is_fish' => true ] );
	if ( 0 === $care ) {
		check( '0 care notes: the description alone, no Dossier', $b['flow'] && $b['story'] && ! $b['details'] && ! $b['lone'] && ! $b['dossier_title'], j( $b ) );
	} elseif ( 1 === $care ) {
		check( '1 care note: no "Fish Dossier" of its own, the note is the last block of the story (an h3)', $b['flow'] && $b['lone'] && ! $b['details'] && ! $b['dossier_title'] && 'h3' === $b['entry_tag'] && 1 === $b['entries'], j( $b ) );
	} else {
		check( '2 care notes: the Dossier, entries h3 under "Fish Dossier"', $b['flow'] && ! $b['lone'] && $b['details'] && $b['dossier_title'] && 'h3' === $b['entry_tag'] && 2 === $b['entries'], j( $b ) );
	}
}
$b = $L::body( [ 'has_text' => true, 'facts' => 0, 'before' => 0, 'care' => 0, 'after' => 1, 'is_fish' => true ] );
check( 'only "Also Known As": a lone entry too', $b['lone'] && ! $b['details'], j( $b ) );
$b = $L::body( [ 'has_text' => true, 'facts' => 3, 'before' => 0, 'care' => 1, 'after' => 0, 'is_fish' => true ] );
check( 'one care note and a Fun Facts card: still lone (printed after the card)', $b['lone'] && $b['card'] && ! $b['details'], j( $b ) );
$b = $L::body( [ 'has_text' => false, 'facts' => 0, 'before' => 1, 'care' => 2, 'after' => 0, 'is_fish' => true ] );
check( 'entries and no description: the Dossier alone, entries h3 under "Fish Dossier"', $b['band'] && ! $b['story'] && $b['details'] && ! $b['lone'] && $b['dossier_title'] && 'h3' === $b['entry_tag'] && 'fh-pdp-body fh-pdp-body--flow' === $b['band_class'], j( $b ) );
$b = $L::body( [ 'has_text' => false, 'facts' => 0, 'before' => 0, 'care' => 1, 'after' => 0, 'is_fish' => true ] );
check( 'one entry and no description: a Dossier of one (nothing to sit under)', $b['details'] && ! $b['lone'] && $b['dossier_title'], j( $b ) );
$b = $L::body( [ 'has_text' => false, 'facts' => 2, 'before' => 0, 'care' => 1, 'after' => 0, 'is_fish' => true ] );
check( 'a card, one entry and no description: the Dossier, not a lone entry', $b['story'] && $b['card'] && ! $b['prose'] && $b['details'] && ! $b['lone'], j( $b ) );

// ── Every other product: the v1.30.0 band ───────────────────────────────
echo "body(): every other product\n";
$b = $L::body( [ 'has_text' => false, 'facts' => 0, 'before' => 0, 'care' => 0, 'after' => 0, 'is_fish' => false ] );
check( 'nothing filled in: no band at all', false === $b['band'] && false === $b['story'] && false === $b['details'], j( $b ) );
check( '… and on a fish', false === $L::body( [ 'has_text' => false, 'facts' => 0, 'before' => 0, 'care' => 0, 'after' => 0, 'is_fish' => true ] )['band'] );

$b = $L::body( [ 'has_text' => true, 'facts' => 0, 'before' => 0, 'care' => 0, 'after' => 0, 'is_fish' => false ] );
check( 'a description only (sticker, gift card): one column, no details', $b['band'] && $b['story'] && ! $b['details'] && 'fh-pdp-body fh-pdp-body--solo' === $b['band_class'] && ! $b['card'] && ! $b['flow'], j( $b ) );

$b = $L::body( [ 'has_text' => false, 'facts' => 2, 'before' => 0, 'care' => 0, 'after' => 0, 'is_fish' => false ] );
check( 'fun facts and no other text: the story has the card and no empty text block', $b['story'] && $b['card'] && ! $b['prose'] );

$b = $L::body( [ 'has_text' => false, 'facts' => 0, 'before' => 1, 'care' => 2, 'after' => 0, 'is_fish' => false ] );
check( 'facts and care notes but no description: details alone, across the page', $b['band'] && ! $b['story'] && 'fh-pdp-body fh-pdp-body--solo fh-pdp-body--care-only' === $b['band_class'] && $b['dossier_title'] && 'h3' === $b['entry_tag'], j( $b ) );

$b = $L::body( [ 'has_text' => true, 'facts' => 0, 'before' => 3, 'care' => 0, 'after' => 0, 'is_fish' => false ] );
check( 'food or medication rows: a plain list, no "Fish Dossier" over it', $b['details'] && ! $b['lede'] && ! $b['dossier_title'] && 'fh-dossier fh-dossier--untitled' === $b['dossier_class'], j( $b ) );
check( '… printed BEFORE the description in the HTML, so a phone shows "Contains" above the text, not last', true === $b['details_first'] && 'fh-pdp-body fh-pdp-body--details-first' === $b['band_class'] && 'h2' === $b['entry_tag'], j( $b ) );

// One or two rows alone in a column look lost (a medicated food with only
// its Food Source): they go above the description instead, in one column.
foreach ( [ 1, 2 ] as $rows ) {
	$b = $L::body( [ 'has_text' => true, 'facts' => 0, 'before' => $rows, 'care' => 0, 'after' => 0, 'is_fish' => false ] );
	check( "$rows row(s) on a food or medication: above the description, no second column", $b['lede'] && ! $b['details'] && ! $b['details_first'] && $b['story'] && 'fh-pdp-body fh-pdp-body--solo' === $b['band_class'] && $rows === $b['entries'], j( $b ) );
}
$b = $L::body( [ 'has_text' => true, 'facts' => 0, 'before' => 1, 'care' => 0, 'after' => 0, 'is_fish' => true, 'is_med' => true ] );
check( 'a fish that is also a medication page keeps the v1.30.0 band: one entry under "Fish Dossier" stays a column', ! $b['flow'] && ! $b['lone'] && ! $b['lede'] && $b['details'] && $b['dossier_title'] && ! $b['details_first'], j( $b ) );
$b = $L::body( [ 'has_text' => false, 'facts' => 0, 'before' => 1, 'care' => 0, 'after' => 0, 'is_fish' => false ] );
check( 'one row and no description: the row alone, nothing to sit above', ! $b['lede'] && $b['details'] && ! $b['details_first'] && 'h2' === $b['entry_tag'], j( $b ) );

$b = $L::body( [ 'has_text' => false, 'facts' => 0, 'before' => 2, 'care' => 0, 'after' => 0, 'is_fish' => false ] );
check( 'rows with no heading above them at all are h2, so no heading level is skipped', ! $b['dossier_title'] && 'h2' === $b['entry_tag'], j( $b ) );

$b = $L::body( [ 'has_text' => true, 'facts' => 0, 'before' => 0, 'care' => 1, 'after' => 0, 'is_fish' => false ] );
check( 'a care note typed on a product that is not a fish still gets "Fish Dossier"', $b['dossier_title'] && ! $b['flow'] );

/**
 * body() as v1.30.0 answered it for a page with no quarantine buttons
 * (every page that is not a fish never had them), less plan_tag. The
 * dossier class of a band with no details column is not printed and is
 * left out of the comparison.
 */
function body_1300( array $in ) {
	$has_text = ! empty( $in['has_text'] );
	$facts    = (int) $in['facts'];
	$care     = (int) $in['care'];
	$entries  = (int) $in['before'] + $care + (int) $in['after'];
	$is_fish  = ! empty( $in['is_fish'] );
	$story    = $has_text || $facts > 0;
	$title    = $entries > 0 && ( $is_fish || $care > 0 );
	$lede     = $story && $entries > 0 && $entries <= 2 && ! $title;
	$details  = $entries > 0 && ! $lede;
	$first    = $details && $story && $entries > 0 && ! $title;
	$band_class = 'fh-pdp-body';
	if ( $story xor $details ) {
		$band_class .= ' fh-pdp-body--solo';
		if ( $details ) {
			$band_class .= ' fh-pdp-body--care-only';
		}
	} elseif ( $first ) {
		$band_class .= ' fh-pdp-body--details-first';
	}
	return [
		'band' => $story || $details, 'story' => $story, 'prose' => $has_text, 'card' => $facts > 0, 'lede' => $lede,
		'details' => $details, 'details_first' => $first, 'entries' => $entries, 'band_class' => $band_class,
		'dossier_class' => $details ? ( $title ? 'fh-dossier' : 'fh-dossier fh-dossier--untitled' ) : '',
		'dossier_title' => $title, 'entry_tag' => ( $title || ( $story && ! $first ) ) ? 'h3' : 'h2',
	];
}

// No combination ever gives a heading with nothing under it or an empty
// column; a medication, food or any other product answers as v1.30.0 did.
$bad  = [];
$runs = 0;
foreach ( [ true, false ] as $text ) foreach ( [ 0, 2 ] as $facts ) foreach ( [ 0, 1 ] as $before ) foreach ( [ 0, 1, 2 ] as $care ) foreach ( [ 0, 1 ] as $after ) foreach ( [ true, false ] as $fish ) foreach ( [ true, false ] as $med ) {
	$runs++;
	$in = [ 'has_text' => $text, 'facts' => $facts, 'before' => $before, 'care' => $care, 'after' => $after, 'is_fish' => $fish, 'is_med' => $med ];
	$b  = $L::body( $in );
	$n  = $before + $care + $after;
	$flow = $fish && ! $med;
	if ( $b['flow'] !== $flow )                                          $bad[] = 'flow ' . j( $in );
	if ( $b['story'] !== ( $text || $facts > 0 ) )                       $bad[] = 'story ' . j( $in );
	$lede = ( $text || $facts > 0 ) && $n > 0 && $n <= 2 && ! $fish && 0 === $care;
	if ( $b['lede'] !== $lede )                                          $bad[] = 'lede ' . j( $in );
	$lone = $flow && $text && 1 === $n;
	if ( $b['lone'] !== $lone )                                          $bad[] = 'lone ' . j( $in );
	if ( $b['details'] !== ( $n > 0 && ! $lede && ! $lone ) )            $bad[] = 'details ' . j( $in );
	if ( $b['details'] && $b['lone'] )                                   $bad[] = 'details and lone ' . j( $in );
	if ( $b['lone'] && ( ! $text || 1 !== $n ) )                         $bad[] = 'lone without a description and one entry ' . j( $in );
	if ( $b['details_first'] && ( ! $b['details'] || ! $b['story'] || $b['dossier_title'] ) ) $bad[] = 'details first ' . j( $in );
	if ( $b['details_first'] && 'h2' !== $b['entry_tag'] )               $bad[] = 'rows before the story heading must be h2 ' . j( $in );
	if ( $b['band'] !== ( $b['story'] || $b['details'] ) )               $bad[] = 'band ' . j( $in );
	if ( $b['dossier_title'] && 0 === $n )                               $bad[] = 'title over nothing ' . j( $in );
	if ( $b['card'] && 0 === $facts )                                    $bad[] = 'card over nothing ' . j( $in );
	if ( $b['prose'] && ! $text )                                        $bad[] = 'empty text block ' . j( $in );
	if ( $flow ) {
		if ( 'fh-pdp-body fh-pdp-body--flow' !== $b['band_class'] )       $bad[] = 'fish band class ' . j( $in );
		if ( $b['details'] && ( ! $b['dossier_title'] || 'h3' !== $b['entry_tag'] ) ) $bad[] = 'fish entries not h3 under "Fish Dossier" ' . j( $in );
		if ( $b['lone'] && ( ! $b['story'] || 'h3' !== $b['entry_tag'] ) ) $bad[] = 'lone entry not h3 under the story ' . j( $in );
	} else {
		if ( ( false !== strpos( $b['band_class'], '--solo' ) ) !== ( $b['story'] xor $b['details'] ) ) $bad[] = 'solo ' . j( $in );
		if ( false !== strpos( $b['band_class'], '--flow' ) )            $bad[] = 'flow class off a fish ' . j( $in );
		$got = $b;
		unset( $got['flow'], $got['lone'] );
		if ( ! $got['details'] ) {
			$got['dossier_class'] = '';
		}
		if ( $got !== body_1300( $in ) )                                 $bad[] = 'not the v1.30.0 answer ' . j( $in ) . ' ' . j( array_diff_assoc( $got, body_1300( $in ) ) );
	}
	if ( false !== strpos( $b['band_class'], '--solo' ) && $flow )       $bad[] = 'solo on a fish ' . j( $in );
	if ( 'h3' === $b['entry_tag'] && ! $b['story'] && ! $b['dossier_title'] && $n > 0 )             $bad[] = 'h3 under no h2 ' . j( $in );
	if ( 'h3' === $b['entry_tag'] && $b['details_first'] )                                          $bad[] = 'h3 before the first h2 ' . j( $in );
}
check( "no empty heading, column or band in any of $runs combinations; off a fish page the v1.30.0 answers", [] === $bad, implode( ' | ', array_slice( $bad, 0, 3 ) ) );

// ── beside(): the Dossier beside a short description ────────────────────
// The texts of the design's mock-ups (all invented). Entry texts are passed
// as the page prints them: escaped.
echo "beside()\n";
$e = function ( $t ) { return htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' ); };
$desc_a  = '<p>A bronze tang with fine copper lines that brighten as it settles in. It spends the day working over the rock, and it is one of the calmer tangs once it knows the tank.</p><p>Ours arrive small. They colour up within a few weeks on a steady diet of greens.</p>';
$foods_a = $e( 'Tangs graze all day. Clip a sheet of dried seaweed in the tank every day, and feed a herbivore pellet or a frozen food with algae in it once or twice a day. A tang that is not grazing within a day or two of arriving needs a closer look.' );
$hab_a   = $e( 'Shyer than most tangs in its first weeks. Give it a cave it can reach from open water. Fine with tangs of a different shape in 125 gallons and up.' );
$aka_a   = $e( 'Copper Tang, Bronze Lined Surgeonfish, Penny Tang' );
$desc_b  = '<p>A quiet red cardinal with one pale bar behind the eye. It hangs in the open by day and does most of its feeding as the lights go down.</p><p>Good in a small group. Ours are eating frozen food before they leave.</p>';
$desc_d  = '<p>A small, steady goby that sits on the sand in the open and watches everything that goes past.</p>';
$long_f  = $e( 'Feed small amounts three times a day for the first two weeks, then twice a day. It takes frozen mysis and finely chopped clam from the first day, and learns pellets within a week if they are soaked first. It will not chase food in a strong current, so turn the pumps down for five minutes at feeding time. Add a vitamin soak twice a week. A goby that spits food out is usually being offered pieces that are too large; chop them finer before trying a different food.' );
$long_h  = $e( 'Lives on open sand next to rubble, never far from a hole it can back into. Give it at least two inches of fine sand and a few flat stones laid loosely on top, and it will dig its own burrow under one of them within days. It jumps when startled, so the tank needs a tight lid with no gaps around the pipes. Keep one to a tank unless it is a known pair. It ignores corals and shrimp, and is itself ignored by almost everything that is not a larger sand-dwelling fish.' );
$desc_f  = '<p>The Violet Dusk Tang is a bold, active grazer that patrols the whole tank from the first day. Its body is a deep purple that <strong>turns almost black at dusk</strong>, with a bright yellow tail.</p><p>Give it plenty of swimming room and rock covered in algae to graze. It ships eating dried seaweed and pellets; our <a href="#">feeding notes</a> cover the first week.</p><p><em>Add it last</em> if other tangs are already in the tank.</p>';
check( 'the texts are the mock-ups\' (167 + 80; 236, 146, 49; 93; 465, 465 characters)',
	[ 167, 80 ] === [ $L::length( $L::plain( explode( '</p>', $desc_a )[0] ) ), $L::length( $L::plain( explode( '</p>', $desc_a )[1] ) ) ]
	&& [ 236, 146, 49, 93, 465, 465 ] === array_map( function ( $t ) use ( $L ) { return $L::length( $L::plain( $t ) ); }, [ $foods_a, $hab_a, $aka_a, $desc_d, $long_f, $long_h ] )
);
check( 'case A (short description, two care notes, Also Known As): beside', true === $L::beside( $desc_a, [ $foods_a, $hab_a, $aka_a ] ) );
check( 'case A typed with line breaks between the paragraphs (as wpautop leaves it): beside', true === $L::beside( str_replace( '</p><p>', "</p>\n<p>", $desc_a ), [ $foods_a, $hab_a, $aka_a ] ) );
check( 'two one-line notes beside a one-line description: beside', true === $L::beside( '<p>A hardy bronze tang.</p>', [ 'Seaweed daily.', 'Open rock, strong flow.' ] ) );
check( 'case D (one sentence, two long notes): stacked', false === $L::beside( $desc_d, [ $long_f, $long_h ] ) );
check( 'a long note beside a note of a few words: stacked', false === $L::beside( $desc_b, [ $long_f, 'Sand and rubble. Needs a lid.' ] ) );
check( 'a medium description (3 paragraphs) beside case A\'s notes: stacked', false === $L::beside( $desc_f, [ $foods_a, $hab_a, $aka_a ] ) );
check( 'case B\'s description beside case A\'s two notes (0.74, just under): stacked', false === $L::beside( $desc_b, [ $foods_a, $hab_a ] ) );
check( 'fewer than two entries: never beside', false === $L::beside( $desc_a, [ $foods_a ] ) && false === $L::beside( $desc_a, [] ) );
$holds = [];
foreach ( [ '<p><img src="x.jpg" alt=""></p>', '<table><tr><td>x</td></tr></table>', '<iframe src="x"></iframe>', '<blockquote><p>Quoted.</p></blockquote>', '<h3>Care</h3>' ] as $extra ) {
	if ( false !== $L::beside( $desc_a . $extra, [ $foods_a, $hab_a, $aka_a ] ) ) {
		$holds[] = $extra;
	}
}
check( 'a description holding a picture, a table, a frame, a quote or a heading: never beside (its height cannot be guessed)', [] === $holds, j( $holds ) );
check( 'a description with no paragraph at all: never beside', false === $L::beside( 'Just words.', [ $foods_a, $hab_a ] ) && false === $L::beside( '', [ $foods_a, $hab_a ] ) );
$ten = $e( implode( "\n", [ 'Mysis.', 'Brine.', 'Pellet.', 'Clam.', 'Krill.', 'Nori.', 'Flake.', 'Roe.', 'Squid.', 'Algae.' ] ) );
$nine = str_repeat( '<p>' . str_repeat( 'Sand, rock and flow. ', 6 ) . 'Lid.</p>', 3 ); // three paragraphs of 3 lines
check( 'a typed line break adds a line: ten short lines are ten lines, not one',
	true === $L::beside( $nine, [ $ten, $ten ] ) && false === $L::beside( $nine, [ str_replace( "\n", ' ', $ten ), str_replace( "\n", ' ', $ten ) ] )
);
check( 'a list in the description counts its items', false === $L::beside( '<p>Short.</p><ul><li>One</li><li>Two</li></ul>', [ $long_f, $long_h ] ) );

// A typed line break in the description (<br>, as wpautop leaves a line
// typed with Enter) starts a new line, as it does in a care note.
$p1    = explode( '</p>', $desc_a )[0] . '</p>';
$lines = "<p>Origin: Fiji<br>\nDiet: Herbivore<br />\nCare: Moderate<br>\nColour: Bronze<br>\nGroup: Single<br>\nSize: Small</p>";
check( 'a line typed in the description is a line: six "Label: value" lines are six lines, not two',
	false === $L::beside( $p1 . $lines, [ $foods_a, $hab_a, $aka_a ] )
	&& true === $L::beside( $p1 . preg_replace( '~<br\s*/?>\n~', ' ', $lines ), [ $foods_a, $hab_a, $aka_a ] )
);

// ── facts_beside(): the Fun Facts card beside a short description (v1.31.1)
// A one-paragraph description of four to six lines kept whole left the
// second text column empty beside it (the live complaint, case J). The
// expected splits are the ones that measured best in Chromium at 1440,
// 1280 and 1024 (balance-short/BUILT.md). All texts invented.
echo "facts_beside()\n";
// The band's extra classes, as one string ('' = stacked).
$fb = function ( $desc, array $facts ) use ( $L ) { return implode( ' ', $L::facts_beside( $desc, $facts ) ); };
$bh = function ( $desc, array $entries ) use ( $L ) { return implode( ' ', $L::beside_half( $desc, $entries ) ); };
$ff = function ( array $pairs ) use ( $e ) {
	return array_map( function ( $p ) use ( $e ) { return [ 'lead' => $p[0], 'html' => $e( $p[1] ) ]; }, $pairs );
};
$f5 = $ff( [
	[ 'Burrow Maker', 'It digs a hollow under a ledge and rarely swims more than a foot from it.' ],
	[ 'Head First', 'When something startles it, it dives into the hollow nose first at full speed.' ],
	[ 'Pair Life', 'In the wild it is usually seen in twos, hovering just over a shared hollow.' ],
	[ 'Night Shade', 'Its stripes fade to a dull grey after dark and come back within minutes of light.' ],
	[ 'Sand Sifter', 'It takes mouthfuls of sand and lets the grains fall out through its gills.' ],
] );
$f3 = array_slice( $f5, 0, 3 );
$f7 = $ff( [
	[ 'Water Balloon', 'It swallows water, not air, to puff up, and can do it in under a second.' ],
	[ 'Ever-Growing Beak', 'Its four teeth are fused into a beak that never stops growing.' ],
	[ 'Eyes Apart', 'Each eye moves on its own, so it can watch you and its dinner at once.' ],
	[ 'No Scales', 'Its skin is bare, with tiny spines that only show when it inflates.' ],
	[ 'Sand Blower', 'It blows jets of water at the sand to uncover food.' ],
	[ 'Slow but Sharp', 'It swims with its small fins like oars and can turn on the spot.' ],
	[ 'Sleeps Curled', 'At night it tucks its tail around its body and wedges itself beside a rock.' ],
] );
$desc_j  = '<p>The Ribbon Sandtile is a long, slim sand dweller named for the two dark bands along its tail. It needs a long tank with open sand, a deep bed of sand and rubble to dig in, and a ledge or two to hide under. Cover the tank completely, because sandtiles bolt when startled and will find any gap. Give it time and quiet tankmates and it settles into a bold fish.</p>';
$desc_j4 = '<p>A pale sand perch with a thin gold line from the eye to the tail. It sits up on its fins in the open and watches the tank, darting out for food and straight back to the same spot. It wants open sand and a rock to perch on, and it is fine with most peaceful fish.</p>';
$desc_j6 = '<p>A slender, pale grey goby with a row of soft blue spots along its side that brighten when it feels safe. It builds a small hollow under a flat rock and spends the day hovering just above it, picking food out of the water as it drifts past. It is shy for the first week and may hide all day, but it comes out once it knows the tank. Keep it with calm fish, feed it small meals often through the day, and keep the lid on.</p>';
$desc_m  = '<p>A slim dartfish with a red tail that hovers over the sand and dives into its hole at any movement.</p>';
$desc_l  = "<p>A small, speckled blenny that perches on the rock and watches everything. It grazes film algae all day.</p>\n<p>One to a tank unless the tank is large.</p>";
$desc_h  = "<p>A small, round puffer with a harlequin pattern of cream and brown. It learns who feeds it within a week and comes to the glass to say so.</p>\n<p>One to a tank. It is a fin nipper with slow fish.</p>";
check( 'the texts are the test site\'s (358, 262, 419, 98 characters)',
	[ 358, 262, 419, 98 ] === array_map( function ( $t ) use ( $L ) { return $L::length( $L::plain( $t ) ); }, [ $desc_j, $desc_j4, $desc_j6, $desc_m ] )
);
check( 'case J (one paragraph of five lines, 3 facts): the card beside it, 2:3, two facts to a line (wider lines, as even)',
	'facts-beside facts-2-3 facts-two' === $fb( $desc_j, $f3 )
);
check( 'four lines and 3 facts: 2:3, three to a line (two to a line would leave the card taller)', 'facts-beside facts-2-3' === $fb( $desc_j4, $f3 ) );
check( 'case K (five lines, 5 facts): 1:2, the card is taller', 'facts-beside facts-1-2' === $fb( $desc_j, $f5 ) );
check( 'case M (two lines, 3 facts): 1:2', 'facts-beside facts-1-2' === $fb( $desc_m, $f3 ) );
check( 'five lines and 1 or 2 facts: half and half, the card is short',
	'facts-beside facts-1-1 facts-two' === $fb( $desc_j, array_slice( $f3, 0, 1 ) ) && 'facts-beside facts-1-1 facts-two' === $fb( $desc_j, array_slice( $f3, 0, 2 ) )
);
check( 'five lines and 4 facts (two and two): 1:2; 7 facts: 1:2', 'facts-beside facts-1-2' === $fb( $desc_j, array_slice( $f5, 0, 4 ) ) && 'facts-beside facts-1-2' === $fb( $desc_j, $f7 ) );
check( 'a five-line paragraph and a one-line one (the second column holds one line): 2:3, two to a line',
	'facts-beside facts-2-3 facts-two' === $fb( $desc_j . "\n<p>Ours are eating frozen mysis before they leave.</p>", $f3 )
);
// From 1025px only: up to 1024px a paragraph of 360 to 419 characters
// already fills both text columns (mark_runs() --tablet), and 1.31.0's
// stacked layout measured better there (review: X13, J3, 419 characters).
check( 'six lines and 3 facts (419 characters): 2:3, two to a line, only from 1025px', 'facts-beside facts-2-3 facts-two from-1025' === $fb( $desc_j6, $f3 ) );
$rv_para = function ( $n ) { return '<p>' . substr( str_repeat( 'Abcde fghij ', 40 ), 0, $n ) . '</p>'; };
check( 'from 1025px exactly when the paragraph is a --tablet run: 360 characters from 960px, 361 from 1025px, 421 stacked',
	'facts-beside facts-2-3 facts-two' === $fb( $rv_para( 360 ), $f3 ) && false === strpos( $L::mark_runs( $rv_para( 360 ) ), 'fh-story__run--tablet' )
	&& 'facts-beside facts-2-3 facts-two from-1025' === $fb( $rv_para( 361 ), $f3 ) && false !== strpos( $L::mark_runs( $rv_para( 361 ) ), 'fh-story__run--tablet' )
	&& '' === $fb( $rv_para( 421 ), $f3 )
);
check( 'a card far taller than the text at 960px but not at 1280px: from 1025px (100 characters beside two facts of 160)',
	'facts-beside facts-1-2 from-1025' === $fb( $rv_para( 100 ), array_fill( 0, 2, [ 'lead' => 'Lead Words', 'html' => substr( str_repeat( 'It hovers near a hollow and dives in. ', 10 ), 0, 160 ) ] ) )
);
check( 'case L and case H (two short paragraphs, already in both columns): stacked', '' === $fb( $desc_l, $f3 ) && '' === $fb( $desc_h, $f7 ) );
check( 'one line of description and 3 facts: stacked (the card would stand far taller)', '' === $fb( '<p>A slim red-tailed dartfish for a calm tank.</p>', $f3 ) );
check( 'a description that fills both columns (a paragraph of six lines or more, a list): stacked',
	'' === $fb( '<p>' . str_repeat( 'abcd ', 83 ) . 'abcde</p>', $f3 ) && '' === $fb( $desc_m . '<ul><li>One</li><li>Two</li></ul>', $f3 )
);
check( 'no card, or no description, or a description whose height cannot be guessed: stacked',
	'' === $fb( $desc_j, [] ) && '' === $fb( '', $f3 ) && '' === $fb( $desc_j . '<blockquote><p>Quoted.</p></blockquote>', $f3 ) && '' === $fb( 'Just words.', $f3 )
);
check( 'a line typed in the description is a line: six typed lines are not one short line',
	'' === $fb( "<p>Origin: Fiji<br>\nDiet: Carnivore<br>\nCare: Moderate<br>\nColour: Grey<br>\nGroup: Pair<br>\nSize: Small</p>", array_slice( $f3, 0, 1 ) )
	&& '' !== $fb( '<p>Origin: Fiji Diet: Carnivore Care: Moderate Colour: Grey Group: Pair Size: Small</p>', array_slice( $f3, 0, 1 ) )
);
check( 'a long fact makes the card taller: the description gets the narrower side',
	'facts-beside facts-1-2' === $fb( $desc_j, $ff( [ [ 'Long', str_repeat( 'It hovers over a shared hollow. ', 9 ) ], [ 'Head First', 'Dives in.' ], [ 'Pair Life', 'Twos.' ] ] ) )
);

// Inputs that catch a rule being dropped (balance-short review): each one
// gives another answer when that rule is missing.
$rv_body = function ( $n, $lines ) {
	$body = substr( str_repeat( 'Abcde fghij ', 60 ), 0, $n );
	return $lines ? implode( '<br>', str_split( $body, (int) ceil( $n / $lines ) ) ) : $body;
};
$rv_fact = function ( $n ) { return [ 'lead' => 'Lead Words', 'html' => substr( str_repeat( 'It hovers near a hollow and dives in. ', 10 ), 0, $n ) ]; };
check( 'typed lines count: 30 characters on two typed lines beside one fact of 40 is a card beside',
	'facts-beside facts-1-2' === $fb( '<p>' . $rv_body( 30, 2 ) . '</p>', [ $rv_fact( 40 ) ] )
);
check( 'a list fills both columns: three typed lines and a one-item list stay stacked beside a fact of 80',
	'' === $fb( '<p>' . $rv_body( 30, 3 ) . '</p><ul><li>One item here</li></ul>', [ $rv_fact( 80 ) ] )
);
check( 'exactly four facts go two and two: 100 characters beside four facts of 40 is a card beside',
	'facts-beside facts-1-2 from-1025' === $fb( '<p>' . $rv_body( 100, 0 ) . '</p>', array_fill( 0, 4, $rv_fact( 40 ) ) )
);

// ── beside_half(): the Dossier beside a short description, half and half
echo "beside_half()\n";
check( 'the Dossier beside must clearly win (24px): three typed lines beside two notes of 150 stay stacked',
	'' === $bh( '<p>' . $rv_body( 30, 3 ) . '</p>', array_fill( 0, 2, substr( str_repeat( 'Open sand with a few rocks. ', 20 ), 0, 150 ) ) )
);
check( 'each entry\'s label counts: 30 characters beside two notes of 60 stay stacked',
	'' === $bh( '<p>' . $rv_body( 30, 0 ) . '</p>', array_fill( 0, 2, substr( str_repeat( 'Open sand with a few rocks. ', 20 ), 0, 60 ) ) )
);
$desc_x13 = '<p>' . str_repeat( 'A fast, bright wrasse that swims the whole length of the tank and settles in the rock at night. ', 4 ) . 'A fast, bright.</p>';
check( 'one paragraph of about six lines beside case A\'s two notes (X13): beside() says no, half and half says yes',
	399 === $L::length( $L::plain( $desc_x13 ) ) && false === $L::beside( $desc_x13, [ $foods_a, $hab_a ] ) && 'beside beside-half from-1025' === $bh( $desc_x13, [ $foods_a, $hab_a ] )
);
check( 'case D (one sentence, two long notes): stacked', '' === $bh( $desc_d, [ $long_f, $long_h ] ) );
check( 'case A, B\'s text with A\'s notes (N2), a long note beside a short one (S1): stacked (both columns of text are used)',
	'' === $bh( $desc_a, [ $foods_a, $hab_a, $aka_a ] ) && '' === $bh( $desc_b, [ $foods_a, $hab_a ] ) && '' === $bh( $desc_b, [ $long_f, 'Sand and rubble. Needs a lid.' ] )
);
check( 'fewer than two entries, a description that cannot be guessed, or one that fills both columns: stacked',
	'' === $bh( $desc_x13, [ $foods_a ] ) && '' === $bh( $desc_x13 . '<table><tr><td>x</td></tr></table>', [ $foods_a, $hab_a ] )
	&& '' === $bh( '<p>' . str_repeat( 'abcd ', 83 ) . 'abcde</p>', [ $foods_a, $hab_a ] ) && '' === $bh( '', [ $foods_a, $hab_a ] )
);
check( 'a typed line in a note is a line: ten typed lines are ten lines',
	'' === $bh( $desc_x13, [ $ten, $ten ] ) && 'beside beside-half from-1025' === $bh( $desc_x13, [ str_replace( "\n", ' ', $ten ), $hab_a ] )
);

// ── runs(): one entry far taller than the rest may go on into the next column
echo "runs()\n";
check( 'a long note beside a note of a few words: the long one may run on (S1)', 0 === $L::runs( [ $long_f, $e( 'Sand and rubble. Needs a lid.' ) ] ) );
check( 'the long note second: that one runs on', 1 === $L::runs( [ $e( 'Sand and rubble. Needs a lid.' ), $long_h ] ) );
check( 'one long entry alone in the Dossier: it runs on (no half-empty band)', 0 === $L::runs( [ $long_f ] ) );
check( 'an entry of five lines or fewer is kept whole, alone or not: cut, it would leave a line or two alone at the top of a column',
	-1 === $L::runs( [ $foods_a ] ) && -1 === $L::runs( [ $foods_a, $e( 'Rock.' ) ] )
	&& -1 === $L::runs( [ $e( str_repeat( 'abcd ', 83 ) . 'abcd' ) ] ) && 0 === $L::runs( [ $e( str_repeat( 'abcd ', 83 ) . 'abcde' ) ] )
);
check( 'two long notes (D), case A\'s three entries, case F\'s two: every entry kept whole',
	-1 === $L::runs( [ $long_f, $long_h ] ) && -1 === $L::runs( [ $foods_a, $hab_a, $aka_a ] ) && -1 === $L::runs( [ $e( 'Clip seaweed in daily, and a herbivore pellet twice a day.' ), $aka_a ] )
);
check( 'no entries: nothing runs', -1 === $L::runs( [] ) );
check( 'a long note beside a medium one: kept whole; beside a short one: it runs on',
	-1 === $L::runs( [ $long_f, $foods_a ] ) && 0 === $L::runs( [ $long_f, $aka_a ] )
);
$typed = $e( "Mysis.\nBrine.\nPellet.\nClam.\nKrill.\nNori.\nFlake.\nRoe.\nSquid.\nAlgae." );
check( 'typed lines count as lines here too', 0 === $L::runs( [ $typed, $aka_a ] ) && -1 === $L::runs( [ str_replace( "\n", ' ', $typed ), $aka_a ] ) );
check( 'the lone entry after a Fun Facts card runs on in two columns of its own when it is six lines or more; a shorter one is kept whole',
	true === $L::lone_runs( $desc_b, $long_f, true ) && true === $L::lone_runs( '', $long_f, true )
	&& false === $L::lone_runs( $desc_b, $aka_a, true ) && false === $L::lone_runs( $desc_b, $foods_a, true )
);
check( 'the lone entry under a short description runs on only when it is at least twice as tall as the description (S2: yes; B: no)',
	true === $L::lone_runs( $desc_d, $long_f, false ) && false === $L::lone_runs( $desc_b, $e( 'Cardinals feed at dusk. Offer frozen mysis and a fine pellet as the lights go down, a little at a time, until the group stops taking it.' ), false )
	&& false === $L::lone_runs( $desc_a, $long_f, false )
);
check( 'a description whose height cannot be guessed (a table, a quote): the lone entry is kept whole',
	false === $L::lone_runs( '<table><tr><td>x</td></tr></table>', $long_f, false ) && false === $L::lone_runs( '', $long_f, false )
);

// ── mark_runs(): the paragraphs long enough to go on into the next column
echo "mark_runs()\n";
$p420 = '<p>' . str_repeat( 'abcd ', 83 ) . 'abcde</p>';
$p419 = '<p>' . str_repeat( 'abcd ', 83 ) . 'abcd</p>';
$p360 = '<p>' . str_repeat( 'abcd ', 71 ) . 'abcde</p>';
$p359 = '<p>' . str_repeat( 'abcd ', 71 ) . 'abcd</p>';
check( 'a paragraph of six lines or more at the widest column (420 characters) may go on at every width',
	420 === $L::length( $L::plain( $p420 ) ) && '<p class="fh-story__run">' . substr( $p420, 3 ) === $L::mark_runs( $p420 )
);
check( 'one of six lines at 1024px but not at the widest (360 to 419 characters) may go on at 1024px and narrower only; 359 is kept whole',
	360 === $L::length( $L::plain( $p360 ) ) && '<p class="fh-story__run--tablet">' . substr( $p419, 3 ) === $L::mark_runs( $p419 )
	&& '<p class="fh-story__run--tablet">' . substr( $p360, 3 ) === $L::mark_runs( $p360 ) && $p359 === $L::mark_runs( $p359 )
);
check( 'each paragraph on its own: a long one and a short one after it',
	'<p class="fh-story__run">' . substr( $p420, 3 ) . "\n<p>Ships eating frozen food.</p>" === $L::mark_runs( $p420 . "\n<p>Ships eating frozen food.</p>" )
);
check( 'lines typed with Enter count as lines: six short lines are marked, five are not (at any width)',
	"<p class=\"fh-story__run\">a<br />\nb<br />\nc<br />\nd<br />\ne<br />\nf</p>" === $L::mark_runs( "<p>a<br />\nb<br />\nc<br />\nd<br />\ne<br />\nf</p>" )
	&& "<p>a<br>b<br>c<br>d<br>e</p>" === $L::mark_runs( "<p>a<br>b<br>c<br>d<br>e</p>" )
);
check( 'bold and a link do not count as characters; lists and quotes are left as they are',
	'<p><strong>' . str_repeat( 'abcd ', 70 ) . '</strong><a href="https://example.com/a-very-long-address-that-is-not-text">x</a></p>' === $L::mark_runs( '<p><strong>' . str_repeat( 'abcd ', 70 ) . '</strong><a href="https://example.com/a-very-long-address-that-is-not-text">x</a></p>' )
	&& '<ul><li>' . str_repeat( 'abcd ', 90 ) . '</li></ul>' === $L::mark_runs( '<ul><li>' . str_repeat( 'abcd ', 90 ) . '</li></ul>' )
	&& '' === $L::mark_runs( '' )
);

// ── crumb_order(): every category is one link in the breadcrumb ─────────
echo "crumb_order()\n";
$cat = function ( $id, $name, $count, $parent = 0 ) {
	return [ 'id' => $id, 'name' => $name, 'count' => $count, 'parent' => $parent ];
};
$order = function ( array $cats ) use ( $L ) {
	$names = [];
	foreach ( $L::crumb_order( $cats ) as $key ) {
		$names[] = $cats[ $key ]['name'];
	}
	return $names;
};
check( 'the wide category first, whichever name sorts first',
	[ 'Quarantined Fish', 'Gobies & Dartfish' ] === $order( [ $cat( 80, 'Gobies & Dartfish', 6 ), $cat( 73, 'Quarantined Fish', 40 ) ] )
	&& [ 'Quarantined Fish', 'Wrasses' ] === $order( [ $cat( 73, 'Quarantined Fish', 40 ), $cat( 81, 'Wrasses', 9 ) ] ),
	j( $order( [ $cat( 80, 'Gobies & Dartfish', 6 ), $cat( 73, 'Quarantined Fish', 40 ) ] ) )
);
check( 'a parent before its child, whatever their sizes',
	[ 'Foods', 'Medicated Food' ] === $order( [ $cat( 5, 'Medicated Food', 12, 4 ), $cat( 4, 'Foods', 3 ) ] )
);
check( 'a child follows its own parent, not somebody else\'s',
	[ 'Medications', 'Foods', 'Pellets' ] === $order( [ $cat( 9, 'Pellets', 2, 4 ), $cat( 76, 'Medications', 30 ), $cat( 4, 'Foods', 8 ) ] ),
	j( $order( [ $cat( 9, 'Pellets', 2, 4 ), $cat( 76, 'Medications', 30 ), $cat( 4, 'Foods', 8 ) ] ) )
);
check( 'same size: by name, then by id — always the same order',
	[ 'Alpha', 'beta', 'Beta' ] === $order( [ $cat( 3, 'Beta', 5 ), $cat( 2, 'beta', 5 ), $cat( 1, 'Alpha', 5 ) ] ),
	j( $order( [ $cat( 3, 'Beta', 5 ), $cat( 2, 'beta', 5 ), $cat( 1, 'Alpha', 5 ) ] ) )
);
check( 'every category exactly once; one category and none are fine',
	[ 0 ] === $L::crumb_order( [ $cat( 73, 'Quarantined Fish', 40 ) ] ) && [] === $L::crumb_order( [] )
	&& 3 === count( array_unique( $L::crumb_order( [ $cat( 1, 'A', 1, 2 ), $cat( 2, 'B', 1, 1 ), $cat( 3, 'C', 1 ) ] ) ) )
);
check( 'the keys given are the keys returned', [ 'x', 'y' ] === $L::crumb_order( [ 'y' => $cat( 81, 'Wrasses', 9 ), 'x' => $cat( 73, 'Quarantined Fish', 40 ) ] ) );

// ── The product page ────────────────────────────────────────────────────
echo "the product page\n";
$pdp = file_get_contents( dirname( __DIR__ ) . '/woocommerce/single-product.php' );
check( 'the glance row is printed only when it has a place', false !== strpos( $pdp, "<?php if ( \$pdp_top_class !== '' ) : ?>\n    <dl class=\"fh-glance\">" ) );
check( 'the body band is printed only when it has something in it', false !== strpos( $pdp, "<?php if ( ! empty( \$pdp_body['band'] ) ) :" ) );
check( 'care notes come from care_notes() alone, which never gives one on a medication page',
	1 === substr_count( $pdp, 'FisHotel_Product_Layout::care_notes(' ) && false !== strpos( $pdp, "\$habitat ? \$habitat : '', \$is_med_or_aff )" )
	&& 1 === substr_count( $pdp, 'foreach ( $pdp_care as' ) && false === strpos( $pdp, '( $foods_feeding || $habitat )' )
);
$fence = strpos( $pdp, "if ( \$is_fish && class_exists( 'FisHotel_Admin_Settings' ) ) {" );
check( 'the site-wide care defaults are read for a fish only (no "Fish Dossier" on a gift card or a sticker)',
	false !== $fence
	&& 1 === substr_count( $pdp, "'fh_default_foods'" ) && strpos( $pdp, "'fh_default_foods'" ) > $fence
	&& 1 === substr_count( $pdp, "'fh_default_habitat'" ) && strpos( $pdp, "'fh_default_habitat'" ) > $fence
	&& strpos( $pdp, "'fh_default_habitat'" ) < strpos( $pdp, 'FisHotel_Product_Layout::care_notes(' )
);
check( 'pills are matched to cells on a fish page only', false !== strpos( $pdp, 'if ( $is_fish && $pdp_glance && $display_tags )' ) );
check( 'the layout rules are always loaded: no fallback that would print a page without its description', false === strpos( $pdp, "class_exists( 'FisHotel_Product_Layout' )" ) && false === strpos( $pdp, "[ 'band' => false ]" ) );
check( '"cannot be bought" is worked out once', 1 === substr_count( $pdp, '! $product->is_purchasable()' ) && 1 === substr_count( $pdp, '$is_unavailable = ' ) );
check( 'every category is a link in the breadcrumb, in crumb_order()', false !== strpos( $pdp, 'FisHotel_Product_Layout::crumb_order(' ) && false === strpos( $pdp, '$product_cats[0]' ) );
check( 'one or two rows go above the description as a list, not as headings', false !== strpos( $pdp, "<?php if ( \$pdp_body['lede'] ) : ?>\n            <dl class=\"fh-story__specs\">" ) );
check( 'the details column is printed once: before the story when its rows have no heading (food, medication), after it otherwise',
	1 === substr_count( $pdp, "if ( \$pdp_body['details_first'] ) { echo \$pdp_details_html; }" )
	&& 1 === substr_count( $pdp, "if ( ! \$pdp_body['details_first'] ) { echo \$pdp_details_html; }" )
	&& strpos( $pdp, "if ( \$pdp_body['details_first'] ) { echo" ) < strpos( $pdp, '<div class="fh-story">' )
	&& strpos( $pdp, '<div class="fh-story">' ) < strpos( $pdp, "if ( ! \$pdp_body['details_first'] ) { echo" )
);
check( 'the old bands are gone', false === strpos( $pdp, 'fh-species' ) && false === strpos( $pdp, 'fh-careguide' ) && false === strpos( $pdp, 'class="fh-plan-qt"' ) );
// "Plan this fish's quarantine" is not printed on any product page (v1.30.2):
// the QT Scheduler and the Compatibility Guide are in the menu and footer.
$layout_src = file_get_contents( dirname( __DIR__ ) . '/inc/product-layout.php' );
$main_css   = file_get_contents( dirname( __DIR__ ) . '/assets/css/main.css' );
$plan_left  = [];
foreach ( [ 'single-product.php' => $pdp, 'product-layout.php' => $layout_src, 'main.css' => $main_css ] as $file => $src ) {
	foreach ( [ 'Plan this fish', 'Build a QT Schedule', 'Check Tank Compatibility', 'fh-dossier__plan', 'fh-dossier__links', 'fh-plan-qt', 'tools-only', 'has_tools', 'plan_tag', 'plan_sched_url', 'plan_compat_url', 'fishotel_tool_page_url' ] as $word ) {
		if ( false !== stripos( $src, $word ) ) {
			$plan_left[] = "$word in $file";
		}
	}
}
check( 'no "Plan this fish\'s quarantine", no QT Schedule or Tank Compatibility button on the product page, and no CSS for them', [] === $plan_left, implode( ', ', $plan_left ) );
check( 'the tool pages are still linked from the footer', false !== strpos( file_get_contents( dirname( __DIR__ ) . '/footer.php' ), 'fishotel_tool_page_url' ) );
check( 'the product page prints no button in the band', ! preg_match( '/fh-btn/', substr( $pdp, strpos( $pdp, "<?php if ( ! empty( \$pdp_body['band'] ) ) :" ), strpos( $pdp, 'RELATED PRODUCTS' ) - strpos( $pdp, "<?php if ( ! empty( \$pdp_body['band'] ) ) :" ) ) ) );

// The fish band (v1.30.2).
check( 'body() is told whether the page is a medication page', false !== strpos( $pdp, "'is_med'    => \$pdp_is_med_page," ) );
check( 'beside(): asked on a fish page with a description, the Dossier and no card, with the entries as printed',
	(bool) preg_match( "/if \( \\\$pdp_body\['flow'\] && \\\$pdp_body\['details'\] && \\\$pdp_body\['prose'\] && ! \\\$pdp_body\['card'\]\s*&& \\\$pdp_desc_html !== ''\s*&& FisHotel_Product_Layout::beside\( \\\$pdp_desc_html, array_column\( \\\$pdp_entries, 1 \) \) \) \{\s*\\\$pdp_body\['band_class'\] \.= ' fh-pdp-body--beside';/", $pdp )
	&& strpos( $pdp, 'FisHotel_Product_Layout::beside(' ) > strpos( $pdp, "foreach ( \$pdp_split['after'] as \$pdp_entry )" )
	&& strpos( $pdp, 'FisHotel_Product_Layout::beside(' ) < strpos( $pdp, "<div class=\"<?php echo esc_attr( \$pdp_body['band_class'] ); ?>\">" )
);
$story_at = strpos( $pdp, '<div class="fh-story">' );
$flow_at  = strpos( $pdp, '<div class="fh-story__flow">' );
$rich_at  = strpos( $pdp, 'wp_kses( $pdp_desc_html, $pdp_rich_tags )' );
$plain_at = strpos( $pdp, '<p><?php echo wp_kses_post( nl2br( esc_html( $pdp_desc_plain ) ) ); ?></p>' );
check( 'the rich description is wrapped in .fh-story__flow inside the story; the medication\'s plain text is not',
	false !== $flow_at && $story_at < $flow_at && $flow_at < $rich_at && $plain_at < $flow_at
	&& false === strpos( $pdp, 'split_prose' ) && false === strpos( $pdp, 'fh-story__flow--split' )
);
check( 'on a fish page the long paragraphs are marked after wp_kses(); every other page prints wp_kses() as before',
	false !== strpos( $pdp, "<?php \$pdp_desc_out = wp_kses( \$pdp_desc_html, \$pdp_rich_tags ); echo \$pdp_body['flow'] ? FisHotel_Product_Layout::mark_runs( \$pdp_desc_out ) : \$pdp_desc_out; ?>" )
);
check( 'the Dossier entry that runs on is the one runs() names, on a fish page only',
	false !== strpos( $pdp, "\$pdp_runs = \$pdp_body['flow'] ? FisHotel_Product_Layout::runs( array_column( \$pdp_entries, 1 ) ) : -1;" )
	&& false !== strpos( $pdp, "<div class=\"fh-dossier__item<?php echo \$pdp_i === \$pdp_runs ? ' fh-dossier__item--runs' : ''; ?>\">" )
);
check( 'facts_beside() and beside_half(): asked on a fish page with a description, not when beside() already chose; their classes go on the band',
	false !== strpos( $pdp, "if ( \$pdp_body['flow'] && \$pdp_body['prose'] && \$pdp_desc_html !== '' && false === strpos( \$pdp_body['band_class'], '--beside' ) ) {" )
	&& false !== strpos( $pdp, "\$pdp_more = FisHotel_Product_Layout::facts_beside( \$pdp_desc_html, \$pdp_fun_facts );" )
	&& false !== strpos( $pdp, "} elseif ( \$pdp_body['details'] ) {\n            \$pdp_more = FisHotel_Product_Layout::beside_half( \$pdp_desc_html, array_column( \$pdp_entries, 1 ) );" )
	&& false !== strpos( $pdp, "foreach ( \$pdp_more as \$pdp_m ) { \$pdp_body['band_class'] .= ' fh-pdp-body--' . \$pdp_m; }" )
	&& strpos( $pdp, 'FisHotel_Product_Layout::facts_beside(' ) > strpos( $pdp, 'FisHotel_Product_Layout::beside(' )
	&& strpos( $pdp, 'FisHotel_Product_Layout::facts_beside(' ) < strpos( $pdp, "<div class=\"<?php echo esc_attr( \$pdp_body['band_class'] ); ?>\">" )
);
check( 'the lone entry runs on when lone_runs() says so',
	false !== strpos( $pdp, "FisHotel_Product_Layout::lone_runs( \$pdp_desc_html, \$pdp_entries[0][1], \$pdp_body['card'] )" )
	&& false !== strpos( $pdp, "<div class=\"fh-dossier__item fh-story__note<?php echo \$pdp_lone_runs ? ' fh-dossier__item--runs' : ''; ?>\">" )
);
check( 'every entry\'s label is escaped, the lone one too; a care note\'s text is escaped where the entries are built',
	1 === substr_count( $pdp, '<?php echo esc_html( $pdp_entries[0][0] ); ?>' )
	&& 2 === substr_count( $pdp, '<?php echo esc_html( $pdp_entry[0] ); ?>' )
	&& 1 === substr_count( $pdp, "foreach ( \$pdp_care as \$pdp_entry ) { \$pdp_entries[] = [ \$pdp_entry[0], esc_html( \$pdp_entry[1] ) ]; }" )
	&& 2 === substr_count( $pdp, "\$pdp_entries[] = [ \$pdp_entry[0], wp_kses_post( \$pdp_entry[1] ) ];" )
);
check( 'the lone entry is printed in the story: after the text when there is no card, after the card when there is one',
	2 === substr_count( $pdp, "if ( \$pdp_body['lone'] && ! \$pdp_body['card'] ) { echo \$pdp_lone_html; }" )
	&& 1 === substr_count( $pdp, "if ( \$pdp_body['lone'] && \$pdp_body['card'] ) { echo \$pdp_lone_html; }" )
	&& strpos( $pdp, "if ( \$pdp_body['lone'] && \$pdp_body['card'] ) { echo \$pdp_lone_html; }" ) > strpos( $pdp, '</section>' )
	&& false !== strpos( $pdp, '<div class="fh-dossier__item fh-story__note<?php' )
);
check( 'Region is no longer passed to the certificate, and no Category row', false === strpos( $pdp, "'region' => \$region" ) && false === strpos( $pdp, 'wc_get_product_category_list' ) );
check( 'the SKU strip is printed only when it has something in it', false !== strpos( $pdp, "if ( trim( \$pdp_meta ) !== '' ) : ?>" ) );
check( 'both product-meta hooks still fire', 1 === substr_count( $pdp, "do_action( 'woocommerce_product_meta_start' )" ) && 1 === substr_count( $pdp, "do_action( 'woocommerce_product_meta_end' )" ) );
$hooks = [ 'woocommerce_before_single_product', 'woocommerce_before_single_product_summary', 'woocommerce_single_product_summary', 'woocommerce_before_add_to_cart_form', 'woocommerce_before_add_to_cart_button', 'woocommerce_after_add_to_cart_button', 'woocommerce_after_add_to_cart_form', 'woocommerce_after_single_product_summary', 'woocommerce_after_single_product' ];
$missing = [];
foreach ( $hooks as $hook ) {
	if ( ! preg_match( "/do_action\(\s*'" . $hook . "'\s*\)/", $pdp ) ) {
		$missing[] = $hook;
	}
}
check( 'every WooCommerce hook of the page still fires', [] === $missing, implode( ', ', $missing ) );
check( 'the body band comes after the summary hook and before "More Available Now"',
	strpos( $pdp, "do_action( 'woocommerce_after_single_product_summary' )" ) < strpos( $pdp, 'class="fh-pdp-body__inner"' )
	&& strpos( $pdp, 'class="fh-pdp-body__inner"' ) < strpos( $pdp, 'class="fh-related"' )
);
// Private things the page must never read.
$private = [ '_fh_notes', 'hotel_notes', '_fishotel_treats', '_fishotel_use_in', 'fishotel_cleanroom', '_fishotel_compat_category', '_cost', 'supplier', 'reserved', 'tank_number', 'batch' ];
$found   = [];
foreach ( $private as $word ) {
	if ( false !== stripos( $pdp, $word ) ) {
		$found[] = $word;
	}
}
check( 'the page reads no note, cost, supplier, batch, tank or customer field', [] === $found, implode( ', ', $found ) );
$read = [];
preg_match_all( "/get_post_meta\( \\\$product_id, '([^']+)'/", $pdp, $m );
$read = array_values( array_unique( $m[1] ) );
sort( $read );
$known = [ '_fh_common_names', '_fh_foods_feeding', '_fh_habitat', '_fh_max_length', '_fh_min_tank_size', '_fh_reef_safe', '_fh_scientific_name', '_fh_temperament', '_fishotel_active_ingredient', '_fishotel_additives', '_fishotel_best_for', '_fishotel_food_source', '_fishotel_nutrition', '_fishotel_reef_safe' ];
check( 'the fields the page reads are the ones v1.29.0 read — nothing new', $known === $read, j( array_merge( array_diff( $read, $known ), array_diff( $known, $read ) ) ) );
check( 'nothing is stored by the page', false === strpos( $pdp, 'update_post_meta' ) && false === strpos( $pdp, 'update_option' ) );

$css = file_get_contents( dirname( __DIR__ ) . '/assets/css/main.css' ) . file_get_contents( dirname( __DIR__ ) . '/assets/css/woocommerce.css' );
check( 'the old bands have no CSS left', ! preg_match( '/\.fh-(species|careguide)[\w-]*\s*[{,]/', $css ) && ! preg_match( '/\.fh-plan-qt(__inner|__label|__links)?\s*[{,]/', $css ) );
foreach ( [ '.fh-glance', '.fh-pdp-body', '.fh-story__prose', '.fh-story__specs', '.fh-story__spec', '.fh-funfacts', '.fh-dossier', '.fh-product-layout--facts-below', '.fh-product-layout--facts-beside', '.fh-pdp-body--details-first' ] as $class ) {
	check( "CSS for $class", false !== strpos( $css, $class . ' ' ) || false !== strpos( $css, $class . ',' ) );
}
// Beside the photo the list sits under the notice and its rows stretch to
// the photo's bottom edge; it is never pinned to the bottom over a gap, and
// up to 1024px it is the ordinary row across the page.
$beside = substr( $css, strpos( $css, '@media (min-width: 1025px) {' ) );
$beside = substr( $beside, 0, strpos( $beside, "\n}\n" ) );
check( 'facts beside the photo: only from 1025px, stretched, not pinned to the bottom',
	false !== strpos( $beside, '.fh-product-layout--facts-beside .fh-glance {' ) && false !== strpos( $beside, 'align-self: stretch;' )
	&& false === strpos( $beside, 'align-self: end' ) && false !== strpos( $beside, 'grid-template-rows: auto 1fr;' )
	&& ! preg_match( '/@media \(min-width: 769px\) \{\s*\.fh-product-layout--facts-beside/', $css ),
	substr( $beside, 0, 120 )
);
check( 'the photo does not follow the scroll over a facts row under it, at any width',
	false !== strpos( $css, '.fh-product-layout--facts-below .fh-gallery { position: static; }' )
	&& (bool) preg_match( '/@media \(max-width: 1024px\) \{\s*\.fh-product-layout--facts-beside \.fh-gallery \{ position: static; \}/', $css )
);
check( 'the breadcrumb\'s links show the gold focus ring with the other new links', (bool) preg_match( '/\.fishotel-product-page \.page-hero__breadcrumb a:focus-visible,\s*\.fh-glance a:focus-visible,[^{]*\{\s*outline: 2px solid var\(--fh-gold\)/', $css ) );
check( 'the breadcrumb wraps on the product page', (bool) preg_match( '/\.fishotel-product-page \.page-hero__breadcrumb \{[^}]*flex-wrap: wrap/', $css ) );
// The fish band's CSS (v1.30.2): its own block, hung on classes only a
// fish page prints.
$fish_css = '';
if ( false !== ( $fa = strpos( $main_css, '/* 4 ── A fish page' ) ) && false !== ( $fz = strpos( $main_css, '/* ── end of the fish page band' ) ) ) {
	$fish_css = substr( $main_css, $fa, $fz - $fa );
}
$fish_flat = preg_replace( '~/\*.*?\*/~s', '', $fish_css );
$loose     = [];
preg_match_all( '~([^{}@]+)\{[^{}]*\}~', $fish_flat, $rules );
foreach ( $rules[1] as $selectors ) {
	foreach ( explode( ',', $selectors ) as $sel ) {
		$sel = trim( $sel );
		if ( '' !== $sel && false === strpos( $sel, '.fh-pdp-body--flow' ) && false === strpos( $sel, '.fh-pdp-body--beside' ) ) {
			$loose[] = $sel;
		}
	}
}
check( 'the fish band\'s CSS is there, and every one of its rules hangs on --flow or --beside (no medication, food or other page touched)', '' !== $fish_css && count( $rules[1] ) > 20 && [] === $loose, implode( ' | ', $loose ) );
check( 'a list item, a quote and an entry are never cut across columns',
	(bool) preg_match( '/\.fh-pdp-body--flow \.fh-story__prose > \*,\s*\.fh-pdp-body--flow \.fh-story__prose li,\s*\.fh-pdp-body--flow \.fh-story__note \{ break-inside: avoid; \}/', $fish_flat )
	&& (bool) preg_match( '/\.fh-pdp-body--flow \.fh-dossier__item,[^{]*\{[^}]*break-inside: avoid;/', $fish_flat )
);
check( 'a long paragraph (mark_runs()) or a list may go on in the next column, three lines at least on each side; every other paragraph is kept whole',
	(bool) preg_match( '/@media \(min-width: 769px\) \{\s*\.fh-pdp-body--flow \.fh-story__flow \{ columns: 2; column-gap: 64px; \}(?:\s*[^{}]+\{[^{}]*\})*?\s*\.fh-pdp-body--flow \.fh-story__prose > p\.fh-story__run,\s*\.fh-pdp-body--flow \.fh-story__prose > ul,\s*\.fh-pdp-body--flow \.fh-story__prose > ol \{ break-inside: auto; orphans: 3; widows: 3; \}/', $fish_flat )
	&& false === strpos( $fish_flat, '--split' )
);
check( 'a paragraph marked for 1024px and narrower goes on only there',
	(bool) preg_match( '/@media \(min-width: 769px\) and \(max-width: 1024px\) \{\s*\.fh-pdp-body--flow \.fh-story__prose > p\.fh-story__run--tablet \{ break-inside: auto; orphans: 3; widows: 3; \}\s*\}/', $fish_flat )
);
check( 'an entry that runs on (runs(), lone_runs()) may go on in the next column, three lines at least on each side; its label never ends a column',
	(bool) preg_match( '/\.fh-pdp-body--flow \.fh-dossier__items > \.fh-dossier__item\.fh-dossier__item--runs,\s*\.fh-pdp-body--flow \.fh-story__flow > \.fh-story__note\.fh-dossier__item--runs,\s*\.fh-pdp-body--flow \.fh-story > \.fh-story__note\.fh-dossier__item--runs \{ break-inside: auto; orphans: 3; widows: 3; \}/', $fish_flat )
	&& (bool) preg_match( '/\.fh-pdp-body--flow \.fh-dossier__label \{ break-after: avoid; \}/', $fish_flat )
);
check( 'the lone entry after the card runs on in two columns of its own, from 769px only',
	(bool) preg_match( '/@media \(min-width: 769px\) \{(?:\s*[^{}]+\{[^{}]*\})*?\s*\.fh-pdp-body--flow \.fh-story > \.fh-story__note\.fh-dossier__item--runs \{ columns: 2; column-gap: 64px; \}/', $fish_flat )
);
$grid_at = strpos( $fish_flat, 'grid-template-columns: minmax(0, 1fr) minmax(0, 2fr);' );
$wide_at = strpos( $fish_flat, '@media (min-width: 960px) {' );
$wide_end = false !== $wide_at ? strpos( $fish_flat, "\n}\n", $wide_at ) : false;
// v1.31.1: a second grid (the Fun Facts card beside the description, 4.8),
// also only from 960px: every grid of the fish band sits in such a block.
$grids_ok = 2 === substr_count( $fish_flat, 'display: grid' ) && 3 === substr_count( $fish_flat, 'minmax(0, 2fr)' );
foreach ( [ 'display: grid', 'minmax(0, 2fr)', 'minmax(0, 3fr)' ] as $needle ) {
	for ( $at = strpos( $fish_flat, $needle ); false !== $at; $at = strpos( $fish_flat, $needle, $at + 1 ) ) {
		$open = strrpos( substr( $fish_flat, 0, $at ), '@media (min-width: 960px) {' );
		$grids_ok = $grids_ok && false !== $open && false === strpos( substr( $fish_flat, $open, $at - $open ), "\n}\n" );
	}
}
check( 'the beside grids exist only inside @media (min-width: 960px)',
	false !== $grid_at && false !== $wide_at && false !== $wide_end && $wide_at < $grid_at && $grid_at < $wide_end && $grids_ok
);
check( 'the card beside a short description (4.8): the split PHP chose, the heading over the text, the card level with the heading, facts three to a line (two with --facts-two), a lone entry across under both',
	false !== strpos( $fish_flat, '.fh-pdp-body--flow.fh-pdp-body--facts-2-3 .fh-story { grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); }' )
	&& false !== strpos( $fish_flat, '.fh-pdp-body--flow.fh-pdp-body--facts-1-1 .fh-story { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }' )
	&& false !== strpos( $fish_flat, '.fh-pdp-body--flow.fh-pdp-body--facts-beside .fh-story > .fh-pdp-h2 { grid-column: 1; grid-row: 1; }' )
	&& false !== strpos( $fish_flat, '.fh-pdp-body--flow.fh-pdp-body--facts-beside .fh-story__flow { grid-column: 1; grid-row: 2; columns: auto; }' )
	&& false !== strpos( $fish_flat, '.fh-pdp-body--flow.fh-pdp-body--facts-beside .fh-funfacts { grid-column: 2; grid-row: 1 / span 2; margin-top: 0; }' )
	&& false !== strpos( $fish_flat, '.fh-pdp-body--flow.fh-pdp-body--facts-beside .fh-story > .fh-story__note { grid-column: 1 / -1; }' )
	&& false !== strpos( $fish_flat, '.fh-pdp-body--flow.fh-pdp-body--facts-beside .fh-funfacts__item { flex-basis: 26%; }' )
	&& false !== strpos( $fish_flat, '.fh-pdp-body--flow.fh-pdp-body--facts-two .fh-funfacts__item { flex-basis: 40%; }' )
);
check( 'the Dossier beside a short description in half the band (4.8): its entries in one column',
	false !== strpos( $fish_flat, '.fh-pdp-body--beside.fh-pdp-body--beside-half .fh-pdp-body__inner { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }' )
	&& false !== strpos( $fish_flat, '.fh-pdp-body--beside.fh-pdp-body--beside-half .fh-dossier__items { columns: auto; }' )
);
// Every 4.8 rule sits inside a block that starts at 960px: none reaches a
// tablet or a phone (review: moving one out failed no test).
$s48 = substr( $fish_flat, strpos( $fish_flat, '.fh-pdp-body--flow.fh-pdp-body--facts-beside .fh-story {' ) );
$s48 = substr( $s48, 0, strpos( $s48, "\n}\n@media (min-width: 960px) and (max-width: 1024px) {" ) );
$wide48 = substr( $fish_flat, strpos( $fish_flat, '@media (min-width: 960px) and (max-width: 1024px) {', strpos( $fish_flat, '.fh-pdp-body--flow.fh-pdp-body--facts-beside .fh-story {' ) ) );
$wide48 = substr( $wide48, 0, strpos( $wide48, "\n}\n" ) );
$rules48 = preg_match_all( '~(facts-beside|facts-[0-9]-[0-9]|facts-two|beside-half|from-1025)~', $fish_flat );
check( 'every 4.8 rule is inside @media (min-width: 960px) or (min-width: 960px) and (max-width: 1024px)',
	'' !== $s48 && false === strpos( $s48, '@media' ) && false === strpos( $s48, "\n}" )
	&& $rules48 === preg_match_all( '~(facts-beside|facts-[0-9]-[0-9]|facts-two|beside-half|from-1025)~', $s48 . $wide48 )
);
check( 'up to 1024px the gap beside the card is the tablet one (36px, as 4.6)',
	false !== strpos( $wide48, '.fh-pdp-body--flow.fh-pdp-body--facts-beside .fh-story { column-gap: 36px; }' )
);
// --from-1025 (review: a 360 to 419 character paragraph was worse at 960 to
// 1024 beside than stacked): up to 1024px the stacked layout, every value
// the one 4.1 to 4.4 and 4.6 give a page without the classes.
check( '--from-1025 puts back the stacked layout up to 1024px, with the stacked values',
	false !== strpos( $wide48, ".fh-pdp-body--flow.fh-pdp-body--from-1025 .fh-pdp-body__inner,\n  .fh-pdp-body--flow.fh-pdp-body--from-1025 .fh-story { display: block; }" )
	&& false !== strpos( $fish_flat, '.fh-pdp-body--flow .fh-pdp-body__inner { display: block; }' )
	&& false !== strpos( $wide48, '.fh-pdp-body--flow.fh-pdp-body--from-1025 .fh-story__flow { columns: 2; }' )
	&& false !== strpos( $fish_flat, '.fh-pdp-body--flow .fh-story__flow { columns: 2; column-gap: 64px; }' )
	&& false !== strpos( $wide48, '.fh-pdp-body--flow.fh-pdp-body--from-1025 .fh-funfacts { margin-top: 30px; }' )
	&& (bool) preg_match( '~\n\.fh-funfacts \{\s*margin-top: 30px;~', $main_css )
	&& false !== strpos( $wide48, '.fh-pdp-body--flow.fh-pdp-body--from-1025 .fh-funfacts__item { flex-basis: 320px; }' )
	&& false !== strpos( $fish_flat, '.fh-pdp-body--flow .fh-funfacts__item { flex: 1 1 320px; min-width: 0; padding-right: 36px; }' )
	&& (bool) preg_match( '~\.fh-pdp-body--flow\.fh-pdp-body--from-1025 \.fh-dossier \{\s*align-self: auto;\s*border-left: 0;\s*padding-left: 0;\s*margin-top: 44px;\s*padding-top: 40px;\s*border-top: 1px solid var\(--fh-border-md\);\s*\}~', $wide48 )
	&& (bool) preg_match( '~\.fh-pdp-body--flow \.fh-dossier \{\s*align-self: auto;\s*border-left: 0;\s*padding-left: 0;\s*margin-top: 44px;\s*padding-top: 40px;\s*border-top: 1px solid var\(--fh-border-md\);\s*\}~', $fish_flat )
	&& false !== strpos( $wide48, '.fh-pdp-body--flow.fh-pdp-body--from-1025 .fh-dossier__items { columns: 2; column-gap: 36px; }' )
	&& (bool) preg_match( '~\.fh-pdp-body--flow \.fh-dossier__items \{ columns: 2; column-gap: 64px; \}~', $fish_flat )
	&& false !== strpos( $fish_flat, '.fh-pdp-body--flow .fh-dossier__items,' )
);
check( 'the sizes facts_beside() and beside_half() copy are the CSS\'s',
	56 === $L::GRID_GAP && 56 === $L::CARD_SIDES && 36 === $L::FACT_PAD && 546 === $L::ENTRY_MAX && 64 === $L::TEXT_GAP
	&& false !== strpos( $fish_flat, 'column-gap: 56px;' ) && false !== strpos( $main_css, 'border-left: 3px solid var(--fh-gold);' ) && false !== strpos( $main_css, 'padding: 22px 26px 6px;' )
	&& false !== strpos( $fish_flat, 'padding-right: 36px;' ) && false !== strpos( $fish_flat, '.fh-pdp-body--flow .fh-dossier__text { max-width: 39em; }' )
	&& false !== strpos( $fish_flat, '.fh-pdp-body--flow .fh-story__flow { columns: 2; column-gap: 64px; }' )
	// the guess at 960px: the band less 48px a side, the tablet gaps (4.6)
	&& 864 === $L::BAND_960 && 36 === $L::GAP_960 && 28 === $L::FACT_PAD_960 && 33 === $L::DOSSIER_SIDE_960
	&& false !== strpos( $main_css, '--fh-page-pad:    48px;' ) && false !== strpos( $fish_flat, '.fh-pdp-body--flow .fh-funfacts__item { padding-right: 28px; }' )
	&& false !== strpos( $fish_flat, '.fh-pdp-body--beside .fh-dossier { padding-left: 32px; }' )
);
check( 'two columns of text only from 769px (a phone has one column, in HTML order)', (bool) preg_match( '/@media \(min-width: 769px\) \{\s*\.fh-pdp-body--flow \.fh-story__flow \{ columns: 2;/', $fish_flat ) && (bool) preg_match( '/@media \(min-width: 769px\) \{\s*\.fh-pdp-body--flow \.fh-dossier__items \{ columns: 2;/', $fish_flat ) );
check( 'lines stay readable: a fact\'s text and an entry\'s text at most 39em on a fish page', false !== strpos( $fish_flat, '.fh-pdp-body--flow .fh-funfacts__text { display: block; max-width: 39em; }' ) && false !== strpos( $fish_flat, '.fh-pdp-body--flow .fh-dossier__text { max-width: 39em; }' ) );
check( 'no font, picture, import or colour of its own in the fish band\'s CSS', ! preg_match( '/url\(|@import|font-family|#[0-9a-f]{3,6}\b|rgba?\(/i', $fish_flat ) );
check( 'the gold focus ring is unchanged for links in the band', (bool) preg_match( '/\.fh-story__prose a:focus-visible,\s*\.fh-funfacts a:focus-visible \{\s*outline: 2px solid var\(--fh-gold\);\s*outline-offset: 3px;/', $main_css ) );
check( 'no new font, image or script in the new CSS', ! preg_match( '/\.fh-(glance|pdp-body|story|funfacts|dossier)[^{}]*\{[^}]*(url\(|@import|font-family:\s*["\'])/', $css ) );

echo "\n" . ( $failures ? "$failures FAILED" : 'all passed' ) . "\n";
exit( $failures ? 1 : 0 );
