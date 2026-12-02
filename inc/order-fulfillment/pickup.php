<?php
/**
 * Local pickup (theme v1.33.0).
 *
 * The FisHotel Batch Manager plugin (10.39) offers local pickup at checkout
 * to customers in MN, WI, SD, ND and IA and owns everything about it: the
 * offer, the pickup day, the settings, the customer texts. The theme only
 * has to know a pickup when it meets one, and treat it as what it is — an
 * order the customer collects:
 *
 *   - it is never an "open order" another checkout rides on for $0, and is
 *     never folded into a combined box (reorder-helpers.php,
 *     class-fishotel-checkout-reuse.php, class-fishotel-fulfillment.php,
 *     class-fishotel-order-fulfillment.php ask fishotel_theme_is_pickup_order());
 *   - the cart and checkout ledgers say "Local pickup · Free", the cart says
 *     pickup can be chosen at checkout, the checkout's date-and-notes card
 *     follows the Batch plugin's block, the My Account orders list shows the
 *     pickup day (the helpers below, used by the templates);
 *   - the Shipments box opens on "Local pickup" with one button, "Collected
 *     — complete the order" (FisHotel_Theme_Pickup below and
 *     class-fishotel-shipments-metabox.php), and ShipTracker's own
 *     "FisHotel Pickup" side box is hidden on these orders.
 *
 * What a pickup is, agreed with the Batch plugin and FisHotel Misc: order
 * meta _fishotel_pickup = '1'. The pickup day is order meta
 * _fishotel_pickup_date (YYYY-MM-DD); a pickup never carries
 * _fishotel_shipping_date. When the Batch plugin is active its own
 * fishotel_is_pickup_order() / fishotel_pickup_date() answer (Batch 10.39
 * also counts an order with only a WooCommerce "Local pickup" shipping line,
 * but only once its pickup switch is on); without it, or with an older one,
 * the theme reads the marker only, so an order with nothing but such a line
 * is treated exactly as theme 1.32.1 treated it.
 *
 * FISHOTEL_THEME_PICKUP_AWARE (functions.php) tells the Batch plugin this
 * theme knows pickups; without it the plugin offers no pickup at all.
 *
 * Nothing here changes an order that is not a pickup, and no pickup exists
 * until the owner switches local pickup on in the Batch plugin.
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

/** WooCommerce's two pickup shipping methods (classic and block checkout). */
function fishotel_theme_pickup_method_ids() {
	return [ 'local_pickup', 'pickup_location' ];
}

/**
 * True when the order is a local pickup.
 *
 * @param WC_Order|int|null $order
 * @return bool
 */
function fishotel_theme_is_pickup_order( $order ) {
	if ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
		$order = wc_get_order( (int) $order );
	}
	if ( ! $order instanceof WC_Order ) {
		return false;
	}
	if ( function_exists( 'fishotel_is_pickup_order' ) ) {
		return (bool) fishotel_is_pickup_order( $order );
	}
	// Without the Batch plugin (or with one older than 10.39) only the marker
	// counts: an order with nothing but a WooCommerce "Local pickup" shipping
	// line is treated exactly as theme 1.32.1 treated it. Batch 10.39 decides
	// about those (only once its pickup switch is on) and marks them.
	return '1' === (string) $order->get_meta( '_fishotel_pickup' );
}

/**
 * The pickup day of an order (YYYY-MM-DD), '' when none is set.
 *
 * @param WC_Order|int|null $order
 * @return string
 */
function fishotel_theme_pickup_date( $order ) {
	if ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
		$order = wc_get_order( (int) $order );
	}
	if ( ! $order instanceof WC_Order ) {
		return '';
	}
	$date = function_exists( 'fishotel_pickup_date' )
		? (string) fishotel_pickup_date( $order )
		: (string) $order->get_meta( '_fishotel_pickup_date' );
	return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '';
}

/**
 * True when a shipping rate (or a rate id as the session keeps it) is a
 * pickup: the Batch plugin's local_pickup:fishotel, a shipping zone's own
 * "Local pickup" row, or the block checkout's pickup location.
 *
 * @param WC_Shipping_Rate|string|null $rate
 * @return bool
 */
function fishotel_theme_is_pickup_rate( $rate ) {
	if ( is_object( $rate ) && method_exists( $rate, 'get_method_id' ) ) {
		return in_array( (string) $rate->get_method_id(), fishotel_theme_pickup_method_ids(), true );
	}
	if ( ! is_string( $rate ) || '' === $rate ) {
		return false;
	}
	$method = strstr( $rate, ':', true );
	$method = false === $method ? $rate : $method;
	return in_array( $method, fishotel_theme_pickup_method_ids(), true );
}

/**
 * The shipping row of the cart and checkout ledgers when pickup is the
 * chosen way: "Local pickup", "Free", no "Overnight" line under it. Null
 * when the chosen rate is not a pickup — the template then prints the row
 * it always did.
 *
 * @param WC_Shipping_Rate|null $rate The chosen rate (fishotel_cart_chosen_shipping_rate()).
 * @return array|null { label, price }
 */
function fishotel_theme_pickup_ledger_row( $rate ) {
	if ( ! is_object( $rate ) || ! fishotel_theme_is_pickup_rate( $rate ) ) {
		return null;
	}
	return [
		'label' => __( 'Local pickup', 'fishotel' ),
		'price' => __( 'Free', 'fishotel' ),
	];
}

/**
 * The line under the cart's shipping row when the Batch plugin offers this
 * cart local pickup and shipping is (still) the chosen way. '' otherwise.
 * Only the plugin's own rate (local_pickup:fishotel) counts: a shipping
 * zone's "Local pickup" row is removed by the plugin and is nobody's offer.
 *
 * @param array|null $packages WC()->shipping()->get_packages(); read when not given.
 * @param array|null $chosen   The session's chosen_shipping_methods; read when not given.
 * @return string
 */
function fishotel_theme_cart_pickup_hint( $packages = null, $chosen = null, $address_known = true ) {
	if ( 0 === func_num_args() && function_exists( 'WC' ) && WC() ) {
		$packages      = WC()->shipping() ? WC()->shipping()->get_packages() : [];
		$chosen        = WC()->session ? WC()->session->get( 'chosen_shipping_methods' ) : [];
		$address_known = fishotel_theme_customer_address_known();
	}
	// A new visitor is placed in the shop's own state by WooCommerce until they
	// give an address: no promise of pickup to someone who may be elsewhere.
	if ( ! $address_known ) {
		return '';
	}
	$packages = is_array( $packages ) ? $packages : [];
	$chosen   = is_array( $chosen ) ? $chosen : [];
	if ( empty( $packages[0]['rates'] ) || ! is_array( $packages[0]['rates'] ) || ! isset( $packages[0]['rates']['local_pickup:fishotel'] ) ) {
		return '';
	}
	if ( isset( $chosen[0] ) && fishotel_theme_is_pickup_rate( (string) $chosen[0] ) ) {
		return '';
	}
	return __( 'Local pickup is available at checkout — free.', 'fishotel' );
}

/**
 * The customer has given an address: worked out shipping (the cart's
 * calculator or the checkout), or is signed in with a saved state.
 *
 * @return bool
 */
function fishotel_theme_customer_address_known() {
	if ( ! function_exists( 'WC' ) || ! WC() || ! isset( WC()->customer ) || ! is_object( WC()->customer ) ) {
		return false;
	}
	$customer = WC()->customer;
	if ( method_exists( $customer, 'has_calculated_shipping' ) && $customer->has_calculated_shipping() ) {
		return true;
	}
	$id = method_exists( $customer, 'get_id' ) ? (int) $customer->get_id() : 0;
	if ( $id > 0 && function_exists( 'get_user_meta' ) ) {
		return '' !== (string) get_user_meta( $id, 'shipping_state', true ) || '' !== (string) get_user_meta( $id, 'billing_state', true );
	}
	return false;
}

/**
 * How the checkout's date-and-notes card is drawn.
 *
 * Without the Batch plugin's block wrapper (id="fishotel-date-zone": Batch
 * 10.38 or older, or Batch off) the card is the one of v1.32.1 to the
 * character: hidden when it holds nothing, titled by whether the date
 * picker is in it. With the wrapper, WooCommerce swaps the wrapper's
 * content whenever the address or the "Ship to me / Local pickup" choice
 * changes, without a page load, so the card is never hidden by the page and
 * all three titles are printed; the stylesheet shows the one that fits and
 * hides the card while it holds no field (assets/css/woocommerce.css). The
 * title that fitted at page load is marked for browsers without :has().
 *
 * @param string $fields_html     What the card holds.
 * @param bool   $has_fields      It holds something visible.
 * @param bool   $has_date_picker It holds the date field.
 * @param string $title_date      The title with a date ("DELIVERY DATE & NOTES", from settings).
 * @param string $title_plain     The title without one ("ORDER NOTES", from settings).
 * @return array { class: extra classes (leading space), hidden: bool, title_html: escaped HTML }
 */
function fishotel_theme_notes_card( $fields_html, $has_fields, $has_date_picker, $title_date, $title_plain ) {
	$fields_html = (string) $fields_html;
	if ( false === strpos( $fields_html, 'id="fishotel-date-zone"' ) ) {
		return [
			'class'      => '',
			'hidden'     => ! $has_fields,
			'title_html' => esc_html( $has_date_picker ? $title_date : $title_plain ),
		];
	}
	$has_choice = false !== strpos( $fields_html, 'fh-pickup-choice' );
	$initial    = $has_choice ? 'pickup' : ( $has_date_picker ? 'date' : 'plain' );
	$titles     = [
		'pickup' => __( 'DELIVERY OR PICKUP DATE & NOTES', 'fishotel' ),
		'date'   => (string) $title_date,
		'plain'  => (string) $title_plain,
	];
	$html = '';
	foreach ( $titles as $key => $text ) {
		$html .= '<span class="fh-notes-title fh-notes-title--' . $key . ( $key === $initial ? ' fh-notes-title--initial' : '' ) . '">' . esc_html( $text ) . '</span>';
	}
	return [
		'class'      => ' fh-checkout-notes--zone' . ( $has_fields ? '' : ' fh-checkout-notes--empty' ),
		'hidden'     => false,
		'title_html' => $html,
	];
}

/**
 * What the My Account orders list shows in the delivery column of a pickup
 * with its day: "Pickup · Dec 5, 2026". '' for any other order (the
 * template then shows what it always did).
 *
 * @param WC_Order $order
 * @return string
 */
function fishotel_theme_account_pickup_text( $order ) {
	if ( ! fishotel_theme_is_pickup_order( $order ) ) {
		return '';
	}
	$date = fishotel_theme_pickup_date( $order );
	$ts   = '' !== $date ? strtotime( $date . ' 12:00:00' ) : false;
	if ( ! $ts ) {
		return '';
	}
	/* translators: %s = the pickup day, e.g. Dec 5, 2026 */
	return sprintf( __( 'Pickup · %s', 'fishotel' ), date_i18n( 'M j, Y', $ts ) );
}

/**
 * "Collected — complete the order", the completed-status hook and hiding
 * ShipTracker's "FisHotel Pickup" box.
 *
 * ShipTracker is not changed. Its public service
 * FisHotel_ShipTracker::instance()->order->set_ship_mode( $order_id, $args )
 * (1.9.18 and 1.10.x alike) stores the "Local pickup" mark: what it cost in
 * packing, and the day — no `date` is passed, so it stamps now in the
 * site's time zone. When it refuses (a label exists, other orders went in
 * this order's box, an unknown supply) its message is shown and the order
 * is not completed. Without ShipTracker, or with one older than 1.9.18, the
 * order is completed and nothing is marked.
 */
class FisHotel_Theme_Pickup {

	/** Order ids being completed by collect(): the status hook leaves them alone. */
	private static $collecting = [];

	public static function init() {
		add_action( 'wp_ajax_fishotel_pickup_collected', [ __CLASS__, 'ajax_collected' ] );
		add_action( 'woocommerce_order_status_completed', [ __CLASS__, 'on_completed' ], 20, 2 );
		// ShipTracker adds its box on add_meta_boxes at priority 10.
		add_action( 'add_meta_boxes', [ __CLASS__, 'hide_shiptracker_box' ], 40, 2 );
	}

	/** The nonce action of the Collected button of one order. */
	public static function nonce_action( $order_id ) {
		return 'fishotel_pickup_collected_' . (int) $order_id;
	}

	/** ShipTracker's order service when it can mark a local pickup, else null. */
	private static function shiptracker() {
		if ( ! class_exists( 'FisHotel_ShipTracker' ) || ! method_exists( 'FisHotel_ShipTracker', 'instance' ) ) {
			return null;
		}
		try {
			$plugin = FisHotel_ShipTracker::instance();
		} catch ( \Throwable $e ) {
			return null;
		}
		if ( ! is_object( $plugin ) || ! isset( $plugin->order ) || ! is_object( $plugin->order ) || ! method_exists( $plugin->order, 'set_ship_mode' ) ) {
			return null;
		}
		return $plugin->order;
	}

	/** A combined-box wrapper order (never a pickup of its own). */
	private static function is_fulfillment( WC_Order $order ) {
		if ( function_exists( 'fishotel_is_fulfillment' ) ) {
			return (bool) fishotel_is_fulfillment( $order );
		}
		return '1' === (string) $order->get_meta( '_fishotel_is_fulfillment' );
	}

	/**
	 * Mark a paid pickup collected: ShipTracker's "Local pickup" mark first
	 * (with the packing the box sent, if any), then Completed.
	 *
	 * @param int   $order_id
	 * @param array $args { materials?: string|array — as the Shipments box posts it }
	 * @return array { ok: bool, message: string }
	 */
	public static function collect( $order_id, array $args = [] ) {
		$order_id = (int) $order_id;
		$order    = $order_id > 0 && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		if ( ! $order instanceof WC_Order ) {
			return [ 'ok' => false, 'message' => __( 'Order not found.', 'fishotel' ) ];
		}
		if ( self::is_fulfillment( $order ) || ! fishotel_theme_is_pickup_order( $order ) ) {
			return [ 'ok' => false, 'message' => __( 'This order is not a local pickup.', 'fishotel' ) ];
		}
		if ( $order->has_status( 'on-hold' ) ) {
			return [ 'ok' => false, 'message' => __( 'Not paid yet — a pickup can be marked collected once it is paid.', 'fishotel' ) ];
		}
		if ( ! $order->has_status( 'processing' ) ) {
			return [ 'ok' => false, 'message' => __( 'Only a paid pickup that is not finished yet can be marked collected.', 'fishotel' ) ];
		}

		$service = self::shiptracker();
		if ( $service ) {
			$mark = [ 'mode' => 'local' ];
			if ( isset( $args['materials'] ) && '' !== $args['materials'] && [] !== $args['materials'] ) {
				$mark['materials'] = $args['materials'];
			}
			$result = $service->set_ship_mode( $order_id, $mark );
			if ( is_wp_error( $result ) ) {
				return [ 'ok' => false, 'message' => (string) $result->get_error_message() ];
			}
			// ShipTracker wrote through its own copy of the order.
			$fresh = wc_get_order( $order_id );
			$order = $fresh instanceof WC_Order ? $fresh : $order;
		}

		self::$collecting[ $order_id ] = true;
		try {
			$order->update_status( 'completed', __( 'Local pickup collected.', 'fishotel' ) );
		} finally {
			unset( self::$collecting[ $order_id ] );
		}
		return [ 'ok' => true, 'message' => __( 'Collected — the order is completed.', 'fishotel' ) ];
	}

	/** wp_ajax_fishotel_pickup_collected: the Shipments box's Collected button. */
	public static function ajax_collected() {
		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked below, per order.
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( __( 'You may not change orders.', 'fishotel' ), 403 );
		}
		check_ajax_referer( self::nonce_action( $order_id ), 'nonce' );

		$args = [];
		if ( isset( $_POST['materials'] ) ) {
			$args['materials'] = wp_unslash( $_POST['materials'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked by ShipTracker's own materials check.
		}
		$result = self::collect( $order_id, $args );
		if ( $result['ok'] ) {
			wp_send_json_success( [ 'message' => $result['message'] ] );
		}
		wp_send_json_error( $result['message'] );
	}

	/**
	 * A pickup set to Completed any other way (the orders list, the status
	 * box): the same "Local pickup" mark, without packing. Never over a mark
	 * already stored. When ShipTracker refuses, one order note says why.
	 *
	 * @param int           $order_id
	 * @param WC_Order|null $order
	 */
	public static function on_completed( $order_id, $order = null ) {
		$order_id = (int) $order_id;
		if ( isset( self::$collecting[ $order_id ] ) ) {
			return;
		}
		if ( ! $order instanceof WC_Order ) {
			$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		}
		if ( ! $order instanceof WC_Order || self::is_fulfillment( $order ) || ! fishotel_theme_is_pickup_order( $order ) ) {
			return;
		}
		$stored = (string) $order->get_meta( '_fst_ship_mode' );
		if ( '' !== $stored && 'label' !== $stored ) {
			return;
		}
		$service = self::shiptracker();
		if ( ! $service ) {
			return;
		}
		try {
			$result = $service->set_ship_mode( $order_id, [ 'mode' => 'local' ] );
		} catch ( \Throwable $e ) {
			$result = new WP_Error( 'fishotel_pickup_mark', $e->getMessage() );
		}
		if ( is_wp_error( $result ) ) {
			$order->add_order_note( sprintf(
				/* translators: %s = ShipTracker's reason */
				__( 'Local pickup completed, but ShipTracker did not mark it as a local pickup: %s', 'fishotel' ),
				$result->get_error_message()
			) );
		}
	}

	/**
	 * Take ShipTracker's "FisHotel Pickup" side box (and its "Send Pickup
	 * Ready Email" button) off a pickup order's screen: customers choose
	 * their day, and its e-mail is the carrier-style "available for pickup"
	 * one with no day and no address.
	 *
	 * @param string           $screen_id
	 * @param WC_Order|WP_Post $post_or_order
	 */
	public static function hide_shiptracker_box( $screen_id, $post_or_order = null ) {
		$order = null;
		if ( $post_or_order instanceof WC_Order ) {
			$order = $post_or_order;
		} elseif ( $post_or_order instanceof WP_Post && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $post_or_order->ID );
		}
		if ( $order instanceof WC_Order && fishotel_theme_is_pickup_order( $order ) ) {
			remove_meta_box( 'fst-pickup', $screen_id, 'side' );
		}
	}

	/**
	 * What the Shipments box shows for a pickup with no shipment: the day,
	 * and whether Collected can be pressed. Null for any other order.
	 *
	 * @param WC_Order $order
	 * @return array|null { date: Y-m-d or '', day_text, collect: bool (Processing), unpaid: bool (On hold), button: bool, nonce }
	 */
	public static function box_view( $order ) {
		if ( ! $order instanceof WC_Order || self::is_fulfillment( $order ) || ! fishotel_theme_is_pickup_order( $order ) ) {
			return null;
		}
		$date = fishotel_theme_pickup_date( $order );
		$ts   = '' !== $date ? strtotime( $date . ' 12:00:00' ) : false;
		$open = $order->has_status( [ 'processing', 'on-hold' ] );
		return [
			'date'     => $date,
			'day_text' => $ts
				/* translators: %s = the pickup day, e.g. Saturday, December 5, 2026 */
				? sprintf( __( 'Pickup day: %s', 'fishotel' ), date_i18n( 'l, F j, Y', $ts ) )
				: __( 'Pickup day: not chosen yet — set it in the date box.', 'fishotel' ),
			'button'   => $open,
			'open'     => $open,
			'unpaid'   => $order->has_status( 'on-hold' ),
			'nonce'    => $open && function_exists( 'wp_create_nonce' ) ? wp_create_nonce( self::nonce_action( $order->get_id() ) ) : '',
		];
	}
}
