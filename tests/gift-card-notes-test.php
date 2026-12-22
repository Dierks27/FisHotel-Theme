<?php
/**
 * What staff read about a gift card (theme v1.36.3): order notes and log
 * lines name a card by the last four characters of its code. Runs the real
 * fishotel_gc_restore_on_payment_failure() of inc/gift-card-checkout.php
 * against small stand-ins for WordPress, WooCommerce and the Gift Cards
 * plugin, then reads the theme's source for other places that print a code.
 * No WordPress, no database.
 *
 *   php tests/gift-card-notes-test.php
 *
 * Orders, amounts and codes here are invented.
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}
error_reporting( E_ALL );
define( 'ABSPATH', __DIR__ );

$failures = 0;
function check( $label, $ok, $detail = '' ) {
	global $failures;
	if ( $ok ) {
		echo "  ok   {$label}\n";
	} else {
		$failures++;
		echo "  FAIL {$label}" . ( '' !== (string) $detail ? ' — ' . $detail : '' ) . "\n";
	}
}

function add_action( $hook, $cb, $prio = 10, $args = 1 ) {}
function apply_filters( $hook, $value ) { return $value; }
function __( $text, $domain = '' ) { return $text; }
function number_format_i18n( $n, $d = 0 ) { return number_format( $n, $d ); }

class WC_Order {
	public $notes = [];
	public function get_date_paid() { return null; }
	public function get_meta( $key ) { return ''; }
	public function add_order_note( $note ) { $this->notes[] = $note; }
}
$t_orders = [ 7001 => new WC_Order(), 7002 => new WC_Order() ];
function wc_get_order( $id ) { return $GLOBALS['t_orders'][ $id ]; }

class T_Logger {
	public $lines = [];
	public function warning( $line, $context = [] ) { $this->lines[] = $line . ' ' . json_encode( $context ); }
}
$t_log = new T_Logger();
function wc_get_logger() { return $GLOBALS['t_log']; }

$t_codes    = [ 1 => 'TEST-AAAA-BBBB-WXYZ', 2 => 'TEST-CCCC-DDDD-9876', 3 => 'QRST' ];
$t_credited = [];
class WC_GC_Gift_Card {
	private $id;
	public function __construct( $id ) { $this->id = $id; }
	public function get_id() { return $this->id; }
	public function get_code() { return $GLOBALS['t_codes'][ $this->id ]; }
	public function credit( $amount, $order, $save ) {
		$GLOBALS['t_credited'][] = [ $this->id, $amount ];
		return true;
	}
}

class T_WPDB {
	public $prefix = 'wp_';
	public $rows   = [];
	public function prepare( $sql, ...$args ) { return $sql; }
	public function get_var( $sql ) { return 'wp_woocommerce_gc_activity'; }
	public function get_results( $sql ) { return $this->rows; }
}
$wpdb = new T_WPDB();

require dirname( __DIR__ ) . '/inc/gift-card-checkout.php';

echo "A debit that is put back\n";
$wpdb->rows = [ (object) [ 'gc_id' => 1, 'total_amount' => '12.50' ], (object) [ 'gc_id' => 2, 'total_amount' => '3.00' ] ];
fishotel_gc_restore_on_payment_failure( 7001, 'pending', 'failed' );
$notes = $t_orders[7001]->notes;
check( 'both amounts go back, as before', [ [ 1, 12.5 ], [ 2, 3.0 ] ] === $t_credited, json_encode( $t_credited ) );
check( 'one note and one log line per card', 2 === count( $notes ) && 2 === count( $t_log->lines ) );
foreach ( [ 'the order note' => $notes, 'the log line' => $t_log->lines ] as $what => $texts ) {
	$all = implode( "\n", $texts );
	check( "$what: no full code, and no more of it than its end", 0 === preg_match( '/TEST|AAAA|BBBB|CCCC|DDDD/', $all ), $all );
	check( "$what: the last four characters", false !== strpos( $texts[0], '…WXYZ' ) && false !== strpos( $texts[1], '…9876' ), $all );
}
check( 'the note still says the amount and the two statuses', false !== strpos( $notes[0], 'reversed $12.50 debit on gift card …WXYZ (order transitioned pending → failed without payment)' ), $notes[0] );
check( 'the log line still names the order', false !== strpos( $t_log->lines[0], 'order #7001 (pending → failed, code …WXYZ)' ), $t_log->lines[0] );

$wpdb->rows = [ (object) [ 'gc_id' => 3, 'total_amount' => '1.00' ] ];
fishotel_gc_restore_on_payment_failure( 7002, 'pending', 'cancelled' );
check( 'a code of four characters or fewer is not shown at all', false === strpos( $t_orders[7002]->notes[0] . $t_log->lines[2], 'QRST' ) );

echo "The helper\n";
if ( function_exists( 'fishotel_giftcard_code_tail' ) ) {
	check( 'the last four', '…WXYZ' === fishotel_giftcard_code_tail( ' TEST-AAAA-BBBB-WXYZ ' ) );
	check( 'short or empty', '…' === fishotel_giftcard_code_tail( 'QRST' ) && '…' === fishotel_giftcard_code_tail( '' ) && '…' === fishotel_giftcard_code_tail( null ) );
} else {
	check( 'fishotel_giftcard_code_tail() is there', false );
}

echo "The rest of the theme\n";
// A gift card's code is read with get_code(). (Coupons have a method of that
// name too; the theme calls none.) The customer's own Gift Cards page shows
// it whole; anywhere else it goes through the helper.
$own_page = [ 'inc/giftcards-account.php', 'woocommerce/myaccount/giftcards.php' ];
$root     = dirname( __DIR__ );
$plain    = [];
$read     = 0;
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	$rel = str_replace( '\\', '/', substr( $file->getPathname(), strlen( $root ) + 1 ) );
	if ( '.php' !== substr( $rel, -4 ) || preg_match( '#^(vendor|tests|node_modules|\.git)/#', $rel ) || in_array( $rel, $own_page, true ) ) {
		continue;
	}
	$read++;
	$src = preg_replace( '/fishotel_giftcard_code_tail\(\s*\$\w+->get_code\(\)\s*\)/', '', (string) file_get_contents( $file->getPathname() ) );
	if ( preg_match( '/->\s*get_code\s*\(/', $src ) ) {
		$plain[] = $rel;
	}
}
check( "no other file prints a whole code ($read files read)", $read > 100 && [] === $plain, implode( ', ', $plain ) );

echo $failures ? "\n{$failures} failed.\n" : "\nAll passed.\n";
exit( $failures ? 1 : 0 );
