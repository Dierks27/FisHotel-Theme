<?php
/**
 * FisHotel EA Status — per-line "Sent to EA" tracking.
 *
 * Records whether each EA-fulfilled line item has been forwarded to and
 * confirmed by EverythingAquatic. Status is per order line item, stored in
 * item meta so it travels with the line whether the order is standalone or
 * has been pulled into a fulfillment.
 *
 * Storage:
 *   _fishotel_ea_status     not_sent | sent | confirmed
 *   _fishotel_ea_status_at  MySQL datetime of last status change
 *
 * Surface:
 *   - Dropdown + timestamp inside the Shipments meta box (rendered by the
 *     EA Status panel of that meta box's template).
 *   - "EA" column on the orders list — single-character badge whose color
 *     summarizes the order's overall EA status.
 *   - Bulk actions wire via the meta box JS to the AJAX endpoint here.
 *
 * Moved forward by itself (theme 1.36.2, ShipTracker 1.10.2):
 *   - fst_waiting_cost_saved: a shipping cost saved for the order (the
 *     supplier told the shop what the box costs when the order was placed
 *     there) makes every Not Sent supplier line Sent;
 *   - fst_tracking_added: the supplier lines a new shipment covers become
 *     Confirmed (the lines a backorder leaves out stay as they are).
 *   Only forward (Not Sent → Sent → Confirmed), each with its time; a line
 *   already further on keeps its status and time. Setting any status by
 *   hand works as before. With an older ShipTracker the two hooks never run.
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

class FisHotel_EA_Status {

	const META_STATUS    = '_fishotel_ea_status';
	const META_STATUS_AT = '_fishotel_ea_status_at';
	const VALID_STATUSES = [ 'not_sent', 'sent', 'confirmed' ];

	public static function init() {
		add_action( 'wp_ajax_fishotel_ea_status_update', [ __CLASS__, 'ajax_update' ] );

		// ShipTracker 1.10.2: the statuses move forward by themselves.
		add_action( 'fst_waiting_cost_saved', [ __CLASS__, 'on_waiting_cost_saved' ], 10, 3 );
		add_action( 'fst_tracking_added', [ __CLASS__, 'on_tracking_added' ], 10, 3 );

		// Orders list "EA" column — legacy CPT + HPOS list tables.
		add_filter( 'manage_edit-shop_order_columns', [ __CLASS__, 'add_column' ], 25 );
		add_action( 'manage_shop_order_posts_custom_column', [ __CLASS__, 'render_column_cpt' ], 10, 2 );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', [ __CLASS__, 'add_column' ], 25 );
		add_action( 'woocommerce_shop_order_list_table_custom_column', [ __CLASS__, 'render_column_hpos' ], 10, 2 );
	}

	/** AJAX: update one item's EA status. */
	public static function ajax_update() {
		check_ajax_referer( 'fst_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( __( 'Permission denied', 'fishotel' ), 403 );
		}
		$item_id = isset( $_POST['item_id'] ) ? absint( wp_unslash( $_POST['item_id'] ) ) : 0;
		$status  = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		if ( ! $item_id || ! in_array( $status, self::VALID_STATUSES, true ) ) {
			wp_send_json_error( __( 'Invalid input', 'fishotel' ), 400 );
		}
		wc_update_order_item_meta( $item_id, self::META_STATUS, $status );
		wc_update_order_item_meta( $item_id, self::META_STATUS_AT, current_time( 'mysql' ) );
		wp_send_json_success( [
			'item_id' => $item_id,
			'status'  => $status,
			'at'      => current_time( 'mysql' ),
		] );
	}

	/**
	 * Compute the overall EA badge color for an order:
	 *   '' (no EA items), 'green' (all confirmed), 'yellow' (some sent), 'red' (any not_sent).
	 */
	public static function compute_order_badge( $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( (int) $order );
		}
		if ( ! $order instanceof WC_Order ) {
			return '';
		}
		// For a fulfillment, aggregate over its source orders. For a source
		// folded into a fulfillment, defer to the fulfillment (don't show its
		// own column badge — it'd duplicate the fulfillment's).
		if ( function_exists( 'fishotel_is_fulfillment' ) && fishotel_is_fulfillment( $order ) ) {
			$sources = function_exists( 'fishotel_fulfillment_get_sources' )
				? fishotel_fulfillment_get_sources( $order )
				: [];
			$orders = [];
			foreach ( $sources as $sid ) {
				$o = wc_get_order( (int) $sid );
				if ( $o instanceof WC_Order ) {
					$orders[] = $o;
				}
			}
		} else {
			$orders = [ $order ];
		}

		$statuses = [];
		foreach ( $orders as $o ) {
			foreach ( $o->get_items( 'line_item' ) as $item ) {
				if ( ! self::is_ea_item( $item ) ) {
					continue;
				}
				$s = (string) $item->get_meta( self::META_STATUS );
				if ( ! in_array( $s, self::VALID_STATUSES, true ) ) {
					$s = 'not_sent';
				}
				$statuses[] = $s;
			}
		}

		if ( empty( $statuses ) ) {
			return '';
		}
		if ( in_array( 'not_sent', $statuses, true ) ) {
			return 'red';
		}
		if ( in_array( 'sent', $statuses, true ) ) {
			return 'yellow';
		}
		return 'green';
	}

	/** True when the line item is EA-fulfilled (via the medication-store helper). */
	public static function is_ea_item( $item ) {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return false;
		}
		if ( ! function_exists( 'fishotel_is_ea_fulfilled_product' ) ) {
			return false;
		}
		$product_id   = (int) $item->get_product_id();
		$variation_id = (int) $item->get_variation_id();
		if ( ! $product_id ) {
			return false;
		}
		return fishotel_is_ea_fulfilled_product( $product_id, $variation_id );
	}

	// ── Moved forward by itself (ShipTracker 1.10.2) ─────────────────

	/**
	 * A shipping cost was saved, changed or removed on an order
	 * (ShipTracker's `fst_waiting_cost_saved`). A cost that is there now
	 * means the order was placed with the supplier: its Not Sent supplier
	 * lines become Sent. A removal changes nothing. On a combined
	 * (fulfillment) order the lines are those of its source orders — the
	 * ones its EverythingAquatic panel lists.
	 *
	 * @param int        $order_id
	 * @param array|null $now    What waits now (FST_Waiting_Cost::describe()), null when removed.
	 * @param array|null $before What waited before.
	 */
	public static function on_waiting_cost_saved( $order_id, $now = null, $before = null ) {
		// It runs inside ShipTracker's save: nothing it throws may reach there.
		try {
			self::waiting_cost_saved( $order_id, $now );
		} catch ( \Throwable $e ) {
			self::log_failure( 'fst_waiting_cost_saved', is_scalar( $order_id ) ? (string) $order_id : '?', $e );
		}
	}

	/** on_waiting_cost_saved()'s work. */
	private static function waiting_cost_saved( $order_id, $now ) {
		if ( ! is_array( $now ) || ! is_numeric( $order_id ) || (int) $order_id <= 0 ) {
			return;
		}
		$order = wc_get_order( (int) $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$orders = [ $order ];
		if ( function_exists( 'fishotel_is_fulfillment' ) && fishotel_is_fulfillment( $order ) ) {
			$orders = [];
			foreach ( function_exists( 'fishotel_fulfillment_get_sources' ) ? (array) fishotel_fulfillment_get_sources( $order ) : [] as $sid ) {
				$source = wc_get_order( (int) $sid );
				if ( $source instanceof WC_Order ) {
					$orders[] = $source;
				}
			}
		}
		foreach ( $orders as $o ) {
			foreach ( $o->get_items( 'line_item' ) as $item_id => $item ) {
				self::move_forward( $item_id, $item, 'sent' );
			}
		}
	}

	/**
	 * A tracking number was added (ShipTracker's `fst_tracking_added`): for
	 * every shipment row it made, the supplier lines of that row's order
	 * that the row covers become Confirmed. A row's line_item_ids of null
	 * covers every line of its order; an id that is not a line of that
	 * order is left alone.
	 *
	 * @param array $rows   [ { order_id, shipment_id, tracking_number, line_item_ids (int[]|null) } ]
	 * @param array $result ShipTracker's result (not read).
	 * @param array $args   The add's arguments (not read).
	 */
	public static function on_tracking_added( $rows, $result = [], $args = [] ) {
		// It runs inside ShipTracker's add: nothing it throws may reach there.
		try {
			self::tracking_added( $rows );
		} catch ( \Throwable $e ) {
			$ids = [];
			foreach ( is_array( $rows ) ? $rows : [] as $row ) {
				if ( is_array( $row ) && isset( $row['order_id'] ) && is_scalar( $row['order_id'] ) ) {
					$ids[] = (string) $row['order_id'];
				}
			}
			self::log_failure( 'fst_tracking_added', $ids ? implode( ', ', $ids ) : '?', $e );
		}
	}

	/**
	 * A listener failed: written to WooCommerce's log (source
	 * fishotel-ea-status), else PHP's error log. Nothing is shown on the
	 * screen and the statuses already moved stay moved.
	 *
	 * @param string     $hook
	 * @param string     $orders The order id(s) it was for.
	 * @param \Throwable $e
	 */
	private static function log_failure( $hook, $orders, $e ) {
		$text = sprintf( 'Supplier line statuses were not moved on %s for order %s: %s', $hook, $orders, $e->getMessage() );
		try {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( $text, [ 'source' => 'fishotel-ea-status' ] );
				return;
			}
		} catch ( \Throwable $ignored ) {
			// Fall through to PHP's own log.
		}
		error_log( 'FisHotel: ' . $text ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
	}

	/** on_tracking_added()'s work. */
	private static function tracking_added( $rows ) {
		if ( ! is_array( $rows ) ) {
			return;
		}
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['order_id'] ) || ! is_numeric( $row['order_id'] ) || (int) $row['order_id'] <= 0 ) {
				continue;
			}
			$ids = array_key_exists( 'line_item_ids', $row ) ? $row['line_item_ids'] : null;
			if ( null !== $ids && ! is_array( $ids ) ) {
				continue;
			}
			$order = wc_get_order( (int) $row['order_id'] );
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			$covered = null === $ids ? null : array_map( 'intval', $ids );
			foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
				if ( null === $covered || in_array( (int) $item_id, $covered, true ) ) {
					self::move_forward( $item_id, $item, 'confirmed' );
				}
			}
		}
	}

	/**
	 * Set a supplier line's status to $to with the time, only when that is
	 * a step forward (Not Sent → Sent → Confirmed).
	 *
	 * @param int    $item_id
	 * @param mixed  $item
	 * @param string $to 'sent' or 'confirmed'.
	 * @return bool Whether it was written.
	 */
	private static function move_forward( $item_id, $item, $to ) {
		if ( ! self::is_ea_item( $item ) ) {
			return false;
		}
		$order_of = array_flip( self::VALID_STATUSES );
		$current  = (string) $item->get_meta( self::META_STATUS );
		if ( ! isset( $order_of[ $current ] ) ) {
			$current = 'not_sent';
		}
		if ( $order_of[ $to ] <= $order_of[ $current ] ) {
			return false;
		}
		wc_update_order_item_meta( (int) $item_id, self::META_STATUS, $to );
		wc_update_order_item_meta( (int) $item_id, self::META_STATUS_AT, current_time( 'mysql' ) );
		return true;
	}

	// ── Orders list "EA" column ──────────────────────────────────────

	public static function add_column( $columns ) {
		$new = [];
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$new['fishotel_ea'] = __( 'EA', 'fishotel' );
			}
		}
		if ( ! isset( $new['fishotel_ea'] ) ) {
			$new['fishotel_ea'] = __( 'EA', 'fishotel' );
		}
		return $new;
	}

	public static function render_column_cpt( $column, $post_id ) {
		if ( 'fishotel_ea' !== $column ) {
			return;
		}
		self::echo_badge( wc_get_order( (int) $post_id ) );
	}

	public static function render_column_hpos( $column, $order ) {
		if ( 'fishotel_ea' !== $column ) {
			return;
		}
		self::echo_badge( $order instanceof WC_Order ? $order : wc_get_order( (int) $order ) );
	}

	private static function echo_badge( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		// Don't show on a source folded into a fulfillment — its fulfillment
		// row carries the aggregated badge.
		if ( function_exists( 'fishotel_order_get_fulfillment' ) && fishotel_order_get_fulfillment( $order ) ) {
			return;
		}
		$color = self::compute_order_badge( $order );
		if ( '' === $color ) {
			return;
		}
		$bg = [
			'red'    => '#c1483a',
			'yellow' => '#d4903a',
			'green'  => '#5aaa78',
		];
		$tip = [
			'red'    => __( 'One or more EA items have not been sent.', 'fishotel' ),
			'yellow' => __( 'EA items sent, awaiting confirmation.', 'fishotel' ),
			'green'  => __( 'All EA items confirmed by EverythingAquatic.', 'fishotel' ),
		];
		printf(
			'<span title="%s" style="display:inline-block;width:14px;height:14px;border-radius:50%%;background:%s;vertical-align:middle;"></span>',
			esc_attr( $tip[ $color ] ),
			esc_attr( $bg[ $color ] )
		);
	}
}
