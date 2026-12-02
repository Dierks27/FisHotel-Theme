<?php
/**
 * Local pickup (theme v1.33.0), what the customer reads: the shipping row
 * of the cart and checkout ledgers, the cart's "available at checkout"
 * line, the checkout's date-and-notes card, and the My Account orders
 * list. Runs the real helpers of inc/order-fulfillment/pickup.php against
 * the stand-ins of tests/lib/pickup-stubs.php, and reads the templates and
 * the stylesheet to see that they use them. No WordPress, no database.
 *
 *   php tests/pickup-checkout-wording-test.php
 *
 * What the Batch plugin (10.39) and the theme agreed on:
 *   - the pickup rate's id is `local_pickup:fishotel` (method `local_pickup`);
 *   - the checkout block is one wrapper, id="fishotel-date-zone", holding
 *     the choice (class `fh-pickup-choice`) and the date field (still in
 *     id="fishotel-shipping-date-field"); WooCommerce swaps that wrapper
 *     when the address or the choice changes, with no page load.
 * So the card round it cannot decide its title or whether it is hidden
 * once, at page load: with the wrapper in it, both are left to CSS.
 * Without the wrapper (Batch 10.38, or Batch off) the card is, to the
 * character, the one of v1.32.1.
 *
 * Every order and price here is invented.
 *
 * @package FisHotel
 */

require __DIR__ . '/lib/pickup-stubs.php';

$theme = dirname( __DIR__ );
function wc_price( $amount ) { return '$' . number_format( (float) $amount, 2 ); }

if ( file_exists( $theme . '/inc/order-fulfillment/pickup.php' ) ) {
	require_once $theme . '/inc/order-fulfillment/pickup.php';
}
if ( ! function_exists( 'fishotel_theme_pickup_ledger_row' ) ) {
	check( 'inc/order-fulfillment/pickup.php defines the wording helpers', false );
	finish();
}

$ups    = new WC_Shipping_Rate( 'flat_rate:1', 'UPS Overnight', 59.99, 'flat_rate' );
$riding = new WC_Shipping_Rate( 'flat_rate:1', 'UPS Overnight — Piggybacking on order #5101', 0, 'flat_rate' );
$pickup = new WC_Shipping_Rate( 'local_pickup:fishotel', 'Local pickup', 0, 'local_pickup' );
$zone   = new WC_Shipping_Rate( 'local_pickup:4', 'Local pickup', 0, 'local_pickup' );
$block  = new WC_Shipping_Rate( 'pickup_location:0', 'Collect at the shop', 0, 'pickup_location' );

echo "Is a rate a pickup?\n";
check( 'the rate the Batch plugin adds: yes', true === fishotel_theme_is_pickup_rate( $pickup ) );
check( 'a "Local pickup" row of a shipping zone, and the block checkout\'s: yes', true === fishotel_theme_is_pickup_rate( $zone ) && true === fishotel_theme_is_pickup_rate( $block ) );
check( 'a shipping rate, also one that costs $0: no', false === fishotel_theme_is_pickup_rate( $ups ) && false === fishotel_theme_is_pickup_rate( $riding ) );
check( 'by its id as the session keeps it', true === fishotel_theme_is_pickup_rate( 'local_pickup:fishotel' ) && true === fishotel_theme_is_pickup_rate( 'pickup_location:0' ) && false === fishotel_theme_is_pickup_rate( 'flat_rate:1' ) );
check( 'a method that only starts with the same letters is not a pickup', false === fishotel_theme_is_pickup_rate( 'local_pickup_plus:2' ) );
check( 'nothing chosen yet: no', false === fishotel_theme_is_pickup_rate( null ) && false === fishotel_theme_is_pickup_rate( '' ) );

echo "\nThe shipping row of the ledger (cart and checkout)\n";
$row = fishotel_theme_pickup_ledger_row( $pickup );
check( 'pickup chosen: the row reads "Local pickup"', is_array( $row ) && 'Local pickup' === $row['label'], json_encode( $row ) );
check( 'and "Free"', is_array( $row ) && 'Free' === $row['price'] );
check( 'no "Overnight · arrival guaranteed" under it', is_array( $row ) && ! isset( $row['subtext'] ) );
check( 'shipping chosen: the row is today\'s (the helper stands aside)', null === fishotel_theme_pickup_ledger_row( $ups ) );
check( 'riding with an open order for $0: today\'s row as well', null === fishotel_theme_pickup_ledger_row( $riding ) );
check( 'nothing calculated yet: today\'s row', null === fishotel_theme_pickup_ledger_row( null ) );

echo "\nThe cart page's line under the shipping row\n";
$hint = 'Local pickup is available at checkout — free.';
$with = [ [ 'rates' => [ 'flat_rate:1' => $ups, 'local_pickup:fishotel' => $pickup ] ] ];
check( 'pickup is on offer and shipping is chosen: the line', $hint === fishotel_theme_cart_pickup_hint( $with, [ 'flat_rate:1' ] ), fishotel_theme_cart_pickup_hint( $with, [ 'flat_rate:1' ] ) );
check( 'nothing chosen yet: the line', $hint === fishotel_theme_cart_pickup_hint( $with, [] ) );
check( 'pickup already chosen: no line (the row says Local pickup)', '' === fishotel_theme_cart_pickup_hint( $with, [ 'local_pickup:fishotel' ] ) );
check( 'pickup not on offer: no line', '' === fishotel_theme_cart_pickup_hint( [ [ 'rates' => [ 'flat_rate:1' => $ups ] ] ], [ 'flat_rate:1' ] ) );
check( 'a shipping zone\'s own Local pickup row is not the offer (nobody could choose it): no line', '' === fishotel_theme_cart_pickup_hint( [ [ 'rates' => [ 'flat_rate:1' => $ups, 'local_pickup:4' => $zone ] ] ], [ 'flat_rate:1' ] ) );
check( 'the customer has not given an address yet (WooCommerce assumes the shop\'s state): no line', '' === fishotel_theme_cart_pickup_hint( $with, [ 'flat_rate:1' ], false ) );
check( '... once they have: the line', $hint === fishotel_theme_cart_pickup_hint( $with, [ 'flat_rate:1' ], true ) );
check( 'no rates worked out yet, or no packages: no line', '' === fishotel_theme_cart_pickup_hint( [ [ 'rates' => [] ] ], [] ) && '' === fishotel_theme_cart_pickup_hint( [], [] ) && '' === fishotel_theme_cart_pickup_hint( null, null ) );

echo "\nThe checkout's date-and-notes card\n";
$notes     = '<div class="woocommerce-additional-fields__field-wrapper"><textarea name="order_comments"></textarea></div>';
$date_only = '<div id="fishotel-shipping-date-field"><select name="fishotel_shipping_date"></select></div>';
$zone_fish = '<div id="fishotel-date-zone">' . $date_only . '</div>';
$zone_pick = '<div id="fishotel-date-zone"><div class="fh-pickup-choice"><input type="radio" name="shipping_method[0]" data-index="0"></div>' . $date_only . '</div>';
$zone_none = '<div id="fishotel-date-zone"></div>';

// Without the wrapper: the card of v1.32.1, to the character.
$card = fishotel_theme_notes_card( $date_only . $notes, true, true, 'DELIVERY DATE & NOTES', 'ORDER NOTES' );
check( 'Batch 10.38, fish in the cart: no extra class, not hidden, the title "DELIVERY DATE & NOTES" as plain text', '' === $card['class'] && false === $card['hidden'] && 'DELIVERY DATE &amp; NOTES' === $card['title_html'], json_encode( $card ) );
$card = fishotel_theme_notes_card( $notes, true, false, 'DELIVERY DATE & NOTES', 'ORDER NOTES' );
check( 'Batch 10.38, no fish: "ORDER NOTES" as plain text', '' === $card['class'] && false === $card['hidden'] && 'ORDER NOTES' === $card['title_html'] );
$card = fishotel_theme_notes_card( '', false, false, 'DELIVERY DATE & NOTES', 'ORDER NOTES' );
check( 'Batch 10.38, nothing to show: hidden, as before', '' === $card['class'] && true === $card['hidden'] && 'ORDER NOTES' === $card['title_html'] );

// With the wrapper.
$card = fishotel_theme_notes_card( $zone_pick . $notes, true, true, 'DELIVERY DATE & NOTES', 'ORDER NOTES' );
check( 'with the wrapper the card is marked for the stylesheet', false !== strpos( $card['class'], 'fh-checkout-notes--zone' ), $card['class'] );
check( 'it is never hidden by the page itself', false === $card['hidden'] );
preg_match_all( '/<span class="([^"]*)">([^<]*)<\/span>/', $card['title_html'], $titles, PREG_SET_ORDER );
$texts = array_map( static function ( $t ) { return html_entity_decode( $t[2], ENT_QUOTES, 'UTF-8' ); }, $titles );
check( 'all three titles are printed', [ 'DELIVERY OR PICKUP DATE & NOTES', 'DELIVERY DATE & NOTES', 'ORDER NOTES' ] === $texts, json_encode( $texts ) );
check( 'each with its own class', 3 === count( $titles ) && false !== strpos( $titles[0][1], 'fh-notes-title--pickup' ) && false !== strpos( $titles[1][1], 'fh-notes-title--date' ) && false !== strpos( $titles[2][1], 'fh-notes-title--plain' ) );
/** The title a browser without :has() shows (the one marked at page load). */
function initial_title( array $card ) {
	preg_match_all( '/<span class="[^"]*fh-notes-title--initial[^"]*">([^<]*)<\/span>/', $card['title_html'], $m );
	return array_map( static function ( $t ) { return html_entity_decode( $t, ENT_QUOTES, 'UTF-8' ); }, $m[1] );
}
check( 'pickup on offer at page load: an older browser shows the pickup title', [ 'DELIVERY OR PICKUP DATE & NOTES' ] === initial_title( $card ), json_encode( initial_title( $card ) ) );
$card = fishotel_theme_notes_card( $zone_fish . $notes, true, true, 'DELIVERY DATE & NOTES', 'ORDER NOTES' );
check( 'no pickup on offer, fish: it shows today\'s title', [ 'DELIVERY DATE & NOTES' ] === initial_title( $card ) );
$card = fishotel_theme_notes_card( $zone_none . $notes, true, false, 'DELIVERY DATE & NOTES', 'ORDER NOTES' );
check( 'no pickup on offer, no fish: "ORDER NOTES"', [ 'ORDER NOTES' ] === initial_title( $card ) && false === strpos( $card['class'], 'fh-checkout-notes--empty' ) );
$card = fishotel_theme_notes_card( $zone_none, false, false, 'DELIVERY DATE & NOTES', 'ORDER NOTES' );
check( 'notes switched off and an empty wrapper: printed (so a later choice has a card), marked empty', false === $card['hidden'] && false !== strpos( $card['class'], 'fh-checkout-notes--zone' ) && false !== strpos( $card['class'], 'fh-checkout-notes--empty' ), $card['class'] );
$card = fishotel_theme_notes_card( $zone_pick, true, true, 'A <b> & C', 'PLAIN' );
check( 'a title typed in settings is escaped', false === strpos( $card['title_html'], '<b>' ) && false !== strpos( $card['title_html'], 'A &lt;b&gt; &amp; C' ) );

echo "\nThe stylesheet picks the title and hides an empty card (no script)\n";
$css = preg_replace( '/\s+/', ' ', (string) file_get_contents( $theme . '/assets/css/woocommerce.css' ) );
check( 'the card is hidden while it holds no visible field AND no message', false !== strpos( $css, '.fh-checkout-notes--zone:not(:has(select, textarea, input:not([type="hidden"]), #fishotel-shipping-date-field, .fh-pickup-unavailable))' ) );
// Review (nothing else changed), finding 2: "No delivery dates are currently available…" and "This order will travel
// with your open order…" are text only; with order notes off the card was hidden with them in it.
check( 'the old rule that hid a card holding only a message is gone', false === strpos( $css, 'input:not([type="hidden"]))) { display: none; }' ) );
// Review (owner and customer eyes), finding 9: the choice was small capitals beside small radio buttons.
check( 'the "Ship to me / Local pickup" choice reads at body size', false !== strpos( $css, '.fh-pickup-choice label' ) && 1 === preg_match( '/\.fh-pickup-choice label \{[^}]*font-size: 15px[^}]*text-transform: none/', $css ) );
// Fix-and-prove re-walk: in a browser the rule lost to the checkout form's own
// ".fh-checkout-form label[for]" (11px gold capitals, one class and an attribute
// more), so the labels stayed small. The choice's rule must be at least as specific.
check( '... and wins over ".fh-checkout-form label[for]" (11px capitals) in the browser', false !== strpos( $css, '.fh-checkout-form .fh-pickup-choice label[for] {' ) && 1 === preg_match( '/\.fh-checkout-form \.fh-pickup-choice label\[for\] \{[^}]*font-size: 15px[^}]*text-transform: none[^}]*color:/', $css ) );
check( 'the pickup title shows while the choice is in the card', false !== strpos( $css, '.fh-checkout-notes--zone:has(.fh-pickup-choice) .fh-notes-title--pickup' ) );
check( 'the date title while the date field is there and the choice is not', false !== strpos( $css, '.fh-checkout-notes--zone:not(:has(.fh-pickup-choice)):has(#fishotel-shipping-date-field) .fh-notes-title--date' ) );
check( 'the plain title when neither is', false !== strpos( $css, '.fh-checkout-notes--zone:not(:has(.fh-pickup-choice)):not(:has(#fishotel-shipping-date-field)) .fh-notes-title--plain' ) );
check( 'those rules are only for browsers that know :has()', false !== strpos( $css, '@supports selector(:has(*))' ) );
check( 'an older browser shows the title of page load and hides a card that was empty then', false !== strpos( $css, '.fh-checkout-notes--zone .fh-notes-title--initial' ) && false !== strpos( $css, '.fh-checkout-notes--zone.fh-checkout-notes--empty' ) );

echo "\nMy Account → orders list\n";
check( 'a pickup with its day: "Pickup · Dec 5, 2026"', 'Pickup · Dec 5, 2026' === fishotel_theme_account_pickup_text( fh_order( 6301, 'pickup' ) ), fishotel_theme_account_pickup_text( wc_get_order( 6301 ) ) );
check( 'a pickup with no day yet: as today (nothing from the helper)', '' === fishotel_theme_account_pickup_text( fh_order( 6302, 'pickup-line' ) ) );
check( 'a shipped order: as today', '' === fishotel_theme_account_pickup_text( fh_order( 6303, 'ship' ) ) );
check( 'a shipped order with a stray pickup day on it: as today', '' === fishotel_theme_account_pickup_text( fh_order( 6304, 'ship', [ 'meta' => [ '_fishotel_shipping_date' => '2026-12-08', '_fishotel_pickup_date' => '2026-12-05' ] ] ) ) );

echo "\nThe templates use them\n";
$review  = (string) file_get_contents( $theme . '/woocommerce/checkout/review-order.php' );
$cart    = (string) file_get_contents( $theme . '/woocommerce/cart/cart.php' );
$form    = (string) file_get_contents( $theme . '/woocommerce/checkout/form-checkout.php' );
$account = (string) file_get_contents( $theme . '/woocommerce/myaccount/orders.php' );
check( 'checkout ledger: the shipping row asks fishotel_theme_pickup_ledger_row()', false !== strpos( $review, 'fishotel_theme_pickup_ledger_row( $shipping_rate )' ) );
check( 'cart ledger: the same, and the line under it', false !== strpos( $cart, 'fishotel_theme_pickup_ledger_row( $shipping_rate )' ) && false !== strpos( $cart, 'fishotel_theme_cart_pickup_hint()' ) );
check( 'checkout card: fishotel_theme_notes_card()', false !== strpos( $form, 'fishotel_theme_notes_card(' ) );
check( 'orders list: fishotel_theme_account_pickup_text()', false !== strpos( $account, 'fishotel_theme_account_pickup_text( $order )' ) );
check( 'no template draws a shipping-method chooser of its own (the Batch plugin draws the choice)', false === strpos( $review . $cart . $form, 'name="shipping_method' ) && false === strpos( $review . $cart . $form, 'wc_cart_totals_shipping_html' ) );
$functions = (string) file_get_contents( $theme . '/functions.php' );
check( 'functions.php tells the Batch plugin this theme knows pickups', 1 === preg_match( "/define\(\s*'FISHOTEL_THEME_PICKUP_AWARE'\s*,\s*1\s*\)/", $functions ) );
check( 'and loads the pickup file before the open-order code', false !== strpos( $functions, '/inc/order-fulfillment/pickup.php' ) && strpos( $functions, '/inc/order-fulfillment/pickup.php' ) < strpos( $functions, '/inc/order-fulfillment/reorder-helpers.php' ) );

finish();
