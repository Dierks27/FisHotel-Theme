<?php
/**
 * FisHotel_QT_Record — real quarantine dates on a fish page (v1.32.0).
 *
 * The FisHotel Misc plugin (0.46.24 and later) keeps, per fish product, a
 * small stored answer about the Clean Room groups behind it: worked out in
 * wp-admin and cron, read here with ONE call to
 * fishotel_cleanroom_public_facts(). The answer holds a state word and at
 * most four stored days; nothing else is copied out of it (clean()).
 *
 * What a fish page prints from it:
 *   - a fish that can be bought and whose fish are released: the green box
 *     "Quarantine Complete / Received 10-30-26 / Finished QT 11-27-26"
 *     (the owner's two customer words since theme 1.35.0, the same as the
 *     invoice lines; the customer's "Finished QT" is the stored sale date —
 *     the day the fish is ready to ship — never the Clean Room day: that is
 *     the day observation began, a staff day no customer reads);
 *   - a fish that can be bought but is NOT released (still in a QT tank, or
 *     its sale date is ahead): no box, and no "Finished QT" pill in the cart;
 *   - a Coming Soon fish in its observation week: the arrival panel says
 *     "In Observation", the Received day and "Finished QT" over the moment
 *     the fish is ready (inc/coming-soon.php);
 *   - anything the records cannot vouch for, Misc missing, older or switched
 *     off: exactly what 1.31.0 prints (fishotel_render_purchase_badge(), the
 *     1.31.0 panel, the pill).
 *
 * The rules (clean(), plan(), panel_plan(), lines()) are pure: no WordPress,
 * no clock — "today" is passed in. The rest reads the product and Misc.
 * tests/qt-record-test.php checks them.
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/us-dates.php';

final class FisHotel_QT_Record {

	/** The five state words an answer may carry. */
	const STATES = [ 'released', 'observation', 'in_quarantine', 'waiting', 'mixed' ];

	/** The keys of one answer, in order. Nothing else is ever copied. */
	const KEYS = [ 'state', 'checkin_from', 'checkin_to', 'release_from', 'release_to' ];

	/** Days from check-in to release, re-checked here (Misc checks each group). */
	const FLOOR = 28;

	/** "In Observation" only when the release day is at most this many days ahead. */
	const WINDOW = 14;

	/** The answers that mean "known not released" on a page that can be bought. */
	const NOT_RELEASED = [ 'in_quarantine', 'observation', 'waiting' ];

	/** Misc's answer per product id, asked once per request. */
	private static $asked = [];

	/* ───────────── pure: the rules ───────────── */

	/**
	 * The allow-list and the date rules (spec 3.4). Copies only the keys of
	 * the contract into a new array; one answer that fails makes the whole
	 * thing null.
	 *
	 * @param mixed  $facts What Misc returned.
	 * @param string $today The site's day, Y-m-d.
	 * @return array|null [ 'all' => answer, 'sizes' => [ key => answer ], 'unsized' => bool ]
	 */
	public static function clean( $facts, $today ) {
		if ( ! is_array( $facts ) || ! array_key_exists( 'all', $facts ) || ! self::is_day( $today ) ) {
			return null;
		}
		$all = self::clean_answer( $facts['all'], $today );
		if ( null === $all ) {
			return null;
		}
		$sizes = [];
		if ( isset( $facts['sizes'] ) && is_array( $facts['sizes'] ) ) {
			foreach ( $facts['sizes'] as $key => $answer ) {
				if ( ! is_string( $key ) || ! preg_match( '/^[a-z0-9-]+$/', $key ) ) {
					continue; // a key the contract cannot hold: dropped
				}
				$clean = self::clean_answer( $answer, $today );
				if ( null === $clean ) {
					return null;
				}
				$sizes[ $key ] = $clean;
			}
		}
		return [
			'all'     => $all,
			'sizes'   => $sizes,
			'unsized' => isset( $facts['unsized'] ) && true === $facts['unsized'],
		];
	}

	/**
	 * One answer through the allow-list and the date rules, or null.
	 *
	 * @param mixed  $answer
	 * @param string $today
	 * @return array|null
	 */
	private static function clean_answer( $answer, $today ) {
		if ( ! is_array( $answer ) || ! isset( $answer['state'] ) || ! in_array( $answer['state'], self::STATES, true ) ) {
			return null;
		}
		$out = [ 'state' => $answer['state'] ];
		foreach ( array_slice( self::KEYS, 1 ) as $key ) {
			$day = array_key_exists( $key, $answer ) ? $answer[ $key ] : null;
			if ( null === $day ) {
				$out[ $key ] = null;
				continue;
			}
			if ( ! self::is_day( $day ) ) {
				return null;
			}
			$out[ $key ] = $day;
		}
		$c0 = $out['checkin_from'];
		$c1 = $out['checkin_to'];
		$r0 = $out['release_from'];
		$r1 = $out['release_to'];
		if ( ( null === $c0 ) !== ( null === $c1 ) || ( null === $r0 ) !== ( null === $r1 ) ) {
			return null; // both or neither
		}
		if ( null !== $c0 && ( $c0 > $c1 || $c1 > $today ) ) {
			return null; // in order, and no check-in after today
		}
		if ( null !== $r0 && $r0 > $r1 ) {
			return null;
		}
		if ( 'released' === $out['state'] ) {
			if ( null === $c0 || null === $r0 || $r1 > $today ) {
				return null;
			}
			if ( $r0 < self::add_days( $c0, self::FLOOR ) ) {
				return null;
			}
		} elseif ( 'observation' === $out['state'] ) {
			if ( null === $c0 || null === $r0 || $r0 !== $r1 ) {
				return null;
			}
			if ( $r0 < $today || $r0 > self::add_days( $today, self::WINDOW ) ) {
				return null;
			}
			if ( $r0 < self::add_days( $c1, self::FLOOR ) ) {
				return null;
			}
		} elseif ( null !== $c0 || null !== $r0 ) {
			return null; // the other states carry no date
		}
		return $out;
	}

	/**
	 * Which box(es) a fish page that can be bought prints (spec 2.4 steps 3-8).
	 *
	 * @param mixed  $facts What Misc returned (cleaned here).
	 * @param array  $page  [
	 *     'buyable'       => bool  can be bought and is in stock (false: Misc is never asked),
	 *     'sized'         => bool  the in-stock variations differ by a size attribute,
	 *     'sizes'         => list of [ 'key' => size key, 'value' => the size button's value, 'tag' => 'Size 2–3"' ],
	 *     'dates_allowed' => bool  backorders are off on the fish and every in-stock size,
	 *     'picked'        => string the size value the form opens on ('' for none),
	 * ]
	 * @param string $today
	 * @return array [ 'shape' => 'today' ] | [ 'shape' => 'none' ]
	 *             | [ 'shape' => 'one', 'face' => face ] | [ 'shape' => 'follow', 'faces' => face[] ]
	 *         face: [ 'look' => 'green'|'today', 'tag' => string, 'lines' => [ [ label, Y-m-d|null ], … ],
	 *                 'key' => size value ('' for the first box), 'current' => bool ]
	 */
	public static function plan( $facts, array $page, $today ) {
		if ( empty( $page['buyable'] ) ) {
			return [ 'shape' => 'today' ];
		}
		$facts = self::clean( $facts, $today );
		if ( null === $facts ) {
			return [ 'shape' => 'today' ];
		}
		$ok    = ! empty( $page['dates_allowed'] );
		$sizes = isset( $page['sizes'] ) && is_array( $page['sizes'] ) ? array_values( $page['sizes'] ) : [];

		if ( empty( $page['sized'] ) ) {
			$kind = self::kind( $facts['all'], $ok );
			if ( 'Q' === $kind || 'W' === $kind ) {
				return [ 'shape' => 'none' ];
			}
			if ( 'U' === $kind ) {
				return [ 'shape' => 'today' ];
			}
			return [ 'shape' => 'one', 'face' => self::face( self::lines( $facts['all'] ), '' ) ];
		}
		if ( ! $sizes ) {
			return [ 'shape' => 'today' ];
		}
		if ( $facts['unsized'] ) {
			return in_array( self::kind( $facts['all'], $ok ), [ 'Q', 'W' ], true ) ? [ 'shape' => 'none' ] : [ 'shape' => 'today' ];
		}

		$answers = [];
		$kinds   = [];
		foreach ( $sizes as $i => $size ) {
			$key           = isset( $size['key'] ) ? (string) $size['key'] : '';
			$answers[ $i ] = ( '' !== $key && isset( $facts['sizes'][ $key ] ) ) ? $facts['sizes'][ $key ] : null;
			$kinds[ $i ]   = self::kind( $answers[ $i ], $ok );
		}
		if ( in_array( 'Q', $kinds, true ) || in_array( 'W', $kinds, true ) ) {
			return [ 'shape' => 'none' ];
		}
		if ( ! in_array( 'R', $kinds, true ) ) {
			return [ 'shape' => 'today' ];
		}

		$faces = [];
		foreach ( $sizes as $i => $size ) {
			if ( 'R' === $kinds[ $i ] ) {
				$face        = self::face( self::lines( $answers[ $i ] ), isset( $size['tag'] ) ? (string) $size['tag'] : '' );
				$face['key'] = isset( $size['value'] ) ? (string) $size['value'] : '';
				$faces[]     = $face;
			}
		}
		if ( 1 === count( $sizes ) ) {
			$faces[0]['key'] = '';
			return [ 'shape' => 'one', 'face' => $faces[0] ];
		}

		$all_r = ! in_array( 'U', $kinds, true );
		if ( $all_r ) {
			$same = true;
			foreach ( $faces as $face ) {
				$same = $same && $face['lines'] === $faces[0]['lines'];
			}
			if ( $same ) {
				$one        = $faces[0];
				$one['tag'] = 'All sizes';
				$one['key'] = '';
				return [ 'shape' => 'one', 'face' => $one ];
			}
		}

		$first = $all_r
			? self::face( self::every_size_lines( $answers ), '' )
			: [ 'look' => 'today', 'tag' => '', 'lines' => [], 'key' => '', 'current' => false ];
		$picked = isset( $page['picked'] ) ? (string) $page['picked'] : '';
		$hit    = false;
		foreach ( $faces as $face ) {
			$hit = $hit || ( '' !== $picked && $face['key'] === $picked );
		}
		$out = [];
		foreach ( array_merge( [ $first ], $faces ) as $face ) {
			$face['current'] = $hit ? $face['key'] === $picked : '' === $face['key'];
			$out[]           = $face;
		}
		return [ 'shape' => 'follow', 'faces' => $out ];
	}

	/**
	 * The Coming Soon panel of a fish (spec 2.4 step 2): the observation
	 * words when the whole-product answer is "observation" and its release
	 * day is the Coming Soon moment's own site day; otherwise null (the
	 * 1.31.0 panel). Only called while the moment is ahead.
	 *
	 * @param mixed  $facts      What Misc returned.
	 * @param string $moment_day The moment's site day, Y-m-d.
	 * @param string $today
	 * @return array|null [ 'checkin_line' => HTML ] for fishotel_cs_render_arrival_panel()
	 */
	public static function panel_plan( $facts, $moment_day, $today ) {
		$facts = self::clean( $facts, $today );
		if ( null === $facts || 'observation' !== $facts['all']['state'] || ! is_string( $moment_day ) || $facts['all']['release_to'] !== $moment_day ) {
			return null;
		}
		return [ 'checkin_line' => self::line_html( self::checkin_line( $facts['all'] ), 'fh-arrival-panel__k' ) ];
	}

	/**
	 * The two lines of a released answer (spec 2.1), in the two customer
	 * words: Received, and Finished QT = the sale day (the ready day). Never
	 * more than one date on a line.
	 *
	 * @param array $answer A cleaned "released" answer.
	 * @return array [ [ label, Y-m-d|null ], [ label, Y-m-d ] ]
	 */
	public static function lines( array $answer ) {
		return [
			self::checkin_line( $answer ),
			$answer['release_from'] === $answer['release_to']
				? [ 'Finished QT', $answer['release_to'] ]
				: [ 'All finished QT by', $answer['release_to'] ],
		];
	}

	/**
	 * The first box when every size on sale is released on its own days.
	 *
	 * @param array $answers Cleaned "released" answers.
	 * @return array
	 */
	public static function every_size_lines( array $answers ) {
		$last = '';
		foreach ( $answers as $answer ) {
			if ( is_array( $answer ) && $answer['release_to'] > $last ) {
				$last = $answer['release_to'];
			}
		}
		return [ [ 'Every size finished QT by', $last ], [ 'Pick a size to see its dates', null ] ];
	}

	/**
	 * Whether a cart line is known not released (spec 2.8): the answer for
	 * its own size, or the whole product's on a one-size or "unsized" fish,
	 * is in_quarantine, observation or waiting.
	 *
	 * @param mixed  $facts    What Misc returned.
	 * @param string $size_key The line's size key ('' when it has no size of its own).
	 * @param string $today
	 * @return bool
	 */
	public static function not_released( $facts, $size_key, $today ) {
		$facts = self::clean( $facts, $today );
		if ( null === $facts ) {
			return false;
		}
		$size_key = (string) $size_key;
		if ( '' === $size_key || $facts['unsized'] ) {
			return in_array( $facts['all']['state'], self::NOT_RELEASED, true );
		}
		return isset( $facts['sizes'][ $size_key ] ) && in_array( $facts['sizes'][ $size_key ]['state'], self::NOT_RELEASED, true );
	}

	/**
	 * One green box (spec 2.6). The 1.31.0 box ('today' face) is not built
	 * here: render() prints fishotel_render_purchase_badge() for it.
	 *
	 * @param array $face   A face of plan().
	 * @param bool  $follow Inside the follow wrapper: carries data-fh-qt-face.
	 * @return string
	 */
	public static function face_html( array $face, $follow ) {
		$class = 'fh-qt-cert' . ( ! empty( $face['current'] ) && $follow ? ' is-current' : '' );
		$attr  = $follow ? ' data-fh-qt-face="' . esc_attr( isset( $face['key'] ) ? $face['key'] : '' ) . '"' : '';
		$tag   = isset( $face['tag'] ) ? (string) $face['tag'] : '';
		$html  = "\n        <div class=\"" . $class . '"' . $attr . ">\n";
		if ( '' !== $tag ) {
			$html .= "            <div class=\"fh-qt-cert__header fh-qt-cert__header--sized\">\n"
				. "                <span class=\"fh-qt-cert__check\">&#10003;</span>\n"
				. "                <span class=\"fh-qt-cert__titles\">\n"
				. "                    <span class=\"fh-qt-cert__title\">Quarantine Complete</span>\n"
				. '                    <span class="fh-qt-cert__for">' . esc_html( $tag ) . "</span>\n"
				. "                </span>\n"
				. "            </div>\n";
		} else {
			$html .= "            <div class=\"fh-qt-cert__header\">\n"
				. "                <span class=\"fh-qt-cert__check\">&#10003;</span>\n"
				. "                <span class=\"fh-qt-cert__title\">Quarantine Complete</span>\n"
				. "            </div>\n";
		}
		$lines = [];
		foreach ( $face['lines'] as $line ) {
			$lines[] = self::line_html( $line, 'fh-qt-cert__k' );
		}
		$html .= "            <div class=\"fh-qt-cert__protocol\">\n                "
			. implode( "<br>\n                ", $lines )
			. "\n            </div>\n        </div>\n";
		return $html;
	}

	/* ───────────── the page: reads the product and Misc ───────────── */

	/**
	 * What the buy box prints for a fish that can be bought (spec 2.4, 2.6).
	 *
	 * @param WC_Product $product
	 * @param array      $variations_data In-stock variations, as single-product.php holds them.
	 * @param bool       $is_unavailable  single-product.php's "cannot be bought at all".
	 * @return string|null null: print the 1.31.0 box (the template's own call); '': no box; else the HTML.
	 */
	public static function render( $product, $variations_data, $is_unavailable ) {
		if ( ! $product instanceof WC_Product || $is_unavailable ) {
			return null;
		}
		$page = self::page( $product, (array) $variations_data );
		if ( ! $page['buyable'] ) {
			return null; // sold out, unavailable: Misc is not asked
		}
		$plan = self::plan( self::ask( $product->get_id() ), $page, self::today() );
		if ( 'today' === $plan['shape'] ) {
			return null;
		}
		if ( 'none' === $plan['shape'] ) {
			return '';
		}
		if ( 'one' === $plan['shape'] ) {
			return self::face_html( $plan['face'], false );
		}
		$html = "\n        <div class=\"fh-qt-follow\" data-fh-qt-follow data-fh-qt-attr=\"" . esc_attr( $page['attr'] ) . '">';
		foreach ( $plan['faces'] as $face ) {
			if ( 'today' === $face['look'] ) {
				$html .= self::today_face( $product->get_id(), ! empty( $face['current'] ) );
			} else {
				$html .= self::face_html( $face, true );
			}
		}
		return $html . "\n        </div>\n";
	}

	/**
	 * The Coming Soon panel's observation words for a fish, or null for the
	 * 1.31.0 panel.
	 *
	 * @param int $product_id
	 * @param int $release_ts The moment (fishotel_cs_release_ts(), ahead).
	 * @return array|null
	 */
	public static function panel( $product_id, $release_ts ) {
		$release_ts = (int) $release_ts;
		if ( $release_ts <= 0 ) {
			return null;
		}
		return self::panel_plan( self::ask( $product_id ), wp_date( 'Y-m-d', $release_ts ), self::today() );
	}

	/**
	 * Whether a cart or checkout line keeps its "Finished QT" pill off.
	 *
	 * @param int $product_id   The parent product.
	 * @param int $variation_id The line's variation (0 for a one-size fish).
	 * @return bool
	 */
	public static function line_not_released( $product_id, $variation_id ) {
		$product_id = (int) $product_id;
		if ( $product_id <= 0 || ! function_exists( 'fishotel_cleanroom_public_facts' ) ) {
			return false;
		}
		$key = '';
		if ( (int) $variation_id > 0 && function_exists( 'wc_get_product' ) && function_exists( 'fishotel_cleanroom_size_key' ) ) {
			$variation = wc_get_product( (int) $variation_id );
			if ( $variation && is_callable( [ $variation, 'get_attributes' ] ) ) {
				foreach ( (array) $variation->get_attributes() as $name => $value ) {
					if ( preg_match( '/size/i', (string) $name ) && is_scalar( $value ) && '' !== (string) $value ) {
						$key = (string) fishotel_cleanroom_size_key( (string) $value );
						break;
					}
				}
			}
		}
		return self::not_released( self::ask( $product_id ), $key, self::today() );
	}

	/**
	 * The words of a cart or checkout line's quarantine pill ('' = no pill):
	 *
	 *   - while Misc shows the quarantine dates (fishotel_cleanroom_dates_shown(),
	 *     Misc 0.46.28+): "Finished QT" — the owner's words, the same as the
	 *     invoice lines — on a quarantined fish the records do not call
	 *     unreleased (line_not_released()), never on a sticker giveaway line
	 *     (cart item data fh_sticker: no fish);
	 *   - switched off, or Misc older or missing: exactly as before 1.35.0,
	 *     "QT Complete" on every quarantined-fish line (the sticker line too,
	 *     as it always did).
	 *
	 * @param int   $product_id The parent product.
	 * @param array $cart_item  The cart line (variation_id, fh_sticker).
	 * @return string
	 */
	public static function cart_pill( $product_id, $cart_item ) {
		$cart_item = is_array( $cart_item ) ? $cart_item : [];
		$on        = self::dates_shown();
		if ( $on && ! empty( $cart_item['fh_sticker'] ) ) {
			return '';
		}
		if ( (int) $product_id <= 0 || ! function_exists( 'fishotel_is_quarantined_fish' ) || ! fishotel_is_quarantined_fish( (int) $product_id ) ) {
			return '';
		}
		if ( self::line_not_released( (int) $product_id, isset( $cart_item['variation_id'] ) ? (int) $cart_item['variation_id'] : 0 ) ) {
			return '';
		}
		return $on ? __( 'Finished QT', 'fishotel' ) : __( 'QT Complete', 'fishotel' );
	}

	/** Whether Misc shows the quarantine dates now (its switch); false when Misc cannot say. */
	public static function dates_shown() {
		if ( ! function_exists( 'fishotel_cleanroom_dates_shown' ) ) {
			return false;
		}
		try {
			return true === fishotel_cleanroom_dates_shown();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Misc's answer for a product, as the fish page reads it (null when the
	 * switch is off, Misc is missing, or there is no record). For other
	 * theme modules, so that every page reaches Misc through this one door
	 * and obeys the same switch. (Invoices no longer use it since v1.35.0:
	 * this answer only knows fish nobody holds; inc/invoice-qt-dates.php
	 * asks Misc's per-line answer instead.)
	 *
	 * @param int $product_id The parent product.
	 * @return mixed
	 */
	public static function answer( $product_id ) {
		return self::ask( $product_id );
	}

	/** Whether Misc can answer at all (0.46.24 and later active). Asks nothing. */
	public static function available() {
		return function_exists( 'fishotel_cleanroom_public_facts' );
	}

	/** Forget the answers asked during this request (a long-running request, the tests). */
	public static function forget() {
		self::$asked = [];
	}

	/* ───────────── inside ───────────── */

	/**
	 * Misc's answer for a product: once per request, only through
	 * fishotel_cleanroom_public_facts(), never anything else of Misc's.
	 *
	 * @param int $product_id
	 * @return mixed
	 */
	private static function ask( $product_id ) {
		$product_id = (int) $product_id;
		if ( array_key_exists( $product_id, self::$asked ) ) {
			return self::$asked[ $product_id ];
		}
		$answer = null;
		if ( $product_id > 0 && function_exists( 'fishotel_cleanroom_public_facts' ) ) {
			try {
				$answer = fishotel_cleanroom_public_facts( $product_id );
			} catch ( Throwable $e ) {
				$answer = null;
			}
		}
		self::$asked[ $product_id ] = $answer;
		return $answer;
	}

	/** The site's day, Y-m-d. */
	private static function today() {
		return wp_date( 'Y-m-d' );
	}

	/**
	 * What plan() needs to know about the page: read from the product and
	 * its in-stock variations, nothing stored.
	 *
	 * @param WC_Product $product
	 * @param array      $variations_data
	 * @return array plan()'s $page, plus 'attr' (the size select's name)
	 */
	private static function page( $product, array $variations_data ) {
		$page = [ 'buyable' => false, 'sized' => false, 'sizes' => [], 'dates_allowed' => true, 'picked' => '', 'attr' => '' ];
		$variable = $product->is_type( 'variable' );
		if ( $variable ? ! $variations_data : ! $product->is_in_stock() ) {
			return $page;
		}
		$page['buyable']       = true;
		$page['dates_allowed'] = ! $product->backorders_allowed();
		foreach ( $variations_data as $v ) {
			if ( ! empty( $v['backorders_allowed'] ) ) {
				$page['dates_allowed'] = false;
			}
		}
		if ( ! $variable || ! function_exists( 'fishotel_cleanroom_size_key' ) ) {
			return $page;
		}
		$size_name = '';
		$options   = [];
		foreach ( $product->get_variation_attributes() as $name => $values ) {
			if ( preg_match( '/size/i', (string) $name ) ) {
				$size_name = (string) $name;
				$options   = (array) $values;
				break;
			}
		}
		if ( '' === $size_name ) {
			return $page; // the sizes do not differ by a size attribute: the whole product
		}
		$attr  = 'attribute_' . sanitize_title( $size_name );
		$keyed = []; // sanitized value => size key, of the in-stock variations
		foreach ( $variations_data as $v ) {
			$value = isset( $v['attributes'][ $attr ] ) ? (string) $v['attributes'][ $attr ] : '';
			if ( '' === $value ) {
				return $page; // a size set to "any": the whole product
			}
			$keyed[ sanitize_title( $value ) ] = (string) fishotel_cleanroom_size_key( $value );
		}
		$label = wc_attribute_label( $size_name );
		$sizes = [];
		foreach ( fishotel_sort_variation_options( $options, $size_name ) as $option ) {
			$slug = sanitize_title( (string) $option );
			if ( ! isset( $keyed[ $slug ] ) ) {
				continue;
			}
			$sizes[] = [
				'key'   => $keyed[ $slug ],
				'value' => (string) $option,
				'tag'   => trim( $label . ' ' . fishotel_variation_option_label( $size_name, (string) $option ) ),
			];
		}
		// The size the form opens on: the template's own rule (?attribute_…=, else the default).
		$selected = isset( $_REQUEST[ $attr ] ) ? wc_clean( wp_unslash( $_REQUEST[ $attr ] ) ) : $product->get_variation_default_attribute( $size_name ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$picked   = '';
		foreach ( $sizes as $size ) {
			if ( is_string( $selected ) && '' !== $selected && sanitize_title( $size['value'] ) === sanitize_title( $selected ) ) {
				$picked = $size['value'];
				break;
			}
		}
		$page['sized']  = true;
		$page['sizes']  = $sizes;
		$page['picked'] = $picked;
		$page['attr']   = $attr;
		return $page;
	}

	/**
	 * The 1.31.0 box as the first box of the follow wrapper: the bytes of
	 * fishotel_render_purchase_badge(), with only its opening tag carrying
	 * the follow attributes.
	 *
	 * @param int  $product_id
	 * @param bool $current
	 * @return string
	 */
	private static function today_face( $product_id, $current ) {
		if ( ! function_exists( 'fishotel_render_purchase_badge' ) ) {
			return '';
		}
		ob_start();
		fishotel_render_purchase_badge( $product_id );
		$badge = (string) ob_get_clean();
		$open  = '<div class="fh-qt-cert">';
		$at    = strpos( $badge, $open );
		if ( false === $at ) {
			return '';
		}
		return substr_replace( $badge, '<div class="fh-qt-cert' . ( $current ? ' is-current' : '' ) . '" data-fh-qt-face="">', $at, strlen( $open ) );
	}

	/** R released with dates, Q in a QT tank, W not released yet, U cannot tell. */
	private static function kind( $answer, $dates_allowed ) {
		if ( ! is_array( $answer ) ) {
			return 'U';
		}
		switch ( $answer['state'] ) {
			case 'released':
				return $dates_allowed ? 'R' : 'U';
			case 'in_quarantine':
				return 'Q';
			case 'observation':
			case 'waiting':
				return 'W';
		}
		return 'U';
	}

	/** A green face. */
	private static function face( array $lines, $tag ) {
		return [ 'look' => 'green', 'tag' => (string) $tag, 'lines' => $lines, 'key' => '', 'current' => false ];
	}

	/** "Received 10-30-26", or "Received on different days" with no date. */
	private static function checkin_line( array $answer ) {
		return $answer['checkin_from'] === $answer['checkin_to']
			? [ 'Received', $answer['checkin_to'] ]
			: [ 'Received on different days', null ];
	}

	/** A line as HTML: the grey label, then the day in <time>, written by the US-date helper. */
	private static function line_html( array $line, $label_class ) {
		$html = '<span class="' . esc_attr( $label_class ) . '">' . esc_html( $line[0] ) . '</span>';
		if ( isset( $line[1] ) && null !== $line[1] ) {
			$html .= ' <time datetime="' . esc_attr( $line[1] ) . '">' . esc_html( FisHotel_Theme_US_Dates::show( $line[1] ) ) . '</time>';
		}
		return $html;
	}

	/** A strict, real Y-m-d. */
	private static function is_day( $value ) {
		return FisHotel_Theme_US_Dates::is_ymd( $value );
	}

	/** A Y-m-d plus $n calendar days (the digits as a calendar day, no time zone). */
	private static function add_days( $ymd, $n ) {
		$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $ymd, new DateTimeZone( 'UTC' ) );
		return $day ? $day->modify( '+' . (int) $n . ' days' )->format( 'Y-m-d' ) : '9999-12-31';
	}
}
