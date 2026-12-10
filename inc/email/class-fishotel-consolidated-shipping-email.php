<?php
/**
 * FisHotel — Consolidated fulfillment shipping email.
 *
 * When two or more source orders share a fulfillment AND share a tracking
 * number (one physical box), ShipTracker would otherwise fire the same
 * customer-facing email once per source. This module hooks the
 * `fst_send_customer_email` filter (added in ShipTracker v1.9.9), detects
 * the multi-source-same-tracking case, and sends a single consolidated
 * email referencing all source order numbers — then returns false so the
 * default per-source send is suppressed for every sibling.
 *
 * Visual treatment reuses ShipTracker's public-API render helpers
 * (FST_Email::render_progress_bar, render_order_summary) so the
 * consolidated email matches every other ShipTracker email customers
 * receive. Both helpers are wrapped in class_exists/method_exists checks;
 * if ShipTracker is missing or refactored, the email falls back to a
 * minimal text body rather than failing entirely.
 *
 * Dedupe: per-tracking + per-status transient set on the first sibling
 * that triggers a consolidated send. Subsequent siblings hit the
 * transient and are suppressed without a second consolidated email. TTL
 * is one week: the old 1-hour TTL equalled ShipTracker's default poll
 * interval, so a sibling that transitioned one poll cycle later (e.g.
 * after an admin per-row Re-check on only one sibling) resent the whole
 * consolidated email. Because the key is status-scoped, a real later
 * transition (e.g. delivered) on the same tracking still gets its own
 * consolidated email.
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

class FisHotel_Consolidated_Shipping_Email {

	const META_FULFILLED       = '_fishotel_fulfilled_by_order';
	const TRANSIENT_PREFIX     = 'fhcse_';   // < 45 chars when joined with status+hash
	const DEDUPE_TTL           = WEEK_IN_SECONDS;

	public static function init() {
		add_filter( 'fst_send_customer_email', [ __CLASS__, 'maybe_consolidate' ], 10, 4 );
	}

	/**
	 * Filter callback. Decide whether to:
	 *   - let ShipTracker's default per-source email send (return $should_send)
	 *   - send our own consolidated email and suppress (return false)
	 *
	 * @param bool     $should_send  ShipTracker's go/no-go for this email.
	 * @param object   $shipment     wp_fst_shipments row.
	 * @param WC_Order $order        Source order the shipment belongs to.
	 * @param string   $new_status   Shipment's new status (e.g. 'in_transit').
	 * @return bool
	 */
	public static function maybe_consolidate( $should_send, $shipment, $order, $new_status ) {
		// Bail if ShipTracker already decided not to send, OR we got handed
		// something we don't understand. Default behavior preserved.
		if ( ! $should_send ) {
			return $should_send;
		}
		if ( ! $order instanceof WC_Order || ! is_object( $shipment ) ) {
			return $should_send;
		}
		$tracking = isset( $shipment->tracking_number ) ? (string) $shipment->tracking_number : '';
		if ( '' === $tracking ) {
			return $should_send;
		}

		// Only act on source orders that belong to a fulfillment.
		$ff_id = (int) $order->get_meta( self::META_FULFILLED );
		if ( $ff_id <= 0 ) {
			return $should_send;
		}
		$fulfillment = wc_get_order( $ff_id );
		if ( ! $fulfillment instanceof WC_Order ) {
			return $should_send;
		}

		// Per-tracking + per-status dedupe key. md5 keeps the transient name
		// well under the 172-char index limit and free of weird chars.
		$transient_key = self::TRANSIENT_PREFIX . md5( $new_status . '|' . $tracking );

		// A sibling already triggered the consolidated send — suppress this one.
		if ( get_transient( $transient_key ) ) {
			return false;
		}

		// Find every sibling source order in this fulfillment that carries a
		// shipment with the same tracking number (source id => shipment row),
		// minus siblings whose row says nothing of theirs is in this box.
		$sibling_rows = self::drop_empty_box_siblings(
			self::find_siblings_with_tracking( $fulfillment, $tracking )
		);

		// Only one source → nothing to consolidate. Default email is correct.
		if ( count( $sibling_rows ) <= 1 ) {
			return $should_send;
		}

		// Defensive: only consolidate when every sibling shares the same
		// billing email. Different customers in one fulfillment is a data-
		// integrity edge case, but if it ever happens we shouldn't merge
		// their emails into a single inbox.
		if ( ! self::all_siblings_same_customer( array_keys( $sibling_rows ) ) ) {
			return $should_send;
		}

		// Set the dedupe BEFORE sending so a fast sibling can't double-fire if
		// the mailer takes long. If sending fails, the transient will still
		// expire after DEDUPE_TTL.
		set_transient( $transient_key, time(), self::DEDUPE_TTL );

		self::send_consolidated_email( $order, $shipment, $new_status, $sibling_rows );

		return false; // suppress ShipTracker's per-source send
	}

	/**
	 * Returns the source orders (within this fulfillment) that have at
	 * least one shipment matching the given tracking number, keyed by
	 * source order ID with that matching shipment row as the value — the
	 * row's line_item_ids tells render_body() which items are in THIS box.
	 *
	 * @return array<int,object> source_id => wp_fst_shipments row
	 */
	private static function find_siblings_with_tracking( WC_Order $fulfillment, $tracking ) {
		$source_ids = function_exists( 'fishotel_fulfillment_get_sources' )
			? fishotel_fulfillment_get_sources( $fulfillment )
			: [];
		if ( empty( $source_ids ) ) {
			return [];
		}
		if ( ! class_exists( 'FST_Shipment' ) || ! method_exists( 'FST_Shipment', 'get_by_order' ) ) {
			return [];
		}

		$out = [];
		foreach ( $source_ids as $sid ) {
			$rows = FST_Shipment::get_by_order( (int) $sid );
			if ( ! is_array( $rows ) ) {
				continue;
			}
			foreach ( $rows as $row ) {
				$rt = isset( $row->tracking_number ) ? (string) $row->tracking_number : '';
				if ( $rt === $tracking ) {
					$out[ (int) $sid ] = $row;
					break;
				}
			}
		}
		return $out;
	}

	/** True when the row carries an explicit, non-empty line_item_ids list. */
	private static function row_has_explicit_items( $row ) {
		$raw = ( is_object( $row ) && isset( $row->line_item_ids ) ) ? $row->line_item_ids : null;
		if ( empty( $raw ) ) {
			return false;
		}
		$ids = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
		return is_array( $ids ) && ! empty( array_filter( array_map( 'absint', $ids ) ) );
	}

	/**
	 * ShipTracker >= 1.9.6 fan-out writes a NULL line_item_ids row for every
	 * sibling source that has NOTHING in the box (the ticked items intersected
	 * with that order's lines came out empty). So inside a group where at
	 * least one row carries an explicit list, a NULL row that Phase 1 meta
	 * can't reconcile to any item is an empty box — not "everything" — and
	 * that sibling must not be named in the subject or listed in the body.
	 * All-NULL groups (pre-1.9.6 legacy) keep the historical "covers
	 * everything" reading, so old shipments still list every item.
	 *
	 * @param array<int,object> $sibling_rows source_id => wp_fst_shipments row
	 * @return array<int,object> same shape, empty-box siblings removed.
	 */
	private static function drop_empty_box_siblings( array $sibling_rows ) {
		$has_explicit = false;
		foreach ( $sibling_rows as $row ) {
			if ( self::row_has_explicit_items( $row ) ) {
				$has_explicit = true;
				break;
			}
		}
		if ( ! $has_explicit ) {
			return $sibling_rows; // legacy all-NULL group
		}
		$can_resolve = class_exists( 'FisHotel_Shipments_Metabox' )
			&& method_exists( 'FisHotel_Shipments_Metabox', 'resolve_shipment_items' );
		foreach ( $sibling_rows as $sid => $row ) {
			if ( self::row_has_explicit_items( $row ) ) {
				continue;
			}
			$resolved = $can_resolve ? FisHotel_Shipments_Metabox::resolve_shipment_items( $row ) : [];
			if ( ! is_array( $resolved ) || empty( $resolved ) ) {
				unset( $sibling_rows[ $sid ] );
			}
		}
		return $sibling_rows;
	}

	/**
	 * Line items of $order that are in the given shipment row. A NULL/empty
	 * line_item_ids (legacy rows, full-order boxes) means "all items", which
	 * keeps the previous behaviour; an explicit list (partial / EA drop-ship
	 * splits) narrows the email to what is actually in this box. (NULL rows
	 * that mean "nothing in the box" never reach here — see
	 * drop_empty_box_siblings().)
	 *
	 * Delegates to FisHotel_Shipments_Metabox::resolve_shipment_items() when
	 * available so the email and the Shipments meta box agree on what a row
	 * covers (including its Phase 1 reconciliation of legacy NULL rows); its
	 * [] answer means "covers everything", so every item is listed then. The
	 * inline decode below is the fallback when that class isn't loaded.
	 *
	 * @param WC_Order $order
	 * @param object   $row   wp_fst_shipments row.
	 * @return WC_Order_Item[]
	 */
	private static function items_in_shipment( WC_Order $order, $row ) {
		$items = $order->get_items( 'line_item' );
		if ( class_exists( 'FisHotel_Shipments_Metabox' ) && method_exists( 'FisHotel_Shipments_Metabox', 'resolve_shipment_items' ) ) {
			$resolved = FisHotel_Shipments_Metabox::resolve_shipment_items( $row );
			return ( is_array( $resolved ) && ! empty( $resolved ) ) ? $resolved : $items;
		}
		$raw   = ( is_object( $row ) && isset( $row->line_item_ids ) ) ? $row->line_item_ids : null;
		if ( empty( $raw ) ) {
			return $items;
		}
		$ids = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
		if ( ! is_array( $ids ) ) {
			return $items;
		}
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( empty( $ids ) ) {
			return $items;
		}
		$subset = [];
		foreach ( $items as $item_id => $item ) {
			if ( in_array( (int) $item_id, $ids, true ) ) {
				$subset[ $item_id ] = $item;
			}
		}
		// A list that matches nothing on this order (stale ids) falls back to
		// every item rather than emailing an empty box.
		return ! empty( $subset ) ? $subset : $items;
	}

	/**
	 * The lines that went in the box: a gift card or another item that is
	 * not shipped (fishotel_line_ships_in_box(), the theme's one rule) is
	 * left out. Without that rule loaded every line is kept, as before.
	 *
	 * @param array $items Order lines keyed by item id.
	 * @return array Same keys, lines with nothing to put in a box removed.
	 */
	public static function box_lines_only( array $items ) {
		if ( ! function_exists( 'fishotel_line_ships_in_box' ) ) {
			return $items;
		}
		return array_filter( $items, 'fishotel_line_ships_in_box' );
	}

	/** Lowercase-trimmed billing emails match across every sibling. */
	private static function all_siblings_same_customer( array $source_ids ) {
		$emails = [];
		foreach ( $source_ids as $sid ) {
			$o = wc_get_order( (int) $sid );
			if ( ! $o instanceof WC_Order ) {
				continue;
			}
			$emails[] = strtolower( trim( (string) $o->get_billing_email() ) );
		}
		$emails = array_filter( array_unique( $emails ) );
		return 1 === count( $emails );
	}

	/**
	 * Build and send the consolidated email. Reuses ShipTracker's public
	 * render helpers (FST_Email::render_progress_bar, render_order_summary)
	 * so the visual matches every other ShipTracker email.
	 *
	 * @param WC_Order $primary_order  Source order whose ShipTracker event triggered this filter.
	 * @param object   $shipment       The wp_fst_shipments row.
	 * @param string   $new_status     Shipment status, e.g. 'in_transit'.
	 * @param array    $sibling_rows   source_id => shipment row, for every source sharing this tracking.
	 */
	private static function send_consolidated_email( WC_Order $primary_order, $shipment, $new_status, array $sibling_rows ) {
		$source_orders = [];
		$source_items  = [];
		$left_out      = [];
		foreach ( $sibling_rows as $sid => $row ) {
			$o = wc_get_order( (int) $sid );
			if ( $o instanceof WC_Order ) {
				$all_items = self::items_in_shipment( $o, $row );
				// Only what is in the box (v1.36.0): a gift card or another
				// item that is not shipped is not listed as shipped.
				$in_box = self::box_lines_only( $all_items );
				if ( empty( $in_box ) && ! empty( $all_items ) ) {
					$left_out[ $o->get_id() ] = [ $o, $all_items ];
					continue;
				}
				$source_orders[]              = $o;
				$source_items[ $o->get_id() ] = $in_box;
			}
		}
		// An order with nothing in the box (a box made before v1.36.0) is not
		// named, unless no order of the box is left to name: then as before.
		if ( empty( $source_orders ) ) {
			foreach ( $left_out as $oid => $pair ) {
				$source_orders[]       = $pair[0];
				$source_items[ $oid ] = $pair[1];
			}
		}
		if ( empty( $source_orders ) ) {
			return;
		}

		$to = $primary_order->get_billing_email();
		if ( empty( $to ) ) {
			return;
		}

		$numbers_phrase = self::format_order_numbers( $source_orders );
		$verb           = self::status_verb_phrase( $new_status );
		$subject        = sprintf(
			/* translators: 1: comma-joined order numbers (e.g. "#34159 and #34168"), 2: status verb phrase ("have shipped", "are out for delivery") */
			__( 'Items from your orders %1$s %2$s!', 'fishotel' ),
			$numbers_phrase,
			$verb
		);

		$body = self::render_body( $primary_order, $source_orders, $shipment, $new_status, $numbers_phrase, $verb, $source_items );

		wp_mail(
			$to,
			$subject,
			$body,
			[ 'Content-Type: text/html; charset=UTF-8' ]
		);
	}

	/**
	 * "Items from your orders <X> <verb>!" — natural-language join.
	 *  1 order:  "#A"  (callers usually skip this since count<=1 short-circuits)
	 *  2 orders: "#A and #B"
	 *  3+ :      "#A, #B, and #C"
	 *
	 * @param WC_Order[] $orders
	 */
	private static function format_order_numbers( array $orders ) {
		$labels = array_map( static function ( WC_Order $o ) {
			return '#' . $o->get_order_number();
		}, $orders );
		$count = count( $labels );
		if ( 1 === $count ) {
			return $labels[0];
		}
		if ( 2 === $count ) {
			/* translators: 1: order #A, 2: order #B — joiner for two-order list */
			return sprintf( __( '%1$s and %2$s', 'fishotel' ), $labels[0], $labels[1] );
		}
		$last = array_pop( $labels );
		/* translators: 1: comma-joined order numbers, 2: final order number — Oxford-comma join */
		return sprintf( __( '%1$s, and %2$s', 'fishotel' ), implode( ', ', $labels ), $last );
	}

	private static function status_verb_phrase( $status ) {
		$status = strtolower( str_replace( [ '-', ' ' ], '_', (string) $status ) );
		switch ( $status ) {
			case 'in_transit':
			case 'shipped':
				return __( 'have shipped', 'fishotel' );
			case 'out_for_delivery':
				return __( 'are out for delivery', 'fishotel' );
			case 'delivered':
				return __( 'have been delivered', 'fishotel' );
			default:
				return __( 'have a shipment update', 'fishotel' );
		}
	}

	/**
	 * Call a ShipTracker static render helper if available, capturing both
	 * its return value and any echoed output. Used so we work whether the
	 * helper echoes or returns its HTML.
	 *
	 * @return string '' when the method isn't callable.
	 */
	private static function call_fst_render( $method, array $args ) {
		if ( ! class_exists( 'FST_Email' ) || ! method_exists( 'FST_Email', $method ) ) {
			return '';
		}
		ob_start();
		try {
			$ret = call_user_func_array( [ 'FST_Email', $method ], $args );
		} catch ( \Throwable $e ) {
			ob_end_clean();
			return '';
		}
		$echoed = ob_get_clean();
		if ( is_string( $ret ) && '' !== $ret ) {
			return $ret;
		}
		return is_string( $echoed ) ? $echoed : '';
	}

	/**
	 * @param array<int,WC_Order_Item[]> $source_items Items in THIS box per source order id
	 *                                                 (from items_in_shipment); a missing
	 *                                                 entry renders every item.
	 */
	private static function render_body( WC_Order $primary_order, array $source_orders, $shipment, $new_status, $numbers_phrase, $verb, array $source_items = [] ) {
		$first_name = (string) $primary_order->get_billing_first_name();
		$carrier    = isset( $shipment->carrier ) ? strtoupper( (string) $shipment->carrier ) : '';
		$tracking   = isset( $shipment->tracking_number ) ? (string) $shipment->tracking_number : '';
		$track_url  = class_exists( 'FisHotel_Shipments_Metabox' )
			? FisHotel_Shipments_Metabox::get_tracking_url( $shipment )
			: '#';

		// FST_Email::render_progress_bar() takes the STATUS STRING, not the
		// shipment row — passing the object threw a TypeError on PHP 8 (caught
		// in call_fst_render) so the bar silently never rendered.
		$bar_status = '' !== (string) $new_status
			? (string) $new_status
			: ( isset( $shipment->status ) ? (string) $shipment->status : '' );
		$progress   = self::call_fst_render( 'render_progress_bar', [ $bar_status ] );

		ob_start();
		?>
		<div style="font-family: 'Playfair Display', Georgia, serif; max-width: 600px; margin: 0 auto; padding: 24px; color: #2b2b2b;">
			<h2 style="margin: 0 0 12px; font-size: 22px;">
				<?php
				printf(
					/* translators: 1: customer first name */
					esc_html__( 'Hi %s,', 'fishotel' ),
					esc_html( '' !== $first_name ? $first_name : __( 'there', 'fishotel' ) )
				);
				?>
			</h2>
			<p style="font-size: 16px; line-height: 1.45; margin: 0 0 16px;">
				<?php
				printf(
					/* translators: 1: "#X and #Y" phrase, 2: "have shipped" / "are out for delivery" / etc */
					esc_html__( 'Items from your orders %1$s %2$s — combined into one shipment.', 'fishotel' ),
					esc_html( $numbers_phrase ),
					esc_html( $verb )
				);
				?>
			</p>

			<?php if ( '' !== $progress ) : ?>
				<div style="margin: 20px 0;"><?php echo $progress; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — ShipTracker-rendered HTML ?></div>
			<?php endif; ?>

			<div style="background: rgba(212,165,116,0.10); border-left: 4px solid #d4a574; padding: 14px 18px; margin: 16px 0;">
				<div style="font-size: 11px; letter-spacing: 0.22em; text-transform: uppercase; color: #d4a574; margin-bottom: 4px;">
					<?php esc_html_e( 'Tracking', 'fishotel' ); ?>
				</div>
				<div style="font-size: 16px;">
					<?php if ( '' !== $carrier ) : ?>
						<strong><?php echo esc_html( $carrier ); ?></strong> &middot;
					<?php endif; ?>
					<?php if ( '#' !== $track_url && '' !== $track_url ) : ?>
						<a href="<?php echo esc_url( $track_url ); ?>" style="color: #2b2b2b;"><?php echo esc_html( $tracking ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $tracking ); ?>
					<?php endif; ?>
				</div>
			</div>

			<?php foreach ( $source_orders as $src ) :
				// Only the items in this box (partial shipments), not every
				// item on the order — matches the per-source ShipTracker email
				// this consolidated one replaces.
				$box_items = isset( $source_items[ $src->get_id() ] )
					? $source_items[ $src->get_id() ]
					: $src->get_items( 'line_item' );
				$summary   = self::call_fst_render( 'render_order_summary', [ $src, $box_items ] );
			?>
				<div style="margin-top: 18px;">
					<h3 style="margin: 0 0 8px; font-size: 16px;">
						<?php
						printf(
							/* translators: %s order number */
							esc_html__( 'Order #%s', 'fishotel' ),
							esc_html( $src->get_order_number() )
						);
						?>
					</h3>
					<?php if ( '' !== $summary ) : ?>
						<?php echo $summary; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — ShipTracker-rendered HTML ?>
					<?php else : ?>
						<ul style="margin: 0; padding-left: 20px;">
							<?php foreach ( $box_items as $item ) : ?>
								<li style="margin: 2px 0;"><?php echo esc_html( $item->get_name() ); ?> &times; <?php echo esc_html( (string) $item->get_quantity() ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>

			<p style="margin-top: 24px; font-size: 13px; color: #666;">
				<?php esc_html_e( 'Questions about your shipment? Reply to this email or visit your account on fishotel.com.', 'fishotel' ); ?>
			</p>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
