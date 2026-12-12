<?php
/**
 * FisHotel Fulfillment Orders — Phase 2.5.
 *
 * Replaces the Phase 2 primary/secondary linking (_fishotel_combined_into)
 * with a dedicated *fulfillment order* entity that aggregates line items
 * from one or more source orders. Source orders stay untouched — their
 * payment data, customer history, and refund target are preserved — while
 * the fulfillment is the single working surface for shipping operations.
 *
 * Entity:
 *   - A regular WC order with custom status `wc-fulfillment`.
 *   - _fishotel_is_fulfillment      = '1'           (fast lookup flag)
 *   - _fishotel_fulfillment_sources = "34168,34159" (source order IDs)
 *   - customer_id = 0, total = 0, no payment data.
 *
 * Source side (single source of truth for the link):
 *   - _fishotel_fulfilled_by_order  = {fulfillment_id}
 *   - _fishotel_fulfillment_orig_ship_date = backup of the source's own
 *     shipping date (cleared while fulfilled so the batch counter only
 *     sees the fulfillment's slot; restored when the order leaves the box).
 *
 * Auto-create runs on woocommerce_payment_complete and is wrapped so it can
 * NEVER fatal the checkout/payment flow; it also honors a kill switch
 * (FISHOTEL_AUTO_FULFILLMENT_OFF constant or the
 * `fishotel_auto_fulfillment` option = '0').
 *
 * Only an order of a logged-in customer is put in a box by itself, with that
 * same account's open orders (v1.34.1). An order placed without logging in
 * stays its own order and gets a note only staff can read, naming the open
 * order(s) with the same e-mail and saying how to combine them by hand (the
 * Combine Orders box on the order screen; Scan Combinable where it lists
 * the pair).
 *
 * A logged-in customer's open orders to one address share ONE box. The
 * payment hook asks join_plan(): when one of them is already in a combined
 * box that can still take an order, the paid order joins THAT box (the
 * third order, the fourth, an invoice paid while the box is open); only
 * when none is in a box is a new one made. The checkout reads the same
 * plan through day_for_next_order(), so the delivery day on its card is the
 * day the box will keep. A box that is closed, fully packed or gone takes
 * no order, and then the checkout does not say the order combines
 * (fishotel_open_order_is_unshipped() in reorder-helpers.php).
 *
 * A box keeps the day its customer was told. An order whose own delivery
 * day is another day that can still happen (an old unpaid order paid
 * later, the checkout lock switched off) is not put in by itself: staff
 * get a note and the yellow box with "Force combine anyway". An order is
 * put in a box by itself once — when it is paid or first turns Processing.
 * One payment at a time does this for a customer (take_customer_lock()).
 * A cancelled order leaves its open box (source_cancelled()).
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

// How a date is written for a person to read (MM-DD-YY) — used by the two
// delivery-date order notes in add_source(). What is saved stays YYYY-MM-DD.
require_once dirname( __DIR__ ) . '/us-dates.php';

/** True when an order is a fulfillment entity. */
function fishotel_is_fulfillment( $order ) {
	return FisHotel_Fulfillment::is_fulfillment( $order );
}

/** Fulfillment ID a source order belongs to, or null when standalone. */
function fishotel_order_get_fulfillment( $order ) {
	return FisHotel_Fulfillment::get_fulfillment( $order );
}

/** Source order IDs aggregated into a fulfillment. */
function fishotel_fulfillment_get_sources( $fulfillment ) {
	return FisHotel_Fulfillment::get_sources( $fulfillment );
}

/** Aggregated fulfillment total — sum of source orders' item subtotals. */
function fishotel_fulfillment_calculate_aggregate_total( $fulfillment ) {
	return FisHotel_Fulfillment::calculate_aggregate_total( $fulfillment );
}

/**
 * Duplicate-shipping sources on a fulfillment: returns the entries
 * beyond the single legitimate single-box charge. Empty unless 2+
 * sources still have unrefunded shipping.
 *
 * @param WC_Order|int $fulfillment
 * @return array<int,array{order:WC_Order,amount:float}>
 */
function fishotel_fulfillment_duplicate_shipping_sources( $fulfillment ) {
	if ( ! $fulfillment instanceof WC_Order ) {
		$fulfillment = wc_get_order( (int) $fulfillment );
	}
	if ( ! $fulfillment instanceof WC_Order ) {
		return [];
	}
	return FisHotel_Fulfillment::duplicate_shipping_sources( $fulfillment );
}

/**
 * Unrefunded shipping still sitting on a source order: total shipping minus
 * any shipping already refunded (summed across all shipping lines + refunds).
 * Returns 0 for non-orders or fully-refunded shipping.
 *
 * @param WC_Order $source_order
 * @return float
 */
function fishotel_source_unrefunded_shipping( $source_order ) {
	if ( ! $source_order instanceof WC_Order ) {
		return 0;
	}
	$shipping_total = (float) $source_order->get_shipping_total();
	if ( $shipping_total <= 0 ) {
		return 0;
	}
	$shipping_refunded = 0.0;
	foreach ( $source_order->get_refunds() as $refund ) {
		if ( ! $refund instanceof WC_Order_Refund ) {
			continue;
		}
		foreach ( $refund->get_items( 'shipping' ) as $refund_item ) {
			$shipping_refunded += abs( (float) $refund_item->get_total() );
		}
	}
	return max( 0, $shipping_total - $shipping_refunded );
}

class FisHotel_Fulfillment {

	const STATUS              = 'wc-fulfillment';
	const STATUS_BARE         = 'fulfillment';
	const STATUS_COLOR        = '#7d6035';

	const META_IS_FULFILLMENT = '_fishotel_is_fulfillment';
	const META_SOURCES        = '_fishotel_fulfillment_sources';
	const META_TOTAL          = '_fishotel_fulfillment_total';
	const META_FULFILLED_BY   = '_fishotel_fulfilled_by_order';
	const META_ORIG_SHIP      = '_fishotel_fulfillment_orig_ship_date';
	const META_SHIP_DATE      = '_fishotel_shipping_date';
	const META_SOURCE_ORDER   = '_fishotel_source_order'; // on copied line items
	const META_SOURCE_LINE_ITEM = '_fishotel_source_line_item_id'; // on copied line items
	const META_MIGRATED       = 'fishotel_fulfillment_migrated_v1';
	// Bumped to v2 in 1.15.2 — totals now use item subtotals, so existing
	// fulfillments must be recalculated.
	const META_TOTALS_BACKFILLED = 'fishotel_fulfillment_totals_backfilled_v2';
	const META_FLAG_DISMISSED = '_fishotel_shipping_flag_dismissed';

	// Piece 4 — visible flag when auto-combine skips on a shipping mismatch.
	const META_COMBINE_SKIPPED_REASON    = '_fishotel_combine_skipped_reason';
	const META_COMBINE_SKIPPED_WITH      = '_fishotel_combine_skipped_with_order_id';
	const META_COMBINE_SKIPPED_DISMISSED = '_fishotel_combine_skipped_dismissed';
	// Set once the "same e-mail as an open order" staff note was written.
	const META_SAME_EMAIL_NOTED          = '_fishotel_same_email_noted';
	// The order the checkout said this one ships with (FisHotel_Checkout_Reuse::mark_piggyback()).
	const META_RIDES_WITH                = '_fishotel_piggyback_of';
	// Set once the "told it combines, but in no box" staff note was written.
	const META_NOT_BOXED_NOTED           = '_fishotel_not_boxed_noted';
	// Set once the payment step has looked at an order the checkout said
	// combines: it is put in a box by itself once, not again when its status
	// changes later (staff may have taken it out on purpose).
	const META_JOIN_LOOKED               = '_fishotel_join_looked';
	// On a box: the orders whose leaving left the box with no shipping paid (already noted).
	const META_NO_SHIPPING_NOTED         = '_fishotel_no_shipping_noted';
	// On a box: the unpaid On hold orders already pointed out on it.
	const META_UNPAID_NOTED              = '_fishotel_unpaid_noted';

	// Why the yellow "not combined by itself" box is on an order.
	const SKIP_ADDRESS = 'shipping_address_mismatch';
	const SKIP_DAY     = 'delivery_day_differs';

	const ACTION_DELETE          = 'fishotel_delete_fulfillment';
	const ACTION_COMBINE_SELECTED = 'fishotel_combine_selected';
	const ACTION_DISMISS_FLAG    = 'fishotel_dismiss_shipping_flag';
	const ACTION_FORCE_COMBINE        = 'fishotel_force_combine';
	const ACTION_DISMISS_COMBINE_FLAG = 'fishotel_dismiss_combine_flag';
	const PAGE_SCAN              = 'fishotel-scan-combinable';
	const COUNT_TRANSIENT        = 'fishotel_open_orders_count';
	// Sortable Delivery Date column. The column itself ("Delivery Date") is
	// registered by the fishotel-shiptracker plugin under the id
	// 'fst_ship_date', reading the _fishotel_shipping_date order meta. We only
	// add the sort affordance + orderby here.
	const DELIVERY_COL           = 'fst_ship_date';

	public static function init() {
		// Fulfillment wrappers never touch stock — the source orders own it.
		// Blocks both reduce (Processing/Completed) and restore (Cancelled/
		// Refunded) so the wrapper is transparent to WC's stock system. Also
		// protects fulfillments created before the _order_stock_reduced meta
		// fix shipped.
		add_filter( 'woocommerce_can_reduce_order_stock',  [ __CLASS__, 'skip_stock_for_fulfillment' ], 10, 2 );
		add_filter( 'woocommerce_can_restore_order_stock', [ __CLASS__, 'skip_stock_for_fulfillment' ], 10, 2 );

		// Custom order status (CPT + HPOS).
		add_action( 'init', [ __CLASS__, 'register_status' ] );
		add_filter( 'wc_order_statuses', [ __CLASS__, 'add_wc_status' ] );
		add_action( 'admin_head', [ __CLASS__, 'status_badge_css' ] );

		// Auto-create on payment — hard-guarded; runs late so the order is
		// fully saved. Priority 99.
		add_action( 'woocommerce_payment_complete', [ __CLASS__, 'maybe_auto_create' ], 99, 1 );
		// An order the checkout said combines, paid another way (On hold, then
		// set to Processing by staff): no payment hook fires for it. It joins
		// once the page that changed the status has finished saving.
		add_action( 'woocommerce_order_status_processing', [ __CLASS__, 'join_when_page_is_done' ], 99, 2 );
		// A cancelled order leaves its open box: its items are not packed and
		// get no tracking number.
		add_action( 'woocommerce_order_status_cancelled', [ __CLASS__, 'source_cancelled' ], 20, 2 );
		// The order that paid a box's shipping was refunded: staff are told
		// when nobody has paid shipping on that box any more.
		add_action( 'woocommerce_order_refunded', [ __CLASS__, 'note_box_shipping_after_refund' ], 30, 2 );

		// One-time, idempotent migration of Phase 2 combined orders.
		add_action( 'admin_init', [ __CLASS__, 'maybe_migrate' ] );
		// One-time backfill of aggregated totals onto pre-1.15.1 fulfillments
		// (which were created with a $0 total).
		add_action( 'admin_init', [ __CLASS__, 'maybe_backfill_totals' ] );

		// Keep fulfillments out of WC Analytics so their aggregated total
		// (now the order total, for the list column) doesn't double-count
		// revenue already attributed to the source orders.
		add_filter( 'woocommerce_analytics_excluded_order_statuses', [ __CLASS__, 'exclude_from_analytics' ] );
		// The status exclusion above only holds while the fulfillment sits in
		// wc-fulfillment; once auto-advanced to shipped/completed its stats row
		// would be re-imported as a normal order. Pin the stats-row status so
		// the wrapper stays excluded for life.
		add_filter( 'woocommerce_analytics_update_order_stats_data', [ __CLASS__, 'pin_analytics_status' ], 10, 2 );
		// One-time: stamp _recorded_sales on pre-existing open fulfillments so
		// completing them doesn't bump product total_sales a second time.
		add_action( 'admin_init', [ __CLASS__, 'maybe_backfill_recorded_sales' ] );

		// "Scan for Combinable Orders" tool under the FisHotel Theme menu.
		add_action( 'admin_menu', [ __CLASS__, 'register_scan_tool' ], 20 );
		add_action( 'admin_post_' . self::ACTION_COMBINE_SELECTED, [ __CLASS__, 'handle_combine_selected' ] );

		// Mirror completion to source orders so each customer's order email
		// fires per WC defaults.
		add_action( 'woocommerce_order_status_changed', [ __CLASS__, 'mirror_status_to_sources' ], 30, 4 );
		// Source→fulfillment refund mirror. Auto-issues a matching refund on the
		// parent fulfillment when a source order is refunded, so the books stay in
		// sync without a duplicate customer email or a second manual click.
		add_action( 'woocommerce_order_refunded', [ __CLASS__, 'mirror_refund_to_fulfillment' ], 20, 2 );
		// Source→fulfillment auto-advance: when every active source has
		// shipped (or completed), bump the fulfillment to match so it doesn't
		// stay stuck in wc-fulfillment forever. Priority 20 runs after
		// ShipTracker's own transitions but before our completion-mirror at
		// priority 30 (which only acts on fulfillment→completed anyway).
		add_action( 'woocommerce_order_status_changed', [ __CLASS__, 'maybe_advance_fulfillment_from_source' ], 20, 4 );
		// ShipTracker fires its own action after a shipment-driven transition.
		add_action( 'fst_status_changed', [ __CLASS__, 'on_fst_status_changed' ], 10, 4 );

		// One-time backfill: re-evaluate existing fulfillments whose sources
		// have already advanced past them (fixes fulfillments stuck in
		// wc-fulfillment from before the auto-advance hook existed).
		add_action( 'admin_init', [ __CLASS__, 'maybe_backfill_fulfillment_advance' ] );

		// Admin orders list: hide fulfilled sources by default; show toggle.
		// The Processing tab is the unified "Open Orders" view — standalones
		// plus the fulfillments themselves (see filter methods).
		add_action( 'pre_get_posts', [ __CLASS__, 'filter_cpt_list_query' ] );
		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', [ __CLASS__, 'filter_hpos_list_query' ] );
		add_filter( 'woocommerce_shop_order_list_table_prepare_items_query_args', [ __CLASS__, 'filter_hpos_list_query' ] );
		add_action( 'restrict_manage_posts', [ __CLASS__, 'render_sources_toggle_cpt' ] );
		add_action( 'woocommerce_order_list_table_restrict_manage_orders', [ __CLASS__, 'render_sources_toggle_hpos' ] );

		// Make the Processing count badge match the unified Open Orders view.
		add_filter( 'views_edit-shop_order', [ __CLASS__, 'override_processing_count' ] );
		add_filter( 'views_woocommerce_page_wc-orders', [ __CLASS__, 'override_processing_count' ] );

		// Customers never see fulfillments in My Account.
		add_filter( 'woocommerce_my_account_my_orders_query', [ __CLASS__, 'hide_fulfillments_from_account' ] );

		// Suppress WC customer-facing emails for the fulfillment entity itself.
		// (It now carries a billing email for label/display, but completing it
		// must not email the customer about a "$X fulfillment" — the per-source
		// completion emails fire via mirror_status_to_sources instead.)
		foreach ( [ 'customer_completed_order', 'customer_processing_order', 'customer_on_hold_order', 'customer_refunded_order', 'customer_partially_refunded_order', 'customer_invoice', 'customer_note' ] as $eid ) {
			add_filter( 'woocommerce_email_enabled_' . $eid, [ __CLASS__, 'suppress_fulfillment_email' ], 10, 2 );
		}

		// "Delete Fulfillment" meta box + handler.
		add_action( 'add_meta_boxes_shop_order', [ __CLASS__, 'register_delete_meta_box' ] );
		add_action( 'add_meta_boxes_woocommerce_page_wc-orders', [ __CLASS__, 'register_delete_meta_box' ] );
		add_action( 'admin_post_' . self::ACTION_DELETE, [ __CLASS__, 'handle_delete' ] );

		// Bright-flag fallback: shipping-refund-pending banner on fulfillment +
		// source order edit pages, with manual (admin-confirmed) refund.
		add_action( 'add_meta_boxes_shop_order', [ __CLASS__, 'register_flag_meta_box' ] );
		add_action( 'add_meta_boxes_woocommerce_page_wc-orders', [ __CLASS__, 'register_flag_meta_box' ] );
		add_action( 'admin_post_' . self::ACTION_DISMISS_FLAG, [ __CLASS__, 'handle_dismiss_flag' ] );

		// Piece 4 — visible "auto-combine skipped" flag + its admin actions.
		add_action( 'add_meta_boxes_shop_order', [ __CLASS__, 'register_combine_skipped_meta_box' ] );
		add_action( 'add_meta_boxes_woocommerce_page_wc-orders', [ __CLASS__, 'register_combine_skipped_meta_box' ] );
		add_action( 'admin_post_' . self::ACTION_FORCE_COMBINE, [ __CLASS__, 'handle_force_combine' ] );
		add_action( 'admin_post_' . self::ACTION_DISMISS_COMBINE_FLAG, [ __CLASS__, 'handle_dismiss_combine_flag' ] );

		// Linkify the _fishotel_source_order line-item meta on the order edit
		// screen (admin order items table). Renames the label and turns the
		// raw ID into a link to the source order's edit page.
		add_filter( 'woocommerce_order_item_display_meta_key', [ __CLASS__, 'linkify_source_meta_key' ], 10, 3 );
		add_filter( 'woocommerce_order_item_display_meta_value', [ __CLASS__, 'linkify_source_meta_value' ], 10, 3 );
		// The raw source line-item id under each combined-box item is only
		// for the code (refund / remove matching) — keep it off the screen.
		add_filter( 'woocommerce_hidden_order_itemmeta', [ __CLASS__, 'hide_source_line_item_meta' ] );

		// Sidebar "Orders" badge: match the in-page Open Orders count.
		// v1.16.0 used woocommerce_menu_order_count, which didn't apply on
		// this build. Two reliable paths instead:
		//   A) Filter wp_count_posts('shop_order') so anything reading the
		//      raw post count gets our Open Orders number.
		//   B) Late-priority admin_menu hook that rewrites the bubble HTML
		//      on the Orders menu item directly (covers HPOS, where the
		//      menu doesn't necessarily read wp_count_posts).
		add_filter( 'wp_count_posts', [ __CLASS__, 'filter_count_posts' ], 10, 2 );
		add_action( 'admin_menu', [ __CLASS__, 'rewrite_menu_badge' ], 999 );
		// Bust the cached count when orders change or fulfillments mutate.
		add_action( 'woocommerce_order_status_changed', [ __CLASS__, 'bust_count_cache' ] );

		// Sortable "Delivery Date" column (legacy + HPOS). The column itself
		// is registered by fishotel-shiptracker under the id 'fst_ship_date';
		// we only add the sort affordance. Priority 20 to run after the
		// plugin's default-priority registration, and both the
		// manage_{screen}_sortable_columns (WP convention) and
		// woocommerce_shop_order_list_table_sortable_columns (HPOS API)
		// filters so we cover whichever WC actually uses.
		add_filter( 'manage_edit-shop_order_sortable_columns', [ __CLASS__, 'add_sortable_delivery_column' ], 20 );
		add_filter( 'manage_woocommerce_page_wc-orders_sortable_columns', [ __CLASS__, 'add_sortable_delivery_column' ], 20 );
		add_filter( 'woocommerce_shop_order_list_table_sortable_columns', [ __CLASS__, 'add_sortable_delivery_column' ], 20 );
		add_action( 'pre_get_posts', [ __CLASS__, 'sort_delivery_cpt' ] );
		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', [ __CLASS__, 'sort_delivery_hpos' ] );
		add_filter( 'woocommerce_shop_order_list_table_prepare_items_query_args', [ __CLASS__, 'sort_delivery_hpos' ] );
	}

	// ── Helpers ──────────────────────────────────────────────────────

	private static function to_order( $order ) {
		if ( $order instanceof WC_Order ) {
			return $order;
		}
		$o = wc_get_order( (int) $order );
		return $o instanceof WC_Order ? $o : null;
	}

	public static function is_fulfillment( $order ) {
		$o = self::to_order( $order );
		return $o ? '1' === (string) $o->get_meta( self::META_IS_FULFILLMENT ) : false;
	}

	/**
	 * Fulfillment wrappers never touch stock — the source orders own that.
	 * Blocks both reduce (on Processing/Completed) and restore (on Cancelled/
	 * Refunded) so the wrapper is transparent to WC's stock system.
	 */
	/**
	 * True when the order is a local pickup (v1.33.0, inc/order-fulfillment/pickup.php):
	 * the customer collects it, so it never goes in a combined box.
	 *
	 * @param int|WC_Order $order
	 * @return bool
	 */
	public static function is_pickup( $order ) {
		return function_exists( 'fishotel_theme_is_pickup_order' ) && fishotel_theme_is_pickup_order( $order );
	}

	/**
	 * True when the order has nothing to put in a box: only gift cards or
	 * other items that are not shipped (fishotel_order_has_nothing_to_ship(),
	 * the one rule, in reorder-helpers.php). v1.36.0.
	 *
	 * @param int|WC_Order $order
	 * @return bool
	 */
	public static function has_nothing_to_ship( $order ) {
		$o = self::to_order( $order );
		return $o instanceof WC_Order && function_exists( 'fishotel_order_has_nothing_to_ship' ) && fishotel_order_has_nothing_to_ship( $o );
	}

	/** True when an order line goes in a box (fishotel_line_ships_in_box()); true when the rule is not loaded. */
	private static function line_ships( $item ) {
		return ! function_exists( 'fishotel_line_ships_in_box' ) || fishotel_line_ships_in_box( $item );
	}

	public static function skip_stock_for_fulfillment( $can, $order ) {
		if ( $order instanceof WC_Order && self::is_fulfillment( $order ) ) {
			return false;
		}
		return $can;
	}

	public static function get_fulfillment( $order ) {
		$o = self::to_order( $order );
		if ( ! $o ) {
			return null;
		}
		$id = (int) $o->get_meta( self::META_FULFILLED_BY );
		return $id > 0 ? $id : null;
	}

	public static function get_sources( $fulfillment ) {
		$o = self::to_order( $fulfillment );
		if ( ! $o ) {
			return [];
		}
		$raw = (string) $o->get_meta( self::META_SOURCES );
		if ( '' === $raw ) {
			return [];
		}
		$ids = array_filter( array_map( 'intval', explode( ',', $raw ) ) );
		return array_values( array_unique( $ids ) );
	}

	/** Human "#A, #B" list of order numbers for the given order IDs. */
	private static function numbers_list( array $ids ) {
		$nums = [];
		foreach ( $ids as $id ) {
			$o = wc_get_order( (int) $id );
			$nums[] = '#' . ( $o instanceof WC_Order ? $o->get_order_number() : (string) $id );
		}
		return implode( ', ', $nums );
	}

	// ── Custom status ────────────────────────────────────────────────

	public static function register_status() {
		register_post_status( self::STATUS, [
			'label'                     => _x( 'Fulfillment', 'Order status', 'fishotel' ),
			'public'                    => false,
			'internal'                  => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: count */
			'label_count'               => _n_noop( 'Fulfillment <span class="count">(%s)</span>', 'Fulfillment <span class="count">(%s)</span>', 'fishotel' ),
		] );
	}

	public static function add_wc_status( $statuses ) {
		$statuses[ self::STATUS ] = _x( 'Fulfillment', 'Order status', 'fishotel' );
		return $statuses;
	}

	public static function status_badge_css() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}
		$relevant = in_array( $screen->id, [ 'edit-shop_order', 'shop_order', 'woocommerce_page_wc-orders' ], true )
			|| ( isset( $screen->post_type ) && 'shop_order' === $screen->post_type );
		if ( ! $relevant ) {
			return;
		}
		printf(
			'<style>.order-status.status-%1$s,mark.order-status.status-%1$s,.status-%1$s>span{background:%2$s !important;color:#fff !important;}</style>',
			esc_attr( self::STATUS_BARE ),
			esc_attr( self::STATUS_COLOR )
		);
	}

	// ── Create / mutate ──────────────────────────────────────────────

	/**
	 * Create a fulfillment aggregating the given source orders. Returns the
	 * fulfillment ID, or null if fewer than one valid source remains.
	 *
	 * @param int[] $source_ids
	 * @return int|null
	 */
	public static function create_fulfillment( array $source_ids ) {
		$sources = [];
		foreach ( array_unique( array_map( 'intval', $source_ids ) ) as $sid ) {
			$o = wc_get_order( $sid );
			// A local pickup (v1.33.0) never goes in a box: refuse the whole
			// box rather than make one the caller did not ask for.
			if ( $o instanceof WC_Order && self::is_pickup( $o ) ) {
				if ( function_exists( 'wc_get_logger' ) ) {
					wc_get_logger()->warning( sprintf( 'Fulfillment create refused: order #%d is a local pickup.', (int) $sid ), [ 'source' => 'fishotel-fulfillment' ] );
				}
				return null;
			}
			// An order with nothing to put in a box (gift cards only, or other
			// items that are not shipped) never goes in one (v1.36.0).
			if ( $o instanceof WC_Order && self::has_nothing_to_ship( $o ) ) {
				if ( function_exists( 'wc_get_logger' ) ) {
					wc_get_logger()->warning( sprintf( 'Fulfillment create refused: order #%d has nothing to put in a box.', (int) $sid ), [ 'source' => 'fishotel-fulfillment' ] );
				}
				return null;
			}
			if ( $o instanceof WC_Order
				&& 'shop_order' === $o->get_type()
				&& ! self::is_fulfillment( $o )
				&& ! self::get_fulfillment( $o ) ) {
				$sources[ $sid ] = $o;
			}
		}
		if ( count( $sources ) < 1 ) {
			return null;
		}

		try {
			$f = new WC_Order();
			$f->set_created_via( 'fishotel_fulfillment' );
			$f->set_customer_id( 0 );
			foreach ( $sources as $sid => $o ) {
				self::copy_line_items( $o, $f, (int) $sid );
			}
			// Display-only customer fields from the first source so Jeff can
			// see who the package belongs to and print labels. Refunds still
			// run through each source order's own payment data.
			$first = reset( $sources );
			if ( $first instanceof WC_Order ) {
				self::copy_customer_fields( $first, $f );
			}
			// Aggregated total becomes the fulfillment's order total so the
			// native orders-list Total column shows it; cached in meta too.
			$total = self::aggregate_total( $sources );
			$f->set_total( $total );
			$f->update_meta_data( self::META_TOTAL, wc_format_decimal( $total ) );
			$f->update_meta_data( self::META_IS_FULFILLMENT, '1' );
			$f->update_meta_data( self::META_SOURCES, implode( ',', array_keys( $sources ) ) );
			$earliest = self::earliest_ship_date( $sources );
			if ( '' !== $earliest ) {
				$f->update_meta_data( self::META_SHIP_DATE, $earliest );
			}
			$f->set_status( self::STATUS_BARE );
			// Stock is authoritatively tracked on the source orders — never on the
			// fulfillment wrapper. Mark it reduced so WC skips it on every future
			// transition (Processing, Completed, Cancelled, Refunded).
			$f->update_meta_data( '_order_stock_reduced', 'yes' );
			// Same for product total_sales: the sources already counted their
			// sales, so wc_update_total_sales_counts() must treat the wrapper as
			// recorded or completing it bumps every product's sales a 2nd time.
			$f->update_meta_data( '_recorded_sales', 'yes' );
			$f->save();
			$ff_id = $f->get_id();

			foreach ( $sources as $o ) {
				self::attach_source( $o, $ff_id );
			}
			$f->add_order_note( sprintf(
				/* translators: %s = list of order numbers */
				__( 'Created from orders %s.', 'fishotel' ),
				self::numbers_list( array_keys( $sources ) )
			) );
			foreach ( $sources as $o ) {
				self::note_unpaid_source( $f, $o );
			}
			$f->save();
			self::bust_count_cache();
			return $ff_id;
		} catch ( \Throwable $e ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Fulfillment create failed: ' . $e->getMessage(), [ 'source' => 'fishotel-fulfillment' ] );
			}
			return null;
		}
	}

	/**
	 * Add one more source order to an existing fulfillment. Returns true on
	 * success.
	 */
	public static function add_source( $fulfillment_id, $source_id ) {
		$f = wc_get_order( (int) $fulfillment_id );
		$o = wc_get_order( (int) $source_id );
		if ( ! $f instanceof WC_Order || ! self::is_fulfillment( $f ) ) {
			return false;
		}
		// Only an OPEN fulfillment can take another box-mate. A source added to
		// a shipped/completed fulfillment is hidden from the orders list and
		// never advanced — it would silently fall out of the daily workflow.
		if ( ! $f->has_status( self::STATUS_BARE ) ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->warning( sprintf( 'Fulfillment add_source refused: #FF-%d is %s, not open.', $f->get_id(), $f->get_status() ), [ 'source' => 'fishotel-fulfillment' ] );
			}
			return false;
		}
		if ( ! $o instanceof WC_Order || 'shop_order' !== $o->get_type() || self::is_fulfillment( $o ) || self::get_fulfillment( $o ) ) {
			return false;
		}
		// A local pickup (v1.33.0) never goes in a box.
		if ( self::is_pickup( $o ) ) {
			return false;
		}
		// Nor an order with nothing to put in a box (v1.36.0).
		if ( self::has_nothing_to_ship( $o ) ) {
			return false;
		}
		try {
			self::copy_line_items( $o, $f, (int) $source_id );
			$sources   = self::get_sources( $f );
			$sources[] = (int) $source_id;
			$sources   = array_values( array_unique( $sources ) );
			$f->update_meta_data( self::META_SOURCES, implode( ',', $sources ) );

			// Customer fields: copy when the fulfillment has none yet; warn (but
			// don't overwrite) if the new source's customer differs.
			$existing_email = strtolower( trim( (string) $f->get_billing_email() ) );
			$new_email      = strtolower( trim( (string) $o->get_billing_email() ) );
			if ( '' === $existing_email && '' === trim( (string) $f->get_billing_last_name() ) ) {
				self::copy_customer_fields( $o, $f );
			} elseif ( '' !== $new_email && '' !== $existing_email && $new_email !== $existing_email ) {
				$f->add_order_note( sprintf(
					/* translators: 1: order number, 2: new email, 3: existing email */
					__( 'Warning: added order #%1$s belongs to a different customer (%2$s) than this fulfillment (%3$s).', 'fishotel' ),
					$o->get_order_number(),
					$new_email,
					$existing_email
				) );
			}

			// Recompute the aggregated total across all current sources.
			$total = self::aggregate_total_from_ids( $sources, $f );
			$f->set_total( $total );
			$f->update_meta_data( self::META_TOTAL, wc_format_decimal( $total ) );

			// Delivery date: the box ships on the EARLIEST date any source
			// customer chose that has not passed (same rule create_fulfillment
			// applies, fishotel_day_a_box_keeps()). Without
			// this, a manually/force-combined order whose customer picked an
			// earlier day silently inherits the fulfillment's later date.
			// attach_source() clears the source's own date right after this,
			// so decide here while it's still readable. The meta keeps the
			// year-first date (strcmp() below relies on it); the two notes
			// show it month-day-year (1.30.1).
			// A day that has passed never wins over a day that can still
			// happen: a box left on a passed day takes the day the new order's
			// customer just chose (and was e-mailed), and a box with a real
			// day is not moved back to a source's passed one.
			$src_date = (string) $o->get_meta( self::META_SHIP_DATE );
			$ff_date  = (string) $f->get_meta( self::META_SHIP_DATE );
			$keep     = function_exists( 'fishotel_day_a_box_keeps' )
				? fishotel_day_a_box_keeps( [ $src_date, $ff_date ] )
				: ( ( '' !== $src_date && ( '' === $ff_date || strcmp( $src_date, $ff_date ) < 0 ) ) ? $src_date : $ff_date );
			if ( '' !== $src_date && $keep === $src_date && $src_date !== $ff_date ) {
				$f->update_meta_data( self::META_SHIP_DATE, $src_date );
				$f->add_order_note( sprintf(
					/* translators: 1: order number, 2: new date, 3: previous date or "none" */
					__( 'Delivery date moved to %2$s — order #%1$s chose it (was %3$s).', 'fishotel' ),
					$o->get_order_number(),
					FisHotel_Theme_US_Dates::show( $src_date ),
					'' !== $ff_date ? FisHotel_Theme_US_Dates::show( $ff_date ) : __( 'none', 'fishotel' )
				) );
			} elseif ( '' !== $src_date && $src_date !== $ff_date ) {
				$o->add_order_note( sprintf(
					/* translators: 1: requested date, 2: fulfillment ID, 3: fulfillment date */
					__( 'Requested delivery date %1$s superseded by fulfillment #FF-%2$d, which ships on %3$s.', 'fishotel' ),
					FisHotel_Theme_US_Dates::show( $src_date ),
					(int) $f->get_id(),
					FisHotel_Theme_US_Dates::show( $ff_date )
				) );
			}
			$f->save();

			self::attach_source( $o, $f->get_id() );
			$f->add_order_note( sprintf(
				/* translators: %s = order number */
				__( 'Added order #%s to this fulfillment.', 'fishotel' ),
				$o->get_order_number()
			) );
			self::note_unpaid_source( $f, $o );
			$f->save();
			return true;
		} catch ( \Throwable $e ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Fulfillment add_source failed: ' . $e->getMessage(), [ 'source' => 'fishotel-fulfillment' ] );
			}
			return false;
		}
	}

	/**
	 * Copy a source order's product line items into the fulfillment — the
	 * lines that go in the box only. A gift card or another item that is not
	 * shipped stays on the customer's own order (fishotel_line_ships_in_box(),
	 * v1.36.0) and is delivered the way it always is.
	 */
	private static function copy_line_items( WC_Order $from, WC_Order $to, $source_id ) {
		foreach ( $from->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			if ( ! self::line_ships( $item ) ) {
				continue;
			}
			$new = new WC_Order_Item_Product();
			$new->set_name( $item->get_name() );
			$new->set_product_id( $item->get_product_id() );
			$new->set_variation_id( $item->get_variation_id() );
			$new->set_quantity( $item->get_quantity() );
			$new->set_tax_class( $item->get_tax_class() );
			$new->set_subtotal( $item->get_subtotal() );
			$new->set_total( $item->get_total() );
			// Preserve variation attribute meta (e.g. "Size: 1oz") for display,
			// plus the theme's hidden invoice-fish flags (theme 1.25+) so the
			// Batch plugin's pick list reads the copied line like the source's.
			$keep_hidden = class_exists( 'FisHotel_Invoice_Lines' ) ? FisHotel_Invoice_Lines::copied_item_meta_keys() : [];
			foreach ( $item->get_meta_data() as $meta ) {
				$data = $meta->get_data();
				if ( ! isset( $data['key'], $data['value'] ) ) {
					continue;
				}
				if ( 0 !== strpos( (string) $data['key'], '_' ) || in_array( (string) $data['key'], $keep_hidden, true ) ) {
					$new->add_meta_data( $data['key'], $data['value'] );
				}
			}
			$new->add_meta_data( self::META_SOURCE_ORDER, (int) $source_id );
			$new->add_meta_data( self::META_SOURCE_LINE_ITEM, (int) $item->get_id() );
			$to->add_item( $new );
		}
	}

	/** Copy display-only billing + shipping fields from a source onto the fulfillment. */
	private static function copy_customer_fields( WC_Order $from, WC_Order $to ) {
		$to->set_address( $from->get_address( 'billing' ), 'billing' );
		$to->set_address( $from->get_address( 'shipping' ), 'shipping' );
	}

	/**
	 * Aggregated fulfillment total = sum of the item subtotals of the source
	 * orders' lines that go in the box (what's actually in the box: no
	 * shipping, tax, refunds, and — v1.36.0 — no gift card or other line that
	 * is not shipped, fishotel_line_ships_in_box()). For an order of lines
	 * that all ship this is its items subtotal, as before.
	 */
	private static function aggregate_total( array $source_orders, $box = null ) {
		$total = 0.0;
		foreach ( $source_orders as $o ) {
			if ( ! $o instanceof WC_Order ) {
				continue;
			}
			foreach ( $o->get_items( 'line_item' ) as $item_id => $item ) {
				if ( ! is_object( $item ) || ! method_exists( $item, 'get_subtotal' ) ) {
					continue;
				}
				// A box made before v1.36.0 may hold a copy of such a line: its
				// total keeps counting it, so its lines and total agree.
				if ( self::line_ships( $item ) || ( $box instanceof WC_Order && self::find_fulfillment_line_for_source_line( $box, (int) $o->get_id(), (int) $item_id ) > 0 ) ) {
					$total += (float) $item->get_subtotal();
				}
			}
		}
		return $total;
	}

	/** Sum of the given source order IDs' item subtotals ($box: the box they are in, see aggregate_total()). */
	private static function aggregate_total_from_ids( array $ids, $box = null ) {
		$orders = [];
		foreach ( $ids as $id ) {
			$o = wc_get_order( (int) $id );
			if ( $o instanceof WC_Order ) {
				$orders[] = $o;
			}
		}
		return self::aggregate_total( $orders, $box );
	}

	/**
	 * Public aggregate-total calculator for a fulfillment: sum of its source
	 * orders' item subtotals.
	 *
	 * @param int|WC_Order $fulfillment
	 * @return float
	 */
	public static function calculate_aggregate_total( $fulfillment ) {
		$ff = self::to_order( $fulfillment );
		if ( ! $ff instanceof WC_Order ) {
			return 0.0;
		}
		return self::aggregate_total_from_ids( self::get_sources( $ff ), $ff );
	}

	/**
	 * The day a new box keeps (Y-m-d string), or '' when no source has one:
	 * the earliest source day that has not passed; the earliest of all when
	 * every one has passed (fishotel_day_a_box_keeps()).
	 */
	private static function earliest_ship_date( array $sources ) {
		$dates = [];
		foreach ( $sources as $o ) {
			$d = (string) $o->get_meta( self::META_SHIP_DATE );
			if ( '' !== $d ) {
				$dates[] = $d;
			}
		}
		if ( empty( $dates ) ) {
			return '';
		}
		if ( function_exists( 'fishotel_day_a_box_keeps' ) ) {
			return fishotel_day_a_box_keeps( $dates );
		}
		sort( $dates );
		return $dates[0];
	}

	/** Tag a source: back up + clear its ship date, link it, note it. */
	private static function attach_source( WC_Order $o, $ff_id ) {
		$orig = $o->get_meta( self::META_SHIP_DATE );
		if ( '' !== $orig && null !== $orig ) {
			$o->update_meta_data( self::META_ORIG_SHIP, $orig );
		}
		$o->delete_meta_data( self::META_SHIP_DATE );
		$o->update_meta_data( self::META_FULFILLED_BY, (int) $ff_id );
		$o->add_order_note( sprintf(
			/* translators: %d = fulfillment ID */
			__( 'Added to fulfillment #FF-%d.', 'fishotel' ),
			(int) $ff_id
		) );
		$o->save();
	}

	/** Untag a source: restore its ship date, clear link metas, note it. */
	private static function detach_source( WC_Order $o, $ff_id, $reason ) {
		$orig = $o->get_meta( self::META_ORIG_SHIP );
		if ( '' !== $orig && null !== $orig ) {
			$o->update_meta_data( self::META_SHIP_DATE, $orig );
		}
		$o->delete_meta_data( self::META_FULFILLED_BY );
		$o->delete_meta_data( self::META_ORIG_SHIP );
		$o->add_order_note( $reason, false ); // false = staff only
		$o->save();
	}

	/** Delete a fulfillment; its orders are on their own again. */
	public static function delete_fulfillment( $fulfillment_id ) {
		$f = wc_get_order( (int) $fulfillment_id );
		if ( ! $f instanceof WC_Order || ! self::is_fulfillment( $f ) ) {
			return false;
		}
		$ff_id = $f->get_id();
		foreach ( self::get_sources( $f ) as $sid ) {
			$o = wc_get_order( (int) $sid );
			if ( $o instanceof WC_Order ) {
				self::detach_source( $o, $ff_id, sprintf(
					/* translators: %d = fulfillment ID */
					__( 'Taken out of deleted fulfillment #FF-%d.', 'fishotel' ),
					$ff_id
				) );
			}
		}
		$f->delete( true );
		self::bust_count_cache();
		return true;
	}

	// ── An order leaves its box ──────────────────────────────────────

	/**
	 * An order turned Cancelled. When it sits in a combined box that is
	 * still open and none of it has been packed, it is taken out: its lines
	 * leave the box's list (so they are not packed), it is no longer one of
	 * the box's orders (so ShipTracker gives it no tracking number and the
	 * customer is not told it shipped), and both the order and the box get a
	 * note. The other orders stay as they are. A box left with no order is
	 * closed as Cancelled.
	 *
	 * When part of the order was already packed or refunded, or the box has
	 * shipped, nothing is changed here; an open box then gets a note asking
	 * staff to look. Stock is not touched here in any case: WooCommerce's own
	 * cancel step does what it always did for the cancelled order.
	 *
	 * @param int           $order_id
	 * @param WC_Order|null $order
	 */
	public static function source_cancelled( $order_id, $order = null ) {
		try {
			if ( ! $order instanceof WC_Order ) {
				$order = wc_get_order( (int) $order_id );
			}
			if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() || self::is_fulfillment( $order ) ) {
				return;
			}
			$ff_id = (int) self::get_fulfillment( $order );
			$f     = $ff_id > 0 ? wc_get_order( $ff_id ) : null;
			if ( ! $f instanceof WC_Order || ! self::is_fulfillment( $f ) || ! $f->has_status( self::STATUS_BARE ) ) {
				return; // in no box, or the box has shipped / is closed: history stays as it is
			}
			$sid   = (int) $order->get_id();
			$lines = [];
			$packed = fishotel_order_has_shipped_line( $order ) || fishotel_order_has_shiptracker_shipment( $order );
			foreach ( $f->get_items( 'line_item' ) as $item_id => $item ) {
				if ( (int) $item->get_meta( self::META_SOURCE_ORDER ) !== $sid ) {
					continue;
				}
				$lines[] = $item_id;
				if ( 'shipped' === (string) $item->get_meta( '_fishotel_line_status' ) ) {
					$packed = true;
				}
			}
			// A refund on this order that was copied onto the box points at the
			// box's lines for it: taking those lines away would leave the box's
			// refund records pointing at nothing.
			foreach ( (array) $f->get_refunds() as $refund ) {
				if ( is_object( $refund ) && method_exists( $refund, 'get_meta' ) && (int) $refund->get_meta( '_fishotel_mirror_source_order_id' ) === $sid ) {
					$packed = true;
				}
			}
			if ( $packed ) {
				$f->add_order_note( sprintf(
					/* translators: %s = order number */
					__( 'Order #%s was cancelled, but some of its items were already marked shipped or refunded, so it was left in this box. What to do: check what was packed, and do not pack or ship the rest of that order.', 'fishotel' ),
					$order->get_order_number()
				), false );
				return;
			}

			foreach ( $lines as $item_id ) {
				$f->remove_item( $item_id );
			}
			$sources = array_values( array_diff( self::get_sources( $f ), [ $sid ] ) );
			$f->update_meta_data( self::META_SOURCES, implode( ',', $sources ) );
			$total = self::aggregate_total_from_ids( $sources, $f );
			$f->set_total( $total );
			$f->update_meta_data( self::META_TOTAL, wc_format_decimal( $total ) );
			$f->save();

			self::detach_source( $order, $ff_id, sprintf(
				/* translators: %d = fulfillment ID */
				__( 'Taken out of combined box #FF-%d: this order was cancelled.', 'fishotel' ),
				$ff_id
			) );
			$f->add_order_note( sprintf(
				/* translators: %s = order number */
				__( 'Order #%s was cancelled and taken out of this box. Its items are no longer on this box\'s list: do not pack them.', 'fishotel' ),
				$order->get_order_number()
			), false );

			if ( empty( $sources ) ) {
				$f->update_status( 'cancelled', __( 'Every order in this box was cancelled. The box was closed.', 'fishotel' ) );
			} else {
				self::note_if_no_shipping_paid( $f, $order, __( 'cancelled', 'fishotel' ) );
			}
			self::bust_count_cache();
		} catch ( \Throwable $e ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Taking a cancelled order out of its box failed: ' . $e->getMessage(), [ 'source' => 'fishotel-fulfillment' ] );
			}
		}
	}

	/**
	 * woocommerce_order_refunded: an order in a combined box was refunded.
	 * When it carried a shipping charge and, after the refund, no live order
	 * in the box has any shipping left paid, staff are told on the box.
	 *
	 * @param int $order_id  The order that was refunded.
	 * @param int $refund_id Not used.
	 */
	public static function note_box_shipping_after_refund( $order_id, $refund_id = 0 ) {
		try {
			$order = wc_get_order( (int) $order_id );
			if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() || self::is_fulfillment( $order ) ) {
				return;
			}
			$ff_id = (int) self::get_fulfillment( $order );
			$f     = $ff_id > 0 ? wc_get_order( $ff_id ) : null;
			if ( ! $f instanceof WC_Order || ! self::is_fulfillment( $f ) || ! $f->has_status( self::STATUS_BARE ) ) {
				return;
			}
			self::note_if_no_shipping_paid( $f, $order, __( 'refunded', 'fishotel' ) );
		} catch ( \Throwable $e ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Box shipping check after a refund failed: ' . $e->getMessage(), [ 'source' => 'fishotel-fulfillment' ] );
			}
		}
	}

	/**
	 * $left carried a shipping charge and was just cancelled or refunded.
	 * When no order still in the box (and still alive) has shipping paid,
	 * write ONE note on the box, for staff only: nobody has paid shipping on
	 * it now, and what to do. Once per order that left.
	 *
	 * @param WC_Order $f    The box.
	 * @param WC_Order $left The order that was cancelled or refunded.
	 * @param string   $how  "cancelled" or "refunded".
	 */
	private static function note_if_no_shipping_paid( WC_Order $f, WC_Order $left, $how ) {
		if ( (float) $left->get_shipping_total() <= 0 ) {
			return; // it never carried the box's shipping charge
		}
		$alive = 0;
		foreach ( self::get_sources( $f ) as $sid ) {
			$o = wc_get_order( (int) $sid );
			if ( ! $o instanceof WC_Order || $o->has_status( [ 'cancelled', 'refunded', 'failed' ] ) ) {
				continue;
			}
			$alive++;
			if ( fishotel_source_unrefunded_shipping( $o ) > 0 ) {
				return; // shipping is still paid on this box
			}
		}
		if ( 0 === $alive ) {
			return; // nothing left to ship in it
		}
		$noted = array_filter( array_map( 'intval', explode( ',', (string) $f->get_meta( self::META_NO_SHIPPING_NOTED ) ) ) );
		if ( in_array( (int) $left->get_id(), $noted, true ) ) {
			return;
		}
		$noted[] = (int) $left->get_id();
		$f->update_meta_data( self::META_NO_SHIPPING_NOTED, implode( ',', $noted ) );
		$f->save();
		$f->add_order_note( sprintf(
			/* translators: 1: order number, 2: "cancelled" or "refunded" */
			__( 'No shipping is paid on this box now: order #%1$s, which carried its shipping charge, was %2$s. What to do: charge the customer for shipping on one of the orders still in this box, or decide to ship it without a charge.', 'fishotel' ),
			$left->get_order_number(),
			$how
		), false );
	}

	/**
	 * An order that is On hold and has no payment date (a check on its way)
	 * went into a box: the box says so once, for staff only, so its items
	 * are not packed before the money is there.
	 */
	private static function note_unpaid_source( WC_Order $f, WC_Order $o ) {
		if ( ! $o->has_status( 'on-hold' ) || ! method_exists( $o, 'get_date_paid' ) || null !== $o->get_date_paid() ) {
			return;
		}
		$noted = array_filter( array_map( 'intval', explode( ',', (string) $f->get_meta( self::META_UNPAID_NOTED ) ) ) );
		if ( in_array( (int) $o->get_id(), $noted, true ) ) {
			return;
		}
		$noted[] = (int) $o->get_id();
		$f->update_meta_data( self::META_UNPAID_NOTED, implode( ',', $noted ) );
		$f->add_order_note( sprintf(
			/* translators: %s = order number */
			__( 'Order #%s is On hold and not paid yet. What to do: do not pack its items until it is paid. If it is cancelled it leaves this box by itself.', 'fishotel' ),
			$o->get_order_number()
		), false );
	}

	// ── Auto-create on payment ───────────────────────────────────────

	/** True when auto-combine is disabled via constant or option. */
	private static function auto_disabled() {
		if ( defined( 'FISHOTEL_AUTO_FULFILLMENT_OFF' ) && FISHOTEL_AUTO_FULFILLMENT_OFF ) {
			return true;
		}
		return '0' === (string) get_option( 'fishotel_auto_fulfillment', '1' );
	}

	/**
	 * On payment complete, put the new order in the box the same customer's
	 * open orders to the same address share: the combined box one of them is
	 * already in when that box can still take an order, else a new box made
	 * from them and this order (join_plan()).
	 *
	 * A box keeps the day its customer was told: an order whose own delivery
	 * day is another day that can still happen is NOT put in by itself — it
	 * stays its own order and staff are told (note_days_differ()).
	 *
	 * Wrapped end-to-end so a failure can never break the payment flow.
	 */
	public static function maybe_auto_create( $order_id ) {
		self::$handled[ (int) $order_id ] = true;
		if ( self::auto_disabled() ) {
			// Combining is switched off. An order the checkout said combines
			// is then in no box: staff are told once, and what to do.
			try {
				self::note_if_told_but_not_boxed( $order_id, true );
			} catch ( \Throwable $e ) {
				unset( $e ); // never break the payment flow
			}
			return;
		}
		$lock = '';
		try {
			$order = wc_get_order( (int) $order_id );
			if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) {
				return;
			}
			if ( self::is_fulfillment( $order ) || self::get_fulfillment( $order ) ) {
				return; // Already a fulfillment or already a source.
			}
			// A local pickup (v1.33.0) is collected by the customer: it never
			// rides in a box, and nothing is combined with it.
			if ( self::is_pickup( $order ) ) {
				return;
			}
			// Only gift cards or other items that are not shipped (v1.36.0):
			// nothing goes in a box, so it joins none and makes none.
			if ( self::has_nothing_to_ship( $order ) ) {
				return;
			}

			// An order placed without logging in (v1.34.1) is never put in a
			// box with another order by itself. It stays its own order, and
			// staff are told.
			if ( (int) $order->get_customer_id() <= 0 ) {
				self::note_same_email_open_orders( $order );
				return;
			}

			// One payment at a time builds or joins a box for a customer. Two
			// payments of one customer in the same moment would otherwise each
			// make a box of the same orders.
			$lock = self::take_customer_lock( (int) $order->get_customer_id() );

			// The order the checkout said combines is looked at once (see
			// join_when_page_is_done()).
			if ( (int) $order->get_meta( self::META_RIDES_WITH ) > 0 && '1' !== (string) $order->get_meta( self::META_JOIN_LOOKED ) ) {
				$order->update_meta_data( self::META_JOIN_LOOKED, '1' );
				$order->save();
			}

			$fish = function_exists( 'fishotel_new_order_holds_fish' ) ? fishotel_new_order_holds_fish( $order ) : null;
			$plan = self::join_plan( $order, $order->get_id(), $fish );
			foreach ( $plan['differing'] as $candidate ) {
				$order->add_order_note( sprintf(
					/* translators: %s = order number */
					__( 'Auto-combine skipped: shipping address differs from order #%s.', 'fishotel' ),
					$candidate->get_order_number()
				) );
			}

			$own  = (string) $order->get_meta( self::META_SHIP_DATE );
			$told = false; // staff were told why this order is in no box

			if ( $plan['box'] > 0 ) {
				// One of the customer's open orders is already in a combined box
				// that has not shipped: this order joins it — when its day is the
				// box's day — and so does any other open order of theirs to this
				// address still on its own, by the same rule.
				$box     = wc_get_order( $plan['box'] );
				$box_day = $box instanceof WC_Order ? (string) $box->get_meta( self::META_SHIP_DATE ) : '';
				if ( fishotel_days_agree( $own, $box_day ) ) {
					self::add_source( $plan['box'], $order->get_id() );
					$keeps = fishotel_day_is_ahead( $box_day ) ? $box_day : $own;
					foreach ( $plan['loose'] as $oid ) {
						$loose = wc_get_order( $oid );
						if ( $loose instanceof WC_Order && fishotel_days_agree( $keeps, (string) $loose->get_meta( self::META_SHIP_DATE ) ) ) {
							self::add_source( $plan['box'], $oid );
						}
					}
				} elseif ( $plan['box_order'] instanceof WC_Order ) {
					self::note_days_differ( $order, $plan['box_order'], $own, $box_day, (int) $plan['box'] );
					$told = true;
				}
			} elseif ( ! empty( $plan['loose'] ) ) {
				// No box yet: make one from this order and the open orders whose
				// delivery day agrees with it.
				$keeps = fishotel_day_is_ahead( $own ) ? $own : '';
				$with  = [];
				$other = null;
				foreach ( $plan['loose'] as $oid ) {
					$loose = wc_get_order( $oid );
					if ( ! $loose instanceof WC_Order ) {
						continue;
					}
					$day = (string) $loose->get_meta( self::META_SHIP_DATE );
					if ( ! fishotel_days_agree( $keeps, $day ) ) {
						if ( null === $other ) {
							$other = $loose;
						}
						continue;
					}
					if ( '' === $keeps && fishotel_day_is_ahead( $day ) ) {
						$keeps = $day;
					}
					$with[] = (int) $oid;
				}
				if ( ! empty( $with ) ) {
					self::create_fulfillment( array_merge( $with, [ $order->get_id() ] ) );
				} elseif ( $other instanceof WC_Order ) {
					self::note_days_differ( $order, $other, $own, (string) $other->get_meta( self::META_SHIP_DATE ), 0 );
					$told = true;
				}
			} elseif ( ! empty( $plan['differing'] ) ) {
				// Nothing combined despite an open order — surface it loudly to
				// admin (Piece 4) against the most recent differing candidate.
				self::flag_combine_skipped( $order, $plan['differing'][0] );
			}

			// v1.36.0: the customer's open order to this address ships too soon to
			// add this one to: one staff note, naming it and how to combine by hand.
			if ( ! $told && ! empty( $plan['too_soon'] ) ) {
				$told = self::note_too_soon( $order->get_id(), $plan['too_soon'][0], (bool) $fish );
			}
			if ( ! $told ) {
				self::note_if_told_but_not_boxed( $order->get_id() );
			}
			// An account's order whose e-mail is also on an open order that is
			// not this account's (placed without logging in): never combined
			// by itself; staff are told, as for an order without an account.
			$after = wc_get_order( (int) $order_id );
			if ( $after instanceof WC_Order && ! self::get_fulfillment( $after ) ) {
				self::note_same_email_open_orders( $after );
			}
		} catch ( \Throwable $e ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Fulfillment auto-create failed: ' . $e->getMessage(), [ 'source' => 'fishotel-fulfillment' ] );
			}
			// Swallow — payment must complete regardless.
		} finally {
			self::give_customer_lock( $lock );
		}
	}

	/**
	 * A short lock per customer account around the payment step (MySQL /
	 * MariaDB GET_LOCK through $wpdb). Returns the lock's name when it is
	 * held, '' when it could not be had in ten seconds or the database has
	 * no such lock — the payment step then goes on without one, as it did
	 * before: a missing lock must never leave a paid order out of its box.
	 *
	 * Once the lock is held, what this request read earlier about the
	 * customer's orders may be out of date (the other payment has just
	 * finished), so the request's own in-memory cache is emptied.
	 *
	 * @param int $customer_id
	 * @return string
	 */
	private static function take_customer_lock( $customer_id ) {
		global $wpdb;
		if ( (int) $customer_id <= 0 || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return '';
		}
		$name = 'fishotel_box_' . (int) $customer_id;
		$got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, 10 ) );
		if ( '1' !== (string) $got ) {
			return '';
		}
		if ( function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
		return $name;
	}

	/** Give back a lock take_customer_lock() returned ('' = none was held). */
	private static function give_customer_lock( $name ) {
		global $wpdb;
		if ( '' === (string) $name || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
			return;
		}
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', (string) $name ) );
	}

	/**
	 * A paid order was not put in a box with the customer's open order
	 * because their delivery days differ and both can still happen. Putting
	 * it in would move one of the two to a day its customer was not told.
	 * Staff get ONE note only they can read, and the yellow box on the order
	 * screen with "Force combine anyway" and "Dismiss flag".
	 *
	 * @param WC_Order $order     The order just paid.
	 * @param WC_Order $candidate The customer's open order it was not combined with.
	 * @param string   $own       This order's day (YYYY-MM-DD).
	 * @param string   $their     The other order's (or its box's) day.
	 * @param int      $box_id    The combined box the other order is in, 0 when none.
	 */
	private static function note_days_differ( WC_Order $order, WC_Order $candidate, $own, $their, $box_id ) {
		$text = sprintf(
			/* translators: 1: other order number, 2: this order's day, 3: the other day */
			__( 'Not put in a box with open order #%1$s by itself: the delivery days differ. This order: %2$s. Order #%1$s: %3$s.', 'fishotel' ),
			$candidate->get_order_number(),
			FisHotel_Theme_US_Dates::show( (string) $own ),
			FisHotel_Theme_US_Dates::show( (string) $their )
		);
		if ( (int) $box_id > 0 ) {
			/* translators: %d = combined box number */
			$text .= ' ' . sprintf( __( 'That order is in combined box #FF-%d.', 'fishotel' ), (int) $box_id );
		}
		if ( (int) $order->get_meta( self::META_RIDES_WITH ) > 0 && (float) $order->get_shipping_total() <= 0 ) {
			$text .= ' ' . __( 'The checkout charged no shipping on this order.', 'fishotel' );
		}
		$text .= ' ' . __( 'What to do: agree one delivery day with the customer. To ship the orders in one box, press "Force combine anyway" in the yellow box on this order: the box then takes the earlier of the two days, so tell the customer. To ship them apart, press "Dismiss flag".', 'fishotel' );
		$order->update_meta_data( self::META_NOT_BOXED_NOTED, '1' ); // this note says it all: no second one
		$order->save();
		// false = a private note: staff only, never e-mailed, never in My Account.
		$order->add_order_note( $text, false );
		self::flag_combine_skipped( $order, $candidate, self::SKIP_DAY );
	}

	/**
	 * A paid order was not put with the customer's open order because that
	 * order's box ships too soon to add it to (v1.36.0). Staff get ONE note,
	 * only they can read it, and it says what to do. Returns true when the
	 * order is still in no box (the note was written now or before).
	 *
	 * @param int      $order_id
	 * @param WC_Order $candidate The customer's open order it did not join.
	 * @param bool     $fish      The paid order holds a live fish.
	 * @return bool
	 */
	private static function note_too_soon( $order_id, WC_Order $candidate, $fish ) {
		$order = wc_get_order( (int) $order_id ); // read again: add_source() may have saved its own copy
		if ( ! $order instanceof WC_Order || self::get_fulfillment( $order ) ) {
			return false;
		}
		if ( '1' === (string) $order->get_meta( self::META_NOT_BOXED_NOTED ) ) {
			return true;
		}
		$num    = $candidate->get_order_number();
		$box_id = (int) self::get_fulfillment( $candidate );
		// Batch Manager's notice for live fish: 0 hours by default (never the same day); a stricter one set there is named in hours.
		$hours  = is_callable( [ 'FisHotel_Delivery_Rules', 'fish_notice_hours' ] ) ? (int) FisHotel_Delivery_Rules::fish_notice_hours() : 0;
		if ( $fish && $hours > 0 ) {
			/* translators: 1: order number, 2: hours of notice */
			$text = sprintf( __( 'Not put in a box with open order #%1$s by itself: that box ships too soon to add this order to (an order with live fish needs %2$d hours of notice before its box ships).', 'fishotel' ), $num, $hours );
		} elseif ( $fish ) {
			/* translators: %s = order number */
			$text = sprintf( __( 'Not put in a box with open order #%s by itself: that box ships too soon to add this order to (an order with live fish cannot ship on the day it is placed).', 'fishotel' ), $num );
		} else {
			/* translators: %s = order number */
			$text = sprintf( __( 'Not put in a box with open order #%s by itself: that box ships too soon to add this order to (its ship day has started).', 'fishotel' ), $num );
		}
		if ( $box_id > 0 ) {
			/* translators: %d = combined box number */
			$text .= ' ' . sprintf( __( 'That order is in combined box #FF-%d.', 'fishotel' ), $box_id );
		}
		if ( (int) $order->get_meta( self::META_RIDES_WITH ) > 0 && (float) $order->get_shipping_total() <= 0 ) {
			$text .= ' ' . __( 'The checkout charged no shipping on this order.', 'fishotel' );
		}
		$box_day = function_exists( 'fishotel_open_order_box_day' ) ? fishotel_open_order_box_day( $candidate ) : '';
		$ship    = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $box_day ) ? gmdate( 'Y-m-d', strtotime( $box_day . ' 00:00:00 UTC' ) - 86400 ) : '';
		if ( '' !== $ship && function_exists( 'fishotel_day_has_passed' ) && fishotel_day_has_passed( $ship ) ) {
			$text .= ' ' . __( 'That box\'s ship day has passed, so this order ships on its own.', 'fishotel' );
		} else {
			$text .= ' ' . sprintf(
				/* translators: %s = order number */
				__( 'What to do: if order #%s has not been packed yet and you can still fit this order in, put them together by hand with the Combine Orders box on this order. Otherwise this order ships on its own.', 'fishotel' ),
				$num
			);
		}
		// Its own delivery day may be the box's day, saved when the checkout said it joins: now too soon for it.
		$own = (string) $order->get_meta( '_fishotel_shipping_date' );
		if ( '' !== $own && function_exists( 'fishotel_box_day_takes_new_order' ) && ! fishotel_box_day_takes_new_order( $own, (bool) $fish ) ) {
			$ts    = strtotime( $own . ' 12:00:00 UTC' );
			$words = $ts ? gmdate( 'l, F j, Y', $ts ) : $own;
			$text .= ' ' . sprintf(
				/* translators: %s = the order's delivery day in words */
				__( 'This order\'s delivery day, %s, is now too soon for it: choose a new delivery day on this order and let the customer know.', 'fishotel' ),
				$words
			);
		}
		$order->update_meta_data( self::META_NOT_BOXED_NOTED, '1' );
		$order->save();
		// false = a private note: staff only, never e-mailed, never in My Account.
		$order->add_order_note( $text, false );
		return true;
	}

	/** Orders maybe_auto_create() has looked at in this request. */
	private static $handled = [];

	/** Orders that turned Processing in this request and wait for the page to finish. */
	private static $waiting = [];

	/**
	 * Forget what this request has looked at. A page load never needs it;
	 * something that outlives one request — a command-line run, a test
	 * walking several orders — calls it between them.
	 */
	public static function forget() {
		self::$handled = [];
		self::$waiting = [];
	}

	/**
	 * An order turned Processing. When the checkout told its customer it
	 * ships with an open order (the "rides with" mark) and it is in no box
	 * yet, remember it: run_waiting_joins() puts it in the box once the page
	 * has finished. Nothing is changed here — the screen that is changing the
	 * status may still be saving the order.
	 *
	 * An order paid through a gateway is handled by the payment hook in the
	 * same request and is then skipped; this is for an order that was On
	 * hold (not paid at the checkout) and is set to Processing by staff. An
	 * order the checkout never said combines is left alone, as before. And
	 * it happens ONCE per order (META_JOIN_LOOKED): an order staff took out
	 * of a box is not put back when its status changes again.
	 *
	 * @param int           $order_id
	 * @param WC_Order|null $order
	 */
	public static function join_when_page_is_done( $order_id, $order = null ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( (int) $order_id );
		}
		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) {
			return;
		}
		if ( (int) $order->get_meta( self::META_RIDES_WITH ) <= 0 || self::is_fulfillment( $order ) || self::get_fulfillment( $order ) ) {
			return;
		}
		// Looked at once already (when it was paid, or the first time it
		// turned Processing): if it is in no box now, staff took it out or
		// were told why. A later status change does not box it again.
		if ( '1' === (string) $order->get_meta( self::META_JOIN_LOOKED ) ) {
			return;
		}
		if ( empty( self::$waiting ) ) {
			add_action( 'shutdown', [ __CLASS__, 'run_waiting_joins' ], 5 );
		}
		self::$waiting[ (int) $order_id ] = true;
	}

	/** The page has finished: put the orders that turned Processing in their boxes. */
	public static function run_waiting_joins() {
		$ids           = array_keys( self::$waiting );
		self::$waiting = [];
		foreach ( $ids as $id ) {
			if ( empty( self::$handled[ $id ] ) ) {
				self::maybe_auto_create( $id );
			}
		}
	}

	/**
	 * Where the next order of $like's customer, going to $like's address,
	 * is packed — the ONE answer the payment hook acts on and the checkout
	 * shows a day from.
	 *
	 *   box       the combined box to join: the box of the newest open order
	 *             to this address that is in one (and can still take an
	 *             order), 0 when none is in a box;
	 *   box_order that newest open order (null when none);
	 *   loose     open orders to this address that are in no box, newest
	 *             first — they go in that box too, or into a new one;
	 *   differing open orders of the customer to another address.
	 *
	 * @param WC_Order $like       The new order, or (at the checkout) the open order the new one copies its address from.
	 * @param int      $exclude_id The new order's own id; 0 at the checkout.
	 *   too_soon  open orders to this address whose box ships too soon for the
 *             new order (v1.36.0, fishotel_open_order_takes_new_order()),
 *             newest first — the new order does not go with them.
 *
 * @param bool|null $fish The new order holds a live fish (v1.36.0); null = not asked (no time rule).
 * @return array{box:int,box_order:?WC_Order,loose:int[],differing:WC_Order[],too_soon:WC_Order[]}
	 */
	private static function join_plan( WC_Order $like, $exclude_id, $fish = null ) {
		$plan     = [ 'box' => 0, 'box_order' => null, 'loose' => [], 'differing' => [], 'too_soon' => [] ];
		$too_soon = [];
		foreach ( self::open_orders_of( (int) $like->get_customer_id(), (int) $exclude_id, $fish, $too_soon ) as $oid ) {
			$candidate = (int) $oid === (int) $like->get_id() ? $like : wc_get_order( $oid );
			if ( ! $candidate instanceof WC_Order ) {
				continue;
			}
			// Shipping-address constraint: only combine same-destination orders.
			if ( ! self::shipping_matches( $like, $candidate ) ) {
				$plan['differing'][] = $candidate;
				continue;
			}
			$existing = (int) self::get_fulfillment( $candidate );
			if ( $existing > 0 ) {
				if ( 0 === $plan['box'] ) {
					$plan['box']       = $existing;
					$plan['box_order'] = $candidate; // the newest open order in that box
				}
				continue; // in this box already, or in another open box that is left as it is
			}
			$plan['loose'][] = (int) $oid;
		}
		// Open orders to this address whose box ships too soon for the new order
		// (v1.36.0): it does not go with them; the payment step tells staff.
		foreach ( $too_soon as $oid ) {
			$candidate = wc_get_order( $oid );
			if ( $candidate instanceof WC_Order && self::shipping_matches( $like, $candidate ) ) {
				$plan['too_soon'][] = $candidate;
			}
		}
		return $plan;
	}

	/**
	 * The delivery day the box will keep when this customer's next order
	 * joins it — what the checkout shows on its card and hands to the order
	 * form, so the day the customer reads before paying is the day that is
	 * saved. '' when the orders it will share a box with have no day, or
	 * only days that have passed: the customer then picks a day, and the box
	 * takes it.
	 *
	 * @param WC_Order $anchor The open order the checkout names (FisHotel_Reorder_Checkout_Lock::anchor_order()).
	 * @return string YYYY-MM-DD or ''.
	 */
	public static function day_for_next_order( WC_Order $anchor, $fish = null ) {
		// An order with nothing to put in a box (the pay page hands over the
		// order being paid) ships with no box: no box day (v1.36.0).
		if ( self::has_nothing_to_ship( $anchor ) ) {
			return '';
		}
		// v1.36.0: only boxes still open to the new order count. $fish = the new
		// order holds a live fish; null = read it from $anchor (the pay page hands
		// over the order being paid).
		if ( null === $fish && function_exists( 'fishotel_new_order_holds_fish' ) ) {
			$fish = fishotel_new_order_holds_fish( $anchor );
		}
		$plan = self::join_plan( $anchor, 0, $fish );
		$days = [];
		if ( $plan['box'] > 0 ) {
			$box = wc_get_order( $plan['box'] );
			if ( $box instanceof WC_Order ) {
				$day = (string) $box->get_meta( self::META_SHIP_DATE );
				// The box has a day that can still happen: that is the day, and
				// only an order with that day joins it (maybe_auto_create()).
				if ( fishotel_day_is_ahead( $day ) ) {
					return $day;
				}
				$days[] = $day;
			}
		}
		foreach ( $plan['loose'] as $oid ) {
			$o = wc_get_order( $oid );
			if ( $o instanceof WC_Order ) {
				$days[] = (string) $o->get_meta( self::META_SHIP_DATE );
			}
		}
		$day = fishotel_day_a_box_keeps( $days );
		return fishotel_day_has_passed( $day ) ? '' : $day;
	}

	/**
	 * The checkout told the customer this order ships with an open order
	 * (the "rides with" mark) — and after the payment hook it is in no box
	 * (the open order was packed, shipped or cancelled in between; the
	 * addresses no longer match). Staff get ONE note that only they can
	 * read, saying what to do. Never sent to the customer.
	 */
	private static function note_if_told_but_not_boxed( $order_id, $switched_off = false ) {
		$order = wc_get_order( (int) $order_id ); // read again: add_source() saved its own copy
		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() || self::is_fulfillment( $order ) || self::get_fulfillment( $order ) ) {
			return;
		}
		$host_id = (int) $order->get_meta( self::META_RIDES_WITH );
		if ( $host_id <= 0 || '1' === (string) $order->get_meta( self::META_NOT_BOXED_NOTED ) ) {
			return;
		}
		// Without an account the "same e-mail" note covers it (see there).
		if ( (int) $order->get_customer_id() <= 0 ) {
			return;
		}
		$host     = wc_get_order( $host_id );
		$host_num = $host instanceof WC_Order ? $host->get_order_number() : (string) $host_id;
		$order->update_meta_data( self::META_NOT_BOXED_NOTED, '1' );
		$order->save();
		$free = (float) $order->get_shipping_total() <= 0;
		$text = $free
			/* translators: %s = order number */
			? sprintf( __( 'The checkout told the customer this order ships with their open order #%s and charged no shipping, but it was not put in a box with it by itself.', 'fishotel' ), $host_num )
			/* translators: %s = order number */
			: sprintf( __( 'The checkout told the customer this order ships with their open order #%s, but it was not put in a box with it by itself.', 'fishotel' ), $host_num );
		if ( $switched_off ) {
			$text .= ' ' . __( 'Combining orders by itself is switched off on this shop.', 'fishotel' );
		}
		$text .= ' ' . sprintf(
			/* translators: %s = order number */
			__( 'What to do: open order #%s. If it has not been packed yet, pack this order with it by hand. If it has already gone or was cancelled, this order ships on its own.', 'fishotel' ),
			$host_num
		);
		// false = a private note: staff only, never e-mailed, never in My Account.
		$order->add_order_note( $text, false );
	}

	/**
	 * Pre-ship orders (Processing / On hold) of a customer ACCOUNT, without
	 * $exclude_id, any fulfillment, any local pickup, and any order that is
	 * fully packed, whose box has already left per ShipTracker, or that sits
	 * in a combined box which can take no more orders (the checkout lock's
	 * and piggyback's own rule — fishotel_open_order_is_unshipped()). An
	 * order in a combined box that is still open IS listed: the next order
	 * joins that box. Newest first, capped. Without an account there are
	 * none (v1.34.1: orders are never matched by e-mail here).
	 *
	 * @return int[]
	 */
	private static function open_orders_of( $customer_id, $exclude_id, $fish = null, &$too_soon = null ) {
		$too_soon    = [];
		$customer_id = (int) $customer_id;
		if ( $customer_id <= 0 ) {
			return [];
		}
		$args = [
			'limit'       => 20,
			'status'      => [ 'wc-processing', 'wc-on-hold' ],
			'orderby'     => 'date',
			'order'       => 'DESC',
			'return'      => 'ids',
			'customer_id' => $customer_id,
		];
		if ( (int) $exclude_id > 0 ) {
			$args['exclude'] = [ (int) $exclude_id ];
		}

		$out = [];
		foreach ( (array) wc_get_orders( $args ) as $id ) {
			$id = (int) $id;
			if ( self::is_fulfillment( $id ) ) {
				continue;
			}
			// A local pickup (v1.33.0) has no box to share.
			if ( self::is_pickup( $id ) ) {
				continue;
			}
			$candidate = wc_get_order( $id );
			if ( ! $candidate instanceof WC_Order ) {
				continue;
			}
			// The checkout's own test, so both always agree on which orders a
			// new one can still ship with: not when every line is already
			// packed, not when its box has left (the customer would pay
			// shipping twice and still be folded into the gone box), not when
			// it sits in a combined box that is closed, packed or gone.
			if ( function_exists( 'fishotel_open_order_is_unshipped' ) ) {
				if ( ! fishotel_open_order_is_unshipped( $candidate ) ) {
					continue;
				}
			} elseif ( function_exists( 'fishotel_order_has_shiptracker_shipment' ) && fishotel_order_has_shiptracker_shipment( $candidate ) ) {
				continue;
			}
			// v1.36.0: asked for a new order, its box must still be open to it
			// (an order never ships on the day it is placed: the start of the
			// ship day closes the box). Staff combining by hand never asks this.
			if ( null !== $fish && function_exists( 'fishotel_open_order_takes_new_order' ) && ! fishotel_open_order_takes_new_order( $candidate, (bool) $fish ) ) {
				$too_soon[] = $id;
				continue;
			}
			$out[] = $id;
		}
		return $out;
	}

	/**
	 * Open orders (Processing / On hold, not a combined-box wrapper, not a
	 * local pickup, box not yet out) that carry the same billing e-mail as
	 * $order and are not orders of $order's own account (those are the
	 * payment step's business, join_plan()). Read for the staff note only —
	 * never to combine anything.
	 *
	 * @return WC_Order[] Newest first.
	 */
	private static function same_email_open_orders( WC_Order $order ) {
		$email = strtolower( trim( (string) $order->get_billing_email() ) );
		if ( '' === $email ) {
			return [];
		}
		$ids = (array) wc_get_orders( [
			'limit'         => 20,
			'status'        => [ 'wc-processing', 'wc-on-hold' ],
			'orderby'       => 'date',
			'order'         => 'DESC',
			'return'        => 'ids',
			'exclude'       => [ $order->get_id() ],
			'billing_email' => $email,
		] );
		$mine = (int) $order->get_customer_id();
		$out  = [];
		foreach ( $ids as $id ) {
			$candidate = wc_get_order( $id );
			if ( ! $candidate instanceof WC_Order || self::is_fulfillment( $candidate ) || self::is_pickup( $candidate ) ) {
				continue;
			}
			if ( $mine > 0 && $mine === (int) $candidate->get_customer_id() ) {
				continue;
			}
			if ( function_exists( 'fishotel_order_has_shiptracker_shipment' ) && fishotel_order_has_shiptracker_shipment( $candidate ) ) {
				continue;
			}
			$out[] = $candidate;
		}
		return $out;
	}

	/**
	 * A paid order that was not put in a box by itself, while open orders
	 * that are not its own account's carry the same e-mail: an order placed
	 * without logging in, or an account's order beside an open order placed
	 * without an account. Everything is left as it is and ONE note that only
	 * staff can read (never sent to the customer) says which open order(s),
	 * same or different shipping address, and how to combine them by hand
	 * when it really is the same customer. Written once.
	 *
	 * When none of them ships to the same address, the order also gets the
	 * yellow "auto-combine skipped" box it got before, with its buttons.
	 */
	private static function note_same_email_open_orders( WC_Order $order ) {
		if ( '1' === (string) $order->get_meta( self::META_SAME_EMAIL_NOTED ) ) {
			return;
		}
		$open = self::same_email_open_orders( $order );
		if ( empty( $open ) ) {
			return;
		}
		$order->update_meta_data( self::META_SAME_EMAIL_NOTED, '1' );
		$order->save();
		// false = a private note: staff only, never e-mailed, never in My Account.
		$order->add_order_note( self::same_email_note_text( $order, $open ), false );

		$differing = null;
		foreach ( $open as $candidate ) {
			if ( self::get_fulfillment( $candidate ) ) {
				continue;
			}
			if ( self::same_destination( $order, $candidate ) ) {
				return;
			}
			if ( null === $differing ) {
				$differing = $candidate;
			}
		}
		if ( null !== $differing ) {
			self::flag_combine_skipped( $order, $differing );
		}
	}

	/**
	 * The staff note for a paid order whose e-mail is also on open orders
	 * that are not its own account's. Plain words; it says what to do.
	 *
	 * @param WC_Order   $order The order just paid.
	 * @param WC_Order[] $open  Open orders with the same e-mail, newest first.
	 * @return string
	 */
	public static function same_email_note_text( WC_Order $order, array $open ) {
		$parts = [
			(int) $order->get_customer_id() > 0
				? __( 'Not combined by itself: an open order has the same e-mail address but does not belong to this customer\'s account, and an e-mail address alone does not prove who placed it.', 'fishotel' )
				: __( 'Not combined by itself: this order was placed without logging in, and an e-mail address alone does not prove who placed it.', 'fishotel' ),
		];

		$by_hand  = null;  // the newest open order the Combine Orders box can take
		$scan     = false; // Scan Combinable lists it together with this order
		$boxed    = 0;
		foreach ( array_slice( $open, 0, 3 ) as $candidate ) {
			$same = self::same_destination( $order, $candidate );
			$line = $same
				/* translators: %s = order number */
				? sprintf( __( 'Open order #%s has the same e-mail address and the same shipping address.', 'fishotel' ), $candidate->get_order_number() )
				/* translators: %s = order number */
				: sprintf( __( 'Open order #%s has the same e-mail address but a different shipping address.', 'fishotel' ), $candidate->get_order_number() );
			$box = self::get_fulfillment( $candidate );
			if ( $box ) {
				$boxed++;
				/* translators: %d = combined box number */
				$line .= ' ' . sprintf( __( 'It is already in combined box #FF-%d.', 'fishotel' ), (int) $box );
			} elseif ( null === $by_hand ) {
				$by_hand = $candidate;
				// Scan Combinable pairs two Processing orders that both have no account, by their e-mail.
				$scan = (int) $candidate->get_customer_id() <= 0 && (int) $order->get_customer_id() <= 0 && $candidate->has_status( 'processing' ) && $order->has_status( 'processing' );
			}
			$parts[] = $line;
		}
		if ( count( $open ) > 3 ) {
			/* translators: %d = how many more open orders */
			$parts[] = sprintf( __( '%d more open orders have this e-mail address.', 'fishotel' ), count( $open ) - 3 );
		}

		// An order placed before v1.34.1 without logging in may carry what the
		// checkout of that time gave it: no shipping charge and the open
		// order's address. Say so instead of claiming it has its own.
		$host_id = (int) $order->get_meta( self::META_RIDES_WITH );
		if ( $host_id > 0 && (float) $order->get_shipping_total() <= 0 ) {
			$host    = wc_get_order( $host_id );
			$parts[] = sprintf(
				/* translators: %s = order number */
				__( 'The orders were left separate. When this order was placed the checkout charged no shipping on it and gave it the shipping address of open order #%s. Check both: charge the shipping, or combine the orders as below.', 'fishotel' ),
				$host instanceof WC_Order ? $host->get_order_number() : (string) $host_id
			);
		} else {
			$parts[] = __( 'The orders were left separate. This order keeps its own address, delivery day and shipping charge.', 'fishotel' );
		}

		if ( null !== $by_hand ) {
			$parts[] = sprintf(
				/* translators: 1: the open order's number, 2: this order's number */
				__( 'If you are sure it is the same customer and the orders should ship in one box: open order #%1$s, find the Combine Orders box on that screen, search for #%2$s and press Combine.', 'fishotel' ),
				$by_hand->get_order_number(),
				$order->get_order_number()
			);
			if ( $scan ) {
				$parts[] = __( 'The Scan Combinable screen lists these orders together too.', 'fishotel' );
			}
			$parts[] = __( 'After combining, look at the combined box: it takes the earlier of the delivery days, so tell the customer if their day changes; and when it shows "Shipping refund pending", refund the second shipping charge there.', 'fishotel' );
		} elseif ( $boxed > 0 ) {
			$parts[] = __( 'The Combine Orders box cannot add an order to a combined box that already exists. If you are sure it is the same customer, pack this order with that box by hand and refund this order\'s shipping charge.', 'fishotel' );
		}
		return implode( ' ', $parts );
	}

	/**
	 * For the staff note only: do the two orders go to the same place? As
	 * shipping_matches(), and also when one of them holds no shipping
	 * address at all (an order made by hand, shipped to its billing
	 * address): then street and ZIP are compared, each taken from the
	 * shipping address when there is one, else from the billing address.
	 */
	private static function same_destination( WC_Order $a, WC_Order $b ) {
		if ( self::shipping_matches( $a, $b ) ) {
			return true;
		}
		if ( '' !== self::ship_street( $a, false ) && '' !== self::ship_street( $b, false ) ) {
			return false; // both have a shipping address, and they differ
		}
		$street_a = self::ship_street( $a, true );
		return '' !== $street_a && $street_a === self::ship_street( $b, true );
	}

	/** "street|zip" of an order, lowercased; from billing when $or_billing and there is no shipping street. '' when none. */
	private static function ship_street( WC_Order $o, $or_billing ) {
		$norm = static function ( $p ) {
			return strtolower( trim( preg_replace( '/\s+/', ' ', (string) $p ) ) );
		};
		$street = $norm( $o->get_shipping_address_1() );
		$zip    = $norm( $o->get_shipping_postcode() );
		if ( '' === $street && $or_billing ) {
			$street = $norm( $o->get_billing_address_1() );
			$zip    = $norm( $o->get_billing_postcode() );
		}
		return '' === $street ? '' : $street . '|' . $zip;
	}

	/** Compare the two orders' shipping destinations. */
	private static function shipping_matches( WC_Order $a, WC_Order $b ) {
		return self::ship_hash( $a ) === self::ship_hash( $b );
	}

	private static function ship_hash( WC_Order $o ) {
		$parts = [
			$o->get_shipping_first_name(),
			$o->get_shipping_last_name(),
			$o->get_shipping_address_1(),
			$o->get_shipping_address_2(),
			$o->get_shipping_city(),
			$o->get_shipping_state(),
			$o->get_shipping_postcode(),
			$o->get_shipping_country(),
		];
		$norm = array_map( static function ( $p ) {
			return strtolower( trim( preg_replace( '/\s+/', ' ', (string) $p ) ) );
		}, $parts );
		// Fall back to billing when no shipping address is present at all.
		if ( '' === implode( '', $norm ) ) {
			return 'billing:' . strtolower( trim( (string) $o->get_billing_postcode() . '|' . $o->get_billing_address_1() ) );
		}
		return implode( '|', $norm );
	}

	// ── Status mirroring ─────────────────────────────────────────────

	/** When a fulfillment completes, complete its source orders too. */
	public static function mirror_status_to_sources( $order_id, $from, $to, $order ) {
		if ( 'completed' !== $to ) {
			return;
		}
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order instanceof WC_Order || ! self::is_fulfillment( $order ) ) {
			return;
		}
		$skipped = [];
		foreach ( self::get_sources( $order ) as $sid ) {
			$src = wc_get_order( (int) $sid );
			if ( ! $src instanceof WC_Order || $src->has_status( 'completed' ) ) {
				continue;
			}
			// Never resurrect a source that left the box. A cancelled/refunded/
			// failed source flipped to completed would re-deduct its stock and
			// email the customer a completion for an order they didn't get.
			// Same exclusion list as advance_fulfillment_to_aggregate().
			if ( $src->has_status( [ 'refunded', 'cancelled', 'failed' ] ) ) {
				$skipped[] = (int) $sid;
				continue;
			}
			$src->update_status( 'completed', sprintf(
				/* translators: %d = fulfillment ID */
				__( 'FisHotel: completed via fulfillment #FF-%d.', 'fishotel' ),
				$order->get_id()
			) );
		}
		if ( ! empty( $skipped ) ) {
			$order->add_order_note( sprintf(
				/* translators: %s = list of order numbers */
				__( 'Completion not mirrored to %s (cancelled/refunded/failed sources are left as they are).', 'fishotel' ),
				self::numbers_list( $skipped )
			) );
		}
	}

	/**
	 * When a source order is refunded, mirror the refund up to its parent
	 * fulfillment. One-way: source → fulfillment only.
	 *
	 * Kill switch: define( 'FISHOTEL_REFUND_MIRROR_OFF', true ) in wp-config.php.
	 *
	 * @param int $order_id  The source order that was refunded.
	 * @param int $refund_id The refund object's ID.
	 */
	public static function mirror_refund_to_fulfillment( $order_id, $refund_id ) {
		if ( defined( 'FISHOTEL_REFUND_MIRROR_OFF' ) && FISHOTEL_REFUND_MIRROR_OFF ) {
			return;
		}

		try {
			$source = wc_get_order( (int) $order_id );
			$refund = wc_get_order( (int) $refund_id );
			if ( ! $source instanceof WC_Order || ! $refund instanceof WC_Order_Refund ) {
				return;
			}

			// Don't mirror an auto-mirrored refund. (Recursion guard.)
			if ( '1' === (string) $refund->get_meta( '_fishotel_mirrored_refund' ) ) {
				return;
			}

			$ff_id = (int) $source->get_meta( self::META_FULFILLED_BY );
			if ( $ff_id <= 0 ) {
				return;
			}
			$fulfillment = wc_get_order( $ff_id );
			if ( ! $fulfillment instanceof WC_Order || ! self::is_fulfillment( $fulfillment ) ) {
				return;
			}

			// Build the line_items argument for wc_create_refund().
			$refund_line_items = [];
			$mirror_amount = 0.0;
			$not_in_box    = 0.0; // refunded lines that never went in the box (a gift card, v1.36.0)
			foreach ( $refund->get_items( 'line_item' ) as $refunded_item ) {
				if ( ! $refunded_item instanceof WC_Order_Item_Product ) {
					continue;
				}
				$source_line_id = (int) $refunded_item->get_meta( '_refunded_item_id', true );
				if ( $source_line_id <= 0 ) {
					continue;
				}

				$ff_line_id = self::find_fulfillment_line_for_source_line(
					$fulfillment, (int) $source->get_id(), $source_line_id
				);
				if ( $ff_line_id <= 0 ) {
					$src_item = $source->get_item( $source_line_id );
					if ( $src_item && ! self::line_ships( $src_item ) ) {
						$not_in_box += abs( (float) $refunded_item->get_total() ) + abs( (float) $refunded_item->get_total_tax() );
					}
					continue;
				}

				$refund_qty   = abs( (int) $refunded_item->get_quantity() );
				$refund_total = abs( (float) $refunded_item->get_total() );

				$refund_line_items[ $ff_line_id ] = [
					'qty'          => $refund_qty,
					'refund_total' => $refund_total,
					'refund_tax'   => [],
				];
				$mirror_amount += $refund_total;
			}

			// Amount-only refund (no specific line items) → mirror as amount-only.
			if ( empty( $refund_line_items ) ) {
				$mirror_amount = abs( (float) $refund->get_amount() );
				// The fulfillment total is item subtotals only — it never
				// carried shipping or fees. A shipping/fee-only source refund
				// (incl. the module's own duplicate-shipping banner flow) must
				// not shrink the fulfillment's total/remaining; strip that
				// portion and only mirror whatever is left.
				$non_item = 0.0;
				foreach ( $refund->get_items( [ 'shipping', 'fee' ] ) as $non_item_line ) {
					$non_item += abs( (float) $non_item_line->get_total() ) + abs( (float) $non_item_line->get_total_tax() );
				}
				if ( $non_item > 0 ) {
					$mirror_amount = round( $mirror_amount - $non_item, wc_get_price_decimals() );
				}
				// A gift card (or another line that is not shipped) is not in the
				// box and not in its total: its refund is not the box's (v1.36.0).
				if ( $not_in_box > 0 ) {
					$mirror_amount = round( $mirror_amount - $not_in_box, wc_get_price_decimals() );
					if ( $mirror_amount <= 0 ) {
						$fulfillment->add_order_note( sprintf(
							/* translators: 1: source order number, 2: refund ID */
							__( 'Refund #%2$d on order #%1$s was for items that are not in this box (a gift card or another item that is not shipped) — not mirrored.', 'fishotel' ),
							$source->get_order_number(),
							(int) $refund_id
						) );
						return;
					}
				}
				if ( $mirror_amount <= 0 ) {
					if ( $non_item > 0 ) {
						$fulfillment->add_order_note( sprintf(
							/* translators: 1: source order number, 2: refund ID */
							__( 'Refund #%2$d on source #%1$s was shipping/fee only — not mirrored (this fulfillment carries no shipping).', 'fishotel' ),
							$source->get_order_number(),
							(int) $refund_id
						) );
					}
					return;
				}
			}

			// Safety: never mirror more than the fulfillment has remaining.
			$ff_remaining = (float) $fulfillment->get_total() - (float) $fulfillment->get_total_refunded();
			if ( $mirror_amount > $ff_remaining + 0.01 ) {
				$fulfillment->add_order_note( sprintf(
					/* translators: 1: source order number, 2: refund ID, 3: would-mirror amount, 4: remaining */
					__( 'FisHotel refund mirror skipped — source #%1$s refund #%2$d would mirror %3$s but only %4$s remains on this fulfillment.', 'fishotel' ),
					$source->get_order_number(),
					(int) $refund_id,
					wc_price( $mirror_amount ),
					wc_price( $ff_remaining )
				) );
				return;
			}

			$mirror = wc_create_refund( [
				'order_id'       => $fulfillment->get_id(),
				'amount'         => $mirror_amount,
				'reason'         => sprintf(
					/* translators: 1: source order number, 2: refund ID */
					__( 'FisHotel: auto-mirrored from source order #%1$s, refund #%2$d.', 'fishotel' ),
					$source->get_order_number(),
					(int) $refund_id
				),
				'line_items'     => $refund_line_items,
				'refund_payment' => false,  // Source paid; don't double-charge a gateway.
				'restock_items'  => false,  // WC already restocked on the source refund.
			] );

			if ( is_wp_error( $mirror ) || ! $mirror instanceof WC_Order_Refund ) {
				if ( function_exists( 'wc_get_logger' ) ) {
					$msg = is_wp_error( $mirror ) ? $mirror->get_error_message() : 'unknown error';
					wc_get_logger()->error( 'Refund mirror failed: ' . $msg, [ 'source' => 'fishotel-fulfillment' ] );
				}
				return;
			}

			$mirror->update_meta_data( '_fishotel_mirrored_refund', '1' );
			$mirror->update_meta_data( '_fishotel_mirror_source_refund_id', (int) $refund_id );
			$mirror->update_meta_data( '_fishotel_mirror_source_order_id', (int) $source->get_id() );
			$mirror->save();

			$fulfillment->add_order_note( sprintf(
				/* translators: 1: mirrored amount, 2: source order number, 3: source refund ID */
				__( 'Auto-mirrored refund of %1$s from source order #%2$s (refund #%3$d).', 'fishotel' ),
				wc_price( $mirror_amount ),
				$source->get_order_number(),
				(int) $refund_id
			) );
			$source->add_order_note( sprintf(
				/* translators: 1: mirrored amount, 2: fulfillment ID, 3: mirror refund ID */
				__( 'Refund auto-mirrored (%1$s) up to fulfillment #FF-%2$d (refund #%3$d).', 'fishotel' ),
				wc_price( $mirror_amount ),
				(int) $fulfillment->get_id(),
				(int) $mirror->get_id()
			) );
		} catch ( \Throwable $e ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Refund mirror exception: ' . $e->getMessage(), [ 'source' => 'fishotel-fulfillment' ] );
			}
			// Swallow — source refund must succeed even if mirror fails.
		}
	}

	/**
	 * Find the fulfillment line item ID that corresponds to a given source
	 * order's line item. Prefers the exact _fishotel_source_line_item_id match;
	 * falls back to product+variation match scoped to source order for
	 * fulfillments created before Change 2 landed.
	 */
	private static function find_fulfillment_line_for_source_line( WC_Order $fulfillment, $source_order_id, $source_line_id ) {
		$fallback = 0;
		foreach ( $fulfillment->get_items( 'line_item' ) as $ff_item_id => $ff_item ) {
			if ( ! $ff_item instanceof WC_Order_Item_Product ) {
				continue;
			}
			if ( (int) $ff_item->get_meta( self::META_SOURCE_ORDER ) !== (int) $source_order_id ) {
				continue;
			}
			$stored = (int) $ff_item->get_meta( self::META_SOURCE_LINE_ITEM );
			if ( $stored > 0 && $stored === (int) $source_line_id ) {
				return (int) $ff_item_id;
			}
			if ( 0 === $stored && 0 === $fallback ) {
				$src = wc_get_order( $source_order_id );
				if ( $src instanceof WC_Order ) {
					$src_item = $src->get_item( $source_line_id );
					if ( $src_item instanceof WC_Order_Item_Product
						&& (int) $src_item->get_product_id() === (int) $ff_item->get_product_id()
						&& (int) $src_item->get_variation_id() === (int) $ff_item->get_variation_id() ) {
						$fallback = (int) $ff_item_id;
					}
				}
			}
		}
		return $fallback;
	}

	/** ShipTracker fired its post-transition action on the fulfillment. */
	public static function on_fst_status_changed( $shipment, $old_status, $new_status, $order ) {
		if ( ! $order instanceof WC_Order || ! self::is_fulfillment( $order ) ) {
			return;
		}
		if ( $order->has_status( 'completed' ) ) {
			self::mirror_status_to_sources( $order->get_id(), $old_status, 'completed', $order );
		}
	}

	/**
	 * When a source order transitions to shipped/completed, advance its parent
	 * fulfillment to match once every still-active sibling has done the same.
	 *
	 * Forward-only:
	 *   - All active siblings completed              → fulfillment → completed
	 *   - All active siblings shipped (or completed) → fulfillment → shipped
	 * Refunded/cancelled/failed siblings are ignored when computing the
	 * aggregate so a single refund doesn't permanently strand a fulfillment.
	 *
	 * Loop-safe: the fulfillment entity itself has no _fishotel_fulfilled_by_order
	 * meta, so the re-fired status_changed event short-circuits on the early
	 * fulfilled_by lookup.
	 *
	 * Kill switch: define( 'FISHOTEL_FULFILLMENT_AUTO_ADVANCE_OFF', true ) in
	 * wp-config.php skips this hook entirely.
	 *
	 * @param int      $order_id
	 * @param string   $from_status
	 * @param string   $to_status
	 * @param WC_Order $order
	 */
	public static function maybe_advance_fulfillment_from_source( $order_id, $from_status, $to_status, $order ) {
		if ( defined( 'FISHOTEL_FULFILLMENT_AUTO_ADVANCE_OFF' ) && FISHOTEL_FULFILLMENT_AUTO_ADVANCE_OFF ) {
			return;
		}
		if ( ! in_array( $to_status, [ 'shipped', 'completed' ], true ) ) {
			return;
		}
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		// The fulfillment entity itself has no fulfilled_by → this short-circuit
		// is also our recursion guard.
		$ff_id = (int) $order->get_meta( self::META_FULFILLED_BY );
		if ( $ff_id <= 0 ) {
			return;
		}
		$fulfillment = wc_get_order( $ff_id );
		if ( ! $fulfillment instanceof WC_Order || ! self::is_fulfillment( $fulfillment ) ) {
			return;
		}

		self::advance_fulfillment_to_aggregate( $fulfillment );
	}

	/**
	 * Compute the aggregate state of a fulfillment's sources and bump the
	 * fulfillment to match (forward-only). Shared by the live hook and the
	 * one-time backfill.
	 *
	 * @param WC_Order $fulfillment
	 */
	private static function advance_fulfillment_to_aggregate( WC_Order $fulfillment ) {
		$ff_status = $fulfillment->get_status();
		// Only advance from these states. 'completed' is terminal; 'cancelled'
		// / 'refunded' aren't ours to touch.
		if ( ! in_array( $ff_status, [ self::STATUS_BARE, 'shipped' ], true ) ) {
			return;
		}

		$source_ids = self::get_sources( $fulfillment );
		if ( empty( $source_ids ) ) {
			return;
		}

		$active_statuses = [];
		foreach ( $source_ids as $sid ) {
			$src = wc_get_order( (int) $sid );
			if ( ! $src instanceof WC_Order ) {
				continue;
			}
			$s = $src->get_status();
			if ( in_array( $s, [ 'refunded', 'cancelled', 'failed' ], true ) ) {
				continue;
			}
			$active_statuses[] = $s;
		}

		if ( empty( $active_statuses ) ) {
			// Every source is refunded/cancelled — separate handling beyond
			// this PR's scope. Leave the fulfillment alone.
			return;
		}

		$all_completed = ! in_array( false, array_map( static function ( $s ) {
			return 'completed' === $s;
		}, $active_statuses ), true );
		$all_done = ! in_array( false, array_map( static function ( $s ) {
			return in_array( $s, [ 'shipped', 'completed' ], true );
		}, $active_statuses ), true );

		if ( $all_completed && 'completed' !== $ff_status ) {
			$fulfillment->update_status( 'completed', __( 'FisHotel: auto-advanced — all source orders delivered.', 'fishotel' ) );
			return;
		}
		if ( $all_done && self::STATUS_BARE === $ff_status ) {
			$fulfillment->update_status( 'shipped', __( 'FisHotel: auto-advanced — all source orders shipped.', 'fishotel' ) );
			return;
		}
	}

	/**
	 * One-shot reconciliation for fulfillments that pre-date the auto-advance
	 * hook. Runs once per site (gated by an option flag) on admin_init.
	 * Iterates every fulfillment still in wc-fulfillment or wc-shipped and
	 * runs advance_fulfillment_to_aggregate() on each. Idempotent.
	 */
	public static function maybe_backfill_fulfillment_advance() {
		if ( defined( 'FISHOTEL_FULFILLMENT_AUTO_ADVANCE_OFF' ) && FISHOTEL_FULFILLMENT_AUTO_ADVANCE_OFF ) {
			return;
		}
		$flag = 'fishotel_fulfillment_advance_backfilled_v1';
		if ( '1' === (string) get_option( $flag ) ) {
			return;
		}
		$fulfillments = wc_get_orders( [
			'status' => [ self::STATUS_BARE, 'shipped' ],
			'limit'  => -1,
			'return' => 'objects',
		] );
		foreach ( (array) $fulfillments as $ff ) {
			if ( $ff instanceof WC_Order && self::is_fulfillment( $ff ) ) {
				self::advance_fulfillment_to_aggregate( $ff );
			}
		}
		update_option( $flag, '1', false );
	}

	// ── Admin list filtering ─────────────────────────────────────────

	private static function show_sources_requested() {
		return isset( $_GET['fishotel_show_sources'] ) && '1' === $_GET['fishotel_show_sources']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Legacy CPT orders list. Two behaviors:
	 *   - Processing tab → unified Open Orders: expand the status filter to
	 *     also include fulfillments (so it's standalones + fulfillments).
	 *   - Always (unless "show fulfilled sources") → hide fulfilled sources.
	 */
	public static function filter_cpt_list_query( $query ) {
		global $pagenow;
		if ( ! is_admin() || 'edit.php' !== $pagenow || ! $query->is_main_query() ) {
			return;
		}
		if ( 'shop_order' !== $query->get( 'post_type' ) ) {
			return;
		}

		// Open Orders: Processing also surfaces the fulfillments themselves.
		if ( 'wc-processing' === $query->get( 'post_status' ) ) {
			$query->set( 'post_status', [ 'wc-processing', self::STATUS ] );
		}

		if ( self::show_sources_requested() ) {
			return;
		}
		$meta_query   = (array) $query->get( 'meta_query' );
		$meta_query[] = [
			'key'     => self::META_FULFILLED_BY,
			'compare' => 'NOT EXISTS',
		];
		$query->set( 'meta_query', $meta_query );
	}

	/** HPOS orders list — same Open Orders expansion + fulfilled-source hiding. */
	public static function filter_hpos_list_query( $args ) {
		// Open Orders: when the status filter is exactly Processing, also
		// include fulfillments. (The Fulfillment tab — status wc-fulfillment —
		// and the All view are left untouched.)
		if ( isset( $args['status'] ) ) {
			$statuses = array_values( (array) $args['status'] );
			if ( [ 'wc-processing' ] === $statuses ) {
				$args['status'] = [ 'wc-processing', self::STATUS ];
			}
		}

		if ( self::show_sources_requested() ) {
			return $args;
		}
		if ( ! isset( $args['meta_query'] ) || ! is_array( $args['meta_query'] ) ) {
			$args['meta_query'] = [];
		}
		$args['meta_query'][] = [
			'key'     => self::META_FULFILLED_BY,
			'compare' => 'NOT EXISTS',
		];
		return $args;
	}

	/**
	 * Rewrite the per-status counts in the orders-list views row.
	 *
	 * - Processing tab: keeps the existing "Open Orders" semantic
	 *   (standalones in processing + every fulfillment) via processing_open_count().
	 * - Every other tab: count orders at that status EXCLUDING fulfilled
	 *   sources. Sources are hidden from the list when the toggle is off, so
	 *   counting them inflated the per-status numbers (e.g. "Shipped (11)"
	 *   when only 6 rows are visible).
	 * - All tab: sum of every visible-status count (excluding trash).
	 *
	 * When the "Show fulfilled sources" toggle is on, the raw WC counts are
	 * the right answer — leave the views row alone.
	 */
	public static function override_processing_count( $views ) {
		// Toggle on → user explicitly wants the raw view. Leave counts as-is.
		if ( self::show_sources_requested() ) {
			return $views;
		}

		$visible = self::visible_status_counts_cached();

		// All tab: sum every visible status, excluding trash.
		$all_total = 0;
		foreach ( $visible as $status => $cnt ) {
			if ( in_array( $status, [ 'trash', 'auto-draft' ], true ) ) {
				continue;
			}
			$all_total += (int) $cnt;
		}
		foreach ( [ 'all' ] as $key ) {
			if ( isset( $views[ $key ] ) ) {
				$views[ $key ] = self::replace_view_count( $views[ $key ], $all_total );
			}
		}

		// Per-status tabs. WC's view keys come in two flavors:
		//   CPT screen → 'wc-processing', 'wc-shipped', …
		//   HPOS screen → 'processing', 'shipped', … (no prefix)
		// If a status has rows in WC's raw count but ALL of them are
		// fulfilled sources, our GROUP BY returns no entry for it — default
		// to 0 in that case so the inflated raw count gets corrected too.
		foreach ( $views as $key => $html ) {
			if ( in_array( $key, [ 'all', 'trash' ], true ) ) {
				continue;
			}
			$status_prefixed = ( 0 === strpos( $key, 'wc-' ) ) ? $key : 'wc-' . $key;
			if ( 'wc-processing' === $status_prefixed ) {
				// Same semantics as the menu badge; cached + busted on status
				// change / fulfillment create / add_source, so the list no
				// longer loads every processing order on each render.
				$count = self::cached_open_count();
			} else {
				$count = isset( $visible[ $status_prefixed ] ) ? (int) $visible[ $status_prefixed ] : 0;
			}
			$views[ $key ] = self::replace_view_count( $html, $count );
		}

		return $views;
	}

	/** Swap the "(N)" count inside a single view HTML, preserving the rest. */
	private static function replace_view_count( $html, $count ) {
		return preg_replace(
			'/\((\d[\d,]*)\)/',
			'(' . number_format_i18n( $count ) . ')',
			$html,
			1
		);
	}

	/**
	 * status => count map of orders that are NOT fulfilled sources. One SQL
	 * query per request, cached briefly (busted on order status changes via
	 * bust_count_cache()).
	 *
	 * HPOS-aware: branches on the active store.
	 *
	 * @return array<string,int>
	 */
	public static function visible_status_counts_cached() {
		$cached = get_transient( 'fishotel_visible_status_counts' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$map = self::compute_visible_status_counts();
		set_transient( 'fishotel_visible_status_counts', $map, 2 * MINUTE_IN_SECONDS );
		return $map;
	}

	private static function compute_visible_status_counts() {
		global $wpdb;

		if ( function_exists( 'fishotel_order_hpos_active' ) && fishotel_order_hpos_active() ) {
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT o.status AS status, COUNT(*) AS cnt
				 FROM {$wpdb->prefix}wc_orders o
				 LEFT JOIN {$wpdb->prefix}wc_orders_meta m
				   ON m.order_id = o.id
				   AND m.meta_key = %s
				   AND m.meta_value <> ''
				 WHERE o.type = %s
				   AND m.order_id IS NULL
				 GROUP BY o.status",
				self::META_FULFILLED_BY,
				'shop_order'
			) );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT p.post_status AS status, COUNT(*) AS cnt
				 FROM {$wpdb->posts} p
				 LEFT JOIN {$wpdb->postmeta} m
				   ON m.post_id = p.ID
				   AND m.meta_key = %s
				   AND m.meta_value <> ''
				 WHERE p.post_type = %s
				   AND m.post_id IS NULL
				 GROUP BY p.post_status",
				self::META_FULFILLED_BY,
				'shop_order'
			) );
		}

		$map = [];
		foreach ( (array) $rows as $r ) {
			if ( empty( $r->status ) ) {
				continue;
			}
			$map[ (string) $r->status ] = (int) $r->cnt;
		}
		return $map;
	}

	/** Visible Open Orders count: processing standalones + fulfillments. */
	public static function processing_open_count() {
		$standalones = 0;
		$processing  = wc_get_orders( [
			'status' => 'wc-processing',
			'limit'  => -1,
			'return' => 'ids',
		] );
		foreach ( (array) $processing as $id ) {
			if ( ! self::get_fulfillment( $id ) ) {
				$standalones++;
			}
		}
		$fulfillments = wc_get_orders( [
			'status' => self::STATUS,
			'limit'  => -1,
			'return' => 'ids',
		] );
		return $standalones + count( (array) $fulfillments );
	}

	/**
	 * Cached Open Orders count. The menu and wp_count_posts filter both call
	 * this on every admin page load, so we cache briefly and bust on order /
	 * fulfillment changes.
	 */
	public static function cached_open_count() {
		$cached = get_transient( self::COUNT_TRANSIENT );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		$open = self::processing_open_count();
		set_transient( self::COUNT_TRANSIENT, $open, 2 * MINUTE_IN_SECONDS );
		return $open;
	}

	/** Drop the cached Open Orders count + visible-status-counts map. */
	public static function bust_count_cache() {
		delete_transient( self::COUNT_TRANSIENT );
		delete_transient( 'fishotel_visible_status_counts' );
	}

	/**
	 * Filter wp_count_posts('shop_order') so the badge — and anything else
	 * reading the raw processing count — reflects Open Orders: processing
	 * standalones (not fulfilled sources) + fulfillments.
	 */
	public static function filter_count_posts( $counts, $type ) {
		if ( 'shop_order' !== $type || ! is_object( $counts ) ) {
			return $counts;
		}
		$open = self::cached_open_count();
		$counts->{'wc-processing'} = $open;
		return $counts;
	}

	/**
	 * Late-priority safety net for HPOS, where the Orders menu bubble can be
	 * rendered without consulting wp_count_posts. Rewrites the count inside
	 * the menu title HTML, preserving structure.
	 */
	public static function rewrite_menu_badge() {
		global $menu;
		if ( ! is_array( $menu ) ) {
			return;
		}
		$open = self::cached_open_count();
		foreach ( $menu as $i => $item ) {
			if ( ! isset( $item[2] ) ) {
				continue;
			}
			$slug = (string) $item[2];
			if ( false === strpos( $slug, 'shop_order' ) && false === strpos( $slug, 'wc-orders' ) ) {
				continue;
			}
			if ( ! isset( $item[0] ) || false === strpos( (string) $item[0], 'count-' ) ) {
				continue;
			}
			// Replace the count number inside the existing pending-count span
			// (preserves "Orders " label + WC's span structure).
			$updated = preg_replace(
				'/(<span class="pending-count">)\d+(<\/span>)/',
				'${1}' . (int) $open . '${2}',
				(string) $item[0]
			);
			$updated = preg_replace( '/(count-)\d+/', '${1}' . (int) $open, $updated );
			$menu[ $i ][0] = $updated;
		}
	}

	public static function render_sources_toggle_cpt( $post_type ) {
		if ( 'shop_order' !== $post_type ) {
			return;
		}
		self::render_sources_toggle();
	}

	public static function render_sources_toggle_hpos() {
		self::render_sources_toggle();
	}

	private static function render_sources_toggle() {
		$on = self::show_sources_requested();
		printf(
			'<label style="margin:0 6px;"><input type="checkbox" name="fishotel_show_sources" value="1" %s onchange="this.form.submit()"> %s</label>',
			checked( $on, true, false ),
			esc_html__( 'Show fulfilled sources', 'fishotel' )
		);
	}

	/** Disable a WC customer email when the order is a fulfillment entity. */
	public static function suppress_fulfillment_email( $enabled, $order ) {
		if ( $order instanceof WC_Order && self::is_fulfillment( $order ) ) {
			return false;
		}
		return $enabled;
	}

	/** Customers never see fulfillment orders in My Account → Orders. */
	public static function hide_fulfillments_from_account( $args ) {
		// Fulfillments have customer_id 0 so they won't match a logged-in
		// query anyway, but exclude the status explicitly as a belt.
		if ( empty( $args['status'] ) ) {
			$args['status'] = array_keys( wc_get_order_statuses() );
		}
		$args['status'] = array_values( array_diff( (array) $args['status'], [ self::STATUS ] ) );
		return $args;
	}

	// ── Delete Fulfillment meta box ──────────────────────────────────

	public static function register_delete_meta_box( $screen_or_post = null ) {
		$order = $screen_or_post instanceof WC_Order
			? $screen_or_post
			: ( $screen_or_post instanceof WP_Post ? wc_get_order( $screen_or_post->ID ) : null );
		if ( ! $order instanceof WC_Order || ! self::is_fulfillment( $order ) ) {
			return;
		}
		$screen = $order instanceof WC_Order && function_exists( 'wc_get_page_screen_id' ) && self::on_hpos_screen()
			? wc_get_page_screen_id( 'shop-order' )
			: 'shop_order';
		add_meta_box(
			'fishotel-fulfillment-delete',
			__( 'Fulfillment', 'fishotel' ),
			[ __CLASS__, 'render_delete_meta_box' ],
			$screen,
			'side',
			'high'
		);
	}

	private static function on_hpos_screen() {
		if ( ! function_exists( 'get_current_screen' ) || ! function_exists( 'wc_get_page_screen_id' ) ) {
			return false;
		}
		$screen = get_current_screen();
		return $screen && $screen->id === wc_get_page_screen_id( 'shop-order' );
	}

	public static function render_delete_meta_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order
			? $post_or_order
			: ( $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : null );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$order_id = $order->get_id();
		$sources  = self::get_sources( $order );
		?>
		<p style="margin:0 0 8px;">
			<?php
			$source_links = [];
			foreach ( $sources as $sid ) {
				$src = wc_get_order( (int) $sid );
				$num = $src instanceof WC_Order ? $src->get_order_number() : (string) (int) $sid;
				$url = $src instanceof WC_Order
					? $src->get_edit_order_url()
					: admin_url( 'post.php?post=' . (int) $sid . '&action=edit' );
				$source_links[] = sprintf(
					'<a href="%s">#%s</a>',
					esc_url( $url ),
					esc_html( $num )
				);
			}
			printf(
				/* translators: %s = comma-separated source order links */
				esc_html__( 'This fulfillment bundles orders %s.', 'fishotel' ),
				implode( ', ', $source_links ) // already escaped above
			);
			?>
		</p>
		<p class="description" style="margin:0 0 10px;">
			<?php esc_html_e( 'Deleting puts every order of this box back on its own: their delivery dates are restored and they reappear in the orders list.', 'fishotel' ); ?>
		</p>
		<?php self::render_nothing_to_ship_list( self::open_boxes_with_nothing_to_ship( $order ) ); ?>
		<button type="button" class="button button-link-delete" data-fishotel-delete-fulfillment>
			<?php esc_html_e( 'Delete Fulfillment', 'fishotel' ); ?>
		</button>
		<script>
		( function () {
			var btn = document.querySelector( '[data-fishotel-delete-fulfillment]' );
			if ( ! btn ) { return; }
			btn.addEventListener( 'click', function () {
				if ( ! window.confirm( <?php echo wp_json_encode( __( 'Delete this fulfillment and put its orders back on their own? This cannot be undone.', 'fishotel' ) ); ?> ) ) {
					return;
				}
				var f = document.createElement( 'form' );
				f.method = 'post';
				f.action = <?php echo wp_json_encode( admin_url( 'admin-post.php' ) ); ?>;
				f.style.display = 'none';
				function add( n, v ) { var i = document.createElement( 'input' ); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild( i ); }
				add( 'action', <?php echo wp_json_encode( self::ACTION_DELETE ); ?> );
				add( 'fulfillment_id', <?php echo (int) $order_id; ?> );
				add( '_wpnonce', <?php echo wp_json_encode( wp_create_nonce( self::ACTION_DELETE . '_' . $order_id ) ); ?> );
				document.body.appendChild( f );
				f.submit();
			} );
		} )();
		</script>
		<?php
	}

	public static function handle_delete() {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'fishotel' ), '', [ 'response' => 403 ] );
		}
		$ff_id = isset( $_POST['fulfillment_id'] ) ? absint( wp_unslash( $_POST['fulfillment_id'] ) ) : 0;
		check_admin_referer( self::ACTION_DELETE . '_' . $ff_id );

		self::delete_fulfillment( $ff_id );

		// The fulfillment is gone — send Jeff back to the orders list.
		$list = self::on_hpos_screen()
			? admin_url( 'admin.php?page=wc-orders' )
			: admin_url( 'edit.php?post_type=shop_order' );
		wp_safe_redirect( add_query_arg( 'fishotel_fulfillment_deleted', '1', $list ) );
		exit;
	}

	// ── Line-item source-order linkifier ─────────────────────────────

	/**
	 * woocommerce_hidden_order_itemmeta: hide `_fishotel_source_line_item_id`
	 * (a bare number) under the items of a combined box. The meta stays on
	 * the item; WooCommerce keeps hidden meta when the items are saved.
	 *
	 * @param mixed $keys
	 * @return array
	 */
	public static function hide_source_line_item_meta( $keys ) {
		$keys = is_array( $keys ) ? $keys : [];
		if ( ! in_array( self::META_SOURCE_LINE_ITEM, $keys, true ) ) {
			$keys[] = self::META_SOURCE_LINE_ITEM;
		}
		return $keys;
	}

	/** Replace the raw '_fishotel_source_order' meta label with "Source order". */
	public static function linkify_source_meta_key( $display_key, $meta, $item ) {
		if ( isset( $meta->key ) && self::META_SOURCE_ORDER === $meta->key ) {
			return __( 'Source order', 'fishotel' );
		}
		return $display_key;
	}

	/** Render the _fishotel_source_order meta value as a link to that order's edit page. */
	public static function linkify_source_meta_value( $display_value, $meta, $item ) {
		if ( ! isset( $meta->key ) || self::META_SOURCE_ORDER !== $meta->key ) {
			return $display_value;
		}
		$source_id = isset( $meta->value ) ? (int) $meta->value : 0;
		if ( $source_id <= 0 ) {
			return $display_value;
		}
		$src = wc_get_order( $source_id );
		$num = $src instanceof WC_Order ? $src->get_order_number() : (string) $source_id;
		$url = $src instanceof WC_Order
			? $src->get_edit_order_url()
			: admin_url( 'post.php?post=' . $source_id . '&action=edit' );
		return sprintf( '<a href="%s">#%s</a>', esc_url( $url ), esc_html( $num ) );
	}

	// ── Bright-flag fallback (shipping refund pending) ───────────────

	/** Has the admin dismissed the shipping flag on this source order? */
	private static function source_dismissed( WC_Order $s ) {
		return '1' === (string) $s->get_meta( self::META_FLAG_DISMISSED );
	}

	/**
	 * Duplicate shipping charges that survive on a fulfillment's sources.
	 *
	 * A fulfillment ships as ONE box → it costs ONE shipping charge.
	 * The highest unrefunded shipping among sources is treated as the
	 * legitimate single-box cost; everything beyond that is a duplicate.
	 *
	 * Returns an empty array unless there are 2+ unrefunded-shipping sources.
	 * Dismissed sources are excluded, and so are cancelled, refunded and
	 * failed ones.
	 *
	 * @return array<int,array{order:WC_Order,amount:float}>
	 */
	public static function duplicate_shipping_sources( WC_Order $fulfillment ) {
		$candidates = [];
		foreach ( self::get_sources( $fulfillment ) as $sid ) {
			$o = wc_get_order( (int) $sid );
			if ( ! $o instanceof WC_Order || self::source_dismissed( $o ) ) {
				continue;
			}
			// A cancelled, refunded or failed order ships nothing: its charge is
			// not the box's shipping charge, so a live order's charge is never
			// offered for refund because of it.
			if ( $o->has_status( [ 'cancelled', 'refunded', 'failed' ] ) ) {
				continue;
			}
			$amt = fishotel_source_unrefunded_shipping( $o );
			if ( $amt > 0 ) {
				$candidates[] = [ 'order' => $o, 'amount' => $amt ];
			}
		}
		if ( count( $candidates ) <= 1 ) {
			return [];
		}
		usort( $candidates, static function ( $a, $b ) {
			return $b['amount'] <=> $a['amount'];
		} );
		// Drop the highest — that one's the legitimate single-box charge.
		return array_slice( $candidates, 1 );
	}

	/** True when this specific source is a duplicate in its fulfillment. */
	private static function source_flagged( WC_Order $source ) {
		$ff_id = (int) self::get_fulfillment( $source );
		if ( ! $ff_id ) {
			return false;
		}
		$ff = wc_get_order( $ff_id );
		if ( ! $ff instanceof WC_Order ) {
			return false;
		}
		foreach ( self::duplicate_shipping_sources( $ff ) as $dup ) {
			if ( $dup['order']->get_id() === $source->get_id() ) {
				return true;
			}
		}
		return false;
	}

	public static function register_flag_meta_box( $screen_or_post = null ) {
		$order = $screen_or_post instanceof WC_Order
			? $screen_or_post
			: ( $screen_or_post instanceof WP_Post ? wc_get_order( $screen_or_post->ID ) : null );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		// Fulfillment with ≥2 unrefunded-shipping sources (i.e. real
		// duplicates), or a source that's been identified as a duplicate by
		// its fulfillment.
		$show = false;
		if ( self::is_fulfillment( $order ) ) {
			$show = ! empty( self::duplicate_shipping_sources( $order ) );
		} elseif ( self::get_fulfillment( $order ) && self::source_flagged( $order ) ) {
			$show = true;
		}
		if ( ! $show ) {
			return;
		}

		$screen = self::on_hpos_screen() && function_exists( 'wc_get_page_screen_id' )
			? wc_get_page_screen_id( 'shop-order' )
			: 'shop_order';
		add_meta_box(
			'fishotel-shipping-flag',
			__( '⚠️ Shipping refund pending', 'fishotel' ),
			[ __CLASS__, 'render_flag_meta_box' ],
			$screen,
			'normal',
			'high'
		);
	}

	public static function render_flag_meta_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order
			? $post_or_order
			: ( $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : null );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		echo '<div style="background:#fcf3cd;border:2px solid #d4a017;border-radius:4px;padding:12px 14px;color:#3a2f00;">';

		if ( self::is_fulfillment( $order ) ) {
			$ff_id      = $order->get_id();
			$duplicates = self::duplicate_shipping_sources( $order );
			$count      = count( $duplicates );
			?>
			<p style="margin:0 0 10px;font-weight:600;">
				<?php
				echo esc_html( sprintf(
					/* translators: %d = number of duplicate sources */
					_n(
						'This fulfillment has a duplicate shipping charge on %d source order. The combined shipment only needs one shipping charge — this is refundable:',
						'This fulfillment has duplicate shipping charges across %d source orders. The combined shipment only needs one shipping charge — these are refundable:',
						$count,
						'fishotel'
					),
					$count
				) );
				?>
			</p>
			<?php
			foreach ( $duplicates as $dup ) {
				self::render_flag_row( $dup['order'], $ff_id, /*on_source_page=*/ false );
			}
		} else {
			$ff_id = (int) self::get_fulfillment( $order );
			self::render_flag_row( $order, $ff_id, /*on_source_page=*/ true );
		}

		echo '</div>';
	}

	/** One flagged-source row inside the banner. */
	private static function render_flag_row( WC_Order $source, $ff_id, $on_source_page ) {
		$amount   = fishotel_source_unrefunded_shipping( $source );
		$amount_s = html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
		$reason   = sprintf(
			/* translators: %d = fulfillment ID */
			__( 'Combined into fulfillment #FF-%d — duplicate shipping', 'fishotel' ),
			(int) $ff_id
		);
		$dismiss_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=' . self::ACTION_DISMISS_FLAG . '&order_id=' . $source->get_id() ),
			self::ACTION_DISMISS_FLAG . '_' . $source->get_id()
		);
		?>
		<div style="margin:0 0 10px;">
			<p style="margin:0 0 8px;font-weight:600;">
				<?php
				printf(
					/* translators: 1: source order number, 2: amount */
					esc_html__( 'Source order #%1$s has a %2$s shipping charge. This fulfillment ships as one box, so the duplicate shipping is likely refundable.', 'fishotel' ),
					esc_html( $source->get_order_number() ),
					esc_html( $amount_s )
				);
				?>
			</p>
			<p style="margin:0;">
				<?php if ( $on_source_page ) : ?>
					<button type="button" class="button button-primary" data-fishotel-refund
						data-amount="<?php echo esc_attr( wc_format_decimal( $amount ) ); ?>"
						data-reason="<?php echo esc_attr( $reason ); ?>">
						<?php
						/* translators: %s = amount */
						printf( esc_html__( 'Refund %s', 'fishotel' ), esc_html( $amount_s ) );
						?>
					</button>
				<?php else : ?>
					<a class="button button-primary"
						href="<?php echo esc_url( add_query_arg( 'fishotel_refund_shipping', '1', $source->get_edit_order_url() ) ); ?>">
						<?php
						/* translators: 1: amount, 2: order number */
						printf( esc_html__( 'Refund %1$s (order #%2$s)', 'fishotel' ), esc_html( $amount_s ), esc_html( $source->get_order_number() ) );
						?>
					</a>
				<?php endif; ?>
				<a class="button" href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss', 'fishotel' ); ?></a>
			</p>
		</div>
		<?php

		if ( $on_source_page ) {
			$auto = isset( $_GET['fishotel_refund_shipping'] ) && '1' === $_GET['fishotel_refund_shipping']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			?>
			<script>
			( function () {
				function prefill( amount, reason ) {
					var open = document.querySelector( 'button.refund-items' );
					if ( open ) { open.click(); }
					setTimeout( function () {
						var reasonEl = document.querySelector( '#refund_reason' );
						if ( reasonEl ) { reasonEl.value = reason; }
						var ship = document.querySelector( 'input[name^="refund_shipping["]' );
						if ( ship ) {
							ship.value = amount;
							ship.dispatchEvent( new Event( 'change', { bubbles: true } ) );
						} else {
							var amt = document.querySelector( '#refund_amount' );
							if ( amt ) { amt.value = amount; amt.dispatchEvent( new Event( 'change', { bubbles: true } ) ); }
						}
						var items = document.querySelector( '#woocommerce-order-items' );
						if ( items ) { items.scrollIntoView( { behavior: 'smooth' } ); }
					}, 350 );
				}
				var btn = document.querySelector( '[data-fishotel-refund]' );
				if ( btn ) {
					btn.addEventListener( 'click', function () {
						prefill( btn.getAttribute( 'data-amount' ), btn.getAttribute( 'data-reason' ) );
					} );
					<?php if ( $auto ) : ?>
					prefill( btn.getAttribute( 'data-amount' ), btn.getAttribute( 'data-reason' ) );
					<?php endif; ?>
				}
			} )();
			</script>
			<?php
		}
	}

	public static function handle_dismiss_flag() {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'fishotel' ), '', [ 'response' => 403 ] );
		}
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		check_admin_referer( self::ACTION_DISMISS_FLAG . '_' . $order_id );

		$order    = wc_get_order( $order_id );
		$redirect = $order instanceof WC_Order ? $order->get_edit_order_url() : admin_url();
		if ( $order instanceof WC_Order ) {
			$order->update_meta_data( self::META_FLAG_DISMISSED, '1' );
			$order->add_order_note( __( 'Shipping refund flag dismissed.', 'fishotel' ) );
			$order->save();
		}
		wp_safe_redirect( $redirect );
		exit;
	}

	// ── Piece 4: visible auto-combine-skipped flag ───────────────────

	/** True when Piece 4's meta box is switched off (the note still writes). */
	private static function combine_flag_disabled() {
		return defined( 'FISHOTEL_COMBINE_SKIP_FLAG_OFF' ) && FISHOTEL_COMBINE_SKIP_FLAG_OFF;
	}

	/**
	 * Record on the new order why it was not combined by itself, so the
	 * yellow box on its screen can say so (SKIP_ADDRESS or SKIP_DAY).
	 */
	private static function flag_combine_skipped( WC_Order $order, WC_Order $candidate, $reason = self::SKIP_ADDRESS ) {
		// Respect a prior dismissal — don't re-flag what admin already cleared.
		if ( '1' === (string) $order->get_meta( self::META_COMBINE_SKIPPED_DISMISSED ) ) {
			return;
		}
		$order->update_meta_data( self::META_COMBINE_SKIPPED_REASON, self::SKIP_DAY === $reason ? self::SKIP_DAY : self::SKIP_ADDRESS );
		$order->update_meta_data( self::META_COMBINE_SKIPPED_WITH, (int) $candidate->get_id() );
		$order->save();
	}

	/**
	 * Why the yellow box is on this order: SKIP_ADDRESS, SKIP_DAY, or ''
	 * when it has no active (un-dismissed, unresolved) flag.
	 *
	 * @return string
	 */
	public static function combine_skip_reason( WC_Order $order ) {
		$reason = (string) $order->get_meta( self::META_COMBINE_SKIPPED_REASON );
		if ( ! in_array( $reason, [ self::SKIP_ADDRESS, self::SKIP_DAY ], true ) ) {
			return '';
		}
		if ( '1' === (string) $order->get_meta( self::META_COMBINE_SKIPPED_DISMISSED ) ) {
			return '';
		}
		// Resolved once the order joined a fulfillment (force-combine or manual).
		if ( self::is_fulfillment( $order ) || self::get_fulfillment( $order ) ) {
			return '';
		}
		return (int) $order->get_meta( self::META_COMBINE_SKIPPED_WITH ) > 0 ? $reason : '';
	}

	/** True when this order has an active (un-dismissed, unresolved) skip flag. */
	private static function has_active_combine_skip( WC_Order $order ) {
		return '' !== self::combine_skip_reason( $order );
	}

	public static function register_combine_skipped_meta_box( $screen_or_post = null ) {
		if ( self::combine_flag_disabled() ) {
			return;
		}
		$order = $screen_or_post instanceof WC_Order
			? $screen_or_post
			: ( $screen_or_post instanceof WP_Post ? wc_get_order( $screen_or_post->ID ) : null );
		if ( ! $order instanceof WC_Order || ! self::has_active_combine_skip( $order ) ) {
			return;
		}

		$screen = self::on_hpos_screen() && function_exists( 'wc_get_page_screen_id' )
			? wc_get_page_screen_id( 'shop-order' )
			: 'shop_order';
		add_meta_box(
			'fishotel-combine-skipped',
			self::SKIP_DAY === self::combine_skip_reason( $order )
				? __( '⚠️ Not combined by itself — the delivery days differ', 'fishotel' )
				: __( '⚠️ Auto-combine skipped — shipping address mismatch', 'fishotel' ),
			[ __CLASS__, 'render_combine_skipped_meta_box' ],
			$screen,
			'normal',
			'high'
		);
	}

	public static function render_combine_skipped_meta_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order
			? $post_or_order
			: ( $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : null );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$candidate = wc_get_order( (int) $order->get_meta( self::META_COMBINE_SKIPPED_WITH ) );
		if ( ! $candidate instanceof WC_Order ) {
			return;
		}

		$view_url    = $candidate->get_edit_order_url();
		$force_url   = wp_nonce_url(
			admin_url( 'admin-post.php?action=' . self::ACTION_FORCE_COMBINE . '&order_id=' . $order->get_id() ),
			self::ACTION_FORCE_COMBINE . '_' . $order->get_id()
		);
		$dismiss_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=' . self::ACTION_DISMISS_COMBINE_FLAG . '&order_id=' . $order->get_id() ),
			self::ACTION_DISMISS_COMBINE_FLAG . '_' . $order->get_id()
		);
		$force_confirm = esc_js( sprintf(
			/* translators: %s = order number */
			__( 'Combine this order with #%s into one fulfillment?', 'fishotel' ),
			$candidate->get_order_number()
		) );
		?>
		<div style="background:#fcf3cd;border:2px solid #d4a017;border-radius:4px;padding:12px 14px;color:#3a2f00;">
			<p style="margin:0 0 10px;font-weight:600;">
				<?php
				printf(
					self::SKIP_DAY === self::combine_skip_reason( $order )
						/* translators: %s = candidate order number */
						? esc_html__( 'This order was not put in a box with #%s by itself because their delivery days differ. Combining gives both the earlier day: tell the customer first.', 'fishotel' )
						/* translators: %s = candidate order number */
						: esc_html__( "This order couldn't auto-combine with #%s because the shipping addresses differ.", 'fishotel' ),
					esc_html( $candidate->get_order_number() )
				);
				?>
			</p>
			<p style="margin:0;">
				<a class="button" href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'View other order →', 'fishotel' ); ?></a>
				<a class="button button-primary" href="<?php echo esc_url( $force_url ); ?>" onclick="return confirm('<?php echo $force_confirm; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>');"><?php esc_html_e( 'Force combine anyway', 'fishotel' ); ?></a>
				<a class="button" href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss flag', 'fishotel' ); ?></a>
			</p>
		</div>
		<?php
	}

	/** Run the combine path maybe_auto_create would have, ignoring the mismatch. */
	public static function handle_force_combine() {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'fishotel' ), '', [ 'response' => 403 ] );
		}
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		check_admin_referer( self::ACTION_FORCE_COMBINE . '_' . $order_id );

		$order    = wc_get_order( $order_id );
		$redirect = $order instanceof WC_Order ? $order->get_edit_order_url() : admin_url();
		if ( $order instanceof WC_Order ) {
			$cand_id   = (int) $order->get_meta( self::META_COMBINE_SKIPPED_WITH );
			$candidate = wc_get_order( $cand_id );
			$pickup = 0;
			if ( $candidate instanceof WC_Order && self::is_pickup( $candidate ) ) {
				$pickup = $candidate;
			} elseif ( self::is_pickup( $order ) ) {
				$pickup = $order;
			}
			$nothing = 0;
			if ( self::has_nothing_to_ship( $order ) ) {
				$nothing = $order;
			} elseif ( $candidate instanceof WC_Order && self::has_nothing_to_ship( $candidate ) ) {
				$nothing = $candidate;
			}
			if ( $nothing instanceof WC_Order ) {
				// Only gift cards or other items that are not shipped (v1.36.0).
				$order->add_order_note( sprintf(
					/* translators: %s = order number */
					__( 'Force combine refused: order #%s has nothing to put in a box (only gift cards or other items that are not shipped). Flag cleared.', 'fishotel' ),
					$nothing->get_order_number()
				) );
				$redirect = add_query_arg( [ 'fishotel_combine_msg' => 'err_nothing_to_ship', 'fishotel_combine_order' => $nothing->get_order_number() ], $redirect );
			} elseif ( $pickup instanceof WC_Order ) {
				// A local pickup (v1.33.0) never goes in a box.
				$order->add_order_note( sprintf(
					/* translators: %s = order number */
					__( 'Force combine refused: order #%s is a local pickup. Flag cleared.', 'fishotel' ),
					$pickup->get_order_number()
				) );
				$redirect = add_query_arg( [ 'fishotel_combine_msg' => 'err_pickup', 'fishotel_combine_order' => $pickup->get_order_number() ], $redirect );
			} elseif ( $candidate instanceof WC_Order && ! self::is_fulfillment( $order ) && ! self::get_fulfillment( $order ) ) {
				// The flag may be days old: by now the candidate (or its
				// fulfillment) may have shipped. Combining into a closed box
				// would hide this order from the orders list for good, so
				// refuse, clear the flag and say so instead.
				$existing = self::get_fulfillment( $cand_id );
				$ff       = $existing ? wc_get_order( (int) $existing ) : null;
				$closed   = $existing
					? ( ! $ff instanceof WC_Order || ! $ff->has_status( self::STATUS_BARE ) )
					: ! $candidate->has_status( [ 'processing', 'on-hold' ] );
				if ( $closed ) {
					$order->add_order_note( sprintf(
						/* translators: %s = candidate order number */
						__( 'Force combine refused: order #%s (or its fulfillment) has already shipped/closed. Flag cleared.', 'fishotel' ),
						$candidate->get_order_number()
					) );
					$redirect = add_query_arg( 'fishotel_combine_msg', 'err_ff_closed', $redirect );
				} else {
					if ( $existing ) {
						self::add_source( $existing, $order->get_id() );
					} else {
						self::create_fulfillment( [ $cand_id, $order->get_id() ] );
					}
					$order->add_order_note( sprintf(
						self::SKIP_DAY === (string) $order->get_meta( self::META_COMBINE_SKIPPED_REASON )
							/* translators: %s = candidate order number */
							? __( 'Combined with order #%s by staff although their delivery days differed. The box keeps the earlier day.', 'fishotel' )
							/* translators: %s = candidate order number */
							: __( 'Force-combined with order #%s by admin (address mismatch overridden).', 'fishotel' ),
						$candidate->get_order_number()
					) );
				}
			}
			// Clear the flag — resolved (combined), refused, or moot.
			$order->delete_meta_data( self::META_COMBINE_SKIPPED_REASON );
			$order->delete_meta_data( self::META_COMBINE_SKIPPED_WITH );
			$order->save();
		}
		wp_safe_redirect( $redirect );
		exit;
	}

	public static function handle_dismiss_combine_flag() {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'fishotel' ), '', [ 'response' => 403 ] );
		}
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		check_admin_referer( self::ACTION_DISMISS_COMBINE_FLAG . '_' . $order_id );

		$order    = wc_get_order( $order_id );
		$redirect = $order instanceof WC_Order ? $order->get_edit_order_url() : admin_url();
		if ( $order instanceof WC_Order ) {
			$order->update_meta_data( self::META_COMBINE_SKIPPED_DISMISSED, '1' );
			$order->add_order_note( __( 'Auto-combine mismatch flag dismissed.', 'fishotel' ) );
			$order->save();
		}
		wp_safe_redirect( $redirect );
		exit;
	}

	// ── Sortable Delivery Date column ────────────────────────────────

	public static function add_sortable_delivery_column( $columns ) {
		$columns[ self::DELIVERY_COL ] = self::DELIVERY_COL;
		return $columns;
	}

	/**
	 * True when the requested orderby means "sort by delivery date". Accepts
	 * the real column key plus the human alias `delivery_date`: Jeff's daily
	 * routine opens the list with orderby=delivery_date&order=asc, which WC
	 * otherwise ignores silently (falls back to date). Column id unchanged.
	 */
	private static function is_delivery_orderby( $orderby ) {
		return in_array( (string) $orderby, [ self::DELIVERY_COL, 'delivery_date' ], true );
	}

	public static function sort_delivery_cpt( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( 'shop_order' !== $query->get( 'post_type' ) ) {
			return;
		}
		if ( self::is_delivery_orderby( $query->get( 'orderby' ) ) ) {
			$query->set( 'meta_key', self::META_SHIP_DATE );
			$query->set( 'orderby', 'meta_value' );
		}
	}

	public static function sort_delivery_hpos( $args ) {
		if ( isset( $args['orderby'] ) && self::is_delivery_orderby( $args['orderby'] ) ) {
			$args['meta_key'] = self::META_SHIP_DATE; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$args['orderby']  = 'meta_value';
		}
		return $args;
	}

	// ── Migration ────────────────────────────────────────────────────

	/**
	 * One-time, idempotent migration of Phase 2 combined orders (primary +
	 * _fishotel_combined_into secondaries) into fulfillments. Version-gated
	 * via an option so it survives self-updates of the theme (where the
	 * after_switch_theme activation hook never re-fires).
	 */
	public static function maybe_migrate() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( '1' === (string) get_option( self::META_MIGRATED, '0' ) ) {
			return;
		}
		try {
			self::run_migration();
		} catch ( \Throwable $e ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Fulfillment migration failed: ' . $e->getMessage(), [ 'source' => 'fishotel-fulfillment' ] );
			}
		}
		// Mark done regardless: a partial migration shouldn't loop on every
		// admin request. Any stragglers can be combined manually.
		update_option( self::META_MIGRATED, '1', false );
	}

	private static function run_migration() {
		global $wpdb;

		// Find every primary referenced by a Phase 2 secondary.
		if ( fishotel_order_hpos_active() ) {
			$table     = $wpdb->prefix . 'wc_orders_meta';
			$primaries = $wpdb->get_col( $wpdb->prepare(
				"SELECT DISTINCT meta_value FROM {$table} WHERE meta_key = %s",
				'_fishotel_combined_into'
			) );
		} else {
			$primaries = $wpdb->get_col( $wpdb->prepare(
				"SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s",
				'_fishotel_combined_into'
			) );
		}

		foreach ( (array) $primaries as $primary_id ) {
			$primary_id = (int) $primary_id;
			$primary    = wc_get_order( $primary_id );
			if ( ! $primary instanceof WC_Order || 'shop_order' !== $primary->get_type() ) {
				continue;
			}
			if ( self::get_fulfillment( $primary ) || self::is_fulfillment( $primary ) ) {
				continue; // Already migrated.
			}

			$secondaries = function_exists( 'fishotel_order_get_secondaries' )
				? fishotel_order_get_secondaries( $primary_id )
				: [];
			$source_ids  = array_merge( [ $primary_id ], array_map( 'intval', $secondaries ) );

			$ff_id = self::create_fulfillment( $source_ids );
			if ( ! $ff_id ) {
				continue;
			}

			// Clear obsolete Phase 2 metas from all sources. First preserve any
			// Phase 2 ship-date backup: a Phase 2 secondary already had its
			// _fishotel_shipping_date cleared (so attach_source above backed up
			// nothing), but its true original date lives in the old backup key.
			// Carry it into the new key so Delete Fulfillment can still restore.
			foreach ( $source_ids as $sid ) {
				$o = wc_get_order( (int) $sid );
				if ( ! $o instanceof WC_Order ) {
					continue;
				}
				$old_backup = (string) $o->get_meta( '_fishotel_combined_orig_ship_date' );
				if ( '' !== $old_backup && '' === (string) $o->get_meta( self::META_ORIG_SHIP ) ) {
					$o->update_meta_data( self::META_ORIG_SHIP, $old_backup );
				}
				$o->delete_meta_data( '_fishotel_combined_into' );
				$o->delete_meta_data( '_fishotel_combined_orig_ship_date' );
				$o->delete_meta_data( '_fishotel_combined_orphan_warned' );
				$o->save();
			}
		}
	}

	// ── Analytics + totals backfill ──────────────────────────────────

	/** Keep fulfillment orders out of WC Analytics revenue. */
	public static function exclude_from_analytics( $statuses ) {
		$statuses   = (array) $statuses;
		$statuses[] = self::STATUS_BARE;
		$statuses[] = self::STATUS;
		return array_values( array_unique( $statuses ) );
	}

	/**
	 * Force the wc_order_stats row of a fulfillment to the excluded
	 * wc-fulfillment status regardless of the order's live status, so its
	 * aggregated total, copied items and customer never count alongside the
	 * source orders once it auto-advances to shipped/completed.
	 *
	 * @param array    $data  Row about to be written to wc_order_stats.
	 * @param WC_Order $order
	 * @return array
	 */
	public static function pin_analytics_status( $data, $order ) {
		if ( is_array( $data ) && $order instanceof WC_Order && self::is_fulfillment( $order ) ) {
			$data['status'] = self::STATUS;
		}
		return $data;
	}

	/**
	 * One-time backfill: fulfillments created before _recorded_sales was
	 * stamped at creation would bump product total_sales again on completion.
	 * Only open ones (wc-fulfillment / wc-shipped) can still complete, so
	 * only those are stamped. Version-gated + idempotent.
	 */
	public static function maybe_backfill_recorded_sales() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$flag = 'fishotel_fulfillment_recorded_sales_backfilled_v1';
		if ( '1' === (string) get_option( $flag, '0' ) ) {
			return;
		}
		try {
			$ids = wc_get_orders( [
				'limit'  => -1,
				'status' => [ self::STATUS_BARE, 'shipped' ],
				'return' => 'ids',
			] );
			foreach ( (array) $ids as $ff_id ) {
				$f = wc_get_order( (int) $ff_id );
				if ( ! $f instanceof WC_Order || ! self::is_fulfillment( $f ) ) {
					continue;
				}
				if ( 'yes' !== (string) $f->get_meta( '_recorded_sales' ) ) {
					$f->update_meta_data( '_recorded_sales', 'yes' );
					$f->save_meta_data();
				}
			}
		} catch ( \Throwable $e ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Fulfillment recorded_sales backfill failed: ' . $e->getMessage(), [ 'source' => 'fishotel-fulfillment' ] );
			}
		}
		update_option( $flag, '1', false );
	}

	/**
	 * One-time backfill: pre-1.15.1 fulfillments were created with a $0
	 * order total. Recompute each from its sources so the orders-list Total
	 * column is accurate. Version-gated + idempotent.
	 */
	public static function maybe_backfill_totals() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( '1' === (string) get_option( self::META_TOTALS_BACKFILLED, '0' ) ) {
			return;
		}
		try {
			$ids = wc_get_orders( [
				'limit'  => -1,
				'status' => self::STATUS,
				'return' => 'ids',
			] );
			foreach ( (array) $ids as $ff_id ) {
				$f = wc_get_order( (int) $ff_id );
				if ( ! $f instanceof WC_Order || ! self::is_fulfillment( $f ) ) {
					continue;
				}
				$total = self::aggregate_total_from_ids( self::get_sources( $f ), $f );
				$f->set_total( $total );
				$f->update_meta_data( self::META_TOTAL, wc_format_decimal( $total ) );
				// Backfill display customer fields if missing.
				if ( '' === trim( (string) $f->get_billing_last_name() ) ) {
					$sources = self::get_sources( $f );
					$first   = $sources ? wc_get_order( (int) $sources[0] ) : null;
					if ( $first instanceof WC_Order ) {
						self::copy_customer_fields( $first, $f );
					}
				}
				$f->save();
			}
		} catch ( \Throwable $e ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Fulfillment totals backfill failed: ' . $e->getMessage(), [ 'source' => 'fishotel-fulfillment' ] );
			}
		}
		update_option( self::META_TOTALS_BACKFILLED, '1', false );
	}

	// ── Boxes made before v1.36.0 that hold a gift card (read only) ──

	/** How many open boxes (newest first) the read-only list looks at. */
	const NOTHING_TO_SHIP_LIST_MAX = 200;

	/** True when the last full list stopped at NOTHING_TO_SHIP_LIST_MAX boxes. */
	public static $nothing_to_ship_list_cut = false;

	/**
	 * Open combined boxes (status Fulfillment) that hold a line with nothing
	 * to put in a box — a gift card or another item that is not shipped,
	 * copied before v1.36.0 — or a source order with nothing to ship. READ
	 * ONLY: nothing is changed, saved or noted; staff fix a box by hand.
	 *
	 * @param WC_Order|null $only Look at this one box only (its own screen).
	 * @return array<int,array{box_id:int,number:string,url:string,lines:string[],orders:string[]}>
	 */
	public static function open_boxes_with_nothing_to_ship( $only = null ) {
		self::$nothing_to_ship_list_cut = false;
		if ( $only instanceof WC_Order ) {
			$boxes = [ $only ];
		} else {
			// One more than is looked at, to know whether the list stopped early.
			$boxes = (array) wc_get_orders( [
				'limit'   => self::NOTHING_TO_SHIP_LIST_MAX + 1,
				'status'  => [ self::STATUS ],
				'orderby' => 'date',
				'order'   => 'DESC',
			] );
			if ( count( $boxes ) > self::NOTHING_TO_SHIP_LIST_MAX ) {
				self::$nothing_to_ship_list_cut = true;
				$boxes                          = array_slice( $boxes, 0, self::NOTHING_TO_SHIP_LIST_MAX );
			}
		}
		$out = [];
		foreach ( $boxes as $box ) {
			$box = self::to_order( $box );
			if ( ! $box instanceof WC_Order || ! self::is_fulfillment( $box ) || ! $box->has_status( self::STATUS_BARE ) ) {
				continue;
			}
			$lines = [];
			foreach ( $box->get_items( 'line_item' ) as $item ) {
				if ( is_object( $item ) && ! self::line_ships( $item ) ) {
					$lines[] = (string) $item->get_name();
				}
			}
			$orders = [];
			foreach ( self::get_sources( $box ) as $sid ) {
				$src = wc_get_order( (int) $sid );
				if ( $src instanceof WC_Order && self::has_nothing_to_ship( $src ) ) {
					$orders[] = (string) $src->get_order_number();
				}
			}
			if ( empty( $lines ) && empty( $orders ) ) {
				continue;
			}
			$out[] = [
				'box_id' => (int) $box->get_id(),
				'number' => (string) $box->get_order_number(),
				'url'    => (string) $box->get_edit_order_url(),
				'lines'  => $lines,
				'orders' => $orders,
			];
		}
		return $out;
	}

	/**
	 * Print the list (Scan Combinable page, and a box's own Fulfillment box):
	 * each box with a link, what in it is not shipped, and the steps to fix
	 * it by hand with the buttons that exist. Nothing when the list is empty.
	 *
	 * @param array $rows open_boxes_with_nothing_to_ship()
	 * @param bool  $cut  The list stopped at NOTHING_TO_SHIP_LIST_MAX boxes: the page says so.
	 */
	public static function render_nothing_to_ship_list( array $rows, $cut = false ) {
		if ( $cut ) {
			?>
			<p class="description fishotel-nothing-to-ship-cut">
				<?php
				printf(
					/* translators: %d = number of boxes */
					esc_html__( 'Only the newest %d open boxes were looked at for gift cards. Older open boxes were not checked.', 'fishotel' ),
					(int) self::NOTHING_TO_SHIP_LIST_MAX
				);
				?>
			</p>
			<?php
		}
		if ( empty( $rows ) ) {
			return;
		}
		?>
		<div class="notice notice-warning inline fishotel-nothing-to-ship" style="margin:10px 0;padding:8px 12px;">
			<p style="margin:0 0 6px;font-weight:600;"><?php esc_html_e( 'Open boxes that hold a gift card (or another item that is not shipped)', 'fishotel' ); ?></p>
			<ul style="margin:0 0 6px 18px;list-style:disc;">
				<?php foreach ( $rows as $row ) : ?>
					<li>
						<a href="<?php echo esc_url( $row['url'] ); ?>"><?php echo esc_html( sprintf( /* translators: %s = box order number */ __( 'Box #%s', 'fishotel' ), $row['number'] ) ); ?></a>
						<?php
						$parts = [];
						if ( ! empty( $row['lines'] ) ) {
							/* translators: %s = item names */
							$parts[] = sprintf( __( 'holds %s', 'fishotel' ), implode( ', ', $row['lines'] ) );
						}
						if ( ! empty( $row['orders'] ) ) {
							/* translators: %s = order numbers */
							$parts[] = sprintf( __( 'order %s in it has nothing to ship', 'fishotel' ), '#' . implode( ', #', $row['orders'] ) );
						}
						echo esc_html( ' — ' . implode( '; ', $parts ) . '.' );
						?>
					</li>
				<?php endforeach; ?>
			</ul>
			<p style="margin:0;">
				<?php esc_html_e( 'Nothing was changed on these boxes. To take the gift card out of one by hand, before anything in it is packed or has a tracking number: 1. Open the box and press Delete Fulfillment (in its Fulfillment box). This puts each order back on its own, with its own delivery day; no order is cancelled. 2. Put the orders with fish together again: open FisHotel Theme → Scan Combinable, tick the customer\'s line and press Combine Selected (for just two orders, Combine Orders on one of them does the same). The new box leaves gift cards out, and a gift-card-only order is not combined. The gift card stays on the customer\'s own order and is delivered as usual.', 'fishotel' ); ?>
			</p>
		</div>
		<?php
	}

	// ── Scan for Combinable Orders tool ──────────────────────────────

	public static function register_scan_tool() {
		add_submenu_page(
			'fishotel-theme',
			__( 'Scan for Combinable Orders', 'fishotel' ),
			__( 'Scan Combinable', 'fishotel' ),
			'manage_woocommerce',
			self::PAGE_SCAN,
			[ __CLASS__, 'render_scan_page' ]
		);
	}

	/**
	 * Group same-customer processing orders that aren't already fulfilled.
	 * Returns groups with 2+ orders, each tagged with whether all their
	 * shipping addresses match.
	 *
	 * @return array<int,array{key:string,name:string,orders:int[],address_match:bool}>
	 */
	public static function scan_combinable_groups() {
		$ids = wc_get_orders( [
			'limit'   => 200,
			'status'  => [ 'wc-processing' ],
			'orderby' => 'date',
			'order'   => 'DESC',
			'return'  => 'ids',
		] );

		$by_customer = [];
		foreach ( (array) $ids as $id ) {
			$o = wc_get_order( (int) $id );
			if ( ! $o instanceof WC_Order || 'shop_order' !== $o->get_type() ) {
				continue;
			}
			if ( self::is_fulfillment( $o ) || self::get_fulfillment( $o ) ) {
				continue;
			}
			// A local pickup (v1.33.0) is never offered for a box.
			if ( self::is_pickup( $o ) ) {
				continue;
			}
			// Nor an order with nothing to put in a box (v1.36.0).
			if ( self::has_nothing_to_ship( $o ) ) {
				continue;
			}
			$cid = (int) $o->get_customer_id();
			$key = $cid > 0 ? 'cid:' . $cid : 'email:' . strtolower( trim( (string) $o->get_billing_email() ) );
			if ( 'email:' === $key ) {
				continue; // No way to group a guest with no email.
			}
			$by_customer[ $key ][] = $o;
		}

		$groups = [];
		foreach ( $by_customer as $key => $orders ) {
			if ( count( $orders ) < 2 ) {
				continue;
			}
			$hashes = [];
			foreach ( $orders as $o ) {
				$hashes[] = self::ship_hash( $o );
			}
			$first = $orders[0];
			$name  = trim( $first->get_formatted_shipping_full_name() );
			if ( '' === $name ) {
				$name = trim( $first->get_formatted_billing_full_name() );
			}
			$groups[] = [
				'key'           => $key,
				'name'          => $name,
				'orders'        => array_map( static function ( $o ) {
					return $o->get_id();
				}, $orders ),
				'address_match' => 1 === count( array_unique( $hashes ) ),
			];
		}
		return $groups;
	}

	public static function render_scan_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'fishotel' ) );
		}
		$groups   = self::scan_combinable_groups();
		$eligible = array_filter( $groups, static function ( $g ) {
			return $g['address_match'];
		} );
		$differs  = array_filter( $groups, static function ( $g ) {
			return ! $g['address_match'];
		} );
		$done = isset( $_GET['fishotel_combined_count'] ) ? absint( wp_unslash( $_GET['fishotel_combined_count'] ) ) : -1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Scan for Combinable Orders', 'fishotel' ); ?></h1>
			<?php if ( $done >= 0 ) : ?>
				<div class="notice notice-success"><p>
					<?php
					printf(
						/* translators: %d = number of fulfillments created */
						esc_html( _n( 'Created %d fulfillment.', 'Created %d fulfillments.', $done, 'fishotel' ) ),
						(int) $done
					);
					?>
				</p></div>
			<?php endif; ?>

			<p class="description">
				<?php esc_html_e( 'Same-customer processing orders that are not yet part of a fulfillment. Review and combine — same customer does not always mean same shipment.', 'fishotel' ); ?>
			</p>
			<p class="description">
				<?php esc_html_e( 'Orders with nothing to put in a box (only gift cards or other items that are not shipped) are never listed here.', 'fishotel' ); ?>
			</p>
			<?php
			$nothing_rows = self::open_boxes_with_nothing_to_ship();
			self::render_nothing_to_ship_list( $nothing_rows, self::$nothing_to_ship_list_cut );
			?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_COMBINE_SELECTED ); ?>">
				<?php wp_nonce_field( self::ACTION_COMBINE_SELECTED ); ?>

				<h2><?php esc_html_e( 'Eligible (matching shipping address)', 'fishotel' ); ?></h2>
				<?php if ( empty( $eligible ) ) : ?>
					<p><em><?php esc_html_e( 'No eligible groups found.', 'fishotel' ); ?></em></p>
				<?php else : ?>
					<table class="widefat striped" style="max-width:760px;">
						<thead><tr>
							<td style="width:28px;"></td>
							<th><?php esc_html_e( 'Customer', 'fishotel' ); ?></th>
							<th><?php esc_html_e( 'Orders', 'fishotel' ); ?></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $eligible as $g ) : ?>
							<tr>
								<td><input type="checkbox" name="groups[]" value="<?php echo esc_attr( implode( ',', $g['orders'] ) ); ?>" checked></td>
								<td><?php echo esc_html( $g['name'] ); ?></td>
								<td>
									<?php
									$nums = array_map( static function ( $id ) {
										$o = wc_get_order( (int) $id );
										return '#' . ( $o instanceof WC_Order ? $o->get_order_number() : $id );
									}, $g['orders'] );
									echo esc_html( implode( ', ', $nums ) );
									?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Combine Selected', 'fishotel' ); ?></button></p>
				<?php endif; ?>
			</form>

			<?php if ( ! empty( $differs ) ) : ?>
				<h2><?php esc_html_e( 'Address differs — review manually', 'fishotel' ); ?></h2>
				<table class="widefat striped" style="max-width:760px;">
					<thead><tr>
						<th><?php esc_html_e( 'Customer', 'fishotel' ); ?></th>
						<th><?php esc_html_e( 'Orders', 'fishotel' ); ?></th>
						<th><?php esc_html_e( 'Note', 'fishotel' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $differs as $g ) : ?>
						<tr>
							<td><?php echo esc_html( $g['name'] ); ?></td>
							<td>
								<?php
								$nums = array_map( static function ( $id ) {
									$o = wc_get_order( (int) $id );
									return '#' . ( $o instanceof WC_Order ? $o->get_order_number() : $id );
								}, $g['orders'] );
								echo esc_html( implode( ', ', $nums ) );
								?>
							</td>
							<td style="color:#b32d2e;"><?php esc_html_e( 'Shipping addresses differ', 'fishotel' ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function handle_combine_selected() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'fishotel' ), '', [ 'response' => 403 ] );
		}
		check_admin_referer( self::ACTION_COMBINE_SELECTED );

		$groups  = isset( $_POST['groups'] ) && is_array( $_POST['groups'] ) ? wp_unslash( $_POST['groups'] ) : [];
		$created = 0;
		foreach ( $groups as $group ) {
			$ids = array_filter( array_map( 'intval', explode( ',', (string) $group ) ) );
			if ( count( $ids ) < 2 ) {
				continue;
			}
			if ( self::create_fulfillment( $ids ) ) {
				$created++;
			}
		}

		$redirect = add_query_arg(
			[ 'page' => self::PAGE_SCAN, 'fishotel_combined_count' => $created ],
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $redirect );
		exit;
	}
}
