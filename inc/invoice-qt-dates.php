<?php
/**
 * FisHotel_Invoice_QT_Dates — quarantine dates beside the fish lines of an
 * invoice (v1.34.0 parked; v1.35.0 built on the customer's own fish).
 *
 * A customer who pre-bought a fish looks at the invoice, not the shop. Each
 * fish line of an invoice shows THAT customer's fish's own days: when it was
 * checked in, its expected release while it is in quarantine, and
 * "Released" with the day once it is out.
 *
 * Where the days come from (v1.35.0): the FisHotel Misc plugin's per-line
 * answer, 0.46.28 and later —
 *     fishotel_cleanroom_order_dates( order id )             keys "<item id>" / "<item id>:<n>"
 *     fishotel_cleanroom_invoice_dates( invoice product id )  keys "<n>" (raw index in _fh_invoice_lines)
 * — worked out by Misc from the group(s) the line itself is reserved in
 * (or, before that, the group the invoice was built from in Misc's
 * Invoices section). One question per order or invoice per request. Each
 * line answer is { name, state (released | in_quarantine | checked_in),
 * checked_in [days], expected_release, released_on } and nothing else; the
 * theme re-checks it (clean()) and prints it only when the answer's name is
 * the line's own name. 1.34.0 read the fish-page answer and found products
 * by name: that answer only knows fish nobody holds, so after payment a
 * line showed ANOTHER group's days. Neither is used here any more.
 *
 * The switch: Misc answers null while "Show real quarantine dates on fish
 * pages" (Misc, Clean Room settings) is off, and asks its database nothing.
 * Then nothing new is printed anywhere and no page header changes. Misc
 * 0.46.27 or older (the functions missing): nothing, nothing looked up.
 * The filter 'fishotel_invoice_qt_dates' (default true since 1.35.0) is an
 * emergency off switch:
 *     add_filter( 'fishotel_invoice_qt_dates', '__return_false' );
 *
 * Words (MM-DD-YY, FisHotel_Theme_US_Dates):
 *   web pages  "Quarantine: Checked in 10-30-26 · Released 11-27-26"
 *              "Quarantine: Checked in 11-07-26 · Expected release 12-05-26"
 *              "Quarantine: Checked in 11-07-26"
 *   e-mails and the PDF: past days only, never an expected day (they
 *   cannot be updated; a printed invoice goes in the box):
 *              "Quarantine: checked in 10-30-26 · released 11-27-26"
 *   Two check-in days "10-20-26 and 10-30-26", three or more "10-20-26 to
 *   11-07-26"; released over more than one check-in day: "All released by".
 *
 * Places:
 *   - the invoice's own page: beside each fish line of its description
 *     (<li>, <br> or <p> lines; single-product.php → product_description());
 *     the page is then marked not to be cached (no_cache());
 *   - the cart page: one "Quarantine dates" row (woocommerce_get_item_data);
 *     never in the mini-cart or cart fragments (they would go stale);
 *   - the checkout: a full-width row of its own under the invoice
 *     (woocommerce/checkout/review-order.php → checkout_row());
 *   - order confirmation, My Account order view, customer e-mails: under
 *     each fish line (woocommerce_order_item_meta_end);
 *   - the PDF invoice (WP Overnight, wpo_wcpdf_after_item_meta, invoice only).
 * Unchanged: the packing slip, the wp-admin order screen, ShipTracker
 * e-mails, a combined-box fulfillment copy, ordinary shop orders.
 *
 * Only dates and plain words are ever printed: no group, tank, batch,
 * supplier, count or cost (the answer holds none).
 *
 * The rules (clean(), pairs(), text(), html(), name_key(), annotate_list())
 * are pure; tests/invoice-qt-dates-test.php covers them and every place.
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/us-dates.php';

final class FisHotel_Invoice_QT_Dates {

	/** The only keys a line answer may hold. */
	const ANSWER_KEYS = [ 'name', 'state', 'checked_in', 'expected_release', 'released_on' ];

	/** Order id => Misc's answer (array|null), per request. */
	private static $orders = [];

	/** Invoice product id => Misc's answer (array|null), per request. */
	private static $invoices = [];

	/** True while the mini-cart is being printed. */
	private static $in_mini_cart = false;

	/* ───────────── pure ───────────── */

	/**
	 * One line answer, checked. Null for nothing: not the contract's shape
	 * (an unknown key, state or date), a name that is not the line's, a
	 * check-in day after today, a "released" day after today or before the
	 * check-in. An expected day already past, or before the check-in, is
	 * dropped (the line then says "Checked in" only).
	 *
	 * @param mixed  $answer What Misc gave for the line.
	 * @param string $name   The line's own name.
	 * @param string $today  The site's day, Y-m-d.
	 * @return array|null { state, checked_in: string[], expected: ?string, released: ?string }
	 */
	public static function clean( $answer, $name, $today ) {
		if ( ! is_array( $answer ) ) {
			return null;
		}
		$keys = array_keys( $answer );
		sort( $keys );
		$want = self::ANSWER_KEYS;
		sort( $want );
		if ( $keys !== $want ) {
			return null;
		}
		if ( ! is_string( $answer['name'] ) || '' === self::name_key( $answer['name'] ) || self::name_key( $answer['name'] ) !== self::name_key( $name ) ) {
			return null;
		}
		$state = $answer['state'];
		if ( ! in_array( $state, [ 'released', 'in_quarantine', 'checked_in' ], true ) ) {
			return null;
		}
		if ( ! is_array( $answer['checked_in'] ) || ! $answer['checked_in'] ) {
			return null;
		}
		$days = [];
		foreach ( $answer['checked_in'] as $day ) {
			if ( ! self::is_day( $day ) || $day > $today ) {
				return null;
			}
			$days[ $day ] = $day;
		}
		sort( $days );
		$last     = end( $days );
		$expected = null;
		$released = null;
		if ( 'released' === $state ) {
			if ( null !== $answer['expected_release'] || ! self::is_day( $answer['released_on'] ) ) {
				return null;
			}
			$released = $answer['released_on'];
			if ( $released > $today || $released < $last ) {
				return null;
			}
		} else {
			if ( null !== $answer['released_on'] ) {
				return null;
			}
			if ( null !== $answer['expected_release'] ) {
				if ( 'in_quarantine' !== $state || ! self::is_day( $answer['expected_release'] ) ) {
					return null;
				}
				$expected = $answer['expected_release'] >= $today && $answer['expected_release'] >= $last ? $answer['expected_release'] : null;
			}
		}
		return [
			'state'      => $state,
			'checked_in' => array_values( $days ),
			'expected'   => $expected,
			'released'   => $released,
		];
	}

	/**
	 * The "label + date" pairs a place prints.
	 *
	 * @param array  $clean From clean().
	 * @param string $mode  'page' (read fresh: may say "Expected release"),
	 *                      anything else = e-mail / PDF (past days only, lower case).
	 * @return array<int,string> e.g. [ 'Checked in 10-30-26', 'Released 11-27-26' ].
	 */
	public static function pairs( array $clean, $mode ) {
		$page  = 'page' === $mode;
		$days  = array_map( [ 'FisHotel_Theme_US_Dates', 'show' ], (array) ( $clean['checked_in'] ?? [] ) );
		$count = count( $days );
		if ( ! $count ) {
			return [];
		}
		if ( 1 === $count ) {
			$when = $days[0];
		} elseif ( 2 === $count ) {
			$when = $days[0] . ' and ' . $days[1];
		} else {
			$when = $days[0] . ' to ' . $days[ $count - 1 ];
		}
		$out = [ ( $page ? 'Checked in ' : 'checked in ' ) . $when ];
		if ( ! empty( $clean['released'] ) ) {
			$label = $count > 1 ? 'All released by ' : 'Released ';
			$out[] = ( $page ? $label : strtolower( $label ) ) . FisHotel_Theme_US_Dates::show( $clean['released'] );
		} elseif ( $page && ! empty( $clean['expected'] ) ) {
			$out[] = 'Expected release ' . FisHotel_Theme_US_Dates::show( $clean['expected'] );
		}
		return $out;
	}

	/** "Quarantine: checked in 10-30-26 · released 11-27-26". */
	public static function text( array $pairs, $lead ) {
		return trim( $lead . ' ' . implode( ' · ', $pairs ) );
	}

	/** The same as HTML: the lead, then each pair a no-wrap unit; pairs may wrap (or stack on a small phone) between each other. */
	public static function html( array $pairs, $lead ) {
		$parts = [];
		foreach ( $pairs as $pair ) {
			$parts[] = '<span class="fh-inv-qt__pair">' . esc_html( $pair ) . '</span>';
		}
		return '<span class="fh-inv-qt"><span class="fh-inv-qt__q">' . esc_html( $lead ) . '</span> '
			. implode( '<span class="fh-inv-qt__sep"> · </span>', $parts ) . '</span>';
	}

	/** A name as compared: entities, letter case, spaces, dashes and quotes aside. */
	public static function name_key( $name ) {
		$name = html_entity_decode( (string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$name = str_replace( [ "\xE2\x80\x93", "\xE2\x80\x94", "\xE2\x80\x98", "\xE2\x80\x99", "\xE2\x80\x9C", "\xE2\x80\x9D", "\xC2\xA0" ], [ '-', '-', "'", "'", '"', '"', ' ' ], $name );
		$name = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
		return trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
	}

	/**
	 * The invoice's description as the product page prints it (rich() HTML):
	 * the k-th fish line ("Blue Tang x2 — $90", read by FisHotel_Invoice_Lines'
	 * grammar; k from 0) gets ' ' + $for_fish( k, name ) at its end when that
	 * is not ''. Lines are the <li> items when there are any (as
	 * FisHotel_Invoice_Lines::parse_lines() reads them), else the pieces
	 * between <br>, paragraph and other block tags. Every other byte stays.
	 *
	 * @param string   $html
	 * @param callable $for_fish ( int k, string name ) => HTML ('' for nothing).
	 * @return string
	 */
	public static function annotate_list( $html, callable $for_fish ) {
		$html = (string) $html;
		if ( ! class_exists( 'FisHotel_Invoice_Lines' ) || '' === $html ) {
			return $html;
		}
		$k   = 0;
		$add = function ( $piece ) use ( $for_fish, &$k ) {
			$line = FisHotel_Invoice_Lines::parse_line( FisHotel_Invoice_Lines::clean_text( $piece ) );
			if ( 'fish' !== $line['kind'] ) {
				return $piece;
			}
			$extra = (string) $for_fish( $k++, $line['name'] );
			if ( '' === $extra ) {
				return $piece;
			}
			$body = rtrim( $piece );
			return $body . ' ' . $extra . substr( $piece, strlen( $body ) );
		};
		if ( preg_match( '/<li\b/i', $html ) ) {
			$out = preg_replace_callback(
				'~(<li\b[^>]*>)(.*?)(</li>)~is',
				function ( $m ) use ( $add ) {
					return $m[1] . $add( $m[2] ) . $m[3];
				},
				$html
			);
			return null === $out ? $html : $out;
		}
		$parts = preg_split( '~(<br\s*/?>|</?(?:p|div|h[1-6]|tr|td|th|table|tbody|blockquote)\b[^>]*>|\n)~i', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $html;
		}
		foreach ( $parts as $i => $part ) {
			if ( 1 === $i % 2 || '' === FisHotel_Invoice_Lines::clean_text( $part ) ) {
				continue; // a tag between lines, or nothing to read
			}
			$parts[ $i ] = $add( $part );
		}
		return implode( '', $parts );
	}

	/** A real Y-m-d day. */
	private static function is_day( $day ) {
		return is_string( $day ) && 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $day, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/* ───────────── WordPress ───────────── */

	/** Hooks. */
	public static function init() {
		add_filter( 'woocommerce_get_item_data', [ __CLASS__, 'cart_item' ], 20, 2 );
		add_action( 'woocommerce_before_mini_cart', [ __CLASS__, 'mini_cart_start' ] );
		add_action( 'woocommerce_after_mini_cart', [ __CLASS__, 'mini_cart_end' ] );
		add_action( 'woocommerce_order_item_meta_end', [ __CLASS__, 'order_item' ], 20, 4 );
		add_action( 'wpo_wcpdf_after_item_meta', [ __CLASS__, 'pdf_item' ], 10, 3 );
		add_action( 'template_redirect', [ __CLASS__, 'no_cache' ], 5 );
	}

	/** Forget the answers asked during this request (the tests). */
	public static function forget() {
		self::$orders   = [];
		self::$invoices = [];
	}

	/**
	 * Can anything be printed? Misc 0.46.28+ (its two per-line answers) and
	 * the emergency filter not turned off. Asks Misc nothing: whether its
	 * switch is on is Misc's answer (null = off).
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'fishotel_cleanroom_order_dates' )
			&& function_exists( 'fishotel_cleanroom_invoice_dates' )
			&& function_exists( 'apply_filters' )
			&& true === apply_filters( 'fishotel_invoice_qt_dates', true );
	}

	/** The mini-cart is being printed (woocommerce_before_mini_cart). */
	public static function mini_cart_start() {
		self::$in_mini_cart = true;
	}

	/** The mini-cart is printed (woocommerce_after_mini_cart). */
	public static function mini_cart_end() {
		self::$in_mini_cart = false;
	}

	/**
	 * template_redirect: an invoice page that can carry dates (switch on,
	 * Misc 0.46.28+) must not be kept by the page cache, or a logged-out
	 * customer would read yesterday's "Expected release". Switch off: no
	 * header changes.
	 */
	public static function no_cache() {
		if ( ! self::available() || ! function_exists( 'is_product' ) || ! is_product() || ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$product = wc_get_product( (int) get_queried_object_id() );
		if ( ! self::is_invoice( $product ) || null === self::ask_invoice( $product ) ) {
			return;
		}
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // Breeze and most page caches honour it.
		}
	}

	/**
	 * The invoice's page: its description with the dates beside each fish
	 * line. Any other product, or no dates: the description as it came.
	 *
	 * @param string     $html    rich()'s HTML.
	 * @param WC_Product $product
	 * @return string
	 */
	public static function product_description( $html, $product ) {
		if ( ! self::available() || ! self::is_invoice( $product ) ) {
			return $html;
		}
		$rows = self::invoice_rows( $product, 'page' );
		if ( ! $rows ) {
			return $html;
		}
		$order = array_keys( self::raw_rows( $product ) );
		return self::annotate_list(
			$html,
			function ( $k, $name ) use ( $rows, $order ) {
				$n = isset( $order[ $k ] ) ? $order[ $k ] : null;
				if ( null === $n || ! isset( $rows[ $n ] ) || self::name_key( $name ) !== self::name_key( $rows[ $n ]['name'] ) ) {
					return '';
				}
				return self::html( $rows[ $n ]['pairs'], __( 'Quarantine:', 'fishotel' ) );
			}
		);
	}

	/**
	 * woocommerce_get_item_data, the cart page only: one "Quarantine dates"
	 * row under an invoice, naming each dated fish. Not at the checkout
	 * (checkout_row() prints a full-width row there), not in the mini-cart
	 * or cart fragments (kept in the browser, they would go stale).
	 */
	public static function cart_item( $item_data, $cart_item ) {
		if ( self::$in_mini_cart || ! self::available() || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ! function_exists( 'is_cart' ) || ! is_cart() ) {
			return $item_data;
		}
		$product = ( is_array( $cart_item ) && isset( $cart_item['data'] ) ) ? $cart_item['data'] : null;
		if ( ! self::is_invoice( $product ) ) {
			return $item_data;
		}
		$lines = self::named_lines( self::invoice_rows( $product, 'page' ) );
		if ( '' === $lines ) {
			return $item_data;
		}
		$item_data   = is_array( $item_data ) ? $item_data : [];
		$item_data[] = [
			'key'   => __( 'Quarantine dates', 'fishotel' ),
			'value' => $lines, // each fish a block of its own (woocommerce.css)
		];
		return $item_data;
	}

	/**
	 * The checkout's row under an invoice (review-order.php prints it as a
	 * full-width table row): "Quarantine dates" and each dated fish. '' for
	 * nothing.
	 *
	 * @param array $cart_item
	 * @return string HTML.
	 */
	public static function checkout_row( $cart_item ) {
		if ( ! self::available() ) {
			return '';
		}
		$product = ( is_array( $cart_item ) && isset( $cart_item['data'] ) ) ? $cart_item['data'] : null;
		if ( ! self::is_invoice( $product ) ) {
			return '';
		}
		$lines = self::named_lines( self::invoice_rows( $product, 'page' ) );
		if ( '' === $lines ) {
			return '';
		}
		return '<div class="fh-inv-qt-block"><div class="fh-inv-qt-block__title">' . esc_html( __( 'Quarantine dates', 'fishotel' ) ) . '</div>' . $lines . '</div>';
	}

	/**
	 * woocommerce_order_item_meta_end (order confirmation, My Account order
	 * view, customer e-mails): the dates under an invoice's fish line, or
	 * under an invoice kept as one line, one row per dated fish.
	 */
	public static function order_item( $item_id, $item, $order = null, $plain_text = false ) {
		if ( ! self::available() ) {
			return;
		}
		$mode = self::mode( $plain_text );
		$rows = self::item_rows( $item, $order, $mode );
		if ( $rows ) {
			echo self::render_rows( $rows, $mode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_rows().
		}
	}

	/** wpo_wcpdf_after_item_meta (PDF invoice only; the packing slip is unchanged). */
	public static function pdf_item( $document_type, $item, $order = null ) {
		if ( ! self::available() || 'invoice' !== $document_type || ! is_array( $item ) ) {
			return;
		}
		$object = ( isset( $item['item'] ) && $item['item'] instanceof WC_Order_Item_Product ) ? $item['item'] : null;
		if ( ! $object && ! empty( $item['item_id'] ) && is_object( $order ) && method_exists( $order, 'get_item' ) ) {
			$object = $order->get_item( (int) $item['item_id'] );
		}
		$rows = self::item_rows( $object, $order, 'pdf' );
		if ( $rows ) {
			echo self::render_rows( $rows, 'pdf' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_rows().
		}
	}

	/* ───────────── inside ───────────── */

	/** The site's day. */
	private static function today() {
		return function_exists( 'wp_date' ) ? (string) wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	}

	/** Is this (or its parent) an invoice product? */
	private static function is_invoice( $product ) {
		return $product instanceof WC_Product && class_exists( 'FisHotel_Invoice_Lines' ) && FisHotel_Invoice_Lines::is_invoice_product( $product );
	}

	/** The invoice's own JSON fish rows (raw index => line). */
	private static function raw_rows( $product ) {
		$parent = FisHotel_Invoice_Lines::invoice_parent( $product );
		return $parent ? FisHotel_Invoice_Lines::raw_fish_rows( $parent->get_meta( FisHotel_Invoice_Lines::META_LINES ) ) : [];
	}

	/** Misc's answer for an invoice product, once per request (null = say nothing). */
	private static function ask_invoice( $product ) {
		$parent = FisHotel_Invoice_Lines::invoice_parent( $product );
		$id     = $parent ? (int) $parent->get_id() : 0;
		if ( $id <= 0 ) {
			return null;
		}
		if ( ! array_key_exists( $id, self::$invoices ) ) {
			self::$invoices[ $id ] = self::ask( 'fishotel_cleanroom_invoice_dates', $id );
		}
		return self::$invoices[ $id ];
	}

	/** Misc's answer for an order, once per request; never for a combined-box copy. */
	private static function ask_order( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return null;
		}
		$id = (int) $order->get_id();
		if ( $id <= 0 ) {
			return null;
		}
		if ( ! array_key_exists( $id, self::$orders ) ) {
			self::$orders[ $id ] = self::is_fulfillment_copy( $order ) ? null : self::ask( 'fishotel_cleanroom_order_dates', $id );
		}
		return self::$orders[ $id ];
	}

	/** One question to Misc; anything but an array (or a failure) is nothing. */
	private static function ask( $function, $id ) {
		if ( ! function_exists( $function ) ) {
			return null;
		}
		try {
			$answer = call_user_func( $function, (int) $id );
		} catch ( \Throwable $e ) {
			return null;
		}
		return is_array( $answer ) ? $answer : null;
	}

	/** A Phase 2.5 fulfillment (combined-box) order: it mirrors source orders and gets nothing. */
	private static function is_fulfillment_copy( WC_Order $order ) {
		if ( class_exists( 'FisHotel_Fulfillment' ) && method_exists( 'FisHotel_Fulfillment', 'is_fulfillment' ) && FisHotel_Fulfillment::is_fulfillment( $order ) ) {
			return true;
		}
		return '1' === (string) $order->get_meta( '_fishotel_is_fulfillment' ) || $order->has_status( 'fulfillment' );
	}

	/**
	 * The dated fish rows of an invoice product: raw index => { name, pairs }.
	 *
	 * @return array
	 */
	private static function invoice_rows( $product, $mode ) {
		$answers = self::ask_invoice( $product );
		if ( ! $answers ) {
			return [];
		}
		$today = self::today();
		$out   = [];
		foreach ( self::raw_rows( $product ) as $n => $line ) {
			$key = (string) $n;
			if ( ! isset( $answers[ $key ] ) ) {
				continue;
			}
			$clean = self::clean( $answers[ $key ], $line['name'], $today );
			if ( null !== $clean ) {
				$out[ $n ] = [ 'name' => $line['name'], 'pairs' => self::pairs( $clean, $mode ) ];
			}
		}
		return $out;
	}

	/** Each dated fish as "Name: Checked in … · …", a block of its own. */
	private static function named_lines( array $rows ) {
		$out = '';
		foreach ( $rows as $row ) {
			$out .= '<span class="fh-inv-qt-line">' . self::html( $row['pairs'], $row['name'] . ':' ) . '</span>';
		}
		return $out;
	}

	/** 'page' (read fresh), 'email' (HTML e-mail) or 'plain'. */
	private static function mode( $plain_text ) {
		if ( $plain_text ) {
			return 'plain';
		}
		if ( function_exists( 'doing_action' ) && doing_action( 'woocommerce_email_order_details' ) ) {
			return 'email';
		}
		if ( function_exists( 'did_action' ) && did_action( 'woocommerce_email_header' ) > did_action( 'woocommerce_email_footer' ) ) {
			return 'email'; // inside an e-mail body built some other way
		}
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return 'email'; // nobody reads a page from a scheduled run
		}
		return 'page';
	}

	/**
	 * [ [ name ('' for the line's own), pairs ], … ] for an order item: an
	 * invoice's fish line, or an invoice kept as one line. Anything else
	 * (an ordinary shop line, a credit, a fulfillment copy): [] and Misc is
	 * not asked.
	 */
	private static function item_rows( $item, $order, $mode ) {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return [];
		}
		$fish = '' !== (string) $item->get_meta( '_fh_invoice_fish' );
		$json = $fish ? '' : $item->get_meta( '_fh_invoice_lines' );
		if ( ! $fish && ( '' === $json || null === $json || ! class_exists( 'FisHotel_Invoice_Lines' ) ) ) {
			return [];
		}
		if ( ! $order instanceof WC_Order && function_exists( 'wc_get_order' ) && method_exists( $item, 'get_order_id' ) ) {
			$order = wc_get_order( (int) $item->get_order_id() );
		}
		$answers = self::ask_order( $order );
		if ( ! $answers ) {
			return [];
		}
		$today = self::today();
		$id    = (string) $item->get_id();
		if ( $fish ) {
			$clean = isset( $answers[ $id ] ) ? self::clean( $answers[ $id ], $item->get_name(), $today ) : null;
			return null === $clean ? [] : [ [ '', self::pairs( $clean, $mode ) ] ];
		}
		$rows = [];
		foreach ( FisHotel_Invoice_Lines::raw_fish_rows( $json ) as $n => $line ) {
			$key = $id . ':' . $n;
			if ( ! isset( $answers[ $key ] ) ) {
				continue;
			}
			$clean = self::clean( $answers[ $key ], $line['name'], $today );
			if ( null !== $clean ) {
				$rows[] = [ $line['name'], self::pairs( $clean, $mode ) ];
			}
		}
		return $rows;
	}

	/** The rows as the place prints them; each starts with "Quarantine". */
	private static function render_rows( array $rows, $mode ) {
		$out = '';
		foreach ( $rows as $row ) {
			list( $name, $pairs ) = $row;
			$lead = '' !== $name ? sprintf( __( 'Quarantine (%s):', 'fishotel' ), $name ) : __( 'Quarantine:', 'fishotel' );
			if ( 'plain' === $mode ) {
				$out .= "\n" . self::text( $pairs, $lead );
				continue;
			}
			if ( 'email' === $mode || 'pdf' === $mode ) {
				$style = 'email' === $mode ? 'margin-top:4px;font-size:12px;line-height:1.5;color:#636363;' : 'margin-top:2px;font-size:7pt;color:#555555;';
				// Each "label date" pair on one line (inline style: e-mail programs drop stylesheets), so a
				// narrow column never breaks a date at its dashes ("11-17-" / "26").
				$kept = [];
				foreach ( $pairs as $pair ) {
					$kept[] = '<span style="white-space:nowrap">' . esc_html( $pair ) . '</span>';
				}
				$out .= '<div class="fh-inv-qt-line" style="' . $style . '">' . esc_html( $lead ) . ' ' . implode( ' · ', $kept ) . '</div>';
				continue;
			}
			$out .= '<div class="fh-inv-qt-line">' . self::html( $pairs, $lead ) . '</div>';
		}
		return $out;
	}
}

FisHotel_Invoice_QT_Dates::init();
