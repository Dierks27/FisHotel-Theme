<?php
/**
 * The "log in first" line and the checkout's log-in check (theme v1.34.1).
 * No WordPress, no database.
 *
 *   php tests/login-first-line-test.php
 *
 * Covers:
 *   - inc/login-first.php: one calm line for every visitor who is not
 *     logged in, the same words whatever is in their session, with a link
 *     to the log-in page that comes back to the page they were on; nothing
 *     for a logged-in customer; the log-in form only goes back to an
 *     address on this site;
 *   - woocommerce/checkout/form-checkout.php: WooCommerce's standard check
 *     ("You must be logged in to checkout.") runs before any part of the
 *     form is printed, and the line is printed above the form;
 *   - woocommerce/myaccount/form-login.php: the log-in form carries the way
 *     back;
 *   - a customer's invoice page prints the line above its button.
 *
 * Every address here is invented.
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

/* ---- WordPress / WooCommerce, as far as the line goes ----------------- */

$GLOBALS['fh_user_id'] = 0;
$GLOBALS['fh_hooks']   = [];
$GLOBALS['fh_get']     = [];
$GLOBALS['fh_product'] = null;
function is_user_logged_in() { return $GLOBALS['fh_user_id'] > 0; }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['fh_hooks'][ $hook ][] = $callback; }
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['fh_hooks'][ $hook ][] = $callback; }
function __( $s, $domain = null ) { return $s; }
function esc_html__( $s, $domain = null ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $s ) { return str_replace( '&', '&#038;', (string) $s ); }
function wp_unslash( $v ) { return $v; }
function home_url( $path = '' ) { return 'https://shop.test' . $path; }
function wc_get_page_permalink( $page ) { return 'https://shop.test/' . ( 'myaccount' === $page ? 'my-account' : $page ) . '/'; }
function wc_get_checkout_url() { return 'https://shop.test/checkout/'; }
function add_query_arg( $key, $value, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $key . '=' . $value; }
/** As WordPress: the address when it is on this site (or a path on it), else the fallback. */
function wp_validate_redirect( $location, $fallback = '' ) {
	$location = trim( (string) $location );
	if ( '' === $location ) {
		return $fallback;
	}
	if ( '/' === $location[0] && ( ! isset( $location[1] ) || ( '/' !== $location[1] && '\\' !== $location[1] ) ) ) {
		return $location;
	}
	$host = parse_url( $location, PHP_URL_HOST );
	return 'shop.test' === $host ? $location : $fallback;
}
function is_product() { return null !== $GLOBALS['fh_product']; }
function get_permalink( $id = 0 ) { return 'https://shop.test/shop/invoices/sample-invoice/'; }
class WC_Product {
	public $invoice;
	public function __construct( $invoice ) { $this->invoice = $invoice; }
	public function get_id() { return 77; }
}
class FisHotel_Invoice_Lines {
	public static function is_invoice_product( $product ) { return $product instanceof WC_Product && $product->invoice; }
}

$theme = dirname( __DIR__ );
$file  = $theme . '/inc/login-first.php';
check( 'inc/login-first.php exists', file_exists( $file ) );
if ( file_exists( $file ) ) {
	require_once $file;
}
$have = function_exists( 'fishotel_login_first_line' ) && function_exists( 'fishotel_login_first_url' ) && function_exists( 'fishotel_login_return_url' );
check( 'it defines fishotel_login_first_line(), fishotel_login_first_url() and fishotel_login_return_url()', $have );

if ( $have ) {
	echo "\nThe line\n";
	$GLOBALS['fh_user_id'] = 0;
	$line = fishotel_login_first_line( 'https://shop.test/checkout/' );
	$text = html_entity_decode( strip_tags( $line ), ENT_QUOTES, 'UTF-8' );
	check( 'a visitor who is not logged in reads the one sentence', 'Already have an open order with us? Log in first and this order ships in the same box.' === trim( $text ), $text );
	check( 'it is one paragraph with the class fh-login-first', 1 === preg_match( '/^<p class="fh-login-first">.*<\/p>$/s', trim( $line ) ) && 1 === substr_count( $line, '<p' ), $line );
	check( 'the link goes to the log-in page and carries the way back to the checkout', false !== strpos( $line, 'href="https://shop.test/my-account/?redirect_to=' . rawurlencode( 'https://shop.test/checkout/' ) . '"' ), $line );
	check( 'the link text is "Log in first"', 1 === preg_match( '/<a [^>]*>Log in first<\/a>/', $line ), $line );
	check( 'it names no order, no day and no amount: no digit and no # or $ in the words', 0 === preg_match( '/[0-9#$]/', $text ), $text );
	check( 'the words "release" / "released" are not used', false === stripos( $text, 'releas' ) );
	$GLOBALS['fh_user_id'] = 7;
	check( 'a logged-in customer gets nothing', '' === fishotel_login_first_line( 'https://shop.test/checkout/' ) );
	$GLOBALS['fh_user_id'] = 0;
	check( 'the way back must be on this site: another site falls back to the checkout', false !== strpos( fishotel_login_first_url( 'https://elsewhere.test/x' ), rawurlencode( 'https://shop.test/checkout/' ) ) && false === strpos( fishotel_login_first_url( 'https://elsewhere.test/x' ), 'elsewhere' ), fishotel_login_first_url( 'https://elsewhere.test/x' ) );
	$source = (string) file_get_contents( $file );
	check( 'the line reads no order, no customer and no session: the same for every visitor', 0 === preg_match( '/wc_get_orders|wc_get_order\b|WC\(\)|get_billing_email|fishotel_get_open_unshipped|anchor_order|\$_COOKIE|\$_SESSION/', $source ) );

	echo "\nThe way back, read by the log-in form\n";
	$_GET = [ 'redirect_to' => 'https://shop.test/checkout/' ];
	check( 'an address on this site is accepted', 'https://shop.test/checkout/' === fishotel_login_return_url() );
	$_GET = [ 'redirect_to' => '/shop/invoices/sample-invoice/' ];
	check( 'a path on this site is accepted', '/shop/invoices/sample-invoice/' === fishotel_login_return_url() );
	$_GET = [ 'redirect_to' => 'https://elsewhere.test/checkout/' ];
	check( 'an address on another site is refused', '' === fishotel_login_return_url(), fishotel_login_return_url() );
	$_GET = [ 'redirect_to' => '//elsewhere.test/checkout/' ];
	check( 'a "//other-site" address is refused', '' === fishotel_login_return_url(), fishotel_login_return_url() );
	$_GET = [ 'redirect_to' => [ 'x' ] ];
	check( 'anything that is not text is refused', '' === fishotel_login_return_url() );
	$_GET = [];
	check( 'nothing asked: nothing', '' === fishotel_login_return_url() );

	echo "\nA customer's invoice page\n";
	$on_invoice = static function () {
		ob_start();
		foreach ( isset( $GLOBALS['fh_hooks']['woocommerce_before_add_to_cart_form'] ) ? $GLOBALS['fh_hooks']['woocommerce_before_add_to_cart_form'] : [] as $callback ) {
			call_user_func( $callback );
		}
		return (string) ob_get_clean();
	};
	$GLOBALS['product']    = new WC_Product( true );
	$GLOBALS['fh_product'] = $GLOBALS['product'];
	$GLOBALS['fh_user_id'] = 0;
	$html                  = $on_invoice();
	check( 'not logged in: the line is printed above the button', false !== strpos( $html, 'class="fh-login-first"' ) && false !== strpos( $html, 'Log in first' ), $html );
	check( 'its link comes back to the invoice', false !== strpos( $html, rawurlencode( 'https://shop.test/shop/invoices/sample-invoice/' ) ), $html );
	$GLOBALS['fh_user_id'] = 7;
	check( 'logged in: nothing', '' === $on_invoice() );
	$GLOBALS['fh_user_id'] = 0;
	$GLOBALS['product']    = new WC_Product( false );
	$GLOBALS['fh_product'] = $GLOBALS['product'];
	check( 'any other product page: nothing', '' === $on_invoice() );
}

/* ---- The templates (read as text) ------------------------------------- */

echo "\nThe checkout template\n";
$tpl   = (string) file_get_contents( $theme . '/woocommerce/checkout/form-checkout.php' );
$check = strpos( $tpl, '! $checkout->is_registration_enabled() && $checkout->is_registration_required() && ! is_user_logged_in()' );
check( 'it makes WooCommerce\'s standard check: registration off, an account required, not logged in', false !== $check );
check( 'with WooCommerce\'s standard words and filter', false !== strpos( $tpl, "apply_filters( 'woocommerce_checkout_must_be_logged_in_message', __( 'You must be logged in to checkout.', 'woocommerce' ) )" ) );
$form = strpos( $tpl, '<form name="checkout" method="post"' ); // the form tag itself, not a comment that mentions it
check( 'the check comes before the checkout form', false !== $check && false !== $form && $check < $form );
$after_check = false !== $check ? substr( $tpl, $check, 1800 ) : '';
check( 'when it applies the template stops there (return) after offering the log-in form that comes back to the checkout', false !== strpos( $after_check, 'return;' ) && false !== strpos( $after_check, 'woocommerce_login_form(' ) && false !== strpos( $after_check, "'redirect' => wc_get_checkout_url()" ), $after_check );
$stop = false !== $check ? strpos( $tpl, 'return;', $check ) : false;
check( 'no billing box, no hook of the customer details and no order button are printed before that stop', false !== $stop && false === strpos( substr( $tpl, 0, $stop ), "do_action( 'woocommerce_checkout_billing' )" ) && false === strpos( substr( $tpl, 0, $stop ), 'woocommerce_checkout_before_customer_details' ) && false === strpos( substr( $tpl, 0, $stop ), 'woocommerce_checkout_payment()' ) );
$line = strpos( $tpl, 'fishotel_login_first_line( wc_get_checkout_url() )' );
check( 'the "log in first" line is printed, coming back to the checkout', false !== $line );
check( 'above the checkout form (never inside it)', false !== $line && false !== $form && $line < $form );

echo "\nThe log-in form\n";
$login = (string) file_get_contents( $theme . '/woocommerce/myaccount/form-login.php' );
check( 'it carries the way back as WooCommerce\'s own "redirect" field', 1 === preg_match( '/<input type="hidden" name="redirect" value="<\?php echo esc_url\( \$fh_login_back \); \?>"/', $login ) );
check( 'only when fishotel_login_return_url() accepted it', false !== strpos( $login, 'fishotel_login_return_url()' ) );
$login_form_start = strpos( $login, 'woocommerce-form-login login' );
$register_start   = strpos( $login, 'woocommerce-form-register' );
$field            = strpos( $login, 'name="redirect"' );
check( 'the field sits inside the log-in form, not the register form', false !== $field && $field > $login_form_start && $field < $register_start );

echo "\n" . ( $failures ? "$failures FAILED\n" : "all passed\n" );
exit( $failures ? 1 : 0 );
