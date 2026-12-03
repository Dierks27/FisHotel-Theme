<?php
/**
 * FisHotel_Invoice_QT_Dates — quarantine dates beside the fish lines of an
 * invoice (v1.34.0 parked; v1.35.0 built on the customer's own fish).
 *
 * A customer who pre-bought a fish looks at the invoice, not the shop. Each
 * fish line of an invoice shows THAT customer's fish's own days, in the
 * owner's words: Received · Finished QT — and where the fish came from.
 * ("Customer should see the Received Date - Finished QT Date - And the
 * Release Date - Just that simple... Also the location of origin";
 * "Released" alone could mean too many things, so no customer reads the
 * word "release" anywhere. Then, on a row of three days: "we change that
 * 'Ready to Ship' to simply 'Finished QT'. Then we will only have two dates
 * - will be a bit less crowded... and it will give me a bit of wiggle room
 * on the backend", and on the mock-up: "Yes switch to that - keep the
 * origin".)
 *
 * TWO WORDS FOR CUSTOMERS, THREE DAYS FOR STAFF. Staff (Misc, Systems) keep
 * Received · Finished QT (the day the group moved from the Spa into the
 * Clean Room) · Ready to ship. A customer reads only Received and Finished
 * QT, and the customer's Finished QT day IS the group's ready-to-ship day
 * (Misc's ready / ready_planned). The real Clean Room day, and its planned
 * day, never come here at all: Misc 0.46.30 (after the owner's "wiggle
 * room" decision) leaves them out of its answer. An answer from an older
 * Misc that still carried them (finished_qt / finished_qt_planned) is
 * accepted for the update and those two keys are thrown away unread by
 * clean(): never printed, in text, a title, an attribute or JSON.
 *
 * Where the days come from (v1.35.0): the FisHotel Misc plugin's per-line
 * answer, 0.46.28 and later —
 *     fishotel_cleanroom_order_dates( order id )             keys "<item id>" / "<item id>:<n>"
 *     fishotel_cleanroom_invoice_dates( invoice product id )  keys "<n>" (raw index in _fh_invoice_lines)
 * — worked out by Misc from the group(s) the line itself is reserved in
 * (or, before that, the group the invoice was built from in Misc's
 * Invoices section). One question per order or invoice per request. Each
 * line answer is { name, state (ready | in_quarantine | checked_in),
 * checked_in [days], ready, ready_planned, origin [places] } and nothing
 * else (ANSWER_KEYS; an older Misc's two Clean Room keys, LEGACY_KEYS, are
 * dropped unread); the theme re-checks it
 * (clean()) and prints it only when the answer's name is the line's own
 * name. 1.34.0 read the fish-page answer and found products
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
 * The look (the owner: "place them in mini capsules", then, on a plan that
 * swapped a pill to "In QT" and greyed a day still to come: "No - just put
 * all of the ones that we discussed on there. Don't even change it"): ONE
 * row of small calm capsules under each fish line, always the same ones in
 * the same order and the same look (pills()):
 *     Received 11-10 · Finished QT 12-08 · From Invented Isle
 * A day still to come is the planned day Misc gives; it looks exactly like a
 * day that came — only its title and screen-reader text add "(planned)".
 * A line over two or more groups: "Received 10-25 & 11-03" (each day), the
 * latest ready day as Finished QT (Misc's combine()), the places "A & B" /
 * "A, B +1". A line that already shipped: the ready day it shipped with
 * (Misc keeps it); once the order has left (shipped or completed), only a
 * ready day the fish reached (left_line()). The origin capsule only when
 * Misc names a place; the Finished QT capsule only when Misc gives a ready
 * day (set or planned).
 * Days are MM-DD, with "-YY" only when the year is not this one; the title
 * has the full MM-DD-YY ("Finished QT 12-08-26 (planned)").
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
 * Only dates, the two names ("Received", "Finished QT"), "From" and the
 * place are ever printed: no group, tank, batch, supplier, count or cost
 * (the answer holds none), and never the Clean Room day.
 *
 * The rules (clean(), short_day(), pill_words(), pills(), name_key(),
 * annotate_list()) are pure; tests/invoice-qt-dates-test.php covers them
 * and every place.
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/us-dates.php';

final class FisHotel_Invoice_QT_Dates {

	/** The only keys a line answer may hold (Misc Line_Dates::ANSWER_KEYS). */
	const ANSWER_KEYS = [ 'name', 'state', 'checked_in', 'ready', 'ready_planned', 'origin' ];

	/**
	 * The Clean Room day an older Misc (0.46.28 to 0.46.30 before the owner's
	 * "wiggle room" decision) still sent: an answer with BOTH is accepted, and
	 * both are thrown away unread (clean()). Never printed.
	 */
	const LEGACY_KEYS = [ 'finished_qt', 'finished_qt_planned' ];

	/**
	 * An order in one of these statuses has left (Misc Reserve::LEFT_STATUSES):
	 * its lines show only a ready day their fish reached (left_line()).
	 */
	const LEFT_STATUSES = [ 'shipped', 'completed' ];

	/** The longest place printed (characters); Misc cuts there too. */
	const ORIGIN_MAX = 40;

	/** At most this many places by name; the rest are "+N". */
	const ORIGIN_SHOWN = 2;

	/** Order id => Misc's answer (array|null), per request. */
	private static $orders = [];

	/** Invoice product id => Misc's answer (array|null), per request. */
	private static $invoices = [];

	/** True while the mini-cart is being printed. */
	private static $in_mini_cart = false;

	/* ───────────── pure ───────────── */

	/**
	 * One line answer, checked, cut to what a customer may read. Null for
	 * nothing: not the contract's shape (a missing or unknown key, an
	 * unknown state, a day that is no date, a day both came and planned), a
	 * name that is not the line's, a check-in day after today, a ready day
	 * that came after today or before the last check-in, a planned ready
	 * day before the first check-in (no fish is ready before it arrives),
	 * "ready" without its day (or a ready day with another state), an origin
	 * that is not a list of words. A planned day is kept even when it is
	 * already past: Misc names it from the records, and the owner wants no
	 * hole in what the customer reads.
	 *
	 * The customer's "finished" day is the READY day (ready, else
	 * ready_planned). Misc no longer sends the Clean Room day; an older
	 * Misc's two Clean Room keys (LEGACY_KEYS, both or neither) are thrown
	 * away before anything is checked: never read, never copied out, and
	 * never a reason to hide a line.
	 *
	 * @param mixed  $answer What Misc gave for the line.
	 * @param string $name   The line's own name.
	 * @param string $today  The site's day, Y-m-d.
	 * @return array|null { checked_in: string[], finished: ?string (the ready day),
	 *                      finished_planned: bool, origin: string[] }
	 */
	public static function clean( $answer, $name, $today ) {
		if ( ! is_array( $answer ) ) {
			return null;
		}
		$keys = array_keys( $answer );
		sort( $keys );
		$want = self::ANSWER_KEYS;
		sort( $want );
		$old = array_merge( self::ANSWER_KEYS, self::LEGACY_KEYS );
		sort( $old );
		if ( $keys !== $want && $keys !== $old ) {
			return null; // An older Misc's two Clean Room keys (LEGACY_KEYS) are allowed; nothing below reads them.
		}
		if ( ! is_string( $answer['name'] ) || '' === self::name_key( $answer['name'] ) || self::name_key( $answer['name'] ) !== self::name_key( $name ) ) {
			return null;
		}
		$state = $answer['state'];
		if ( ! in_array( $state, [ 'ready', 'in_quarantine', 'checked_in' ], true ) ) {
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
		$first = $days[0];
		$last  = end( $days );
		foreach ( [ 'ready', 'ready_planned' ] as $key ) {
			if ( null !== $answer[ $key ] && ! self::is_day( $answer[ $key ] ) ) {
				return null;
			}
		}
		// A day and its planned twin are never both there; a day that came is not after today.
		if ( null !== $answer['ready'] && null !== $answer['ready_planned'] ) {
			return null;
		}
		foreach ( [ 'ready', 'ready_planned' ] as $key ) {
			if ( null !== $answer[ $key ] && $answer[ $key ] < $first ) {
				return null; // never ready before the fish arrived
			}
		}
		if ( ( 'ready' === $state ) !== ( null !== $answer['ready'] ) ) {
			return null;
		}
		if ( null !== $answer['ready'] && ( $answer['ready'] > $today || $answer['ready'] < $last ) ) {
			return null;
		}
		if ( ! is_array( $answer['origin'] ) ) {
			return null;
		}
		$places = [];
		foreach ( $answer['origin'] as $place ) {
			if ( ! is_string( $place ) ) {
				return null;
			}
			$place = self::place( $place );
			$key   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $place, 'UTF-8' ) : strtolower( $place );
			if ( '' !== $place && ! isset( $places[ $key ] ) ) {
				$places[ $key ] = $place;
			}
		}
		// The customer's Finished QT is the ready day; the Clean Room day stays behind.
		$finished = null !== $answer['ready'] ? $answer['ready'] : $answer['ready_planned'];
		return [
			'checked_in'       => array_values( $days ),
			'finished'         => $finished,
			'finished_planned' => null === $answer['ready'] && null !== $finished,
			'origin'           => array_values( $places ),
		];
	}

	/**
	 * A line whose order has left (LEFT_STATUSES): only a ready day the fish
	 * REACHED is its Finished QT; a planned one is left out (the fish went
	 * before it, so "Finished QT 12-18" under a fish shipped 12-03 would be
	 * untrue). Received and From stay. A reached day is kept as it is.
	 *
	 * @param array $clean From clean().
	 * @return array
	 */
	public static function left_line( array $clean ) {
		if ( ! empty( $clean['finished_planned'] ) ) {
			$clean['finished']         = null;
			$clean['finished_planned'] = false;
		}
		return $clean;
	}

	/**
	 * A place as printed: plain words (tags dropped, spaces folded), at most
	 * ORIGIN_MAX characters — cut as Misc cuts it (Line_Dates::short()): at
	 * the last space in the second half, then "…", so a place Misc already
	 * cut is printed as it came and never cut mid-word.
	 */
	private static function place( $text ) {
		$text = html_entity_decode( strip_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = trim( (string) preg_replace( '/[\x00-\x1F\x7F\s]+/u', ' ', $text ) );
		$len  = function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
		if ( $len <= self::ORIGIN_MAX ) {
			return $text;
		}
		$cut = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::ORIGIN_MAX - 1, 'UTF-8' ) : substr( $text, 0, self::ORIGIN_MAX - 1 );
		$sp  = function_exists( 'mb_strrpos' ) ? mb_strrpos( $cut, ' ', 0, 'UTF-8' ) : strrpos( $cut, ' ' );
		if ( false !== $sp && $sp >= (int) floor( self::ORIGIN_MAX / 2 ) ) {
			$cut = function_exists( 'mb_substr' ) ? mb_substr( $cut, 0, $sp, 'UTF-8' ) : substr( $cut, 0, $sp );
		}
		return rtrim( (string) $cut, ' ,;:&/-' ) . "\u{2026}";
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
	 * The words of one line's pills, in order: Received, Finished QT (the
	 * ready day, when one is known), From (when Misc names a place). A day
	 * still to come reads exactly like one that came; only its title says
	 * "(planned)".
	 *
	 * @param array  $clean From clean().
	 * @param string $today The site's day, Y-m-d.
	 * @return array[] [ { k: label, d: the day (or place) words, long: the title }, … ]
	 */
	public static function pill_words( array $clean, $today ) {
		$days  = array_values( (array) ( $clean['checked_in'] ?? [] ) );
		$short = [];
		$full  = [];
		foreach ( $days as $day ) {
			$short[] = self::short_day( $day, $today );
			$full[]  = FisHotel_Theme_US_Dates::show( $day );
		}
		$out = [];
		if ( $days ) {
			$out[] = [ 'k' => 'Received', 'd' => self::listed( $short, ' & ' ), 'long' => 'Received ' . self::listed( $full, ' and ' ) ];
		}
		if ( ! empty( $clean['finished'] ) ) {
			$out[] = [
				'k'    => 'Finished QT',
				'd'    => self::short_day( $clean['finished'], $today ),
				'long' => 'Finished QT ' . FisHotel_Theme_US_Dates::show( $clean['finished'] ) . ( ! empty( $clean['finished_planned'] ) ? ' (planned)' : '' ),
			];
		}
		$places = array_values( (array) ( $clean['origin'] ?? [] ) );
		if ( $places ) {
			$more  = count( $places ) - self::ORIGIN_SHOWN;
			$out[] = [
				'k'    => 'From',
				'd'    => $more > 0 ? implode( ', ', array_slice( $places, 0, self::ORIGIN_SHOWN ) ) . ' +' . $more : self::listed( $places, ' & ' ),
				'long' => 'From ' . self::listed( $places, ' and ' ),
			];
		}
		return $out;
	}

	/**
	 * Escaped words with each date ("11-30", "01-05-27") in a piece of its
	 * own that never breaks (a browser may break after a dash); the words
	 * between ("&", a place's words) may wrap in a narrow cell.
	 */
	private static function unbroken_dates( $escaped ) {
		$out = preg_replace( '/\b\d{2}-\d{2}(?:-\d{2})?\b/', '<span class="fh-inv-qt-pill__w">$0</span>', (string) $escaped );
		return null === $out ? (string) $escaped : $out;
	}

	/** "a", "a & b", "a, b & c" (with $and as the last joint). */
	private static function listed( array $items, $and ) {
		$items = array_values( $items );
		if ( count( $items ) <= 1 ) {
			return (string) ( $items[0] ?? '' );
		}
		$last = array_pop( $items );
		return implode( ', ', $items ) . $and . $last;
	}

	/**
	 * One line's row of pills as HTML. Every pill is the same: the label and
	 * the day (in a cell too narrow for the pill it wraps between the two,
	 * and between the words of a long place, never inside a date —
	 * woocommerce.css), hidden from screen readers, which read the full
	 * words of its title instead.
	 *
	 * @param array  $clean From clean().
	 * @param string $today The site's day, Y-m-d.
	 * @return string
	 */
	public static function pills( array $clean, $today ) {
		$out = '';
		foreach ( self::pill_words( $clean, $today ) as $w ) {
			$out .= '<span class="fh-inv-qt-pill" title="' . esc_attr( $w['long'] ) . '">'
				. '<span class="fh-inv-qt-pill__text" aria-hidden="true"><span class="fh-inv-qt-pill__k">' . esc_html( $w['k'] ) . '</span> <span class="fh-inv-qt-pill__d">' . self::unbroken_dates( esc_html( $w['d'] ) ) . '</span></span>'
				. '<span class="fh-sr-only">' . esc_html( $w['long'] . '.' ) . '</span></span>';
		}
		return '<span class="fh-inv-qt-pills">' . $out . '</span>';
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
	 * customer would read yesterday's planned day. Switch off: no header
	 * changes.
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
			echo '<div class="fh-inv-qt">' . $rows[0]['pill'] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pills() escapes.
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
				$out[ $n ] = [ 'name' => $line['name'], 'pill' => self::pills( $clean, $today ) ];
			}
		}
		return $out;
	}

	/**
	 * Lines one per row: the name, then its row of pills under it (pill
	 * null = a credit or a note; '' = a fish with no dates, an empty cell
	 * that takes no room).
	 *
	 * @param array $rows [ [ name, pill ], … ] (pill: HTML from pills(), '' or null).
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
		$left  = $order instanceof WC_Order && $order->has_status( self::LEFT_STATUSES );
		if ( $fish ) {
			$clean = isset( $answers[ $id ] ) ? self::clean( $answers[ $id ], $item->get_name(), $today ) : null;
			if ( null !== $clean && $left ) {
				$clean = self::left_line( $clean );
			}
			return null === $clean ? [] : [ [ 'name' => '', 'pill' => self::pills( $clean, $today ) ] ];
		}
		$rows = [];
		foreach ( FisHotel_Invoice_Lines::raw_fish_rows( $json ) as $n => $line ) {
			$key = $id . ':' . $n;
			if ( ! isset( $answers[ $key ] ) ) {
				continue;
			}
			$clean = self::clean( $answers[ $key ], $line['name'], $today );
			if ( null !== $clean ) {
				$clean  = $left ? self::left_line( $clean ) : $clean;
				$rows[] = [ 'name' => $line['name'] . ' × ' . max( 1, (int) $line['qty'] ), 'pill' => self::pills( $clean, $today ) ];
			}
		}
		return $rows;
	}
}

FisHotel_Invoice_QT_Dates::init();
