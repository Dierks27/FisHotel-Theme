<?php
/**
 * The age under a supplier (EverythingAquatic) line's status (theme 1.36.2,
 * round 2). `_fishotel_ea_status_at` is stored with current_time( 'mysql' ):
 * the shop's own clock, with no zone written down. It is read as shop time
 * (wp_timezone()) before human_time_diff(), so a status changed a moment ago
 * reads "just now" / seconds, not "6 hours" in Chicago or "9 hours" ahead in
 * Tokyo. The stored values are not changed: a value written before this fix
 * is read the same way.
 *
 *   php tests/ea-status-time-test.php
 *
 * Loads inc/order-fulfillment/class-fishotel-shipments-metabox.php against
 * stand-ins for WordPress. No WordPress, no database. The times are invented.
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
error_reporting( E_ALL );
ini_set( 'display_errors', '1' );
date_default_timezone_set( 'UTC' ); // WordPress runs PHP on UTC.

$failures = 0;
function check( $label, $ok, $detail = '' ) {
	global $failures;
	if ( $ok ) {
		echo "  ok   $label\n";
	} else {
		$failures++;
		echo "  FAIL $label" . ( '' !== $detail ? " — $detail" : '' ) . "\n";
	}
}

// The shop's time zone, as Settings → General keeps it.
$GLOBALS['tz'] = 'UTC';
function wp_timezone() { return new DateTimeZone( $GLOBALS['tz'] ); }
function add_action() {}
function add_filter() {}

require_once dirname( __DIR__ ) . '/inc/order-fulfillment/class-fishotel-shipments-metabox.php';

$has = method_exists( 'FisHotel_Shipments_Metabox', 'ea_status_time' );
check( 'FisHotel_Shipments_Metabox::ea_status_time() exists', $has );

/** What the shop's clock read at Unix time $ts — what current_time( 'mysql' ) stored. */
function shop_clock( $ts, $tz ) {
	$d = new DateTime( '@' . $ts );
	$d->setTimezone( new DateTimeZone( $tz ) );
	return $d->format( 'Y-m-d H:i:s' );
}
/** The helper, or the old reading when it is not there (so the checks below fail, not stop). */
function read_time( $stored ) {
	if ( method_exists( 'FisHotel_Shipments_Metabox', 'ea_status_time' ) ) {
		return FisHotel_Shipments_Metabox::ea_status_time( $stored );
	}
	$secs = strtotime( $stored );
	return $secs ? $secs : null;
}

echo "A status changed just now\n";
foreach ( [ 'America/Chicago' => 'west of UTC', 'Asia/Tokyo' => 'east of UTC', 'Asia/Kolkata' => 'half an hour off', 'UTC' => 'UTC' ] as $tz => $what ) {
	$GLOBALS['tz'] = $tz;
	$now           = time();
	$read          = read_time( shop_clock( $now, $tz ) );
	check( "$tz ($what): read back as now, within a few seconds", null !== $read && abs( $read - $now ) <= 5, null === $read ? 'null' : ( ( $read - $now ) . ' s off' ) );
}

echo "\nValues written before this fix (stored the same way, read the same way)\n";
$cases = [
	[ 'America/Chicago', '2026-12-16 08:00:00', '2026-12-16 14:00:00' ],
	[ 'America/Chicago', '2026-07-01 08:00:00', '2026-07-01 13:00:00' ], // summer time
	[ 'Asia/Tokyo', '2026-12-16 23:00:00', '2026-12-16 14:00:00' ],
	[ 'Asia/Kolkata', '2026-12-16 19:30:00', '2026-12-16 14:00:00' ],
	[ '+05:00', '2026-12-16 19:00:00', '2026-12-16 14:00:00' ], // a shop set to a plain offset
	[ 'UTC', '2026-12-16 14:00:00', '2026-12-16 14:00:00' ],
];
foreach ( $cases as $case ) {
	list( $tz, $stored, $utc ) = $case;
	$GLOBALS['tz'] = $tz;
	$read          = read_time( $stored );
	$want          = strtotime( $utc . ' UTC' );
	check( "$stored in $tz is $utc UTC", $want === $read, null === $read ? 'null' : gmdate( 'Y-m-d H:i:s', $read ) . ' UTC' );
}

echo "\nNothing to read\n";
$GLOBALS['tz'] = 'America/Chicago';
foreach ( [ '', '   ', 'not a date' ] as $bad ) {
	check( '"' . $bad . '" gives null (no age is printed)', null === read_time( $bad ) );
}
check( 'a value with its own zone keeps it', strtotime( '2026-12-16 14:00:00 UTC' ) === read_time( '2026-12-16 14:00:00 UTC' ) );

echo "\nThe template reads it through the helper\n";
$tpl = (string) file_get_contents( dirname( __DIR__ ) . '/inc/order-fulfillment/templates/shipments-metabox.php' );
check( 'the age is FisHotel_Shipments_Metabox::ea_status_time( $ts )', false !== strpos( $tpl, '$secs = FisHotel_Shipments_Metabox::ea_status_time( $ts );' ) );
check( 'no strtotime( $ts ) left', false === strpos( $tpl, 'strtotime( $ts )' ) );
check( 'the stored value is not rewritten anywhere (still current_time( \'mysql\' ))', 2 === substr_count( (string) file_get_contents( dirname( __DIR__ ) . '/inc/order-fulfillment/class-fishotel-ea-status.php' ), "self::META_STATUS_AT, current_time( 'mysql' )" ) );

echo "\n" . ( $failures ? "$failures FAILED\n" : "all passed\n" );
exit( $failures ? 1 : 0 );
