<?php
/**
 * FisHotel — Coming Soon (Arriving Soon) UI helpers
 *
 * Detection, formatting, and rendering for the "Arriving Soon" UI on
 * archive cards and the PDP. Driven entirely by the FisHotel Misc
 * plugin's `_fh_release_datetime` post meta (UNIX timestamp, UTC).
 *
 * Theme-side restyle: replaces the plugin's red ribbon / red countdown
 * / red Notify Me UI with a turquoise + gold treatment that matches
 * the QT Certificate panel and homepage CTA buttons. Defensive hook
 * removal keeps the plugin's own visual output from rendering inside
 * our wrappers.
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Return the active release timestamp for a product, or 0 if none /
 * already passed. Centralized so card and PDP gating use the same
 * source of truth.
 *
 * @param int $product_id
 * @return int UNIX timestamp (UTC), or 0.
 */
function fishotel_cs_release_ts( $product_id ) {
	$ts = (int) get_post_meta( (int) $product_id, '_fh_release_datetime', true );
	if ( ! $ts ) {
		return 0;
	}
	return $ts > current_time( 'timestamp', true ) ? $ts : 0;
}

/**
 * Format the card-level arrival line shown where the price normally sits.
 *
 *   - ≤ 7 days out: "ARRIVES IN 6D 11H 59M"
 *   - >  7 days out: "ARRIVES MAY 14"
 *
 * @param int $release_ts
 * @return string
 */
function fishotel_cs_format_card_line( $release_ts ) {
	$now  = current_time( 'timestamp', true );
	$diff = max( 0, $release_ts - $now );
	$days = (int) floor( $diff / 86400 );

	if ( $days < 7 ) {
		$h = (int) floor( ( $diff % 86400 ) / 3600 );
		$m = (int) floor( ( $diff % 3600 ) / 60 );
		return sprintf( 'Arrives in %dd %dh %dm', $days, $h, $m );
	}
	// "ARRIVES MAY 14" — site timezone, no year.
	return 'Arrives ' . wp_date( 'M j', $release_ts );
}

/**
 * Render the "Arriving Soon" tag: a blue dot and the words, in the card's
 * tag line (.fh-fish-card__tag-line, under the picture — v1.37.0; until
 * then a pill on the picture). Used by template-parts/product/fish-card.php
 * and the related products of single-product.php. Echoes nothing for a
 * product with no coming arrival.
 */
function fishotel_cs_render_card_badge( $product_id ) {
	if ( ! fishotel_cs_release_ts( $product_id ) ) {
		return;
	}
	echo '<span class="fh-fish-card__tag" data-state="arriving">Arriving Soon</span>';
}

/**
 * Render the card-level arrival line (replaces the plugin's red box).
 * Caller decides where in the card body to drop it.
 */
function fishotel_cs_render_card_line( $product_id ) {
	$ts = fishotel_cs_release_ts( $product_id );
	if ( ! $ts ) {
		return;
	}
	echo '<span class="fh-cs-arrival-line">' . esc_html( fishotel_cs_format_card_line( $ts ) ) . '</span>';
}

/**
 * Render the PDP "Arrival Panel" — replaces the QT cert + variation
 * form + ATC + trust strip when a product is on a future release.
 *
 * Mirrors the QT Certificate panel pattern with a turquoise left
 * border accent. Notify button routes to /newsletter/ so all arrival
 * sign-ups funnel into the single newsletter list.
 *
 * A fish in its observation week (v1.32.0): single-product.php passes
 * $obs from FisHotel_QT_Record::panel() (inc/qt-record.php) when the Clean
 * Room's stored answer says every group is in observation and released at
 * this very moment. The panel then reads "In Observation", the Received
 * line, a small "Finished QT" label over the same moment written
 * "Sat 12-05-26 · 9:00 AM CST" (the moment the fish is ready: the
 * customer's Finished QT day), "N available when ready" and "Notify Me
 * When Ready" (the owner's two customer words since theme 1.35.0: no
 * customer reads "release" or "Ready to ship" anywhere). Without $obs (every other product, every other
 * answer) it prints exactly as 1.31.0 but for one phrase: "N available at
 * release" reads "N available when ready" there too.
 *
 * @param WC_Product $product
 * @param int        $release_ts
 * @param array|null $obs        [ 'checkin_line' => HTML built by FisHotel_QT_Record ], or null.
 */
function fishotel_cs_render_arrival_panel( $product, $release_ts, $obs = null ) {
	$date_line = wp_date( 'l, F j · g:i A T', $release_ts );

	$obs_date = '';
	$obs_line = '';
	if ( is_array( $obs ) && isset( $obs['checkin_line'] ) && is_string( $obs['checkin_line'] ) && class_exists( 'FisHotel_Theme_US_Dates' ) ) {
		// The same moment, once: the weekday, the day as the US-date helper
		// writes it, and the time in the zone the 1.31.0 line uses.
		$obs_date = '<span class="fh-arrival-panel__k">Finished QT</span> <time datetime="' . esc_attr( gmdate( 'c', (int) $release_ts ) ) . '">'
			. esc_html( wp_date( 'D', $release_ts ) . ' ' . FisHotel_Theme_US_Dates::show( wp_date( 'Y-m-d', $release_ts ) ) . ' · ' . wp_date( 'g:i A T', $release_ts ) )
			. '</time>';
		$obs_line = wp_kses( $obs['checkin_line'], [ 'span' => [ 'class' => true ], 'time' => [ 'datetime' => true ] ] );
	} else {
		$obs = null;
	}

	$now = current_time( 'timestamp', true );
	$diff = max( 0, $release_ts - $now );
	$days = (int) floor( $diff / 86400 );
	$hours = (int) floor( ( $diff % 86400 ) / 3600 );
	$mins = (int) floor( ( $diff % 3600 ) / 60 );

	$price_html = $product->get_price_html();
	$stock_qty  = fishotel_cs_total_stock( $product );
	$avail_line = $price_html;
	if ( $stock_qty > 0 ) {
		$avail_line .= ' <span class="fh-arrival-panel__avail-sep">·</span> ' . sprintf(
			/* translators: %d is stock count */
			esc_html( _n( '%d available when ready', '%d available when ready', $stock_qty, 'fishotel' ) ),
			$stock_qty
		);
	}

	$sizes      = fishotel_cs_size_options( $product );
	$notify_url = home_url( '/newsletter/' );
	?>
	<div class="fh-arrival-panel" data-fh-countdown="<?php echo esc_attr( $release_ts ); ?>">
		<div class="fh-arrival-panel__eyebrow"><?php echo $obs ? 'In Observation' : 'Arriving Soon'; ?></div>
<?php if ( $obs ) : ?>
		<div class="fh-arrival-panel__record"><?php echo $obs_line; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses above ?></div>
<?php endif; ?>
		<div class="fh-arrival-panel__date"><?php echo $obs ? $obs_date : esc_html( $date_line ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built ?></div>
		<div class="fh-arrival-panel__countdown">
			<span class="fh-arrival-panel__seg"><span data-d><?php echo (int) $days; ?></span> Days</span>
			<span class="fh-arrival-panel__bullet" aria-hidden="true">·</span>
			<span class="fh-arrival-panel__seg"><span data-h><?php echo (int) $hours; ?></span> Hours</span>
			<span class="fh-arrival-panel__bullet" aria-hidden="true">·</span>
			<span class="fh-arrival-panel__seg"><span data-m><?php echo (int) $mins; ?></span> Min</span>
		</div>
		<div class="fh-arrival-panel__avail"><?php echo wp_kses_post( $avail_line ); ?></div>
		<?php if ( ! empty( $sizes ) ) : ?>
		<div class="fh-arrival-panel__sizes">
			<span class="fh-arrival-panel__sizes-label">Sizes</span>
			<?php foreach ( $sizes as $size ) : ?>
				<span class="fh-arrival-panel__bullet" aria-hidden="true">·</span>
				<span class="fh-arrival-panel__seg<?php echo empty( $size['available'] ) ? ' unavailable' : ''; ?>"><?php echo esc_html( $size['label'] ); ?></span>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
		<a href="<?php echo esc_url( $notify_url ); ?>" class="fh-btn fh-btn--ghost fh-btn--full fh-arrival-panel__btn">
			<?php if ( $obs ) { esc_html_e( 'Notify Me When Ready', 'fishotel' ); } else { esc_html_e( 'Notify Me on Arrival', 'fishotel' ); } ?>
		</a>
	</div>
	<?php
}

/**
 * Total stock for a product. For variable products WC's own
 * get_stock_quantity() returns null (stock is per-variation), so sum
 * across published purchasable variations.
 *
 * @return int 0 when not numeric / unmanaged.
 */
function fishotel_cs_total_stock( $product ) {
	if ( ! $product instanceof WC_Product ) {
		return 0;
	}
	if ( $product->is_type( 'variable' ) ) {
		$total = 0;
		foreach ( $product->get_children() as $child_id ) {
			$child = wc_get_product( $child_id );
			if ( ! $child || ! $child->exists() ) continue;
			if ( $child->get_status() !== 'publish' ) continue;
			$q = $child->get_stock_quantity();
			if ( is_numeric( $q ) ) {
				$total += (int) $q;
			}
		}
		return $total;
	}
	$q = $product->get_stock_quantity();
	return is_numeric( $q ) ? (int) $q : 0;
}

/**
 * Available size options for a variable product. Returns one tuple per
 * unique size term with the display label and whether at least one
 * variation carrying that size is currently in stock — mirrors the
 * post-release PDP button dimming so customers see the same
 * available / unavailable signal before and after release.
 *
 * Empty array for simple products or variables with no published
 * variations.
 *
 * @param WC_Product $product
 * @return array<int, array{label:string, available:bool}>
 */
function fishotel_cs_size_options( $product ) {
	if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) ) {
		return [];
	}
	$attrs = $product->get_variation_attributes();
	if ( empty( $attrs ) ) {
		return [];
	}
	// Prefer an attribute key matching /size/ (handles pa_size, size,
	// attribute_pa_size, etc.). Otherwise use the first attribute.
	$picked_key = null;
	$picked     = null;
	foreach ( $attrs as $key => $values ) {
		if ( stripos( $key, 'size' ) !== false ) {
			$picked_key = (string) $key;
			$picked     = $values;
			break;
		}
	}
	if ( $picked === null ) {
		$picked_key = (string) key( $attrs );
		$picked     = reset( $attrs );
	}

	// Map slug => in-stock? for the picked attribute. Variations matching
	// the "any" value of an attribute (empty string) cover every size, so
	// track that as a separate flag and short-circuit the per-size check.
	$attr_key     = 'attribute_' . sanitize_title( $picked_key );
	$in_stock     = [];
	$any_in_stock = false;
	foreach ( $product->get_available_variations() as $v ) {
		if ( empty( $v['is_in_stock'] ) || empty( $v['attributes'] ) ) continue;
		if ( ! array_key_exists( $attr_key, $v['attributes'] ) ) continue;
		$val = (string) $v['attributes'][ $attr_key ];
		if ( $val === '' ) {
			$any_in_stock = true;
		} else {
			$in_stock[ sanitize_title( $val ) ] = true;
		}
	}

	// `get_variation_attributes()` returns slugs for taxonomy attrs, so
	// resolve each to its term name before display — otherwise terms
	// with non-URL-safe characters (`"`, `.`, `<`, `>`, `+`) surface as
	// stripped slugs like "1" / "2-3-5" instead of "<1\"" / "2-3.5\"".
	$out  = [];
	$seen = [];
	foreach ( (array) $picked as $val ) {
		$val = trim( (string) $val );
		if ( $val === '' ) continue;
		$label = function_exists( 'fishotel_variation_option_label' )
			? fishotel_variation_option_label( $picked_key, $val )
			: $val;
		if ( $label === '' || isset( $seen[ $label ] ) ) continue;
		$seen[ $label ] = true;
		$out[]          = [
			'label'     => $label,
			'available' => $any_in_stock || isset( $in_stock[ sanitize_title( $val ) ] ),
		];
	}
	return $out;
}

/**
 * Best-effort suppression of the plugin's own Coming Soon UI. Walks
 * the WC hook callbacks and unsets any whose class/method signals
 * Coming Soon rendering. Runs late on init so the plugin has finished
 * registering its hooks first. The CSS in woocommerce.css is the
 * belt-and-braces fallback if a callback uses a name we don't catch.
 */
add_action( 'init', function () {
	$hooks = [
		'woocommerce_single_product_summary',
		'woocommerce_before_single_product_summary',
		'woocommerce_after_single_product_summary',
		'woocommerce_before_shop_loop_item',
		'woocommerce_before_shop_loop_item_title',
		'woocommerce_shop_loop_item_title',
		'woocommerce_after_shop_loop_item_title',
		'woocommerce_after_shop_loop_item',
	];
	$pattern = '/coming[\s_-]?soon|notify[\s_-]?me|arrival[\s_-]?panel|cs[\s_-]?(countdown|ribbon|badge|notify|panel)|release[\s_-]?date|fhmisc|fh[\s_-]?cs/i';

	foreach ( $hooks as $hook_name ) {
		if ( empty( $GLOBALS['wp_filter'][ $hook_name ] ) ) {
			continue;
		}
		$hook = $GLOBALS['wp_filter'][ $hook_name ];
		if ( ! is_object( $hook ) || empty( $hook->callbacks ) ) {
			continue;
		}
		foreach ( $hook->callbacks as $priority => $cbs ) {
			foreach ( $cbs as $key => $cb ) {
				$fn = isset( $cb['function'] ) ? $cb['function'] : null;
				$class = '';
				$method = '';
				if ( is_array( $fn ) ) {
					$class  = is_object( $fn[0] ) ? get_class( $fn[0] ) : (string) $fn[0];
					$method = isset( $fn[1] ) ? (string) $fn[1] : '';
				} elseif ( is_string( $fn ) ) {
					$method = $fn;
				}
				if ( preg_match( $pattern, $class . ' ' . $method ) ) {
					unset( $hook->callbacks[ $priority ][ $key ] );
				}
			}
		}
	}
}, 30 );
