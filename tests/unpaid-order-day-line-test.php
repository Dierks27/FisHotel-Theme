<?php
/**
 * My Account → an order that is not paid yet and whose delivery day has
 * passed (theme v1.34.1, with Batch Manager 10.40.1). No WordPress, no database.
 *
 *   php tests/unpaid-order-day-line-test.php
 *
 * The Batch plugin's pay page now gives such an order a new delivery day
 * before the payment is taken. The order's own page in My Account used to
 * show the passed day as "Your Reserved Delivery Date" with "Date changes
 * are no longer available for this order". It now says, under the day, that
 * the day has passed and that a new one comes with the payment — only for
 * an order that still waits for its payment, only when the day has really
 * passed, and only while the Batch plugin that asks on the pay page is there.
 *
 * Covers inc/customer/shipping-days-helper.php: fishotel_unpaid_order_day_line()
 * and that woocommerce/myaccount/view-order.php prints it.
 *
 * Every order and day here is invented.
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
error_reporting( E_ALL );
ini_set( 'display_errors', '1' );

$failures = 0;
function check( $label, $ok, $detail = '' ) {
	global $failures;
	if ( $ok ) {
		echo "  ok   $label\n";
	} else {
		$failures++;
		echo "  FAIL $label" . ( '' !== (string) $detail ? " — $detail" : '' ) . "\n";
	}
}
function same( $label, $want, $got ) {
	check( $label, $want === $got, 'want ' . json_encode( $want ) . ' got ' . json_encode( $got ) );
}

function __( $s, $domain = null ) { return $s; }
function _n( $one, $many, $n, $domain = null ) { return 1 === (int) $n ? $one : $many; }
function get_option( $name, $default = false ) { return $default; }
function wp_timezone() { return new DateTimeZone( 'America/Chicago' ); }

class WC_Order {
	public $status; public $day; public $total = 84.00;
	public function __construct( $status, $day ) { $this->status = $status; $this->day = $day; }
	public function needs_payment() { return in_array( $this->status, [ 'pending', 'failed' ], true ) && $this->total > 0; }
	public function get_meta( $key, $single = true ) { return '_fishotel_shipping_date' === $key ? $this->day : ''; }
}

$theme = dirname( __DIR__ );
require $theme . '/inc/customer/shipping-days-helper.php';

const LINE  = 'This day has passed. You will get a new delivery day when you pay.';
const TODAY = '2026-12-01';
function line( $status, $day ) {
	return function_exists( 'fishotel_unpaid_order_day_line' ) ? fishotel_unpaid_order_day_line( new WC_Order( $status, $day ), TODAY ) : '(no such function)';
}

echo "Without the Batch plugin that asks on the pay page, nothing is promised\n";
same( 'unpaid, day passed, old Batch', '', line( 'pending', '2026-11-24' ) );

// A second run of this file: the Batch plugin can say what its pay page will do about the day.
if ( getenv( 'FH_T_PAY_PAGE_ASKS' ) ) {
	class FisHotel_Pay_Day {
		public static $ask      = '';
		public static $stranger = false;
		public static function state( $order ) { return [ 'ask' => self::$ask, 'day' => '', 'join_day' => '', 'stranger' => self::$stranger ]; }
	}
	echo "\nThe day has not passed, but the pay page will ask for a new one\n";
	FisHotel_Pay_Day::$ask = 'unavailable';
	same( 'the order\'s page says so', 'This day is no longer available. You will get a new delivery day when you pay.', line( 'pending', '2026-12-02' ) );
	FisHotel_Pay_Day::$stranger = true;
	same( 'nothing for anybody but the order\'s own customer', '', line( 'pending', '2026-12-02' ) );
	FisHotel_Pay_Day::$stranger = false;
	FisHotel_Pay_Day::$ask      = '';
	same( 'nothing when the pay page will not ask', '', line( 'pending', '2026-12-08' ) );
	same( 'a passed day keeps its own sentence', LINE, line( 'pending', '2026-11-24' ) );
	echo "\n" . ( $failures ? "FAILED: $failures" : 'all passed' ) . "\n";
	exit( $failures ? 1 : 0 );
}

// Batch Manager 10.40.1 arrives (declared inside an if, so PHP does not define it before this line runs).
if ( ! class_exists( 'FisHotel_Pay_Day' ) ) {
	class FisHotel_Pay_Day {}
}

echo "\nWith it (today is Tuesday, December 1, 2026)\n";
same( 'unpaid order, day passed a week ago', LINE, line( 'pending', '2026-11-24' ) );
same( 'failed order, day was yesterday', LINE, line( 'failed', '2026-11-30' ) );
same( 'unpaid order for today: not passed', '', line( 'pending', '2026-12-01' ) );
same( 'unpaid order for next week', '', line( 'pending', '2026-12-08' ) );
same( 'unpaid order with no day', '', line( 'pending', '' ) );
same( 'unpaid order with a day that cannot be read', '', line( 'pending', 'soon' ) );
foreach ( [ 'processing', 'on-hold', 'completed', 'cancelled', 'refunded' ] as $status ) {
	same( "a {$status} order with a passed day says nothing new", '', line( $status, '2026-11-24' ) );
}
check( 'something that is not an order', function_exists( 'fishotel_unpaid_order_day_line' ) && '' === fishotel_unpaid_order_day_line( null, TODAY ) );
check( 'with no day handed in, today is the shop\'s own calendar day', function_exists( 'fishotel_unpaid_order_day_line' ) && LINE === fishotel_unpaid_order_day_line( new WC_Order( 'pending', '2020-01-07' ) ) && '' === fishotel_unpaid_order_day_line( new WC_Order( 'pending', '2999-01-05' ) ) );

echo "\nA day that has not passed but that the pay page will ask to replace\n";
$out = [];
$rc  = 0;
exec( 'FH_T_PAY_PAGE_ASKS=1 ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' 2>&1', $out, $rc );
check( 'the order\'s page says a new day will be asked for (this file run again with a pay page that asks)', 0 === $rc && false !== strpos( implode( "\n", $out ), 'the order\'s page says so' ), implode( "\n", array_slice( $out, -6 ) ) );

echo "\nThe order's page in My Account\n";
$view = (string) file_get_contents( $theme . '/woocommerce/myaccount/view-order.php' );
check( 'asks for the line', false !== strpos( $view, 'fishotel_unpaid_order_day_line( $order )' ) );
check( 'prints it escaped', (bool) preg_match( '/echo esc_html\(\s*\$unpaid_day_line\s*\)/', $view ) );
$at_line   = strpos( $view, '$unpaid_day_line )' );
$at_locked = strpos( $view, "Date changes are no longer available for this order." );
check( 'in place of "Date changes are no longer available", not beside it', false !== $at_line && false !== $at_locked && (bool) preg_match( '/if \( \'\' !== \$unpaid_day_line \) :.*?elseif \( \$can_change \) :/s', $view ) );

echo "\n" . ( $failures ? "FAILED: $failures" : 'all passed' ) . "\n";
exit( $failures ? 1 : 0 );
