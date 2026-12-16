<?php
/**
 * FisHotel Shipments Meta Box (Phase 3).
 *
 * Renders a single "Shipments" main-column meta box on every shop_order edit
 * page (standalone AND fulfillment), replacing the disconnected Phase 1 per-
 * line tracking UI + the default ShipTracker sidebar widget.
 *
 * The meta box does NOT write to ShipTracker's wp_fst_shipments directly. The
 * "Add Shipment" form POSTs to ShipTracker's existing wp_ajax_fst_add_tracking
 * with a line_item_ids[] array; ShipTracker v1.9.1+ handles fan-out for
 * fulfillments, status transitions, and customer emails (subject + items
 * filtered per shipment).
 *
 * v1.26.0: when the active ShipTracker records what a box cost to ship
 * (v1.9.17+, detected by capability — FisHotel_Shipment_Cost::supported()),
 * the form also sends the optional label_cost / box_dims / box_weight /
 * label_source, each shipment shows its box's cost with an inline edit that
 * posts to wp_ajax_fst_set_label_cost, and a line under the list compares
 * the shipping paid with the label cost. Against an older ShipTracker none
 * of that is rendered and the box behaves exactly as before.
 *
 * Packing (ShipTracker v1.9.18+, FisHotel_Shipment_Cost::packing_supported()):
 * choosing a box in the Add Shipment form opens a "Packing" block pre-filled
 * with ShipTracker's usual materials for that box and this order (the box
 * itself, the bags of its fish, a heat pack or ice packs when the weather check
 * asks for them, the foam and paper amounts), sent as `materials`; each
 * shipment shows its materials and full cost (label + materials) and edits
 * them in the same inline form; and an order with no shipment gets "How it
 * went out": with a label, as a local pickup, or in another order's box —
 * saved through wp_ajax_fst_set_ship_mode. The only requests the theme
 * answers itself are two read-only lookups: the order behind that last
 * choice (wp_ajax_fishotel_ship_with_lookup) and "is this tracking number
 * already a box with its packing recorded?" (wp_ajax_fishotel_box_lookup),
 * asked before packing is sent so a second order put in a box never
 * replaces what the box has on record. Against ShipTracker v1.9.17 the box
 * is the v1.26.0 label cost box, unchanged.
 *
 * Packing's box (v1.27.0, FisHotel Misc v0.46.15+ — FisHotel_Packing_Prefill):
 * the Add Shipment form starts on the box the Packing section picked for
 * the order, marked "From Packing (confirmed)" or "(suggested)" with a
 * "clear", and its packing block is open as if the box had been picked by
 * hand; on an order in several boxes it is the first one not used up by a
 * box already on the order ("Box 2 of 3"). A box that is already recorded
 * keeps its record — one recorded without a size only gets a "Use Packing's
 * box" link in its form. The fish bag line counts the bags Packing plans —
 * every bag doubled, tripled for a fish with spines — because Misc answers
 * ShipTracker's fish count with them; the line says so. Ticking only lines
 * that are not in Packing's box (dry goods sent ahead) takes the form off
 * it; a tracking number that is already a box of another order keeps the
 * size it has; and a box changed in the Packing box is asked for again
 * (ajax_packing_box()) instead of waiting for a reload. Without Misc, or
 * when it has no plan for the order, none of this is rendered.
 *
 * USPS letters (ShipTracker v1.10.0): a letter is one plain line under the
 * boxes and stays out of every box count and cost (v1.28.1). Its shipment
 * row lists the order's sticker lines, and ShipTracker counts those lines
 * as shipped. Since v1.32.1 the box says the same: a line a current (not
 * voided) letter covers reads "— mailed by letter" or "— letter label
 * printed, not mailed yet" in the Add Shipment form, cannot be ticked, and
 * no longer counts as still to ship (get_letter_covered_items(),
 * get_covered_item_ids()). A sticker that waits for its letter says so and
 * is left out of "Select all unshipped items" (get_letter_waiting_ids()).
 * Without ShipTracker's letters (its v1.9.18 and older) none of this
 * happens.
 *
 * A shipping cost that waits for its tracking number (v1.36.2, ShipTracker
 * 1.10.2 — waiting_supported()): the supplier says what the box costs when
 * the order is placed there, days before the tracking number. A row saves
 * it on the order (fst_set_waiting_cost) — in the "Items at
 * EverythingAquatic" panel when the order has supplier lines, else just
 * above Add Shipment — and shows it while it waits, with Change and
 * Remove. While it waits, Add Shipment has "This box is the one that cost
 * $12.50" (posted as use_waiting_cost=1), a box with no label cost has
 * "Use the waiting cost ($12.50)" (fst_set_label_cost), and the line under
 * the list says so. ShipTracker moves the cost onto the box; the panel's
 * statuses follow by themselves (FisHotel_EA_Status). A cost that waits is
 * shown with Change and Remove wherever the box is drawn (also on a local
 * pickup); the tick box and the card button only where it can go on a box.
 * Against an older ShipTracker none of it is rendered and the box is the
 * one of v1.36.1.
 *
 * Kill switch: define( 'FISHOTEL_NEW_SHIPMENTS_UI_OFF', true ) in wp-config.php
 * disables this UI and restores Phase 1 + the default ShipTracker widget.
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

class FisHotel_Shipments_Metabox {

	const NONCE_ACTION = 'fst_nonce';
	const NONCE_FIELD  = 'fhsm_nonce';

	public static function init() {
		if ( self::kill_switch_on() ) {
			return;
		}
		add_action( 'add_meta_boxes_shop_order', [ __CLASS__, 'register' ], 30 );
		add_action( 'add_meta_boxes_woocommerce_page_wc-orders', [ __CLASS__, 'register' ], 30 );
		add_action( 'add_meta_boxes_shop_order', [ __CLASS__, 'hide_default_shiptracker_box' ], 35 );
		add_action( 'add_meta_boxes_woocommerce_page_wc-orders', [ __CLASS__, 'hide_default_shiptracker_box' ], 35 );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
		add_action( 'wp_ajax_fishotel_ship_with_lookup', [ __CLASS__, 'ajax_ship_with_lookup' ] );
		add_action( 'wp_ajax_fishotel_box_lookup', [ __CLASS__, 'ajax_box_lookup' ] );
		add_action( 'wp_ajax_fishotel_packing_box', [ __CLASS__, 'ajax_packing_box' ] );
	}

	public static function kill_switch_on() {
		return defined( 'FISHOTEL_NEW_SHIPMENTS_UI_OFF' ) && FISHOTEL_NEW_SHIPMENTS_UI_OFF;
	}

	/** Resolve the order arg passed to add_meta_boxes_{screen} (WP_Post on CPT, WC_Order on HPOS). */
	private static function resolve_order( $post_or_order ) {
		if ( $post_or_order instanceof WC_Order ) {
			return $post_or_order;
		}
		if ( $post_or_order instanceof WP_Post ) {
			$o = wc_get_order( $post_or_order->ID );
			return $o instanceof WC_Order ? $o : null;
		}
		return null;
	}

	/** The current order edit screen id (HPOS-aware). */
	private static function screen_id() {
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$hpos = wc_get_page_screen_id( 'shop-order' );
			if ( function_exists( 'get_current_screen' ) ) {
				$current = get_current_screen();
				if ( $current && $current->id === $hpos ) {
					return $hpos;
				}
			}
		}
		return 'shop_order';
	}

	public static function register( $screen_or_post = null ) {
		$order = self::resolve_order( $screen_or_post );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		// Render on every shop_order, including source orders folded into a
		// fulfillment. After ShipTracker fan-out, each source carries its own
		// wp_fst_shipments row — viewing the source order needs to surface
		// that shipment + its tracking link, not hide the box entirely.
		add_meta_box(
			'fishotel-shipments',
			__( 'Shipments', 'fishotel' ),
			[ __CLASS__, 'render' ],
			self::screen_id(),
			'normal',
			'high'
		);
	}

	/** Hide ShipTracker's default sidebar widget when the new UI is active. */
	public static function hide_default_shiptracker_box() {
		remove_meta_box( 'fst-shipment-tracking', self::screen_id(), 'side' );
	}

	public static function enqueue_assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}
		$relevant = in_array( $screen->id, [ 'shop_order' ], true )
			|| ( function_exists( 'wc_get_page_screen_id' ) && $screen->id === wc_get_page_screen_id( 'shop-order' ) );
		if ( ! $relevant ) {
			return;
		}
		$ver = function_exists( 'fishotel_asset_version' )
			? fishotel_asset_version( 'assets/js/admin-shipments.js' )
			: FISHOTEL_THEME_VERSION;
		wp_enqueue_script(
			'fishotel-admin-shipments',
			FISHOTEL_THEME_URI . '/assets/js/admin-shipments.js',
			[ 'jquery' ],
			$ver,
			true
		);
		$css_ver = function_exists( 'fishotel_asset_version' )
			? fishotel_asset_version( 'assets/css/admin-shipments.css' )
			: FISHOTEL_THEME_VERSION;
		wp_enqueue_style(
			'fishotel-admin-shipments',
			FISHOTEL_THEME_URI . '/assets/css/admin-shipments.css',
			[],
			$css_ver
		);
	}

	public static function render( $post_or_order ) {
		$order = self::resolve_order( $post_or_order );
		if ( ! $order instanceof WC_Order ) {
			echo '<p>' . esc_html__( 'Could not load order.', 'fishotel' ) . '</p>';
			return;
		}

		$is_fulfillment   = function_exists( 'fishotel_is_fulfillment' ) && fishotel_is_fulfillment( $order );
		$items_by_source  = self::resolve_displayable_items( $order, $is_fulfillment );
		$all_rows         = self::resolve_all_rows( $order, $is_fulfillment );
		$shipments        = FisHotel_Shipment_Cost::without_letters( $all_rows );
		// USPS letters (ShipTracker v1.10.0): one plain line each under the
		// boxes; ShipTracker's "USPS Letter Tracking" box looks after them.
		$letters          = FisHotel_Shipment_Cost::only_letters( $all_rows );
		$legacy_shipments = self::resolve_phase1_legacy_shipments( $order, $is_fulfillment );
		$box_covered_ids  = self::get_box_covered_item_ids( $order, $is_fulfillment );
		// The lines only a letter covers (v1.32.1): item id => 'mailed' or
		// 'printed'. A line that is in a box as well stays "shipped".
		$letter_items     = array_diff_key( self::get_letter_covered_items( $order, $is_fulfillment, $letters ), array_flip( $box_covered_ids ) );
		$covered_ids      = array_values( array_unique( array_merge( $box_covered_ids, array_keys( $letter_items ) ) ) );
		// The letters ShipTracker still has on record on this view: with one
		// the box never says "No shipments yet." above its line.
		$live_letters     = self::live_letter_count( $letters );
		// Sticker lines that wait for a letter not made yet: noted, and left
		// out of "Select all unshipped items".
		$letter_waiting   = self::get_letter_waiting_ids( $items_by_source );

		// Label cost (ShipTracker v1.9.17+). Any failure here only hides the
		// cost controls — the rest of the box must keep working.
		$cost_supported = FisHotel_Shipment_Cost::supported();
		$cost_boxes     = [];
		$cost_sources   = [];
		$cost_cards     = [];
		$cost_summary   = null;
		$view_order_ids = [];
		$order_boxes    = [];
		if ( $cost_supported ) {
			try {
				$view_order_ids = self::view_order_ids( $order, $is_fulfillment );
				$order_boxes    = FisHotel_Shipment_Cost::order_boxes( $view_order_ids );
				$cost_boxes     = FisHotel_Shipment_Cost::standard_boxes();
				$cost_sources   = FisHotel_Shipment_Cost::label_sources();
				$cost_cards     = FisHotel_Shipment_Cost::plan_cards( $shipments, $order_boxes );
			} catch ( \Throwable $e ) {
				$cost_supported = false;
			}
		}

		// Packing and "How it went out" (ShipTracker v1.9.18+). A failure
		// here leaves the label cost box of v1.26.0 standing.
		$packing = null;
		if ( $cost_supported && FisHotel_Shipment_Cost::packing_supported() ) {
			try {
				$packing = self::packing_view( $order, $is_fulfillment, $items_by_source, $shipments, $cost_cards, $covered_ids, $order_boxes );
			} catch ( \Throwable $e ) {
				$packing = null;
			}
		}

		if ( $cost_supported ) {
			try {
				$cost_summary = FisHotel_Shipment_Cost::view_summary( $view_order_ids, $order_boxes, $packing ? $packing['riders'] : [] );
			} catch ( \Throwable $e ) {
				$cost_supported = false;
				$packing        = null;
			}
		}

		// Packing's box (FisHotel Misc v0.46.15+). Null — Misc is missing,
		// older or has no plan for the order — leaves the box as it was.
		$from_packing = null;
		if ( $cost_supported ) {
			try {
				$from_packing = FisHotel_Packing_Prefill::for_order( $order, $cost_boxes, $order_boxes, $shipments );
			} catch ( \Throwable $e ) {
				$from_packing = null;
			}
		}

		// A shipping cost that waits for its tracking number (ShipTracker
		// 1.10.2). A failure here leaves the box of v1.36.1.
		$waiting_supported = false;
		$waiting           = null;
		if ( $cost_supported && self::waiting_supported() ) {
			try {
				$waiting           = self::waiting_cost( $order );
				$waiting_supported = true;
			} catch ( \Throwable $e ) {
				$waiting = null;
			}
		}

		$tpl = FISHOTEL_THEME_DIR . '/inc/order-fulfillment/templates/shipments-metabox.php';
		if ( file_exists( $tpl ) ) {
			include $tpl;
		}
	}

	/**
	 * The orders whose shipments this view lists: the order itself, or a
	 * fulfillment's source orders (same set as resolve_shipments()).
	 *
	 * @return int[]
	 */
	public static function view_order_ids( WC_Order $order, $is_fulfillment ) {
		if ( $is_fulfillment ) {
			$source_ids = function_exists( 'fishotel_fulfillment_get_sources' )
				? fishotel_fulfillment_get_sources( $order )
				: [];
			return array_values( array_filter( array_map( 'intval', (array) $source_ids ) ) );
		}
		return [ (int) $order->get_id() ];
	}

	/**
	 * What the packing blocks and "How it went out" show for this view.
	 *
	 * The usual packing comes from ShipTracker — its defaults for a number
	 * of fish and a weather action — and is asked for once per combination:
	 * the Add Shipment form (the items not shipped yet, the order's weather
	 * action), each box already on the order (its own fish, its order's
	 * weather action) and a local pickup (every item, no pack).
	 *
	 * @return array {
	 *     @type array[]  $supplies  FisHotel_Shipment_Cost::supplies().
	 *     @type array    $defaults  Key => FisHotel_Shipment_Cost::default_materials().
	 *     @type string[] $item_fish Order item id => the fish that line puts in a box ("2") — its
	 *                               fish bags, when the Misc plugin's Packing section counts them.
	 *     @type array    $add       { key, action, label, record } for the Add Shipment form.
	 *     @type array    $cards     Shipment id => the same, for the first card of each box.
	 *     @type array    $pickup    The same, for a local pickup ([] when the order has shipments).
	 *     @type array    $ship_mode FisHotel_Shipment_Cost::ship_mode() of the order on screen.
	 *     @type array    $with      describe_host() of the order it went with, else [].
	 *     @type int[]    $riders    Orders that went in a box of this view.
	 * }
	 *
	 * @param WC_Order $order           The order on screen.
	 * @param bool     $is_fulfillment  It is a fulfillment order.
	 * @param array    $items_by_source resolve_displayable_items().
	 * @param array    $shipments       resolve_shipments().
	 * @param array    $cost_cards      FisHotel_Shipment_Cost::plan_cards().
	 * @param int[]    $covered_ids     get_covered_item_ids().
	 * @param array    $order_boxes     FisHotel_Shipment_Cost::order_boxes() for the view.
	 */
	public static function packing_view( WC_Order $order, $is_fulfillment, array $items_by_source, array $shipments, array $cost_cards, array $covered_ids, array $order_boxes ) {
		$view = [
			'supplies'  => FisHotel_Shipment_Cost::supplies(),
			'defaults'  => [],
			'item_fish' => [],
			'add'       => [],
			'cards'     => [],
			'pickup'    => [],
			'ship_mode' => FisHotel_Shipment_Cost::ship_mode( $order ),
			'with'      => [],
			'riders'    => [],
		];

		// The fish each order line puts in a box, and how many are still to be boxed.
		$open_fish = 0.0;
		$all_fish  = 0.0;
		foreach ( $items_by_source as $group ) {
			$source = isset( $group['order'] ) && $group['order'] instanceof WC_Order ? $group['order'] : null;
			if ( ! $source ) {
				continue;
			}
			foreach ( $group['items'] as $item_id => $item ) {
				if ( ! $item instanceof WC_Order_Item_Product ) {
					continue;
				}
				$item_id   = (int) $item_id;
				$original  = (int) $item->get_quantity();
				$available = max( 0, $original - abs( (int) $source->get_qty_refunded_for_item( $item_id ) ) );
				$fish      = FisHotel_Shipment_Cost::item_fish(
					FisHotel_Shipment_Cost::fish_count( $source, [ $item_id ] ),
					$original,
					$available
				);
				// A gift card or another item that is not shipped (v1.36.0) needs no bag.
				if ( function_exists( 'fishotel_line_ships_in_box' ) && ! fishotel_line_ships_in_box( $item ) ) {
					$fish = 0.0;
				}

				$view['item_fish'][ $item_id ] = FisHotel_Shipment_Cost::fish_text( $fish );
				$all_fish                     += $fish;
				if ( ! in_array( $item_id, $covered_ids, true ) ) {
					$open_fish += $fish;
				}
			}
		}

		$view['add'] = self::packing_context( $view['defaults'], $open_fish, FisHotel_Shipment_Cost::pack_action( $order ) );

		foreach ( $shipments as $shipment ) {
			$shipment_id = is_object( $shipment ) && isset( $shipment->id ) ? (int) $shipment->id : 0;
			if ( ! $shipment_id || empty( $cost_cards[ $shipment_id ]['primary'] ) ) {
				continue;
			}
			$card      = $cost_cards[ $shipment_id ];
			$source_id = isset( $shipment->order_id ) ? (int) $shipment->order_id : 0;
			$order_ids = ! empty( $card['order_ids'] ) ? $card['order_ids'] : [ $source_id ];
			$tracking  = isset( $shipment->tracking_number ) ? (string) $shipment->tracking_number : '';

			$context           = self::packing_context(
				$view['defaults'],
				FisHotel_Shipment_Cost::box_fish_count( $tracking, $order_ids ),
				FisHotel_Shipment_Cost::pack_action( $source_id ? wc_get_order( $source_id ) : null )
			);
			$context['record'] = FisHotel_Shipment_Cost::clean_materials( isset( $card['box']['materials'] ) ? $card['box']['materials'] : null );

			$view['cards'][ $shipment_id ] = $context;
		}

		// A pickup is handed over: bags, no heat or ice pack.
		if ( empty( $shipments ) ) {
			$view['pickup']           = self::packing_context( $view['defaults'], $all_fish, '' );
			$view['pickup']['record'] = $view['ship_mode']['materials'];
		}

		if ( 'with_order' === $view['ship_mode']['mode'] ) {
			$view['with'] = self::describe_host( $view['ship_mode']['with_order_id'], $order->get_id() );
		}

		// Orders that went in a box of this view: marked against the order
		// on screen, an order sharing one of its boxes, one of its source
		// orders, or the fulfillment any of those is in.
		$host_ids       = FisHotel_Shipment_Cost::view_host_ids( self::view_order_ids( $order, $is_fulfillment ), $order_boxes );
		$host_ids[]     = (int) $order->get_id();
		$view['riders'] = FisHotel_Shipment_Cost::rider_ids( array_values( array_unique( $host_ids ) ) );

		return $view;
	}

	/**
	 * One packing block's settings: which of ShipTracker's defaults it is
	 * filled from (asked for once per fish count + weather action, kept in
	 * $defaults under `key`) and the weather action behind them.
	 *
	 * @return array { key, action, label, record (null — set by the caller when one exists) }
	 */
	private static function packing_context( array &$defaults, $fish, $action ) {
		$action = (string) $action;
		$key    = FisHotel_Shipment_Cost::fish_text( $fish ) . '|' . $action;
		if ( ! isset( $defaults[ $key ] ) ) {
			$defaults[ $key ] = FisHotel_Shipment_Cost::default_materials( $fish, $action );
		}
		return [
			'key'    => $key,
			'action' => $action,
			'label'  => FisHotel_Shipment_Cost::weather_label( $action ),
			'record' => null,
		];
	}

	/**
	 * The order another order went with (or is about to): who it is for,
	 * the boxes found on it, and why it cannot be picked when it cannot.
	 *
	 * @param int $host_id The order whose box it went in.
	 * @param int $own_id  The order being marked.
	 * @return array { order_id, number, customer, url, boxes: [ { tracking_number, size, status } ],
	 *               problem ('' when it can be picked), summary }
	 */
	public static function describe_host( $host_id, $own_id ) {
		$host_id = (int) $host_id;
		$host    = $host_id > 0 ? wc_get_order( $host_id ) : null;
		$exists  = $host instanceof WC_Order;
		$state   = FisHotel_Shipment_Cost::ship_mode( $exists ? $host : null );

		$out = [
			'order_id' => $host_id,
			'number'   => (string) $host_id,
			'customer' => '',
			'url'      => '',
			'boxes'    => [],
			'problem'  => FisHotel_Shipment_Cost::host_problem( [
				'own_id'            => (int) $own_id,
				'host_id'           => $host_id,
				'exists'            => $exists,
				'mode'              => $state['mode'],
				'with_order_number' => $state['with_order_number'],
			] ),
			'summary'  => '',
		];
		if ( ! $exists ) {
			return $out;
		}

		$out['number'] = (string) $host->get_order_number();
		$out['url']    = (string) $host->get_edit_order_url();
		foreach ( [ 'get_formatted_billing_full_name', 'get_formatted_shipping_full_name' ] as $getter ) {
			if ( '' === $out['customer'] && method_exists( $host, $getter ) ) {
				$out['customer'] = trim( (string) $host->$getter() );
			}
		}

		$standard = FisHotel_Shipment_Cost::standard_boxes();
		foreach ( FisHotel_Shipment_Cost::order_boxes( FisHotel_Shipment_Cost::host_order_ids( $host ) ) as $box ) {
			$status = isset( $box['status'] ) ? (string) $box['status'] : '';
			if ( '' !== $status && class_exists( 'FST_Carrier' ) && method_exists( 'FST_Carrier', 'get_status_label' ) ) {
				$status = (string) FST_Carrier::get_status_label( $status );
			}
			$out['boxes'][] = [
				'tracking_number' => isset( $box['tracking_number'] ) ? (string) $box['tracking_number'] : '',
				'size'            => FisHotel_Shipment_Cost::size_label( isset( $box['box_dims'] ) ? $box['box_dims'] : '', $standard ),
				'status'          => $status,
			];
		}

		$out['summary'] = FisHotel_Shipment_Cost::host_summary( $out );
		return $out;
	}

	/**
	 * AJAX: look up the order typed into "Went in another order's box" —
	 * read-only, so the customer and the box can be checked before saving.
	 *
	 * POST: nonce (fst_nonce), order_id (the order being marked), with_order
	 * (what was typed). Success data: describe_host(); an order that cannot
	 * be picked is an error with the reason as its message.
	 */
	public static function ajax_ship_with_lookup() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Permission denied', 'fishotel' ), 403 );
		}
		if ( ! FisHotel_Shipment_Cost::packing_supported() ) {
			wp_send_json_error( __( 'ShipTracker cannot record this yet — update it first.', 'fishotel' ) );
		}

		$own_id = isset( $_POST['order_id'] ) && is_scalar( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		$typed  = isset( $_POST['with_order'] ) && is_scalar( $_POST['with_order'] ) ? sanitize_text_field( wp_unslash( $_POST['with_order'] ) ) : '';

		$found = self::describe_host( FisHotel_Shipment_Cost::order_ref_id( $typed ), $own_id );
		if ( '' !== $found['problem'] ) {
			wp_send_json_error( $found['problem'] );
		}
		wp_send_json_success( $found );
	}

	/**
	 * AJAX: is this tracking number already a box, with its packing
	 * recorded? Read-only. The Add Shipment form asks before it sends
	 * packing: ShipTracker takes `materials` as sent, so a second order put
	 * in the same box would otherwise replace what the box has on record.
	 *
	 * POST: nonce (fst_nonce), tracking_number. Success data:
	 * FisHotel_Shipment_Cost::existing_box().
	 */
	public static function ajax_box_lookup() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Permission denied', 'fishotel' ), 403 );
		}

		$tracking = isset( $_POST['tracking_number'] ) && is_scalar( $_POST['tracking_number'] ) ? sanitize_text_field( wp_unslash( $_POST['tracking_number'] ) ) : '';
		wp_send_json_success( FisHotel_Shipment_Cost::existing_box( $tracking ) );
	}

	/**
	 * Packing's box for an order as the Shipments box shows it right now —
	 * what ajax_packing_box() answers. The Packing box of the FisHotel Misc
	 * plugin sits on the same screen and is changed without a reload; this
	 * is asked again each time it was, so the Add Shipment form never keeps
	 * the box from before.
	 *
	 * @param WC_Order $order The order on screen.
	 * @return array {
	 *     @type string $add      The "From Packing" piece of the Add Shipment form's box size
	 *                            field (render_box_from(), on that box); '' when there is none.
	 *     @type array  $cards    Edit form id ("fhsm-edit-12") => the same piece, as an offer,
	 *                            for each box recorded without a size.
	 *     @type string $bag_note What the fish bag line says; '' when Packing has no plan.
	 * }
	 */
	public static function packing_box_data( WC_Order $order ) {
		$out = [
			'add'      => '',
			'cards'    => [],
			'bag_note' => '',
		];
		if ( ! FisHotel_Shipment_Cost::supported() ) {
			return $out;
		}

		try {
			$is_fulfillment = function_exists( 'fishotel_is_fulfillment' ) && fishotel_is_fulfillment( $order );
			$shipments      = self::resolve_shipments( $order, $is_fulfillment );
			$order_boxes    = FisHotel_Shipment_Cost::order_boxes( self::view_order_ids( $order, $is_fulfillment ) );
			$from_packing   = FisHotel_Packing_Prefill::for_order( $order, FisHotel_Shipment_Cost::standard_boxes(), $order_boxes, $shipments );
			if ( ! is_array( $from_packing ) ) {
				return $out;
			}
			$out['bag_note'] = isset( $from_packing['bag_note'] ) ? (string) $from_packing['bag_note'] : '';
			if ( 'plan' !== $from_packing['state'] ) {
				return $out;
			}

			if ( is_array( $from_packing['add'] ) ) {
				ob_start();
				self::render_box_from( $from_packing['add'] );
				$out['add'] = trim( (string) ob_get_clean() );
			}

			foreach ( FisHotel_Shipment_Cost::plan_cards( $shipments, $order_boxes ) as $shipment_id => $card ) {
				$box = isset( $card['box'] ) && is_array( $card['box'] ) ? $card['box'] : [];
				$key = isset( $box['tracking_number'] ) ? FisHotel_Shipment_Cost::box_key( $box['tracking_number'] ) : '';
				if ( empty( $card['primary'] ) || '' === $key || ! isset( $from_packing['cards'][ $key ] ) || ( isset( $box['box_dims'] ) && '' !== trim( (string) $box['box_dims'] ) ) ) {
					continue;
				}
				$entry       = $from_packing['cards'][ $key ];
				$entry['on'] = false;
				ob_start();
				self::render_box_from( $entry );
				$out['cards'][ 'fhsm-edit-' . (int) $shipment_id ] = trim( (string) ob_get_clean() );
			}
		} catch ( \Throwable $e ) {
			return [
				'add'      => '',
				'cards'    => [],
				'bag_note' => '',
			];
		}
		return $out;
	}

	/**
	 * AJAX: Packing's box for the order on screen, as it stands now.
	 * Read-only. Asked by admin-shipments.js when the Packing box of the
	 * FisHotel Misc plugin says it was drawn again (the document event
	 * "fishotel-packing-changed").
	 *
	 * POST: nonce (fst_nonce), order_id. Success data: packing_box_data().
	 */
	public static function ajax_packing_box() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Permission denied', 'fishotel' ), 403 );
		}

		$order_id = isset( $_POST['order_id'] ) && is_scalar( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		$order    = $order_id > 0 ? wc_get_order( $order_id ) : null;
		if ( ! $order instanceof WC_Order ) {
			wp_send_json_error( __( 'Could not load order.', 'fishotel' ) );
		}
		wp_send_json_success( self::packing_box_data( $order ) );
	}

	/** A decimal amount as WooCommerce price markup, ready to echo. */
	private static function money( $amount ) {
		if ( function_exists( 'wc_price' ) ) {
			return wp_kses_post( wc_price( $amount ) );
		}
		return esc_html( number_format( (float) $amount, 2, '.', ',' ) );
	}

	/** "#101, #102" for a list of order ids. */
	private static function order_refs( array $order_ids ) {
		$refs = [];
		foreach ( $order_ids as $oid ) {
			$refs[] = '#' . (int) $oid;
		}
		return implode( ', ', $refs );
	}

	/**
	 * Print the four optional label cost inputs: cost, box size (a dropdown
	 * of ShipTracker's standard boxes plus "Custom…", which reveals a free
	 * LxWxH input), weight and where the label was bought (a dropdown of
	 * ShipTracker's label sources, left out when that list is empty).
	 *
	 * The same markup serves the Add Shipment form (ids fhsm-new-cost,
	 * fhsm-new-box, fhsm-new-dims, fhsm-new-weight, fhsm-new-source) and each
	 * existing shipment's inline edit form; admin-shipments.js reads the
	 * inputs by class from the enclosing .fhsm-cost-fields. Like the rest of
	 * the box they deliberately carry no name attributes, so they are never
	 * posted with the order form itself. autocomplete="off" keeps a browser
	 * from putting the previous box's values back after the reload that
	 * follows a save. Each standard box option also carries its name
	 * (data-name): two boxes may share a size, and the packing block is
	 * filled from the one that was picked.
	 *
	 * With Packing's box ($from_packing, v1.27.0): a form that starts on it
	 * (`on` — the Add Shipment form) has that box selected, by its name, or
	 * "Custom…" with its size typed in; a form it is only offered to (a box
	 * recorded without a size) keeps its own values and gets the link.
	 *
	 * @param string     $prefix       Id prefix: "fhsm-new" or "fhsm-edit-{shipment id}".
	 * @param array      $values       Recorded label_cost / box_dims / box_weight / label_source.
	 * @param array      $boxes        FisHotel_Shipment_Cost::standard_boxes().
	 * @param array      $sources      FisHotel_Shipment_Cost::label_sources().
	 * @param array|null $from_packing FisHotel_Packing_Prefill::entry(); null = no Packing box.
	 */
	public static function render_cost_fields( $prefix, array $values, array $boxes, array $sources, $from_packing = null ) {
		$is_add = 'fhsm-new' === $prefix;
		$cost   = isset( $values['label_cost'] ) ? (string) $values['label_cost'] : '';
		$dims   = isset( $values['box_dims'] ) ? (string) $values['box_dims'] : '';
		$weight = isset( $values['box_weight'] ) ? FisHotel_Shipment_Cost::trim_decimal( $values['box_weight'] ) : '';
		$source = isset( $values['label_source'] ) ? (string) $values['label_source'] : '';

		// Packing's box is what the form starts on: a standard box by its
		// name (two may share a size), else the size typed under "Custom…".
		$from_packing = is_array( $from_packing ) && isset( $from_packing['value'], $from_packing['name'], $from_packing['dims'] ) ? $from_packing : null;
		$starts_on    = $from_packing && ! empty( $from_packing['on'] ) ? $from_packing : null;
		if ( $starts_on ) {
			$dims = FisHotel_Shipment_Cost::CUSTOM_BOX === $starts_on['value'] ? (string) $starts_on['dims'] : (string) $starts_on['value'];
		}

		// No standard boxes saved yet: the size is typed, so the dropdown
		// stays out of sight on "Custom…".
		$choice     = empty( $boxes ) ? FisHotel_Shipment_Cost::CUSTOM_BOX : FisHotel_Shipment_Cost::box_choice( $dims, $boxes );
		$is_custom  = FisHotel_Shipment_Cost::CUSTOM_BOX === $choice;
		$has_source = ! empty( $sources ) || '' !== $source;
		$currency   = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$';
		?>
		<div class="fhsm-cost-fields">
			<p class="fhsm-cost-field" data-field="cost">
				<label for="<?php echo esc_attr( $prefix . '-cost' ); ?>">
					<?php
					printf(
						/* translators: %s currency symbol */
						esc_html__( 'Label cost (%s):', 'fishotel' ),
						esc_html( $currency )
					);
					?>
				</label>
				<input type="text" id="<?php echo esc_attr( $prefix . '-cost' ); ?>" class="fhsm-cost-amount" inputmode="decimal" autocomplete="off" placeholder="0.00" value="<?php echo esc_attr( $cost ); ?>">
				<span class="fhsm-field-error" aria-live="polite"></span>
			</p>
			<p class="fhsm-cost-field" data-field="box">
				<label for="<?php echo esc_attr( $prefix . ( empty( $boxes ) ? '-dims' : '-box' ) ); ?>"><?php esc_html_e( 'Box size:', 'fishotel' ); ?></label>
				<select id="<?php echo esc_attr( $prefix . '-box' ); ?>" class="fhsm-cost-box" autocomplete="off"<?php echo empty( $boxes ) ? ' style="display:none;"' : ''; ?>>
					<option value=""><?php esc_html_e( '— Not recorded —', 'fishotel' ); ?></option>
					<?php
					// Two standard boxes of the same size: only the first is
					// preselected — or, for Packing's box, the one of that name.
					$preselected = false;
					foreach ( $boxes as $standard_box ) :
						$is_current  = ! $preselected && $standard_box['dims'] === $choice
							&& ( ! $starts_on || '' === $starts_on['name'] || $standard_box['name'] === $starts_on['name'] );
						$preselected = $preselected || $is_current;
						?>
						<option value="<?php echo esc_attr( $standard_box['dims'] ); ?>" data-name="<?php echo esc_attr( $standard_box['name'] ); ?>" <?php selected( $is_current ); ?>>
							<?php echo esc_html( $standard_box['name'] . ' (' . $standard_box['dims'] . ')' ); ?>
						</option>
					<?php endforeach; ?>
					<option value="<?php echo esc_attr( FisHotel_Shipment_Cost::CUSTOM_BOX ); ?>" <?php selected( $is_custom ); ?>><?php esc_html_e( 'Custom…', 'fishotel' ); ?></option>
				</select>
				<input type="text" id="<?php echo esc_attr( $prefix . '-dims' ); ?>" class="fhsm-cost-dims" autocomplete="off"
					placeholder="<?php esc_attr_e( 'L x W x H in inches, e.g. 10x10x10', 'fishotel' ); ?>"
					aria-label="<?php esc_attr_e( 'Custom box size: length x width x height in inches', 'fishotel' ); ?>"
					value="<?php echo esc_attr( $is_custom ? $dims : '' ); ?>"<?php echo $is_custom ? '' : ' style="display:none;"'; ?>>
				<span class="fhsm-field-error" aria-live="polite"></span>
			<?php
			// Kept inside one tag so that, without a Packing box, not a
			// character of the field differs from what it always was.
			if ( $from_packing ) {
				self::render_box_from( $from_packing );
			}
			?></p>
			<p class="fhsm-cost-field" data-field="weight">
				<label for="<?php echo esc_attr( $prefix . '-weight' ); ?>"><?php esc_html_e( 'Weight (lb):', 'fishotel' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $prefix . '-weight' ); ?>" class="fhsm-cost-weight" inputmode="decimal" autocomplete="off" value="<?php echo esc_attr( $weight ); ?>">
				<span class="fhsm-field-error" aria-live="polite"></span>
			</p>
			<?php if ( $has_source ) : ?>
				<p class="fhsm-cost-field" data-field="source">
					<label for="<?php echo esc_attr( $prefix . '-source' ); ?>"><?php esc_html_e( 'Bought through:', 'fishotel' ); ?></label>
					<select id="<?php echo esc_attr( $prefix . '-source' ); ?>" class="fhsm-cost-source" autocomplete="off">
						<option value=""><?php esc_html_e( '— Not recorded —', 'fishotel' ); ?></option>
						<?php foreach ( $sources as $saved_source ) : ?>
							<option value="<?php echo esc_attr( $saved_source ); ?>" <?php selected( $saved_source, $source ); ?>><?php echo esc_html( $saved_source ); ?></option>
						<?php endforeach; ?>
						<?php if ( '' !== $source && ! in_array( $source, $sources, true ) ) : ?>
							<?php // Recorded earlier as free text that is not on the list — keep it selectable. ?>
							<option value="<?php echo esc_attr( $source ); ?>" selected><?php echo esc_html( $source ); ?></option>
						<?php endif; ?>
					</select>
					<?php if ( $is_add ) : ?>
						<span class="fhsm-source-hint" hidden><?php esc_html_e( 'Same as last time — change it if this label came from somewhere else.', 'fishotel' ); ?></span>
					<?php endif; ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Print "Packed with combined box #5900" on a source order that the
	 * Packing section packed with a combined (fulfillment) order: its box
	 * is planned there, so nothing is filled in here.
	 *
	 * @param array $with FisHotel_Packing_Prefill::for_order() of a folded order: number, url.
	 */
	public static function render_packed_with( array $with ) {
		$number = '#' . esc_html( isset( $with['number'] ) ? (string) $with['number'] : '' );
		if ( isset( $with['url'] ) && '' !== (string) $with['url'] ) {
			$number = '<a href="' . esc_url( $with['url'] ) . '">' . $number . '</a>';
		}
		echo '<p class="description fhsm-packed-with">';
		printf(
			/* translators: %s linked order number of the combined box */
			esc_html__( 'Packed with combined box %s.', 'fishotel' ),
			$number // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
		);
		echo '</p>';
	}

	/**
	 * Print what a box size field says about Packing's box: "From Packing
	 * (suggested) · Box 2 of 3" with a "clear" while the form is on that
	 * box, and a "Use Packing's box: Medium (16x12x10)" link while it is
	 * not. admin-shipments.js shows the one or the other; picking a box by
	 * hand takes the form off Packing's. data-items lists the order lines
	 * Packing put in the box ("<order id>-<item id>"), so the form can tell
	 * a shipment of other lines — dry goods sent ahead — from this box.
	 *
	 * @param array $from_packing FisHotel_Packing_Prefill::entry().
	 */
	public static function render_box_from( array $from_packing ) {
		$on = ! empty( $from_packing['on'] );
		?>
		<span class="fhsm-box-packing" data-on="<?php echo $on ? '1' : '0'; ?>"
			data-value="<?php echo esc_attr( $from_packing['value'] ); ?>"
			data-name="<?php echo esc_attr( $from_packing['name'] ); ?>"
			data-dims="<?php echo esc_attr( $from_packing['dims'] ); ?>"
			data-layers="<?php echo esc_attr( isset( $from_packing['layers'] ) ? $from_packing['layers'] : '' ); ?>"
			data-items="<?php echo esc_attr( isset( $from_packing['items'] ) && is_array( $from_packing['items'] ) ? implode( ' ', $from_packing['items'] ) : '' ); ?>">
			<span class="fhsm-box-from"<?php echo $on ? '' : ' hidden'; ?>>
				<span class="fhsm-box-from-text"><?php echo esc_html( isset( $from_packing['label'] ) ? $from_packing['label'] : '' ); ?></span>
				<button type="button" class="button-link fhsm-box-clear"><?php esc_html_e( 'clear', 'fishotel' ); ?></button>
			</span>
			<span class="fhsm-box-why" hidden><?php esc_html_e( 'None of the items ticked is in Packing\'s box, so no box is filled in.', 'fishotel' ); ?></span>
			<button type="button" class="button-link fhsm-box-use"<?php echo $on ? ' hidden' : ''; ?>><?php echo esc_html( isset( $from_packing['use'] ) ? $from_packing['use'] : '' ); ?></button>
		</span>
		<?php
	}

	/**
	 * Print the cost block of one shipment card: "Label cost $53.73 ·
	 * 10x10x10 · Partner A" (or "No cost recorded" with an Add link) and the
	 * inline form that saves through ShipTracker's fst_set_label_cost.
	 *
	 * With packing (ShipTracker v1.9.18+) the line is the full cost — "Label
	 * $53.73 + materials $6.10 = $59.83" — followed by what went into the
	 * box, and the inline form also holds the packing block.
	 *
	 * A box shared by several orders says so, and when the view lists more
	 * than one card for it (a fulfillment) only the first shows the cost.
	 *
	 * @param int        $shipment_id
	 * @param array      $card    FisHotel_Shipment_Cost::plan_cards() entry.
	 * @param array      $boxes   FisHotel_Shipment_Cost::standard_boxes().
	 * @param array      $sources FisHotel_Shipment_Cost::label_sources().
	 * @param array|null $packing This card's packing_view() entry; null = no packing support.
	 * @param array|null $from_packing The Packing box offered to this card
	 *                                 (FisHotel_Packing_Prefill::entry()). Only a box recorded
	 *                                 without a size gets the offer: a record is never replaced.
	 * @param array|null $waiting      The cost waiting on the order (waiting_cost(), v1.36.2):
	 *                                 a box with no label cost offers to take it; the button
	 *                                 names the order it waits on (data-waiting-order-id).
	 *                                 null where the cost cannot go on a box.
	 */
	public static function render_shipment_cost( $shipment_id, array $card, array $boxes, array $sources, $packing = null, $from_packing = null, $waiting = null ) {
		$shipment_id = (int) $shipment_id;
		if ( empty( $card['primary'] ) ) {
			echo '<p class="fhsm-cost fhsm-cost-same-box">' . esc_html__( 'Same box as the shipment above — its label cost is shown once.', 'fishotel' ) . '</p>';
			return;
		}

		$box     = isset( $card['box'] ) && is_array( $card['box'] ) ? $card['box'] : [];
		$about   = FisHotel_Shipment_Cost::describe_box( $box, $boxes );
		$form_id = 'fhsm-edit-' . $shipment_id;
		$orders  = isset( $card['order_ids'] ) && is_array( $card['order_ids'] ) ? $card['order_ids'] : [];
		$record  = is_array( $packing ) && isset( $packing['record'] ) && is_array( $packing['record'] ) ? $packing['record'] : null;
		$full    = FisHotel_Shipment_Cost::full_cost( $box );
		if ( ! is_array( $from_packing ) || ( isset( $box['box_dims'] ) && '' !== trim( (string) $box['box_dims'] ) ) ) {
			$from_packing = null;
		} else {
			$from_packing['on'] = false;
		}
		?>
		<div class="fhsm-cost">
			<p class="fhsm-cost-line">
				<?php if ( null !== $about['cost'] && null !== $record ) : ?>
					<span class="fhsm-cost-label"><?php esc_html_e( 'Label', 'fishotel' ); ?></span>
					<strong class="fhsm-cost-value"><?php echo self::money( $about['cost'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money(). ?></strong>
					<span class="fhsm-cost-label"><?php esc_html_e( '+ materials', 'fishotel' ); ?></span>
					<strong class="fhsm-cost-materials"><?php echo self::money( $record['total'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money(). ?></strong>
					<span class="fhsm-cost-label">=</span>
					<strong class="fhsm-cost-full"><?php echo self::money( $full['total'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money(). ?></strong>
				<?php elseif ( null !== $about['cost'] ) : ?>
					<span class="fhsm-cost-label"><?php esc_html_e( 'Label cost', 'fishotel' ); ?></span>
					<strong class="fhsm-cost-value"><?php echo self::money( $about['cost'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money(). ?></strong>
				<?php elseif ( null !== $record ) : ?>
					<span class="fhsm-cost-none"><?php esc_html_e( 'No label cost recorded', 'fishotel' ); ?></span>
					<span class="fhsm-cost-detail"><span class="fhsm-cost-sep" aria-hidden="true">&middot;</span> <?php esc_html_e( 'materials', 'fishotel' ); ?></span>
					<strong class="fhsm-cost-materials"><?php echo self::money( $record['total'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money(). ?></strong>
				<?php else : ?>
					<span class="fhsm-cost-none"><?php esc_html_e( 'No cost recorded', 'fishotel' ); ?></span>
				<?php endif; ?>
				<?php foreach ( $about['details'] as $detail ) : ?>
					<span class="fhsm-cost-detail"><span class="fhsm-cost-sep" aria-hidden="true">&middot;</span> <?php echo esc_html( $detail ); ?></span>
				<?php endforeach; ?>
				<button type="button" class="button-link fhsm-cost-edit" aria-expanded="false" aria-controls="<?php echo esc_attr( $form_id ); ?>">
					<?php echo null !== $about['cost'] || null !== $record ? esc_html__( 'Edit', 'fishotel' ) : esc_html__( 'Add', 'fishotel' ); ?>
				</button>
			</p>
<?php if ( null === $about['cost'] && is_array( $waiting ) ) : // v1.36.2: only while a cost waits — else the card of v1.36.1. ?>
			<p class="fhsm-cost-waiting">
				<button type="button" class="button fhsm-use-waiting-cost" data-shipment-id="<?php echo esc_attr( $shipment_id ); ?>"<?php echo ! empty( $waiting['order_id'] ) ? ' data-waiting-order-id="' . esc_attr( (string) (int) $waiting['order_id'] ) . '"' : ''; ?>>
					<?php
					printf(
						/* translators: %s amount, e.g. $12.50 */
						esc_html__( 'Use the waiting cost (%s)', 'fishotel' ),
						esc_html( self::waiting_money( $waiting['label_cost'] ) )
					);
					?>
				</button>
				<span class="fhsm-message fhsm-cost-waiting-message" aria-live="polite"></span>
			</p>
<?php endif; ?>
			<?php if ( is_array( $packing ) ) : ?>
				<p class="fhsm-materials-line<?php echo null === $record ? ' fhsm-materials-none' : ''; ?>">
					<?php self::render_materials_text( $record ); ?>
				</p>
			<?php endif; ?>
			<?php if ( count( $orders ) > 1 ) : ?>
				<p class="fhsm-cost-shared">
					<?php
					printf(
						/* translators: 1: number of orders, 2: list of order ids like "#101, #102" */
						esc_html__( 'One box for %1$d orders (%2$s) — this is the cost of the whole box.', 'fishotel' ),
						count( $orders ),
						esc_html( self::order_refs( $orders ) )
					);
					?>
				</p>
			<?php endif; ?>
			<div class="fhsm-cost-form" id="<?php echo esc_attr( $form_id ); ?>" hidden>
				<?php self::render_cost_fields( $form_id, $box, $boxes, $sources, $from_packing ); ?>
				<?php if ( is_array( $packing ) ) : ?>
					<?php self::render_packing_block( $form_id, 'edit', $packing ); ?>
				<?php endif; ?>
				<p class="fhsm-cost-form-actions">
					<button type="button" class="button button-primary fhsm-cost-save" data-shipment-id="<?php echo esc_attr( $shipment_id ); ?>">
						<?php echo is_array( $packing ) ? esc_html__( 'Save box cost', 'fishotel' ) : esc_html__( 'Save label cost', 'fishotel' ); ?>
					</button>
					<button type="button" class="button-link fhsm-cost-cancel"><?php esc_html_e( 'Cancel', 'fishotel' ); ?></button>
					<span class="fhsm-message fhsm-cost-message" aria-live="polite"></span>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Print what went into a box (or what a local pickup used) in words:
	 * "Packing: 1 × Small box · 6 × Fish bag · foam $1.80 · paper $0.40".
	 *
	 * @param array|null $record FisHotel_Shipment_Cost::clean_materials() record.
	 */
	public static function render_materials_text( $record ) {
		if ( ! is_array( $record ) ) {
			esc_html_e( 'No packing recorded.', 'fishotel' );
			return;
		}

		$parts = FisHotel_Shipment_Cost::materials_parts( $record );
		$words = array_map( 'esc_html', $parts['lines'] );
		if ( null !== $parts['foam'] ) {
			$words[] = esc_html__( 'foam', 'fishotel' ) . ' ' . self::money( $parts['foam'] );
		}
		if ( null !== $parts['paper'] ) {
			$words[] = esc_html__( 'paper', 'fishotel' ) . ' ' . self::money( $parts['paper'] );
		}

		echo '<span class="fhsm-cost-label">' . esc_html__( 'Packing:', 'fishotel' ) . '</span> ';
		if ( empty( $words ) ) {
			esc_html_e( 'nothing used.', 'fishotel' );
			return;
		}
		echo implode( ' <span class="fhsm-cost-sep" aria-hidden="true">&middot;</span> ', $words ); // phpcs:ignore WordPress.Security.EscapeOutput -- every part is escaped above.
	}

	/**
	 * Print a packing block: one line per supply with a quantity, the foam
	 * and the paper cost, and a running total. admin-shipments.js builds the
	 * lines — from the record when there is one, else from ShipTracker's
	 * usual packing for the box picked in the same form — and sends them as
	 * `materials`. A line added through "Add supply…" also gets an input for
	 * what one cost. Like the rest of the box, no input here has a name.
	 *
	 * @param string $prefix  Id prefix: "fhsm-new", "fhsm-edit-{shipment id}" or "fhsm-pickup".
	 * @param string $kind    add (hidden until a box is picked), edit (closed until asked
	 *                        for when nothing is recorded) or pickup (no box).
	 * @param array  $context packing_view() entry: key, action, label, record.
	 */
	public static function render_packing_block( $prefix, $kind, array $context ) {
		$record   = isset( $context['record'] ) && is_array( $context['record'] ) ? $context['record'] : null;
		$closed   = 'edit' === $kind && null === $record;
		$currency = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$';
		?>
		<div class="fhsm-packing" data-kind="<?php echo esc_attr( $kind ); ?>" data-prefix="<?php echo esc_attr( $prefix ); ?>"
			data-defaults="<?php echo esc_attr( isset( $context['key'] ) ? $context['key'] : '' ); ?>"
			data-action="<?php echo esc_attr( isset( $context['action'] ) ? $context['action'] : '' ); ?>"
			data-action-label="<?php echo esc_attr( isset( $context['label'] ) ? $context['label'] : '' ); ?>"
			<?php if ( null !== $record ) : ?>
				data-record="<?php echo esc_attr( wp_json_encode( $record ) ); ?>"
			<?php endif; ?>
			<?php echo 'add' === $kind ? 'hidden' : ''; ?>>
			<p class="fhsm-packing-heading">
				<strong><?php esc_html_e( 'Packing', 'fishotel' ); ?></strong>
				<span class="description">
					<?php
					if ( 'pickup' === $kind ) {
						esc_html_e( '(what was used for the pickup — leave it at 0 when nothing was)', 'fishotel' );
					} else {
						esc_html_e( '(what went into the box besides the label)', 'fishotel' );
					}
					?>
				</span>
			</p>
			<?php if ( $closed ) : ?>
				<p class="fhsm-packing-closed">
					<?php esc_html_e( 'No packing recorded for this box.', 'fishotel' ); ?>
					<button type="button" class="button-link fhsm-packing-open"><?php esc_html_e( 'Add packing', 'fishotel' ); ?></button>
				</p>
			<?php endif; ?>
			<div class="fhsm-packing-body"<?php echo $closed ? ' hidden' : ''; ?>>
				<div class="fhsm-cost-field fhsm-packing-lines-field" data-field="packing">
					<table class="fhsm-packing-lines">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Supply', 'fishotel' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Quantity', 'fishotel' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Cost', 'fishotel' ); ?></th>
							</tr>
						</thead>
						<tbody></tbody>
					</table>
					<span class="fhsm-field-error" aria-live="polite"></span>
				</div>
				<p class="fhsm-packing-add" hidden>
					<label class="screen-reader-text" for="<?php echo esc_attr( $prefix . '-supply' ); ?>"><?php esc_html_e( 'Add a supply to the packing', 'fishotel' ); ?></label>
					<select id="<?php echo esc_attr( $prefix . '-supply' ); ?>" class="fhsm-packing-supply" autocomplete="off">
						<option value=""><?php esc_html_e( 'Add supply…', 'fishotel' ); ?></option>
					</select>
					<span class="description"><?php esc_html_e( 'An added line has its own cost each: enter what it cost for this box (0 when it was free).', 'fishotel' ); ?></span>
				</p>
				<div class="fhsm-packing-flat">
					<p class="fhsm-cost-field" data-field="foam">
						<label for="<?php echo esc_attr( $prefix . '-foam' ); ?>">
							<?php
							printf(
								/* translators: %s currency symbol */
								esc_html__( 'Foam cost (%s):', 'fishotel' ),
								esc_html( $currency )
							);
							?>
						</label>
						<input type="text" id="<?php echo esc_attr( $prefix . '-foam' ); ?>" class="fhsm-packing-foam" inputmode="decimal" autocomplete="off" placeholder="0.00">
						<span class="fhsm-field-error" aria-live="polite"></span>
					</p>
					<p class="fhsm-cost-field" data-field="paper">
						<label for="<?php echo esc_attr( $prefix . '-paper' ); ?>">
							<?php
							printf(
								/* translators: %s currency symbol */
								esc_html__( 'Paper cost (%s):', 'fishotel' ),
								esc_html( $currency )
							);
							?>
						</label>
						<input type="text" id="<?php echo esc_attr( $prefix . '-paper' ); ?>" class="fhsm-packing-paper" inputmode="decimal" autocomplete="off" placeholder="0.00">
						<span class="fhsm-field-error" aria-live="polite"></span>
					</p>
				</div>
				<p class="fhsm-packing-notes" aria-live="polite"></p>
				<p class="fhsm-packing-foot">
					<span class="fhsm-packing-total"><?php esc_html_e( 'Packing total:', 'fishotel' ); ?> <strong></strong></span>
					<button type="button" class="button-link fhsm-packing-usual">
						<?php echo 'pickup' === $kind ? esc_html__( 'Use the usual', 'fishotel' ) : esc_html__( 'Use the usual for this box', 'fishotel' ); ?>
					</button>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Print "How it went out" for an order with no shipment: with a label
	 * (the default — nothing is stored), as a local pickup (with an
	 * optional packing block) or in another order's box (an order number
	 * with a lookup). Saved through ShipTracker's fst_set_ship_mode; what
	 * is stored is shown plainly above the control.
	 *
	 * @param WC_Order $order
	 * @param array    $packing    packing_view() result.
	 * @param int|bool $letters    How many letters are listed under this block (v1.32.1):
	 *                             with no box yet the line above the choice says so,
	 *                             instead of "No shipments yet.".
	 */
	public static function render_ship_mode( WC_Order $order, array $packing, $letters = 0 ) {
		$state = $packing['ship_mode'];
		$mode  = $state['mode'];
		$with  = isset( $packing['with'] ) && is_array( $packing['with'] ) ? $packing['with'] : [];
		$when  = '' !== $state['date'] && strtotime( $state['date'] ) ? date_i18n( get_option( 'date_format' ), strtotime( $state['date'] ) ) : '';
		$paid  = FisHotel_Shipment_Cost::shipping_paid( $order );
		// A local pickup (v1.33.0, inc/order-fulfillment/pickup.php) with
		// nothing stored opens on "Local pickup" — shown, not stored — and
		// while it is paid-or-awaiting-payment it gets the pickup day and
		// "Collected — complete the order" instead of the plain Save.
		$pickup = 'with_order' !== $mode && class_exists( 'FisHotel_Theme_Pickup' ) ? FisHotel_Theme_Pickup::box_view( $order ) : null;
		$shown  = $pickup && 'label' === $mode ? 'local' : $mode;
		$collect = $pickup && $pickup['button'];
		?>
		<div class="fhsm-ship-mode" data-mode="<?php echo esc_attr( $mode ); ?>"<?php echo $pickup ? ' data-pickup="1"' : ''; ?>>
			<?php if ( 'local' === $mode ) : ?>
				<?php $pickup = FisHotel_Shipment_Cost::pickup_summary( $paid, $state['materials_total'] ); ?>
				<p class="fhsm-ship-mode-status">
					<strong><?php esc_html_e( 'Local pickup', 'fishotel' ); ?></strong>
					<?php esc_html_e( '— no label, so no label cost.', 'fishotel' ); ?>
					<?php if ( '' !== $when ) : ?>
						<span class="fhsm-ship-mode-when">
							<?php
							printf(
								/* translators: %s date */
								esc_html__( 'Marked %s.', 'fishotel' ),
								esc_html( $when )
							);
							?>
						</span>
					<?php endif; ?>
				</p>
				<p class="fhsm-materials-line<?php echo null === $state['materials'] ? ' fhsm-materials-none' : ''; ?>">
					<?php self::render_materials_text( $state['materials'] ); ?>
				</p>
				<p class="fhsm-cost-totals<?php echo $pickup['loss'] ? ' fhsm-cost-totals-loss' : ''; ?>">
					<span class="fhsm-cost-total">
						<?php esc_html_e( 'Shipping paid:', 'fishotel' ); ?>
						<strong><?php echo self::money( $pickup['paid'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money(). ?></strong>
					</span>
					<span class="fhsm-cost-total">
						<?php esc_html_e( 'Cost (packing only):', 'fishotel' ); ?>
						<strong><?php echo self::money( $pickup['cost'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money(). ?></strong>
					</span>
					<?php if ( null !== $pickup['difference'] ) : ?>
						<span class="fhsm-cost-total fhsm-cost-diff<?php echo $pickup['loss'] ? ' fhsm-cost-diff-loss' : ''; ?>">
							<?php esc_html_e( 'Difference:', 'fishotel' ); ?>
							<strong><?php echo ( (float) $pickup['difference'] > 0 ? '+' : '' ) . self::money( $pickup['difference'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money(). ?></strong>
						</span>
					<?php endif; ?>
				</p>
			<?php elseif ( 'with_order' === $mode ) : ?>
				<p class="fhsm-ship-mode-status">
					<strong>
						<?php
						printf(
							/* translators: %s order number */
							esc_html__( 'Went in the box of order #%s', 'fishotel' ),
							esc_html( $state['with_order_number'] )
						);
						?>
					</strong>
					<?php esc_html_e( '— no label of its own.', 'fishotel' ); ?>
					<?php if ( '' !== $when ) : ?>
						<span class="fhsm-ship-mode-when">
							<?php
							printf(
								/* translators: %s date */
								esc_html__( 'Marked %s.', 'fishotel' ),
								esc_html( $when )
							);
							?>
						</span>
					<?php endif; ?>
					<?php if ( ! empty( $with['url'] ) ) : ?>
						<a href="<?php echo esc_url( $with['url'] ); ?>"><?php esc_html_e( 'Open that order', 'fishotel' ); ?></a>
					<?php endif; ?>
				</p>
				<p class="fhsm-cost-totals">
					<span class="fhsm-cost-total">
						<?php esc_html_e( 'Shipping paid:', 'fishotel' ); ?>
						<strong><?php echo self::money( null === $paid ? 0 : $paid ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money(). ?></strong>
						<?php
						printf(
							/* translators: %s order number */
							esc_html__( '— counted towards what the box of order #%s cost.', 'fishotel' ),
							esc_html( $state['with_order_number'] )
						);
						?>
					</span>
				</p>
			<?php else : ?>
				<p class="fhsm-empty"><?php echo esc_html( self::empty_line( $letters ) ); ?></p>
			<?php endif; ?>

			<p class="fhsm-ship-mode-pick">
				<label for="fhsm-ship-mode"><strong><?php esc_html_e( 'How it went out:', 'fishotel' ); ?></strong></label>
				<select id="fhsm-ship-mode" class="fhsm-ship-mode-select" autocomplete="off">
					<option value="label" <?php selected( $shown, 'label' ); ?>><?php esc_html_e( 'Shipped with a label — add the shipment below', 'fishotel' ); ?></option>
					<option value="local" <?php selected( $shown, 'local' ); ?>><?php esc_html_e( 'Local pickup — no label', 'fishotel' ); ?></option>
					<option value="with_order" <?php selected( $shown, 'with_order' ); ?>><?php esc_html_e( 'Went in another order\'s box', 'fishotel' ); ?></option>
				</select>
			</p>
			<div class="fhsm-ship-mode-local"<?php echo 'local' === $shown ? '' : ' hidden'; ?>>
				<?php if ( ! empty( $packing['pickup'] ) ) : ?>
					<?php self::render_packing_block( 'fhsm-pickup', 'pickup', $packing['pickup'] ); ?>
				<?php endif; ?>
<?php if ( $collect ) : // Column one: on any other order the box is, to the character, the one of v1.32.1. ?>
				<p class="fhsm-pickup-day"><?php echo esc_html( $pickup['day_text'] ); ?></p>
				<p class="fhsm-pickup-collect">
					<button type="button" class="button button-primary fhsm-pickup-collected" data-nonce="<?php echo esc_attr( $pickup['nonce'] ); ?>"<?php echo $pickup['unpaid'] ? ' disabled' : ''; ?>><?php esc_html_e( 'Collected — complete the order', 'fishotel' ); ?></button>
					<?php if ( $pickup['unpaid'] ) : ?>
						<span class="fhsm-pickup-unpaid"><?php esc_html_e( 'Not paid yet', 'fishotel' ); ?></span>
					<?php endif; ?>
					<span class="fhsm-message fhsm-pickup-message" aria-live="polite"></span>
				</p>
<?php endif; ?>
			</div>
			<div class="fhsm-ship-mode-with"<?php echo 'with_order' === $mode ? '' : ' hidden'; ?>>
				<p class="fhsm-cost-field" data-field="with">
					<label for="fhsm-ship-with"><?php esc_html_e( 'Order number of the box it went in:', 'fishotel' ); ?></label>
					<input type="text" id="fhsm-ship-with" class="fhsm-ship-with-order" inputmode="numeric" autocomplete="off" value="<?php echo esc_attr( 'with_order' === $mode ? $state['with_order_id'] : '' ); ?>">
					<button type="button" class="button fhsm-ship-with-find"><?php esc_html_e( 'Find', 'fishotel' ); ?></button>
					<span class="fhsm-field-error" aria-live="polite"></span>
				</p>
				<p class="fhsm-ship-with-result" aria-live="polite"><?php echo esc_html( isset( $with['summary'] ) ? $with['summary'] : '' ); ?></p>
			</div>
			<p class="fhsm-ship-mode-actions"<?php echo ( 'label' === $mode && 'label' === $shown ) || ( $collect && 'local' === $shown ) ? ' hidden' : ''; ?>>
				<button type="button" class="button button-primary fhsm-ship-mode-save"><?php esc_html_e( 'Save', 'fishotel' ); ?></button>
				<span class="fhsm-message fhsm-ship-mode-message" aria-live="polite"></span>
			</p>
		</div>
		<?php
	}

	/**
	 * Print the orders that went in a box of this view without a label of
	 * their own — what they paid for shipping counts towards it.
	 *
	 * @param int[] $rider_ids FisHotel_Shipment_Cost::rider_ids() for the view.
	 */
	public static function render_riders( array $rider_ids ) {
		$links = [];
		foreach ( $rider_ids as $rider_id ) {
			$rider = wc_get_order( (int) $rider_id );
			if ( ! $rider instanceof WC_Order ) {
				continue;
			}
			$links[] = '<a href="' . esc_url( $rider->get_edit_order_url() ) . '">#' . esc_html( $rider->get_order_number() ) . '</a>';
		}
		if ( empty( $links ) ) {
			return;
		}
		?>
		<p class="fhsm-riders">
			<?php
			printf(
				/* translators: %s list of linked order numbers */
				esc_html( _n( 'Also in this order\'s box, with no label of its own: %s.', 'Also in this order\'s box, with no label of their own: %s.', count( $links ), 'fishotel' ) ),
				implode( ', ', $links ) // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
			);
			?>
		</p>
		<?php
	}

	/**
	 * What ShipTracker recorded inside a letter ('sticker', 'letter', …),
	 * read from its letters table through FST_Letters::get_by_shipment()
	 * (the current, not voided, letter of the row). Null when ShipTracker
	 * has no such reader or no letter for the row.
	 *
	 * @param object $letter Letter shipment row.
	 * @return string|null
	 */
	private static function letter_contents( $letter ) {
		$row = self::letter_record( $letter );
		return is_object( $row ) && isset( $row->contents ) ? (string) $row->contents : null;
	}

	/**
	 * ShipTracker's current letter of a letter shipment row
	 * (FST_Letters::get_by_shipment(): the newest letter of the row that is
	 * not voided), or null: ShipTracker has no letters (its v1.9.18 and
	 * older), the row has no letter on record, or its letter was voided.
	 *
	 * @param mixed $letter Letter shipment row.
	 * @return object|null wp_fst_letters row: contents, state (active / resent), mailed_at, …
	 */
	private static function letter_record( $letter ) {
		if ( ! is_object( $letter ) || ! isset( $letter->id ) || ! class_exists( 'FST_Letters' ) || ! method_exists( 'FST_Letters', 'get_by_shipment' ) ) {
			return null;
		}
		try {
			$row = FST_Letters::get_by_shipment( (int) $letter->id );
		} catch ( \Throwable $e ) {
			return null;
		}
		if ( ! is_object( $row ) || ( isset( $row->state ) && 'voided' === strtolower( trim( (string) $row->state ) ) ) ) {
			return null;
		}
		return $row;
	}

	/**
	 * How many of these letter rows have a current letter on ShipTracker's
	 * record.
	 *
	 * @param array $letters Letter shipment rows.
	 * @return int
	 */
	public static function live_letter_count( array $letters ) {
		$count = 0;
		foreach ( $letters as $letter ) {
			if ( null !== self::letter_record( $letter ) ) {
				$count++;
			}
		}
		return $count;
	}

	/**
	 * The order lines of this view that a letter covers (v1.32.1): order
	 * item id => 'mailed' (the letter has left) or 'printed' (its label is
	 * printed, it is not mailed yet).
	 *
	 * The rule is ShipTracker's (its v1.10.0): a letter's shipment row lists
	 * the order's sticker lines, and those lines count as shipped — it marks
	 * the order Shipped once every line is in a box or a letter. Here a
	 * letter covers a line only when
	 *   - ShipTracker still has the letter on record (letter_record()): a
	 *     voided letter covers nothing again, and without ShipTracker's
	 *     letters (v1.9.18 and older) no line is ever covered by one;
	 *   - the row lists the line (a row that lists none covers none); and
	 *   - the line is on the letter's own order — on a combined order a
	 *     source order's letter never covers a line of another source, and
	 *     a letter made on the combined order itself covers none.
	 * A line two letters cover (a lost letter sent again with Resend, or a
	 * second envelope) is 'printed' while one of them is still to mail:
	 * that is what is left to do. After a Resend the first letter was
	 * mailed and its replacement is not — so the line reads what the
	 * letter in use says.
	 *
	 * @param WC_Order   $order          The order on screen.
	 * @param bool       $is_fulfillment It is a fulfillment order (its source orders' letters count).
	 * @param array|null $letters        The view's letter rows when the caller has them.
	 * @return array<int,string>
	 */
	public static function get_letter_covered_items( WC_Order $order, $is_fulfillment, $letters = null ) {
		if ( ! is_array( $letters ) ) {
			$letters = FisHotel_Shipment_Cost::only_letters( self::resolve_all_rows( $order, $is_fulfillment ) );
		}

		$out = [];
		foreach ( $letters as $letter ) {
			$listed = FisHotel_Shipment_Cost::letter_line_ids( $letter );
			if ( empty( $listed ) ) {
				continue;
			}
			$record = self::letter_record( $letter );
			if ( null === $record ) {
				continue;
			}
			$source_id = isset( $letter->order_id ) ? (int) $letter->order_id : 0;
			if ( $is_fulfillment && $source_id === (int) $order->get_id() ) {
				continue;
			}
			$source = $source_id ? wc_get_order( $source_id ) : null;
			if ( ! $source instanceof WC_Order ) {
				continue;
			}
			$own    = array_map( 'intval', array_keys( $source->get_items( 'line_item' ) ) );
			$mailed = FisHotel_Shipment_Cost::letter_is_mailed(
				isset( $letter->status ) ? (string) $letter->status : '',
				isset( $record->mailed_at ) ? $record->mailed_at : ''
			);
			foreach ( array_intersect( $listed, $own ) as $item_id ) {
				if ( ! $mailed || ! isset( $out[ (int) $item_id ] ) ) {
					$out[ (int) $item_id ] = $mailed ? 'mailed' : 'printed';
				}
			}
		}
		return $out;
	}

	/**
	 * The sticker lines of this view that wait for a letter not made yet
	 * (v1.32.1). ShipTracker's own answer per order
	 * (FST_Letters::lines_waiting_for_a_letter(), its v1.10.0): the order
	 * is flagged "sticker goes by letter" and has no letter. Such a line is
	 * still open — it can be ticked by hand — but the box says it goes by
	 * letter and "Select all unshipped items" leaves it out, so it is not
	 * swept into the supplier's box before its letter label is printed.
	 * Without ShipTracker's letters: none.
	 *
	 * @param array $items_by_source resolve_displayable_items().
	 * @return int[] Order item ids.
	 */
	public static function get_letter_waiting_ids( array $items_by_source ) {
		if ( ! class_exists( 'FST_Letters' ) || ! method_exists( 'FST_Letters', 'lines_waiting_for_a_letter' ) ) {
			return [];
		}
		$out = [];
		foreach ( $items_by_source as $group ) {
			$source = isset( $group['order'] ) && $group['order'] instanceof WC_Order ? $group['order'] : null;
			$items  = isset( $group['items'] ) && is_array( $group['items'] ) ? $group['items'] : [];
			if ( ! $source || empty( $items ) ) {
				continue;
			}
			try {
				$waiting = FST_Letters::lines_waiting_for_a_letter( $source );
			} catch ( \Throwable $e ) {
				continue;
			}
			if ( ! is_array( $waiting ) ) {
				continue;
			}
			foreach ( $waiting as $item_id ) {
				if ( is_scalar( $item_id ) && isset( $items[ (int) $item_id ] ) ) {
					$out[ (int) $item_id ] = (int) $item_id;
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * The line the box shows while it has no box to list: "No shipments
	 * yet." — or, when a letter is listed right under it, a line that says
	 * so (v1.32.1).
	 *
	 * @param int|bool $letters How many letters ShipTracker still has on record are on this view.
	 * @return string Plain text.
	 */
	public static function empty_line( $letters ) {
		$letters = (int) $letters;
		if ( $letters < 1 ) {
			return __( 'No shipments yet.', 'fishotel' );
		}
		return 1 === $letters
			? __( 'No box has gone out yet — only the letter listed below.', 'fishotel' )
			: __( 'No box has gone out yet — only the letters listed below.', 'fishotel' );
	}

	/**
	 * How the order lines of this view stand (v1.32.1), counted by the same
	 * rule the Add Shipment form uses to decide which lines can be ticked:
	 *   'open'     something still to ship (can be ticked);
	 *   'letter'   covered by a letter and in no box — 'printed' of those
	 *              have a letter whose label is printed but not mailed yet;
	 *   'box'      in a shipment;
	 *   'refunded' refunded in full, and in no shipment or letter.
	 *
	 * @param array $items_by_source resolve_displayable_items().
	 * @param int[] $covered_ids     Lines in a box or covered by a letter.
	 * @param array $letter_items    Lines only a letter covers: item id => 'mailed' | 'printed'.
	 * @return array{open:int,letter:int,printed:int,box:int,refunded:int}
	 */
	public static function line_counts( array $items_by_source, array $covered_ids, array $letter_items ) {
		$counts = [ 'open' => 0, 'letter' => 0, 'printed' => 0, 'box' => 0, 'refunded' => 0 ];
		foreach ( $items_by_source as $group ) {
			$source = isset( $group['order'] ) && $group['order'] instanceof WC_Order ? $group['order'] : null;
			$items  = isset( $group['items'] ) && is_array( $group['items'] ) ? $group['items'] : [];
			foreach ( $items as $item_id => $item ) {
				if ( ! $item instanceof WC_Order_Item_Product ) {
					continue;
				}
				$item_id = (int) $item_id;
				if ( isset( $letter_items[ $item_id ] ) ) {
					$counts['letter']++;
					if ( 'mailed' !== $letter_items[ $item_id ] ) {
						$counts['printed']++;
					}
					continue;
				}
				if ( in_array( $item_id, $covered_ids, true ) ) {
					$counts['box']++;
					continue;
				}
				$refunded = $source ? abs( (int) $source->get_qty_refunded_for_item( $item_id ) ) : 0;
				if ( $refunded > 0 && (int) $item->get_quantity() - $refunded <= 0 ) {
					$counts['refunded']++;
					continue;
				}
				$counts['open']++;
			}
		}
		return $counts;
	}

	/**
	 * What the Add Shipment form says once no line can be ticked. With boxes
	 * only it is the sentence it always was; with a line gone by letter it
	 * names what is true of the order, and no more: a letter, a shipment, a
	 * refund (line_counts()).
	 *
	 * @param int $by_letter Lines only a letter covers.
	 * @param int $in_box    Lines in a shipment.
	 * @param int $refunded  Lines refunded in full, in no shipment or letter.
	 * @return string Plain text.
	 */
	public static function all_done_line( $by_letter, $in_box, $refunded ) {
		if ( (int) $by_letter < 1 ) {
			return __( 'All items on this order are covered by shipments.', 'fishotel' );
		}
		if ( (int) $in_box < 1 && (int) $refunded < 1 ) {
			return __( 'Nothing to ship in a box: every item on this order goes by letter.', 'fishotel' );
		}
		if ( (int) $refunded < 1 ) {
			return __( 'Nothing left to ship: every item on this order is in a shipment or goes by letter.', 'fishotel' );
		}
		return (int) $in_box < 1
			? __( 'Nothing left to ship: every item on this order goes by letter or was refunded.', 'fishotel' )
			: __( 'Nothing left to ship: every item on this order is in a shipment, goes by letter or was refunded.', 'fishotel' );
	}

	/**
	 * Print one plain line per USPS letter of this view (ShipTracker
	 * v1.10.0), under the boxes. No Re-check or Remove: the letter is
	 * printed, voided and regenerated in ShipTracker's own "USPS Letter
	 * Tracking" box, and removing its row here would leave that box's
	 * record of it behind. On a combined order a source order's letter is
	 * managed on that order, not in the letter box of the screen it is
	 * listed on — the line says so and links there (v1.32.1).
	 *
	 * @param array $letters        Letter shipment rows (FisHotel_Shipment_Cost::only_letters()).
	 * @param bool  $is_fulfillment The view is a fulfillment order (rows are its source orders',
	 *                              and its own letters).
	 * @param int   $view_order_id  The order on screen; a letter of that order gets no link.
	 */
	public static function render_letters( array $letters, $is_fulfillment, $view_order_id = 0 ) {
		foreach ( $letters as $letter ) {
			if ( ! is_object( $letter ) ) {
				continue;
			}
			$source_id = isset( $letter->order_id ) ? (int) $letter->order_id : 0;
			$source    = $source_id ? wc_get_order( $source_id ) : null;
			$sticker   = FisHotel_Shipment_Cost::letter_is_sticker(
				self::letter_contents( $letter ),
				$source instanceof WC_Order && (bool) $source->get_meta( '_fishotel_sticker_mail_letter' )
			);
			$text      = FisHotel_Shipment_Cost::letter_line( isset( $letter->status ) ? (string) $letter->status : '', $sticker );
			$where     = '';
			if ( $is_fulfillment && $source_id && $source_id !== (int) $view_order_id ) {
				$where = $source instanceof WC_Order
					? '<a href="' . esc_url( $source->get_edit_order_url() ) . '">#' . esc_html( $source->get_order_number() ) . '</a>'
					: '#' . esc_html( (string) $source_id );
				$where = ' ' . esc_html__( 'on its own order,', 'fishotel' ) . ' ' . $where;
			}
			?>
			<p class="description fhsm-letter"><?php echo esc_html( $text ) . $where; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?></p>
			<?php
		}
	}

	/**
	 * Print the line under the shipments list: the shipping paid, what the
	 * boxes cost, the difference (red when they cost more) and how many
	 * boxes have no cost yet.
	 *
	 * The cost is the label cost; once a box has packing recorded it is the
	 * full cost, with its two parts named ("label $53.73 + materials $6.10").
	 * When nothing was paid towards the boxes the line says so instead of
	 * showing a loss: "Shipped free: this box cost $59.83".
	 *
	 * While a shipping cost waits for its tracking number (v1.36.2) the line
	 * ends with "$12.50 waiting for a tracking number": it is in no total
	 * until a box takes it.
	 *
	 * @param array      $summary FisHotel_Shipment_Cost::view_summary() result.
	 * @param array|null $waiting_cost waiting_cost(); null when nothing waits.
	 */
	public static function render_cost_summary( array $summary, $waiting_cost = null ) {
		$missing = (int) $summary['boxes_without_cost'];
		$boxes   = isset( $summary['boxes'] ) ? (int) $summary['boxes'] : 0;
		$free    = ! empty( $summary['free'] );
		$split   = ! empty( $summary['boxes_with_materials'] ) && null !== $summary['cost'];
		$loss    = $summary['loss'] && ! $free;
		$waiting = empty( $summary['materials_without_cost'] ) ? 0.0 : (float) $summary['materials_without_cost'];
		?>
		<p class="fhsm-cost-totals<?php echo $loss ? ' fhsm-cost-totals-loss' : ''; ?>">
			<?php if ( $free ) : ?>
				<span class="fhsm-cost-total fhsm-cost-free">
					<?php
					if ( null === $summary['cost'] ) {
						esc_html_e( 'Shipped free — no label cost recorded yet.', 'fishotel' );
					} elseif ( ! $summary['complete'] ) {
						printf(
							/* translators: %s amount */
							esc_html__( 'Shipped free: the boxes cost %s so far', 'fishotel' ),
							'<strong>' . self::money( $summary['cost'] ) . '</strong>' // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money().
						);
					} else {
						printf(
							/* translators: 1: amount, 2: number of boxes */
							esc_html( _n( 'Shipped free: this box cost %1$s', 'Shipped free: these %2$d boxes cost %1$s', $boxes, 'fishotel' ) ),
							'<strong>' . self::money( $summary['cost'] ) . '</strong>', // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money().
							(int) $boxes
						);
					}
					?>
					<?php if ( $split ) : ?>
						<small><?php self::render_cost_split( $summary ); ?></small>
					<?php endif; ?>
				</span>
			<?php else : ?>
				<span class="fhsm-cost-total">
					<?php esc_html_e( 'Shipping paid:', 'fishotel' ); ?>
					<strong><?php echo self::money( $summary['paid'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money(). ?></strong>
					<?php if ( ! empty( $summary['other_order_ids'] ) ) : ?>
						<small>
							<?php
							printf(
								/* translators: 1: amount, 2: list of order ids like "#101, #102" */
								esc_html__( '(includes %1$s paid on %2$s, in the same box)', 'fishotel' ),
								self::money( $summary['paid_others'] ), // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money().
								esc_html( self::order_refs( $summary['other_order_ids'] ) )
							);
							?>
						</small>
					<?php endif; ?>
				</span>
				<span class="fhsm-cost-total">
					<?php echo $split ? esc_html__( 'Cost:', 'fishotel' ) : esc_html__( 'Label cost recorded:', 'fishotel' ); ?>
					<?php if ( null !== $summary['cost'] ) : ?>
						<strong><?php echo self::money( $summary['cost'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money(). ?></strong>
						<?php if ( $split ) : ?>
							<small><?php self::render_cost_split( $summary ); ?></small>
						<?php endif; ?>
					<?php else : ?>
						<em><?php esc_html_e( 'none yet', 'fishotel' ); ?></em>
					<?php endif; ?>
				</span>
				<?php if ( null !== $summary['difference'] ) : ?>
					<span class="fhsm-cost-total fhsm-cost-diff<?php echo $summary['loss'] ? ' fhsm-cost-diff-loss' : ''; ?>">
						<?php
						// While a box still has no cost the difference is only what
						// is left so far — a missing cost is never counted as 0.
						echo $summary['complete'] ? esc_html__( 'Difference:', 'fishotel' ) : esc_html__( 'Difference so far:', 'fishotel' );
						?>
						<strong><?php echo ( (float) $summary['difference'] > 0 ? '+' : '' ) . self::money( $summary['difference'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money(). ?></strong>
					</span>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( $missing > 0 ) : ?>
				<span class="fhsm-cost-total fhsm-cost-missing">
					<?php
					printf(
						/* translators: %d number of boxes */
						esc_html( _n( '%d box has no cost yet', '%d boxes have no cost yet', $missing, 'fishotel' ) ),
						(int) $missing
					);
					?>
					<?php if ( $waiting > 0 ) : ?>
						<small>
							<?php
							printf(
								/* translators: %s amount */
								esc_html__( '(%s of materials recorded — counted once the label cost is in)', 'fishotel' ),
								self::money( $summary['materials_without_cost'] ) // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money().
							);
							?>
						</small>
					<?php endif; ?>
				</span>
			<?php endif; ?>
<?php if ( is_array( $waiting_cost ) ) : // v1.36.2: only while a cost waits — else the line of v1.36.1. ?>
			<span class="fhsm-cost-total fhsm-cost-waiting-total">
				<?php
				printf(
					/* translators: %s amount, e.g. $12.50 */
					esc_html__( '%s waiting for a tracking number', 'fishotel' ),
					esc_html( self::waiting_money( $waiting_cost['label_cost'] ) )
				);
				?>
			</span>
<?php endif; ?>
		</p>
		<?php
	}

	/** Print the two parts of a full cost: "(label $53.73 + materials $6.10)". */
	private static function render_cost_split( array $summary ) {
		printf(
			/* translators: 1: label cost, 2: materials cost */
			esc_html__( '(label %1$s + materials %2$s)', 'fishotel' ),
			self::money( $summary['label_cost'] ), // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money().
			self::money( $summary['materials'] ) // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in money().
		);
	}

	// ── A shipping cost that waits for its tracking number (v1.36.2) ───

	/** ShipTracker keeps a shipping cost on an order until a box takes it (its v1.10.2). */
	public static function waiting_supported() {
		return FisHotel_Shipment_Cost::supported()
			&& class_exists( 'FST_Order' ) && method_exists( 'FST_Order', 'set_waiting_cost' )
			&& class_exists( 'FST_Waiting_Cost' ) && method_exists( 'FST_Waiting_Cost', 'describe' );
	}

	/**
	 * The cost waiting on an order, as the box shows it.
	 *
	 * @param WC_Order $order
	 * @return array|null label_cost ("12.50"), label_source (string, '' = none), date
	 *                    (stored "2026-12-16 10:15:00" or ''), order_id (the order it
	 *                    waits on: what a card's "Use the waiting cost" sends as
	 *                    waiting_from_order_id); null when nothing waits.
	 */
	public static function waiting_cost( WC_Order $order ) {
		$raw = FST_Waiting_Cost::describe( $order );
		if ( ! is_array( $raw ) || ! isset( $raw['label_cost'] ) || ! is_numeric( $raw['label_cost'] ) ) {
			return null;
		}
		return [
			'label_cost'   => number_format( (float) $raw['label_cost'], 2, '.', '' ),
			'label_source' => isset( $raw['label_source'] ) && is_scalar( $raw['label_source'] ) ? trim( (string) $raw['label_source'] ) : '',
			'date'         => isset( $raw['date'] ) && is_scalar( $raw['date'] ) ? trim( (string) $raw['date'] ) : '',
			'order_id'     => (int) $order->get_id(),
		];
	}

	/** "$12.50" — an amount as plain text, with the shop's currency symbol. */
	public static function waiting_money( $amount ) {
		$symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$';
		return $symbol . number_format( (float) $amount, 2, '.', ',' );
	}

	/** A stored "2026-12-16 10:15:00" as the shop reads it: "12-16-26" ('' when there is none). */
	public static function waiting_date( $stored ) {
		$day = substr( trim( (string) $stored ), 0, 10 );
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
			return '';
		}
		if ( class_exists( 'FisHotel_Theme_US_Dates' ) ) {
			return FisHotel_Theme_US_Dates::show( $day );
		}
		return substr( $day, 5, 2 ) . '-' . substr( $day, 8, 2 ) . '-' . substr( $day, 2, 2 );
	}

	/**
	 * The label source the row picks for a supplier order: the saved one
	 * whose name, lower-cased with spaces removed, is "everythingaquatic".
	 *
	 * @param string[] $sources FisHotel_Shipment_Cost::label_sources().
	 * @return string '' when there is none.
	 */
	public static function supplier_source( array $sources ) {
		foreach ( $sources as $source ) {
			if ( 'everythingaquatic' === strtolower( str_replace( ' ', '', (string) $source ) ) ) {
				return (string) $source;
			}
		}
		return '';
	}

	/**
	 * Print the row that saves, shows, changes and removes the shipping cost
	 * waiting on the order (posted by admin-shipments.js to ShipTracker's
	 * fst_set_waiting_cost). Like the rest of the box no input has a name,
	 * so nothing is posted with the order form itself.
	 *
	 * @param string     $place   'ea' (in the "Items at EverythingAquatic" panel) or
	 *                            'plain' (above Add Shipment, an order without supplier lines).
	 * @param array|null $waiting waiting_cost().
	 * @param string[]   $sources FisHotel_Shipment_Cost::label_sources().
	 */
	public static function render_waiting_cost( $place, $waiting, array $sources ) {
		$is_ea  = 'ea' === $place;
		$saved  = is_array( $waiting );
		$source = $saved ? $waiting['label_source'] : ( $is_ea ? self::supplier_source( $sources ) : '' );
		$parts  = [];
		if ( $saved ) {
			if ( '' !== $waiting['label_source'] ) {
				$parts[] = $waiting['label_source'];
			}
			$when = self::waiting_date( $waiting['date'] );
			if ( '' !== $when ) {
				/* translators: %s date, e.g. 12-16-26 */
				$parts[] = sprintf( __( 'saved %s', 'fishotel' ), $when );
			}
		}
		$symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$';
		?>
		<div class="fhsm-waiting" data-place="<?php echo esc_attr( $is_ea ? 'ea' : 'plain' ); ?>" data-cost="<?php echo esc_attr( $saved ? $waiting['label_cost'] : '' ); ?>" data-source="<?php echo esc_attr( $saved ? $waiting['label_source'] : '' ); ?>">
			<?php if ( $saved ) : ?>
				<p class="fhsm-waiting-saved">
					<span class="fhsm-waiting-text">
						<?php esc_html_e( 'Waiting for a tracking number:', 'fishotel' ); ?>
						<strong><?php echo esc_html( self::waiting_money( $waiting['label_cost'] ) ); ?></strong><?php foreach ( $parts as $part ) : ?> <span class="fhsm-cost-sep" aria-hidden="true">&middot;</span> <?php echo esc_html( $part ); ?><?php endforeach; ?>
					</span>
					<button type="button" class="button-link fhsm-waiting-change" aria-expanded="false" aria-controls="fhsm-waiting-form"><?php esc_html_e( 'Change', 'fishotel' ); ?></button>
					<button type="button" class="button-link fhsm-waiting-remove"><?php esc_html_e( 'Remove', 'fishotel' ); ?></button>
				</p>
			<?php endif; ?>
			<div class="fhsm-waiting-form" id="fhsm-waiting-form"<?php echo $saved ? ' hidden' : ''; ?>>
				<p class="fhsm-waiting-fields">
					<label for="fhsm-waiting-cost">
						<?php
						echo $is_ea
							? esc_html__( 'Shipping EverythingAquatic charges for this order:', 'fishotel' )
							: esc_html__( 'Shipping cost known before the tracking number:', 'fishotel' );
						?>
					</label>
					<span class="fhsm-waiting-currency" aria-hidden="true"><?php echo esc_html( $symbol ); ?></span>
					<input type="text" id="fhsm-waiting-cost" class="fhsm-waiting-amount" inputmode="decimal" autocomplete="off" placeholder="0.00" value="<?php echo esc_attr( $saved ? $waiting['label_cost'] : '' ); ?>">
					<?php if ( ! empty( $sources ) || '' !== $source ) : ?>
						<label for="fhsm-waiting-source"><?php esc_html_e( 'Bought through', 'fishotel' ); ?></label>
						<select id="fhsm-waiting-source" class="fhsm-waiting-source" autocomplete="off">
							<option value=""><?php esc_html_e( '— Not recorded —', 'fishotel' ); ?></option>
							<?php foreach ( $sources as $saved_source ) : ?>
								<option value="<?php echo esc_attr( $saved_source ); ?>" <?php selected( $saved_source, $source ); ?>><?php echo esc_html( $saved_source ); ?></option>
							<?php endforeach; ?>
							<?php if ( '' !== $source && ! in_array( $source, $sources, true ) ) : ?>
								<option value="<?php echo esc_attr( $source ); ?>" selected><?php echo esc_html( $source ); ?></option>
							<?php endif; ?>
						</select>
					<?php endif; ?>
					<button type="button" class="button fhsm-waiting-save"><?php esc_html_e( 'Save', 'fishotel' ); ?></button>
				</p>
				<p class="description fhsm-waiting-help">
					<?php
					echo $is_ea
						? esc_html__( 'Saving marks the items above as Sent. The cost waits here until you add the tracking number.', 'fishotel' )
						: esc_html__( 'The cost waits here until you add the tracking number.', 'fishotel' );
					?>
				</p>
			</div>
			<span class="fhsm-message fhsm-waiting-message" aria-live="polite"></span>
		</div><!-- /fhsm-waiting -->
		<?php
	}

	/**
	 * Print the Add Shipment form's tick box while a cost waits: "This box
	 * is the one that cost $12.50 (EverythingAquatic)". admin-shipments.js
	 * ticks it or not by the lines ticked until the person clicks it, shows
	 * the waiting amount in the form's own cost field while it is ticked,
	 * and posts use_waiting_cost=1 instead of a label cost.
	 *
	 * @param array $waiting waiting_cost().
	 * @param bool  $has_ea  The order (or its source orders) has supplier lines.
	 */
	public static function render_waiting_use( array $waiting, $has_ea ) {
		$text = '' !== $waiting['label_source']
			/* translators: 1: amount, e.g. $12.50, 2: where it was bought */
			? sprintf( __( 'This box is the one that cost %1$s (%2$s)', 'fishotel' ), self::waiting_money( $waiting['label_cost'] ), $waiting['label_source'] )
			/* translators: %s amount, e.g. $12.50 */
			: sprintf( __( 'This box is the one that cost %s', 'fishotel' ), self::waiting_money( $waiting['label_cost'] ) );
		?>
					<p class="fhsm-use-waiting">
						<label>
							<input type="checkbox" id="fhsm-use-waiting" class="fhsm-use-waiting-check" autocomplete="off" data-cost="<?php echo esc_attr( $waiting['label_cost'] ); ?>" data-source="<?php echo esc_attr( $waiting['label_source'] ); ?>" data-has-ea="<?php echo $has_ea ? '1' : '0'; ?>" checked>
							<?php echo esc_html( $text ); ?>
						</label>
					</p>
		<?php
	}

	/**
	 * When a supplier line's status changed, as a Unix time for
	 * human_time_diff(). `_fishotel_ea_status_at` is stored with
	 * current_time( 'mysql' ): the shop's own clock with no zone written
	 * down, so it is read in the shop's time zone (a value that names its
	 * own zone keeps it). Stored values, old ones included, stay as they are.
	 * Without wp_timezone() (WordPress before 5.3) it is read as before.
	 *
	 * @param string $stored "2026-12-16 10:15:00".
	 * @return int|null null when there is nothing to read.
	 */
	public static function ea_status_time( $stored ) {
		$stored = trim( (string) $stored );
		if ( '' === $stored ) {
			return null;
		}
		if ( ! function_exists( 'wp_timezone' ) ) {
			$secs = strtotime( $stored );
			return $secs ? $secs : null;
		}
		try {
			$when = new DateTimeImmutable( $stored, wp_timezone() );
		} catch ( \Exception $e ) {
			return null;
		}
		return $when->getTimestamp();
	}

	/** Items to show grouped by source order. Standalone → just this order. */
	public static function resolve_displayable_items( WC_Order $order, $is_fulfillment ) {
		if ( $is_fulfillment ) {
			$source_ids = function_exists( 'fishotel_fulfillment_get_sources' )
				? fishotel_fulfillment_get_sources( $order )
				: [];
			$grouped = [];
			foreach ( $source_ids as $sid ) {
				$source = wc_get_order( (int) $sid );
				if ( ! $source instanceof WC_Order ) {
					continue;
				}
				$grouped[ (int) $sid ] = [
					'order' => $source,
					'items' => $source->get_items( 'line_item' ),
				];
			}
			return $grouped;
		}
		return [
			$order->get_id() => [
				'order' => $order,
				'items' => $order->get_items( 'line_item' ),
			],
		];
	}

	/**
	 * The boxes of this view: its wp_fst_shipments rows, less the USPS
	 * letters (ShipTracker v1.10.0). A letter is no box, so it is kept out
	 * of everything worked out from the boxes: the box cards, the box count,
	 * costs, packing and Packing's next box. The lines a letter covers (the
	 * order's stickers) are read apart, with get_letter_covered_items().
	 */
	public static function resolve_shipments( WC_Order $order, $is_fulfillment ) {
		return FisHotel_Shipment_Cost::without_letters( self::resolve_all_rows( $order, $is_fulfillment ) );
	}

	/** Every wp_fst_shipments row of this view, letters included. */
	private static function resolve_all_rows( WC_Order $order, $is_fulfillment ) {
		if ( ! class_exists( 'FST_Shipment' ) ) {
			return [];
		}
		if ( $is_fulfillment ) {
			$source_ids = function_exists( 'fishotel_fulfillment_get_sources' )
				? fishotel_fulfillment_get_sources( $order )
				: [];
			$all = [];
			foreach ( $source_ids as $sid ) {
				$rows = self::call_fst_shipment_get_by_order( (int) $sid );
				foreach ( $rows as $row ) {
					$all[] = $row;
				}
			}
			// A letter made on the combined order's own screen (ShipTracker
			// v1.10.0 offers its letter box there too) is listed with the
			// others, so the box does not say "No shipments yet." above it
			// (v1.32.1). It covers no line: the sticker lines are on the
			// source orders. Only letters are read, and only when ShipTracker
			// has them — a box row on the combined order stays out as before.
			if ( class_exists( 'FST_Letters' ) && ! in_array( (int) $order->get_id(), array_map( 'intval', (array) $source_ids ), true ) ) {
				foreach ( FisHotel_Shipment_Cost::only_letters( self::call_fst_shipment_get_by_order( $order->get_id() ) ) as $row ) {
					$all[] = $row;
				}
			}
			return $all;
		}
		return self::call_fst_shipment_get_by_order( $order->get_id() );
	}

	private static function call_fst_shipment_get_by_order( $order_id ) {
		if ( ! method_exists( 'FST_Shipment', 'get_by_order' ) ) {
			return [];
		}
		$rows = FST_Shipment::get_by_order( (int) $order_id );
		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * Detect Phase 1 per-line tracking metadata and synthesize virtual
	 * legacy shipments. Phase 1 stored:
	 *   - line item meta: _fishotel_line_status (e.g. "shipped")
	 *   - line item meta: _fishotel_line_tracking (the tracking number)
	 * Groups items by tracking number to produce virtual shipment records that
	 * can be displayed read-only.
	 *
	 * Skips any tracking number already represented by a real wp_fst_shipments
	 * row on this order — the real shipment renders that tracking, with items
	 * reconciled via the Phase 1 metadata (see resolve_shipment_items()), so a
	 * separate "LEGACY (Phase 1)" block would duplicate it.
	 */
	public static function resolve_phase1_legacy_shipments( WC_Order $order, $is_fulfillment ) {
		$orders_to_scan = [];
		if ( $is_fulfillment ) {
			$source_ids = function_exists( 'fishotel_fulfillment_get_sources' )
				? fishotel_fulfillment_get_sources( $order )
				: [];
			foreach ( $source_ids as $sid ) {
				$src = wc_get_order( (int) $sid );
				if ( $src instanceof WC_Order ) {
					$orders_to_scan[] = $src;
				}
			}
		} else {
			$orders_to_scan = [ $order ];
		}

		// Tracking numbers already represented by real ShipTracker rows.
		$real_tracking = [];
		foreach ( self::resolve_shipments( $order, $is_fulfillment ) as $s ) {
			$tn = isset( $s->tracking_number ) ? (string) $s->tracking_number : '';
			if ( '' !== $tn ) {
				$real_tracking[ $tn ] = true;
			}
		}

		$by_tracking = [];
		foreach ( $orders_to_scan as $o ) {
			foreach ( $o->get_items( 'line_item' ) as $item_id => $item ) {
				if ( ! $item instanceof WC_Order_Item_Product ) {
					continue;
				}
				$status   = (string) $item->get_meta( '_fishotel_line_status' );
				$tracking = (string) $item->get_meta( '_fishotel_line_tracking' );
				if ( 'shipped' !== $status || '' === $tracking ) {
					continue;
				}
				// Skip when a real shipment already carries this tracking number —
				// it'll be rendered (and item-reconciled) by the real-shipment branch.
				if ( isset( $real_tracking[ $tracking ] ) ) {
					continue;
				}
				if ( ! isset( $by_tracking[ $tracking ] ) ) {
					$by_tracking[ $tracking ] = [
						'tracking_number' => $tracking,
						'order_id'        => $o->get_id(),
						'item_ids'        => [],
						'items'           => [],
					];
				}
				$by_tracking[ $tracking ]['item_ids'][] = (int) $item_id;
				$by_tracking[ $tracking ]['items'][]   = $item;
			}
		}

		return array_values( $by_tracking );
	}

	/**
	 * Phase 1 per-line shipped items on a specific order matching a given
	 * tracking number. Used to reconcile legacy NULL-line_item_ids shipments
	 * with Phase 1 metadata so the UI can disable already-shipped checkboxes
	 * accurately without falsely covering items that physically did NOT ship.
	 *
	 * @return int[] order item IDs.
	 */
	public static function get_phase1_shipped_items_for_tracking( WC_Order $order, $tracking_number ) {
		$out      = [];
		$tracking = (string) $tracking_number;
		if ( '' === $tracking ) {
			return $out;
		}
		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$status = (string) $item->get_meta( '_fishotel_line_status' );
			$track  = (string) $item->get_meta( '_fishotel_line_tracking' );
			if ( 'shipped' === $status && $track === $tracking ) {
				$out[] = (int) $item_id;
			}
		}
		return $out;
	}

	/**
	 * All line item IDs with nothing left to ship: in a box (real or
	 * legacy — get_box_covered_item_ids()) or, since v1.32.1, covered by a
	 * USPS letter ShipTracker still has on record
	 * (get_letter_covered_items()). Used to disable checkboxes in the "Add
	 * Shipment" form, to count what is still to ship, and to agree with
	 * ShipTracker, which marks the order Shipped on the same rule.
	 *
	 * @return int[]
	 */
	public static function get_covered_item_ids( WC_Order $order, $is_fulfillment ) {
		return array_values( array_unique( array_merge(
			self::get_box_covered_item_ids( $order, $is_fulfillment ),
			array_keys( self::get_letter_covered_items( $order, $is_fulfillment ) )
		) ) );
	}

	/**
	 * All line item IDs already covered by ANY box (real or legacy). A USPS
	 * letter is no box and is not read here.
	 *
	 * Hybrid reconciliation: when a real shipment has NULL line_item_ids
	 * (created before ShipTracker v1.9.0), the strict "covers all" reading
	 * over-counts on orders where only a subset physically shipped under
	 * that tracking number. Phase 1 per-line metadata on the same order with
	 * the same tracking number is the more precise source of truth, so we
	 * use it when it exists. Pure legacy orders (NULL ids, no Phase 1 meta)
	 * still fall back to "covers all".
	 *
	 * @return int[]
	 */
	public static function get_box_covered_item_ids( WC_Order $order, $is_fulfillment ) {
		$covered = [];

		foreach ( self::resolve_shipments( $order, $is_fulfillment ) as $s ) {
			$line_ids = isset( $s->line_item_ids ) ? $s->line_item_ids : null;
			if ( ! empty( $line_ids ) ) {
				$ids = is_array( $line_ids ) ? $line_ids : json_decode( (string) $line_ids, true );
				if ( is_array( $ids ) ) {
					foreach ( $ids as $cid ) {
						$covered[] = (int) $cid;
					}
				}
				continue;
			}

			$source_id     = isset( $s->order_id ) ? (int) $s->order_id : 0;
			$covered_order = $source_id ? wc_get_order( $source_id ) : null;
			if ( ! $covered_order instanceof WC_Order ) {
				continue;
			}

			$tracking     = isset( $s->tracking_number ) ? (string) $s->tracking_number : '';
			$phase1_items = self::get_phase1_shipped_items_for_tracking( $covered_order, $tracking );
			if ( ! empty( $phase1_items ) ) {
				foreach ( $phase1_items as $cid ) {
					$covered[] = (int) $cid;
				}
			} else {
				// Pure legacy: no Phase 1 reconciliation available. Treat as
				// "covers all" — the historical NULL semantic.
				foreach ( $covered_order->get_items( 'line_item' ) as $cid => $citem ) {
					$covered[] = (int) $cid;
				}
			}
		}

		foreach ( self::resolve_phase1_legacy_shipments( $order, $is_fulfillment ) as $legacy ) {
			foreach ( $legacy['item_ids'] as $cid ) {
				$covered[] = (int) $cid;
			}
		}

		return array_values( array_unique( $covered ) );
	}

	/** Filter $items_by_source to just the EA-fulfilled items, flattened. */
	public static function get_ea_items( array $items_by_source ) {
		$ea = [];
		if ( ! function_exists( 'fishotel_is_ea_fulfilled_product' ) ) {
			return $ea;
		}
		foreach ( $items_by_source as $sid => $group ) {
			foreach ( $group['items'] as $item_id => $item ) {
				if ( ! $item instanceof WC_Order_Item_Product ) {
					continue;
				}
				$product_id   = (int) $item->get_product_id();
				$variation_id = (int) $item->get_variation_id();
				if ( ! $product_id ) {
					continue;
				}
				if ( fishotel_is_ea_fulfilled_product( $product_id, $variation_id ) ) {
					$ea[] = [
						'source_id' => (int) $sid,
						'item_id'   => (int) $item_id,
						'item'      => $item,
					];
				}
			}
		}
		return $ea;
	}

	/**
	 * Best-effort tracking URL for a shipment row.
	 *
	 * FST_Carrier is abstract — get_tracking_url() is an instance method on a
	 * concrete subclass (FST_Carrier_UPS / FST_Carrier_USPS / ...). Calling
	 * it statically on the base class fatals. Mirror ShipTracker's own
	 * pattern (see class-fst-order.php) and instantiate the right subclass.
	 */
	public static function get_tracking_url( $shipment ) {
		$carrier_slug    = isset( $shipment->carrier ) ? (string) $shipment->carrier : '';
		$tracking_number = isset( $shipment->tracking_number ) ? (string) $shipment->tracking_number : '';
		if ( '' === $tracking_number ) {
			return '#';
		}
		$carrier = self::get_carrier_instance( $carrier_slug );
		if ( ! $carrier ) {
			return '#';
		}
		try {
			$url = $carrier->get_tracking_url( $tracking_number );
		} catch ( \Throwable $e ) {
			return '#';
		}
		return $url ? (string) $url : '#';
	}

	/**
	 * Instantiate the concrete FST_Carrier_* subclass for a carrier slug, or
	 * null. ShipTracker ships UPS + USPS only — it cannot poll, route or link
	 * anything else, so the Add Shipment form offers just those (plus auto).
	 */
	private static function get_carrier_instance( $slug ) {
		$slug = strtolower( trim( (string) $slug ) );
		switch ( $slug ) {
			case 'ups':
				return class_exists( 'FST_Carrier_UPS' ) ? new FST_Carrier_UPS() : null;
			case 'usps':
				return class_exists( 'FST_Carrier_USPS' ) ? new FST_Carrier_USPS() : null;
			default:
				return null;
		}
	}

	/**
	 * Resolve the WC_Order_Item_Product objects covered by a shipment.
	 *
	 * Same hybrid reconciliation as get_covered_item_ids():
	 *   - line_item_ids JSON present  → use it (modern shipment).
	 *   - line_item_ids NULL + Phase 1 meta on this order with same tracking#
	 *                                 → use the Phase 1 items (reconciliation).
	 *   - line_item_ids NULL, no Phase 1 → return [] so the template renders
	 *                                       the "Covers all items on this
	 *                                       order" note (historical semantic).
	 */
	public static function resolve_shipment_items( $shipment ) {
		$source_id = isset( $shipment->order_id ) ? (int) $shipment->order_id : 0;
		$source    = $source_id ? wc_get_order( $source_id ) : null;
		if ( ! $source instanceof WC_Order ) {
			return [];
		}
		$line_ids = isset( $shipment->line_item_ids ) ? $shipment->line_item_ids : null;

		if ( ! empty( $line_ids ) ) {
			$ids = is_array( $line_ids ) ? $line_ids : json_decode( (string) $line_ids, true );
			if ( ! is_array( $ids ) ) {
				return [];
			}
			$ids   = array_map( 'intval', $ids );
			$items = [];
			foreach ( $source->get_items( 'line_item' ) as $iid => $item ) {
				if ( in_array( (int) $iid, $ids, true ) ) {
					$items[] = $item;
				}
			}
			return $items;
		}

		// NULL line_item_ids: try Phase 1 hybrid reconciliation first.
		$tracking   = isset( $shipment->tracking_number ) ? (string) $shipment->tracking_number : '';
		$phase1_ids = self::get_phase1_shipped_items_for_tracking( $source, $tracking );
		if ( empty( $phase1_ids ) ) {
			return []; // Pure legacy — template renders "Covers all" note.
		}
		$items = [];
		foreach ( $source->get_items( 'line_item' ) as $iid => $item ) {
			if ( in_array( (int) $iid, $phase1_ids, true ) ) {
				$items[] = $item;
			}
		}
		return $items;
	}
}
