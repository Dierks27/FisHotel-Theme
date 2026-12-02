<?php
/**
 * FisHotel_Card_Price — the price row of a shop card whose product cannot
 * be bought (v1.34.0).
 *
 * The product page calls a simple or variable product that is not
 * purchasable "unavailable" (woocommerce/single-product.php, v1.31.2: no
 * price WooCommerce could sell at) and prints "Not available right now".
 * WooCommerce puts a product on the shop grid by its STOCK, not its price,
 * so such a fish can still be on the grid (a size marked in stock with an
 * empty price box). Its card printed an empty price row and the cards did
 * not line up. Now its footer says "Unavailable" and, when a price is
 * still known, "Last listed $X" — muted, nothing to click but the card
 * itself, never "Add to cart". ("Last price" was not used: in shop talk
 * it can read as a final, lowest offer.)
 *
 * The last price, in this order:
 *   1. the lowest regular price still stored on the product (simple) or on
 *      any of its sizes, switched off or sold out included — WooCommerce
 *      keeps a size's price box when the size is switched off or sold out;
 *   2. else the price the theme remembered when a price box was emptied
 *      (product meta _fh_last_price, written from v1.34.0 on: a size's or a
 *      simple product's "Regular price" box emptied, or a priced size
 *      deleted);
 *   3. else the Selling Price the FisHotel Batch plugin keeps on the
 *      product (_fishotel_selling_price): Batch copies it into Regular
 *      price, and when Regular price is emptied it keeps its own copy —
 *      so a fish whose box was emptied before 1.34.0 still has a price;
 *   4. else nothing: "Unavailable" alone.
 * The regular price is shown, not a sale price: it is what was listed.
 * No order is read: a price agreed with one customer is never shown.
 *
 * The rules (last_price(), pick(), footer_html(), should_remember()) are
 * pure and covered by tests/card-unavailable-test.php.
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

final class FisHotel_Card_Price {

	/** Product meta: the last price a price box held before it was emptied. */
	const META_LAST = '_fh_last_price';

	/** Product meta the FisHotel Batch plugin keeps (read only). */
	const META_SELLING = '_fishotel_selling_price';

	/** Product ids being deleted for good right now (their meta is going too). */
	private static $deleting = [];

	/* ───────────── pure ───────────── */

	/**
	 * The lowest real price among stored values.
	 *
	 * @param array $values Stored prices (strings as WooCommerce keeps them).
	 * @return array|null [ 'amount' => float, 'many' => bool ] — many: the values hold different prices.
	 */
	public static function last_price( array $values ) {
		$prices = [];
		foreach ( $values as $value ) {
			if ( is_numeric( $value ) && (float) $value > 0 ) {
				$prices[ number_format( (float) $value, 4, '.', '' ) ] = (float) $value;
			}
		}
		if ( ! $prices ) {
			return null;
		}
		return [ 'amount' => min( $prices ), 'many' => count( $prices ) > 1 ];
	}

	/**
	 * Stored prices first, else the remembered one, else Batch's Selling Price.
	 *
	 * @param array $stored     The product's / its sizes' regular prices.
	 * @param mixed $remembered _fh_last_price.
	 * @param mixed $selling    _fishotel_selling_price (FisHotel Batch).
	 * @return array|null As last_price().
	 */
	public static function pick( array $stored, $remembered, $selling = null ) {
		foreach ( [ $stored, [ $remembered ], [ $selling ] ] as $values ) {
			$last = self::last_price( $values );
			if ( null !== $last ) {
				return $last;
			}
		}
		return null;
	}

	/**
	 * The footer's price row.
	 *
	 * @param array|null $last       As last_price().
	 * @param string     $price_html The amount as wc_price() writes it.
	 * @return string
	 */
	public static function footer_html( $last, $price_html ) {
		$html = '<span class="fh-fish-card__price fh-fish-card__price--unavailable">'
			. '<span class="fh-fish-card__unavailable">' . esc_html__( 'Unavailable', 'fishotel' ) . '</span>';
		if ( is_array( $last ) ) {
			$html .= ' <span class="fh-fish-card__last">'
				. ( ! empty( $last['many'] ) ? esc_html__( 'Last listed from', 'fishotel' ) : esc_html__( 'Last listed', 'fishotel' ) )
				. ' ' . $price_html . '</span>';
		}
		return $html . '</span>';
	}

	/**
	 * Is a deleted meta value a price box worth remembering?
	 *
	 * @param string $meta_key
	 * @param string $post_type
	 * @param string $product_type 'simple', 'variable', … for a product post ('' otherwise).
	 * @param mixed  $value        The value being deleted.
	 * @return bool
	 */
	public static function should_remember( $meta_key, $post_type, $product_type, $value ) {
		if ( '_regular_price' !== $meta_key || ! is_numeric( $value ) || (float) $value <= 0 ) {
			return false;
		}
		if ( 'product_variation' === $post_type ) {
			return true;
		}
		// A variable parent's price is a copy WooCommerce deletes on every save.
		return 'product' === $post_type && 'simple' === $product_type;
	}

	/* ───────────── WordPress ───────────── */

	/** Hooks. */
	public static function init() {
		add_action( 'delete_post_meta', [ __CLASS__, 'remember' ], 10, 4 );
		add_action( 'before_delete_post', [ __CLASS__, 'deleting_start' ], 1 );
		add_action( 'deleted_post', [ __CLASS__, 'deleting_end' ], 99 );
	}

	/** before_delete_post: this post's meta is about to go with it — remember nothing for it. */
	public static function deleting_start( $post_id ) {
		self::$deleting[ (int) $post_id ] = true;
	}

	/** deleted_post: done. */
	public static function deleting_end( $post_id ) {
		unset( self::$deleting[ (int) $post_id ] );
	}

	/**
	 * The product page's "unavailable" (single-product.php), for a card: a
	 * simple or variable product that is not purchasable — and not a gift
	 * card, a Coming Soon product or an Amazon medication, which have their
	 * own panels and lines.
	 *
	 * @param WC_Product $product
	 * @return bool
	 */
	public static function is_unavailable( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return false;
		}
		// The product page's own rule, word for word.
		$is_unavailable = in_array( $product->get_type(), [ 'simple', 'variable' ], true ) && ! $product->is_purchasable();
		if ( ! $is_unavailable ) {
			return false;
		}
		if ( 'yes' === $product->get_meta( '_gift_card' ) ) {
			return false;
		}
		if ( function_exists( 'fishotel_cs_release_ts' ) && fishotel_cs_release_ts( $product->get_id() ) ) {
			return false;
		}
		if ( function_exists( 'fishotel_med_is_amazon_panel' ) && fishotel_med_is_amazon_panel( $product ) ) {
			return false;
		}
		return true;
	}

	/**
	 * The card footer's price row for an unavailable product.
	 *
	 * @param WC_Product $product
	 * @return string
	 */
	public static function render( $product ) {
		$stored = [];
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) { // published and switched-off sizes
				$stored[] = get_post_meta( (int) $child_id, '_regular_price', true );
			}
		} else {
			$stored[] = $product->get_regular_price( 'edit' );
		}
		$last = self::pick( $stored, $product->get_meta( self::META_LAST ), $product->get_meta( self::META_SELLING ) );
		return self::footer_html( $last, $last ? wc_price( $last['amount'] ) : '' );
	}

	/**
	 * delete_post_meta: a price box about to be emptied (or a priced size
	 * deleted) — keep its value on the product as the last price.
	 *
	 * @param int[]  $meta_ids
	 * @param int    $object_id
	 * @param string $meta_key
	 * @param mixed  $meta_value The value asked for ('' when any).
	 */
	public static function remember( $meta_ids, $object_id, $meta_key, $meta_value ) {
		if ( '_regular_price' !== $meta_key ) {
			return;
		}
		$object_id = (int) $object_id;
		$post_type = (string) get_post_type( $object_id );
		if ( ! in_array( $post_type, [ 'product', 'product_variation' ], true ) ) {
			return;
		}
		$value = is_scalar( $meta_value ) && '' !== (string) $meta_value ? $meta_value : get_post_meta( $object_id, '_regular_price', true );
		$type  = '';
		if ( 'product' === $post_type ) {
			$terms = get_the_terms( $object_id, 'product_type' );
			$type  = ( is_array( $terms ) && isset( $terms[0]->slug ) ) ? (string) $terms[0]->slug : 'simple';
		}
		if ( ! self::should_remember( $meta_key, $post_type, $type, $value ) ) {
			return;
		}
		$product_id = 'product_variation' === $post_type ? (int) wp_get_post_parent_id( $object_id ) : $object_id;
		if ( isset( self::$deleting[ $product_id ] ) ) {
			return; // the product itself is being deleted: a row written now would be left behind
		}
		if ( $product_id > 0 ) {
			update_post_meta( $product_id, self::META_LAST, wc_format_decimal( $value ) );
		}
	}
}

FisHotel_Card_Price::init();
