<?php
/**
 * "Log in first" (v1.34.1).
 *
 * A customer's open order is used at the checkout only when that customer
 * is logged in (see inc/order-fulfillment/reorder-helpers.php). So a
 * returning customer who is NOT logged in is told once, calmly, that
 * logging in is what puts this order in the same box:
 *
 *   Already have an open order with us? Log in first and this order ships
 *   in the same box.
 *
 * The line is the same for every visitor who is not logged in. It reads no
 * order, no customer record and nothing the visitor typed, so it says
 * nothing about anybody. It is printed above the checkout form and above
 * the button of a customer's invoice page. "Log in first" goes to the
 * log-in page and comes back to the page the visitor was on.
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

/**
 * The log-in page's address, carrying the way back.
 *
 * @param string $return_url Where to come back to after logging in. An
 *                           address on another site is replaced by the checkout.
 * @return string
 */
function fishotel_login_first_url( $return_url ) {
	$fallback = function_exists( 'wc_get_checkout_url' ) ? (string) wc_get_checkout_url() : (string) home_url( '/' );
	$back     = (string) wp_validate_redirect( (string) $return_url, $fallback );
	$account  = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'myaccount' ) : (string) home_url( '/' );
	return add_query_arg( 'redirect_to', rawurlencode( $back ), $account );
}

/**
 * The one line, as HTML. Empty for a logged-in customer.
 *
 * @param string $return_url Where "Log in first" comes back to.
 * @return string
 */
function fishotel_login_first_line( $return_url ) {
	if ( is_user_logged_in() ) {
		return '';
	}
	$link = '<a href="' . esc_url( fishotel_login_first_url( $return_url ) ) . '">' . esc_html__( 'Log in first', 'fishotel' ) . '</a>';
	return '<p class="fh-login-first">'
		. esc_html__( 'Already have an open order with us?', 'fishotel' )
		. ' ' . $link . ' '
		. esc_html__( 'and this order ships in the same box.', 'fishotel' )
		. '</p>';
}

/**
 * The way back the log-in page was given (?redirect_to=…), when it is an
 * address on this site. Read by woocommerce/myaccount/form-login.php, which
 * hands it to WooCommerce as its own "redirect" field.
 *
 * @return string '' when there is none or it points anywhere else.
 */
function fishotel_login_return_url() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- an address to come back to, checked below.
	$raw = isset( $_GET['redirect_to'] ) ? $_GET['redirect_to'] : '';
	if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
		return '';
	}
	return (string) wp_validate_redirect( trim( wp_unslash( $raw ) ), '' );
}

/**
 * A customer's invoice page, seen by a visitor who is not logged in: the
 * line above the button, coming back to the invoice.
 */
function fishotel_login_first_on_invoice() {
	if ( is_user_logged_in() ) {
		return;
	}
	global $product;
	if ( ! $product instanceof WC_Product || ! class_exists( 'FisHotel_Invoice_Lines' ) || ! FisHotel_Invoice_Lines::is_invoice_product( $product ) ) {
		return;
	}
	echo fishotel_login_first_line( (string) get_permalink( $product->get_id() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
}
add_action( 'woocommerce_before_add_to_cart_form', 'fishotel_login_first_on_invoice', 5 );
