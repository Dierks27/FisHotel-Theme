<?php
/**
 * My Account → Gift Cards (theme v1.36.3): the "Unclaimed Gift Cards" list
 * and its Redeem link are for the cards this account bought; a card received
 * by e-mail is added with its code, in the form on the same page. Runs the
 * real inc/giftcards-account.php and the real template
 * woocommerce/myaccount/giftcards.php against small stand-ins for WordPress,
 * WooCommerce and the Gift Cards plugin. No WordPress, no database.
 *
 *   php tests/giftcards-account-test.php
 *
 * All accounts, orders, cards and codes here are invented, and "now" is a
 * fixed time (T_NOW), so no check depends on the day the test runs.
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}
error_reporting( E_ALL );
set_error_handler( function ( $no, $msg, $file, $line ) {
	throw new ErrorException( $msg, 0, $no, $file, $line );
} );

define( 'ABSPATH', __DIR__ );
define( 'T_NOW', 1700000000 );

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

/* ── WordPress ─────────────────────────────────────────────────────────── */

$GLOBALS['t_hooks'] = [];
$GLOBALS['t_user']  = null;

/** A redirect ends the request; an Error, so the theme's catch ( Exception ) never takes it. */
class T_Redirect extends Error {}

function add_action( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['t_hooks'][ $hook ][] = [ $cb, $args ]; }
function add_filter( $hook, $cb, $prio = 10, $args = 1 ) { add_action( $hook, $cb, $prio, $args ); }
function do_action( $hook, ...$args ) {
	foreach ( isset( $GLOBALS['t_hooks'][ $hook ] ) ? $GLOBALS['t_hooks'][ $hook ] : [] as $h ) {
		call_user_func_array( $h[0], array_slice( $args, 0, $h[1] ) );
	}
}
function apply_filters( $hook, $value, ...$args ) {
	foreach ( isset( $GLOBALS['t_hooks'][ $hook ] ) ? $GLOBALS['t_hooks'][ $hook ] : [] as $h ) {
		$value = call_user_func_array( $h[0], array_slice( array_merge( [ $value ], $args ), 0, $h[1] ) );
	}
	return $value;
}
function __( $text, $domain = 'default' ) { return apply_filters( 'gettext', $text, $text, $domain ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return esc_html( $s ); }
function esc_sql( $s ) { return addslashes( $s ); }
function esc_html__( $t, $d = 'default' ) { return esc_html( __( $t, $d ) ); }
function esc_attr__( $t, $d = 'default' ) { return esc_attr( __( $t, $d ) ); }
function esc_html_e( $t, $d = 'default' ) { echo esc_html__( $t, $d ); }
function esc_attr_e( $t, $d = 'default' ) { echo esc_attr__( $t, $d ); }
function wp_kses_post( $s ) { return $s; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_unslash( $v ) { return $v; }
function sanitize_text_field( $v ) { return trim( (string) $v ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $v ) ); }
function absint( $v ) { return abs( (int) $v ); }
function is_admin() { return false; }
function date_i18n( $format, $ts ) { return gmdate( $format, $ts ); }
function is_user_logged_in() { return null !== $GLOBALS['t_user']; }
function wp_get_current_user() { return $GLOBALS['t_user']; }
function add_query_arg( $a, $b, $c = null ) {
	$args = is_array( $a ) ? $a : [ $a => $b ];
	$url  = is_array( $a ) ? $b : $c;
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
}
/** Like WordPress: the nonce belongs to the action and to the account. */
function wp_create_nonce( $action ) { return substr( md5( $action . '|' . ( $GLOBALS['t_user'] ? $GLOBALS['t_user']->ID : 0 ) ), 0, 10 ); }
function wp_verify_nonce( $nonce, $action ) { return wp_create_nonce( $action ) === $nonce ? 1 : false; }
function wp_nonce_url( $url, $action, $name ) { return add_query_arg( $name, wp_create_nonce( $action ), $url ); }
/** The form's own nonce differs by account; the page comparison is about everything else. */
function wp_nonce_field( $action ) { echo '<input type="hidden" name="_wpnonce" value="form-nonce" />'; }
function wp_safe_redirect( $url ) { throw new T_Redirect( $url ); }

/* ── WooCommerce ───────────────────────────────────────────────────────── */

function wc_get_account_endpoint_url( $e ) { return 'https://shop.example.com/my-account/' . $e . '/'; }
function wc_date_format() { return 'Y-m-d'; }
function wc_price( $n ) { return '$' . number_format( (float) $n, 2 ); }
class WC_Order {
	private $customer;
	public function __construct( $customer ) { $this->customer = $customer; }
	public function get_customer_id() { return $this->customer; }
}
/** Not a WC_Order: a refund has no customer. */
class WC_Order_Refund {}
$GLOBALS['t_orders'] = [
	9001 => new WC_Order( 11 ), // Placed by the buyer's account.
	9002 => new WC_Order( 99 ), // Placed by another account.
	9003 => new WC_Order( 0 ),  // Placed without an account.
	9004 => new WC_Order_Refund(),
];
function wc_get_order( $id ) { return isset( $GLOBALS['t_orders'][ $id ] ) ? $GLOBALS['t_orders'][ $id ] : false; }

/* ── The Gift Cards plugin: only what the theme calls ──────────────────── */

$GLOBALS['t_cards']    = [];
$GLOBALS['t_redeemed'] = [];
class WC_GC_Gift_Card {
	private $id;
	private $d;
	public function __construct( $id ) {
		$this->id = isset( $GLOBALS['t_cards'][ $id ] ) ? (int) $id : 0;
		$this->d  = $this->id ? $GLOBALS['t_cards'][ $id ] : [];
	}
	public function get_id() { return $this->id; }
	public function get_code() { return $this->d['code']; }
	public function get_recipient() { return $this->d['recipient']; }
	public function get_sender_email() { return $this->d['sender_email']; }
	public function get_order_id() { return $this->d['order_id']; }
	public function get_balance() { return $this->d['balance']; }
	public function get_date_created() { return T_NOW - 86400; }
	public function get_expire_date() { return $this->d['expires']; }
	public function is_usable() {
		return $this->d['active'] && ! $this->d['redeemed_by'] && $this->d['balance'] > 0
			&& ( 0 === $this->d['expires'] || $this->d['expires'] > T_NOW );
	}
	public function redeem( $user_id ) {
		$GLOBALS['t_redeemed'][] = [ $this->id, $user_id ];
		if ( ! $this->is_usable() ) {
			throw new Exception( 'not usable' );
		}
	}
}

/** The plugin's cards table: answers the theme's three queries by their own WHERE. */
class T_WPDB {
	public $prefix = 'wp_';
	/** @var bool Hand back every row, whatever was asked (the theme's own re-check must hold). */
	public $all_rows = false;
	public $last     = '';
	public function prepare( $sql, ...$args ) {
		foreach ( $args as $a ) {
			$sql = preg_replace( '/%[sd]/', "'" . addslashes( (string) $a ) . "'", $sql, 1 );
		}
		return $sql;
	}
	public function get_var( $sql ) {
		return false !== strpos( $sql, "'wp_woocommerce_gc_cards'" ) ? 'wp_woocommerce_gc_cards' : null;
	}
	public function get_col( $sql ) {
		if ( 0 === strpos( $sql, 'SHOW COLUMNS' ) ) {
			return [ 'id', 'code', 'order_id', 'recipient', 'sender_email', 'redeemed_by', 'remaining' ];
		}
		$this->last = $sql;
		$ids        = [];
		foreach ( $GLOBALS['t_cards'] as $id => $c ) {
			$hit = $this->all_rows;
			foreach ( [ 'recipient', 'sender_email' ] as $col ) {
				// As MySQL's usual collation: capitals make no difference.
				if ( preg_match( '/\b' . $col . " = '([^']*)'/", $sql, $m ) && 0 === strcasecmp( $m[1], $c[ $col ] ) ) {
					$hit = true;
				}
			}
			if ( $hit && ( $this->all_rows || ! $c['redeemed_by'] ) ) {
				$ids[] = (string) $id;
			}
		}
		return $ids;
	}
}
$wpdb = new T_WPDB();

require dirname( __DIR__ ) . '/inc/giftcards-account.php';

/* ── The cast ──────────────────────────────────────────────────────────── */

function t_user( $id, $email ) { return (object) [ 'ID' => $id, 'user_email' => $email ]; }
function t_card( array $over ) {
	return $over + [
		'code'         => 'TEST-0000-0000-0000',
		'recipient'    => 'friend@example.com',
		'sender_email' => 'buyer@example.com',
		'order_id'     => 9001,
		'balance'      => 25.0,
		'expires'      => 0,
		'active'       => true,
		'redeemed_by'  => 0,
	];
}
$buyer     = t_user( 11, 'Buyer@example.com' );
$recipient = t_user( 22, 'friend@example.com' );
$stranger  = t_user( 33, 'someone.else@example.com' );

/** The whole Gift Cards page as this account sees it (no cards on its balance). */
function t_page( $user, array $get = [] ) {
	$GLOBALS['t_user'] = $user;
	$_GET              = $get;
	$has_giftcards     = false;
	$giftcards         = [];
	$has_activities    = false;
	$activities        = [];
	$balance           = 0;
	$total_pages       = 1;
	$current_page      = 1;
	ob_start();
	include dirname( __DIR__ ) . '/woocommerce/myaccount/giftcards.php';
	return ob_get_clean();
}
/** Follow a Redeem link; '' = the request goes on as if nothing had been asked. */
function t_redeem( $user, $gc_id, $nonce = null ) {
	$GLOBALS['t_user']     = $user;
	$GLOBALS['t_redeemed'] = [];
	$_GET                  = [ 'fh_gc_action' => 'redeem', 'gc_id' => (string) $gc_id ];
	if ( false !== $nonce ) {
		$_GET['fh_gc_nonce'] = null === $nonce ? wp_create_nonce( 'fh_gc_redeem_' . $gc_id ) : $nonce;
	}
	try {
		do_action( 'template_redirect' );
	} catch ( T_Redirect $r ) {
		return $r->getMessage();
	}
	return '';
}
$endpoint  = wc_get_account_endpoint_url( 'giftcards' );
$forbidden = $endpoint . '?fh_gc_error=forbidden';
$done      = $endpoint . '?fh_gc_redeemed=1';

/* ── The buyer: everything the row had ─────────────────────────────────── */
echo "The buyer's own card\n";
$t_cards = [ 1 => t_card( [ 'code' => 'BUYR-1111-2222-3333' ] ) ];
$html    = t_page( $buyer );
check( 'the section is there', false !== strpos( $html, '<h2>Unclaimed Gift Cards</h2>' ) );
check( 'the full code', false !== strpos( $html, '<span class="fh-giftcard-code"><code>BUYR-1111-2222-3333</code></span>' ) );
check( 'whom it was sent to', false !== strpos( $html, 'Sent to friend@example.com' ) );
check( 'its balance', false !== strpos( $html, '$25.00' ) );
$has_link = 1 === preg_match( '/class="fh-giftcard-redeem-btn" href="([^"]+)"( onclick="return confirm\()?/', $html, $m );
check( 'a Redeem link that asks first', $has_link && ! empty( $m[2] ) );
parse_str( (string) parse_url( html_entity_decode( $has_link ? $m[1] : '' ), PHP_URL_QUERY ), $link );
check( 'the link redeems the card to the buyer', isset( $link['fh_gc_nonce'] ) && $done === t_redeem( $buyer, $link['gc_id'], $link['fh_gc_nonce'] ) && [ [ 1, 11 ] ] === $t_redeemed, json_encode( $t_redeemed ) );

$t_cards = [ 2 => t_card( [ 'code' => 'SELF-1111-2222-3333', 'recipient' => 'buyer@example.com' ] ) ];
$html    = t_page( $buyer );
check( 'a card bought for oneself: listed, no "Sent to", no question', false !== strpos( $html, 'SELF-1111-2222-3333' ) && false === strpos( $html, 'Sent to' ) && false === strpos( $html, 'onclick' ) );
check( 'and redeemable', $done === t_redeem( $buyer, 2 ) );

/* ── The sender address on somebody else's order ───────────────────────── */
echo "The sender e-mail alone is not the buyer\n";
foreach ( [ 9002 => 'an order of another account', 9003 => 'an order without an account', 9004 => 'a refund', 0 => 'no order', 9999 => 'an order that is gone' ] as $oid => $what ) {
	$t_cards = [ 3 => t_card( [ 'code' => 'OTHR-1111-2222-3333', 'order_id' => $oid ] ) ];
	$html    = t_page( $buyer );
	check( "$what: not listed, no code", false === strpos( $html, 'Unclaimed' ) && false === strpos( $html, 'OTHR' ) );
	check( "$what: not redeemable", $forbidden === t_redeem( $buyer, 3 ) && [] === $t_redeemed );
}

/* ── A card received by e-mail ─────────────────────────────────────────── */
echo "A card received by e-mail is added by its code\n";
$t_cards = [ 4 => t_card( [ 'code' => 'MAIL-1111-2222-3333', 'expires' => T_NOW + 86400 ] ) ];
$waiting = t_page( $recipient );
check( 'not listed', false === strpos( $waiting, 'Unclaimed' ) && false === strpos( $waiting, 'fh-giftcard-redeem-btn' ) );
check( 'its code is not on the page', false === strpos( $waiting, 'MAIL' ) && false === strpos( $waiting, '3333' ) );
check( 'the query asks for the buyer only', false !== strpos( $wpdb->last, 'sender_email = ' ) && 0 === preg_match( '/\brecipient\b/', $wpdb->last ), $wpdb->last );
$answer = t_redeem( $recipient, 4 );
check( 'the Redeem link answers as for any other account', $forbidden === $answer && t_redeem( $stranger, 4 ) === $answer, $answer );
t_redeem( $recipient, 4 );
check( 'redeem() is never called', [] === $t_redeemed, json_encode( $t_redeemed ) );

$own_order = [ 5 => t_card( [ 'code' => 'BOTH-1111-2222-3333', 'recipient' => 'friend@example.com', 'sender_email' => 'x@example.com', 'order_id' => 9001 ] ) ];
$t_cards   = $own_order;
$t_all     = t_page( t_user( 11, 'friend@example.com' ) );
check( 'the recipient address on an own order, another sender: still not the buyer', false === strpos( $t_all, 'BOTH' ) && $forbidden === t_redeem( t_user( 11, 'friend@example.com' ), 5 ) );

echo "The list checks every row again\n";
$wpdb->all_rows = true;
$t_cards        = [
	4 => t_card( [ 'code' => 'MAIL-1111-2222-3333' ] ),
	6 => t_card( [ 'code' => 'ACCT-1111-2222-3333', 'sender_email' => 'x@example.com' ] ),
	7 => t_card( [ 'code' => 'MINE-1111-2222-3333' ] ),
];
check( 'the recipient: none', false === strpos( t_page( $recipient ), 'Unclaimed' ) );
check( 'another account: none', false === strpos( t_page( $stranger ), 'Unclaimed' ) );
$html = t_page( $buyer );
check( 'the buyer: only the ones with their address as sender', false !== strpos( $html, 'MINE' ) && false === strpos( $html, 'ACCT' ) );
check( 'an account without an e-mail address: none', false === strpos( t_page( t_user( 11, '' ) ), 'Unclaimed' ) );
$t_cards = [ 8 => t_card( [ 'sender_email' => '' ] ) ];
check( 'nor by an empty sender address', false === strpos( t_page( t_user( 11, '' ) ), 'Unclaimed' ) && $forbidden === t_redeem( t_user( 11, '' ), 8 ) );
$wpdb->all_rows = false;

/* ── The page says the same with and without a waiting card ────────────── */
echo "The same page for every account that bought none\n";
$t_cards = [ 4 => t_card( [ 'code' => 'MAIL-1111-2222-3333' ] ) ];
$waiting = t_page( $recipient );
$t_none  = t_page( $stranger );
check( 'byte for byte: a card waiting for this address, and none', $waiting === $t_none && '' !== $waiting );
$t_cards = [];
check( 'and with no card in the shop at all', t_page( $recipient ) === $waiting );

$hint = 'Got a gift card by e-mail? Enter the code from that e-mail here and press Redeem.';
$at   = [
	'heading' => strpos( $waiting, '<h4>Redeem a Gift Card</h4>' ),
	'hint'    => strpos( $waiting, $hint ),
	'field'   => strpos( $waiting, 'name="wc_gc_redeem_code"' ),
];
check( 'the form keeps its heading, its field and its Redeem button', false !== $at['heading'] && false !== $at['field'] && 1 === preg_match( '#name="wc_gc_redeem_save"[^>]*>Redeem</button>#', $waiting ) );
check( 'the hint stands between the heading and the code field, once', false !== $at['hint'] && $at['heading'] < $at['hint'] && $at['hint'] < $at['field'] && 1 === substr_count( $waiting, $hint ), json_encode( $at ) );
$t_cards = [ 1 => t_card( [ 'code' => 'BUYR-1111-2222-3333' ] ) ];
check( 'the buyer sees the hint too', 1 === substr_count( t_page( $buyer ), $hint ) );
$t_flash = t_page( $recipient, [ 'fh_gc_error' => 'forbidden' ] );
check( 'the refusal points to the code, and says nothing about the card', false !== strpos( $t_flash, 'fh-flash--error' ) && false !== strpos( $t_flash, 'add it with the code in that e-mail' ) && $t_flash === t_page( $stranger, [ 'fh_gc_error' => 'forbidden' ] ) );

/* ── Cards with nothing left to add ────────────────────────────────────── */
echo "Redeemed, expired, empty, switched off\n";
foreach ( [
	'redeemed'     => [ 'redeemed_by' => 77 ],
	'expired'      => [ 'expires' => T_NOW - 1 ],
	'empty'        => [ 'balance' => 0.0 ],
	'switched off' => [ 'active' => false ],
] as $what => $over ) {
	$t_cards        = [ 9 => t_card( $over + [ 'code' => 'GONE-1111-2222-3333' ] ) ];
	$wpdb->all_rows = true;
	check( "$what: never listed", false === strpos( t_page( $buyer ), 'GONE' ) );
	$wpdb->all_rows = false;
}
check( 'the plugin refuses it: the "could not be redeemed" answer', $endpoint . '?fh_gc_error=exception' === t_redeem( $buyer, 9 ) );

/* ── The link itself ───────────────────────────────────────────────────── */
echo "The Redeem link's own checks\n";
$t_cards = [ 1 => t_card( [] ) ];
check( 'a wrong nonce is ignored', '' === t_redeem( $buyer, 1, 'nope' ) && [] === $t_redeemed );
check( 'no nonce is ignored', '' === t_redeem( $buyer, 1, false ) && [] === $t_redeemed );
check( 'no card number is ignored', '' === t_redeem( $buyer, 0 ) && [] === $t_redeemed );
check( 'a card that does not exist: "notfound"', $endpoint . '?fh_gc_error=notfound' === t_redeem( $buyer, 404 ) );
check( 'not logged in: ignored', '' === t_redeem( null, 1 ) && [] === $t_redeemed );

echo $failures ? "\n{$failures} failed.\n" : "\nAll passed.\n";
exit( $failures ? 1 : 0 );
