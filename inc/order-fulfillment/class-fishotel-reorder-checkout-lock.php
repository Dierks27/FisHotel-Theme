<?php
/**
 * FisHotel Re-Order Checkout Lock — Piece 2a.
 *
 * When a logged-in repeat customer already has an open unshipped order
 * (v1.34.1: a logged-in customer only — a visitor who is not logged in has
 * no open order here), the new checkout must ship to the
 * SAME destination so the order auto-combines (FisHotel_Fulfillment) and
 * piggybacks on the existing shipping charge (FisHotel_Checkout_Reuse,
 * Piece 2b). This module locks the destination at the source:
 *
 *   - Primes the checkout session shipping address to the open order's
 *     destination, so the very first rate calc / order review already
 *     shows $0 (the reuse zeroing keys off the destination match).
 *   - Forces the native shipping fields to the open order's address and
 *     renders them read-only + hidden, replaced by a friendly summary card
 *     with the inherited destination, delivery date, and the "change it in
 *     My Account" notice. The delivery date is inherited_delivery_day(): the
 *     day the customer's box will keep once this order has joined it. A day
 *     that has passed is not shown and not claimed; the customer picks one.
 *   - Stamps the open order's shipping address onto the saved order in
 *     woocommerce_checkout_create_order — the authoritative guarantee that
 *     holds regardless of what the form posts.
 *
 * Billing stays editable; only the shipping destination is locked. The
 * source of truth for address changes is My Account → Addresses, which
 * propagates to open orders (Piece 3).
 *
 * Kill switch: define FISHOTEL_REORDER_CHECKOUT_LOCK_OFF (also disables the
 * free-shipping piggyback in FisHotel_Checkout_Reuse and, in the Batch
 * Plugin, the checkout date lock).
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

class FisHotel_Reorder_Checkout_Lock {

	/** Shipping field keys we force + lock. */
	const SHIPPING_KEYS = [
		'shipping_first_name',
		'shipping_last_name',
		'shipping_company',
		'shipping_country',
		'shipping_address_1',
		'shipping_address_2',
		'shipping_city',
		'shipping_state',
		'shipping_postcode',
	];

	public static function init() {
		// Force the shipping package destination to the open order's address so
		// the rate calc (and the reuse zeroing in FisHotel_Checkout_Reuse) ships
		// to — and matches on — that destination. Priority 9 so it runs before
		// FisHotel_Checkout_Reuse::tag_packages (10) reads the destination.
		//
		// This replaces an earlier woocommerce_checkout_init session-prime that
		// (a) ran AFTER WC had already built packages + pulled rates for the
		// request, so woocommerce_package_rates never saw it, and (b) called
		// WC()->customer->save(), which for a logged-in customer would overwrite
		// their saved profile address. Filtering the package destination needs
		// neither correct timing nor any customer mutation.
		add_filter( 'woocommerce_cart_shipping_packages', [ __CLASS__, 'force_package_destination' ], 9 );
		// Treat shipping separately from billing so a hold-for-pickup address
		// (different from billing) is preserved through save.
		add_filter( 'woocommerce_ship_to_different_address_checked', [ __CLASS__, 'force_ship_to_different' ] );
		// Force + lock the shipping field values.
		add_filter( 'woocommerce_checkout_get_value', [ __CLASS__, 'force_field_value' ], 20, 2 );
		add_filter( 'woocommerce_checkout_fields', [ __CLASS__, 'lock_shipping_fields' ], 20 );
		// Read-only summary card at the top of the customer-details column.
		add_action( 'woocommerce_checkout_before_customer_details', [ __CLASS__, 'render_summary_card' ] );
		// Authoritative guarantee: stamp the open order's shipping address onto
		// the new order no matter what posted.
		add_action( 'woocommerce_checkout_create_order', [ __CLASS__, 'enforce_order_shipping' ], 20, 2 );
		// v1.36.0: a page drawn while the box was open, submitted after it closed,
		// is refused and drawn again (before Batch Manager's day check at 10).
		add_action( 'woocommerce_checkout_process', [ __CLASS__, 'refuse_when_box_changed' ], 5 );
		// Body class + themed styling for the lock UI.
		add_filter( 'body_class', [ __CLASS__, 'body_class' ] );
		add_action( 'wp_head', [ __CLASS__, 'lock_css' ] );
	}

	/** True when the checkout lock is switched off. */
	public static function disabled() {
		return defined( 'FISHOTEL_REORDER_CHECKOUT_LOCK_OFF' ) && FISHOTEL_REORDER_CHECKOUT_LOCK_OFF;
	}

	/**
	 * The logged-in customer's anchor order (their most recent open unshipped
	 * order), cached per request by account id.
	 *
	 * Null for every visitor who is not logged in (v1.34.1): an open order
	 * is looked up for the logged-in account only. Everything this class prints or forces — the
	 * card, the shipping boxes, the package address, the address stamped on
	 * the new order — and everything FisHotel_Checkout_Reuse, the Batch
	 * plugin's delivery-day lock and the Misc plugin's sticker letter read
	 * through this method follow from that one answer.
	 *
	 * @return WC_Order|null
	 */
	public static function anchor_order() {
		if ( self::disabled()
			|| ! function_exists( 'WC' ) || ! WC() || ! WC()->customer
			|| ! function_exists( 'fishotel_reorder_customer_id' )
			|| ! function_exists( 'fishotel_get_open_unshipped_order_for_customer' ) ) {
			return null;
		}
		$customer_id = fishotel_reorder_customer_id();
		if ( $customer_id <= 0 ) {
			return null;
		}
		// A cart with nothing to put in a box (gift cards only, or other items
		// that are not shipped — fishotel_cart_has_nothing_to_ship()) ships with
		// no order: no card, no forced address, no inherited day (v1.36.0).
		if ( function_exists( 'fishotel_cart_has_nothing_to_ship' ) && fishotel_cart_has_nothing_to_ship() ) {
			return null;
		}

		if ( array_key_exists( $customer_id, self::$anchors ) ) {
			return self::$anchors[ $customer_id ];
		}
		// v1.36.0: an open order whose box ships too soon for this cart (24
		// hours of notice for live fish) is passed over; see too_soon_order().
		self::$anchors[ $customer_id ] = fishotel_get_open_unshipped_order_for_customer( $customer_id, self::cart_fish() );
		return self::$anchors[ $customer_id ];
	}

	/** True when the cart holds a live fish (fishotel_new_order_holds_fish()); null with an older helper file. */
	private static function cart_fish() {
		return function_exists( 'fishotel_new_order_holds_fish' ) ? fishotel_new_order_holds_fish() : null;
	}

	/**
	 * The logged-in customer's open order this checkout would have used, when
	 * it ships too soon to add this cart to and no other open order takes
	 * it (v1.36.0) — for the one line at the checkout. Null otherwise, and
	 * always for a visitor who is not logged in.
	 *
	 * @return WC_Order|null
	 */
	public static function too_soon_order() {
		if ( self::anchor_order() instanceof WC_Order || self::disabled()
			|| ! function_exists( 'fishotel_reorder_customer_id' ) || ! function_exists( 'fishotel_open_order_too_soon_for_new_order' ) ) {
			return null;
		}
		$customer_id = fishotel_reorder_customer_id();
		if ( $customer_id <= 0 ) {
			return null;
		}
		$fish = self::cart_fish();
		return null === $fish ? null : fishotel_open_order_too_soon_for_new_order( $customer_id, $fish );
	}

	/**
	 * "Place order" on a page drawn earlier (v1.36.0): the card posted the open
	 * order this order was to join (fishotel_joins_order). When that order no
	 * longer takes it — its box now ships too soon, or another open order is
	 * used — the order is refused with one plain line and WooCommerce draws the
	 * page again, so the customer sees the ordinary days and shipping before
	 * paying. Nothing for a visitor who is not logged in or a page without a card.
	 */
	public static function refuse_when_box_changed() {
		$posted = isset( $_POST['fishotel_joins_order'] ) ? absint( wp_unslash( $_POST['fishotel_joins_order'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checked the checkout nonce
		if ( $posted <= 0 || ! function_exists( 'fishotel_reorder_customer_id' ) || (int) fishotel_reorder_customer_id() <= 0 ) {
			return;
		}
		$anchor = self::anchor_order();
		if ( $anchor instanceof WC_Order && (int) $anchor->get_id() === $posted ) {
			return;
		}
		$was = function_exists( 'wc_get_order' ) ? wc_get_order( $posted ) : null;
		// Only the customer's own order is ever named.
		$num = ( $was instanceof WC_Order && (int) $was->get_customer_id() === (int) fishotel_reorder_customer_id() ) ? $was->get_order_number() : '';
		wc_add_notice(
			'' !== $num
				/* translators: %s = the customer's open order number */
				? sprintf( __( 'Your order #%s now ships too soon to add to, so this order ships on its own. Please check the delivery day and shipping, then place your order again.', 'fishotel' ), $num )
				: __( 'Your other order now ships too soon to add to, so this order ships on its own. Please check the delivery day and shipping, then place your order again.', 'fishotel' ),
			'error'
		);
		if ( function_exists( 'WC' ) && WC() && isset( WC()->session ) && WC()->session ) {
			WC()->session->set( 'reload_checkout', true );
		}
	}

	/** The anchor found for each account id, kept for the length of one request. */
	private static $anchors = [];

	/** The day handed over for each account id, kept for the length of one request. */
	private static $days = [];

	/**
	 * The delivery day this checkout takes from the customer's open order:
	 * the day the box will keep once the new order has joined it
	 * (FisHotel_Fulfillment::day_for_next_order()). Shown on the card, and
	 * read by the Batch plugin for the order form's hidden day field and its
	 * validators — one answer, so the day the customer reads before paying
	 * is the day that is saved, e-mailed and kept by the box.
	 *
	 * '' when there is no open order, when it has no day, or when its day has
	 * passed: the customer then picks a day on the ordinary picker.
	 *
	 * @return string YYYY-MM-DD or ''.
	 */
	public static function inherited_delivery_day() {
		$order = self::anchor_order();
		if ( ! $order instanceof WC_Order ) {
			return '';
		}
		$customer_id = (int) fishotel_reorder_customer_id();
		if ( array_key_exists( $customer_id, self::$days ) ) {
			return self::$days[ $customer_id ];
		}
		if ( class_exists( 'FisHotel_Fulfillment' ) && method_exists( 'FisHotel_Fulfillment', 'day_for_next_order' ) ) {
			$day = (string) FisHotel_Fulfillment::day_for_next_order( $order, self::cart_fish() );
		} else {
			$day = function_exists( 'fishotel_get_effective_delivery_date' ) ? (string) fishotel_get_effective_delivery_date( $order ) : '';
		}
		if ( function_exists( 'fishotel_day_has_passed' ) && fishotel_day_has_passed( $day ) ) {
			$day = '';
		}
		self::$days[ $customer_id ] = $day;
		return $day;
	}

	/**
	 * Forget what this request has looked up. A page load never needs it (it
	 * asks once and is over); something that outlives one checkout — a
	 * command-line run, a test walking several orders — calls it between them.
	 */
	public static function forget() {
		self::$anchors = [];
		self::$days    = [];
	}

	/**
	 * The anchor order's shipping destination as an address array. Falls back
	 * to billing when the order carried no shipping address (shipped to
	 * billing), mirroring the auto-combine ship_hash fallback.
	 *
	 * @return array<string,string>
	 */
	private static function anchor_shipping( WC_Order $order ) {
		$ship     = $order->get_address( 'shipping' );
		$combined = trim( (string) ( $ship['address_1'] ?? '' ) . ( $ship['city'] ?? '' ) . ( $ship['postcode'] ?? '' ) );
		if ( '' !== $combined ) {
			return $ship;
		}
		$bill = $order->get_address( 'billing' );
		unset( $bill['email'], $bill['phone'] ); // shipping carries no email.
		return $bill;
	}

	/** Only act on cart/checkout requests (incl. their AJAX recalcs). */
	private static function in_cart_or_checkout_context() {
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return true;
		}
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return true;
		}
		if ( defined( 'WOOCOMMERCE_CHECKOUT' ) && WOOCOMMERCE_CHECKOUT ) {
			return true;
		}
		if ( defined( 'WOOCOMMERCE_CART' ) && WOOCOMMERCE_CART ) {
			return true;
		}
		return false;
	}

	/**
	 * Rewrite every shipping package's destination to the open order's address.
	 * This is what makes the new order calculate rates to — and match on — the
	 * locked destination, so FisHotel_Checkout_Reuse zeros the shipping. No
	 * WC()->customer mutation, so the customer's saved profile is untouched.
	 *
	 * @param array $packages
	 * @return array
	 */
	public static function force_package_destination( $packages ) {
		if ( ! self::in_cart_or_checkout_context() ) {
			return $packages;
		}
		$order = self::anchor_order();
		if ( ! $order instanceof WC_Order ) {
			return $packages;
		}
		$ship = self::anchor_shipping( $order );
		$dest = [
			'country'   => (string) ( $ship['country'] ?? '' ),
			'state'     => (string) ( $ship['state'] ?? '' ),
			'postcode'  => (string) ( $ship['postcode'] ?? '' ),
			'city'      => (string) ( $ship['city'] ?? '' ),
			'address'   => (string) ( $ship['address_1'] ?? '' ),
			'address_1' => (string) ( $ship['address_1'] ?? '' ),
			'address_2' => (string) ( $ship['address_2'] ?? '' ),
		];
		foreach ( $packages as $i => $package ) {
			$packages[ $i ]['destination'] = $dest;
		}
		return $packages;
	}

	/** Force "ship to a different address" on so shipping saves independently. */
	public static function force_ship_to_different( $checked ) {
		return self::anchor_order() instanceof WC_Order ? true : $checked;
	}

	/** Force locked shipping field values from the anchor order. */
	public static function force_field_value( $value, $input ) {
		if ( ! in_array( $input, self::SHIPPING_KEYS, true ) ) {
			return $value;
		}
		$order = self::anchor_order();
		if ( ! $order instanceof WC_Order ) {
			return $value;
		}
		$ship  = self::anchor_shipping( $order );
		$field = substr( $input, strlen( 'shipping_' ) ); // e.g. 'address_1'.
		return array_key_exists( $field, $ship ) ? $ship[ $field ] : $value;
	}

	/** Mark the shipping fields read-only (UX backup to the CSS hide). */
	public static function lock_shipping_fields( $fields ) {
		if ( ! self::anchor_order() instanceof WC_Order ) {
			return $fields;
		}
		if ( empty( $fields['shipping'] ) || ! is_array( $fields['shipping'] ) ) {
			return $fields;
		}
		foreach ( $fields['shipping'] as $key => &$field ) {
			$field['custom_attributes'] = isset( $field['custom_attributes'] ) && is_array( $field['custom_attributes'] )
				? $field['custom_attributes']
				: [];
			$field['custom_attributes']['readonly'] = 'readonly';
			$field['custom_attributes']['tabindex'] = '-1';
			$field['class']                         = array_merge(
				isset( $field['class'] ) ? (array) $field['class'] : [],
				[ 'fh-reorder-locked-field' ]
			);
		}
		unset( $field );
		return $fields;
	}

	/** Authoritatively stamp the anchor's shipping address onto the new order. */
	public static function enforce_order_shipping( $order, $data ) {
		$anchor = self::anchor_order();
		if ( ! $anchor instanceof WC_Order || ! $order instanceof WC_Order ) {
			return;
		}
		$ship = self::anchor_shipping( $anchor );
		foreach ( [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ] as $k ) {
			if ( ! array_key_exists( $k, $ship ) ) {
				continue;
			}
			$setter = "set_shipping_{$k}";
			if ( method_exists( $order, $setter ) ) {
				$order->{$setter}( (string) $ship[ $k ] );
			}
		}
	}

	/** Add a body class on checkout when the lock is active (drives the CSS). */
	public static function body_class( $classes ) {
		if ( function_exists( 'is_checkout' ) && is_checkout() && self::anchor_order() instanceof WC_Order ) {
			$classes[] = 'fh-reorder-checkout-locked';
		}
		return $classes;
	}

	/** The unified read-only summary card (notice + destination + date). */
	public static function render_summary_card() {
		$order = self::anchor_order();
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$ship = self::anchor_shipping( $order );
		$num  = $order->get_order_number();
		// One order number on the page: when the shipping line names the open
		// order this cart rides with (FisHotel_Checkout_Reuse), the card names
		// that same order. Both go to the address shown here.
		if ( class_exists( 'FisHotel_Checkout_Reuse' ) && method_exists( 'FisHotel_Checkout_Reuse', 'host_order_for_cart' ) ) {
			$host = FisHotel_Checkout_Reuse::host_order_for_cart();
			if ( $host instanceof WC_Order ) {
				$num = $host->get_order_number();
			}
		}
		$name = trim( (string) ( $ship['first_name'] ?? '' ) . ' ' . (string) ( $ship['last_name'] ?? '' ) );

		$line2 = trim( implode( ', ', array_filter( [
			(string) ( $ship['city'] ?? '' ),
			trim( (string) ( $ship['state'] ?? '' ) . ' ' . (string) ( $ship['postcode'] ?? '' ) ),
		] ) ) );

		// The delivery day taken from the open order (friendly): the day the
		// box will keep. None when the open order has no day or its day has
		// passed — the customer then picks one, and the card says so by not
		// claiming a day.
		$date_label = '';
		$raw        = self::inherited_delivery_day();
		$ts         = '' !== $raw ? strtotime( $raw ) : false;
		if ( $ts ) {
			$date_label = date_i18n( 'l, F j, Y', $ts );
		}
		?>
		<div class="fh-reorder-lock" role="group" aria-label="<?php esc_attr_e( 'Re-order details locked to your open order', 'fishotel' ); ?>">
			<input type="hidden" name="fishotel_joins_order" value="<?php echo esc_attr( (string) $order->get_id() ); ?>">
			<p class="fh-reorder-lock__notice">
				<?php
				echo esc_html( sprintf(
					'' !== $date_label
						/* translators: %s = existing order number */
						? __( 'ℹ️ We are using the shipping address and delivery date from your existing order #%s. If you need to change either, please visit My Account → Addresses after checkout.', 'fishotel' )
						/* translators: %s = existing order number */
						: __( 'ℹ️ We are using the shipping address from your existing order #%s. If you need to change it, please visit My Account → Addresses after checkout.', 'fishotel' ),
					$num
				) );
				?>
			</p>
			<div class="fh-reorder-lock__grid">
				<div class="fh-reorder-lock__block">
					<span class="fh-reorder-lock__eyebrow"><?php esc_html_e( 'Shipping to', 'fishotel' ); ?></span>
					<?php if ( '' !== $name ) : ?>
						<span class="fh-reorder-lock__value"><?php echo esc_html( $name ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== (string) ( $ship['address_1'] ?? '' ) ) : ?>
						<span class="fh-reorder-lock__value"><?php echo esc_html( $ship['address_1'] ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== (string) ( $ship['address_2'] ?? '' ) ) : ?>
						<span class="fh-reorder-lock__value"><?php echo esc_html( $ship['address_2'] ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== $line2 ) : ?>
						<span class="fh-reorder-lock__value"><?php echo esc_html( $line2 ); ?></span>
					<?php endif; ?>
				</div>
				<?php if ( '' !== $date_label ) : ?>
				<div class="fh-reorder-lock__block">
					<span class="fh-reorder-lock__eyebrow"><?php esc_html_e( 'Requested delivery', 'fishotel' ); ?></span>
					<span class="fh-reorder-lock__value"><?php echo esc_html( $date_label ); ?></span>
				</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/** Hide the native shipping card + toggle when locked, and theme the card. */
	public static function lock_css() {
		if ( ! ( function_exists( 'is_checkout' ) && is_checkout() ) ) {
			return;
		}
		?>
<style id="fh-reorder-lock-css">
body.fh-reorder-checkout-locked .fh-checkout-shipping,
body.fh-reorder-checkout-locked .fh-checkout-shipping-toggle { display:none !important; }
.fh-reorder-lock{background:#0f0f0f;border:1px solid #d4a574;border-radius:6px;padding:16px 18px;margin:0 0 20px;color:#EDE0C0;}
.fh-reorder-lock__notice{margin:0 0 14px;font-weight:600;line-height:1.5;color:#EDE0C0;}
.fh-reorder-lock__grid{display:flex;flex-wrap:wrap;gap:20px 40px;}
.fh-reorder-lock__block{display:flex;flex-direction:column;gap:2px;}
.fh-reorder-lock__eyebrow{font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:#a8895f;margin-bottom:4px;}
.fh-reorder-lock__value{color:#d4a574;font-weight:600;}
</style>
		<?php
	}
}
