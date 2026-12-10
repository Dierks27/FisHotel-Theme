<?php
/**
 * FisHotel Re-Order Helpers.
 *
 * Shared detection used by the checkout shipping-address lock (Piece 2a,
 * FisHotel_Reorder_Checkout_Lock), the free-shipping piggyback (Piece 2b,
 * FisHotel_Checkout_Reuse), the My Account address propagation (Piece 3,
 * FisHotel_Address_Propagation), and the Batch Plugin's checkout date lock
 * (Piece 1, applied separately in that repo).
 *
 * One conceptual question — "does this customer have an open order still in
 * flight?" — asked from several invocation points: checkout render, package
 * rate calculation, and My Account address save.
 *
 * Who "this customer" is (v1.34.1): the logged-in account, and nobody else.
 * An e-mail address typed into a form proves nothing, so the look-ups below
 * answer for a customer account id only. Asked with anything else (an
 * e-mail address, 0, nothing) they find no order. A visitor who is not
 * logged in therefore has no open order as far as the checkout is concerned:
 * no card, no forced address, no $0 shipping, no inherited delivery day.
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

/**
 * The customer the checkout may look an open order up for: the account id
 * of the logged-in customer, 0 for a visitor who is not logged in. The ONE
 * place the re-order lock, the $0 shipping rule and the Batch plugin's
 * delivery-day lock learn who is asking.
 *
 * @return int
 */
function fishotel_reorder_customer_id() {
	if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
		return 0;
	}
	return function_exists( 'get_current_user_id' ) ? max( 0, (int) get_current_user_id() ) : 0;
}

/*
 * ── Nothing to put in a box (v1.36.0) ──
 *
 * THE rule for what goes in a combined box. Every door into a box asks it:
 * the checkout's card and delivery day (FisHotel_Reorder_Checkout_Lock::
 * anchor_order()), the $0.00 shipping line (FisHotel_Checkout_Reuse), the
 * open orders a new one may ship with (fishotel_open_order_is_unshipped()),
 * combining after payment and the pay page's day (FisHotel_Fulfillment),
 * Scan Combinable, Force combine, the order screen's Combine, making a box
 * and adding to one, the copy of an order's lines onto the box and the
 * box's total. Batch Manager's pick list asks fishotel_line_ships_in_box()
 * too, so a gift card is never on it.
 *
 * A line has nothing to put in a box when:
 *   - its product is a gift card (the gift card plugin's product meta
 *     _gift_card = 'yes', the flag inc/card-price.php already reads; for a
 *     choice of a variable product, on its parent product) — it
 *     is delivered by e-mail, whatever the Virtual tick box says;
 *   - its product needs no shipping (WooCommerce's Virtual tick box: the
 *     same answer WC()->cart->needs_shipping() gives);
 *   - staff marked the line "N/A — never ships" (_fishotel_line_status =
 *     'na', the meaning Batch Manager's pick list already gives it).
 * A line with no product of its own (an invoice's fish, a deleted product)
 * ships, as before, and so does a customer's invoice even when its product
 * has the Virtual tick. Lines drop-shipped by EverythingAquatic and sticker
 * lines are not covered here: they keep their own handling.
 */

/**
 * True when the product is a gift card of the gift card plugin.
 *
 * @param mixed $product
 * @return bool
 */
function fishotel_product_is_gift_card( $product ) {
	if ( ! is_object( $product ) || ! method_exists( $product, 'get_meta' ) ) {
		return false;
	}
	if ( 'yes' === (string) $product->get_meta( '_gift_card' ) ) {
		return true;
	}
	// A gift card sold with choices: the flag is on the parent product, the
	// one the product page reads (woocommerce/single-product.php); a choice
	// (variation) does not carry it itself.
	$parent_id = method_exists( $product, 'get_parent_id' ) ? (int) $product->get_parent_id() : 0;
	if ( $parent_id > 0 && function_exists( 'wc_get_product' ) ) {
		$parent = wc_get_product( $parent_id );
		return is_object( $parent ) && method_exists( $parent, 'get_meta' ) && 'yes' === (string) $parent->get_meta( '_gift_card' );
	}
	return false;
}

/**
 * True when a product goes in a box: not a gift card, and it needs shipping.
 * Anything that is not a product (none, deleted) ships, as before.
 *
 * @param mixed $product
 * @return bool
 */
function fishotel_product_ships_in_box( $product ) {
	if ( ! is_object( $product ) ) {
		return true;
	}
	if ( fishotel_product_is_gift_card( $product ) ) {
		return false;
	}
	if ( ! method_exists( $product, 'needs_shipping' ) || $product->needs_shipping() ) {
		return true;
	}
	// The Virtual tick on a customer's Invoice product does not make its fish
	// virtual: an invoice always ships (FisHotel_Invoice_Lines' own test).
	return class_exists( 'FisHotel_Invoice_Lines' ) && function_exists( 'get_the_terms' ) && method_exists( $product, 'get_name' )
		&& FisHotel_Invoice_Lines::is_invoice_product( $product );
}

/**
 * True when an order line goes in a box (see the rule above).
 *
 * @param mixed $item An order line (WC_Order_Item_Product).
 * @return bool
 */
function fishotel_line_ships_in_box( $item ) {
	if ( ! is_object( $item ) ) {
		return false;
	}
	if ( method_exists( $item, 'get_meta' ) ) {
		if ( 'na' === (string) $item->get_meta( '_fishotel_line_status' ) ) {
			return false;
		}
		// A customer's invoice (its fish itemised, or its snapshot kept on the
		// line) always ships, whatever its product's Virtual tick says.
		if ( '' !== (string) $item->get_meta( '_fh_invoice_fish' ) || '' !== (string) $item->get_meta( '_fh_invoice_lines' ) ) {
			return true;
		}
	}
	$product = method_exists( $item, 'get_product' ) ? $item->get_product() : null;
	return fishotel_product_ships_in_box( $product );
}

/**
 * True when an order has product lines and none of them goes in a box —
 * only gift cards or other items that are not shipped. Such an order never
 * joins a combined box. An order with no product lines is not called that
 * (nothing is decided for it here).
 *
 * @param mixed $order
 * @return bool
 */
function fishotel_order_has_nothing_to_ship( $order ) {
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_items' ) ) {
		return false;
	}
	$items = $order->get_items( 'line_item' );
	if ( empty( $items ) ) {
		return false;
	}
	foreach ( $items as $item ) {
		if ( fishotel_line_ships_in_box( $item ) ) {
			return false;
		}
	}
	return true;
}

/**
 * True when the cart has lines and none of them goes in a box. Without a
 * readable cart the answer is false: everything then behaves as before.
 *
 * @return bool
 */
function fishotel_cart_has_nothing_to_ship() {
	if ( ! function_exists( 'WC' ) || ! WC() || ! isset( WC()->cart ) || ! is_object( WC()->cart ) || ! method_exists( WC()->cart, 'get_cart' ) ) {
		return false;
	}
	$lines = (array) WC()->cart->get_cart();
	if ( empty( $lines ) ) {
		return false;
	}
	foreach ( $lines as $line ) {
		$product = is_array( $line ) && isset( $line['data'] ) ? $line['data'] : null;
		if ( fishotel_product_ships_in_box( $product ) ) {
			return false;
		}
	}
	return true;
}

/**
 * The customer's most recent open, unshipped order — or null when none.
 *
 * Pass the customer's account id. Anything else finds no order (see the
 * note at the top of this file).
 *
 * Considers wc-processing and wc-on-hold orders. Excludes fulfillment
 * entities (_fishotel_is_fulfillment = '1'), orders whose every line item
 * is already shipped (_fishotel_line_status = 'shipped'), orders that
 * already have a ShipTracker shipment row (a box is in motion), orders in a
 * combined box that can take no more orders (closed, fully packed or gone),
 * and local pickups (v1.33.0: the customer collects them — there is no box
 * to ride in). An order in a combined box that is still open does count:
 * the next order joins that box.
 *
 * It is the newest order that can still take another one. An order that
 * cannot (its box has left, every line is packed) is passed over, exactly
 * as the $0 shipping rule and the payment step pass it over
 * (fishotel_get_open_unshipped_orders_for_customer()): the card, the
 * shipping line and the box are then decided from the same orders.
 *
 * @param int       $customer_id_or_email The customer's account id (the name is kept for callers written before v1.34.1).
 * @param bool|null $new_order_fish       v1.36.0: asked for a new order — true when it holds a live fish —
 *                                        an open order whose box ships too soon for it is passed over
 *                                        (fishotel_open_order_takes_new_order()); null = not asked.
 * @return WC_Order|null
 */
function fishotel_get_open_unshipped_order_for_customer( $customer_id_or_email, $new_order_fish = null ) {
	foreach ( fishotel_open_order_candidates( $customer_id_or_email, 10 ) as $order ) {
		if ( function_exists( 'fishotel_theme_is_pickup_order' ) && fishotel_theme_is_pickup_order( $order ) ) {
			continue;
		}
		if ( ! fishotel_open_order_is_unshipped( $order ) ) {
			continue;
		}
		// v1.36.0: asked for a new order ($new_order_fish true/false), an open
		// order whose box ships too soon for it is passed over; the next open
		// order that still gives the notice is the one used.
		if ( null !== $new_order_fish && ! fishotel_open_order_takes_new_order( $order, (bool) $new_order_fish ) ) {
			continue;
		}
		return $order;
	}
	return null;
}

/*
 * ── An order joins a box only while the box is open to it (v1.36.0) ──
 *
 * The rule itself (24 hours of notice before the box's ship day for an
 * order with live fish, the start of the ship day for any other order) lives
 * in Batch Manager 10.41: FisHotel_Delivery_Rules::FISH_NOTICE_HOURS and
 * fishotel_delivery_day_open_to(). Every place in the theme that puts a new
 * order with an open order or box asks fishotel_open_order_takes_new_order():
 * the checkout's card and delivery day (FisHotel_Reorder_Checkout_Lock::
 * anchor_order()), the $0.00 shipping line and its notice
 * (FisHotel_Checkout_Reuse), and the combining after payment and the pay
 * page's day (FisHotel_Fulfillment::join_plan()). Staff combining by hand is
 * not asked.
 */

/**
 * True when the new order holds a live fish. $order = the new order (at the
 * payment, on the pay page); null = what is in the cart now (the checkout).
 * Batch Manager's fish categories (quarantined fish, inverts, invoices) or
 * an item that ships overnight: either is enough.
 *
 * @param WC_Order|null $order
 * @return bool
 */
function fishotel_new_order_holds_fish( $order = null ) {
	if ( $order instanceof WC_Order ) {
		if ( is_callable( [ 'FisHotel_Delivery_Rules', 'order_holds_fish' ] ) && FisHotel_Delivery_Rules::order_holds_fish( $order ) ) {
			return true;
		}
		return class_exists( 'FisHotel_Checkout_Reuse' ) && FisHotel_Checkout_Reuse::order_can_host_overnight( $order );
	}
	if ( is_callable( [ 'FisHotel_Delivery_Rules', 'cart_holds_fish' ] ) && FisHotel_Delivery_Rules::cart_holds_fish() ) {
		return true;
	}
	return class_exists( 'FisHotel_Checkout_Reuse' ) && FisHotel_Checkout_Reuse::cart_requires_overnight();
}

/**
 * The delivery day a new order would ship on with this open order: its
 * combined box's day when it is in one and the box has a day, else its
 * own. '' when none.
 *
 * @param WC_Order $order
 * @return string
 */
function fishotel_open_order_box_day( WC_Order $order ) {
	$box_id = fishotel_order_box_id( $order );
	if ( $box_id > 0 && function_exists( 'wc_get_order' ) ) {
		$box = wc_get_order( $box_id );
		if ( $box instanceof WC_Order ) {
			$day = (string) $box->get_meta( '_fishotel_shipping_date' );
			if ( '' !== $day ) {
				return $day;
			}
			// A box with no day of its own: the open order's day is the one to count from.
		}
	}
	if ( function_exists( 'fishotel_get_effective_delivery_date' ) ) {
		return (string) fishotel_get_effective_delivery_date( $order );
	}
	return (string) $order->get_meta( '_fishotel_shipping_date' );
}

/**
 * THE theme's question: may a new order (with or without a live fish) still
 * go in a box with this delivery day? A box ships the day before. Batch
 * Manager 10.41 answers (fishotel_delivery_day_open_to()); with an older
 * Batch Manager only the start of the ship day closes a box. A box with no
 * day has nothing to count back from and stays open, as before.
 *
 * @param string $delivery_ymd
 * @param bool   $fish
 * @return bool
 */
function fishotel_box_day_takes_new_order( $delivery_ymd, $fish ) {
	$delivery_ymd = (string) $delivery_ymd;
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $delivery_ymd ) ) {
		return true;
	}
	if ( function_exists( 'fishotel_delivery_day_open_to' ) ) {
		return (bool) fishotel_delivery_day_open_to( $delivery_ymd, (bool) $fish );
	}
	$ship = gmdate( 'Y-m-d', strtotime( $delivery_ymd . ' 00:00:00 UTC' ) - 86400 );
	return strcmp( $ship, fishotel_today_ymd() ) > 0;
}

/**
 * True when a new order may still go with this open order (in its box, or
 * into a new box with it).
 *
 * @param WC_Order $order The customer's open order.
 * @param bool     $fish  The new order holds a live fish.
 * @return bool
 */
function fishotel_open_order_takes_new_order( WC_Order $order, $fish ) {
	return fishotel_box_day_takes_new_order( fishotel_open_order_box_day( $order ), (bool) $fish );
}

/**
 * The customer's newest open order that a new order would have gone with but
 * whose box ships too soon for it — for the one line at the checkout. Null
 * when there is none, or when another open order still takes the new one.
 *
 * @param int  $customer_id
 * @param bool $fish
 * @return WC_Order|null
 */
function fishotel_open_order_too_soon_for_new_order( $customer_id, $fish ) {
	if ( fishotel_get_open_unshipped_order_for_customer( $customer_id, (bool) $fish ) instanceof WC_Order ) {
		return null;
	}
	return fishotel_get_open_unshipped_order_for_customer( $customer_id );
}

/**
 * The customer's Processing and On hold orders, newest first, unfiltered.
 *
 * Answers for a customer account id only (v1.34.1). An e-mail address is
 * not an account: it finds nothing, whoever asks.
 *
 * @param int $customer_id_or_email The customer's account id.
 * @param int $limit
 * @return WC_Order[]
 */
function fishotel_open_order_candidates( $customer_id_or_email, $limit ) {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return [];
	}
	$customer_id = ( is_int( $customer_id_or_email ) || ( is_string( $customer_id_or_email ) && ctype_digit( $customer_id_or_email ) ) )
		? (int) $customer_id_or_email
		: 0;
	if ( $customer_id <= 0 ) {
		return [];
	}

	// HPOS-safe: wc_get_orders abstracts the storage backend. Mirrors the
	// arg shape already used by FisHotel_Fulfillment::open_orders_of().
	$args = [
		'limit'       => max( 1, (int) $limit ),
		'type'        => 'shop_order',
		'status'      => [ 'wc-processing', 'wc-on-hold' ],
		'orderby'     => 'date',
		'order'       => 'DESC',
		'customer_id' => $customer_id,
	];
	$out = [];
	foreach ( (array) wc_get_orders( $args ) as $order ) {
		if ( $order instanceof WC_Order ) {
			$out[] = $order;
		}
	}
	return $out;
}

/**
 * The filters of v1.32.1: not a combined box, not fully shipped, no box out.
 * And, for an order that is already in a combined box: that box can still
 * take another order (fishotel_box_takes_orders()). The checkout and the
 * payment hook both ask here, so the customer is told "ships with your open
 * order" exactly when the paid order will be put in that box.
 *
 * @param WC_Order $order
 * @return bool
 */
function fishotel_open_order_is_unshipped( $order ) {
	// A fulfillment entity aggregates sources — it is not the customer's
	// own order, so it never anchors a checkout lock or piggyback.
	if ( '1' === (string) $order->get_meta( '_fishotel_is_fulfillment' ) ) {
		return false;
	}
	// Only gift cards or other items that are not shipped: no box leaves
	// for it, so nothing can ship with it (v1.36.0).
	if ( fishotel_order_has_nothing_to_ship( $order ) ) {
		return false;
	}
	// In a combined box that is closed, packed or gone: nothing can be added
	// to it, so this order is no longer one a new order can ship with.
	$box_id = fishotel_order_box_id( $order );
	if ( $box_id > 0 && ! fishotel_box_takes_orders( $box_id ) ) {
		return false;
	}
	// Already fully shipped → not "in flight".
	if ( fishotel_order_is_fully_shipped( $order ) ) {
		return false;
	}
	// A ShipTracker shipment row means a box has already left for this
	// order, even when the order is still wc-processing (e.g. a fully
	// refunded line keeps ShipTracker's coverage check from ever
	// auto-advancing it). Such an order must not anchor the checkout
	// lock or the $0 piggyback — nothing can ride in a box that's gone.
	return ! fishotel_order_has_shiptracker_shipment( $order );
}

/**
 * The combined box an order is in (the wrapper order's id), 0 when it is in none.
 *
 * @param WC_Order $order
 * @return int
 */
function fishotel_order_box_id( WC_Order $order ) {
	return max( 0, (int) $order->get_meta( '_fishotel_fulfilled_by_order' ) );
}

/**
 * True when a combined box can still take another order: it exists, it is
 * still open (status Fulfillment — not Shipped, Completed, Cancelled), not
 * every line in it is marked shipped ("fully packed"), and no shipment
 * covers the box itself. The same test FisHotel_Fulfillment::add_source()
 * makes on the status, asked before the customer is told anything.
 *
 * @param int|WC_Order $box The wrapper order or its id.
 * @return bool
 */
function fishotel_box_takes_orders( $box ) {
	if ( ! $box instanceof WC_Order ) {
		$box = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $box ) : null;
	}
	if ( ! $box instanceof WC_Order || '1' !== (string) $box->get_meta( '_fishotel_is_fulfillment' ) ) {
		return false;
	}
	if ( ! $box->has_status( 'fulfillment' ) ) {
		return false;
	}
	if ( fishotel_order_is_fully_shipped( $box ) ) {
		return false;
	}
	return ! fishotel_order_has_shiptracker_shipment( $box );
}

/** Today in the site's time zone, YYYY-MM-DD. */
function fishotel_today_ymd() {
	return function_exists( 'wp_date' ) ? (string) wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
}

/**
 * True when a stored delivery day (YYYY-MM-DD) is before today. Today is
 * not passed; an empty or unreadable day is not a day and has not passed.
 *
 * @param string $ymd
 * @return bool
 */
function fishotel_day_has_passed( $ymd ) {
	$ymd = (string) $ymd;
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) ) {
		return false;
	}
	return strcmp( $ymd, fishotel_today_ymd() ) < 0;
}

/**
 * True when a stored delivery day is a real day that can still happen:
 * written YYYY-MM-DD and not before today.
 *
 * @param string $ymd
 * @return bool
 */
function fishotel_day_is_ahead( $ymd ) {
	$ymd = (string) $ymd;
	return 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) && ! fishotel_day_has_passed( $ymd );
}

/**
 * True when two orders with these delivery days can share a box without
 * either customer promise being broken: the days are the same, or one of
 * them is no promise at all (no day, an unreadable day, a day that has
 * passed — such a day gives way to the other).
 *
 * @param string $a YYYY-MM-DD or ''.
 * @param string $b YYYY-MM-DD or ''.
 * @return bool
 */
function fishotel_days_agree( $a, $b ) {
	if ( ! fishotel_day_is_ahead( $a ) || ! fishotel_day_is_ahead( $b ) ) {
		return true;
	}
	return (string) $a === (string) $b;
}

/**
 * The day a box keeps when orders with these days share it: the earliest
 * day that has not passed; when every day has passed, the earliest of
 * them; '' when there is no day at all. A day that has passed never wins
 * over a day that can still happen. Text that is not a YYYY-MM-DD day is
 * not a day and is ignored.
 *
 * @param string[] $days YYYY-MM-DD strings; empty ones are ignored.
 * @return string
 */
function fishotel_day_a_box_keeps( array $days ) {
	$ahead  = [];
	$passed = [];
	foreach ( $days as $day ) {
		$day = (string) $day;
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
			continue;
		}
		if ( fishotel_day_has_passed( $day ) ) {
			$passed[] = $day;
		} else {
			$ahead[] = $day;
		}
	}
	$pick = $ahead ? $ahead : $passed;
	if ( ! $pick ) {
		return '';
	}
	sort( $pick );
	return $pick[0];
}

/**
 * All open, unshipped orders for the customer, newest first.
 *
 * Same resolution and filtering as the singular helper; used by address
 * propagation (Piece 3), where every open order is updated.
 *
 * @param int $customer_id_or_email The customer's account id.
 * @param int $limit Max orders to scan/return (default 20).
 * @return WC_Order[]
 */
function fishotel_get_open_unshipped_orders_for_customer( $customer_id_or_email, $limit = 20, $new_order_fish = null ) {
	$out = [];
	foreach ( fishotel_open_order_candidates( $customer_id_or_email, $limit ) as $order ) {
		if ( ! fishotel_open_order_is_unshipped( $order ) ) {
			continue;
		}
		// v1.36.0: for a new order (the $0.00 shipping rule), a box that ships
		// too soon for it is not one it can ride in. Address changes in My
		// Account ask without it ($new_order_fish null) and reach every open order.
		if ( null !== $new_order_fish && ! fishotel_open_order_takes_new_order( $order, (bool) $new_order_fish ) ) {
			continue;
		}
		// A local pickup (v1.33.0) is collected by the customer: no box
		// leaves for it, so it never anchors the checkout lock, never hosts
		// the $0 piggyback, never lends its date, and is not re-addressed
		// when the customer changes their address in My Account.
		if ( function_exists( 'fishotel_theme_is_pickup_order' ) && fishotel_theme_is_pickup_order( $order ) ) {
			continue;
		}
		$out[] = $order;
	}
	return $out;
}

/**
 * True when every product line on the order is marked shipped. Orders with
 * no product lines are NOT considered fully shipped.
 *
 * @param WC_Order $order
 * @return bool
 */
function fishotel_order_is_fully_shipped( WC_Order $order ) {
	$items = $order->get_items( 'line_item' );
	if ( empty( $items ) ) {
		return false;
	}
	foreach ( $items as $item ) {
		if ( 'shipped' !== (string) $item->get_meta( '_fishotel_line_status' ) ) {
			return false;
		}
	}
	return true;
}

/**
 * True when ShipTracker says this order's box has actually left — i.e.
 * nothing new can ride in it. Shared by the checkout lock / piggyback
 * (above) and FisHotel_Fulfillment::open_orders_of() (auto-combine)
 * so the three paths agree on which orders are still "in motion".
 *
 * The rule is "has everything owed shipped", NOT "any wp_fst_shipments row
 * exists". A row alone proves little:
 *   - A row with explicit line_item_ids is a partial box (an EA drop-ship
 *     med split off a fish order, for example). It only counts when the
 *     union of explicit ids across the order's rows covers every line item
 *     still owed — lines already marked shipped by the order's own
 *     _fishotel_line_status, and fully refunded lines (which never ship),
 *     are not owed.
 *   - A row with NULL/empty line_item_ids is what ShipTracker's fulfillment
 *     fan-out writes for every sibling source that has nothing in the box
 *     (ShipTracker's own coverage check gives such rows no coverage). It
 *     counts only when the order's own line status says something shipped
 *     (fishotel_order_has_shipped_line — Phase 1 meta, same reconciliation
 *     the Shipments meta box uses for legacy NULL rows).
 *
 * Guarded so the theme keeps working with the plugin deactivated (then no
 * row can exist and the answer is simply "no").
 *
 * @param WC_Order $order
 * @return bool
 */
function fishotel_order_has_shiptracker_shipment( WC_Order $order ) {
	if ( ! class_exists( 'FST_Shipment' ) || ! method_exists( 'FST_Shipment', 'get_by_order' ) ) {
		return false;
	}
	$rows = FST_Shipment::get_by_order( (int) $order->get_id() );
	if ( ! is_array( $rows ) || empty( $rows ) ) {
		return false;
	}

	$covered  = [];
	$has_null = false;
	foreach ( $rows as $row ) {
		$raw = ( is_object( $row ) && isset( $row->line_item_ids ) ) ? $row->line_item_ids : null;
		$ids = empty( $raw ) ? null : ( is_array( $raw ) ? $raw : json_decode( (string) $raw, true ) );
		if ( ! is_array( $ids ) || empty( $ids ) ) {
			$has_null = true;
			continue;
		}
		foreach ( $ids as $id ) {
			$covered[ (int) $id ] = true;
		}
	}

	if ( $has_null && fishotel_order_has_shipped_line( $order ) ) {
		return true;
	}
	if ( empty( $covered ) ) {
		return false;
	}
	foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
		$item_id = (int) $item_id;
		if ( isset( $covered[ $item_id ] ) ) {
			continue;
		}
		if ( 'shipped' === (string) $item->get_meta( '_fishotel_line_status' ) ) {
			continue;
		}
		// WC reports refunded quantities as negatives.
		if ( abs( (int) $order->get_qty_refunded_for_item( $item_id ) ) >= (int) $item->get_quantity() ) {
			continue;
		}
		return false; // Something is still owed — a box is still to come.
	}
	return true;
}

/**
 * True when at least one product line on the order has shipped — a partial
 * shipment is in motion. Used by address propagation to leave in-motion
 * orders untouched.
 *
 * @param WC_Order $order
 * @return bool
 */
function fishotel_order_has_shipped_line( WC_Order $order ) {
	foreach ( $order->get_items( 'line_item' ) as $item ) {
		if ( 'shipped' === (string) $item->get_meta( '_fishotel_line_status' ) ) {
			return true;
		}
	}
	return false;
}
