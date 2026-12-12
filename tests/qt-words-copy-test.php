<?php
/**
 * The quarantine words customers read in the theme's own copy (theme
 * 1.35.0, the plain-words pass): a customer reads two quarantine words,
 * Received and Finished QT (the owner: "we change that 'Ready to Ship' to
 * simply 'Finished QT'. Then we will only have two dates"), never "Ready to
 * ship", "checked in", "cleared" or "release". Reads the template files as
 * text: no WordPress, no database.
 *
 *   php tests/qt-words-copy-test.php
 *
 * Copy the owner saved in Theme Settings or wrote in a page is not the
 * theme's and is not checked here.
 *
 * @package FisHotel
 */

$theme  = dirname( __DIR__ );
$failed = 0;
$count  = 0;

function qtw_check( $label, $ok ) {
	global $failed, $count;
	$count++;
	if ( $ok ) {
		echo "  ok  $label\n";
	} else {
		$failed++;
		echo "  FAIL $label\n";
	}
}

function qtw_src( $rel ) {
	$f = dirname( __DIR__ ) . '/' . $rel;
	return is_file( $f ) ? (string) file_get_contents( $f ) : '';
}

// Each file, and the old words that must not be in what it prints.
$files = [
	'footer.php'                             => '/checked in|cleared/i',
	'inc/medication-store/listing-rules.php' => '/Every fish checked in|and cleared before|ready to ship before/i',
	'inc/hotel-journal.php'                  => "/'label'\s*=>\s*'Cleared'/",
	'woocommerce/cart/cart.php'              => "/esc_html_e\(\s*'Checked In'/",
	'front-page.php'                         => '/>Check-In<|and cleared before|ready to ship only/i',
	'inc/account-relabels.php'               => '/checked in/i',
	'assets/js/scheduler/qt-scheduler.js'    => '/fish cleared/i',
	'inc/admin-settings.php'                 => '/no released dates|No fish checked in|check-in to check-out|anyone checks in|release date passes|\'Check-In\'/i',
];
foreach ( $files as $rel => $old ) {
	$src = qtw_src( $rel );
	qtw_check( "$rel is there", '' !== $src );
	qtw_check( "$rel: none of the old words", '' !== $src && ! preg_match( $old, $src ) );
}

// Review of the two days (nit): the cart card's eyebrow said "Your Reservations" right under the page title
// "Your Reservations". It now names what the card lists, "Items", over "Price · Qty · Total".
qtw_check( 'the cart card\'s eyebrow is "Items", not a second "Your Reservations"', false !== strpos( qtw_src( 'woocommerce/cart/cart.php' ), "<span class=\"fh-cart-card__eyebrow\"><?php esc_html_e( 'Items', 'fishotel' ); ?></span>" ) && false === strpos( qtw_src( 'woocommerce/cart/cart.php' ), "esc_html_e( 'Your Reservations'" ) );
qtw_check( 'the Hotel Journal entry type reads "Finished QT"', false !== strpos( qtw_src( 'inc/hotel-journal.php' ), "'label' => 'Finished QT'" ) );
qtw_check( 'the protocol lines\' description names Systems', false !== strpos( qtw_src( 'inc/admin-settings.php' ), 'These two lines show on a fish page when Systems has no quarantine dates for that fish.' ) );
qtw_check( 'the protocol lines\' description (staff) says what customers see instead: Received and Finished QT, the ready-to-ship day', false !== strpos( qtw_src( 'inc/admin-settings.php' ), 'When it has them, customers see Received and Finished QT instead; Finished QT is the day the fish is ready to ship, not the day it moved into the Clean Room.' ) );
qtw_check( 'the first quarantine stage is "Received"', 1 === preg_match( "/'label'\s*=>\s*'Received',\s*'sublabel'\s*=>\s*'Upon Receiving the Fish'/", qtw_src( 'inc/admin-settings.php' ) ) );
qtw_check( 'the home page\'s first stage card is "Received"', false !== strpos( qtw_src( 'front-page.php' ), '<h3 class="fh-stage-card__title">Received</h3>' ) );
qtw_check( 'the medication pages\' footer line: Received words, no "ready to ship", no treatment word (QT is one)', false !== strpos( qtw_src( 'inc/medication-store/listing-rules.php' ), "const FOOTER_TAGLINE_MED = 'Premium saltwater fish. Every fish received and observed before it ever reaches your tank.';" ) );
qtw_check( 'the home page: a fish ships only once it has finished QT (no "ready to ship")', false !== strpos( qtw_src( 'front-page.php' ), 'monitored daily and treated proactively, and it ships only once it has finished QT.' ) );
qtw_check( 'the footer fallback is the same line as the medication rules\' one', false !== strpos( qtw_src( 'footer.php' ), 'Every fish received, observed, treated, and finished QT before it ever reaches your tank.' ) );

echo "\n" . ( $failed ? "$failed FAILED" : "All $count checks passed" ) . "\n";
exit( $failed ? 1 : 0 );
