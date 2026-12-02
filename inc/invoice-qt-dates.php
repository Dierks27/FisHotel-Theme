<?php
/**
 * FisHotel_Invoice_QT_Dates — quarantine dates beside the fish lines of an
 * invoice (v1.34.0) — PARKED: off unless turned on by a filter.
 *
 * Why parked: the Clean Room's stored answer describes the fish of a
 * product that are still FOR SALE (groups with a fish nobody holds). Once a
 * customer's invoice is in an order, the customer's own fish are held, so
 * that answer describes OTHER fish of the same kind, or nothing — and a
 * customer would read another group's days as their own fish's. Until the
 * FisHotel Misc plugin can answer for each invoice line from the group it is
 * reserved in, nothing here prints. Ticking "Show real quarantine dates on
 * fish pages" does NOT turn this on: it needs
 *     add_filter( 'fishotel_invoice_qt_dates', '__return_true' );
 * as well (enabled()). With the gate off nothing is looked up at all.
 * Before turning it on, also: an invoice page with dates must not be kept
 * in the page cache (Breeze/Varnish), e-mails and the PDF should print only
 * past days (never an "Expected release" that cannot be updated), the
 * order view / e-mail / PDF lines should say "Quarantine", lines split by
 * <br> on the invoice page are not marked, and the checkout's narrow item
 * column on a phone wraps the words one by one.
 *
 * A customer who pre-bought a fish looks at the invoice, not the shop. Each
 * fish line of an invoice shows that fish's check-in day and its release
 * day, from the SAME source as the fish pages: the Clean Room's stored
 * answer, read through FisHotel_QT_Record::answer() (inc/qt-record.php) and
 * checked by FisHotel_QT_Record::clean(). So the same switch — "Show real
 * quarantine dates on fish pages" in the FisHotel Misc plugin's Clean Room
 * settings — turns them on and off: switch off (or Misc missing or older,
 * the record stale or broken) and nothing new is printed anywhere.
 *
 * What a line shows (MM-DD-YY, FisHotel_Theme_US_Dates):
 *   released     "Checked in 10-30-26 · Released 11-27-26" (or "Checked in
 *                on different days · All released by …", as the fish page);
 *   observation  "Checked in 11-07-26 · Expected release 12-05-26";
 *   anything else (in a QT tank, waiting, mixed, no record): nothing — the
 *   record holds no days for those.
 * Only the state's days are ever printed: no tank, batch, supplier, count
 * or cost (the record holds none).
 *
 * Which fish a line is: the product (and size) the invoice's own lines name
 * (`_fh_invoice_lines` JSON with a product id), else the one published
 * Quarantined Fish product whose name is the line's name (letter case and
 * spaces aside). No product, two products with that name, or a product
 * that is not a fish: nothing.
 *
 * Where (decided per place, see the README):
 *   - the invoice's own page: beside each fish line of its list
 *     (single-product.php → product_description());
 *   - cart and checkout: one "Quarantine dates" row under the invoice
 *     (woocommerce_get_item_data, after the "Includes" row);
 *   - order confirmation, My Account order view, customer e-mails: under
 *     each fish line (woocommerce_order_item_meta_end — the wp-admin order
 *     screen does not fire it and is unchanged);
 *   - the PDF invoice (WP Overnight, wpo_wcpdf_after_item_meta, invoice
 *     only — the packing slip is unchanged).
 * An ordinary shop order (no invoice) gets nothing: its fish were bought
 * on the fish page, which already shows the dates.
 *
 * The rules (lines_for(), text(), html(), name_key(), annotate_list()) are
 * pure; tests/invoice-qt-dates-test.php covers them and every place.
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/us-dates.php';

final class FisHotel_Invoice_QT_Dates {

	/** Name key => product id (0 for none), per request. */
	private static $by_name = [];

	/* ───────────── pure ───────────── */

	/**
	 * The words for one line, from Misc's answer for its product.
	 *
	 * @param mixed  $facts    What Misc returned for the product.
	 * @param string $size_key The line's size key ('' when it has no size of its own).
	 * @param string $today    The site's day, Y-m-d.
	 * @return array|null [ [ label, Y-m-d|null ], [ label, Y-m-d ] ], or null for nothing.
	 */
	public static function lines_for( $facts, $size_key, $today ) {
		if ( ! class_exists( 'FisHotel_QT_Record' ) ) {
			return null;
		}
		$facts = FisHotel_QT_Record::clean( $facts, $today );
		if ( null === $facts ) {
			return null;
		}
		$size_key = (string) $size_key;
		if ( '' === $size_key || $facts['unsized'] ) {
			$answer = $facts['all'];
		} elseif ( isset( $facts['sizes'][ $size_key ] ) ) {
			$answer = $facts['sizes'][ $size_key ];
		} else {
			return null; // a size the record does not know
		}
		if ( 'released' === $answer['state'] ) {
			return FisHotel_QT_Record::lines( $answer );
		}
		if ( 'observation' === $answer['state'] ) {
			$lines = FisHotel_QT_Record::lines( $answer );
			return [ $lines[0], [ 'Expected release', $answer['release_to'] ] ];
		}
		return null;
	}

	/** "Checked in 10-30-26 · Released 11-27-26". */
	public static function text( array $lines ) {
		$parts = [];
		foreach ( $lines as $line ) {
			$parts[] = $line[0] . ( isset( $line[1] ) && null !== $line[1] ? ' ' . FisHotel_Theme_US_Dates::show( $line[1] ) : '' );
		}
		return implode( ' · ', $parts );
	}

	/** The same words as HTML: each label and each date in its own span (a date never breaks at its dashes). */
	public static function html( array $lines ) {
		$parts = [];
		foreach ( $lines as $line ) {
			$parts[] = '<span class="fh-inv-qt__k">' . esc_html( $line[0] ) . '</span>'
				. ( isset( $line[1] ) && null !== $line[1] ? ' <span class="fh-inv-qt__d">' . esc_html( FisHotel_Theme_US_Dates::show( $line[1] ) ) . '</span>' : '' );
		}
		return '<span class="fh-inv-qt">' . implode( ' · ', $parts ) . '</span>';
	}

	/** A name as compared: letter case, spaces, dashes and quotes aside. */
	public static function name_key( $name ) {
		$name = html_entity_decode( (string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$name = str_replace( [ "\xE2\x80\x93", "\xE2\x80\x94", "\xE2\x80\x98", "\xE2\x80\x99", "\xE2\x80\x9C", "\xE2\x80\x9D", "\xC2\xA0" ], [ '-', '-', "'", "'", '"', '"', ' ' ], $name );
		$name = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
		return trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
	}

	/**
	 * The invoice's list as the product page prints it (rich() HTML): each
	 * fish line ("Blue Tang x2 — $90", read by FisHotel_Invoice_Lines'
	 * grammar) gets ' ' + $for_name( name ) before its </li> when that is
	 * not ''. Every other byte stays.
	 *
	 * @param string   $html
	 * @param callable $for_name name => HTML ('' for nothing).
	 * @return string
	 */
	public static function annotate_list( $html, callable $for_name ) {
		if ( ! class_exists( 'FisHotel_Invoice_Lines' ) ) {
			return (string) $html;
		}
		$out = preg_replace_callback(
			'~<li>(.*?)</li>~s',
			function ( $m ) use ( $for_name ) {
				$line = FisHotel_Invoice_Lines::parse_line( FisHotel_Invoice_Lines::clean_text( $m[1] ) );
				if ( 'fish' !== $line['kind'] ) {
					return $m[0];
				}
				$add = (string) $for_name( $line['name'] );
				return '' === $add ? $m[0] : '<li>' . $m[1] . ' ' . $add . '</li>';
			},
			(string) $html
		);
		return null === $out ? (string) $html : $out;
	}

	/* ───────────── WordPress ───────────── */

	/** Hooks. */
	public static function init() {
		add_filter( 'woocommerce_get_item_data', [ __CLASS__, 'cart_item' ], 20, 2 );
		add_action( 'woocommerce_order_item_meta_end', [ __CLASS__, 'order_item' ], 20, 4 );
		add_action( 'wpo_wcpdf_after_item_meta', [ __CLASS__, 'pdf_item' ], 10, 3 );
	}

	/** Forget the names looked up during this request (the tests). */
	public static function forget() {
		self::$by_name = [];
	}

	/**
	 * The invoice dates' own gate: off unless the filter
	 * 'fishotel_invoice_qt_dates' returns true. The fish-page switch alone
	 * never turns them on (see the top of this file).
	 *
	 * @return bool
	 */
	public static function enabled() {
		return function_exists( 'apply_filters' ) && true === apply_filters( 'fishotel_invoice_qt_dates', false );
	}

	/**
	 * The words for one invoice line, or null.
	 *
	 * @param string $name         The line's fish name.
	 * @param int    $product_id   The product the invoice's lines name (0 for none).
	 * @param int    $variation_id Its size (0 for none).
	 * @return array|null
	 */
	public static function dates( $name, $product_id = 0, $variation_id = 0 ) {
		if ( ! self::enabled() || ! class_exists( 'FisHotel_QT_Record' ) || ! FisHotel_QT_Record::available() ) {
			return null; // parked, or Misc missing or older: nothing, and nothing looked up
		}
		$product_id   = (int) $product_id;
		$variation_id = (int) $variation_id;
		$size_key     = '';
		if ( $product_id > 0 && 'product_variation' === get_post_type( $product_id ) ) {
			$variation_id = $product_id;
			$variation    = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
			$product_id   = $variation ? (int) $variation->get_parent_id() : 0;
		}
		if ( $product_id <= 0 ) {
			$product_id = self::product_for_name( $name );
		}
		if ( $product_id <= 0 || ! function_exists( 'fishotel_is_quarantined_fish' ) || ! fishotel_is_quarantined_fish( $product_id ) ) {
			return null;
		}
		if ( $variation_id > 0 ) {
			$size_key = self::size_key( $variation_id );
		}
		return self::lines_for( FisHotel_QT_Record::answer( $product_id ), $size_key, wp_date( 'Y-m-d' ) );
	}

	/**
	 * woocommerce_get_item_data (cart, checkout): one "Quarantine dates" row
	 * under an invoice, naming each fish line that has dates.
	 */
	public static function cart_item( $item_data, $cart_item ) {
		if ( ! self::enabled() ) {
			return $item_data;
		}
		$product = ( is_array( $cart_item ) && isset( $cart_item['data'] ) ) ? $cart_item['data'] : null;
		if ( ! $product instanceof WC_Product || ! class_exists( 'FisHotel_Invoice_Lines' ) || ! FisHotel_Invoice_Lines::is_invoice_product( $product ) ) {
			return $item_data;
		}
		$rows = [];
		foreach ( FisHotel_Invoice_Lines::get_lines( $product ) as $line ) {
			if ( 'fish' !== $line['kind'] ) {
				continue;
			}
			$lines = self::dates( $line['name'], $line['product_id'] );
			if ( $lines ) {
				$rows[] = '<span class="fh-inv-qt-line"><span class="fh-inv-qt__name">' . esc_html( $line['name'] ) . '</span> ' . self::html( $lines ) . '</span>';
			}
		}
		if ( ! $rows ) {
			return $item_data;
		}
		$item_data   = is_array( $item_data ) ? $item_data : [];
		$item_data[] = [
			'key'   => __( 'Quarantine dates', 'fishotel' ),
			'value' => implode( '', $rows ), // each row is a block of its own (woocommerce.css)
		];
		return $item_data;
	}

	/**
	 * woocommerce_order_item_meta_end (order confirmation, My Account order
	 * view, customer e-mails): the dates under an invoice's fish line, or
	 * under an invoice kept as one line, one row per dated fish.
	 */
	public static function order_item( $item_id, $item, $order = null, $plain_text = false ) {
		if ( ! self::enabled() ) {
			return;
		}
		$rows = self::item_rows( $item );
		if ( ! $rows ) {
			return;
		}
		if ( $plain_text ) {
			$mode = 'plain';
		} elseif ( function_exists( 'doing_action' ) && doing_action( 'woocommerce_email_order_details' ) ) {
			$mode = 'email';
		} else {
			$mode = 'page';
		}
		echo self::render_rows( $rows, $mode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_rows().
	}

	/** wpo_wcpdf_after_item_meta (PDF invoice only). */
	public static function pdf_item( $document_type, $item, $order = null ) {
		if ( ! self::enabled() || 'invoice' !== $document_type || ! is_array( $item ) ) {
			return;
		}
		$object = ( isset( $item['item'] ) && $item['item'] instanceof WC_Order_Item_Product ) ? $item['item'] : null;
		if ( ! $object && ! empty( $item['item_id'] ) && is_object( $order ) && method_exists( $order, 'get_item' ) ) {
			$object = $order->get_item( (int) $item['item_id'] );
		}
		$rows = self::item_rows( $object );
		if ( $rows ) {
			echo self::render_rows( $rows, 'pdf' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_rows().
		}
	}

	/**
	 * The invoice's page: its description with the dates beside each fish
	 * line. Any other product: the description as it came.
	 *
	 * @param string     $html    rich()'s HTML.
	 * @param WC_Product $product
	 * @return string
	 */
	public static function product_description( $html, $product ) {
		if ( ! self::enabled() ) {
			return $html;
		}
		if ( ! $product instanceof WC_Product || ! class_exists( 'FisHotel_Invoice_Lines' ) || ! FisHotel_Invoice_Lines::is_invoice_product( $product ) ) {
			return $html;
		}
		return self::annotate_list(
			$html,
			function ( $name ) {
				$lines = self::dates( $name );
				return $lines ? self::html( $lines ) : '';
			}
		);
	}

	/* ───────────── inside ───────────── */

	/**
	 * [ [ name ('' for the line's own), lines ], … ] for an order item: an
	 * invoice's fish line, or an invoice kept as one line. Anything else: [].
	 */
	private static function item_rows( $item ) {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return [];
		}
		if ( '' !== (string) $item->get_meta( '_fh_invoice_fish' ) ) {
			$lines = self::dates( $item->get_name(), $item->get_product_id(), $item->get_variation_id() );
			return $lines ? [ [ '', $lines ] ] : [];
		}
		$json = $item->get_meta( '_fh_invoice_lines' );
		if ( '' === $json || null === $json || ! class_exists( 'FisHotel_Invoice_Lines' ) ) {
			return [];
		}
		$rows = [];
		foreach ( FisHotel_Invoice_Lines::lines_from_json( $json ) as $line ) {
			if ( 'fish' !== $line['kind'] ) {
				continue;
			}
			$lines = self::dates( $line['name'], $line['product_id'] );
			if ( $lines ) {
				$rows[] = [ $line['name'], $lines ];
			}
		}
		return $rows;
	}

	/** The rows as the place prints them. */
	private static function render_rows( array $rows, $mode ) {
		$out = '';
		foreach ( $rows as $row ) {
			list( $name, $lines ) = $row;
			if ( 'plain' === $mode ) {
				$out .= "\n" . ( '' !== $name ? $name . ': ' : '' ) . self::text( $lines );
				continue;
			}
			if ( 'email' === $mode || 'pdf' === $mode ) {
				$style = 'email' === $mode ? 'margin-top:4px;font-size:12px;line-height:1.5;color:#636363;' : 'margin-top:2px;font-size:7pt;color:#555555;';
				$out  .= '<div class="fh-inv-qt-line" style="' . $style . '">' . ( '' !== $name ? esc_html( $name ) . ': ' : '' ) . esc_html( self::text( $lines ) ) . '</div>';
				continue;
			}
			$out .= '<div class="fh-inv-qt-line">' . ( '' !== $name ? '<span class="fh-inv-qt__name">' . esc_html( $name ) . '</span> ' : '' ) . self::html( $lines ) . '</div>';
		}
		return $out;
	}

	/** The one published Quarantined Fish product with this name, or 0. */
	private static function product_for_name( $name ) {
		$key = self::name_key( $name );
		if ( '' === $key ) {
			return 0;
		}
		if ( ! array_key_exists( $key, self::$by_name ) ) {
			$ids = get_posts( [
				'post_type'        => 'product',
				'post_status'      => 'publish',
				'title'            => trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( (string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ),
				'numberposts'      => 5,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			] );
			$fish = [];
			foreach ( (array) $ids as $id ) {
				if ( function_exists( 'fishotel_is_quarantined_fish' ) && fishotel_is_quarantined_fish( (int) $id ) ) {
					$fish[] = (int) $id;
				}
			}
			self::$by_name[ $key ] = 1 === count( $fish ) ? $fish[0] : 0;
		}
		return self::$by_name[ $key ];
	}

	/** The size key of a variation (Misc's own rule, through fishotel_cleanroom_size_key()). */
	private static function size_key( $variation_id ) {
		if ( ! function_exists( 'wc_get_product' ) || ! function_exists( 'fishotel_cleanroom_size_key' ) ) {
			return '';
		}
		$variation = wc_get_product( (int) $variation_id );
		if ( ! $variation || ! is_callable( [ $variation, 'get_attributes' ] ) ) {
			return '';
		}
		foreach ( (array) $variation->get_attributes() as $attr => $value ) {
			if ( preg_match( '/size/i', (string) $attr ) && is_scalar( $value ) && '' !== (string) $value ) {
				return (string) fishotel_cleanroom_size_key( (string) $value );
			}
		}
		return '';
	}
}

FisHotel_Invoice_QT_Dates::init();
