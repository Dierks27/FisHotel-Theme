<?php
/**
 * FisHotel — Checkout Form Template
 *
 * Two-column "Folio" layout: returning-customer + coupon accordions,
 * Guest Details + Delivery Details + Payment Method cards on the left;
 * sticky Itemized Statement on the right; trust strip below. All copy
 * comes from FisHotel Settings → Checkout Page so the template needs
 * no edits to change wording.
 *
 * @package FisHotel
 *
 * @var WC_Checkout $checkout
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_before_checkout_form', $checkout );

// WooCommerce's standard check, as in its own checkout/form-checkout.php
// (v1.34.1): with guest checkout off and "create an account during checkout"
// off, a visitor who is not logged in cannot check out — no part of the form
// is printed. WooCommerce's own log-in form above this message is unhooked by
// the theme (inc/woocommerce.php), so it is offered here, and it comes back
// to the checkout.
if ( ! $checkout->is_registration_enabled() && $checkout->is_registration_required() && ! is_user_logged_in() ) {
	echo '<div class="fh-cart-wrap fh-checkout-wrap fh-checkout-must-log-in">';
	echo '<p class="fh-login-first">' . esc_html( apply_filters( 'woocommerce_checkout_must_be_logged_in_message', __( 'You must be logged in to checkout.', 'woocommerce' ) ) ) . '</p>';
	// The same "returning guest" row the page prints further down, opened.
	echo '<div class="fh-checkout-prompts"><details class="fh-cart-discount-row fh-checkout-accordion" open><summary><span>'
		. esc_html( (string) FisHotel_Admin_Settings::get( 'fh_checkout_section_returning' ) )
		. '</span><span class="fh-cart-discount-row__icon" aria-hidden="true">+</span></summary><div class="fh-cart-discount-row__body fh-checkout-login-body">';
	woocommerce_login_form( [
		'redirect' => wc_get_checkout_url(),
		'hidden'   => false,
		'message'  => '',
	] );
	echo '</div></details></div></div>';
	return;
}

// Bail-out if checkout fields aren't ready (e.g. cart emptied via AJAX).
if ( ! $checkout->get_checkout_fields() ) {
	echo '<div class="woocommerce-error">' . esc_html__( 'Sorry, your session has expired.', 'fishotel' ) . ' <a href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '" class="wc-backward">' . esc_html__( 'Return to shop', 'fishotel' ) . '</a></div>';
	return;
}

$kses_inline = [ 'em' => [], 'strong' => [], 'i' => [], 'b' => [] ];

$hero_eyebrow  = (string) FisHotel_Admin_Settings::get( 'fh_checkout_hero_eyebrow' );
$hero_title    = (string) FisHotel_Admin_Settings::get( 'fh_checkout_hero_title_html' );
$hero_subtitle = (string) FisHotel_Admin_Settings::get( 'fh_checkout_hero_subtitle' );

$section_returning = (string) FisHotel_Admin_Settings::get( 'fh_checkout_section_returning' );
$section_coupon    = (string) FisHotel_Admin_Settings::get( 'fh_checkout_section_coupon' );
$section_guest     = (string) FisHotel_Admin_Settings::get( 'fh_checkout_section_guest_details' );
$section_delivery  = (string) FisHotel_Admin_Settings::get( 'fh_checkout_section_delivery_details' );
$section_notes     = (string) FisHotel_Admin_Settings::get( 'fh_checkout_section_notes' );
// Heading for the same card when no delivery-date picker rendered in it
// (meds / food / merch-only carts, reorder-locked checkouts).
$section_notes_plain = (string) FisHotel_Admin_Settings::get( 'fh_checkout_section_notes_plain' );
$section_payment   = (string) FisHotel_Admin_Settings::get( 'fh_checkout_section_payment' );
$section_statement = (string) FisHotel_Admin_Settings::get( 'fh_checkout_section_statement' );

$show_login_reminder = ! is_user_logged_in() && 'no' !== get_option( 'woocommerce_enable_checkout_login_reminder' );
$show_coupon_form    = wc_coupons_enabled() && WC()->cart && ! WC()->cart->is_empty();
?>

<div class="page-hero fh-cart-hero fh-checkout-hero">
	<div class="page-hero__inner">
		<nav class="page-hero__breadcrumb">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'fishotel' ); ?></a>
			<span>·</span>
			<a href="<?php echo esc_url( wc_get_cart_url() ); ?>"><?php esc_html_e( 'Cart', 'fishotel' ); ?></a>
			<span>·</span>
			<span><?php esc_html_e( 'Checkout', 'fishotel' ); ?></span>
		</nav>
		<div class="fh-cart-hero__center">
			<div class="fh-cart-hero__eyebrow"><?php echo esc_html( $hero_eyebrow ); ?></div>
			<h1 class="fh-cart-hero__title"><?php echo wp_kses( $hero_title, $kses_inline ); ?></h1>
			<div class="fh-cart-hero__rule"></div>
			<?php if ( $hero_subtitle !== '' ) : ?>
				<div class="fh-cart-hero__subtitle"><?php echo esc_html( $hero_subtitle ); ?></div>
			<?php endif; ?>
		</div>
	</div>
</div>

<div class="fh-cart-wrap fh-checkout-wrap">

	<?php /* One calm line for every visitor who is not logged in (v1.34.1,
	        inc/login-first.php): the same words whatever they typed, so it
	        says nothing about anybody. Nothing for a logged-in customer.
	        Outside <form name="checkout">, like the accordions below. */ ?>
	<?php echo fishotel_login_first_line( wc_get_checkout_url() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>

	<?php /* Returning customer + coupon accordions — collapsed by default,
	        same pattern as cart's discount rows. WC's default top-of-page
	        notices for both are unhooked in inc/woocommerce.php so they don't
	        duplicate here.

	        CRITICAL: this block lives OUTSIDE <form name="checkout"> below.
	        form-coupon.php emits its own <form class="checkout_coupon">, and a
	        <form> nested inside another <form> is invalid HTML — the browser
	        silently drops the inner tag. When that happened the coupon Apply
	        button (type=submit) became a submit button of the checkout form
	        itself: clicking Apply placed the order and never applied the
	        coupon. Keeping the accordions above the checkout form restores
	        the standalone coupon <form> WC's checkout.js binds its
	        apply_coupon AJAX to. */ ?>
	<?php if ( $show_login_reminder || $show_coupon_form ) : ?>
	<div class="fh-checkout-prompts">
		<?php if ( $show_login_reminder ) : ?>
		<details class="fh-cart-discount-row fh-checkout-accordion">
			<summary>
				<span><?php echo esc_html( $section_returning ); ?></span>
				<span class="fh-cart-discount-row__icon" aria-hidden="true">+</span>
			</summary>
			<div class="fh-cart-discount-row__body fh-checkout-login-body">
				<?php woocommerce_login_form( [
					'redirect' => wc_get_checkout_url(),
					'hidden'   => false,
					'message'  => '',
				] ); ?>
			</div>
		</details>
		<?php endif; ?>

		<?php if ( $show_coupon_form ) : ?>
		<details class="fh-cart-discount-row fh-checkout-accordion">
			<summary>
				<span><?php echo esc_html( $section_coupon ); ?></span>
				<span class="fh-cart-discount-row__icon" aria-hidden="true">+</span>
			</summary>
			<div class="fh-cart-discount-row__body fh-checkout-coupon-body">
				<?php wc_get_template( 'checkout/form-coupon.php' ); ?>
			</div>
		</details>
		<?php endif; ?>
	</div>
	<?php endif; ?>

	<form name="checkout" method="post" class="checkout woocommerce-checkout fh-checkout-form"
		action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data">

		<div class="fh-checkout-layout">

			<?php /* ── LEFT COLUMN ── */ ?>
			<section class="fh-checkout-left">

				<?php /* Standard WC injection point — must fire BEFORE the
				        billing card so plugins that prepend content to the
				        customer details section land in the right place. */ ?>
				<?php do_action( 'woocommerce_checkout_before_customer_details' ); ?>

				<?php /* Guest Details card (billing form) */ ?>
				<div class="fh-checkout-card fh-checkout-billing">
					<header class="fh-checkout-card__header">
						<span class="fh-checkout-card__eyebrow"><?php echo esc_html( $section_guest ); ?></span>
					</header>
					<?php do_action( 'woocommerce_checkout_billing' ); ?>
				</div>

				<?php /* "Ship to a different address?" toggle — lives OUTSIDE
				        the shipping card so it stays visible even though the
				        card itself is hidden by default (see the `:has()`
				        rule in woocommerce.css). Clicking it drives WC's own
				        `#ship-to-different-address-checkbox` (main.js), which
				        reveals the shipping fields and, in turn, the card. */ ?>
				<button type="button" class="fh-checkout-shipping-toggle" aria-expanded="false">
					<span class="fh-checkout-shipping-toggle__text"><?php esc_html_e( 'Ship to a different address?', 'fishotel' ); ?></span>
					<span class="fh-checkout-shipping-toggle__icon" aria-hidden="true">+</span>
				</button>

				<?php /* Delivery Details card. WC toggles the inner fields'
				        visibility via the "Ship to different address"
				        checkbox; our CSS hides the whole card when those
				        fields are collapsed so the empty card chrome doesn't
				        sit there. The external toggle above is the customer's
				        way back in. */ ?>
				<div class="fh-checkout-card fh-checkout-shipping">
					<header class="fh-checkout-card__header">
						<span class="fh-checkout-card__eyebrow"><?php echo esc_html( $section_delivery ); ?></span>
					</header>
					<?php do_action( 'woocommerce_checkout_shipping' ); ?>
				</div>

				<?php /* Order notes injection point — MUST stay outside the
				        shipping card, which is `display:none` on most
				        checkouts. The FisHotel Batch Manager injects its
				        delivery-date dropdown into `_after_order_notes`; if
				        these hooks fired inside the hidden card the dropdown
				        would render but never be visible.

				        This is the ONLY place the two hooks fire: our
				        checkout/form-shipping.php override drops WC's
				        `.woocommerce-additional-fields` block (which fired them
				        a second time inside the shipping card and duplicated
				        the required delivery-date <select>), so the order
				        fields WC rendered there are rendered here instead,
				        mirroring the stock template.

				        Rendered inside its own .fh-checkout-card (same chrome +
				        eyebrow as Guest Details / Payment) so the textarea and
				        the date picker don't sit bare on the page background.
				        The block is buffered first so the card is hidden when
				        nothing VISIBLE rendered into it (notes disabled, no
				        plugin, or only the reorder lock's hidden date input),
				        and so the heading can say "delivery date" only when
				        the Batch plugin actually drew its picker — it renders
				        nothing for carts without fish and just a hidden input
				        under the reorder lock (the lock card shows the date). */ ?>
				<?php
				ob_start();
				do_action( 'woocommerce_before_order_notes', $checkout );
				$notes_before_html = (string) ob_get_clean();

				ob_start();
				if ( apply_filters( 'woocommerce_enable_order_notes_field', 'yes' === get_option( 'woocommerce_enable_order_comments', 'yes' ) ) ) : ?>
					<div class="woocommerce-additional-fields__field-wrapper">
						<?php foreach ( $checkout->get_checkout_fields( 'order' ) as $key => $field ) : ?>
							<?php woocommerce_form_field( $key, $field, $checkout->get_value( $key ) ); ?>
						<?php endforeach; ?>
					</div>
				<?php endif;
				$notes_textarea_html = (string) ob_get_clean();

				ob_start();
				do_action( 'woocommerce_after_order_notes', $checkout );
				$notes_after_html = (string) ob_get_clean();

				// The required delivery-date <select> arrives via
				// _after_order_notes; show it ABOVE the optional notes textarea
				// so the field the customer must fill comes first.
				$notes_fields_html = $notes_before_html . $notes_after_html . $notes_textarea_html;
				$has_notes_fields  = '' !== trim( wp_strip_all_tags( $notes_fields_html ) )
					|| (bool) preg_match( '/<(select|textarea|input(?![^>]*type=["\']hidden))\b/i', $notes_fields_html );
				// #fishotel-shipping-date-field wraps the picker (and its "no
				// dates" notice) but NOT the reorder lock's bare hidden input.
				$has_date_picker   = false !== strpos( $notes_fields_html, 'id="fishotel-shipping-date-field"' );
				// Local pickup (v1.33.0): with the Batch plugin's block wrapper
				// (id="fishotel-date-zone") in the card, WooCommerce swaps its
				// content when the address or "Ship to me / Local pickup"
				// changes, so the title and an empty card are left to the
				// stylesheet. Without the wrapper the card is the one of v1.32.1.
				$notes_card        = fishotel_theme_notes_card( $notes_fields_html, $has_notes_fields, $has_date_picker, $section_notes, $section_notes_plain );
				?>
				<div class="fh-checkout-card fh-checkout-notes<?php echo esc_attr( $notes_card['class'] ); ?>"<?php echo $notes_card['hidden'] ? ' hidden' : ''; ?>>
					<header class="fh-checkout-card__header">
						<span class="fh-checkout-card__eyebrow"><?php echo $notes_card['title_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fishotel_theme_notes_card(). ?></span>
					</header>
					<div class="woocommerce-additional-fields">
						<?php echo $notes_fields_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- buffered WC form fields + plugin hook output, already escaped at source. ?>
					</div>
				</div>

				<?php /* Customer details section close — fires after billing,
				        shipping, and order-notes injection are all done.
				        Payment is logically part of "order review" so it sits
				        below this marker even though we render it in the same
				        left column. */ ?>
				<?php do_action( 'woocommerce_checkout_after_customer_details' ); ?>

				<?php /* Payment Method card. woocommerce_checkout_payment()
				        loads WC's standard checkout/payment.php template,
				        which itself fires `woocommerce_review_order_before_payment`
				        and `_after_payment` around the gateway list. We
				        intentionally do NOT fire those hooks manually
				        here — doing so makes plugins on those actions
				        (e.g. WC Gift Cards at priority 9) render twice. */ ?>
				<div class="fh-checkout-card fh-checkout-payment fh-checkout-payment-card">
					<header class="fh-checkout-card__header">
						<span class="fh-checkout-card__eyebrow"><?php echo esc_html( $section_payment ); ?></span>
					</header>
					<?php woocommerce_checkout_payment(); ?>
				</div>

			</section>

			<?php /* ── RIGHT COLUMN — Itemized Statement (sticky) ── */ ?>
			<aside class="fh-checkout-right">
				<div class="fh-checkout-card fh-checkout-statement">
					<?php do_action( 'woocommerce_checkout_before_order_review_heading' ); ?>
					<header class="fh-checkout-card__header">
						<span class="fh-checkout-card__eyebrow"><?php echo esc_html( $section_statement ); ?></span>
					</header>
					<?php /* WC's order_review hook calls review-order.php —
					        our override emits the compact line items + ledger
					        here. The #order_review wrapper element is what
					        WC's AJAX update_order_review replaces on cart /
					        address change. */ ?>
					<?php do_action( 'woocommerce_checkout_before_order_review' ); ?>
					<div id="order_review" class="woocommerce-checkout-review-order">
						<?php do_action( 'woocommerce_checkout_order_review' ); ?>
					</div>
					<?php do_action( 'woocommerce_checkout_after_order_review' ); ?>

					<?php /* WC Gift Cards' balance checkbox renders on
					        `woocommerce_review_order_before_order_total`. We fire it
					        HERE — inside the statement card + the checkout <form>,
					        but OUTSIDE #order_review — rather than from
					        review-order.php. WC's update_order_review AJAX only
					        re-renders #order_review's table fragment, so firing the
					        hook there duplicated the checkbox (initial copy persists +
					        AJAX copy folded into the replaced table). Outside that
					        fragment it renders exactly once, full card width, and
					        still submits with the form. */ ?>
					<?php do_action( 'woocommerce_review_order_before_order_total' ); ?>
				</div>
			</aside>

		</div><!-- .fh-checkout-layout -->

	</form>

	<?php /* ── FULL-WIDTH TRUST STRIP ── shares the cart's preset copy */ ?>
	<?php
	$preset     = function_exists( 'fishotel_cart_resolve_preset' ) ? fishotel_cart_resolve_preset() : 'default';
	$trust_cols = [];
	for ( $i = 1; $i <= 4; $i++ ) {
		$label = function_exists( 'fishotel_cart_preset_get' )
			? (string) fishotel_cart_preset_get( $preset, "trust_{$i}_label" )
			: '';
		$body  = function_exists( 'fishotel_cart_preset_get' )
			? (string) fishotel_cart_preset_get( $preset, "trust_{$i}_body" )
			: '';
		if ( $label === '' && $body === '' ) {
			continue;
		}
		$trust_cols[] = [ 'label' => $label, 'body' => $body ];
	}
	if ( $trust_cols ) :
	?>
	<section class="fh-cart-trust">
		<div class="fh-cart-trust__grid">
			<?php foreach ( $trust_cols as $col ) : ?>
			<div class="fh-cart-trust__col">
				<div class="fh-cart-trust__icon" aria-hidden="true">✓</div>
				<h3 class="fh-cart-trust__label"><?php echo esc_html( $col['label'] ); ?></h3>
				<p class="fh-cart-trust__body"><?php echo esc_html( $col['body'] ); ?></p>
			</div>
			<?php endforeach; ?>
		</div>
	</section>
	<?php endif; ?>

</div>

<?php do_action( 'woocommerce_after_checkout_form', $checkout ); ?>
