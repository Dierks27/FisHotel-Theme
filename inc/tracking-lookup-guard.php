<?php
/**
 * The tracking look-up answers for the order's own customer (v1.34.1).
 *
 * The ShipTracker plugin has a look-up by order number and e-mail address
 * (POST /wp-json/fst/v1/track). No page of the shop uses it: a customer
 * sees their tracking under My Account → Orders and in the e-mails the
 * shop sends them. The shop's rule is that what is known about an order is
 * shown to its customer, logged in, and to staff — so the theme makes this
 * look-up follow that rule too:
 *
 *   not logged in             "Please log in …" — the same answer whatever
 *                             was sent;
 *   a logged-in customer      their own order: ShipTracker answers as it
 *                             always did; anything else: "No matching
 *                             order found";
 *   staff (edit_shop_orders)  as before.
 *
 * ShipTracker itself is not changed, and none of its other routes is
 * touched. To leave the look-up exactly as ShipTracker ships it, put
 * define( 'FISHOTEL_TRACK_LOOKUP_OPEN', true ); in wp-config.php.
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

/**
 * rest_request_before_callbacks: WordPress asks here before a REST route
 * checks its permission and answers. A WP_Error stops the route.
 *
 * @param mixed $response What WordPress has so far (null, or an error).
 * @param array $handler  The route's handler (its callback tells which route it is).
 * @param mixed $request  The WP_REST_Request.
 * @return mixed
 */
function fishotel_guard_tracking_lookup( $response, $handler, $request ) {
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	if ( defined( 'FISHOTEL_TRACK_LOOKUP_OPEN' ) && FISHOTEL_TRACK_LOOKUP_OPEN ) {
		return $response;
	}
	if ( ! fishotel_is_tracking_lookup( $handler, $request ) ) {
		return $response;
	}
	if ( ! is_user_logged_in() || (int) get_current_user_id() <= 0 ) {
		return new WP_Error(
			'fishotel_login_required',
			__( 'Please log in to your account to see the tracking of your order. It is under My Account → Orders.', 'fishotel' ),
			[ 'status' => 401 ]
		);
	}
	if ( current_user_can( 'edit_shop_orders' ) ) {
		return $response;
	}
	$number = ( is_object( $request ) && method_exists( $request, 'get_param' ) ) ? $request->get_param( 'order_number' ) : '';
	$order  = ( is_scalar( $number ) && function_exists( 'wc_get_order' ) ) ? wc_get_order( absint( $number ) ) : null;
	if ( ! $order instanceof WC_Order || (int) $order->get_customer_id() !== (int) get_current_user_id() ) {
		// ShipTracker's own words for "no such order", whatever the reason.
		return new WP_Error( 'fishotel_no_order', 'No matching order found', [ 'status' => 404 ] );
	}
	return $response;
}
add_filter( 'rest_request_before_callbacks', 'fishotel_guard_tracking_lookup', 10, 3 );

/**
 * True when the request is ShipTracker's look-up by order number and
 * e-mail: by the method that answers it, or by its address.
 *
 * @param mixed $handler
 * @param mixed $request
 * @return bool
 */
function fishotel_is_tracking_lookup( $handler, $request ) {
	$callback = ( is_array( $handler ) && isset( $handler['callback'] ) ) ? $handler['callback'] : null;
	if ( is_array( $callback ) && isset( $callback[0], $callback[1] ) && is_object( $callback[0] )
		&& 'public_track' === (string) $callback[1] && 0 === stripos( get_class( $callback[0] ), 'FST_' ) ) {
		return true;
	}
	$route = ( is_object( $request ) && method_exists( $request, 'get_route' ) ) ? strtolower( (string) $request->get_route() ) : '';
	return '/fst/v1/track' === rtrim( $route, '/' );
}
