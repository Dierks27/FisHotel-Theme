<?php
/**
 * Template: Shipments meta box body.
 *
 * Locals (provided by FisHotel_Shipments_Metabox::render):
 *   WC_Order $order
 *   bool     $is_fulfillment
 *   array    $items_by_source   [ source_id => [ 'order'=>WC_Order, 'items'=>WC_Order_Item_Product[] ] ]
 *   array    $shipments         FST_Shipment[] (or stdClass-like rows)
 *   array    $legacy_shipments  see resolve_phase1_legacy_shipments()
 *   array    $letters           USPS letter rows (ShipTracker v1.10.0) — never boxes, one plain line each
 *   int[]    $covered_ids       lines with nothing left to ship: in a box, or covered by a letter
 *   array    $letter_items      lines only a letter covers (v1.32.1): item id => 'mailed' | 'printed'
 *   int      $live_letters      how many letters ShipTracker still has on record are on this view
 *   int[]    $letter_waiting    sticker lines that wait for a letter not made yet (v1.32.1)
 *   bool     $cost_supported   ShipTracker records label costs (v1.9.17+)
 *   array    $cost_boxes       ShipTracker's standard boxes [ { name, dims } ]
 *   string[] $cost_sources     ShipTracker's label sources
 *   array    $cost_cards       shipment id => FisHotel_Shipment_Cost::plan_cards() entry
 *   ?array   $cost_summary     FisHotel_Shipment_Cost::view_summary(), null when unsupported
 *   ?array   $packing          FisHotel_Shipments_Metabox::packing_view(); null when ShipTracker
 *                              does not record packing (before its v1.9.18)
 *   ?array   $from_packing     FisHotel_Packing_Prefill::for_order(); null when the FisHotel Misc
 *                              plugin's Packing section has no plan for the order (or is not there)
 *   bool     $waiting_supported ShipTracker keeps a shipping cost on the order until a box takes
 *                              it (its v1.10.2; theme v1.36.2)
 *   ?array   $waiting          FisHotel_Shipments_Metabox::waiting_cost(): what waits now, or null
 */
defined( 'ABSPATH' ) || exit;

$ea_items = FisHotel_Shipments_Metabox::get_ea_items( $items_by_source );

// "How it went out" is for an order with no shipment at all. A fulfillment
// order carries no shipping of its own — what the customers paid is on its
// source orders — so there it is marked on those.
$has_packing    = $cost_supported && is_array( $packing );
$no_shipments   = empty( $shipments ) && empty( $legacy_shipments );

// Lines a USPS letter covers (ShipTracker v1.10.0, theme v1.32.1). With no
// box and every line gone by letter (or refunded) nothing is left to go
// out: "How it went out" is not asked and no "No shipments yet." is shown —
// the letter has its line. A mark stored earlier is still shown, so it can
// be taken off.
$letter_items     = isset( $letter_items ) && is_array( $letter_items ) ? $letter_items : [];
$live_letters     = isset( $live_letters ) ? (int) $live_letters : 0;
$letter_waiting   = isset( $letter_waiting ) && is_array( $letter_waiting ) ? array_map( 'intval', $letter_waiting ) : [];
$line_counts      = FisHotel_Shipments_Metabox::line_counts( $items_by_source, $covered_ids, $letter_items );
$letter_only_done = $no_shipments && $line_counts['letter'] > 0 && 0 === $line_counts['open']
	&& ( ! $has_packing || 'label' === $packing['ship_mode']['mode'] );

// Nothing can be ticked and a line went by letter: there is no tracking
// number to type, so the Add Shipment heading and its two fields are left
// out and only the lines and what became of them are shown. With boxes
// only the form is the one it always was.
$letters_closed = 0 === $line_counts['open'] && $line_counts['letter'] > 0;

// What the form says once no line can be ticked. With a line gone by letter
// the sentence says so; with boxes only it is the one it always was.
$all_done = FisHotel_Shipments_Metabox::all_done_line( $line_counts['letter'], $line_counts['box'], $line_counts['refunded'] );

$show_ship_mode = $has_packing && $no_shipments && ! $is_fulfillment && class_exists( 'FST_Shipment' ) && ! $letter_only_done;
$ship_mode      = $show_ship_mode ? $packing['ship_mode']['mode'] : 'label';

// What admin-shipments.js fills the packing blocks from.
$packing_data = $has_packing
	? [
		'supplies' => $packing['supplies'],
		'defaults' => $packing['defaults'],
		'currency' => function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$',
	]
	: null;

// Packing's box (FisHotel Misc v0.46.15+): what the Add Shipment form starts
// on, what a box recorded without a size is offered, and — the fish count
// ShipTracker hands over is then Packing's bags — what the bag line says.
$from_packing = $cost_supported && isset( $from_packing ) && is_array( $from_packing ) ? $from_packing : null;
$packing_add  = $from_packing && 'plan' === $from_packing['state'] && is_array( $from_packing['add'] ) ? $from_packing['add'] : null;
$packing_with = $from_packing && 'folded' === $from_packing['state'] ? $from_packing : null;
if ( $from_packing && null !== $packing_data ) {
	$packing_data['bagNote'] = $from_packing['bag_note'];
}

// A shipping cost that waits for its tracking number (ShipTracker v1.10.2,
// theme v1.36.2). A cost can be saved for an order that ships a box of its
// own (not a local pickup, not one that went in another order's box) and
// shows Add Shipment (not one whose every line went by letter). A cost
// that waits is always shown, with Change and Remove, wherever this box is
// drawn; the Add Shipment form's tick box, a card's "Use the waiting cost"
// and the supplier lines' marks for the tick box only where the cost can
// go on a box ($waiting_use). With an older ShipTracker none of it is
// printed.
$waiting_supported = isset( $waiting_supported ) && $waiting_supported;
$waiting           = $waiting_supported && isset( $waiting ) && is_array( $waiting ) ? $waiting : null;
$waiting_open      = $waiting_supported
	&& 'label' === ( $has_packing ? $packing['ship_mode']['mode'] : 'label' )
	&& ! ( ! $is_fulfillment && class_exists( 'FisHotel_Theme_Pickup' ) && null !== FisHotel_Theme_Pickup::box_view( $order ) );
$waiting_use       = $waiting_open && null !== $waiting;
$waiting_row       = ( $waiting_open && ! $letters_closed ) || null !== $waiting;
$waiting_ea_ids    = $waiting_use ? array_map( 'intval', array_column( $ea_items, 'item_id' ) ) : [];
?>
<div class="fishotel-shipments-metabox"<?php echo $has_packing ? ' data-packing="' . esc_attr( wp_json_encode( $packing_data ) ) . '"' : ''; ?>>

	<?php if ( ! empty( $ea_items ) ) : ?>
		<div class="fhsm-ea-panel">
			<h3><?php esc_html_e( 'Items at EverythingAquatic', 'fishotel' ); ?></h3>
			<table class="widefat striped">
				<thead>
					<tr>
						<th style="width:24px;"><input type="checkbox" id="fhsm-ea-check-all"></th>
						<th><?php esc_html_e( 'Item', 'fishotel' ); ?></th>
						<?php if ( $is_fulfillment ) : ?>
							<th><?php esc_html_e( 'Source', 'fishotel' ); ?></th>
						<?php endif; ?>
						<th><?php esc_html_e( 'Status', 'fishotel' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $ea_items as $entry ) :
						$item      = $entry['item'];
						$item_id   = $entry['item_id'];
						$source_id = $entry['source_id'];
						$status    = (string) $item->get_meta( '_fishotel_ea_status' );
						if ( ! in_array( $status, [ 'not_sent', 'sent', 'confirmed' ], true ) ) {
							$status = 'not_sent';
						}
						$ts = (string) $item->get_meta( '_fishotel_ea_status_at' );
					?>
						<tr data-item-id="<?php echo esc_attr( $item_id ); ?>">
							<td><input type="checkbox" class="fhsm-ea-check"></td>
							<td><?php echo esc_html( $item->get_name() ); ?> &times; <?php echo esc_html( (string) $item->get_quantity() ); ?></td>
							<?php if ( $is_fulfillment ) : ?>
								<td>#<?php echo esc_html( (string) $source_id ); ?></td>
							<?php endif; ?>
							<td>
								<select class="fhsm-ea-status" data-item-id="<?php echo esc_attr( $item_id ); ?>">
									<option value="not_sent" <?php selected( $status, 'not_sent' ); ?>><?php esc_html_e( 'Not Sent', 'fishotel' ); ?></option>
									<option value="sent" <?php selected( $status, 'sent' ); ?>><?php esc_html_e( 'Sent', 'fishotel' ); ?></option>
									<option value="confirmed" <?php selected( $status, 'confirmed' ); ?>><?php esc_html_e( 'Confirmed', 'fishotel' ); ?></option>
								</select>
								<?php if ( '' !== $ts ) :
									$secs = FisHotel_Shipments_Metabox::ea_status_time( $ts );
									if ( $secs ) :
								?>
									<small class="fhsm-ea-ts">(<?php echo esc_html( human_time_diff( $secs ) ); ?> ago)</small>
								<?php endif; endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<div class="fhsm-ea-bulk-actions">
				<button type="button" class="button fhsm-ea-bulk" data-status="sent"><?php esc_html_e( 'Mark Selected as Sent', 'fishotel' ); ?></button>
				<button type="button" class="button fhsm-ea-bulk" data-status="confirmed"><?php esc_html_e( 'Mark Selected as Confirmed', 'fishotel' ); ?></button>
				<span class="fhsm-message fhsm-ea-message" aria-live="polite"></span>
			</div>
<?php if ( $waiting_row ) { FisHotel_Shipments_Metabox::render_waiting_cost( 'ea', $waiting, $cost_sources ); } ?>
		</div>
	<?php endif; ?>

	<div class="fhsm-shipments-list">
		<h3><?php esc_html_e( 'Shipments', 'fishotel' ); ?></h3>

		<?php if ( ! class_exists( 'FST_Shipment' ) ) : ?>
			<p class="fhsm-empty"><em><?php esc_html_e( 'ShipTracker plugin is not active — shipment data is unavailable.', 'fishotel' ); ?></em></p>
		<?php elseif ( $show_ship_mode ) : ?>
			<?php FisHotel_Shipments_Metabox::render_ship_mode( $order, $packing, $live_letters ); ?>
		<?php elseif ( $letter_only_done ) : ?>
			<?php // Every line went by letter: the letter's own line, below, is all there is to show. ?>
		<?php elseif ( $no_shipments ) : ?>
			<p class="fhsm-empty"><?php echo esc_html( FisHotel_Shipments_Metabox::empty_line( $live_letters ) ); ?></p>
			<?php if ( $has_packing && $is_fulfillment && ! empty( $items_by_source ) ) : ?>
				<p class="description fhsm-ship-mode-sources">
					<?php
					$source_links = [];
					foreach ( $items_by_source as $source_id => $group ) {
						$source_links[] = '<a href="' . esc_url( $group['order']->get_edit_order_url() ) . '">#' . esc_html( $group['order']->get_order_number() ) . '</a>';
					}
					printf(
						/* translators: %s list of linked source order numbers */
						esc_html__( 'A local pickup, or fish that went in another order\'s box? Mark it on the source order, where the shipping was paid: %s.', 'fishotel' ),
						implode( ', ', $source_links ) // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
					);
					?>
				</p>
			<?php endif; ?>
		<?php endif; ?>

		<?php foreach ( $shipments as $shipment ) : ?>
			<?php try { ?>
				<?php
				$items_in_shipment = FisHotel_Shipments_Metabox::resolve_shipment_items( $shipment );
				$status            = isset( $shipment->status ) ? (string) $shipment->status : '';
				$carrier           = isset( $shipment->carrier ) ? (string) $shipment->carrier : '';
				$tracking_no       = isset( $shipment->tracking_number ) ? (string) $shipment->tracking_number : '';
				$source_order_id   = isset( $shipment->order_id ) ? (int) $shipment->order_id : 0;
				$ship_id           = isset( $shipment->id ) ? (int) $shipment->id : 0;
				$color             = '#888';
				$label             = ucfirst( $status );
				if ( class_exists( 'FST_Carrier' ) ) {
					if ( method_exists( 'FST_Carrier', 'get_status_color' ) ) {
						$color = FST_Carrier::get_status_color( $status );
					}
					if ( method_exists( 'FST_Carrier', 'get_status_label' ) ) {
						$label = FST_Carrier::get_status_label( $status );
					}
				}
				$tracking_url = FisHotel_Shipments_Metabox::get_tracking_url( $shipment );
				?>
				<div class="fhsm-shipment" data-shipment-id="<?php echo esc_attr( $ship_id ); ?>">
					<div class="fhsm-shipment-header">
						<span class="fhsm-status-badge" style="background:<?php echo esc_attr( $color ); ?>;">
							<?php echo esc_html( $label ); ?>
						</span>
						<span class="fhsm-carrier"><?php echo esc_html( strtoupper( $carrier ) ); ?></span>
						<?php if ( '#' !== $tracking_url ) : ?>
							<a class="fhsm-tracking-number" href="<?php echo esc_url( $tracking_url ); ?>" target="_blank" rel="noopener noreferrer">
								<?php echo esc_html( $tracking_no ); ?>
							</a>
						<?php else : ?>
							<span class="fhsm-tracking-number"><?php echo esc_html( $tracking_no ); ?></span>
						<?php endif; ?>
						<?php if ( $is_fulfillment && $source_order_id ) : ?>
							<span class="fhsm-source-tag">
								<?php
								printf(
									/* translators: %d order ID */
									esc_html__( 'source: #%d', 'fishotel' ),
									(int) $source_order_id
								);
								?>
							</span>
						<?php endif; ?>
					</div>
					<?php if ( ! empty( $items_in_shipment ) ) : ?>
						<ul class="fhsm-shipment-items">
							<?php foreach ( $items_in_shipment as $sitem ) : ?>
								<li><?php echo esc_html( $sitem->get_name() ); ?> &times; <?php echo esc_html( (string) $sitem->get_quantity() ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php else : ?>
						<p class="fhsm-covers-all"><em><?php esc_html_e( 'Covers all items on this order.', 'fishotel' ); ?></em></p>
					<?php endif; ?>
					<?php if ( $cost_supported && isset( $cost_cards[ $ship_id ] ) ) : ?>
						<?php
						// A box recorded without a size is offered Packing's box; a recorded size stays.
						$card_key     = isset( $cost_cards[ $ship_id ]['box']['tracking_number'] ) ? FisHotel_Shipment_Cost::box_key( $cost_cards[ $ship_id ]['box']['tracking_number'] ) : '';
						$card_packing = $from_packing && 'plan' === $from_packing['state'] && '' !== $card_key && isset( $from_packing['cards'][ $card_key ] ) ? $from_packing['cards'][ $card_key ] : null;
						FisHotel_Shipments_Metabox::render_shipment_cost( $ship_id, $cost_cards[ $ship_id ], $cost_boxes, $cost_sources, $has_packing && isset( $packing['cards'][ $ship_id ] ) ? $packing['cards'][ $ship_id ] : null, $card_packing, $waiting_use ? $waiting : null );
						?>
					<?php endif; ?>
					<div class="fhsm-shipment-actions">
						<button type="button" class="button fhsm-recheck" data-shipment-id="<?php echo esc_attr( $ship_id ); ?>"><?php esc_html_e( 'Re-check', 'fishotel' ); ?></button>
						<button type="button" class="button fhsm-remove" data-shipment-id="<?php echo esc_attr( $ship_id ); ?>"><?php esc_html_e( 'Remove', 'fishotel' ); ?></button>
					</div>
				</div>
			<?php } catch ( \Throwable $e ) {
				$fail_id = is_object( $shipment ) && isset( $shipment->id ) ? (string) $shipment->id : '?';
				?>
				<div class="fhsm-shipment fhsm-shipment-error">
					<strong><?php esc_html_e( 'Shipment render failed', 'fishotel' ); ?>:</strong>
					<?php
					printf(
						/* translators: 1: shipment id, 2: error message */
						esc_html__( '#%1$s — %2$s', 'fishotel' ),
						esc_html( $fail_id ),
						esc_html( $e->getMessage() )
					);
					?>
				</div>
			<?php } ?>
		<?php endforeach; ?>

		<?php foreach ( $legacy_shipments as $legacy ) : ?>
			<div class="fhsm-shipment fhsm-shipment-legacy">
				<div class="fhsm-shipment-header">
					<span class="fhsm-legacy-badge"><?php esc_html_e( 'LEGACY (Phase 1)', 'fishotel' ); ?></span>
					<span class="fhsm-tracking-number"><?php echo esc_html( $legacy['tracking_number'] ); ?></span>
					<?php if ( $is_fulfillment ) : ?>
						<span class="fhsm-source-tag">
							<?php
							printf(
								/* translators: %d order ID */
								esc_html__( 'source: #%d', 'fishotel' ),
								(int) $legacy['order_id']
							);
							?>
						</span>
					<?php endif; ?>
				</div>
				<ul class="fhsm-shipment-items">
					<?php foreach ( $legacy['items'] as $litem ) : ?>
						<li><?php echo esc_html( $litem->get_name() ); ?> &times; <?php echo esc_html( (string) $litem->get_quantity() ); ?></li>
					<?php endforeach; ?>
				</ul>
				<p class="fhsm-legacy-note">
					<small><?php esc_html_e( 'Created with the old Phase 1 system. These items are covered (excluded from the "Add Shipment" form below).', 'fishotel' ); ?></small>
				</p>
			</div>
		<?php endforeach; ?>

		<?php if ( ! empty( $letters ) ) : ?>
			<?php FisHotel_Shipments_Metabox::render_letters( $letters, $is_fulfillment, $order->get_id() ); ?>
		<?php endif; ?>

		<?php if ( $has_packing && ! empty( $packing['riders'] ) ) : ?>
			<?php FisHotel_Shipments_Metabox::render_riders( $packing['riders'] ); ?>
		<?php endif; ?>

		<?php // A local pickup or an order that went in another box has its own line, printed with the mark. ?>
		<?php if ( $cost_supported && is_array( $cost_summary ) && 'label' === $ship_mode ) : ?>
			<?php FisHotel_Shipments_Metabox::render_cost_summary( $cost_summary, $waiting ); ?>
		<?php endif; ?>
	</div>

	<div class="fhsm-add-shipment">
<?php
// The v1.32.1 conditions in this form start in the first column, so that
// where they do not apply the form is, to the character, the one of
// v1.32.0 (a tag's own indent would be printed).
?>
<?php if ( ! $is_fulfillment && class_exists( 'FisHotel_Theme_Pickup' ) && ! empty( FisHotel_Theme_Pickup::box_view( $order )['open'] ) ) : // Local pickup (v1.33.0), not yet finished. ?>
		<p class="description fhsm-pickup-note"><?php esc_html_e( 'This order is a local pickup. To ship it instead, see the date box.', 'fishotel' ); ?></p>
<?php endif; ?>
<?php if ( $waiting_row && empty( $ea_items ) ) { FisHotel_Shipments_Metabox::render_waiting_cost( 'plain', $waiting, $cost_sources ); } ?>
<?php if ( $letters_closed ) : ?>
		<p><strong><?php esc_html_e( 'Items on this order:', 'fishotel' ); ?></strong></p>
<?php else : ?>
		<h3><?php esc_html_e( 'Add Shipment', 'fishotel' ); ?></h3>

		<p>
			<label for="fhsm-new-tracking"><strong><?php esc_html_e( 'Tracking number:', 'fishotel' ); ?></strong></label>
			<input type="text" id="fhsm-new-tracking" class="widefat" placeholder="1Z999AA1...">
		</p>
		<p>
			<label for="fhsm-new-carrier"><strong><?php esc_html_e( 'Carrier:', 'fishotel' ); ?></strong></label>
			<select id="fhsm-new-carrier" class="widefat">
				<option value="auto"><?php esc_html_e( 'Auto-detect', 'fishotel' ); ?></option>
				<option value="ups">UPS</option>
				<option value="usps">USPS</option>
			</select>
		</p>

		<p><strong><?php esc_html_e( 'Items in this shipment:', 'fishotel' ); ?></strong></p>
<?php endif; ?>

		<?php
		$any_uncovered = false;
		// Lines "Select all unshipped items" takes: open, and not waiting for a letter.
		$any_selectable = false;
		$any_waiting    = false;
		?>
		<?php foreach ( $items_by_source as $source_id => $group ) : ?>
			<?php if ( $is_fulfillment ) : ?>
				<h4 class="fhsm-source-heading">
					<?php
					printf(
						/* translators: %d source order ID */
						esc_html__( 'From source order #%d', 'fishotel' ),
						(int) $source_id
					);
					?>
				</h4>
			<?php endif; ?>
			<?php $source_order = isset( $group['order'] ) && $group['order'] instanceof WC_Order ? $group['order'] : null; ?>
			<ul class="fhsm-item-checkboxes">
				<?php foreach ( $group['items'] as $item_id => $item ) :
					if ( ! ( $item instanceof WC_Order_Item_Product ) ) {
						continue;
					}
					$is_covered = in_array( (int) $item_id, $covered_ids, true );
					// Covered by a letter and in no box: 'mailed' or 'printed', else ''.
					$by_letter  = isset( $letter_items[ (int) $item_id ] ) ? (string) $letter_items[ (int) $item_id ] : '';

					// Refund awareness: read the refunded quantity straight from
					// the source order this line belongs to (get_qty_refunded_for_item
					// returns a negative count). This is independent of the up-mirror,
					// so historical / kill-switched refunds are still reflected here.
					$original_qty   = (int) $item->get_quantity();
					$refunded_qty   = $source_order ? abs( (int) $source_order->get_qty_refunded_for_item( (int) $item_id ) ) : 0;
					$available_qty  = max( 0, $original_qty - $refunded_qty );
					$fully_refunded = $refunded_qty > 0 && $available_qty <= 0;
					$partial_refund = $refunded_qty > 0 && $available_qty > 0;

					// Unavailable = nothing left to ship: already shipped, gone by letter, or fully refunded.
					$is_unavailable = $is_covered || $fully_refunded;
					// Still open, but its letter label is not printed yet: it says so,
					// stays tickable by hand and is left out of "Select all".
					$waits_letter   = ! $is_unavailable && in_array( (int) $item_id, $letter_waiting, true );
					// A gift card or another item that is not shipped (v1.36.0): never in
					// the box, but ShipTracker marks the order Shipped only when every line
					// is in a shipment, so it goes with the order's tracking number.
					$not_in_box     = function_exists( 'fishotel_line_ships_in_box' ) && ! fishotel_line_ships_in_box( $item );
					if ( ! $is_unavailable ) {
						$any_uncovered = true;
						if ( $waits_letter ) {
							$any_waiting = true;
						} else {
							$any_selectable = true;
						}
					}

					$li_classes = [];
					if ( $is_covered ) {
						$li_classes[] = 'fhsm-line-item-covered';
					}
					if ( '' !== $by_letter ) {
						$li_classes[] = 'fhsm-line-item-letter';
						// Mailed: struck through like a line that left in a box.
						if ( 'mailed' === $by_letter ) {
							$li_classes[] = 'fhsm-line-item-letter-mailed';
						}
					}
					if ( $waits_letter ) {
						$li_classes[] = 'fhsm-line-item-letter-waiting';
					}
					if ( $not_in_box ) {
						$li_classes[] = 'fhsm-line-item-not-shipped';
					}
					// Strike-through only when nothing remains to ship. A partial
					// refund stays selectable (and shows "× N available").
					if ( $fully_refunded ) {
						$li_classes[] = 'fhsm-line-item-refunded';
					} elseif ( $partial_refund ) {
						$li_classes[] = 'fhsm-line-item-partial-refund';
					}
				?>
					<li class="<?php echo esc_attr( implode( ' ', $li_classes ) ); ?>">
						<label>
							<input type="checkbox"
								class="fhsm-line-item-check"
								name="line_item_ids[]"
								value="<?php echo esc_attr( $item_id ); ?>"
								data-source-id="<?php echo esc_attr( $source_id ); ?>"
								data-available-qty="<?php echo esc_attr( (string) $available_qty ); ?>"
<?php if ( $not_in_box ) : ?>
								data-not-shipped="1"
<?php endif; ?>
<?php if ( in_array( (int) $item_id, $waiting_ea_ids, true ) ) : ?>
								data-ea="1"
<?php endif; ?>
								<?php if ( $has_packing ) : ?>
									data-fish="<?php echo esc_attr( isset( $packing['item_fish'][ (int) $item_id ] ) ? $packing['item_fish'][ (int) $item_id ] : '0' ); ?>"
								<?php endif; ?>
								<?php disabled( $is_unavailable ); ?>>
							<span class="fhsm-line-item-label">
								<?php echo esc_html( $item->get_name() ); ?>
								<?php if ( $partial_refund ) : ?>
									&times; <?php
									printf(
										/* translators: %d = quantity still shippable */
										esc_html__( '%d available', 'fishotel' ),
										(int) $available_qty
									);
									?>
								<?php else : ?>
									&times; <?php echo esc_html( (string) $original_qty ); ?>
								<?php endif; ?>
							</span>
							<?php if ( '' !== $by_letter ) : ?>
								<em class="fhsm-covered-note fhsm-letter-note"><?php echo esc_html( FisHotel_Shipment_Cost::letter_item_note( 'mailed' === $by_letter, $refunded_qty > 0 ) ); ?></em>
							<?php elseif ( $is_covered && $refunded_qty > 0 ) : ?>
								<em class="fhsm-covered-note fhsm-refunded-note">[<?php esc_html_e( 'shipped & refunded', 'fishotel' ); ?>]</em>
							<?php elseif ( $is_covered ) : ?>
								<em class="fhsm-covered-note">[<?php esc_html_e( 'shipped', 'fishotel' ); ?>]</em>
							<?php elseif ( $fully_refunded ) : ?>
								<em class="fhsm-covered-note fhsm-refunded-note">[<?php esc_html_e( 'refunded', 'fishotel' ); ?>]</em>
							<?php elseif ( $waits_letter ) : ?>
								<em class="fhsm-covered-note fhsm-letter-note"><?php echo esc_html( FisHotel_Shipment_Cost::letter_waiting_note( $is_fulfillment && $source_order ? $source_order->get_order_number() : '' ) ); ?></em>
<?php elseif ( $not_in_box ) : ?>
								<em class="fhsm-covered-note fhsm-not-shipped-note"><?php esc_html_e( '— not in the box (a gift card or another item that is not shipped) — it goes with this order\'s tracking number, so the order can be marked Shipped', 'fishotel' ); ?></em>
							<?php endif; ?>
						</label>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endforeach; ?>

		<?php if ( $any_uncovered ) : ?>
<?php if ( $any_selectable ) : ?>
			<p>
				<label>
					<input type="checkbox" id="fhsm-select-all-uncovered">
					<?php esc_html_e( 'Select all unshipped items', 'fishotel' ); ?>
				</label>
			</p>
<?php endif; ?>
<?php if ( $any_waiting ) : ?>
			<p class="description fhsm-letter-waiting-hint">
				<?php
				echo $is_fulfillment
					? esc_html__( 'A sticker that goes by letter is left out of "Select all": its letter label is printed on the order it was bought on, in the USPS Letter Tracking box there. Tick it here only if it really went in this box.', 'fishotel' )
					: esc_html__( 'A sticker that goes by letter is left out of "Select all": print its letter label in the USPS Letter Tracking box. Tick it here only if it really went in this box.', 'fishotel' );
				?>
			</p>
<?php endif; ?>
			<?php // Label cost — only when ShipTracker records it, and only when a shipment can be added. ?>
			<?php if ( $cost_supported ) : ?>
				<div class="fhsm-new-cost">
					<p class="fhsm-new-cost-heading">
						<strong><?php esc_html_e( 'What this box cost to ship', 'fishotel' ); ?></strong>
						<span class="description"><?php esc_html_e( '(optional — it can be added later)', 'fishotel' ); ?></span>
					</p>
<?php if ( $waiting_use ) { FisHotel_Shipments_Metabox::render_waiting_use( $waiting, ! empty( $ea_items ) ); } ?>
					<?php
					// A source order packed with a combined box: its box is on that
					// order. (One tag with the fields: nothing is printed between
					// them, so without Misc the form is to the character the old one.)
					if ( $packing_with ) {
						FisHotel_Shipments_Metabox::render_packed_with( $packing_with );
					}
					FisHotel_Shipments_Metabox::render_cost_fields( 'fhsm-new', [], $cost_boxes, $cost_sources, $packing_add );
					?>
					<?php // Packing — opens once a box is picked, filled with what that box usually takes. ?>
					<?php if ( $has_packing ) : ?>
						<?php FisHotel_Shipments_Metabox::render_packing_block( 'fhsm-new', 'add', $packing['add'] ); ?>
					<?php endif; ?>
					<?php if ( empty( $cost_boxes ) || empty( $cost_sources ) ) : ?>
						<p class="description fhsm-new-cost-setup">
							<?php
							printf(
								/* translators: %s link to the ShipTracker settings tab */
								esc_html__( 'Your standard boxes and the places you buy labels can be saved under %s, then picked here.', 'fishotel' ),
								'<a href="' . esc_url( admin_url( 'admin.php?page=fst-settings&tab=boxes' ) ) . '">' . esc_html__( 'ShipTracker → Settings → Boxes & label costs', 'fishotel' ) . '</a>'
							);
							?>
						</p>
					<?php endif; ?>
					<?php if ( $has_packing && empty( $packing['supplies'] ) ) : ?>
						<p class="description fhsm-packing-setup">
							<?php
							printf(
								/* translators: %s link to the ShipTracker settings tab */
								esc_html__( 'Boxes, bags, heat and ice packs can be saved as supplies under %s — the packing of a box is then filled in here and counted down from your stock.', 'fishotel' ),
								'<a href="' . esc_url( admin_url( 'admin.php?page=fst-settings&tab=boxes' ) ) . '">' . esc_html__( 'ShipTracker → Settings → Boxes & label costs', 'fishotel' ) . '</a>'
							);
							?>
						</p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( 'label' !== $ship_mode ) : ?>
				<p class="description fhsm-ship-mode-ends">
					<?php
					echo 'local' === $ship_mode
						? esc_html__( 'Adding a shipment takes the "Local pickup" mark (and its packing) off this order.', 'fishotel' )
						: esc_html__( 'Adding a shipment takes the "Went in another order\'s box" mark off this order.', 'fishotel' );
					?>
				</p>
			<?php endif; ?>
			<p>
				<button type="button" class="button button-primary" id="fhsm-save-shipment">
					<?php esc_html_e( 'Add Shipment', 'fishotel' ); ?>
				</button>
				<span id="fhsm-message" class="fhsm-message" aria-live="polite"></span>
			</p>
		<?php else : ?>
			<p class="fhsm-all-covered"><em><?php echo esc_html( $all_done ); ?></em></p>
<?php if ( $line_counts['printed'] > 0 ) : // "Nothing left to ship" is not "done" while a letter is still on the desk. ?>
			<p class="fhsm-letter-todo">
				<?php
				echo $is_fulfillment
					? esc_html__( 'The letter is not mailed yet. Once it is in the mail, click Mark mailed in the USPS Letter Tracking box on the letter\'s own order.', 'fishotel' )
					: esc_html__( 'The letter is not mailed yet. Once it is in the mail, click Mark mailed in the USPS Letter Tracking box.', 'fishotel' );
				?>
			</p>
<?php endif; ?>
		<?php endif; ?>
	</div>

	<input type="hidden" id="fhsm-order-id" value="<?php echo esc_attr( $order->get_id() ); ?>">
	<?php wp_nonce_field( FisHotel_Shipments_Metabox::NONCE_ACTION, FisHotel_Shipments_Metabox::NONCE_FIELD ); ?>
</div>
