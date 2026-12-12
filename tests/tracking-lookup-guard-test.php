<?php
/**
 * The tracking look-up of the ShipTracker plugin (POST /wp-json/fst/v1/track)
 * answers for the logged-in customer's own order, and for staff. Runs the
 * theme's real file on stand-ins. No WordPress, no database.
 *
 *   php tests/tracking-lookup-guard-test.php
 *
 * The shop's rule: what is known about an order is shown to its customer,
 * logged in, and to staff. ShipTracker's look-up is not used by any page of
 * the shop (customers see their tracking under My Account → Orders and in
 * their e-mails); the theme makes it follow the same rule. ShipTracker's
 * other routes are left exactly as they are.
 *
 * Every order, customer and e-mail address here is invented.
 *
 * @package FisHotel
 */

require __DIR__ . '/lib/pickup-stubs.php';
function untrailingslashit( $s ) { return rtrim( (string) $s, '/' ); }

/** A REST request, as WordPress hands it to the filter. */
class FH_Request {
	private $route;
	private $params;
	public function __construct( $route, array $params = [] ) { $this->route = $route; $this->params = $params; }
	public function get_route() { return $this->route; }
	public function get_param( $key ) { return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null; }
}
class FST_REST_API {
	public function public_track( $request ) {}
	public function get_shipment( $request ) {}
}
$file = dirname( __DIR__ ) . '/inc/tracking-lookup-guard.php';
if ( is_readable( $file ) ) {
	require $file;
}
/** What the look-up answers: 'goes on' (ShipTracker answers as it always did) or the refusal's code and words. */
function asked( $route, array $params, $callback = 'public_track' ) {
	if ( ! function_exists( 'fishotel_guard_tracking_lookup' ) ) {
		return 'no guard';
	}
	$r = fishotel_guard_tracking_lookup( null, [ 'callback' => [ new FST_REST_API(), $callback ] ], new FH_Request( $route, $params ) );
	return $r instanceof WP_Error ? $r->get_error_code() . ': ' . $r->get_error_message() : 'goes on';
}
$mine   = fh_order( 4101, 'ship', [ 'customer' => 31, 'email' => 'c31@example.test' ] );
$theirs = fh_order( 4102, 'ship', [ 'customer' => 32, 'email' => 'c32@example.test' ] );
$guest  = fh_order( 4103, 'ship', [ 'customer' => 0, 'email' => 'g@example.test' ] );
$GLOBALS['fh_caps'] = []; // not staff

echo "A visitor who is not logged in\n";
$GLOBALS['fh_user_id'] = 0;
$a = asked( '/fst/v1/track', [ 'order_number' => '4101', 'email' => 'c31@example.test' ] );
check( 'a right order number with its e-mail: asked to log in, in plain words', 0 === strpos( $a, 'fishotel_login_required: Please log in' ) && false !== strpos( $a, 'My Account' ), $a );
$b = asked( '/fst/v1/track', [ 'order_number' => '999999', 'email' => 'nobody@example.test' ] );
check( 'a number that is no order: the very same answer', $a === $b, $b );
check( 'an order placed without an account: the same answer', $a === asked( '/fst/v1/track', [ 'order_number' => '4103', 'email' => 'g@example.test' ] ) );
check( 'nothing sent at all: the same answer', $a === asked( '/fst/v1/track', [] ) );
check( 'the address written another way is the same route', $a === asked( '/FST/v1/Track/', [ 'order_number' => '4101', 'email' => 'c31@example.test' ] ) );
check( 'the look-up reached by any other address is still the look-up', $a === asked( '/something/else', [ 'order_number' => '4101', 'email' => 'c31@example.test' ] ) );
check( 'the answer names no order, no e-mail and no day', false === strpos( $a, '4101' ) && false === strpos( $a, 'c31' ) );

echo "\nThe logged-in customer\n";
$GLOBALS['fh_user_id'] = 31;
check( 'their own order: ShipTracker answers as it always did', 'goes on' === asked( '/fst/v1/track', [ 'order_number' => '4101', 'email' => 'c31@example.test' ] ) );
$c = asked( '/fst/v1/track', [ 'order_number' => '4102', 'email' => 'c32@example.test' ] );
check( 'another customer\'s order, with that order\'s e-mail: "No matching order found"', 'fishotel_no_order: No matching order found' === $c, $c );
check( 'an order placed without an account: the same', $c === asked( '/fst/v1/track', [ 'order_number' => '4103', 'email' => 'g@example.test' ] ) );
check( 'a number that is no order: the same', $c === asked( '/fst/v1/track', [ 'order_number' => 'abc', 'email' => 'c31@example.test' ] ) );

echo "\nStaff\n";
$GLOBALS['fh_user_id'] = 1;
$GLOBALS['fh_caps']    = [ 'edit_shop_orders' => true ];
check( 'staff can look any order up, as before', 'goes on' === asked( '/fst/v1/track', [ 'order_number' => '4102', 'email' => 'c32@example.test' ] ) );

echo "\nEverything else is left alone\n";
$GLOBALS['fh_user_id'] = 0;
$GLOBALS['fh_caps']    = [];
check( 'ShipTracker\'s other routes', 'goes on' === asked( '/fst/v1/shipment/10', [], 'get_shipment' ) );
check( 'WooCommerce\'s and WordPress\'s routes', function_exists( 'fishotel_guard_tracking_lookup' ) && null === fishotel_guard_tracking_lookup( null, [ 'callback' => 'some_function' ], new FH_Request( '/wc/store/v1/cart' ) ) );
$err = new WP_Error( 'x', 'already refused' );
check( 'an answer that is already a refusal is passed on untouched', function_exists( 'fishotel_guard_tracking_lookup' ) && $err === fishotel_guard_tracking_lookup( $err, [ 'callback' => [ new FST_REST_API(), 'public_track' ] ], new FH_Request( '/fst/v1/track' ) ) );
check( 'the theme hooks it where WordPress asks before a route answers', false !== strpos( (string) @file_get_contents( $file ), "add_filter( 'rest_request_before_callbacks', 'fishotel_guard_tracking_lookup', 10, 3 )" ) );
check( 'functions.php loads the file (a live line, not a comment)', in_array( "'/inc/tracking-lookup-guard.php'", array_column( array_filter( token_get_all( (string) file_get_contents( dirname( __DIR__ ) . '/functions.php' ) ), 'is_array' ), 1 ), true ) );

finish();
