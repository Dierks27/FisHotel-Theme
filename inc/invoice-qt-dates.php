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
 * The look (the owner: "the dates are too much … place them in mini
 * capsules"): ONE small quiet pill per fish line, under the name, so the
 * fish and its price stay the main thing (pill()):
 *     released                       "✓ Released 11-27"   gold
 *     in quarantine, expected day    "In QT · out 12-05"  blue
 *     in quarantine, no expected day "In QT since 11-07"  blue (first check-in day)
 *     checked in (shipped, never released) "Checked in 11-10"  grey (last check-in day)
 * Days are MM-DD, with "-YY" only when the year is not this one (these
 * days are always a few weeks off; the year would only add width). Several
 * check-in days collapse into the one pill. The full words with full
 * MM-DD-YY days are the pill's title ("Checked in 10-25-26 and 11-03-26 ·
 * expected release 12-09-26"; three or more days "… to …") and its
 * screen-reader text; the short words are hidden from screen readers.
 *
 * Places (web pages only, read fresh):
 *   - the invoice's own page: a pill under each fish line of its description
 *     (<li>, <br> or <p> lines; single-product.php → product_description());
 *     the page is then marked not to be cached (no_cache());
 *   - the checkout: the invoice's lines one per row, the pills in a column
 *     of their own, in the full-width row under the invoice, in place of the
 *     "Includes:" list (woocommerce/checkout/review-order.php →
 *     checkout_row(), includes_key());
 *   - the cart page: the same list in place of the "Includes" row
 *     (woocommerce_get_item_data); never in the mini-cart or cart fragments
 *     (they would go stale);
 *   - order confirmation and My Account order view: a pill under each fish
 *     line (woocommerce_order_item_meta_end on those pages only).
 * Customer e-mails (HTML and plain text) and the PDF invoice print NO dates
 * (the owner: not on the invoices or the e-mails), in any mode: they read
 * exactly as before 1.34.0. Also unchanged: the packing slip, the wp-admin
 * order screen, ShipTracker e-mails, a combined-box fulfillment copy,
 * ordinary shop orders.
 *
 * Only dates and plain words are ever printed: no group, tank, batch,
 * supplier, count or cost (the answer holds none).
 *
 * The rules (clean(), short_day(), pill_words(), pill(), name_key(),
 * annotate_list()) are pure; tests/invoice-qt-dates-test.php covers them
 * and every place.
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
	 * A day as a pill shows it: MM-DD, with "-YY" only when its year is not
	 * the site's current year ("01-05-27" seen in December 2026).
	 *
	 * @param string $ymd   A real Y-m-d day.
	 * @param string $today The site's day, Y-m-d.
	 */
	public static function short_day( $ymd, $today ) {
		$ymd = (string) $ymd;
		if ( ! self::is_day( $ymd ) ) {
			return $ymd;
		}
		return substr( $ymd, 0, 4 ) === substr( (string) $today, 0, 4 )
			? substr( $ymd, 5, 2 ) . '-' . substr( $ymd, 8, 2 )
			: FisHotel_Theme_US_Dates::show( $ymd );
	}

	/**
	 * The words of one line's pill.
	 *
	 * @param array  $clean From clean().
	 * @param string $today The site's day, Y-m-d.
	 * @return array{tone:string,short:string[],long:string}
	 *         tone  'released' (gold) | 'qt' (blue) | 'in' (grey);
	 *         short the pill's words: the state, then the day
	 *               ([ '✓ Released', '11-27' ], [ 'In QT ·', 'out 12-05' ]);
	 *         long  the full words with full days, for the title.
	 */
	public static function pill_words( array $clean, $today ) {
		$days  = array_values( (array) ( $clean['checked_in'] ?? [] ) );
		$count = count( $days );
		$full  = array_map( [ 'FisHotel_Theme_US_Dates', 'show' ], $days );
		if ( $count <= 1 ) {
			$when = $count ? $full[0] : '';
		} elseif ( 2 === $count ) {
			$when = $full[0] . ' and ' . $full[1];
		} else {
			$when = $full[0] . ' to ' . $full[ $count - 1 ];
		}
		$long  = 'Checked in ' . $when;
		$state = $clean['state'] ?? '';
		if ( ! empty( $clean['released'] ) ) {
			return [
				'tone'  => 'released',
				'short' => [ "\u{2713} Released", self::short_day( $clean['released'], $today ) ],
				'long'  => $long . ' · ' . ( $count > 1 ? 'all released by ' : 'released ' ) . FisHotel_Theme_US_Dates::show( $clean['released'] ),
			];
		}
		if ( 'in_quarantine' === $state && ! empty( $clean['expected'] ) ) {
			return [
				'tone'  => 'qt',
				'short' => [ 'In QT ·', 'out ' . self::short_day( $clean['expected'], $today ) ],
				'long'  => $long . ' · expected release ' . FisHotel_Theme_US_Dates::show( $clean['expected'] ),
			];
		}
		if ( 'in_quarantine' === $state ) {
			return [
				'tone'  => 'qt',
				'short' => [ 'In QT', 'since ' . ( $count ? self::short_day( $days[0], $today ) : '' ) ],
				'long'  => $long . ' · still in quarantine',
			];
		}
		return [
			'tone'  => 'in',
			'short' => [ 'Checked in', $count ? self::short_day( $days[ $count - 1 ], $today ) : '' ],
			'long'  => $long,
		];
	}

	/**
	 * One line's pill as HTML: the short words in two parts, the state and
	 * the day (hidden from screen readers; a part never breaks, so a date
	 * never splits; in a cell too narrow for the whole pill it wraps between
	 * the two parts, woocommerce.css), the full words as its title and as
	 * screen-reader text.
	 *
	 * @param array  $clean From clean().
	 * @param string $today The site's day, Y-m-d.
	 * @return string
	 */
	public static function pill( array $clean, $today ) {
		$w     = self::pill_words( $clean, $today );
		$said  = 'Quarantine: ' . str_replace( ' · ', ', ', lcfirst( $w['long'] ) );
		$parts = [];
		foreach ( $w['short'] as $part ) {
			$parts[] = '<span class="fh-inv-qt-pill__p">' . esc_html( $part ) . '</span>';
		}
		return '<span class="fh-inv-qt-pill fh-inv-qt-pill--' . esc_attr( $w['tone'] ) . '" title="' . esc_attr( $w['long'] ) . '">'
			. '<span class="fh-inv-qt-pill__text" aria-hidden="true">' . implode( ' ', $parts ) . '</span>'
			. '<span class="fh-sr-only">' . esc_html( $said ) . '</span></span>';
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
	 * The invoice's page: its description with a pill under each dated fish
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
		$rows = self::invoice_rows( $product );
		if ( ! $rows ) {
			return $html;
		}
		$order = array_keys( self::fish_rows( $product ) );
		return self::annotate_list(
			$html,
			function ( $k, $name ) use ( $rows, $order ) {
				$n = isset( $order[ $k ] ) ? $order[ $k ] : null;
				if ( null === $n || ! isset( $rows[ $n ] ) || self::name_key( $name ) !== self::name_key( $rows[ $n ]['name'] ) ) {
					return '';
				}
				return '<span class="fh-inv-qt">' . $rows[ $n ]['pill'] . '</span>';
			}
		);
	}

	/**
	 * woocommerce_get_item_data, the cart page only: the invoice's "Includes"
	 * row becomes its lines one per row with their pills (list_html()), no
	 * heading. No dates: the rows as they came. Not at the checkout
	 * (review-order.php prints the list in a full-width row there), not in
	 * the mini-cart or cart fragments (kept in the browser, they would go
	 * stale).
	 */
	public static function cart_item( $item_data, $cart_item ) {
		if ( self::$in_mini_cart || ! self::available() || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ! function_exists( 'is_cart' ) || ! is_cart() ) {
			return $item_data;
		}
		$list = self::checkout_row( $cart_item );
		if ( '' === $list ) {
			return $item_data;
		}
		$out = [];
		foreach ( is_array( $item_data ) ? $item_data : [] as $row ) {
			if ( is_array( $row ) && isset( $row['key'] ) && self::includes_key() === (string) $row['key'] ) {
				continue; // the list says the same, one line each
			}
			$out[] = $row;
		}
		$out[] = [
			'key'   => '',
			'value' => $list,
		];
		return $out;
	}

	/**
	 * The checkout's list under an invoice (review-order.php prints it as a
	 * full-width table row, in place of the "Includes:" line): every line of
	 * the invoice, one per row; a fish line's pill in a column of its own
	 * (empty for a fish with no dates, so the pills line up); a credit or a
	 * note across both columns. '' when no fish line has dates.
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
		$dated = self::invoice_rows( $product );
		if ( ! $dated ) {
			return '';
		}
		$rows   = [];
		$parent = FisHotel_Invoice_Lines::invoice_parent( $product );
		foreach ( FisHotel_Invoice_Lines::raw_rows( $parent ? $parent->get_meta( FisHotel_Invoice_Lines::META_LINES ) : '' ) as $n => $line ) {
			$fish   = 'fish' === $line['kind'];
			$rows[] = [
				'name' => $fish ? $line['name'] . ' × ' . max( 1, (int) $line['qty'] ) : $line['name'],
				'pill' => $fish ? ( isset( $dated[ $n ] ) ? $dated[ $n ]['pill'] : '' ) : null,
			];
		}
		return self::list_html( $rows );
	}

	/** The cart item data key whose comma list the checkout's / cart's list stands in for (inc/invoice-lines.php). */
	public static function includes_key() {
		return __( 'Includes', 'fishotel' );
	}

	/**
	 * woocommerce_order_item_meta_end, on the order confirmation and My
	 * Account order pages only (and the order's pay page): a pill under an
	 * invoice's fish line, or, under an invoice kept as one line, each dated
	 * fish named with its pill. Customer e-mails (HTML or plain text, sent
	 * from any page, a scheduled run or wp-admin) print nothing and Misc is
	 * not asked.
	 */
	public static function order_item( $item_id, $item, $order = null, $plain_text = false ) {
		if ( ! self::available() || ! self::on_order_page( $plain_text ) ) {
			return;
		}
		$rows = self::item_rows( $item, $order );
		if ( ! $rows ) {
			return;
		}
		if ( 1 === count( $rows ) && '' === $rows[0]['name'] ) {
			echo '<div class="fh-inv-qt">' . $rows[0]['pill'] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pill() escapes.
			return;
		}
		echo self::list_html( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- list_html() escapes.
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
	private static function fish_rows( $product ) {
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
	 * The dated fish rows of an invoice product: raw index => { name, pill }.
	 *
	 * @return array
	 */
	private static function invoice_rows( $product ) {
		$answers = self::ask_invoice( $product );
		if ( ! $answers ) {
			return [];
		}
		$today = self::today();
		$out   = [];
		foreach ( self::fish_rows( $product ) as $n => $line ) {
			$key = (string) $n;
			if ( ! isset( $answers[ $key ] ) ) {
				continue;
			}
			$clean = self::clean( $answers[ $key ], $line['name'], $today );
			if ( null !== $clean ) {
				$out[ $n ] = [ 'name' => $line['name'], 'pill' => self::pill( $clean, $today ) ];
			}
		}
		return $out;
	}

	/**
	 * Lines one per row in a two-column grid: the name, then its pill
	 * (pill null = a credit or a note, across both columns; '' = a fish
	 * with no dates, an empty cell so the pills below still line up).
	 *
	 * @param array $rows [ [ name, pill ], … ] (pill: HTML from pill(), '' or null).
	 * @return string
	 */
	private static function list_html( array $rows ) {
		$out = '';
		foreach ( $rows as $row ) {
			if ( null === $row['pill'] ) {
				$out .= '<span class="fh-inv-qt-list__name fh-inv-qt-list__name--full">' . esc_html( $row['name'] ) . '</span>';
				continue;
			}
			$out .= '<span class="fh-inv-qt-list__name">' . esc_html( $row['name'] ) . '</span><span class="fh-inv-qt-list__pill">' . $row['pill'] . '</span>';
		}
		return '<div class="fh-inv-qt-list">' . $out . '</div>';
	}

	/**
	 * Is woocommerce_order_item_meta_end printing a web page a customer reads
	 * now (order confirmation, My Account order view, the order's pay page)
	 * and not an e-mail? An e-mail can be built while one of those pages
	 * loads, from a scheduled run or from wp-admin: none of those get dates.
	 */
	private static function on_order_page( $plain_text ) {
		if ( $plain_text ) {
			return false;
		}
		if ( function_exists( 'doing_action' ) && doing_action( 'woocommerce_email_order_details' ) ) {
			return false;
		}
		if ( function_exists( 'did_action' ) && did_action( 'woocommerce_email_header' ) > did_action( 'woocommerce_email_footer' ) ) {
			return false; // inside an e-mail body built some other way
		}
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return false; // nobody reads a page from a scheduled run
		}
		if ( ! function_exists( 'is_wc_endpoint_url' ) ) {
			return false;
		}
		return is_wc_endpoint_url( 'view-order' ) || is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' );
	}

	/**
	 * [ [ name ('' for the line's own), pill ], … ] for an order item: an
	 * invoice's fish line, or an invoice kept as one line ("Name × qty").
	 * Anything else (an ordinary shop line, a credit, a fulfillment copy): []
	 * and Misc is not asked.
	 */
	private static function item_rows( $item, $order ) {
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
			return null === $clean ? [] : [ [ 'name' => '', 'pill' => self::pill( $clean, $today ) ] ];
		}
		$rows = [];
		foreach ( FisHotel_Invoice_Lines::raw_fish_rows( $json ) as $n => $line ) {
			$key = $id . ':' . $n;
			if ( ! isset( $answers[ $key ] ) ) {
				continue;
			}
			$clean = self::clean( $answers[ $key ], $line['name'], $today );
			if ( null !== $clean ) {
				$rows[] = [ 'name' => $line['name'] . ' × ' . max( 1, (int) $line['qty'] ), 'pill' => self::pill( $clean, $today ) ];
			}
		}
		return $rows;
	}
}

FisHotel_Invoice_QT_Dates::init();
