<?php
/**
 * The theme's version is the same in style.css (what WordPress and the
 * updater read) and in FISHOTEL_THEME_VERSION (the ?ver= on the theme's own
 * CSS and JS, so browsers fetch fresh files after an update).
 *
 *   php tests/version-test.php
 *
 * Reads the source. CLI only.
 *
 * @package FisHotel
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
$root     = dirname( __DIR__ );
$failures = 0;
function check( $label, $ok, $detail = '' ) {
	global $failures;
	if ( $ok ) {
		echo "  ok   {$label}\n";
	} else {
		$failures++;
		echo "  FAIL {$label}" . ( '' !== $detail ? ' — ' . $detail : '' ) . "\n";
	}
}

$css = (string) file_get_contents( $root . '/style.css' );
$fn  = (string) file_get_contents( $root . '/functions.php' );
$header   = preg_match( '/^Version:\s*(\S+)\s*$/m', $css, $m ) ? $m[1] : '';
$constant = preg_match( "/^define\(\s*'FISHOTEL_THEME_VERSION',\s*'([^']+)'\s*\);/m", $fn, $m ) ? $m[1] : '';
check( 'style.css has a Version line', '' !== $header );
check( 'functions.php defines FISHOTEL_THEME_VERSION on a live line', '' !== $constant );
check( 'style.css Version equals FISHOTEL_THEME_VERSION', '' !== $header && $header === $constant, "style.css {$header}, constant {$constant}" );
check( 'the version is MAJOR.MINOR.PATCH', 1 === preg_match( '/^\d+\.\d+\.\d+$/', $header ), $header );

echo $failures ? "\n{$failures} failed.\n" : "\nAll passed.\n";
exit( $failures ? 1 : 0 );
