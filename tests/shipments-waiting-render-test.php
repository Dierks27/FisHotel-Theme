<?php
/**
 * A shipping cost that waits for its tracking number (theme 1.36.2,
 * ShipTracker 1.10.2) in the Shipments meta box. Renders the real class and
 * template against stand-ins for WordPress, WooCommerce and ShipTracker.
 * No WordPress, no database.
 *
 *   php tests/shipments-waiting-render-test.php
 *
 * With ShipTracker 1.10.2 (FST_Order::set_waiting_cost()):
 *   - on an order with supplier (EverythingAquatic) lines the row sits in
 *     the "Items at EverythingAquatic" panel under the two bulk buttons:
 *     "Shipping EverythingAquatic charges for this order:", the label
 *     sources with EverythingAquatic picked (any spacing / capitals), Save
 *     and "Saving marks the items above as Sent. …";
 *   - on an order without supplier lines it sits just above Add Shipment:
 *     "Shipping cost known before the tracking number:", no source picked;
 *   - once saved it reads "Waiting for a tracking number: $12.50 ·
 *     EverythingAquatic · saved 12-16-26" with Change and Remove, the form
 *     hidden with the saved values in it;
 *   - no row on a local pickup or an order that went in another order's
 *     box, nor where there is no Add Shipment (every line went by letter),
 *     unless a cost already waits: then it is always shown with Change and
 *     Remove (also on the theme's own local pickup), and only the tick box
 *     and the card button are left out where the cost cannot be used;
 *   - a combined order shows the row on itself; "Use the waiting cost"
 *     carries data-waiting-order-id, the order whose cost it names (the
 *     combined order on a combined order's card);
 *   - while a cost waits: the Add Shipment form's tick box "This box is the
 *     one that cost $12.50 (EverythingAquatic)", the supplier lines carry
 *     data-ea="1", a box card with no label cost has "Use the waiting cost
 *     ($12.50)", and the line under the list says "$12.50 waiting for a
 *     tracking number".
 * With an older ShipTracker the box is, to the character, the box of theme
 * 1.36.1: checked against the sha256 of 1.36.1's output, and against a
 * copy of 1.36.1 itself when FISHOTEL_THEME_BASE names one (or git can
 * read commit db329974774d).
 *
 * Each rendering runs in a child process:
 *
 *   php tests/shipments-waiting-render-test.php --scene=ea --st=new
 *
 * prints that scene's HTML (st: new = 1.10.2, old = 1.10.1; sources: ea,
 * spaced, plain, none; --theme=DIR renders another copy of the theme).
 *
 * All orders, customers, medications, prices and tracking numbers here are
 * invented.
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

$opts = [ 'scene' => '', 'st' => 'new', 'sources' => 'ea', 'theme' => dirname( __DIR__ ) ];
foreach ( array_slice( $argv, 1 ) as $arg ) {
	if ( preg_match( '/^--(scene|st|sources|theme)=(.+)$/', $arg, $m ) ) {
		$opts[ $m[1] ] = $m[2];
	}
}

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
	/** The HTML of one scene. */
	function render( $scene, $st = 'new', $sources = 'ea', $theme = null ) {
		$output = [];
		$code   = 1;
		$theme  = null === $theme ? $GLOBALS['opts']['theme'] : $theme;
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --scene=' . escapeshellarg( $scene ) . ' --st=' . escapeshellarg( $st ) . ' --sources=' . escapeshellarg( $sources ) . ' --theme=' . escapeshellarg( $theme ) . ' 2>&1', $output, $code );
		$html = implode( "\n", $output );
		check( "$scene / ShipTracker $st / sources $sources renders", 0 === $code && false !== strpos( $html, 'class="fishotel-shipments-metabox"' ) && false === strpos( $html, 'Warning' ) && false === strpos( $html, 'Notice' ) && false === strpos( $html, 'Fatal' ), substr( $html, 0, 600 ) );
		return $html;
	}
	/** The part of the HTML from one marker up to another. */
	function part( $html, $from, $to ) {
		$start = strpos( $html, $from );
		if ( false === $start ) {
			return '';
		}
		$end = strpos( $html, $to, $start + strlen( $from ) );
		return false === $end ? substr( $html, $start ) : substr( $html, $start, $end - $start );
	}
	/** Text with tags and runs of white space collapsed. */
	function words( $html ) {
		return trim( preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) );
	}
	/** The waiting row's HTML ('' when there is none). */
	function row( $html ) {
		return part( $html, '<div class="fhsm-waiting"', '<!-- /fhsm-waiting -->' );
	}
	/** The option of a select (by id) that is selected. */
	function picked( $html, $id ) {
		return preg_match( '/<option value="([^"]*)"\s*selected=\'selected\'>/', part( $html, 'id="' . $id . '"', '</select>' ), $m ) ? $m[1] : '';
	}

	echo "An order with supplier lines, nothing waiting\n";
	$html = render( 'ea' );
	$row  = row( $html );
	check( 'the row is there once', '' !== $row && 1 === substr_count( $html, '<div class="fhsm-waiting"' ) );
	$panel = part( $html, '<div class="fhsm-ea-panel">', '<div class="fhsm-shipments-list">' );
	check( 'inside the "Items at EverythingAquatic" panel', '' !== $row && false !== strpos( $panel, '<div class="fhsm-waiting"' ) );
	check( 'under the two bulk buttons', false !== strpos( $panel, 'fhsm-ea-bulk-actions' ) && strpos( $panel, 'fhsm-ea-bulk-actions' ) < strpos( $panel, '<div class="fhsm-waiting"' ) );
	check( 'it says where it is: data-place="ea"', false !== strpos( $row, 'data-place="ea"' ) );
	$label = words( part( $row, '<label for="fhsm-waiting-cost">', '</label>' ) );
	check( 'the amount\'s label: "Shipping EverythingAquatic charges for this order:"', 'Shipping EverythingAquatic charges for this order:' === $label, $label );
	check( 'a "$" before the box', 1 === preg_match( '/<span class="fhsm-waiting-currency" aria-hidden="true">\$<\/span>\s*<input type="text" id="fhsm-waiting-cost"/', $row ) );
	check( 'the amount box is empty, no name (never posted with the order form)', 1 === preg_match( '/<input type="text" id="fhsm-waiting-cost" class="fhsm-waiting-amount" inputmode="decimal" autocomplete="off" placeholder="0.00" value="">/', $row ), part( $row, '<input', '>' ) );
	$slabel = words( part( $row, '<label for="fhsm-waiting-source">', '</label>' ) );
	check( 'the source\'s label: "Bought through"', 'Bought through' === $slabel, $slabel );
	check( 'the saved label sources are offered', false !== strpos( $row, '<option value="Partner A"' ) && false !== strpos( $row, '<option value="EverythingAquatic"' ) );
	check( 'EverythingAquatic is picked', 'EverythingAquatic' === picked( $row, 'fhsm-waiting-source' ), picked( $row, 'fhsm-waiting-source' ) );
	check( 'a Save button', 1 === preg_match( '/<button type="button" class="button fhsm-waiting-save">Save<\/button>/', $row ) );
	$help = words( part( $row, '<p class="description fhsm-waiting-help">', '</p>' ) );
	check( 'the help line', 'Saving marks the items above as Sent. The cost waits here until you add the tracking number.' === $help, $help );
	check( 'a message line that is read out', false !== strpos( $row, '<span class="fhsm-message fhsm-waiting-message" aria-live="polite"></span>' ) );
	check( 'no saved line, no Change / Remove', false === strpos( $row, 'fhsm-waiting-saved' ) && false === strpos( $row, 'fhsm-waiting-remove' ) );
	check( 'the form is open', false !== strpos( $row, '<div class="fhsm-waiting-form" id="fhsm-waiting-form">' ) );
	check( 'nothing waits: no tick box in Add Shipment', false === strpos( $html, 'fhsm-use-waiting' ) );
	check( 'nothing waits: no data-ea on the lines', false === strpos( $html, 'data-ea=' ) );
	check( 'nothing waits: no "waiting" in the line under the list', false === strpos( $html, 'waiting for a tracking number' ) );
	check( 'no plain row above Add Shipment', false === strpos( part( $html, '<div class="fhsm-add-shipment">', '<h3>' ), 'fhsm-waiting' ) );

	echo "\nThe source list\n";
	$html = render( 'ea', 'new', 'spaced' );
	check( '"Everything Aquatic" (a space, other capitals) is picked too', 'everything Aquatic' === picked( row( $html ), 'fhsm-waiting-source' ), picked( row( $html ), 'fhsm-waiting-source' ) );
	$html = render( 'ea', 'new', 'plain' );
	check( 'no such source: nothing picked', '' === picked( row( $html ), 'fhsm-waiting-source' ) );
	$html = render( 'ea', 'new', 'none' );
	check( 'no sources saved: no dropdown', '' !== row( $html ) && false === strpos( row( $html ), 'fhsm-waiting-source' ) );

	echo "\nA supplier order with the cost saved\n";
	$html = render( 'ea-saved' );
	$row  = row( $html );
	$saved = words( part( $row, '<span class="fhsm-waiting-text">', '<button' ) );
	check( 'it reads "Waiting for a tracking number: $12.50 · EverythingAquatic · saved 12-16-26"', 'Waiting for a tracking number: $12.50 · EverythingAquatic · saved 12-16-26' === $saved, $saved );
	check( 'a Change button that opens the form', 1 === preg_match( '/<button type="button" class="button-link fhsm-waiting-change" aria-expanded="false" aria-controls="fhsm-waiting-form">Change<\/button>/', $row ) );
	check( 'a Remove button', 1 === preg_match( '/<button type="button" class="button-link fhsm-waiting-remove">Remove<\/button>/', $row ) );
	check( 'the form is hidden', false !== strpos( $row, '<div class="fhsm-waiting-form" id="fhsm-waiting-form" hidden>' ) );
	check( 'holding the saved amount', false !== strpos( $row, 'value="12.50"' ) );
	check( 'and the saved source', 'EverythingAquatic' === picked( $row, 'fhsm-waiting-source' ) );
	check( 'the row carries the amount and source for the script', false !== strpos( $row, 'data-cost="12.50"' ) && false !== strpos( $row, 'data-source="EverythingAquatic"' ) );
	$tick = part( $html, '<p class="fhsm-use-waiting">', '</p>' );
	check( 'Add Shipment has the tick box', '' !== $tick && false !== strpos( $tick, 'id="fhsm-use-waiting"' ) );
	check( 'its words: "This box is the one that cost $12.50 (EverythingAquatic)"', 'This box is the one that cost $12.50 (EverythingAquatic)' === words( $tick ), words( $tick ) );
	check( 'it starts ticked', 1 === preg_match( '/<input type="checkbox" id="fhsm-use-waiting"[^>]* checked>/', $tick ), $tick );
	check( 'it is inside the box cost block', false !== strpos( part( $html, '<div class="fhsm-new-cost">', '<div class="fhsm-cost-fields">' ), 'id="fhsm-use-waiting"' ) );
	check( 'the supplier lines carry data-ea="1"', 2 === substr_count( $html, 'data-ea="1"' ), (string) substr_count( $html, 'data-ea="1"' ) );
	check( 'the fish line does not', false === strpos( part( $html, 'value="9203"', '>' ), 'data-ea' ) );
	check( 'the line under the list: "$12.50 waiting for a tracking number"', 1 === preg_match( '/<span class="fhsm-cost-total fhsm-cost-waiting-total">\s*\$12\.50 waiting for a tracking number\s*<\/span>/', $html ), words( part( $html, '<p class="fhsm-cost-totals', '</p>' ) ) );

	echo "\nAn order without supplier lines\n";
	$html = render( 'plain' );
	$row  = row( $html );
	check( 'no EverythingAquatic panel', false === strpos( $html, 'fhsm-ea-panel' ) );
	check( 'the row sits just above "Add Shipment"', '' !== $row && 1 === preg_match( '/<!-- \/fhsm-waiting -->\s*<h3>Add Shipment<\/h3>/', $html ) );
	check( 'inside the Add Shipment block', false !== strpos( part( $html, '<div class="fhsm-add-shipment">', '<h3>Add Shipment</h3>' ), '<div class="fhsm-waiting"' ) );
	check( 'data-place="plain"', false !== strpos( $row, 'data-place="plain"' ) );
	$label = words( part( $row, '<label for="fhsm-waiting-cost">', '</label>' ) );
	check( 'the label: "Shipping cost known before the tracking number:"', 'Shipping cost known before the tracking number:' === $label, $label );
	$help = words( part( $row, '<p class="description fhsm-waiting-help">', '</p>' ) );
	check( 'the help line: "The cost waits here until you add the tracking number."', 'The cost waits here until you add the tracking number.' === $help, $help );
	check( 'no source picked here', '' === picked( $row, 'fhsm-waiting-source' ) );

	$html = render( 'plain-saved' );
	$saved = words( part( row( $html ), '<span class="fhsm-waiting-text">', '<button' ) );
	check( 'saved without a source: "Waiting for a tracking number: $9.75 · saved 12-15-26"', 'Waiting for a tracking number: $9.75 · saved 12-15-26' === $saved, $saved );
	$tick = part( $html, '<p class="fhsm-use-waiting">', '</p>' );
	check( 'the tick box without a source: "This box is the one that cost $9.75"', 'This box is the one that cost $9.75' === words( $tick ), words( $tick ) );
	check( 'it starts ticked (no supplier lines at all)', 1 === preg_match( '/ checked>/', $tick ) );

	echo "\nNo row\n";
	$html = render( 'local' );
	check( 'a local pickup: no row', false === strpos( $html, 'fhsm-waiting' ) );
	$html = render( 'with' );
	check( 'went in another order\'s box: no row', false === strpos( $html, 'fhsm-waiting' ) );
	$html = render( 'letters' );
	check( 'every line went by letter (no Add Shipment heading): no row', false === strpos( $html, '<h3>Add Shipment</h3>' ) && false === strpos( $html, 'fhsm-waiting' ) );

	echo "\nEvery line shipped, nothing waiting\n";
	$html = render( 'done' );
	check( 'the Add Shipment heading is there, with no button', false !== strpos( $html, '<h3>Add Shipment</h3>' ) && false === strpos( $html, 'id="fhsm-save-shipment"' ) );
	check( 'the empty row is there, in the panel (a box with no cost can still get one)', false !== strpos( row( $html ), 'fhsm-waiting-save' ) && false === strpos( row( $html ), 'fhsm-waiting-saved' ) );
	check( 'no "Use the waiting cost" button (nothing waits)', false === strpos( $html, 'fhsm-use-waiting-cost' ) );

	echo "\nEvery line shipped, a cost still waiting\n";
	$html = render( 'done-saved' );
	$row  = row( $html );
	check( 'the saved row is still shown (it can be removed)', false !== strpos( $row, 'fhsm-waiting-remove' ) );
	$button = part( $html, '<button type="button" class="button fhsm-use-waiting-cost"', '</button>' );
	check( 'the box card with no label cost: "Use the waiting cost ($12.50)"', 'Use the waiting cost ($12.50)' === words( $button . '</button>' ), $button );
	check( 'naming its shipment', false !== strpos( $button, 'data-shipment-id="89"' ) );

	echo "\nA backorder: one box out with its cost, the rest's cost waiting\n";
	$html = render( 'split' );
	check( 'the box with a cost has no "Use the waiting cost"', false === strpos( $html, 'fhsm-use-waiting-cost' ) );
	check( 'the saved row reads $6.00', false !== strpos( words( row( $html ) ), 'Waiting for a tracking number: $6.00 · EverythingAquatic · saved 12-16-26' ), words( row( $html ) ) );
	check( 'the open supplier line carries data-ea="1"', false !== strpos( part( $html, 'value="9202"', '>' ), 'data-ea="1"' ) );
	check( 'the line under the list counts the box and says $6.00 waits', false !== strpos( words( part( $html, '<p class="fhsm-cost-totals', '</p>' ) ), '$6.00 waiting for a tracking number' ) );

	echo "\nA combined (fulfillment) order\n";
	$html = render( 'combined' );
	$row  = row( $html );
	check( 'the row is in its own EverythingAquatic panel', '' !== $row && false !== strpos( part( $html, '<div class="fhsm-ea-panel">', '<div class="fhsm-shipments-list">' ), '<div class="fhsm-waiting"' ) );
	check( 'reading the cost stored on the combined order', false !== strpos( words( $row ), '$4.25' ) );

	echo "\nA cost that waits is always shown, with Change and Remove (round 2)\n";
	foreach ( [ 'pickup-saved' => 'a local pickup (theme)', 'with-saved' => 'went in another order\'s box', 'letters-saved' => 'every line went by letter' ] as $scene => $what ) {
		$html = render( $scene );
		$row  = row( $html );
		check( "$what: the saved row is shown", false !== strpos( $row, 'fhsm-waiting-saved' ) && false !== strpos( words( $row ), 'Waiting for a tracking number: $12.50' ), words( $row ) );
		check( "$what: with Change and Remove", false !== strpos( $row, 'fhsm-waiting-change' ) && false !== strpos( $row, 'fhsm-waiting-remove' ) );
		check( "$what: no tick box on Add Shipment (the cost cannot be used here)", false === strpos( $html, 'id="fhsm-use-waiting"' ) );
		check( "$what: no \"Use the waiting cost\" button", false === strpos( $html, 'fhsm-use-waiting-cost' ) );
		check( "$what: no data-ea on the lines", false === strpos( $html, 'data-ea=' ) );
	}
	$html = render( 'pickup-saved' );
	check( 'a local pickup (theme): the row once, in the supplier panel', 1 === substr_count( $html, '<div class="fhsm-waiting"' ) && false !== strpos( part( $html, '<div class="fhsm-ea-panel">', '<div class="fhsm-shipments-list">' ), '<div class="fhsm-waiting"' ) );
	check( 'a local pickup (theme): its box card with no cost has no button either', false !== strpos( $html, 'data-shipment-id="96"' ) && false === strpos( $html, 'fhsm-use-waiting-cost' ) );
	$html = render( 'pickup' );
	check( 'a local pickup (theme) with nothing waiting: no row', false === strpos( $html, 'fhsm-waiting' ) );

	echo "\n\"Use the waiting cost\" names the order whose cost it shows (round 2)\n";
	$html   = render( 'done-saved' );
	$button = part( $html, '<button type="button" class="button fhsm-use-waiting-cost"', '>' );
	check( 'an order\'s own card: data-waiting-order-id is the order', false !== strpos( $button, 'data-waiting-order-id="7208"' ), $button );
	$html   = render( 'combined-box' );
	$button = part( $html, '<button type="button" class="button fhsm-use-waiting-cost"', '</button>' );
	check( 'a combined order\'s card: the button is there with the combined order\'s amount', 'Use the waiting cost ($4.25)' === words( $button . '</button>' ), words( $button . '</button>' ) );
	check( 'a combined order\'s card: data-waiting-order-id is the combined order, not the source', false !== strpos( $button, 'data-waiting-order-id="7310"' ) && false !== strpos( $button, 'data-shipment-id="95"' ), $button );

	echo "\nAn older ShipTracker (no set_waiting_cost): the box of 1.36.1\n";
	// sha256 of theme 1.36.1's output for these scenes (tests/shipments-waiting-render-test.php
	// rendering db329974774d with --st=old --sources=ea).
	$baseline = [
		'ea'         => 'c58511bea537079629063f3d6b0c888315b819981448b46a1c8c44bbbd3e416b',
		'plain'      => 'ab618f1a77b1cbbf21e619d970c6b04747be09cf5b73bfcacc18ace282f833ef',
		'split'      => '695d9cb7af9e644b8b7f20e42e4633fe1483e574048c6141331385407e650bbe',
		'done-saved' => '840ea3522de3897ea7465a8177593b8a7dd80c3d731d9cd61c92f41d45fd79d7',
		'combined'   => '206b6a8894f0647f340a58b9cd33dfeaeff650726e3fa25f1cf0728fea9a73a7',
	];
	$base = getenv( 'FISHOTEL_THEME_BASE' );
	$tmp  = '';
	if ( ( false === $base || '' === $base ) && function_exists( 'exec' ) ) {
		$out  = [];
		$code = 1;
		exec( 'git -C ' . escapeshellarg( dirname( __DIR__ ) ) . ' cat-file -e db329974774d^{commit} 2>/dev/null', $out, $code );
		if ( 0 === $code ) {
			$tmp = sys_get_temp_dir() . '/fishotel-theme-1361-' . getmypid();
			@mkdir( $tmp );
			exec( 'git -C ' . escapeshellarg( dirname( __DIR__ ) ) . ' archive db329974774d | tar -x -C ' . escapeshellarg( $tmp ), $out, $code );
			$base = 0 === $code ? $tmp : '';
		}
	}
	foreach ( $baseline as $scene => $sha ) {
		$now = render( $scene, 'old' );
		check( "$scene: no waiting markup", false === strpos( $now, 'fhsm-waiting' ) && false === strpos( $now, 'fhsm-use-waiting' ) && false === strpos( $now, 'data-ea=' ) );
		check( "$scene: the sha256 of 1.36.1's box", hash( 'sha256', $now ) === $sha, hash( 'sha256', $now ) );
		if ( is_string( $base ) && '' !== $base ) {
			$then = render( $scene, 'old', 'ea', $base );
			check( "$scene: to the character the box 1.36.1 renders", $then === $now, 'lengths ' . strlen( $then ) . ' / ' . strlen( $now ) );
		}
	}
	if ( '' === (string) $base ) {
		echo "  (no copy of 1.36.1 here: compared by sha256 only)\n";
	}
	if ( '' !== $tmp ) {
		exec( 'rm -rf ' . escapeshellarg( $tmp ) );
	}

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
function checked( $checked, $current = true, $display = true ) {
	$out = (string) $checked === (string) $current ? " checked='checked'" : '';
	if ( $display ) {
		echo $out;
	}
	return $out;
}
function wp_nonce_field( $action, $name ) { echo '<input type="hidden" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="nonce">'; }
function wp_create_nonce( $action ) { return 'nonce-' . $action; }
function admin_url( $path = '' ) { return 'https://shop.test/wp-admin/' . $path; }
function get_option( $name, $default = false ) { return 'date_format' === $name ? 'F j, Y' : $default; }
function date_i18n( $format, $time ) { return gmdate( $format, $time ); }
function human_time_diff( $from ) { return '2 hours'; }
function get_woocommerce_currency_symbol() { return '&#36;'; }
function wc_price( $amount ) { return '<span class="amount">$' . number_format( (float) $amount, 2 ) . '</span>'; }
function add_action() {}
function add_filter() {}

// WooCommerce.
class WC_Order_Item_Product {
	private $name;
	private $qty;
	private $product_id;
	private $meta;
	public function __construct( $name, $qty, $product_id, array $meta = [] ) { $this->name = $name; $this->qty = $qty; $this->product_id = $product_id; $this->meta = $meta; }
	public function get_name() { return $this->name; }
	public function get_quantity() { return $this->qty; }
	public function get_meta( $key ) { return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : ''; }
	public function get_product_id() { return $this->product_id; }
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
			$this->items[ $item_id ] = new WC_Order_Item_Product( $item[0], $item[1], $item[2], isset( $item[3] ) ? $item[3] : [] );
		}
	}
	public function get_id() { return $this->id; }
	public function get_order_number() { return (string) $this->id; }
	public function get_status() { return 'processing'; }
	public function has_status( $statuses ) { return in_array( 'processing', (array) $statuses, true ); }
	public function get_items( $type = 'line_item' ) { return $this->items; }
	public function get_shipping_methods() { return []; }
	public function get_meta( $key ) { return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : ''; }
	public function get_qty_refunded_for_item( $item_id ) { return 0; }
	public function get_shipping_total() { return isset( $this->meta['shipping'] ) ? $this->meta['shipping'] : '0.00'; }
	public function get_total_shipping_refunded() { return 0; }
	public function get_edit_order_url() { return 'https://shop.test/wp-admin/admin.php?page=wc-orders&action=edit&id=' . $this->id; }
	public function get_formatted_billing_full_name() { return 'Sam Example'; }
}

// Products 501 and 502 are medications EverythingAquatic ships; 601 is a fish.
function fishotel_is_ea_fulfilled_product( $product_id, $variation_id = 0 ) {
	return in_array( (int) $product_id, [ 501, 502 ], true );
}

$sent      = [ '_fishotel_ea_status' => 'sent', '_fishotel_ea_status_at' => '2026-12-16 10:15:00' ];
$med_lines = [ 9201 => [ 'Medication A', 1, 501, $sent ], 9202 => [ 'Medication B', 2, 502, $sent ], 9203 => [ 'Yellow Tang', 1, 601 ] ];
$fish_only = [ 9211 => [ 'Yellow Tang', 1, 601 ], 9212 => [ 'Royal Gramma', 2, 601 ] ];
$ea_wait   = [ '_fst_waiting_cost' => '12.50', '_fst_waiting_cost_source' => 'EverythingAquatic', '_fst_waiting_cost_date' => '2026-12-16 10:15:00', '_fst_waiting_cost_by' => 1 ];
$orders    = [
	7201 => new WC_Order( 7201, $med_lines, [ 'shipping' => '25.00' ] ),
	7202 => new WC_Order( 7202, $med_lines, [ 'shipping' => '25.00' ] + $ea_wait ),
	7203 => new WC_Order( 7203, $fish_only, [ 'shipping' => '45.00' ] ),
	7204 => new WC_Order( 7204, $fish_only, [ 'shipping' => '45.00', '_fst_waiting_cost' => '9.75', '_fst_waiting_cost_source' => '', '_fst_waiting_cost_date' => '2026-12-15 16:40:00', '_fst_waiting_cost_by' => 1 ] ),
	7205 => new WC_Order( 7205, $med_lines, [ 'shipping' => '0.00', '_fst_ship_mode' => 'local' ] ),
	7206 => new WC_Order( 7206, $med_lines, [ 'shipping' => '0.00', '_fst_ship_mode' => 'with_order', '_fst_ship_with_order' => 7203 ] ),
	7207 => new WC_Order( 7207, $med_lines, [ 'shipping' => '25.00' ] ),
	7208 => new WC_Order( 7208, $med_lines, [ 'shipping' => '25.00' ] + $ea_wait ),
	7209 => new WC_Order( 7209, $med_lines, [ 'shipping' => '25.00', '_fst_waiting_cost' => '6.00', '_fst_waiting_cost_source' => 'EverythingAquatic', '_fst_waiting_cost_date' => '2026-12-16 11:00:00', '_fst_waiting_cost_by' => 1 ] ),
	7210 => new WC_Order( 7210, [ 9221 => [ 'Reef Sticker', 1, 601 ] ], [ 'shipping' => '1.00' ] ),
	7301 => new WC_Order( 7301, [ 9301 => [ 'Medication A', 1, 501 ] ], [ 'shipping' => '25.00', '_fishotel_fulfilled_by_order' => 7300 ] ),
	7302 => new WC_Order( 7302, [ 9302 => [ 'Firefish Goby', 1, 601 ] ], [ 'shipping' => '25.00', '_fishotel_fulfilled_by_order' => 7300 ] ),
	7300 => new WC_Order( 7300, [], [ 'sources' => [ 7301, 7302 ], '_fst_waiting_cost' => '4.25', '_fst_waiting_cost_source' => 'EverythingAquatic', '_fst_waiting_cost_date' => '2026-12-14 09:00:00', '_fst_waiting_cost_by' => 1 ] ),
	// Round 2: a cost waiting where it cannot be used, and a combined order with a box.
	7212 => new WC_Order( 7212, $med_lines, [ 'shipping' => '0.00', 'theme_pickup' => 1 ] + $ea_wait ),
	7213 => new WC_Order( 7213, $med_lines, [ 'shipping' => '0.00', 'theme_pickup' => 1 ] ),
	7214 => new WC_Order( 7214, $med_lines, [ 'shipping' => '0.00', '_fst_ship_mode' => 'with_order', '_fst_ship_with_order' => 7203 ] + $ea_wait ),
	7215 => new WC_Order( 7215, [ 9231 => [ 'Reef Sticker', 1, 601 ] ], [ 'shipping' => '1.00' ] + $ea_wait ),
	7311 => new WC_Order( 7311, [ 9311 => [ 'Medication A', 1, 501 ] ], [ 'shipping' => '25.00', '_fishotel_fulfilled_by_order' => 7310 ] ),
	7312 => new WC_Order( 7312, [ 9312 => [ 'Firefish Goby', 1, 601 ] ], [ 'shipping' => '25.00', '_fishotel_fulfilled_by_order' => 7310 ] ),
	7310 => new WC_Order( 7310, [], [ 'sources' => [ 7311, 7312 ], '_fst_waiting_cost' => '4.25', '_fst_waiting_cost_source' => 'EverythingAquatic', '_fst_waiting_cost_date' => '2026-12-14 09:00:00', '_fst_waiting_cost_by' => 1 ] ),
];
// The theme's own local pickup (FisHotel_Theme_Pickup, theme 1.33.0), only in its scenes.
if ( in_array( $opts['scene'], [ 'pickup', 'pickup-saved' ], true ) ) {
	class FisHotel_Theme_Pickup {
		public static function box_view( $order ) {
			if ( ! $order instanceof WC_Order || ! $order->get_meta( 'theme_pickup' ) ) {
				return null;
			}
			return [ 'date' => '', 'day_text' => 'Pickup day: not chosen yet — set it in the date box.', 'button' => true, 'open' => true, 'unpaid' => false, 'nonce' => 'nonce' ];
		}
	}
}
const SCENES = [ 'ea' => 7201, 'ea-saved' => 7202, 'plain' => 7203, 'plain-saved' => 7204, 'local' => 7205, 'with' => 7206, 'done' => 7207, 'done-saved' => 7208, 'split' => 7209, 'letters' => 7210, 'combined' => 7300, 'pickup-saved' => 7212, 'pickup' => 7213, 'with-saved' => 7214, 'letters-saved' => 7215, 'combined-box' => 7310 ];

function wc_get_order( $id ) {
	global $orders;
	return isset( $orders[ (int) $id ] ) ? $orders[ (int) $id ] : false;
}
function fishotel_is_fulfillment( $order ) { return [] !== fishotel_fulfillment_get_sources( $order ); }
function fishotel_fulfillment_get_sources( $order ) {
	$sources = $order->get_meta( 'sources' );
	return is_array( $sources ) ? $sources : [];
}

// ShipTracker: 1.10.1 (old) or 1.10.2 (new) — the same apart from the waiting cost.
class FST_Settings {
	public static function get_standard_boxes() {
		return [ [ 'name' => 'Cube 12', 'length' => '12', 'width' => '12', 'height' => '12', 'dims' => '12x12x12', 'foam_cost' => '1.80', 'paper_cost' => '0.40' ] ];
	}
	public static function get_label_sources() {
		$lists = [
			'ea'     => [ 'Partner A', 'EverythingAquatic' ],
			'spaced' => [ 'Partner A', 'everything Aquatic' ],
			'plain'  => [ 'Partner A', 'Partner B' ],
			'none'   => [],
		];
		return $lists[ $GLOBALS['opts']['sources'] ];
	}
}
class FST_Shipment {
	/** @var array[] id => [ order id, tracking number, item ids, box size, label cost, source ] */
	const ROWS = [
		87 => [ 7207, '1ZTEST0000000087', [ 9201, 9202, 9203 ], null, null, null ],
		89 => [ 7208, '1ZTEST0000000089', [ 9201, 9202, 9203 ], null, null, null ],
		88 => [ 7209, '1ZTEST0000000088', [ 9201, 9203 ], null, '14.20', 'EverythingAquatic' ],
		93 => [ 7210, 'TESTLETTER0000000093', [ 9221 ], null, null, null, 'usps_letter' ],
		94 => [ 7215, 'TESTLETTER0000000094', [ 9231 ], null, null, null, 'usps_letter' ],
		95 => [ 7311, '1ZTEST0000000095', [ 9311 ], null, null, null ],
		96 => [ 7212, '1ZTEST0000000096', [ 9203 ], null, null, null ],
	];
	public static function get_by_order( $order_id ) {
		$rows = [];
		foreach ( self::ROWS as $id => $r ) {
			if ( $r[0] === (int) $order_id ) {
				$rows[] = (object) [ 'id' => $id, 'order_id' => $r[0], 'tracking_number' => $r[1], 'line_item_ids' => $r[2], 'status' => 'in_transit', 'carrier' => isset( $r[6] ) ? $r[6] : 'ups' ];
			}
		}
		return $rows;
	}
	public static function get_order_boxes( $order_ids ) {
		$boxes = [];
		foreach ( self::ROWS as $id => $r ) {
			if ( ! isset( $r[6] ) && in_array( $r[0], array_map( 'intval', (array) $order_ids ), true ) ) {
				$boxes[] = [
					'tracking_number' => $r[1], 'label_cost' => $r[4], 'box_weight' => null, 'box_dims' => $r[3], 'label_source' => $r[5],
					'shared_box' => false, 'order_ids' => [ $r[0] ], 'shipment_ids' => [ $id ], 'materials' => null, 'materials_total' => null, 'total_cost' => $r[4],
				];
			}
		}
		return $boxes;
	}
	public static function get_box_cost( $tracking_number ) { return null; }
}
class FST_Letters {
	public static function get_by_shipment( $shipment_id ) {
		return in_array( (int) $shipment_id, [ 93, 94 ], true ) ? (object) [ 'id' => 500 + (int) $shipment_id, 'shipment_id' => (int) $shipment_id, 'contents' => 'sticker', 'state' => 'active', 'mailed_at' => '2026-12-15 09:00:00' ] : null;
	}
}
class FST_Carrier {
	public static function get_status_color( $status ) { return '#2271b1'; }
	public static function get_status_label( $status ) { return 'In Transit'; }
}
if ( 'new' === $opts['st'] ) {
	class FST_Order {
		public function set_ship_mode( $order_id, array $args ) { return []; }
		public function set_waiting_cost( $order_id, array $args ) { return []; }
	}
	class FST_Waiting_Cost {
		public static function describe( $order ) {
			if ( ! is_object( $order ) ) {
				$order = wc_get_order( $order );
			}
			$cost = $order ? (string) $order->get_meta( '_fst_waiting_cost' ) : '';
			if ( '' === $cost ) {
				return null;
			}
			$source = (string) $order->get_meta( '_fst_waiting_cost_source' );
			$date   = (string) $order->get_meta( '_fst_waiting_cost_date' );
			return [ 'label_cost' => $cost, 'label_source' => '' === $source ? null : $source, 'date' => '' === $date ? null : $date, 'by' => (int) $order->get_meta( '_fst_waiting_cost_by' ) ];
		}
	}
} else {
	class FST_Order {
		public function set_ship_mode( $order_id, array $args ) { return []; }
	}
}
class FST_Ship_Mode {
	public static function describe( $order ) {
		$mode = (string) $order->get_meta( '_fst_ship_mode' );
		$with = (int) $order->get_meta( '_fst_ship_with_order' );
		return [ 'mode' => '' === $mode ? 'label' : $mode, 'with_order_id' => $with ? $with : null, 'with_order_number' => $with ? (string) $with : null, 'date' => null, 'materials' => null, 'materials_total' => null ];
	}
	public static function get_riders_of( $order_id ) { return []; }
	public static function host_order_ids( $order ) { return [ $order->get_id() ]; }
}
class FST_Supplies {
	const SUPPLIES = [
		[ 'id' => 3, 'name' => 'Fish bag', 'unit' => 'each', 'counted' => true, 'role' => 'fish_bag', 'box_name' => '', 'price_each' => '0.1100', 'on_hand' => '412.00', 'recount_needed' => false, 'low' => false ],
	];
	public static function get_supplies() { return self::SUPPLIES; }
	public static function order_pack_action( $order ) { return ''; }
	public static function get_box_materials( $tracking_number ) { return null; }
	public static function fish_count( $order, $item_ids = null ) {
		$count = 0;
		foreach ( $order instanceof WC_Order ? $order->get_items() : [] as $item_id => $item ) {
			if ( null === $item_ids || in_array( (int) $item_id, array_map( 'intval', $item_ids ), true ) ) {
				$count += $item->get_quantity();
			}
		}
		return $count;
	}
	public static function get_default_materials( $fish_count, $action ) {
		return [ 'boxes' => [ [ 'name' => 'Cube 12', 'dims' => '12x12x12', 'materials' => [ 'lines' => [], 'foam_cost' => '1.80', 'paper_cost' => '0.40' ] ] ], 'custom' => [ 'lines' => [], 'foam_cost' => '0.00', 'paper_cost' => '0.00' ] ];
	}
}

if ( ! isset( SCENES[ $opts['scene'] ] ) ) {
	fwrite( STDERR, "unknown scene\n" );
	exit( 2 );
}

if ( file_exists( FISHOTEL_THEME_DIR . '/inc/us-dates.php' ) ) {
	require_once FISHOTEL_THEME_DIR . '/inc/us-dates.php';
}
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-shipment-cost.php';
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-packing-prefill.php';
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-shipments-metabox.php';

FisHotel_Shipments_Metabox::render( $orders[ SCENES[ $opts['scene'] ] ] );
