<?php
/**
 * FisHotel — Past Stays (orders table).
 *
 * @package FisHotel
 * @var bool   $has_orders
 * @var object $customer_orders
 * @var int    $current_page
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_before_account_orders', $has_orders );
?>

<?php if ( $has_orders ) : ?>

	<table class="fh-orders-table">
		<thead>
			<tr>
				<th class="col-number"><?php esc_html_e( 'RESERVATION #', 'fishotel' ); ?></th>
				<th class="col-date"><?php esc_html_e( 'DATE', 'fishotel' ); ?></th>
				<th class="col-delivery"><?php esc_html_e( 'DELIVERY DATE', 'fishotel' ); ?></th>
				<th class="col-status"><?php esc_html_e( 'STATUS', 'fishotel' ); ?></th>
				<th class="col-total"><?php esc_html_e( 'TOTAL', 'fishotel' ); ?></th>
				<th class="col-actions"></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $customer_orders->orders as $order ) : ?>
				<tr class="fh-orders-row">
					<td class="col-number" data-title="<?php esc_attr_e( 'Reservation #', 'fishotel' ); ?>">
						<a href="<?php echo esc_url( $order->get_view_order_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a>
					</td>
					<td class="col-date" data-title="<?php esc_attr_e( 'Date', 'fishotel' ); ?>">
						<?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?>
					</td>
					<td class="col-delivery" data-title="<?php esc_attr_e( 'Delivery Date', 'fishotel' ); ?>">
						<?php
						// A local pickup with its day (v1.33.0): "Pickup · Dec 5, 2026".
						$pickup_text   = function_exists( 'fishotel_theme_account_pickup_text' ) ? fishotel_theme_account_pickup_text( $order ) : '';
						$delivery_date = '' !== $pickup_text ? '' : ( function_exists( 'fishotel_get_effective_delivery_date' )
							? fishotel_get_effective_delivery_date( $order )
							: (string) $order->get_meta( '_fishotel_shipping_date' ) );
						$delivery_ts   = '' !== $delivery_date ? strtotime( $delivery_date ) : false;
						if ( '' !== $pickup_text ) {
							echo esc_html( $pickup_text );
						} elseif ( $delivery_ts ) {
							echo esc_html( date_i18n( 'M j, Y', $delivery_ts ) );
							if ( class_exists( 'FisHotel_Self_Serve_Date' ) && FisHotel_Self_Serve_Date::can_change( $order ) ) {
								printf(
									' <a class="fh-orders-row__change-link" href="%s">%s</a>',
									esc_url( $order->get_view_order_url() . '#fh-change-date' ),
									esc_html__( '(change)', 'fishotel' )
								);
							}
						} else {
							echo '<span class="fh-orders-row__no-delivery">—</span>';
						}
						?>
					</td>
					<td class="col-status" data-title="<?php esc_attr_e( 'Status', 'fishotel' ); ?>">
						<?php echo fishotel_account_status_pill( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</td>
					<td class="col-total" data-title="<?php esc_attr_e( 'Total', 'fishotel' ); ?>">
						<?php echo wp_kses_post( $order->get_formatted_order_total() ); ?>
					</td>
					<td class="col-actions">
						<?php
						// Every WC account action, not just View: Pay / Cancel
						// only exist for pending / failed orders, so a customer
						// can retry an abandoned payment from Past Stays. View
						// goes last so its arrow reads as the trailing action.
						$row_actions = wc_get_account_orders_actions( $order );
						if ( isset( $row_actions['view'] ) ) {
							$view_action = $row_actions['view'];
							unset( $row_actions['view'] );
							$row_actions['view'] = $view_action;
						}
						foreach ( $row_actions as $action_key => $action ) :
							$action_key = sanitize_html_class( $action_key );
							?>
							<a class="fh-orders-row__view fh-orders-row__action--<?php echo esc_attr( $action_key ); ?>" href="<?php echo esc_url( $action['url'] ); ?>"<?php
								// Cancel is a nonced GET that cancels on arrival (no
								// undo, stock hold released) — confirm a tap first.
								if ( 'cancel' === $action_key ) {
									echo ' onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Cancel this order?', 'fishotel' ) ) ) . ');"';
								}
							?>>
								<?php echo 'view' === $action_key ? esc_html__( 'VIEW →', 'fishotel' ) : esc_html( $action['name'] ); ?>
							</a>
						<?php endforeach; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( 1 < $customer_orders->max_num_pages ) : ?>
		<nav class="fh-orders-pagination" aria-label="<?php esc_attr_e( 'Orders pagination', 'fishotel' ); ?>">
			<?php if ( 1 !== $current_page ) : ?>
				<a class="fh-orders-pagination__link" href="<?php echo esc_url( wc_get_endpoint_url( 'orders', $current_page - 1 ) ); ?>"><?php esc_html_e( '← PREVIOUS', 'fishotel' ); ?></a>
			<?php endif; ?>

			<?php for ( $i = 1; $i <= $customer_orders->max_num_pages; $i++ ) : ?>
				<a class="fh-orders-pagination__num<?php echo $i === $current_page ? ' is-active' : ''; ?>"
				   href="<?php echo esc_url( wc_get_endpoint_url( 'orders', $i ) ); ?>"><?php echo esc_html( $i ); ?></a>
			<?php endfor; ?>

			<?php if ( $current_page !== (int) $customer_orders->max_num_pages ) : ?>
				<a class="fh-orders-pagination__link" href="<?php echo esc_url( wc_get_endpoint_url( 'orders', $current_page + 1 ) ); ?>"><?php esc_html_e( 'NEXT →', 'fishotel' ); ?></a>
			<?php endif; ?>
		</nav>
	<?php endif; ?>

<?php else : ?>

	<div class="fh-card fh-empty-state">
		<span class="fh-corner fh-corner--tr" aria-hidden="true"></span>
		<span class="fh-corner fh-corner--bl" aria-hidden="true"></span>
		<h3 class="fh-empty-state__title"><?php echo esc_html( fishotel_account_text( 'fh_account_empty_orders_title' ) ); ?></h3>
		<p class="fh-empty-state__line"><?php echo esc_html( fishotel_account_text( 'fh_account_empty_orders_subtitle' ) ); ?></p>
		<a class="fh-btn fh-btn--primary" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>">
			<?php esc_html_e( 'BROWSE THE LOBBY', 'fishotel' ); ?>
		</a>
	</div>

<?php endif; ?>

<?php do_action( 'woocommerce_after_account_orders', $has_orders ); ?>
