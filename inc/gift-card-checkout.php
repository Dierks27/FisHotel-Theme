<?php
/**
 * FisHotel — Gift Card ↔ PayPal (PPCP) checkout safeguards.
 *
 * Two independent protections against the "PayPal charges the pre-gift-card
 * total" double-charge (order #34494):
 *
 *  1. PRIMARY (client-side, paired with woocommerce.css + main.js): when a
 *     gift card balance is applied at checkout, the PPCP smart / express
 *     buttons are suppressed so the customer completes through the standard
 *     place-order → PayPal redirect, which builds the PayPal order from the
 *     WC order (post-gift-card total) rather than from the cart line-item
 *     breakdown (which omits the gift-card deduction — a cart-total-level
 *     adjustment that is neither a line item, coupon, nor fee, so PPCP's
 *     purchase unit never sees it and captures the full pre-gift-card sum).
 *
 *  2. DEFENSE IN DEPTH (this file): at payment completion, compare the
 *     amount PayPal actually captured against the WC order total. If they
 *     diverge beyond a rounding tolerance the order is NOT silently
 *     completed — it is placed on-hold with an explanatory admin note so a
 *     human reconciles it. This is source-agnostic: for any correctly
 *     charged order the gross capture equals the order total, so it also
 *     catches future regressions of this bug class regardless of origin.
 *
 *  3. AUTO-REVERSE (this file): WC Gift Cards debits the card at
 *     checkout_order_processed, before payment completes. When an order
 *     transitions to failed / cancelled / trash without ever reaching a
 *     paid status, we credit the debited amount back to the card so a
 *     failed payment attempt can't silently drain a customer's balance.
 *     (PPCP's card gateway itself sends PayPal the correct post-gift-card
 *     total — verified against the PPCP debug log for orders #34530 and
 *     #34536 — so the gateway is left available; this net catches only the
 *     rare transient capture/return-leg failure.)
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Rounding tolerance (major currency units) for the capture/total match.
 * Filterable so it can be relaxed per-order without a code change.
 */
function fishotel_gc_capture_tolerance( $order = null ) {
	return (float) apply_filters( 'fishotel_gc_capture_tolerance', 0.01, $order );
}

/**
 * How staff notes, logs and e-mails to staff name a gift card: "…" and the
 * last four characters of its code (v1.37.0). A code of four characters or
 * fewer gives "…" alone. The whole code stays on the customer's own Gift
 * Cards page (inc/giftcards-account.php).
 *
 * @param string $code Raw gift card code.
 * @return string Plain text; escape it where it goes into HTML.
 */
function fishotel_giftcard_code_tail( $code ) {
	$code = trim( (string) $code );
	return '…' . ( strlen( $code ) > 4 ? substr( $code, -4 ) : '' );
}

/**
 * Normalise a PPCP fee-breakdown value to a float.
 *
 * PPCP has stored these as plain floats, as `['currency_code'=>…,'value'=>…]`
 * arrays, and as Money value objects across versions — handle all three.
 *
 * @param mixed $value
 * @return float|null Null when the value can't be read as money.
 */
function fishotel_gc_money_to_float( $value ) {
	if ( is_numeric( $value ) ) {
		return (float) $value;
	}
	if ( is_array( $value ) && isset( $value['value'] ) && is_numeric( $value['value'] ) ) {
		return (float) $value['value'];
	}
	if ( is_object( $value ) ) {
		foreach ( [ 'value', 'get_value' ] as $method ) {
			if ( method_exists( $value, $method ) ) {
				$out = $value->{$method}();
				if ( is_numeric( $out ) ) {
					return (float) $out;
				}
			}
		}
	}
	return null;
}

/**
 * Best-effort read of the gross amount PayPal captured for a PPCP order.
 *
 * The customer is charged the GROSS (payout + PayPal fee); the fee is netted
 * out of the merchant payout, not the buyer's card. PPCP stores the seller
 * breakdown in `_ppcp_paypal_fees`. Extraction is intentionally defensive and
 * short-circuits to a filter override so the exact meta shape can be pinned
 * once confirmed against a live order (see PR QA).
 *
 * @param WC_Order $order
 * @return float|null Null when the captured amount can't be determined — the
 *                    caller then takes NO action, so an unreadable breakdown
 *                    never produces a false on-hold.
 */
function fishotel_gc_gateway_captured_amount( $order ) {
	$override = apply_filters( 'fishotel_gc_gateway_captured_amount', null, $order );
	if ( is_numeric( $override ) ) {
		return (float) $override;
	}

	$fees = $order->get_meta( '_ppcp_paypal_fees' );
	if ( is_string( $fees ) ) {
		$decoded = json_decode( $fees, true );
		if ( is_array( $decoded ) ) {
			$fees = $decoded;
		}
	}
	if ( ! is_array( $fees ) ) {
		return null;
	}

	// Prefer an explicit gross field when present.
	foreach ( [ 'gross', 'gross_amount', 'total', 'amount' ] as $key ) {
		if ( isset( $fees[ $key ] ) ) {
			$gross = fishotel_gc_money_to_float( $fees[ $key ] );
			if ( $gross !== null ) {
				return round( $gross, 2 );
			}
		}
	}

	// Otherwise reconstruct gross = fee + net (payout).
	$fee = null;
	foreach ( [ 'paypal_fee', 'fee', 'paypal_fees' ] as $key ) {
		if ( isset( $fees[ $key ] ) ) {
			$fee = fishotel_gc_money_to_float( $fees[ $key ] );
			if ( $fee !== null ) {
				break;
			}
		}
	}
	$net = null;
	foreach ( [ 'net', 'net_amount', 'paypal_payout', 'payout' ] as $key ) {
		if ( isset( $fees[ $key ] ) ) {
			$net = fishotel_gc_money_to_float( $fees[ $key ] );
			if ( $net !== null ) {
				break;
			}
		}
	}
	if ( $fee !== null && $net !== null ) {
		return round( $fee + $net, 2 );
	}

	return null;
}

/**
 * Completion guard — hold, don't silently complete, on a capture/total
 * mismatch. Runs on `woocommerce_payment_complete`, which fires AFTER the
 * paid status has been set and saved, so flipping to on-hold here is a clean
 * post-transition change (no mid-transition update_status re-entrancy). PPCP
 * writes its capture fee/breakdown meta synchronously before this point.
 * Idempotent via a marker meta so a later completed→… transition can't
 * re-hold a manually released order.
 *
 * @param int $order_id
 */
function fishotel_gc_guard_capture_amount( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( ! $order instanceof WC_Order ) {
		return;
	}

	// Run at most once.
	if ( $order->get_meta( '_fishotel_capture_guard_done' ) === 'yes' ) {
		return;
	}

	// Only gateways that build their own capture amount (PayPal / PPCP).
	$method = strtolower( (string) $order->get_payment_method() );
	if ( strpos( $method, 'ppcp' ) === false && strpos( $method, 'paypal' ) === false ) {
		return;
	}

	$captured = fishotel_gc_gateway_captured_amount( $order );
	if ( $captured === null ) {
		// Undeterminable — do not guess, do not false-flag. (Authorize-then-
		// capture-later flows that write the breakdown via a webhook aren't
		// covered here; the primary smart-button suppression is the guard for
		// those.)
		return;
	}

	// Mark checked now so neither hook re-evaluates (an on-hold transition
	// below must not re-enter).
	$order->update_meta_data( '_fishotel_capture_guard_done', 'yes' );
	$order->save();

	$total     = round( (float) $order->get_total(), 2 );
	$tolerance = fishotel_gc_capture_tolerance( $order );

	if ( abs( $captured - $total ) <= $tolerance ) {
		return; // Amounts reconcile — nothing to do.
	}

	$note = sprintf(
		/* translators: 1: captured amount, 2: order total, 3: difference */
		__( 'FisHotel safeguard: payment gateway captured %1$s but the order total is %2$s (difference %3$s). Order placed on-hold instead of completing so the charge can be reconciled — verify the gift-card deduction was reflected in the gateway charge before taking the order off hold. See order #34494 for the double-charge this guard protects against.', 'fishotel' ),
		wc_price( $captured ),
		wc_price( $total ),
		wc_price( round( $captured - $total, 2 ) )
	);

	// update_status persists the order (incl. the marker meta set above).
	$order->update_status( 'on-hold', $note );
}
add_action( 'woocommerce_payment_complete', 'fishotel_gc_guard_capture_amount', 999 );

/**
 * Restore gift-card balance for cards debited on this order when the order
 * transitions to a non-completing state (failed, cancelled, trash) without
 * ever reaching a paid status. WC Gift Cards debits at
 * checkout_order_processed (see the "Used" activity type), before payment
 * completes, so a payment-gateway failure leaves the card drained — the
 * plugin does not auto-reverse.
 *
 * Idempotent via an activity-row check: the plugin's own credit() call
 * synchronously inserts a `refunded` row into the activity table, so any
 * subsequent hook fire — same request or a separate PHP process — sees the
 * refund already exists and skips the card. This replaces the earlier
 * marker-meta approach, which didn't reliably persist to wp_wc_orders_meta
 * on HPOS + CPT-sync installs (observed double-crediting order #34537).
 *
 * @param int    $order_id
 * @param string $old_status
 * @param string $new_status
 */
function fishotel_gc_restore_on_payment_failure( $order_id, $old_status, $new_status ) {

	// Fast-path: in-request re-entry short-circuit. Correctness comes from
	// the SQL NOT EXISTS check below, but this saves a query on the second
	// fire when it lands in the same PHP request.
	static $handled = array();
	if ( isset( $handled[ $order_id ] ) ) {
		return;
	}

	$reversible = array( 'failed', 'cancelled', 'trash' );
	if ( ! in_array( $new_status, $reversible, true ) ) {
		return;
	}
	$order = wc_get_order( $order_id );
	if ( ! $order instanceof WC_Order ) {
		return;
	}

	// Never roll back a debit for an order that already reached a paid /
	// in-fulfillment status — the gift card genuinely paid for it.
	//
	// WHY on-hold is NOT in this list any more: on-hold is not a paid status.
	// Orders flow pending → on-hold → failed/cancelled without any capture
	// (PPCP pending/denied captures, the Batch Plugin's no-delivery-date
	// hold, a manual hold), and treating the prior on-hold as "paid" left the
	// customer's card debited. Payment is instead inferred from the order's
	// paid date or from the capture guard above having reconciled a real
	// gateway capture (it only runs on woocommerce_payment_complete).
	$was_paid = in_array( $old_status, array( 'completed', 'processing', 'fulfillment' ), true )
		|| $order->get_date_paid()
		|| 'yes' === $order->get_meta( '_fishotel_capture_guard_done' );
	if ( $was_paid ) {
		$handled[ $order_id ] = true;
		return;
	}
	if ( ! class_exists( 'WC_GC_Gift_Card' ) ) {
		return;
	}

	global $wpdb;
	$activity_table = $wpdb->prefix . 'woocommerce_gc_activity';

	// Bail quietly if the plugin's activity table isn't present.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $activity_table ) ) !== $activity_table ) {
		return;
	}

	// Only credit gift cards that were debited on this order AND have no
	// 'refunded' row yet for it. The plugin's own credit() synchronously
	// inserts a 'refunded' row, so a subsequent fire — whether same-request
	// (caught by $handled above) or a separate request (marker meta didn't
	// reliably persist to wp_wc_orders_meta on this install; observed on
	// #34537) — sees the refund exists and returns 0 rows. Self-healing.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT gc_id, SUM(amount) AS total_amount
		 FROM `{$activity_table}` a
		 WHERE object_id = %d AND type = %s
		   AND NOT EXISTS (
		     SELECT 1 FROM `{$activity_table}` r
		     WHERE r.object_id = %d
		       AND r.type = %s
		       AND r.gc_id = a.gc_id
		   )
		 GROUP BY gc_id",
		$order_id,
		'used',
		$order_id,
		'refunded'
	) );
	if ( empty( $rows ) ) {
		$handled[ $order_id ] = true;
		return;
	}

	$handled[ $order_id ] = true;

	$logger  = function_exists( 'wc_get_logger' ) ? wc_get_logger() : null;
	$context = array( 'source' => 'fishotel-gift-card' );

	foreach ( $rows as $row ) {
		$gc = new WC_GC_Gift_Card( (int) $row->gc_id );
		if ( ! $gc->get_id() ) {
			continue;
		}
		$amt = (float) $row->total_amount;
		if ( $amt <= 0 ) {
			continue;
		}
		if ( $gc->credit( $amt, $order, true ) ) {
			$order->add_order_note( sprintf(
				/* translators: 1: amount, 2: end of the gift card code, 3: old status, 4: new status */
				__( 'FisHotel safeguard: reversed $%1$s debit on gift card %2$s (order transitioned %3$s → %4$s without payment).', 'fishotel' ),
				number_format_i18n( $amt, 2 ),
				fishotel_giftcard_code_tail( $gc->get_code() ),
				$old_status,
				$new_status
			) );
			if ( $logger ) {
				$logger->warning( sprintf(
					'Reversed $%s gift-card debit on order #%d (%s → %s, code %s).',
					number_format_i18n( $amt, 2 ),
					$order_id,
					$old_status,
					$new_status,
					fishotel_giftcard_code_tail( $gc->get_code() )
				), $context );
			}
		}
	}
}
add_action( 'woocommerce_order_status_changed', 'fishotel_gc_restore_on_payment_failure', 20, 3 );
