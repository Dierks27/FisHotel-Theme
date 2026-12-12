<?php
/**
 * No "release" / "released" in anything the theme prints (theme 1.36.0, the
 * words for tonight's update): buttons, notes, messages and page text, for
 * staff and customers alike. Reads every PHP file of the theme outside
 * vendor/ and tests/ as PHP tokens and looks only at what can be printed —
 * quoted strings and the HTML between PHP tags — not at comments or code
 * names. No WordPress, no database.
 *
 *   php tests/release-words-test.php
 *
 * Allowed on purpose (they are never shown to a person):
 *   - the answer word 'released' that FisHotel Tools sends and qt-record.php
 *     reads (a stored state, not page text);
 *   - the coming-soon.php pattern that hides an old "release-date" class.
 *
 * @package FisHotel
 */

$theme  = dirname( __DIR__ );
$failed = 0;
$count  = 0;

function rw_check( $label, $ok ) {
	global $failed, $count;
	$count++;
	if ( $ok ) {
		echo "  ok  $label\n";
	} else {
		$failed++;
		echo "  FAIL $label\n";
	}
}

function rw_src( $rel ) {
	$f = dirname( __DIR__ ) . '/' . $rel;
	return is_file( $f ) ? (string) file_get_contents( $f ) : '';
}

$allowed = [
	"inc/qt-record.php\t'released'",
	"inc/coming-soon.php\t'/coming[\\s_-]?soon|notify[\\s_-]?me|arrival[\\s_-]?panel|cs[\\s_-]?(countdown|ribbon|badge|notify|panel)|release[\\s_-]?date|fhmisc|fh[\\s_-]?cs/i'",
];

$hits  = [];
$files = 0;
$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $theme, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	$path = $file->getPathname();
	$rel  = str_replace( '\\', '/', substr( $path, strlen( $theme ) + 1 ) );
	if ( '.php' !== substr( $rel, -4 ) || preg_match( '#^(vendor|tests|node_modules|\.git)/#', $rel ) ) {
		continue;
	}
	$files++;
	foreach ( token_get_all( (string) file_get_contents( $path ) ) as $tok ) {
		if ( ! is_array( $tok ) || ! in_array( $tok[0], [ T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ], true ) ) {
			continue;
		}
		if ( ! preg_match( '/\breleas(e|ed|es|ing)\b/i', $tok[1] ) ) {
			continue;
		}
		if ( in_array( $rel . "\t" . $tok[1], $allowed, true ) ) {
			continue;
		}
		$hits[] = $rel . ':' . $tok[2] . '  ' . substr( preg_replace( '/\s+/', ' ', trim( $tok[1] ) ), 0, 140 );
	}
}

rw_check( "read the theme's PHP files ($files)", $files > 100 );
rw_check( 'no printed text says "release" or "released"' . ( $hits ? ":\n         " . implode( "\n         ", $hits ) : '' ), ! $hits );

// The three lines that said it, and what they say now.
$ff = rw_src( 'inc/order-fulfillment/class-fishotel-order-fulfillment.php' );
rw_check( 'a fulfillment order\'s Combine box names the Delete Fulfillment button', false !== strpos( $ff, "'This is a fulfillment order. To put its orders back on their own, press Delete Fulfillment in the Fulfillment box.'" ) );
rw_check( 'that Delete Fulfillment button is still called so', false !== strpos( rw_src( 'inc/order-fulfillment/class-fishotel-fulfillment.php' ), "esc_html_e( 'Delete Fulfillment', 'fishotel' )" ) );
$gc = rw_src( 'inc/gift-card-checkout.php' );
rw_check( 'the gift-card safeguard note says "before taking it off hold"', false !== strpos( $gc, 'was reflected in the gateway charge before taking the order off hold.' ) );
rw_check( 'the gift-card safeguard note keeps its three amounts', false !== strpos( $gc, 'payment gateway captured %1$s but the order total is %2$s (difference %3$s).' ) );
rw_check( 'the compatibility report says "next matrix update"', false !== strpos( rw_src( 'inc/compatibility-guide-backfill.php' ), 'Use this list to decide whether to add new categories in the next matrix update.' ) );

echo "\n" . ( $failed ? "$failed FAILED" : "All $count checks passed" ) . "\n";
exit( $failed ? 1 : 0 );
