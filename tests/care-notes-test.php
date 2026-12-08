<?php
/**
 * Test for inc/care-notes.php — care notes by fish category (v1.31.0):
 *
 *  - the ladder for Foods & Feeding and for Habitat & Behavior: the
 *    fish's own text, else its category's, else the site-wide default,
 *    else nothing;
 *  - which category: a sub-category beats its parent, a parent the fish
 *    is not ticked in still gives its text, between two unrelated
 *    categories the older one wins — and adding fish never changes it;
 *  - only fish: not a gift card, not a medication;
 *  - a typed "Foods & Feeding: …" line in the description is not said
 *    twice;
 *  - the save: an emptied box really removes that text (the settings
 *    screen's other text fields refuse to), a row with both boxes empty
 *    and a row whose category is gone are dropped, a row that was not on
 *    the form is left alone;
 *  - the table on FisHotel Theme → Product Page and the line under the
 *    two care boxes on a fish's edit screen.
 *
 * No WordPress, no database. Every category, fish and text is invented.
 *
 *   php tests/care-notes-test.php
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );

// ── A small WordPress ───────────────────────────────────────────────────
$GLOBALS['options']    = [];
$GLOBALS['registered'] = [];
$GLOBALS['sections']   = [];
$GLOBALS['hooks']      = [];
$GLOBALS['fired']      = [];
$GLOBALS['meta']       = [];
$GLOBALS['posts']      = [];
$GLOBALS['terms']      = [];   // id => [ name, parent, slug ]
$GLOBALS['in_cats']    = [];   // product id => [ category ids ]
$GLOBALS['can']        = true;
$GLOBALS['term_asks']  = 0;

function add_action( $hook, $cb ) { $GLOBALS['hooks'][ $hook ][] = $cb; }
function add_filter( $hook, $cb ) { $GLOBALS['hooks'][ $hook ][] = $cb; }
function has_action( $hook ) { return ! empty( $GLOBALS['hooks'][ $hook ] ); }
function do_action( $hook ) {
	$GLOBALS['fired'][] = $hook;
	$args = array_slice( func_get_args(), 1 );
	foreach ( $GLOBALS['hooks'][ $hook ] ?? [] as $cb ) {
		call_user_func_array( $cb, $args );
	}
}
function apply_filters( $hook, $value ) { return $value; }
function __( $t, $d = '' ) { return $t; }
function esc_html__( $t, $d = '' ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8', false ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8', false ); }
function esc_textarea( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $u ) { return str_replace( '&', '&#038;', (string) $u ); }
function checked( $a, $b = true, $echo = true ) { $r = (string) $a === (string) $b ? ' checked="checked"' : ''; if ( $echo ) echo $r; return $r; }
function selected( $a, $b = true, $echo = true ) { return ''; }
function wp_nonce_field( $action, $name ) { echo '<input type="hidden" name="' . $name . '" value="nonce-' . $action . '">'; }
function wp_json_encode( $d ) { return json_encode( $d ); }
function wp_unslash( $v ) { return $v; }
function wp_strip_all_tags( $t ) { return trim( strip_tags( (string) $t ) ); }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function sanitize_textarea_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function current_user_can() { return $GLOBALS['can']; }
function admin_url( $path = '' ) { return 'https://shop.example/wp-admin/' . $path; }
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
function get_post_field( $field, $id ) { return $GLOBALS['posts'][ $id ][ $field ] ?? ''; }
function term_objects( array $ids, $object_id = 0 ) {
	$out = [];
	foreach ( $ids as $id ) {
		$t     = $GLOBALS['terms'][ $id ];
		$out[] = (object) [ 'term_id' => $id, 'name' => $t[0], 'parent' => $t[1], 'slug' => $t[2], 'object_id' => $object_id ];
	}
	return $out;
}
function get_terms( $args = [] ) {
	$GLOBALS['term_asks']++;
	// A failed look-up (taxonomy not registered, database error): WordPress gives a WP_Error.
	if ( ! empty( $GLOBALS['terms_fail'] ) ) return new WP_Error_Stub();
	return term_objects( array_keys( $GLOBALS['terms'] ) );
}
class WP_Error_Stub {}
function wp_specialchars_decode( $t, $q = ENT_NOQUOTES ) { return htmlspecialchars_decode( (string) $t, ENT_QUOTES ); }
function get_the_terms( $id, $tax ) { return isset( $GLOBALS['in_cats'][ $id ] ) ? term_objects( $GLOBALS['in_cats'][ $id ] ) : false; }
function get_posts( $args = [] ) {
	$root = $args['tax_query'][0]['terms'][0];
	$ids  = [];
	foreach ( $GLOBALS['in_cats'] as $pid => $cats ) {
		if ( in_array( $root, $cats, true ) ) $ids[] = $pid;
	}
	return $ids;
}
function wp_get_object_terms( $ids, $tax, $args = [] ) {
	$out = [];
	foreach ( $ids as $pid ) {
		$out = array_merge( $out, term_objects( $GLOBALS['in_cats'][ $pid ], $pid ) );
	}
	return $out;
}
function slugs_of( $id ) {
	return array_map( function ( $cid ) { return $GLOBALS['terms'][ $cid ][2]; }, $GLOBALS['in_cats'][ $id ] ?? [] );
}
function fishotel_is_quarantined_fish( $id = null ) { return in_array( 'quarantined-fish', slugs_of( (int) $id ), true ); }
function fishotel_is_medication_product( $id = null ) { return (bool) array_intersect( [ 'medications', 'worm-meds' ], slugs_of( (int) $id ) ); }
function fishotel_is_food_product( $id = null ) { return in_array( 'fish-food', slugs_of( (int) $id ), true ); }

// Options, with the Settings API's own behaviour: the registered cleaner
// runs on every save; a first save runs it twice (update_option() and then
// add_option()); the add / update hooks fire only when something changed.
function register_setting( $group, $key, $args ) { $GLOBALS['registered'][ $key ] = $args + [ 'group' => $group ]; }
function add_settings_section( $id, $title, $cb, $page ) { $GLOBALS['sections'][ $page ][ $id ] = [ 'title' => $title, 'cb' => $cb, 'fields' => [] ]; }
function add_settings_field( $key, $label, $cb, $page, $section, $args ) { $GLOBALS['sections'][ $page ][ $section ]['fields'][ $key ] = [ 'label' => $label, 'cb' => $cb, 'args' => $args ]; }
function get_option( $key, $default = false ) {
	$GLOBALS['option_asks'][] = $key;
	if ( array_key_exists( $key, $GLOBALS['options'] ) ) return $GLOBALS['options'][ $key ];
	if ( isset( $GLOBALS['registered'][ $key ] ) && array_key_exists( 'default', $GLOBALS['registered'][ $key ] ) && false === $default ) return $GLOBALS['registered'][ $key ]['default'];
	return $default;
}
function sanitize_option( $key, $value ) {
	$cb = $GLOBALS['registered'][ $key ]['sanitize_callback'] ?? null;
	return $cb ? call_user_func( $cb, $value ) : $value;
}
function update_option( $key, $value ) {
	$value = sanitize_option( $key, $value );
	$had   = array_key_exists( $key, $GLOBALS['options'] );
	$old   = $had ? $GLOBALS['options'][ $key ] : ( $GLOBALS['registered'][ $key ]['default'] ?? false );
	if ( $value === $old || serialize( $value ) === serialize( $old ) ) return false;
	if ( ! $had ) {
		$value = sanitize_option( $key, $value );
		$GLOBALS['options'][ $key ] = $value;
		do_action( 'add_option_' . $key, $key, $value );
		return true;
	}
	$GLOBALS['options'][ $key ] = $value;
	do_action( 'update_option_' . $key, $old, $value, $key );
	return true;
}
/** What options.php does with one posted form of the Product Page. */
function save_product_page( array $post ) {
	foreach ( $GLOBALS['registered'] as $key => $args ) {
		if ( 'fishotel_product' !== $args['group'] ) continue;
		update_option( $key, array_key_exists( $key, $post ) ? wp_unslash( $post[ $key ] ) : null );
	}
}

$root = dirname( __DIR__ );
require_once $root . '/inc/product-facts.php';
require_once $root . '/inc/product-layout.php';
require_once $root . '/inc/care-notes.php';
require_once $root . '/inc/hotel-data.php';
require_once $root . '/inc/admin-settings.php';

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
function render( $cb, $arg ) { ob_start(); call_user_func( $cb, $arg ); return ob_get_clean(); }
/** The Fish facts box of one product, and the part under one care box. */
function box( $pid ) { FisHotel_Care_Notes::flush(); return render( [ 'FisHotel_Hotel_Data', 'render_meta_box' ], (object) [ 'ID' => $pid ] ); }
function under( $html, $field ) {
	return preg_match( '~<textarea name="' . $field . '"[^>]*>.*?</textarea>(.*?)</div>~s', $html, $m ) ? trim( preg_replace( '/\s+/', ' ', $m[1] ) ) : 'NOT FOUND';
}
function text_of( $html ) { return trim( preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) ); }

$N = 'FisHotel_Care_Notes';

// ── Invented shop ───────────────────────────────────────────────────────
$GLOBALS['terms'] = [
	10 => [ 'Quarantined Fish', 0, 'quarantined-fish' ],
	15 => [ 'Uncategorized', 0, 'uncategorized' ],
	21 => [ 'Angelfish', 10, 'angelfish' ],
	25 => [ 'Gobies', 10, 'gobies' ],
	26 => [ 'Nano Fish', 10, 'nano-fish' ],
	27 => [ 'Tangs', 10, 'tangs' ],
	28 => [ 'Bristletooth Tangs', 27, 'bristletooth-tangs' ],
	29 => [ 'Wrasses', 10, 'wrasses' ],
	40 => [ 'Medications', 0, 'medications' ],
	41 => [ 'Worm Treatments', 40, 'worm-meds' ],
	45 => [ 'Fish Food', 0, 'fish-food' ],
	50 => [ 'Gift Cards', 0, 'gift-cards' ],
	60 => [ 'Staff Picks', 0, 'staff-picks' ],
	61 => [ 'Pick of the Month', 60, 'pick-of-the-month' ],
	70 => [ 'Dry Goods', 0, 'dry-goods' ],
];
$GLOBALS['options']['default_product_cat'] = 15;
$tree = [];
foreach ( $GLOBALS['terms'] as $id => $t ) {
	$tree[ $id ] = [ 'name' => $t[0], 'parent' => $t[1], 'slug' => $t[2] ];
}
$ROOT = 10;
$rows = [
	26 => [ 'foods' => '', 'habitat' => 'NANO-HABITAT small tanks, calm tank mates.' ],
	27 => [ 'foods' => 'TANGS-FOODS graze all day; dried seaweed every day.', 'habitat' => 'TANGS-HABITAT long tanks with rock to graze.' ],
	28 => [ 'foods' => '', 'habitat' => 'BRISTLE-HABITAT calmer, fine in a smaller tank.' ],
	60 => [ 'foods' => 'PICKS-FOODS a mixed diet.', 'habitat' => '' ],
];
$SITE = 'SITE-DEFAULT feed small amounts twice a day.';

// ── The ladder ──────────────────────────────────────────────────────────
echo "the ladder\n";
$p = $N::pick( 'habitat', 'OWN-HABITAT my words', [ 10, 27 ], $tree, $rows, $SITE, $ROOT );
check( 'the fish\'s own text wins over its category and the site default', 'own' === $p['source'] && 'OWN-HABITAT my words' === $p['text'], j( $p ) );
$p = $N::pick( 'foods', '', [ 10, 27 ], $tree, $rows, $SITE, $ROOT );
check( 'own box empty: the category\'s text', 'category' === $p['source'] && 27 === $p['id'] && 'Tangs' === $p['name'] && 0 === strpos( $p['text'], 'TANGS-FOODS' ) && [] === $p['also'], j( $p ) );
$p = $N::pick( 'habitat', '', [ 10, 27, 28 ], $tree, $rows, $SITE, $ROOT );
check( 'a sub-category beats its parent', 'category' === $p['source'] && 'Bristletooth Tangs' === $p['name'] && [] === $p['also'], j( $p ) );
check( 'whatever order the categories come in', 'Bristletooth Tangs' === $N::pick( 'habitat', '', [ 28, 27, 10 ], $tree, $rows, $SITE, $ROOT )['name'] );
$p = $N::pick( 'foods', '', [ 10, 28 ], $tree, $rows, $SITE, $ROOT );
check( 'a parent the fish is not ticked in still gives its text (Bristletooth Tangs has no Foods text: Tangs)', 'category' === $p['source'] && 'Tangs' === $p['name'], j( $p ) );
check( 'the sub-category\'s own text is used for the other note', 'Bristletooth Tangs' === $N::pick( 'habitat', '', [ 10, 28 ], $tree, $rows, $SITE, $ROOT )['name'] );
$p = $N::pick( 'habitat', '', [ 10, 28, 26 ], $tree, $rows, $SITE, $ROOT );
check( 'two unrelated categories that both have text: the older one (lower id) wins', 'category' === $p['source'] && 26 === $p['id'] && 'Nano Fish' === $p['name'], j( $p ) );
check( 'and the other one is named', [ 'Bristletooth Tangs' ] === $p['also'], j( $p['also'] ) );
check( 'the same pick whatever order the categories come in', 26 === $N::pick( 'habitat', '', [ 26, 10, 28 ], $tree, $rows, $SITE, $ROOT )['id'] );

// Adding fish to either category does not change the pick: the rule never
// sees how many fish a category has.
$ref = new ReflectionMethod( $N, 'pick' );
$params = array_map( function ( $prm ) { return $prm->getName(); }, $ref->getParameters() );
check( 'the rule is not given any count of fish', [ 'note', 'own', 'cat_ids', 'tree', 'rows', 'site_default', 'fish_root_id', 'typed' ] === $params, j( $params ) );
$crowded = $tree;
$crowded[28]['count'] = 400;
$crowded[26]['count'] = 1;
$busy = $N::pick( 'habitat', '', [ 10, 28, 26 ], $crowded, $rows, $SITE, $ROOT );
$crowded[28]['count'] = 1;
$crowded[26]['count'] = 400;
check( 'adding fish to either category does not change the pick', $p === $busy && $p === $N::pick( 'habitat', '', [ 10, 28, 26 ], $crowded, $rows, $SITE, $ROOT ) );
check( 'crumb_order() (most fish first) is not what decides', false === strpos( file_get_contents( $root . '/inc/care-notes.php' ), 'crumb_order(' ) );

$with_root = $rows + [ 10 => [ 'foods' => 'ROOT-FOODS every fish', 'habitat' => 'ROOT-HABITAT every fish' ] ];
$p = $N::pick( 'foods', '', [ 10, 25 ], $tree, $with_root, $SITE, $ROOT );
check( 'a Quarantined Fish row never counts (that is what the site default is for)', 'site' === $p['source'] && $SITE === $p['text'], j( $p ) );
check( 'not when the fish is only in Quarantined Fish either', 'none' === $N::pick( 'foods', '', [ 10 ], $tree, $with_root, '', $ROOT )['source'] );
$p = $N::pick( 'foods', "  \n ", [ 10, 27 ], $tree, $rows, $SITE, $ROOT );
check( 'spaces only is empty: own box', 'category' === $p['source'], j( $p ) );
$blank = $rows;
$blank[27]['foods'] = "   \n";
check( 'spaces only is empty: category box', 'site' === $N::pick( 'foods', '', [ 10, 27 ], $tree, $blank, $SITE, $ROOT )['source'] );
check( 'spaces only is empty: site default', 'none' === $N::pick( 'foods', '', [ 10, 25 ], $tree, $rows, '   ', $ROOT )['source'] );
$p = $N::pick( 'foods', '', [ 10, 25 ], $tree, $rows, $SITE, $ROOT );
check( 'no category text: the site default', 'site' === $p['source'] && $SITE === $p['text'] && 0 === $p['id'], j( $p ) );
$p = $N::pick( 'foods', '', [ 10, 25 ], $tree, $rows, '', $ROOT );
check( 'no category text and no default: nothing', 'none' === $p['source'] && '' === $p['text'], j( $p ) );
check( 'the two notes are picked separately', 'Tangs' === $N::pick( 'foods', '', [ 10, 26, 27 ], $tree, $rows, '', $ROOT )['name'] && 26 === $N::pick( 'habitat', '', [ 10, 26, 27 ], $tree, $rows, '', $ROOT )['id'] );
$p = $N::pick( 'foods', '', [ 10, 61 ], $tree, $rows, '', $ROOT );
check( 'a category outside Quarantined Fish that a fish is ticked in works the same way (climbs to its parent)', 'category' === $p['source'] && 'Staff Picks' === $p['name'], j( $p ) );
check( 'a category that no longer exists gives nothing', 'none' === $N::pick( 'foods', '', [ 10, 999 ], $tree, $rows + [ 999 => [ 'foods' => 'GONE', 'habitat' => '' ] ], '', $ROOT )['source'] );
$loop = $tree;
$loop[27]['parent'] = 28;
check( 'a category tree that loops does not hang', is_array( $N::pick( 'foods', '', [ 28 ], $loop, [], '', $ROOT ) ) );

$p = $N::pick( 'foods', '', [ 10, 27 ], $tree, $rows, $SITE, $ROOT, true );
check( 'a typed description line for the note blocks the category text; the site default keeps today\'s behaviour', 'site' === $p['source'] && $SITE === $p['text'] && 'Tangs' === $p['held'], j( $p ) );
$p = $N::pick( 'foods', '', [ 10, 27 ], $tree, $rows, '', $ROOT, true );
check( 'typed line and no default: nothing is added', 'none' === $p['source'] && '' === $p['text'], j( $p ) );
check( 'own text still wins when a line is typed too', 'own' === $N::pick( 'foods', 'MINE', [ 10, 27 ], $tree, $rows, $SITE, $ROOT, true )['source'] );

// ── The cleaner ─────────────────────────────────────────────────────────
echo "the save\n";
$alive  = array_keys( $tree );
$stored = $rows;
$posted = [
	26 => [ 'foods' => '', 'habitat' => $rows[26]['habitat'] ],
	27 => [ 'foods' => '', 'habitat' => $rows[27]['habitat'] ],      // Foods box emptied
	28 => [ 'foods' => '', 'habitat' => '' ],                        // both emptied
	25 => [ 'foods' => ' GOBIES-FOODS new text ', 'habitat' => '' ], // newly typed
	21 => [ 'foods' => '', 'habitat' => '' ],                        // never had any
];
$out = $N::clean_table( $posted, $stored, $alive );
check( 'an empty box in the posted table removes the stored text', isset( $out[27] ) && '' === $out[27]['foods'] && $rows[27]['habitat'] === $out[27]['habitat'], j( $out[27] ?? null ) );
check( 'a row with both boxes empty is dropped', ! isset( $out[28] ) && ! isset( $out[21] ) );
check( 'new text is stored, trimmed', 'GOBIES-FOODS new text' === ( $out[25]['foods'] ?? null ) );
check( 'a row that was not on the form is left as it is', $rows[60] === ( $out[60] ?? null ), j( $out[60] ?? null ) );
check( 'rows are in category order', [ 25, 26, 27, 60 ] === array_keys( $out ), j( array_keys( $out ) ) );
check( 'saving the result again changes nothing', $out === $N::clean_table( $out, $out, $alive ) && $out === $N::clean_table( $out, [], $alive ) );
$gone = array_values( array_diff( $alive, [ 28, 60 ] ) );
$out2 = $N::clean_table( [ 28 => [ 'foods' => 'x', 'habitat' => 'y' ] ], $stored, $gone );
check( 'a row whose category is gone is dropped: posted or only stored', ! isset( $out2[28] ) && ! isset( $out2[60] ) && isset( $out2[27] ), j( array_keys( $out2 ) ) );
check( 'nothing posted (a form with no categories on it): the table is kept', $rows === $N::clean_table( null, $stored, $alive ) && $rows === $N::clean_table( '', $stored, $alive ) && $rows === $N::clean_table( [], $stored, $alive ) );
check( 'one box of a row missing from the form: that box keeps its text', $rows[27]['foods'] === $N::clean_table( [ 27 => [ 'habitat' => 'new' ] ], $stored, $alive )[27]['foods'] );
$out3 = $N::clean_table( [ 27 => [ 'foods' => "<b>Bold</b> words\nsecond line<script>x()</script>", 'habitat' => [ 'not', 'text' ] ], 'abc' => [ 'foods' => 'x' ], -4 => [ 'foods' => 'x' ], 26 => 'not a row' ], [], $alive );
check( 'plain text only; a value that is not text is empty; an id that is not a category is ignored', [ 27 ] === array_keys( $out3 ) && false === strpos( $out3[27]['foods'], '<' ) && '' === $out3[27]['habitat'], j( $out3 ) );
check( 'the table is keyed by category id (a renamed category keeps its text)', $out === $N::clean_table( $out, $out, $alive ) && ! preg_match( '/slug|name/', implode( ',', array_map( 'strval', array_keys( $out ) ) ) ) );

// ── The settings screen: register, save, empty a box ────────────────────
echo "the settings screen\n";
FisHotel_Admin_Settings::register_settings();
$reg = $GLOBALS['registered'];
check( 'the table is a setting of the Product Page', isset( $reg['fh_care_by_cat'] ) && 'fishotel_product' === $reg['fh_care_by_cat']['group'] && [] === $reg['fh_care_by_cat']['default'] );
check( 'it has its own cleaner', [ 'FisHotel_Care_Notes', 'sanitize_table' ] === $reg['fh_care_by_cat']['sanitize_callback'] && is_callable( $reg['fh_care_by_cat']['sanitize_callback'] ) );
$page = $GLOBALS['sections']['fishotel-product'];
$ids  = array_keys( $page );
check( 'the section sits directly above "Care Guide Defaults"', array_search( 'fh_section_care_by_cat', $ids, true ) + 1 === array_search( 'fh_section_care', $ids, true ), j( $ids ) );
check( 'section title', 'Care notes by fish category' === $page['fh_section_care_by_cat']['title'] );
check( 'section text', 'Type each note once per category. A fish whose own box is empty shows its category’s text; a fish with its own text always shows its own. Empty a box to remove that category’s text. Fish pages only.' === text_of( render( $page['fh_section_care_by_cat']['cb'], null ) ) );
check( 'the two default help lines name the category', 'Shown on a fish that has no Foods & Feeding text of its own and none from its category. Fish pages only.' === $page['fh_section_care']['fields']['fh_default_foods']['args']['description']
	&& 'Shown on a fish that has no Habitat & Behavior text of its own and none from its category. Fish pages only.' === $page['fh_section_care']['fields']['fh_default_habitat']['args']['description'] );
check( 'the default is in the settings list, shaped like the other lists', (bool) preg_match( "/'fh_care_by_cat'\s*=>\s*\[\],/", file_get_contents( $root . '/inc/admin-settings.php' ) ) && [] === FisHotel_Admin_Settings::defaults()['fh_care_by_cat'] );

// Nothing exists until something is typed.
$form = [ 'fh_qt_line_1' => '14 days observation', 'fh_default_foods' => $SITE, 'fh_default_habitat' => '' ];
$empty_table = [];
foreach ( [ 21, 25, 26, 27, 28, 29, 60, 61 ] as $id ) {
	$empty_table[ $id ] = [ 'foods' => '', 'habitat' => '' ];
}
$GLOBALS['fired'] = [];
add_action( 'breeze_clear_all_cache', function () {} );
save_product_page( $form + [ 'fh_care_by_cat' => $empty_table ] );
check( 'saving the screen with every box empty stores no table at all', ! array_key_exists( 'fh_care_by_cat', $GLOBALS['options'] ) );
check( 'and clears no cache', ! in_array( 'breeze_clear_all_cache', $GLOBALS['fired'], true ) );

$typed = $empty_table;
foreach ( $rows as $id => $row ) {
	$typed[ $id ] = $row;
}
$GLOBALS['fired'] = [];
save_product_page( $form + [ 'fh_care_by_cat' => $typed ] );
check( 'typing into the boxes and saving stores exactly the filled rows', $rows === $GLOBALS['options']['fh_care_by_cat'], j( $GLOBALS['options']['fh_care_by_cat'] ?? null ) );
check( 'the page cache is cleared once, because fish pages changed', 1 === count( array_keys( $GLOBALS['fired'], 'breeze_clear_all_cache', true ) ), j( $GLOBALS['fired'] ) );
$GLOBALS['fired'] = [];
save_product_page( $form + [ 'fh_care_by_cat' => $typed ] );
check( 'saving again with nothing changed clears no cache', ! in_array( 'breeze_clear_all_cache', $GLOBALS['fired'], true ) );

// The reason this table has its own cleaner.
$GLOBALS['options']['fh_default_habitat'] = 'DEFAULT-HABITAT typed before';
save_product_page( $form + [ 'fh_care_by_cat' => $typed ] );
check( '(an ordinary text field of this screen refuses to be emptied: that rule stays as it is)', 'DEFAULT-HABITAT typed before' === $GLOBALS['options']['fh_default_habitat'] );
$emptied = $typed;
$emptied[27]['foods'] = '';
$GLOBALS['fired'] = [];
save_product_page( $form + [ 'fh_care_by_cat' => $emptied ] );
$now = $GLOBALS['options']['fh_care_by_cat'];
check( 'emptying a category box and saving really removes that text', '' === $now[27]['foods'] && $rows[27]['habitat'] === $now[27]['habitat'], j( $now[27] ) );
check( 'and no other row changed', $rows[26] === $now[26] && $rows[28] === $now[28] && $rows[60] === $now[60] );
check( 'the page cache is cleared for it', in_array( 'breeze_clear_all_cache', $GLOBALS['fired'], true ) );
$emptied[27]['habitat'] = '';
save_product_page( $form + [ 'fh_care_by_cat' => $emptied ] );
check( 'emptying its second box too drops the row', ! isset( $GLOBALS['options']['fh_care_by_cat'][27] ) && 3 === count( $GLOBALS['options']['fh_care_by_cat'] ) );
save_product_page( $form );
check( 'a save that does not carry the table (another form, a cut-off request) keeps it', 3 === count( $GLOBALS['options']['fh_care_by_cat'] ) );
unset( $GLOBALS['terms'][28] );
save_product_page( $form + [ 'fh_care_by_cat' => array_diff_key( $emptied, [ 28 => 1 ] ) ] );
check( 'a category that was deleted loses its row at the next save', [ 26, 60 ] === array_keys( $GLOBALS['options']['fh_care_by_cat'] ), j( array_keys( $GLOBALS['options']['fh_care_by_cat'] ) ) );
$GLOBALS['terms'][28] = [ 'Bristletooth Tangs', 27, 'bristletooth-tangs' ];
check( 'no other setting of the screen was touched by these saves', '14 days observation' === get_option( 'fh_qt_line_1' ) && $SITE === get_option( 'fh_default_foods' ) && 'DEFAULT-HABITAT typed before' === get_option( 'fh_default_habitat' ) );

// ── Which categories are listed ─────────────────────────────────────────
echo "the list of categories\n";
$GLOBALS['in_cats'] = [
	101 => [ 10, 27 ],          // Copperline Tang
	102 => [ 10, 26, 28 ],      // in Nano Fish and Bristletooth Tangs
	103 => [ 10, 28 ],          // only in the narrow category
	104 => [ 10, 25 ],          // Gobies: no text
	105 => [ 27 ],              // ticked in Tangs but NOT in Quarantined Fish: not a fish
	106 => [ 40, 41 ],          // a medication
	107 => [ 10, 27 ],          // a tang with a typed Foods line in its description
	108 => [ 10, 61 ],          // a fish in Pick of the Month
	109 => [ 50 ],              // a gift card
	110 => [ 45 ],              // a food
	111 => [ 10, 41 ],          // ticked in Quarantined Fish and in a medication category
	112 => [ 10, 45, 15 ],      // a fish also in Fish Food and Uncategorized
];
$excluded = $N::excluded_ids( $tree, $ROOT, 15 );
sort( $excluded );
check( 'never listed: Quarantined Fish itself, Uncategorized, the Medications tree, food categories', [ 10, 15, 40, 41, 45 ] === $excluded, j( $excluded ) );
$GLOBALS['options']['fh_care_by_cat'] = $rows;
$N::flush();
$fish_cats = $N::fish_cats();
$list      = $N::listed( $tree, $fish_cats, $rows, $ROOT, $excluded );
$names     = array_map( function ( $c ) { return ( $c['path'] ? implode( ' › ', $c['path'] ) . ' › ' : '' ) . $c['name']; }, $list );
check( 'every category under Quarantined Fish, plus any other a fish is ticked in, A to Z, a sub-category under its parent',
	[ 'Angelfish', 'Gobies', 'Nano Fish', 'Staff Picks', 'Staff Picks › Pick of the Month', 'Tangs', 'Tangs › Bristletooth Tangs', 'Wrasses' ] === $names, j( $names ) );
$count = array_column( $list, 'fish', 'name' );
check( 'how many fish: its own and those of its sub-categories; a product that is not in Quarantined Fish is not a fish', 4 === $count['Tangs'] && 2 === $count['Bristletooth Tangs'] && 1 === $count['Gobies'] && 0 === $count['Angelfish'] && 1 === $count['Staff Picks'], j( $count ) );
check( 'Dry Goods and Gift Cards (no fish) are not listed', ! array_intersect( [ 'Dry Goods', 'Gift Cards', 'Fish Food', 'Medications', 'Worm Treatments', 'Uncategorized', 'Quarantined Fish' ], array_column( $list, 'name' ) ) );
$list2 = $N::listed( $tree, [], [ 70 => [ 'foods' => 'x', 'habitat' => '' ] ], $ROOT, $excluded );
check( 'a category that still holds text is listed even with no fish, so the text can be seen and removed', in_array( 'Dry Goods', array_column( $list2, 'name' ), true ) );

$screen = render( [ $N, 'render_table' ], 'fh_care_by_cat' );
check( 'one card per listed category, each with an address of its own', 8 === substr_count( $screen, 'class="fh-care-cat"' ) && false !== strpos( $screen, 'id="fh-care-cat-27"' ) );
check( 'two boxes per card, named by category id', 16 === substr_count( $screen, '<textarea ' ) && false !== strpos( $screen, 'name="fh_care_by_cat[27][foods]"' ) && false !== strpos( $screen, 'name="fh_care_by_cat[28][habitat]"' ) );
check( 'each box has a label that names its category for a screen reader', false !== strpos( $screen, '<label for="fh-care-27-foods">Foods &amp; Feeding<span class="screen-reader-text"> for Tangs</span></label>' ) && false !== strpos( $screen, 'id="fh-care-27-foods"' ), '' );
check( 'the stored text is in its box', false !== strpos( $screen, '>TANGS-FOODS graze all day; dried seaweed every day.</textarea>' ) );
check( 'an empty box is two lines tall, a filled one at least three', (bool) preg_match( '/name="fh_care_by_cat\[25\]\[foods\]" rows="2"/', $screen ) && (bool) preg_match( '/name="fh_care_by_cat\[27\]\[foods\]" rows="3"/', $screen ) && 8 === $N::box_rows( str_repeat( 'word ', 200 ) ) );
check( 'a sub-category reads "Tangs › Bristletooth Tangs"', false !== strpos( $screen, '<span class="fh-care-cat__parent">Tangs &rsaquo;</span> Bristletooth Tangs' ) );
check( 'the count', false !== strpos( $screen, 'Tangs <span class="fh-care-cat__count">4 fish</span>' ) );
check( 'under an empty box of a sub-category whose parent has text', 1 === substr_count( $screen, 'Empty = these fish show the Tangs text.' ) && 1 === substr_count( $screen, 'Empty = these fish show the Staff Picks text.' ) && 2 === substr_count( $screen, 'fh-care-cat__use' ) );
check( 'under the list: the rule, and a second Save button in the same form', false !== strpos( $screen, 'A sub-category beats its parent. Each fish&rsquo;s edit screen says which text it shows.' ) && 1 === substr_count( $screen, '<input type="submit" name="submit" class="button button-primary" value="Save Settings">' ) && false === strpos( $screen, '<form' ) && false === strpos( $screen, 'id="submit"' ) );
check( 'no "Shown on N of M fish" counts and no list of removed categories (cut in review)', ! preg_match( '/Shown on \d|removed/i', $screen ) );
check( 'no Quarantined Fish, medication or food card', ! preg_match( '/fh_care_by_cat\[(10|15|40|41|45|50|70)\]/', $screen ) );
$admin_css = FisHotel_Admin_Settings::admin_inline_css();
check( 'two boxes side by side, one under the other on a phone', (bool) preg_match( '/\.fh-care-cat \.fh-row \{ display: grid; grid-template-columns: 1fr 1fr;/', $admin_css ) && (bool) preg_match( '/@media \(max-width: 782px\) \{ \.fh-care-cat \.fh-row \{ grid-template-columns: 1fr; \} \}/', $admin_css ) );

$GLOBALS['terms_keep'] = $GLOBALS['terms'];
$GLOBALS['terms']      = [ 50 => [ 'Gift Cards', 0, 'gift-cards' ] ];
$N::flush();
$none = render( [ $N, 'render_table' ], 'fh_care_by_cat' );
check( 'a shop with no fish categories: one plain line, no boxes, no second button', false !== strpos( $none, 'No fish categories yet.' ) && false === strpos( $none, '<textarea' ) && false === strpos( $none, 'type="submit"' ) );
$GLOBALS['terms'] = $GLOBALS['terms_keep'];
$N::flush();

// ── A product's page ────────────────────────────────────────────────────
echo "for a product\n";
$GLOBALS['options']['fh_default_foods']   = $SITE;
$GLOBALS['options']['fh_default_habitat'] = '';
$GLOBALS['meta'][101] = [ '_fh_habitat' => 'OWN-HABITAT my words' ];
$GLOBALS['meta'][105] = [];
$GLOBALS['meta'][109] = [ '_fh_habitat' => 'GIFT-OWN typed on a gift card' ];
$GLOBALS['posts'][107] = [ 'post_content' => "<p>A fine tang.</p><p>Foods and Feeding: TYPED-FOODS it eats what the description says.</p>", 'post_excerpt' => '' ];
$N::flush();
$n = $N::for_product( 101 );
check( 'Copperline Tang: Foods & Feeding is the Tangs text, Habitat & Behavior is its own', 'category' === $n['foods']['source'] && 'Tangs' === $n['foods']['name'] && 'own' === $n['habitat']['source'] && 'OWN-HABITAT my words' === $n['habitat']['text'], j( $n ) );
check( 'the category rung alone, for the product page', [ 'foods' => $rows[27]['foods'], 'habitat' => '' ] === $N::category_text( 101 ) );
$n = $N::for_product( 102 );
check( 'a fish in Nano Fish and Bristletooth Tangs: Foods from Tangs (the parent), Habitat from Nano Fish (the older)', 'Tangs' === $n['foods']['name'] && 'Nano Fish' === $n['habitat']['name'] && [ 'Bristletooth Tangs' ] === $n['habitat']['also'], j( $n ) );
$n = $N::for_product( 103 );
check( 'a fish only in the narrow category: Foods from its parent, Habitat from itself', 'Tangs' === $n['foods']['name'] && 'Bristletooth Tangs' === $n['habitat']['name'] );
$n = $N::for_product( 104 );
check( 'a fish in a category with no text: the site default, or nothing', 'site' === $n['foods']['source'] && $SITE === $n['foods']['text'] && 'none' === $n['habitat']['source'] && [ 'foods' => '', 'habitat' => '' ] === $N::category_text( 104 ), j( $n ) );
$n = $N::for_product( 105 );
check( 'not a fish (ticked in Tangs, not in Quarantined Fish): nothing — no category text, no default', 'none' === $n['foods']['source'] && 'none' === $n['habitat']['source'] && '' === $n['foods']['text'], j( $n ) );
$n = $N::for_product( 109 );
check( 'a gift card: its own text if it has one, never category or default text', 'none' === $n['foods']['source'] && 'own' === $n['habitat']['source'], j( $n ) );
$n = $N::for_product( 106 );
check( 'a medication gives nothing', 'none' === $n['foods']['source'] && 'none' === $n['habitat']['source'] && [ 'foods' => '', 'habitat' => '' ] === $N::category_text( 106 ) );
check( 'a food gives nothing', 'none' === $N::for_product( 110 )['foods']['source'] );
$GLOBALS['options']['fh_care_by_cat'] = $rows + [ 41 => [ 'foods' => 'MED-CAT-FOODS', 'habitat' => 'MED-CAT-HABITAT' ], 45 => [ 'foods' => 'FOOD-CAT-FOODS', 'habitat' => '' ], 15 => [ 'foods' => 'UNCAT-FOODS', 'habitat' => '' ] ];
$N::flush();
$n = $N::for_product( 111 );
check( 'a medication category never gives text, even with a row stored for it and a product ticked in Quarantined Fish too', 'category' !== $n['foods']['source'] && 'category' !== $n['habitat']['source'], j( $n ) );
check( 'and whatever its fields hold, a medication page prints no care note (care_notes(), unchanged)', [] === FisHotel_Product_Layout::care_notes( $n['foods']['text'], 'anything', true ) );
check( 'a food category and Uncategorized never give text either', 'site' === $N::for_product( 112 )['foods']['source'] );
$GLOBALS['options']['fh_care_by_cat'] = $rows;
$N::flush();
$n = $N::for_product( 107 );
check( 'a typed "Foods and Feeding:" line in the description: the Tangs text is not added for that note', 'site' === $n['foods']['source'] && 'Tangs' === $n['foods']['held'] && '' === $N::category_text( 107 )['foods'], j( $n['foods'] ) );
check( 'the other note of that fish still gets the category text', 'category' === $n['habitat']['source'] && 'Tangs' === $n['habitat']['name'] );
$n = $N::for_product( 108 );
check( 'a fish in a category outside Quarantined Fish', 'Staff Picks' === $n['foods']['name'] );
check( 'no product: nothing', 'none' === $N::for_product( 0 )['foods']['source'] );

// Until something is typed, nothing is looked up.
unset( $GLOBALS['options']['fh_care_by_cat'] );
$N::flush();
$GLOBALS['term_asks'] = 0;
$n = $N::for_product( 101 );
$m = $N::for_product( 104 );
check( 'with no table stored the ladder is the v1.30.0 one: own, else the site default', 'site' === $n['foods']['source'] && 'own' === $n['habitat']['source'] && 'site' === $m['foods']['source'] && 'none' === $m['habitat']['source'], j( [ $n, $m ] ) );
check( 'and no category is looked up for it', 0 === $GLOBALS['term_asks'] );
$GLOBALS['options']['fh_care_by_cat'] = $rows;
$N::flush();
$GLOBALS['term_asks'] = 0;
foreach ( [ 101, 102, 103, 104, 107, 108 ] as $pid ) {
	$N::for_product( $pid );
	$N::for_product( $pid );
}
check( 'with a table: the categories are read once per request, however many fish', 1 === $GLOBALS['term_asks'], (string) $GLOBALS['term_asks'] );

// ── The line under the two care boxes on the product editor ─────────────
echo "the product editor\n";
$TODAY = '<p class="fh-meta-hint">Empty = the site&#039;s default text (FisHotel Theme settings).</p>';
$b = box( 101 );
$first_box = $b; // the box's styles are printed once per screen
check( 'box empty, its category has text: says which text, quotes it, links to that category\'s card in a new tab',
	'<p class="fh-meta-hint">Empty = this fish shows the Tangs text:</p><p class="fh-meta-inherit">TANGS-FOODS graze all day; dried seaweed every day.</p><p class="fh-meta-hint"><a href="https://shop.example/wp-admin/admin.php?page=fishotel-product#fh-care-cat-27" target="_blank" rel="noopener">Change it for all Tangs</a> (opens in a new tab), or type here for this fish only.</p>' === under( $b, 'fh_foods_feeding' ),
	under( $b, 'fh_foods_feeding' )
);
check( 'box filled, its category has text', '<p class="fh-meta-hint">This fish shows its own text. Clear the box to show the Tangs text instead.</p>' === under( $b, 'fh_habitat' ), under( $b, 'fh_habitat' ) );
$b = box( 102 );
check( 'text from a parent category the fish is not ticked in: the hint names the parent', 0 === strpos( under( $b, 'fh_foods_feeding' ), '<p class="fh-meta-hint">Empty = this fish shows the Tangs text:</p>' ) && false !== strpos( under( $b, 'fh_foods_feeding' ), '#fh-care-cat-27"' ) );
check( 'two unrelated categories: says which is used and why',
	false !== strpos( under( $b, 'fh_habitat' ), 'Empty = this fish shows the Nano Fish text:' )
	&& false !== strpos( under( $b, 'fh_habitat' ), 'Change it for all Nano Fish</a> (opens in a new tab), or type here for this fish only. Also in Bristletooth Tangs, which has text too. Nano Fish is used because it was made first.</p>' ),
	under( $b, 'fh_habitat' )
);
$b = box( 104 );
check( 'no category text for this fish: exactly the line it always had, twice', $TODAY === under( $b, 'fh_foods_feeding' ) && $TODAY === under( $b, 'fh_habitat' ) && 2 === substr_count( $b, 'Empty = the site&#039;s default text' ), under( $b, 'fh_foods_feeding' ) );
$b = box( 105 );
check( 'not a fish (in Tangs only): exactly the line it always had', $TODAY === under( $b, 'fh_foods_feeding' ) && $TODAY === under( $b, 'fh_habitat' ) );
$b = box( 106 );
check( 'a medication: exactly the line it always had', $TODAY === under( $b, 'fh_foods_feeding' ) && $TODAY === under( $b, 'fh_habitat' ) );
$b = box( 107 );
check( 'a typed description line: the hint does not promise the category text',
	'<p class="fh-meta-hint">Empty = the site&#039;s default text (FisHotel Theme settings). The Tangs text is not added, because this fish&#039;s description already has a Foods &amp; Feeding line. Delete that line from the description to show the Tangs text.</p>' === under( $b, 'fh_foods_feeding' ),
	under( $b, 'fh_foods_feeding' )
);
$GLOBALS['meta'][107] = [ '_fh_foods_feeding' => 'MINE' ];
check( 'typed line and a filled box: the line it always had (clearing the box would not show the category text)', $TODAY === under( box( 107 ), 'fh_foods_feeding' ) );
$GLOBALS['meta'][107] = [];
$GLOBALS['can'] = false;
$b = box( 101 );
check( 'someone who cannot open the settings screen gets the words without a dead link', false === strpos( $b, '<a href' ) && false !== strpos( under( $b, 'fh_foods_feeding' ), 'Change it for all Tangs in FisHotel Theme &rsaquo; Product Page, or type here for this fish only.' ), under( $b, 'fh_foods_feeding' ) );
$GLOBALS['can'] = true;
$long = $rows;
$long[27]['foods'] = 'Tangs graze all day. Clip a sheet of dried seaweed in the tank every day, and feed a herbivore pellet or a frozen food with algae in it once or twice a day. A tang that is not grazing within a day or two of arriving needs a closer look.';
$GLOBALS['options']['fh_care_by_cat'] = $long;
$b = box( 101 );
preg_match( '~<p class="fh-meta-inherit">(.*?)</p>~s', $b, $q );
check( 'a long text is quoted up to 150 characters, cut at a word, and ends in …', isset( $q[1] ) && strlen( $q[1] ) <= 150 + strlen( ' …' ) && ' …' === substr( $q[1], -strlen( ' …' ) ) && 0 === strpos( $long[27]['foods'], substr( $q[1], 0, -strlen( ' …' ) ) ) && 'once or twice …' === substr( $q[1], -strlen( 'once or twice …' ) ), $q[1] ?? 'none' );
check( 'clip() leaves a short text alone and never cuts inside a word', 'Short text.' === $N::clip( 'Short text.' ) && 'one two …' === $N::clip( 'one two three', 9 ) && 'one …' === $N::clip( 'one two three', 6 ) && 'abcdef …' === $N::clip( 'abcdefghij', 6 ) );
$GLOBALS['options']['fh_care_by_cat'] = $rows;
unset( $GLOBALS['options']['fh_care_by_cat'] );
$b = box( 101 );
check( 'with no table stored every fish keeps the line it always had', $TODAY === under( $b, 'fh_foods_feeding' ) && $TODAY === under( $b, 'fh_habitat' ) );
$GLOBALS['options']['fh_care_by_cat'] = $rows;
$b = box( 0 );
check( 'a product that is not saved yet: the line it always had', $TODAY === under( $b, 'fh_foods_feeding' ) );
$b = box( 102 );
check( 'the hint names no category the shopper is not told about, no id, no count', ! preg_match( '/\d+ fish|category id/i', $b ) );
check( 'the editor box stacks to one column on a phone, so a quoted text can be read', (bool) preg_match( '/@media \(max-width: 782px\) \{\s*\.fh-meta-grid \{ grid-template-columns: 1fr; \}/', $first_box ) && false !== strpos( $first_box, '.fh-meta-inherit {' ) );

// ── The product page and the files ──────────────────────────────────────
echo "the product page\n";
$pdp   = file_get_contents( $root . '/woocommerce/single-product.php' );
$fence = strpos( $pdp, "if ( \$is_fish && class_exists( 'FisHotel_Admin_Settings' ) ) {" );
$cat   = strpos( $pdp, 'FisHotel_Care_Notes::category_text( $product_id )' );
check( 'the category text is read for a fish only, after the fish\'s own text and before the site default',
	false !== $fence && false !== $cat && 1 === substr_count( $pdp, 'FisHotel_Care_Notes::category_text(' )
	&& $cat > $fence && $cat > strpos( $pdp, "get_post_meta( \$product_id, '_fh_habitat', true )" )
	&& $cat < strpos( $pdp, "'fh_default_foods'" ) && $cat < strpos( $pdp, 'FisHotel_Product_Layout::care_notes(' )
);
check( 'care notes still come from care_notes() alone, which gives none on a medication page', 1 === substr_count( $pdp, 'FisHotel_Product_Layout::care_notes(' ) && false !== strpos( $pdp, "\$habitat ? \$habitat : '', \$is_med_or_aff )" ) );
check( 'the page says nowhere which category a text came from', ! preg_match( '/\$pdp_cat_care\[[^\]]+\]\[|\[\'name\'\]|from the .* category/', substr( $pdp, $fence, 900 ) ) );
$src = file_get_contents( $root . '/inc/care-notes.php' );
check( 'the only thing written is the one option; no product or category is changed', ! preg_match( '/\b(update_post_meta|add_post_meta|delete_post_meta|wp_update_post|wp_update_term|wp_insert_term|update_term_meta|wp_set_object_terms|delete_option|\$wpdb)\b/', $src ) && ! preg_match( '/\bupdate_option\s*\(/', $src ) );
check( 'no staff notes, cost, supplier or Clean Room data is read', ! preg_match( '/_fh_notes|cleanroom|supplier|_cost|register_rest_route/i', $src ) );
check( 'loaded by functions.php (a live line, not a comment)', in_array( "'/inc/care-notes.php'", array_column( array_filter( token_get_all( (string) file_get_contents( $root . '/functions.php' ) ), 'is_array' ), 1 ), true ) );
check( 'the cache is cleared from the option\'s own hooks (they fire only when the stored table changed)', isset( $GLOBALS['hooks']['update_option_fh_care_by_cat'], $GLOBALS['hooks']['add_option_fh_care_by_cat'] ) );

// ── After review (v1.31.0) ──────────────────────────────────────────────
echo "after review\n";

// A category look-up that fails while the screen is saved (WooCommerce off,
// a database hiccup) must not wipe the table: nothing typed is lost.
check( 'no category is known: the stored table is kept as it is, whatever was posted',
	$rows === $N::clean_table( null, $rows, [] ) && $rows === $N::clean_table( $empty_table, $rows, [] ) && $rows === $N::clean_table( [ 27 => [ 'foods' => 'NEW', 'habitat' => '' ] ], $rows, [] ) );
$GLOBALS['options']['fh_care_by_cat'] = $rows;
$GLOBALS['terms_fail'] = true;
$N::flush();
$GLOBALS['fired'] = [];
save_product_page( $form + [ 'fh_qt_line_1' => 'a trust line changed' ] );
check( 'the category list cannot be read during a save that does not carry the table: every row is kept', $rows === $GLOBALS['options']['fh_care_by_cat'], j( $GLOBALS['options']['fh_care_by_cat'] ) );
save_product_page( $form + [ 'fh_care_by_cat' => $typed ] );
check( 'nor during a save that carries the table', $rows === $GLOBALS['options']['fh_care_by_cat'] );
save_product_page( $form + [ 'fh_care_by_cat' => $empty_table ] );
check( 'nor when the posted boxes are all empty', $rows === $GLOBALS['options']['fh_care_by_cat'] );
check( 'and no cache is cleared, because nothing changed', ! in_array( 'breeze_clear_all_cache', $GLOBALS['fired'], true ) );
check( 'while the look-up fails, fish pages fall back as if no category had text', 'site' === $N::for_product( 101 )['foods']['source'] );
$GLOBALS['terms_fail'] = false;
check( 'a failed look-up is not remembered for the rest of the request', isset( $N::tree()[27] ) );
$N::flush();
check( 'once the categories can be read again, the text is back', 'category' === $N::for_product( 101 )['foods']['source'] );
$GLOBALS['terms_fail'] = true;
$N::flush();
$failed_screen = render( [ $N, 'render_table' ], 'fh_care_by_cat' );
$GLOBALS['terms_fail'] = false;
$N::flush();
check( 'the screen does not offer empty boxes while the categories cannot be read', false === strpos( $failed_screen, '<textarea' ) );

// A sub-category always sits under its parent on the settings screen,
// whatever its name starts with.
$tree2 = $tree;
$tree2[31] = [ 'name' => '2 Inch And Under', 'parent' => 27, 'slug' => 'tangs-2-inch' ];
$tree2[32] = [ 'name' => '#1 Picks', 'parent' => 27, 'slug' => 'tangs-picks' ];
$tree2[33] = [ 'name' => 'Tangs Rare', 'parent' => 10, 'slug' => 'tangs-rare' ];
$names2 = array_map( function ( $c ) { return ( $c['path'] ? implode( ' › ', $c['path'] ) . ' › ' : '' ) . $c['name']; }, $N::listed( $tree2, [], [], $ROOT, $excluded ) );
check( 'a sub-category whose name starts with a digit or a sign is listed under its parent, not above it',
	[ 'Angelfish', 'Gobies', 'Nano Fish', 'Tangs', 'Tangs › #1 Picks', 'Tangs › 2 Inch And Under', 'Tangs › Bristletooth Tangs', 'Tangs Rare', 'Wrasses' ] === $names2, j( $names2 ) );

// Two categories with the same name: the hint names the parent too, as the
// settings screen does.
$tree3 = $tree;
$tree3[34] = [ 'name' => 'Dwarf', 'parent' => 21, 'slug' => 'dwarf-angelfish' ];
$tree3[35] = [ 'name' => 'Dwarf', 'parent' => 29, 'slug' => 'dwarf-wrasses' ];
$rows3 = [ 34 => [ 'foods' => 'DWARF-ANGEL-FOODS', 'habitat' => '' ], 35 => [ 'foods' => 'DWARF-WRASSE-FOODS', 'habitat' => '' ] ];
$p = $N::pick( 'foods', '', [ 10, 34, 35 ], $tree3, $rows3, '', $ROOT );
check( 'two "Dwarf" categories: the one used and the other are named with their parent', 34 === $p['id'] && 'Angelfish › Dwarf' === $p['name'] && [ 'Wrasses › Dwarf' ] === $p['also'], j( $p ) );
check( 'a name used once stays as it is', 'Tangs' === $N::pick( 'foods', '', [ 10, 27 ], $tree3, $rows, '', $ROOT )['name'] && 'Bristletooth Tangs' === $N::pick( 'habitat', '', [ 10, 28 ], $tree3, $rows, '', $ROOT )['name'] );
check( 'and a text held back by a typed line names it the same way', 'Angelfish › Dwarf' === $N::pick( 'foods', '', [ 10, 34 ], $tree3, $rows3, '', $ROOT, true )['held'] );

// The fish's own box: the hint and the page use one rule. A box that holds
// only spaces, or only "0", is printed by no page, so the category text is
// shown in its place, and the hint says so.
check( 'own text that is only "0" or only spaces does not count: the category text is used', 'category' === $N::pick( 'foods', '0', [ 10, 27 ], $tree, $rows, $SITE, $ROOT )['source'] && 'category' === $N::pick( 'foods', "  \n ", [ 10, 27 ], $tree, $rows, $SITE, $ROOT )['source'] );
check( 'own text "0 fish" or " 0" is text', 'own' === $N::pick( 'foods', '0 fish', [ 10, 27 ], $tree, $rows, $SITE, $ROOT )['source'] && 'own' === $N::pick( 'foods', ' 0', [ 10, 27 ], $tree, $rows, $SITE, $ROOT )['source'] );

// The product page, run for real: the template's care block, with this
// file's small WordPress.
$pdp_src = file_get_contents( $root . '/woocommerce/single-product.php' );
$cb_from = strpos( $pdp_src, "    \$foods_feeding = get_post_meta( \$product_id, '_fh_foods_feeding', true );" );
$cb_to   = strpos( $pdp_src, '    // Never on a medication page', (int) $cb_from );
$GLOBALS['care_block'] = ( false !== $cb_from && false !== $cb_to ) ? substr( $pdp_src, $cb_from, $cb_to - $cb_from ) : '';
check( 'the template\'s care block is found', '' !== $GLOBALS['care_block'] );
function page_care( $product_id ) {
	FisHotel_Care_Notes::flush();
	$is_fish = fishotel_is_quarantined_fish( $product_id );
	$foods_feeding = null;
	$habitat       = null;
	eval( $GLOBALS['care_block'] ); // phpcs:ignore Squiz.PHP.Eval -- the template's own lines, in a test.
	return [ 'foods' => $foods_feeding, 'habitat' => $habitat ];
}
function hint_kind( $pid, $note ) { FisHotel_Care_Notes::flush(); return FisHotel_Care_Notes::hint_for( $pid, $note )['kind']; }
$GLOBALS['options']['fh_care_by_cat']     = $rows;
$GLOBALS['options']['fh_default_foods']   = $SITE;
$GLOBALS['options']['fh_default_habitat'] = '';
$GLOBALS['meta'][101] = [ '_fh_habitat' => 'OWN-HABITAT my words' ];
$pg = page_care( 101 );
check( 'page: an empty own box shows the category text', $rows[27]['foods'] === $pg['foods'], j( $pg ) );
check( 'page: the fish\'s own text beats its category', 'OWN-HABITAT my words' === $pg['habitat'], j( $pg ) );
$GLOBALS['meta'][101]['_fh_foods_feeding'] = 'OWN-FOODS mine';
check( 'page: own text beats the category for the other note too', 'OWN-FOODS mine' === page_care( 101 )['foods'] );
foreach ( [ '0' => 'only "0"', "  \n " => 'only spaces' ] as $odd => $label ) {
	$GLOBALS['meta'][101] = [ '_fh_foods_feeding' => $odd, '_fh_habitat' => $odd ];
	$pg = page_care( 101 );
	check( "page and hint agree on own boxes that hold $label: the category text, and the hint says so",
		$rows[27]['foods'] === $pg['foods'] && $rows[27]['habitat'] === $pg['habitat'] && 'category' === hint_kind( 101, 'foods' ) && 'category' === hint_kind( 101, 'habitat' ),
		j( [ $pg, hint_kind( 101, 'foods' ), hint_kind( 101, 'habitat' ) ] ) );
}
$GLOBALS['meta'][101] = [ '_fh_habitat' => 'OWN-HABITAT my words' ];
$pg = page_care( 104 );
check( 'page: a fish whose category has no text gets the site default, or nothing', $SITE === $pg['foods'] && '' === $pg['habitat'], j( $pg ) );
$GLOBALS['meta'][104] = [ '_fh_foods_feeding' => '0', '_fh_habitat' => '   ' ];
$pg = page_care( 104 );
check( 'page: with no category text, "0" and spaces are what 1.30.0 made of them (the default, and the spaces left alone)', $SITE === $pg['foods'] && '   ' === $pg['habitat'] && 'default' === hint_kind( 104, 'foods' ), j( $pg ) );
$GLOBALS['meta'][104] = [];
$pg = page_care( 107 );
check( 'page: a typed description line holds the category text back; the site default stays', $SITE === $pg['foods'] && $rows[27]['habitat'] === $pg['habitat'], j( $pg ) );
$pg = page_care( 105 );
check( 'page: not a fish gets neither category nor default text', '' === $pg['foods'] && '' === $pg['habitat'], j( $pg ) );
$pg = page_care( 106 );
check( 'page: a medication gets neither', '' === $pg['foods'] && '' === $pg['habitat'], j( $pg ) );
unset( $GLOBALS['options']['fh_care_by_cat'] );
$pg = page_care( 101 );
check( 'page: with no table stored, the 1.30.0 ladder (own, else the site default)', $SITE === $pg['foods'] && 'OWN-HABITAT my words' === $pg['habitat'], j( $pg ) );
$GLOBALS['options']['fh_care_by_cat'] = $rows;

// Escaping: a category name or a stored text never becomes markup.
$GLOBALS['terms'][27] = [ 'Tangs <i>&</i> "Co"', 10, 'tangs' ];
$GLOBALS['options']['fh_care_by_cat'] = $rows;
$GLOBALS['options']['fh_care_by_cat'][27]['foods'] = 'A <b>bold</b> & "quoted" </textarea><script>x()</script>';
$N::flush();
$esc_screen = render( [ $N, 'render_table' ], 'fh_care_by_cat' );
$esc_box    = box( 102 );
check( 'settings screen: a category name is escaped in the heading and the label', false === strpos( $esc_screen, '<i>' ) && false !== strpos( $esc_screen, 'Tangs &lt;i&gt;&amp;&lt;/i&gt; &quot;Co&quot; <span class="fh-care-cat__count">' ) && false !== strpos( $esc_screen, '<span class="screen-reader-text"> for Tangs &lt;i&gt;' ) );
check( 'settings screen: a parent\'s name is escaped too', false !== strpos( $esc_screen, '<span class="fh-care-cat__parent">Tangs &lt;i&gt;&amp;&lt;/i&gt; &quot;Co&quot; &rsaquo;</span>' ) );
check( 'settings screen: a stored text cannot close its box', 16 === substr_count( $esc_screen, '</textarea>' ) && false === strpos( $esc_screen, '<script>x()' ) && false === strpos( $esc_screen, '<b>bold' ) );
check( 'edit screen: the category name and the quote are escaped', false === strpos( $esc_box, '<i>' ) && false === strpos( $esc_box, '<b>bold' ) && false === strpos( $esc_box, '<script>x()' ) && false !== strpos( $esc_box, 'Empty = this fish shows the Tangs &lt;i&gt;&amp;&lt;/i&gt; &quot;Co&quot; text:' ) );
$GLOBALS['terms'][27] = [ 'Tangs', 10, 'tangs' ];

// A "<" typed in a box: the box shows "<" again after the save, not "&lt;".
$GLOBALS['options']['fh_care_by_cat'] = $rows;
$GLOBALS['options']['fh_care_by_cat'][27]['foods'] = 'keep nitrate &lt; 10 ppm; &quot;weekly&quot;';
$N::flush();
$lt_screen = render( [ $N, 'render_table' ], 'fh_care_by_cat' );
check( 'a saved "<" shows as "<" in its box (not as &lt;)', false !== strpos( $lt_screen, '>keep nitrate &lt; 10 ppm; &quot;weekly&quot;</textarea>' ) && false === strpos( $lt_screen, '&amp;lt;' ) );
$GLOBALS['options']['fh_care_by_cat'] = $rows;
$N::flush();

// Typing in the table is not lost by clicking away, and the Save button
// under the list brings the owner back to the list.
$screen = render( [ $N, 'render_table' ], 'fh_care_by_cat' );
check( 'the list has an address of its own', 1 === substr_count( $screen, 'id="fh-care-cats"' ) );
preg_match( '~<script>(.*?)</script>~s', $screen, $js );
$js = $js[1] ?? '';
check( 'leaving the screen with unsaved typing in the list asks first (the browser\'s own question)', false !== strpos( $js, "addEventListener( 'input'" ) && false !== strpos( $js, "'beforeunload'" ) && false !== strpos( $js, 'preventDefault()' ) );
check( 'saving does not ask', false !== strpos( $js, "addEventListener( 'submit'" ) && (bool) preg_match( "/'submit', function \(\) \{\s*changed = false;/", $js ) );
check( 'the Save button under the list returns to the list', false !== strpos( $js, '_wp_http_referer' ) && false !== strpos( $js, "'#fh-care-cats'" ) && false !== strpos( $js, '.fh-care-cats__save input' ) );
check( 'the script is plain and small: no library, no request, nothing sent anywhere', ! preg_match( '/jQuery|\$\(|fetch\(|XMLHttpRequest|ajax|src=/i', $js ) && strlen( $js ) < 1400, (string) strlen( $js ) );
check( 'no script when there is no list', false === strpos( $none, '<script' ) );

// A fish page asks for a site default only when it may print it: a fish
// with its own text for a note does not look that default up (1.30.x did
// not either).
$GLOBALS['meta'][101] = [ '_fh_habitat' => 'OWN-HABITAT my words' ];
$GLOBALS['option_asks'] = [];
page_care( 101 );
check( 'a fish with its own Habitat text does not ask for the Habitat default', ! in_array( 'fh_default_habitat', $GLOBALS['option_asks'], true ), j( $GLOBALS['option_asks'] ) );
$GLOBALS['option_asks'] = [];
unset( $GLOBALS['options']['fh_care_by_cat'] );
page_care( 101 );
check( 'nor with no table stored', ! in_array( 'fh_default_habitat', $GLOBALS['option_asks'], true ), j( $GLOBALS['option_asks'] ) );
$GLOBALS['options']['fh_care_by_cat'] = $rows;

// Max Length: the edit screen says why a size without a unit is not on the card.
$b = box( 101 );
check( 'under Max Length: a size needs a unit to show on shop cards', false !== strpos( $b, '<p class="fh-meta-hint">Type a unit, such as 8&quot; or 8 inches, for the size to show on shop cards.</p>' ) );
check( 'the care hints are still exactly two of today\'s line on a fish with no category text', 2 === substr_count( box( 104 ), 'Empty = the site&#039;s default text' ) );

echo "\n" . ( $failures ? "$failures FAILED" : 'all passed' ) . "\n";
exit( $failures ? 1 : 0 );
