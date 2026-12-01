<?php
/**
 * A line a USPS letter covers (theme v1.32.1, ShipTracker v1.10.0) on the
 * Shipments meta box. Renders the real class and template against stand-ins
 * for WordPress, WooCommerce and ShipTracker. No WordPress, no database.
 *
 *   php tests/shipments-letter-covered-test.php
 *
 * ShipTracker 1.10.0 writes a letter's shipment row with the order's sticker
 * lines as its line_item_ids, and counts them as covered — exactly as it
 * counts the lines of a box (FST_Order::is_order_fully_shipped()). The box
 * agrees with it:
 *   - a sticker-only order with a letter: the sticker line reads
 *     "— letter label printed, not mailed yet" (or "— mailed by letter"),
 *     cannot be ticked, there is no Add Shipment button, no "Select all
 *     unshipped items", no "No shipments yet." and no "How it went out";
 *   - a supplier medication + sticker order with a letter: the medication
 *     line is the only one that can be ticked; once it is in a box nothing
 *     is left and the box says so;
 *   - a letter covers only the lines of its own order that it lists; a line
 *     a box holds too stays "[shipped]";
 *   - a voided letter (ShipTracker has no current letter for the row)
 *     covers nothing again; after a Resend the line reads what the letter
 *     in use says, not what the replaced one says;
 *   - a combined order: a source order's letter covers that source's
 *     sticker line, never a line of another source; a letter made on the
 *     combined order itself is listed and covers nothing;
 *   - a sticker that waits for its letter (ShipTracker's
 *     FST_Letters::lines_waiting_for_a_letter()) says so, can still be
 *     ticked by hand and is left out of "Select all unshipped items";
 *   - once nothing can be ticked and a line went by letter, the tracking
 *     number fields are gone, and while a letter is not mailed the box
 *     says what is still to do;
 *   - letters stay out of box cards and of the costs line;
 *   - with ShipTracker 1.9.18 (no letter rows, no FST_Letters), with letter
 *     rows left behind but no FST_Letters, and with ShipTracker switched
 *     off, nothing of this shows;
 *   - the checkout's "has this order's box left?" (reorder-helpers.php)
 *     gives ShipTracker's answer for the same rows.
 *
 * Each rendering runs in a child process:
 *
 *   php tests/shipments-letter-covered-test.php --scene=med-sticker --letters=yes
 *
 * prints that scene's HTML (scenes: see SCENES below; letters: yes, no —
 * a ShipTracker 1.9.18 site — rows — letter rows but no FST_Letters —
 * nowait — letters that cannot say which sticker waits — and off — no
 * ShipTracker at all). `--scene=answers` prints what the class
 * and the checkout helper answer, as JSON. `--theme=DIR` renders another
 * copy of the theme (with no scene: runs every check against it — the
 * theme at v1.32.0 fails them).
 *
 * All orders, customers, products and numbers here are invented.
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

$opts = [ 'scene' => '', 'letters' => 'yes', 'theme' => dirname( __DIR__ ) ];
foreach ( array_slice( $argv, 1 ) as $arg ) {
	if ( preg_match( '/^--(scene|letters|theme)=(.+)$/', $arg, $m ) ) {
		$opts[ $m[1] ] = $m[2];
	}
}

const NOTE_PRINTED = '— letter label printed, not mailed yet';
const NOTE_MAILED  = '— mailed by letter';
const ONLY_LETTER  = 'No box has gone out yet — only the letter listed below.';
const ALL_LETTER   = 'Nothing to ship in a box: every item on this order goes by letter.';
const ALL_MIXED    = 'Nothing left to ship: every item on this order is in a shipment or goes by letter.';
const ALL_BOXES    = 'All items on this order are covered by shipments.';
const ONLY_LETTERS = 'No box has gone out yet — only the letters listed below.';
const ALL_REFUND   = 'Nothing left to ship: every item on this order goes by letter or was refunded.';
const NOTE_WAITING = '— goes by letter (label not printed yet)';
const TODO_MAIL    = 'The letter is not mailed yet';

// ── The parent: render every case in a child and look at the HTML ───────
if ( '' === $opts['scene'] ) {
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
	if ( ! function_exists( 'exec' ) ) {
		echo "skip (exec() is unavailable)\n";
		exit( 0 );
	}
	/** What one child printed. */
	function child( $scene, $letters ) {
		$output = [];
		$code   = 1;
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --scene=' . escapeshellarg( $scene ) . ' --letters=' . escapeshellarg( $letters ) . ' --theme=' . escapeshellarg( $GLOBALS['opts']['theme'] ) . ' 2>&1', $output, $code );
		return [ implode( "\n", $output ), $code ];
	}
	/** The HTML of one scene. */
	function render( $scene, $letters = 'yes' ) {
		list( $html, $code ) = child( $scene, $letters );
		check( "$scene / letters $letters renders", 0 === $code && false !== strpos( $html, 'class="fishotel-shipments-metabox"' ) && false === strpos( $html, 'Warning' ) && false === strpos( $html, 'Notice' ) && false === strpos( $html, 'Fatal' ) && false === strpos( $html, 'Deprecated' ), substr( $html, 0, 300 ) );
		return $html;
	}
	/** Order line checkbox → disabled? item id => bool. */
	function line_disabled( $html ) {
		preg_match_all( '/<input type="checkbox"[^>]*class="fhsm-line-item-check"[^>]*>/s', $html, $m );
		$out = [];
		foreach ( $m[0] as $tag ) {
			if ( preg_match( '/value="(\d+)"/', $tag, $v ) ) {
				$out[ (int) $v[1] ] = false !== strpos( $tag, 'disabled' );
			}
		}
		ksort( $out );
		return $out;
	}
	/** What stands after each order line ("[shipped]", "— mailed by letter", ''): item id => text. */
	function line_notes( $html ) {
		preg_match_all( '/<li class="[^"]*">\s*<label>(.*?)<\/label>\s*<\/li>/s', $html, $m );
		$out = [];
		foreach ( $m[1] as $label ) {
			if ( ! preg_match( '/value="(\d+)"/', $label, $v ) ) {
				continue;
			}
			$id         = (int) $v[1];
			$out[ $id ] = preg_match( '/<em class="fhsm-covered-note[^"]*">(.*?)<\/em>/s', $label, $n ) ? trim( html_entity_decode( strip_tags( $n[1] ), ENT_QUOTES, 'UTF-8' ) ) : '';
		}
		ksort( $out );
		return $out;
	}
	/** The letter lines under the boxes, as printed. */
	function letter_lines( $html ) {
		preg_match_all( '/<p class="description fhsm-letter">(.*?)<\/p>/s', $html, $m );
		return array_map( static function ( $line ) {
			return trim( preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( $line ), ENT_QUOTES, 'UTF-8' ) ) );
		}, $m[1] );
	}
	/** data-shipment-id of every box card. */
	function card_ids( $html ) {
		preg_match_all( '/<div class="fhsm-shipment" data-shipment-id="(\d+)"/', $html, $m );
		return array_map( 'intval', $m[1] );
	}
	function has( $html, $text ) {
		return false !== strpos( html_entity_decode( $html, ENT_QUOTES, 'UTF-8' ), $text );
	}
	function has_add_button( $html ) {
		return false !== strpos( $html, 'id="fhsm-save-shipment"' );
	}
	function has_select_all( $html ) {
		return false !== strpos( $html, 'id="fhsm-select-all-uncovered"' );
	}
	/** The tracking number and carrier fields of the Add Shipment form. */
	function has_add_fields( $html ) {
		return false !== strpos( $html, 'id="fhsm-new-tracking"' ) && false !== strpos( $html, 'id="fhsm-new-carrier"' );
	}
	/** Class names of each order line: item id => [ classes ]. */
	function line_classes( $html ) {
		preg_match_all( '/<li class="([^"]*)">\s*<label>(.*?)<\/label>\s*<\/li>/s', $html, $m, PREG_SET_ORDER );
		$out = [];
		foreach ( $m as $li ) {
			if ( preg_match( '/value="(\d+)"/', $li[2], $v ) ) {
				$out[ (int) $v[1] ] = array_values( array_filter( explode( ' ', $li[1] ) ) );
			}
		}
		ksort( $out );
		return $out;
	}
	function has_ship_mode( $html ) {
		return false !== strpos( $html, '<div class="fhsm-ship-mode"' );
	}
	/** The costs line as plain text. */
	function costs( $html ) {
		$start = strpos( $html, '<p class="fhsm-cost-totals' );
		if ( false === $start ) {
			return '';
		}
		return trim( preg_replace( '/\s+/', ' ', strip_tags( substr( $html, $start, strpos( $html, '</p>', $start ) - $start ) ) ) );
	}
	/** The page without its whitespace-only lines. */
	function no_blank_lines( $html ) {
		return implode( "\n", array_filter( explode( "\n", $html ), static function ( $line ) {
			return '' !== trim( $line );
		} ) );
	}

	echo "a sticker-only order, letter label printed\n";
	$html = render( 'sticker-only' );
	check( 'the sticker line cannot be ticked', [ 9001 => true ] === line_disabled( $html ), json_encode( line_disabled( $html ) ) );
	check( 'it reads "— letter label printed, not mailed yet"', [ 9001 => NOTE_PRINTED ] === line_notes( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );
	check( 'no "No shipments yet."', ! has( $html, 'No shipments yet' ) );
	check( 'no Add Shipment button and no "Select all unshipped items"', ! has_add_button( $html ) && ! has_select_all( $html ) );
	check( 'it says every item goes by letter', has( $html, ALL_LETTER ) && ! has( $html, ALL_BOXES ) );
	check( '"How it went out" is not asked: nothing is left to go out', ! has_ship_mode( $html ) );
	check( 'the letter still has its own line, and is no box card', [ 'Sticker letter · label printed, not mailed yet — managed in USPS Letter Tracking' ] === letter_lines( $html ) && [] === card_ids( $html ), json_encode( letter_lines( $html ), JSON_UNESCAPED_UNICODE ) );
	check( 'nothing says "No box has gone out yet": the letter is all there is', ! has( $html, 'No box has gone out yet' ) );
	check( 'no tracking number field and no "Add Shipment" heading: there is nothing to type', ! has_add_fields( $html ) && ! has( $html, '<h3>Add Shipment</h3>' ) && has( $html, 'Items on this order:' ) );
	check( 'the box says what is still to do: mail the letter, click Mark mailed', has( $html, TODO_MAIL ) && has( $html, 'Mark mailed' ) );
	check( 'a printed letter line is not struck through: no "mailed" class', [ 9001 => [ 'fhsm-line-item-covered', 'fhsm-line-item-letter' ] ] === line_classes( $html ), json_encode( line_classes( $html ) ) );

	echo "a sticker-only order, letter marked mailed\n";
	$html = render( 'sticker-mailed' );
	check( 'the sticker line reads "— mailed by letter" and cannot be ticked', [ 9011 => NOTE_MAILED ] === line_notes( $html ) && [ 9011 => true ] === line_disabled( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );
	check( 'no "No shipments yet.", no Add Shipment button', ! has( $html, 'No shipments yet' ) && ! has_add_button( $html ) );
	check( 'mailed: nothing is left to do, and the line carries the "mailed" class (struck through like a shipped one)', ! has( $html, TODO_MAIL ) && [ 9011 => [ 'fhsm-line-item-covered', 'fhsm-line-item-letter', 'fhsm-line-item-letter-mailed' ] ] === line_classes( $html ), json_encode( line_classes( $html ) ) );

	echo "a sticker-only order with a stored Local pickup mark and a letter\n";
	$html = render( 'sticker-pickup' );
	check( 'the mark is still shown, so it can be taken off', has_ship_mode( $html ) && [ 9091 => true ] === line_disabled( $html ) );

	echo "a letter with scans but never marked mailed\n";
	$html = render( 'sticker-scanned' );
	check( 'USPS has it, so it reads "— mailed by letter"', [ 9016 => NOTE_MAILED ] === line_notes( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );

	echo "supplier medication + sticker, letter label printed, no box yet\n";
	$html = render( 'med-sticker' );
	check( 'only the medication can be ticked', [ 9021 => false, 9022 => true ] === line_disabled( $html ), json_encode( line_disabled( $html ) ) );
	check( 'the sticker reads "— letter label printed, not mailed yet", the medication nothing', [ 9021 => '', 9022 => NOTE_PRINTED ] === line_notes( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );
	check( 'Add Shipment and "Select all unshipped items" are there for the medication', has_add_button( $html ) && has_select_all( $html ) );
	check( 'no "No shipments yet.": it says only the letter has gone', ! has( $html, 'No shipments yet' ) && has( $html, ONLY_LETTER ) );
	check( '"How it went out" is still asked for the medication', has_ship_mode( $html ) );
	check( 'the tracking number fields are there, and nothing about mailing yet (the form is still open)', has_add_fields( $html ) && has( $html, '<h3>Add Shipment</h3>' ) && ! has( $html, TODO_MAIL ) );
	check( 'no box card, and the costs line counts no box', [] === card_ids( $html ) && ! has( $html, 'no cost yet' ), costs( $html ) );

	echo "supplier medication in a box + sticker by letter\n";
	$html    = render( 'med-shipped' );
	$without = render( 'med-shipped', 'no' );
	check( 'neither line can be ticked', [ 9031 => true, 9032 => true ] === line_disabled( $html ), json_encode( line_disabled( $html ) ) );
	check( 'the medication is "[shipped]", the sticker "— mailed by letter"', [ 9031 => '[shipped]', 9032 => NOTE_MAILED ] === line_notes( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );
	check( 'no Add Shipment button: it says every item is in a shipment or goes by letter', ! has_add_button( $html ) && ! has_select_all( $html ) && has( $html, ALL_MIXED ) );
	check( 'the box is the only card', [ 71 ] === card_ids( $html ) );
	check( 'the costs line is the one without the letter (one box, $9.40)', '' !== costs( $html ) && costs( $html ) === costs( $without ) && has( costs( $html ), '$9.40' ), costs( $html ) . ' / ' . costs( $without ) );
	check( 'without the letter the sticker is open again', [ 9031 => true, 9032 => false ] === line_disabled( $without ) && has_add_button( $without ) );
	check( 'nothing can be ticked and a line went by letter: no tracking number fields; the letter is mailed, so nothing is left to do', ! has_add_fields( $html ) && ! has( $html, TODO_MAIL ) );
	$html = render( 'med-shipped-printed' );
	check( 'the same with the letter not mailed yet: "nothing left to ship" AND what is still to do', has( $html, ALL_MIXED ) && has( $html, TODO_MAIL ) && [ 9093 => '[shipped]', 9094 => NOTE_PRINTED ] === line_notes( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );

	echo "a line a box AND a letter list\n";
	$html = render( 'both' );
	check( 'it is "[shipped]" — in the box', [ 9036 => '[shipped]', 9037 => '[shipped]' ] === line_notes( $html ) && has( $html, ALL_BOXES ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );
	check( 'no line reads "by letter", so the form is the one of v1.32.0: fields shown, no letter class', has_add_fields( $html ) && has( $html, '<h3>Add Shipment</h3>' ) && ! has( $html, TODO_MAIL ) && [ 9036 => [ 'fhsm-line-item-covered' ], 9037 => [ 'fhsm-line-item-covered' ] ] === line_classes( $html ), json_encode( line_classes( $html ) ) );

	echo "a refunded sticker with a letter\n";
	$html = render( 'refunded' );
	check( 'the note says so', [ 9038 => '', 9039 => NOTE_MAILED . ' (refunded)' ] === line_notes( $html ) && [ 9038 => false, 9039 => true ] === line_disabled( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );

	echo "the medication refunded in full + a sticker letter\n";
	$html = render( 'med-refunded' );
	check( 'neither line can be ticked; the medication reads "[refunded]"', [ 9095 => true, 9096 => true ] === line_disabled( $html ) && [ 9095 => '[refunded]', 9096 => NOTE_PRINTED ] === line_notes( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );
	check( 'it does NOT say every item goes by letter — one was refunded', ! has( $html, ALL_LETTER ) && has( $html, ALL_REFUND ) );
	check( 'nothing is left to go out: no Add Shipment button, no "How it went out", no "No box has gone out yet"', ! has_add_button( $html ) && ! has_ship_mode( $html ) && ! has( $html, 'No box has gone out yet' ) && ! has( $html, 'No shipments yet' ) );

	echo "a voided letter (ShipTracker has no current letter for the row)\n";
	$html = render( 'voided' );
	check( 'the sticker line is open again, with no note', [ 9041 => false, 9042 => false ] === line_disabled( $html ) && [ 9041 => '', 9042 => '' ] === line_notes( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );
	check( 'Add Shipment is there', has_add_button( $html ) && has_select_all( $html ) );
	$html = render( 'voided-record' );
	check( 'a letter record that says "voided" covers nothing either', [ 9097 => false ] === line_disabled( $html ) && [ 9097 => '' ] === line_notes( $html ) && has( $html, 'No shipments yet.' ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );

	echo "a resent letter (the first one was mailed; its replacement is not yet)\n";
	$html = render( 'resent' );
	check( 'both letters cover the sticker; it reads what the letter in use says: not mailed yet', [ 9046 => '', 9047 => NOTE_PRINTED ] === line_notes( $html ) && [ 9046 => false, 9047 => true ] === line_disabled( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );
	check( 'two letters are listed, so the line says "letters"', 2 === count( letter_lines( $html ) ) && has( $html, ONLY_LETTERS ) && ! has( $html, ONLY_LETTER ) );
	$html = render( 'resent-reversed' );
	check( 'the same whichever row comes first', [ 9098 => NOTE_PRINTED ] === line_notes( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );
	$html = render( 'resent-mailed' );
	check( 'once the replacement is mailed it reads "— mailed by letter"', [ 9099 => NOTE_MAILED ] === line_notes( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );
	$html = render( 'resent-alone' );
	check( 'the replacement was removed again: the first letter, mailed, still covers the line', [ 9114 => NOTE_MAILED ] === line_notes( $html ) && [ 9114 => true ] === line_disabled( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );

	echo "a second envelope: two letters in use, one mailed, one not\n";
	$html = render( 'two-letters' );
	check( 'the line reads "not mailed yet" while one of them is still to mail', [ 9113 => NOTE_PRINTED ] === line_notes( $html ) && has( $html, TODO_MAIL ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );

	echo "a letter that lists a line of another order, and one that lists none\n";
	$html = render( 'foreign' );
	check( 'a line id that is not on the letter\'s own order is not covered', [ 9048 => false ] === line_disabled( $html ) && [ 9048 => '' ] === line_notes( $html ), json_encode( line_disabled( $html ) ) );
	$html = render( 'plain-letter' );
	check( 'a plain letter covers nothing: every line open', [ 9049 => false ] === line_disabled( $html ) && has_add_button( $html ) && has_ship_mode( $html ), json_encode( line_disabled( $html ) ) );
	check( 'but the box does not say "No shipments yet." above its line', ! has( $html, 'No shipments yet' ) && has( $html, ONLY_LETTER ) );

	echo "a combined order\n";
	$html = render( 'combined' );
	check( 'the source\'s sticker is covered by its letter; the other source\'s open line is not, though the letter lists it', [ 9051 => true, 9052 => false, 9061 => false, 9062 => true ] === line_disabled( $html ), json_encode( line_disabled( $html ) ) );
	check( 'notes: the box\'s line "[shipped]", the sticker "— mailed by letter"', [ 9051 => '[shipped]', 9052 => '', 9061 => '', 9062 => NOTE_MAILED ] === line_notes( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );
	check( 'the letter line says on which order it is managed; the box is the only card', [ 'Sticker letter · mailed — managed in USPS Letter Tracking on its own order, #7011' ] === letter_lines( $html ) && [ 81 ] === card_ids( $html ), json_encode( letter_lines( $html ), JSON_UNESCAPED_UNICODE ) );
	check( 'and that order number is a link to it', 1 === preg_match( '/<p class="description fhsm-letter">[^<]*<a href="[^"]*id=7011">#7011<\/a>/', $html ) );
	$html = render( 'combined-letter-only' );
	check( 'a combined order with only a letter: no "No shipments yet."', ! has( $html, 'No shipments yet' ) && has( $html, ONLY_LETTER ) && [ 9071 => false, 9081 => true ] === line_disabled( $html ), json_encode( line_disabled( $html ) ) );

	echo "a letter made on the combined order itself\n";
	$html = render( 'combined-own-letter' );
	check( 'it is listed, as managed on this order', [ 'Letter · label printed, not mailed yet — managed in USPS Letter Tracking' ] === letter_lines( $html ), json_encode( letter_lines( $html ), JSON_UNESCAPED_UNICODE ) );
	check( 'the box does not say "No shipments yet." above it', ! has( $html, 'No shipments yet' ) && has( $html, ONLY_LETTER ) );
	check( 'it covers nothing: every line can still be ticked', [ 9101 => false, 9102 => false, 9103 => false ] === line_disabled( $html ) && has_add_button( $html ), json_encode( line_disabled( $html ) ) );
	check( 'the source\'s sticker still waits for its own letter, and says where to print it', [ 9101 => '', 9102 => '', 9103 => '— goes by letter (print its label on order #7041)' ] === line_notes( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );

	echo "a sticker that waits for its letter (no label printed yet)\n";
	$html = render( 'waiting' );
	check( 'it says so, and can still be ticked by hand', [ 9104 => '', 9105 => NOTE_WAITING ] === line_notes( $html ) && [ 9104 => false, 9105 => false ] === line_disabled( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );
	check( 'its line carries the class "Select all unshipped items" leaves out', [ 9104 => [], 9105 => [ 'fhsm-line-item-letter-waiting' ] ] === line_classes( $html ), json_encode( line_classes( $html ) ) );
	check( '"Select all unshipped items" is there for the medication, with a line that says the sticker is left out', has_select_all( $html ) && has_add_button( $html ) && has( $html, 'A sticker that goes by letter is left out of "Select all"' ) );
	check( 'nothing else changed: "No shipments yet.", "How it went out"', has( $html, 'No shipments yet.' ) && has_ship_mode( $html ) && has_add_fields( $html ) );
	$html = render( 'waiting-only' );
	check( 'a sticker-only order before its letter: the line can be ticked by hand, but there is nothing for "Select all" to take', [ 9106 => false ] === line_disabled( $html ) && [ 9106 => NOTE_WAITING ] === line_notes( $html ) && ! has_select_all( $html ) && has_add_button( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );
	$html = render( 'waiting-boxed' );
	check( 'a waiting sticker that was ticked into a box is "[shipped]", with no letter note or class', [ 9107 => '[shipped]', 9108 => '[shipped]' ] === line_notes( $html ) && ! has( $html, 'goes by letter' ) && ! has( $html, 'fhsm-line-item-letter' ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );
	$html = render( 'waiting', 'nowait' );
	check( 'a ShipTracker whose letters cannot say what waits: no note, nothing left out, no error', [ 9104 => '', 9105 => '' ] === line_notes( $html ) && ! has( $html, 'goes by letter' ) && has_select_all( $html ), json_encode( line_notes( $html ), JSON_UNESCAPED_UNICODE ) );
	$js = (string) file_get_contents( rtrim( $opts['theme'], '/' ) . '/assets/js/admin-shipments.js' );
	check( 'admin-shipments.js: "Select all unshipped items" leaves the waiting lines out', 1 === preg_match( "/#fhsm-select-all-uncovered'[^}]*\.fhsm-line-item-check:not\(:disabled\)[^}]*\.not\( '\.fhsm-line-item-letter-waiting \.fhsm-line-item-check' \)[^}]*\.prop\( 'checked', this\.checked \)/s", $js ) );
	$css = (string) file_get_contents( rtrim( $opts['theme'], '/' ) . '/assets/css/admin-shipments.css' );
	check( 'admin-shipments.css: a letter line is not struck through until it is mailed; a refunded one keeps its strike', 1 === preg_match( '/\.fhsm-line-item-letter:not\(\.fhsm-line-item-refunded\):not\(\.fhsm-line-item-letter-mailed\) \.fhsm-line-item-label\s*\{\s*text-decoration:\s*none;\s*\}/', $css ) && 1 === preg_match( '/\.fhsm-line-item-covered \.fhsm-line-item-label,\s*\.fhsm-line-item-refunded \.fhsm-line-item-label\s*\{\s*text-decoration:\s*line-through;/', $css ) );

	echo "ShipTracker 1.9.18 (no letter rows, no FST_Letters), rows left behind, ShipTracker off\n";
	foreach ( [ 'waiting', 'waiting-only', 'combined-own-letter', 'med-refunded' ] as $scene ) {
		$none = render( $scene, 'no' );
		$rows = render( $scene, 'rows' );
		check( "$scene / 1.9.18: nothing about letters, the tracking number fields as before", ! has( $none, 'letter' ) && has_add_fields( $none ) && has( $none, '<h3>Add Shipment</h3>' ) && ! has( $none, 'fhsm-line-item-letter' ) );
		check( "$scene / rows but no FST_Letters: no line is noted, covered or left out", [] === array_filter( array_diff( line_notes( $rows ), [ '[refunded]' ] ) ) && ! has( $rows, 'goes by letter' ) && ! has( $rows, 'fhsm-line-item-letter' ) && has_add_fields( $rows ) );
	}
	check( 'combined-own-letter / rows but no FST_Letters: the combined order\'s own letter row is not read at all — the page of 1.9.18', no_blank_lines( render( 'combined-own-letter', 'rows' ) ) === no_blank_lines( render( 'combined-own-letter', 'no' ) ) );
	foreach ( [ 'sticker-only', 'sticker-mailed', 'med-sticker', 'voided', 'plain-letter', 'combined-letter-only' ] as $scene ) {
		$none = render( $scene, 'no' );
		check( "$scene / 1.9.18: every line open, no letter wording, \"No shipments yet.\" as before", ! in_array( true, line_disabled( $none ), true ) && ! has( $none, 'letter' ) && has( $none, 'No shipments yet.' ) && has_add_button( $none ) );
		$rows = render( $scene, 'rows' );
		check( "$scene / rows but no FST_Letters: every line open, \"No shipments yet.\", no note", ! in_array( true, line_disabled( $rows ), true ) && [] === array_filter( line_notes( $rows ) ) && has( $rows, 'No shipments yet.' ) && has_add_button( $rows ) && ! has( $rows, 'by letter' ) );
	}
	$none = render( 'med-shipped', 'no' );
	$rows = render( 'med-shipped', 'rows' );
	check( 'med-shipped / rows but no FST_Letters: the page of 1.9.18 plus the letter line only', no_blank_lines( preg_replace( '/<p class="description fhsm-letter">[^<]*<\/p>/', '', $rows ) ) === no_blank_lines( $none ) );
	list( $off, $code ) = child( 'med-sticker', 'off' );
	check( 'ShipTracker off: the box says so, every line open, nothing about letters', 0 === $code && has( $off, 'ShipTracker plugin is not active' ) && [ 9021 => false, 9022 => false ] === line_disabled( $off ) && ! has( $off, 'letter' ) && false === strpos( $off, 'Warning' ) && false === strpos( $off, 'Fatal' ), substr( $off, 0, 200 ) );

	echo "what the class and the checkout answer\n";
	list( $json, $code ) = child( 'answers', 'yes' );
	$a = json_decode( $json, true );
	check( 'the answers run', 0 === $code && is_array( $a ), substr( $json, 0, 400 ) );
	$a = is_array( $a ) ? $a : [];
	$covered = isset( $a['covered'] ) ? $a['covered'] : [];
	$by      = isset( $a['by_letter'] ) ? $a['by_letter'] : [];
	check( 'get_covered_item_ids(): sticker only → its line', isset( $covered['sticker-only'] ) && [ 9001 ] === $covered['sticker-only'], json_encode( $covered ) );
	check( 'get_covered_item_ids(): medication + sticker → the sticker only', isset( $covered['med-sticker'] ) && [ 9022 ] === $covered['med-sticker'] );
	check( 'get_covered_item_ids(): medication in a box + sticker → both', isset( $covered['med-shipped'] ) && [ 9031, 9032 ] === $covered['med-shipped'] );
	check( 'get_covered_item_ids(): a voided letter → nothing', isset( $covered['voided'] ) && [] === $covered['voided'] );
	check( 'get_covered_item_ids(): combined → the box\'s line and the letter\'s own sticker', isset( $covered['combined'] ) && [ 9051, 9062 ] === $covered['combined'] );
	check( 'get_letter_covered_items(): printed / mailed per line', [ 'sticker-only' => [ 9001 => 'printed' ], 'sticker-mailed' => [ 9011 => 'mailed' ], 'med-shipped' => [ 9032 => 'mailed' ], 'voided' => [], 'resent' => [ 9047 => 'printed' ], 'foreign' => [], 'combined' => [ 9062 => 'mailed' ], 'combined-own-letter' => [], 'combined-own-lines' => [], 'waiting' => [], 'resent-alone' => [ 9114 => 'mailed' ], 'two-letters' => [ 9113 => 'printed' ] ] == array_intersect_key( $by, array_flip( [ 'sticker-only', 'sticker-mailed', 'med-shipped', 'voided', 'resent', 'foreign', 'combined', 'combined-own-letter', 'combined-own-lines', 'waiting', 'resent-alone', 'two-letters' ] ) ), json_encode( $by ) );
	check( 'get_covered_item_ids(): a letter made on a combined order covers none of that order\'s own copied lines', isset( $covered['combined-own-lines'] ) && [] === $covered['combined-own-lines'], json_encode( isset( $covered['combined-own-lines'] ) ? $covered['combined-own-lines'] : null ) );
	$waiting = isset( $a['waiting'] ) ? $a['waiting'] : [];
	check( 'get_letter_waiting_ids(): the flagged order without a letter → its sticker; with a letter, or in a combined order whose source has one → none', [ 'waiting' => [ 9105 ], 'waiting-only' => [ 9106 ], 'combined-own-letter' => [ 9103 ], 'sticker-only' => [], 'med-sticker' => [], 'combined' => [], 'plain-letter' => [] ] == array_intersect_key( $waiting, array_flip( [ 'waiting', 'waiting-only', 'combined-own-letter', 'sticker-only', 'med-sticker', 'combined', 'plain-letter' ] ) ), json_encode( $waiting ) );
	$pure = isset( $a['pure'] ) ? $a['pure'] : [];
	check( 'letter_line_ids(): only a letter\'s row, only a list, each id once, no 0 / negative / nested ids', [
		'list' => [ 5, 7 ], 'array' => [ 5, 7 ], 'strings' => [ 5 ], 'twice' => [ 5 ], 'zero-negative' => [ 5 ], 'nested' => [ 5 ], 'float' => [ 5 ],
		'empty-string' => [], 'spaces' => [], 'null' => [], 'not-json' => [], 'number' => [], 'true' => [], 'object' => [], 'empty-list' => [], 'a-box' => [], 'not-a-row' => [],
	] === ( isset( $pure['ids'] ) ? $pure['ids'] : null ), json_encode( isset( $pure['ids'] ) ? $pure['ids'] : null ) );
	check( 'letter_is_mailed(): Mark mailed\'s time decides by itself; a zero or empty time does not; a status past "label created" does', [
		'time, label_created' => true, 'time, no status' => true, 'zero time' => false, 'empty time' => false, 'null time' => false,
		'no time, in_transit' => true, 'no time, unknown' => false, 'no time, empty status' => false, 'no time, label_created' => false,
	] === ( isset( $pure['mailed'] ) ? $pure['mailed'] : null ), json_encode( isset( $pure['mailed'] ) ? $pure['mailed'] : null ) );
	check( 'empty_line(): no letter, one letter, several', [ 'No shipments yet.', ONLY_LETTER, ONLY_LETTERS, ONLY_LETTER ] === ( isset( $pure['empty'] ) ? $pure['empty'] : null ), json_encode( isset( $pure['empty'] ) ? $pure['empty'] : null, JSON_UNESCAPED_UNICODE ) );
	check( 'all_done_line(): boxes only is the old sentence; a letter, a box and a refund are each named only when there', [
		ALL_BOXES, ALL_BOXES, ALL_LETTER, ALL_MIXED, ALL_REFUND, 'Nothing left to ship: every item on this order is in a shipment, goes by letter or was refunded.',
	] === ( isset( $pure['done'] ) ? $pure['done'] : null ), json_encode( isset( $pure['done'] ) ? $pure['done'] : null, JSON_UNESCAPED_UNICODE ) );
	check( 'resolve_shipments() still leaves the letters out (boxes only)', isset( $a['boxes'] ) && [ 'sticker-only' => [], 'med-shipped' => [ 71 ], 'combined' => [ 81 ] ] === array_intersect_key( $a['boxes'], array_flip( [ 'sticker-only', 'med-shipped', 'combined' ] ) ), json_encode( isset( $a['boxes'] ) ? $a['boxes'] : null ) );
	$left = isset( $a['box_left'] ) ? $a['box_left'] : [];
	$st   = isset( $a['shiptracker'] ) ? $a['shiptracker'] : [];
	check( 'checkout "has its box left?": sticker only → yes; medication + sticker → no; medication in a box + sticker → yes', [ 7001 => true, 7003 => false, 7004 => true ] === array_intersect_key( $left, array_flip( [ 7001, 7003, 7004 ] ) ), json_encode( $left ) );
	check( 'that is ShipTracker\'s own "every line covered" for each order', [] !== $left && $left === $st, json_encode( $left ) . ' / ' . json_encode( $st ) );
	$open = isset( $a['all_covered'] ) ? $a['all_covered'] : [];
	check( 'and the box\'s "nothing left to ship" agrees with ShipTracker for each order with a live letter', [ 7001 => true, 7002 => true, 7003 => false, 7004 => true ] === array_intersect_key( $open, array_flip( [ 7001, 7002, 7003, 7004 ] ) ) && [] === array_diff_assoc( array_intersect_key( $open, array_flip( [ 7001, 7002, 7003, 7004 ] ) ), $st ), json_encode( $open ) );

	echo "\n" . ( $failures ? "$failures FAILED\n" : "all passed\n" );
	exit( $failures ? 1 : 0 );
}

// ── A child: one scene, printed ─────────────────────────────────────────

define( 'ABSPATH', __DIR__ . '/' );
define( 'FISHOTEL_THEME_DIR', rtrim( $opts['theme'], '/' ) );
error_reporting( E_ALL );
ini_set( 'display_errors', '1' );

// WordPress.
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return str_replace( [ '&', "'" ], [ '&#038;', '&#039;' ], (string) $url ); }
function __( $text, $domain = '' ) { return $text; }
function _n( $single, $plural, $number, $domain = '' ) { return 1 === (int) $number ? $single : $plural; }
function esc_html__( $text, $domain = '' ) { return esc_html( $text ); }
function esc_attr__( $text, $domain = '' ) { return esc_attr( $text ); }
function esc_html_e( $text, $domain = '' ) { echo esc_html( $text ); }
function esc_attr_e( $text, $domain = '' ) { echo esc_attr( $text ); }
function wp_json_encode( $data ) { return json_encode( $data ); }
function wp_kses_post( $html ) { return $html; }
function selected( $selected, $current = true, $display = true ) {
	$out = (string) $selected === (string) $current ? " selected='selected'" : '';
	if ( $display ) {
		echo $out;
	}
	return $out;
}
function disabled( $disabled, $current = true, $display = true ) {
	$out = (string) $disabled === (string) $current ? " disabled='disabled'" : '';
	if ( $display ) {
		echo $out;
	}
	return $out;
}
function wp_nonce_field( $action, $name ) { echo '<input type="hidden" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="nonce">'; }
function admin_url( $path = '' ) { return 'https://shop.test/wp-admin/' . $path; }
function get_option( $name, $default = false ) { return 'date_format' === $name ? 'F j, Y' : $default; }
function date_i18n( $format, $time ) { return gmdate( $format, $time ); }
function human_time_diff( $from ) { return '2 hours'; }
function get_woocommerce_currency_symbol() { return '&#36;'; }
function wc_price( $amount ) { return '<span class="amount">$' . number_format( (float) $amount, 2 ) . '</span>'; }

// WooCommerce.
class WC_Order_Item_Product {
	private $name;
	private $qty;
	public function __construct( $name, $qty ) { $this->name = $name; $this->qty = $qty; }
	public function get_name() { return $this->name; }
	public function get_quantity() { return $this->qty; }
	public function get_meta( $key ) { return ''; }
	public function get_product_id() { return 0; }
	public function get_variation_id() { return 0; }
}
class WC_Order {
	private $id;
	private $items = [];
	private $meta;
	public function __construct( $id, array $items, array $meta = [] ) {
		$this->id   = $id;
		$this->meta = $meta;
		foreach ( $items as $item_id => $item ) {
			$this->items[ $item_id ] = new WC_Order_Item_Product( $item[0], $item[1] );
		}
	}
	public function get_id() { return $this->id; }
	public function get_order_number() { return (string) $this->id; }
	public function get_items( $type = 'line_item' ) { return $this->items; }
	public function get_meta( $key ) { return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : ''; }
	public function get_qty_refunded_for_item( $item_id ) { return isset( $this->meta['refunded'][ $item_id ] ) ? -1 * $this->meta['refunded'][ $item_id ] : 0; }
	public function get_shipping_total() { return isset( $this->meta['shipping'] ) ? $this->meta['shipping'] : '0.00'; }
	public function get_total_shipping_refunded() { return 0; }
	public function get_edit_order_url() { return 'https://shop.test/wp-admin/admin.php?page=wc-orders&action=edit&id=' . $this->id; }
	public function get_formatted_billing_full_name() { return 'Sam Example'; }
}

$flag   = [ 'shipping' => '0.00', '_fishotel_sticker_mail_letter' => 1 ];
$orders = [
	// A sticker and nothing else: its letter label is printed.
	7001 => new WC_Order( 7001, [ 9001 => [ 'Reef Sticker', 1 ] ], $flag ),
	// The same, marked mailed.
	7002 => new WC_Order( 7002, [ 9011 => [ 'Reef Sticker', 1 ] ], $flag ),
	// The same, never marked mailed, but USPS scanned it.
	7012 => new WC_Order( 7012, [ 9016 => [ 'Reef Sticker', 1 ] ], $flag ),
	// A medication the supplier ships + a sticker: the letter label is printed, no box yet.
	7003 => new WC_Order( 7003, [ 9021 => [ 'Sample Dewormer 5g', 1 ], 9022 => [ 'Reef Sticker', 1 ] ], $flag ),
	// The same once the supplier's box has a tracking number; the letter is mailed.
	7004 => new WC_Order( 7004, [ 9031 => [ 'Sample Dewormer 5g', 1 ], 9032 => [ 'Reef Sticker', 1 ] ], [ 'shipping' => '8.00', '_fishotel_sticker_mail_letter' => 1 ] ),
	// The sticker was ticked into the supplier's box before its letter was made.
	7013 => new WC_Order( 7013, [ 9036 => [ 'Sample Dewormer 5g', 1 ], 9037 => [ 'Reef Sticker', 1 ] ], $flag ),
	// The sticker was refunded after its letter went out.
	7014 => new WC_Order( 7014, [ 9038 => [ 'Sample Dewormer 5g', 1 ], 9039 => [ 'Reef Sticker', 1 ] ], $flag + [ 'refunded' => [ 9039 => 1 ] ] ),
	// Its letter was voided: the row is still there, ShipTracker has no current letter for it.
	7005 => new WC_Order( 7005, [ 9041 => [ 'Sample Dewormer 5g', 1 ], 9042 => [ 'Reef Sticker', 1 ] ], $flag ),
	// A lost letter, sent again: two rows, the first "resent", the second not mailed yet.
	7006 => new WC_Order( 7006, [ 9046 => [ 'Sample Dewormer 5g', 1 ], 9047 => [ 'Reef Sticker', 1 ] ], $flag ),
	// A letter whose row lists a line of another order.
	7007 => new WC_Order( 7007, [ 9048 => [ 'Sample Dewormer 5g', 1 ] ], $flag ),
	// A plain letter (a note to the customer): it lists no line.
	7008 => new WC_Order( 7008, [ 9049 => [ 'Sample Dewormer 5g', 1 ] ], [ 'shipping' => '0.00' ] ),
	// A combined order: fish order 7010 (one line in the box, one still to go) and
	// order 7011 (supplier medication + sticker by letter).
	7010 => new WC_Order( 7010, [ 9051 => [ 'Banggai Cardinalfish', 2 ], 9052 => [ 'Six Line Wrasse', 1 ] ], [ 'shipping' => '25.00', '_fishotel_fulfilled_by_order' => 7900 ] ),
	7011 => new WC_Order( 7011, [ 9061 => [ 'Sample Dewormer 5g', 1 ], 9062 => [ 'Reef Sticker', 1 ] ], $flag + [ '_fishotel_fulfilled_by_order' => 7900 ] ),
	7900 => new WC_Order( 7900, [], [ 'sources' => [ 7010, 7011 ] ] ),
	// A combined order with nothing but a letter so far.
	7020 => new WC_Order( 7020, [ 9071 => [ 'Royal Gramma', 1 ] ], [ 'shipping' => '25.00', '_fishotel_fulfilled_by_order' => 7901 ] ),
	7021 => new WC_Order( 7021, [ 9081 => [ 'Reef Sticker', 1 ] ], $flag + [ '_fishotel_fulfilled_by_order' => 7901 ] ),
	7901 => new WC_Order( 7901, [], [ 'sources' => [ 7020, 7021 ] ] ),
	// A sticker-only order that was marked "Local pickup" before its letter was made.
	7040 => new WC_Order( 7040, [ 9091 => [ 'Reef Sticker', 1 ] ], $flag ),
	// The supplier's box has a tracking number; the letter label is printed, not mailed.
	7042 => new WC_Order( 7042, [ 9093 => [ 'Sample Dewormer 5g', 1 ], 9094 => [ 'Reef Sticker', 1 ] ], [ 'shipping' => '8.00', '_fishotel_sticker_mail_letter' => 1 ] ),
	// The medication was refunded in full; the sticker's letter label is printed.
	7043 => new WC_Order( 7043, [ 9095 => [ 'Sample Dewormer 5g', 1 ], 9096 => [ 'Reef Sticker', 1 ] ], $flag + [ 'refunded' => [ 9095 => 1 ] ] ),
	// A row whose letter record itself says "voided" (a reader that does not leave those out).
	7044 => new WC_Order( 7044, [ 9097 => [ 'Reef Sticker', 1 ] ], $flag ),
	// A Resend whose rows come the other way round, and one whose replacement is mailed.
	7045 => new WC_Order( 7045, [ 9098 => [ 'Reef Sticker', 1 ] ], $flag ),
	7046 => new WC_Order( 7046, [ 9099 => [ 'Reef Sticker', 1 ] ], $flag ),
	// A combined order on whose own screen a letter was made; its source 7041's sticker still waits.
	7039 => new WC_Order( 7039, [ 9101 => [ 'Royal Gramma', 1 ] ], [ 'shipping' => '25.00', '_fishotel_fulfilled_by_order' => 7902 ] ),
	7041 => new WC_Order( 7041, [ 9102 => [ 'Sample Dewormer 5g', 1 ], 9103 => [ 'Reef Sticker', 1 ] ], $flag + [ '_fishotel_fulfilled_by_order' => 7902 ] ),
	7902 => new WC_Order( 7902, [], [ 'sources' => [ 7039, 7041 ] ] ),
	// A combined order that carries copies of its sources' lines; a letter made on it lists one.
	7050 => new WC_Order( 7050, [ 9112 => [ 'Reef Sticker', 1 ] ], $flag + [ '_fishotel_fulfilled_by_order' => 7903 ] ),
	7903 => new WC_Order( 7903, [ 9111 => [ 'Reef Sticker', 1 ] ], [ 'sources' => [ 7050 ] ] ),
	// A second envelope: two letters in use, the first not mailed, the second mailed.
	7051 => new WC_Order( 7051, [ 9113 => [ 'Reef Sticker', 2 ] ], $flag ),
	// A Resend whose replacement was removed again: only the first, mailed, letter is left.
	7052 => new WC_Order( 7052, [ 9114 => [ 'Reef Sticker', 1 ] ], $flag ),
	// Medication + sticker, the sticker goes by letter, no letter label printed yet.
	7047 => new WC_Order( 7047, [ 9104 => [ 'Sample Dewormer 5g', 1 ], 9105 => [ 'Reef Sticker', 1 ] ], $flag ),
	// A sticker and nothing else, no letter label printed yet.
	7048 => new WC_Order( 7048, [ 9106 => [ 'Reef Sticker', 1 ] ], $flag ),
	// The waiting sticker was ticked into the supplier's box all the same.
	7049 => new WC_Order( 7049, [ 9107 => [ 'Sample Dewormer 5g', 1 ], 9108 => [ 'Reef Sticker', 1 ] ], $flag ),
];
const SCENES = [
	'sticker-pickup' => 7040, 'med-shipped-printed' => 7042, 'med-refunded' => 7043, 'voided-record' => 7044,
	'resent-reversed' => 7045, 'resent-mailed' => 7046, 'combined-own-letter' => 7902,
	'combined-own-lines' => 7903, 'two-letters' => 7051, 'resent-alone' => 7052,
	'waiting' => 7047, 'waiting-only' => 7048, 'waiting-boxed' => 7049,
	'sticker-only' => 7001, 'sticker-mailed' => 7002, 'sticker-scanned' => 7012, 'med-sticker' => 7003, 'med-shipped' => 7004,
	'both' => 7013, 'refunded' => 7014, 'voided' => 7005, 'resent' => 7006, 'foreign' => 7007, 'plain-letter' => 7008,
	'combined' => 7900, 'combined-letter-only' => 7901,
];

function wc_get_order( $id ) {
	global $orders;
	return isset( $orders[ (int) $id ] ) ? $orders[ (int) $id ] : false;
}
function fishotel_is_fulfillment( $order ) { return [] !== fishotel_fulfillment_get_sources( $order ); }
function fishotel_fulfillment_get_sources( $order ) {
	$sources = $order->get_meta( 'sources' );
	return is_array( $sources ) ? $sources : [];
}

// ShipTracker: v1.10.0 with --letters=yes; v1.9.18 with --letters=no (no
// letter rows, no FST_Letters); --letters=rows keeps the letter rows but has
// no FST_Letters; --letters=off is no ShipTracker at all.
if ( 'off' !== $opts['letters'] ) {
	class FST_Settings {
		public static function get_standard_boxes() {
			return [ [ 'name' => 'Cube 12', 'length' => '12', 'width' => '12', 'height' => '12', 'dims' => '12x12x12', 'foam_cost' => '1.80', 'paper_cost' => '0.40' ] ];
		}
		public static function get_label_sources() { return [ 'Partner A' ]; }
	}
	class FST_Shipment {
		/**
		 * id => [ order id, tracking number, item ids, box size, label cost, carrier, status ].
		 * A letter's row is ShipTracker 1.10.0's: the barcode as the tracking
		 * number, its order's sticker lines as item ids ([] when it has none).
		 */
		public static function rows() {
			$rows = [
				71 => [ 7004, '1ZSUP0001', [ 9031 ], '12x12x12', '9.40', 'ups', 'in_transit' ],
				73 => [ 7013, '1ZSUP0002', [ 9036, 9037 ], '12x12x12', '9.10', 'ups', 'in_transit' ],
				81 => [ 7010, '1ZCMB0002', [ 9051 ], '12x12x12', '31.00', 'ups', 'in_transit' ],
				91 => [ 7042, '1ZSUP0003', [ 9093 ], '12x12x12', '9.40', 'ups', 'in_transit' ],
				99 => [ 7049, '1ZSUP0004', [ 9107, 9108 ], '12x12x12', '9.40', 'ups', 'in_transit' ],
			];
			if ( 'no' !== $GLOBALS['opts']['letters'] ) {
				$rows += [
					61 => [ 7001, '0031090000000000001055555', [ 9001 ], null, null, 'usps_letter', 'label_created' ],
					62 => [ 7002, '0031090000000000001155555', [ 9011 ], null, null, 'usps_letter', 'in_transit' ],
					63 => [ 7003, '0031090000000000001255555', [ 9022 ], null, null, 'usps_letter', 'label_created' ],
					64 => [ 7004, '0031090000000000001355555', [ 9032 ], null, null, 'usps_letter', 'in_transit' ],
					65 => [ 7005, '0031090000000000001455555', [ 9042 ], null, null, 'usps_letter', 'label_created' ],
					66 => [ 7006, '0031090000000000001555555', [ 9047 ], null, null, 'usps_letter', 'in_transit' ],
					67 => [ 7006, '0031090000000000001655555', [ 9047 ], null, null, 'usps_letter', 'label_created' ],
					68 => [ 7007, '0031090000000000001755555', [ 9049 ], null, null, 'usps_letter', 'in_transit' ],
					69 => [ 7008, '0031090000000000001855555', [], null, null, 'usps_letter', 'in_transit' ],
					74 => [ 7013, '0031090000000000001955555', [ 9037 ], null, null, 'usps_letter', 'in_transit' ],
					75 => [ 7014, '0031090000000000002055555', [ 9039 ], null, null, 'usps_letter', 'in_transit' ],
					76 => [ 7012, '0031090000000000002155555', [ 9016 ], null, null, 'usps_letter', 'out_for_delivery' ],
					// 7011's letter lists its own sticker and, wrongly, the open line of 7010.
					82 => [ 7011, '0031090000000000002255555', [ 9062, 9052 ], null, null, 'usps_letter', 'in_transit' ],
					83 => [ 7021, '0031090000000000002355555', [ 9081 ], null, null, 'usps_letter', 'label_created' ],
					90 => [ 7040, '0031090000000000002455555', [ 9091 ], null, null, 'usps_letter', 'label_created' ],
					92 => [ 7042, '0031090000000000002555555', [ 9094 ], null, null, 'usps_letter', 'label_created' ],
					93 => [ 7043, '0031090000000000002655555', [ 9096 ], null, null, 'usps_letter', 'label_created' ],
					94 => [ 7044, '0031090000000000002755555', [ 9097 ], null, null, 'usps_letter', 'label_created' ],
					// 7045: the letter in use (not mailed) has the LOWER row id, the resent one the higher.
					95 => [ 7045, '0031090000000000002855555', [ 9098 ], null, null, 'usps_letter', 'label_created' ],
					96 => [ 7045, '0031090000000000002955555', [ 9098 ], null, null, 'usps_letter', 'in_transit' ],
					97 => [ 7046, '0031090000000000003055555', [ 9099 ], null, null, 'usps_letter', 'in_transit' ],
					98 => [ 7046, '0031090000000000003155555', [ 9099 ], null, null, 'usps_letter', 'in_transit' ],
					// Made on the combined order's own screen: ShipTracker lists no line for it.
					89 => [ 7902, '0031090000000000003255555', [], null, null, 'usps_letter', 'label_created' ],
					100 => [ 7903, '0031090000000000003355555', [ 9111 ], null, null, 'usps_letter', 'label_created' ],
					101 => [ 7051, '0031090000000000003455555', [ 9113 ], null, null, 'usps_letter', 'label_created' ],
					102 => [ 7051, '0031090000000000003555555', [ 9113 ], null, null, 'usps_letter', 'in_transit' ],
					103 => [ 7052, '0031090000000000003655555', [ 9114 ], null, null, 'usps_letter', 'in_transit' ],
				];
			}
			ksort( $rows );
			return $rows;
		}
		public static function get_by_order( $order_id ) {
			$rows = [];
			foreach ( self::rows() as $id => $r ) {
				if ( $r[0] === (int) $order_id ) {
					$rows[] = (object) [ 'id' => $id, 'order_id' => $r[0], 'tracking_number' => $r[1], 'line_item_ids' => null === $r[2] ? null : json_encode( $r[2] ), 'status' => $r[6], 'carrier' => $r[5] ];
				}
			}
			return $rows;
		}
		/** As 1.10.0 answers it: one entry per tracking number, the boxes only. */
		public static function get_order_boxes( $order_ids ) {
			$boxes = [];
			$ids   = array_map( 'intval', (array) $order_ids );
			foreach ( self::rows() as $id => $r ) {
				if ( ! in_array( $r[0], $ids, true ) || 'usps_letter' === $r[5] ) {
					continue;
				}
				$boxes[] = [
					'tracking_number' => $r[1], 'label_cost' => $r[4], 'box_weight' => null, 'box_dims' => $r[3], 'label_source' => null,
					'shared_box' => false, 'order_ids' => [ $r[0] ], 'shipment_ids' => [ $id ],
					'shipment_id' => $id, 'carrier' => $r[5], 'status' => $r[6], 'ship_date' => null,
					'materials' => null, 'materials_total' => null, 'total_cost' => $r[4],
				];
			}
			return $boxes;
		}
		public static function get_box_cost( $tracking_number ) { return null; }
	}
	if ( 'yes' === $opts['letters'] || 'nowait' === $opts['letters'] ) {
		/**
		 * ShipTracker 1.10.0's letters table, as FST_Letters::get_by_shipment()
		 * reads it: the current (not voided) letter of a shipment row, null
		 * when there is none. Row 65's only letter was voided.
		 */
		class FST_Letters_Table {
			const LETTERS = [
				61 => [ 'sticker', 'active', null ],
				62 => [ 'sticker', 'active', '2026-11-20 10:00:00' ],
				63 => [ 'sticker', 'active', null ],
				64 => [ 'sticker', 'active', '2026-11-21 09:30:00' ],
				66 => [ 'sticker', 'resent', '2026-11-10 09:00:00' ],
				67 => [ 'sticker', 'active', null ],
				68 => [ 'sticker', 'active', '2026-11-22 09:00:00' ],
				69 => [ 'letter', 'active', '2026-11-22 09:00:00' ],
				74 => [ 'sticker', 'active', '2026-11-22 09:00:00' ],
				75 => [ 'sticker', 'active', '2026-11-22 09:00:00' ],
				76 => [ 'sticker', 'active', null ],
				82 => [ 'sticker', 'active', '2026-11-23 09:00:00' ],
				83 => [ 'sticker', 'active', null ],
				89 => [ 'letter', 'active', null ],
				90 => [ 'sticker', 'active', null ],
				92 => [ 'sticker', 'active', null ],
				93 => [ 'sticker', 'active', null ],
				94 => [ 'sticker', 'voided', null ],
				95 => [ 'sticker', 'active', null ],
				96 => [ 'sticker', 'resent', '2026-11-10 09:00:00' ],
				97 => [ 'sticker', 'resent', '2026-11-10 09:00:00' ],
				98 => [ 'sticker', 'active', '2026-11-24 09:00:00' ],
				100 => [ 'sticker', 'active', null ],
				101 => [ 'stickers', 'active', null ],
				102 => [ 'stickers', 'active', '2026-11-24 09:00:00' ],
				103 => [ 'sticker', 'resent', '2026-11-10 09:00:00' ],
			];
		}
	}
	if ( 'nowait' === $opts['letters'] ) {
		// A ShipTracker whose letters class has no lines_waiting_for_a_letter().
		class FST_Letters extends FST_Letters_Table {}
	} elseif ( 'yes' === $opts['letters'] ) {
		class FST_Letters extends FST_Letters_Table {
			/**
			 * As ShipTracker 1.10.0 answers it: the sticker lines of an order
			 * flagged "sticker goes by letter" that has no letter row yet.
			 */
			public static function lines_waiting_for_a_letter( $order ) {
				if ( ! $order || ! $order->get_meta( '_fishotel_sticker_mail_letter' ) ) {
					return [];
				}
				foreach ( FST_Shipment::get_by_order( $order->get_id() ) as $row ) {
					if ( 'usps_letter' === $row->carrier ) {
						return [];
					}
				}
				$ids = [];
				foreach ( $order->get_items() as $item_id => $item ) {
					if ( false !== strpos( $item->get_name(), 'Sticker' ) ) {
						$ids[] = (int) $item_id;
					}
				}
				return $ids;
			}
			public static function get_by_shipment( $shipment_id ) {
				$l = isset( self::LETTERS[ (int) $shipment_id ] ) ? self::LETTERS[ (int) $shipment_id ] : null;
				return $l ? (object) [ 'id' => 500 + (int) $shipment_id, 'shipment_id' => (int) $shipment_id, 'contents' => $l[0], 'state' => $l[1], 'mailed_at' => $l[2] ] : null;
			}
		}
	}
	class FST_Carrier {
		public static function get_status_color( $status ) { return '#2271b1'; }
		public static function get_status_label( $status ) { return ucwords( str_replace( '_', ' ', $status ) ); }
	}
	class FST_Carrier_UPS {
		public function get_tracking_url( $tracking ) { return 'https://carrier.test/track?n=' . $tracking; }
	}
	class FST_Order {
		public function set_ship_mode( $order_id, array $args ) { return []; }
		/** ShipTracker's own rule, as its 1.10.0 has it: every line listed by a row of the order, letters included. */
		public function is_order_fully_shipped( $order ) {
			$item_ids = array_keys( $order->get_items() );
			$covered  = [];
			foreach ( FST_Shipment::get_by_order( $order->get_id() ) as $s ) {
				if ( empty( $s->line_item_ids ) ) {
					continue;
				}
				$ids = json_decode( $s->line_item_ids, true );
				if ( is_array( $ids ) ) {
					$covered = array_merge( $covered, array_map( 'intval', $ids ) );
				}
			}
			return [] !== $item_ids && [] === array_diff( $item_ids, $covered );
		}
	}
	class FST_Ship_Mode {
		public static function describe( $order ) {
			// Order 7040 was marked "Local pickup" before its letter was made.
			return [ 'mode' => 7040 === $order->get_id() ? 'local' : 'label', 'with_order_id' => null, 'with_order_number' => null, 'date' => null, 'materials' => null, 'materials_total' => null ];
		}
		public static function get_riders_of( $order_id ) { return []; }
		public static function host_order_ids( $order ) { return [ $order->get_id() ]; }
	}
	class FST_Supplies {
		public static function get_supplies() { return []; }
		public static function order_pack_action( $order ) { return ''; }
		public static function get_box_materials( $tracking_number ) { return null; }
		public static function fish_count( $order, $item_ids = null ) { return 0; }
		public static function get_default_materials( $fish_count, $action ) {
			return [ 'boxes' => [], 'custom' => [ 'lines' => [], 'foam_cost' => '0.00', 'paper_cost' => '0.00' ] ];
		}
	}
}

require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-shipment-cost.php';
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-packing-prefill.php';
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-shipments-metabox.php';

if ( 'answers' === $opts['scene'] ) {
	require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/reorder-helpers.php';
	$out = [ 'covered' => [], 'by_letter' => [], 'waiting' => [], 'boxes' => [], 'box_left' => [], 'shiptracker' => [], 'all_covered' => [], 'pure' => [] ];
	foreach ( SCENES as $scene => $order_id ) {
		$order = $orders[ $order_id ];
		$ff    = fishotel_is_fulfillment( $order );
		$ids   = FisHotel_Shipments_Metabox::get_covered_item_ids( $order, $ff );
		sort( $ids );
		$out['covered'][ $scene ] = $ids;
		if ( method_exists( 'FisHotel_Shipments_Metabox', 'get_letter_covered_items' ) ) {
			$by = FisHotel_Shipments_Metabox::get_letter_covered_items( $order, $ff );
			ksort( $by );
			$out['by_letter'][ $scene ] = $by;
		}
		if ( method_exists( 'FisHotel_Shipments_Metabox', 'get_letter_waiting_ids' ) ) {
			$out['waiting'][ $scene ] = FisHotel_Shipments_Metabox::get_letter_waiting_ids( FisHotel_Shipments_Metabox::resolve_displayable_items( $order, $ff ) );
		}
		$out['boxes'][ $scene ] = array_map( static function ( $row ) {
			return (int) $row->id;
		}, FisHotel_Shipments_Metabox::resolve_shipments( $order, $ff ) );
	}
	$service = new FST_Order();
	foreach ( [ 7001, 7002, 7003, 7004 ] as $order_id ) {
		$order                           = $orders[ $order_id ];
		$out['box_left'][ $order_id ]    = fishotel_order_has_shiptracker_shipment( $order );
		$out['shiptracker'][ $order_id ] = $service->is_order_fully_shipped( $order );
		$out['all_covered'][ $order_id ] = [] === array_diff( array_keys( $order->get_items() ), FisHotel_Shipments_Metabox::get_covered_item_ids( $order, false ) );
	}
	// The pure helpers, on rows no ShipTracker screen writes.
	$row = static function ( $ids, $carrier = 'usps_letter' ) {
		return (object) [ 'id' => 1, 'carrier' => $carrier, 'line_item_ids' => $ids ];
	};
	$out['pure']['ids'] = [];
	foreach ( [
		'list' => $row( '[5,7]' ), 'array' => $row( [ 5, 7 ] ), 'strings' => $row( '["5"]' ), 'twice' => $row( '[5,5,"5"]' ), 'zero-negative' => $row( '[0,-7,5]' ),
		'nested' => $row( '[[9],5]' ), 'float' => $row( '[5.7]' ), 'empty-string' => $row( '' ), 'spaces' => $row( '  ' ), 'null' => $row( null ), 'not-json' => $row( 'not json' ),
		'number' => $row( '5' ), 'true' => $row( 'true' ), 'object' => $row( '{"a":0}' ), 'empty-list' => $row( '[]' ), 'a-box' => $row( '[5,7]', 'ups' ), 'not-a-row' => 'usps_letter',
	] as $name => $r ) {
		$out['pure']['ids'][ $name ] = FisHotel_Shipment_Cost::letter_line_ids( $r );
	}
	$out['pure']['mailed'] = [
		'time, label_created'    => FisHotel_Shipment_Cost::letter_is_mailed( 'label_created', '2026-11-20 10:00:00' ),
		'time, no status'        => FisHotel_Shipment_Cost::letter_is_mailed( '', '2026-11-20 10:00:00' ),
		'zero time'              => FisHotel_Shipment_Cost::letter_is_mailed( 'label_created', '0000-00-00 00:00:00' ),
		'empty time'             => FisHotel_Shipment_Cost::letter_is_mailed( 'label_created', ' ' ),
		'null time'              => FisHotel_Shipment_Cost::letter_is_mailed( 'label_created', null ),
		'no time, in_transit'    => FisHotel_Shipment_Cost::letter_is_mailed( 'in_transit', null ),
		'no time, unknown'       => FisHotel_Shipment_Cost::letter_is_mailed( 'unknown', null ),
		'no time, empty status'  => FisHotel_Shipment_Cost::letter_is_mailed( '', null ),
		'no time, label_created' => FisHotel_Shipment_Cost::letter_is_mailed( 'label_created', '' ),
	];
	$out['pure']['empty'] = [
		FisHotel_Shipments_Metabox::empty_line( 0 ), FisHotel_Shipments_Metabox::empty_line( 1 ),
		FisHotel_Shipments_Metabox::empty_line( 2 ), FisHotel_Shipments_Metabox::empty_line( true ),
	];
	if ( method_exists( 'FisHotel_Shipments_Metabox', 'all_done_line' ) ) {
		$out['pure']['done'] = [
			FisHotel_Shipments_Metabox::all_done_line( 0, 2, 0 ), FisHotel_Shipments_Metabox::all_done_line( 0, 1, 1 ),
			FisHotel_Shipments_Metabox::all_done_line( 1, 0, 0 ), FisHotel_Shipments_Metabox::all_done_line( 1, 2, 0 ),
			FisHotel_Shipments_Metabox::all_done_line( 1, 0, 1 ), FisHotel_Shipments_Metabox::all_done_line( 2, 1, 1 ),
		];
	}
	echo json_encode( $out );
	exit( 0 );
}

if ( ! isset( SCENES[ $opts['scene'] ] ) ) {
	fwrite( STDERR, "unknown scene\n" );
	exit( 2 );
}

FisHotel_Shipments_Metabox::render( $orders[ SCENES[ $opts['scene'] ] ] );
