<?php
/**
 * Product page layout decisions (v1.30.0; the fish band v1.30.2) — which
 * fact goes where, and what is printed when a field is empty.
 *
 * The product page (woocommerce/single-product.php) shows, under the photo
 * and the buy box, a row of short facts ("at a glance"); then one band with
 * the description (and its Fun Facts card) and a plain list of longer
 * entries (the Fish Dossier): on a fish page pieces that even themselves
 * out, on every other product two columns. Every piece is optional.
 * The rules that keep the page tidy with 0, 1, 2 or all pieces filled live
 * here, away from the markup, so they can be tested:
 *
 *   split()       the fact rows → glance cells / entries before the care
 *                 notes / entries after them; a row that only repeats the
 *                 line under the name is dropped
 *   care_notes()  Foods & Feeding, Habitat & Behavior (never on a
 *                 medication page)
 *   link_tags()   a tag pill that says the same as a glance cell is not
 *                 printed; the cell links to the tag instead
 *   top_modifier() where the glance row sits (under the photo and buy box,
 *                 or beside the photo when there is no buy form)
 *   body()        which columns and headings the band below prints
 *   beside()      on a fish page, the Dossier beside a short description?
 *   split_prose() may a one-paragraph description run on into a 2nd column
 *   crumb_order() the order of the category links above the name (every
 *                 category of the product is one link, the widest first)
 *
 * Pure PHP — no WordPress, no database, nothing stored. Covered by
 * tests/product-layout-test.php.
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

class FisHotel_Product_Layout {

	/** A fact this short (characters of plain text) fits the glance row. */
	const GLANCE_MAX = 28;

	/** Fewer short facts than this: no glance row (one cell alone looks lost). */
	const GLANCE_MIN_CELLS = 2;

	/**
	 * A food's or medication's rows, when there are this many or fewer,
	 * are printed above the description instead of in a column of their
	 * own (one "Food Source" alone behind a dividing line looks lost).
	 */
	const LEDE_MAX = 2;

	/*
	 * ── beside(): the Dossier beside a short description (v1.30.2) ───────
	 * On a fish page with a description, no Fun Facts card and two or more
	 * entries, the band can be three columns from 960px wide: the
	 * description in the first third, the Dossier's entries in two columns
	 * in the other two thirds. Chosen only when the three come out about as
	 * tall as each other; otherwise the pieces stack (both are good, so a
	 * wrong guess only picks the other good layout). The heights are a
	 * guess from the number of characters, with these sizes copied from
	 * assets/css/main.css ("A fish page"): change one there, re-check the
	 * beside() tests in tests/product-layout-test.php.
	 */

	/** Characters per line in each beside column (the description column and each Dossier column, at 1440 and 1024 alike). */
	const BESIDE_CPL = 44;

	/** One line of description: .fh-story__prose 15px × line-height 1.8. */
	const PROSE_LINE = 27;

	/** Between two paragraphs (.fh-story__prose > * margin-bottom). */
	const BLOCK_GAP = 16;

	/** Between two list items (.fh-story__prose li margin-bottom). */
	const LI_GAP = 6;

	/** One line of an entry: .fh-dossier__text 14px × line-height 1.7. */
	const NOTE_LINE = 23.8;

	/** An entry's label: .fh-dossier__label 10px × 1.4 + 8px under it. */
	const LABEL = 22;

	/** Between two entries in one column (.fh-pdp-body--flow .fh-dossier__item margin-bottom). */
	const ENTRY_GAP = 28;

	/** The h2 over each column: .fh-pdp-h2 26px × 1.25 + 22px under it. */
	const HEAD = 55;

	/** The shortest of the three columns is at least this share of the tallest. */
	const BESIDE_MIN = 0.75;

	/** A description that is one paragraph this long (characters) may go on into the second column. */
	const SPLIT_MIN = 400;

	/** Tags stripped, entities decoded, spaces tidied, trimmed. */
	public static function plain( $html ) {
		$text = html_entity_decode( strip_tags( (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/\s+/u', ' ', str_replace( "\xC2\xA0", ' ', $text ) );
		return trim( (string) $text );
	}

	/** Characters (not bytes) in a text. */
	public static function length( $text ) {
		$n = preg_match_all( '/./su', (string) $text );
		return false === $n ? strlen( (string) $text ) : $n;
	}

	/** Same words, capitals and spaces aside. */
	private static function same( $a, $b ) {
		$fold = function ( $t ) {
			$t = self::plain( $t );
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( $t, 'UTF-8' ) : strtolower( $t );
		};
		return $fold( $a ) === $fold( $b );
	}

	/** Short enough for the glance row? The Reef Safe badge always is. */
	public static function is_short( array $row ) {
		if ( false !== strpos( (string) $row[1], 'fh-spec-badge' ) ) {
			return true;
		}
		$text = self::plain( $row[1] );
		return '' !== $text && self::length( $text ) <= self::GLANCE_MAX;
	}

	/**
	 * The fact rows of a product → where each one is printed.
	 *
	 *  - A row that says the same as the line under the name is dropped
	 *    (Scientific Name on a fish, Food Source on a food).
	 *  - Scientific Name (when it differs) is an entry, first.
	 *  - Common Names is an entry, last, labelled "Also Known As".
	 *  - Short rows are the glance cells — when there are at least two.
	 *    A single short row is an entry instead.
	 *  - Every other row is an entry, in row order.
	 *
	 * @param array[] $rows     [ label, html ] pairs (html already escaped).
	 * @param string  $subtitle The line under the product name ('' = none).
	 * @return array{ glance: array[], before: array[], after: array[] }
	 *               before / after = entries above / below the care notes.
	 */
	public static function split( array $rows, $subtitle = '' ) {
		$subtitle = self::plain( $subtitle );
		$first    = [];
		$last     = [];
		$rest     = [];
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row[0], $row[1] ) || '' === trim( (string) $row[1] ) ) {
				continue;
			}
			$row = [ (string) $row[0], (string) $row[1] ];
			if ( '' !== $subtitle && self::same( $row[1], $subtitle ) ) {
				continue;
			}
			if ( 'Scientific Name' === $row[0] ) {
				$first[] = $row;
			} elseif ( 'Common Names' === $row[0] ) {
				$last[] = [ 'Also Known As', $row[1] ];
			} else {
				$rest[] = $row;
			}
		}
		$short = array_values( array_filter( $rest, [ __CLASS__, 'is_short' ] ) );
		if ( count( $short ) < self::GLANCE_MIN_CELLS ) {
			return [ 'glance' => [], 'before' => array_merge( $first, $rest ), 'after' => $last ];
		}
		$long = array_values( array_filter( $rest, function ( $row ) {
			return ! self::is_short( $row );
		} ) );
		return [ 'glance' => $short, 'before' => array_merge( $first, $long ), 'after' => $last ];
	}

	/**
	 * The two care notes as entries. Never on a medication page: the
	 * site-wide default text would print a feeding schedule under a
	 * medicated food (v1.29.0).
	 *
	 * @param string $foods   Foods & Feeding text ('' = none).
	 * @param string $habitat Habitat & Behavior text ('' = none).
	 * @param bool   $is_med  Medication, medicated food or Amazon product.
	 * @return array[] [ label, plain text ] pairs.
	 */
	public static function care_notes( $foods, $habitat, $is_med ) {
		$notes = [];
		if ( $is_med ) {
			return $notes;
		}
		if ( '' !== trim( (string) $foods ) ) {
			$notes[] = [ 'Foods & Feeding', (string) $foods ];
		}
		if ( '' !== trim( (string) $habitat ) ) {
			$notes[] = [ 'Habitat & Behavior', (string) $habitat ];
		}
		return $notes;
	}

	/**
	 * Tag pills that only repeat a glance cell. The pill is not printed
	 * and the cell's value links to the tag's page instead, so nothing is
	 * said twice and no link is lost.
	 *
	 *  - Temperament and Region: a tag named exactly as the cell reads.
	 *  - Reef Safe showing "Yes": a tag named "Reef Safe".
	 *
	 * @param array[]  $glance Glance cells from split().
	 * @param string[] $tags   Tag key => tag name (the pills about to be printed).
	 * @return array{ links: array<int, int|string>, drop: array<int, int|string> }
	 *               links = cell index => tag key; drop = tag keys not to print.
	 */
	public static function link_tags( array $glance, array $tags ) {
		$links = [];
		$drop  = [];
		foreach ( array_values( $glance ) as $i => $cell ) {
			$label = (string) $cell[0];
			$text  = self::plain( $cell[1] );
			if ( 'Temperament' === $label || 'Region' === $label ) {
				$want = $text;
			} elseif ( 'Reef Safe' === $label && preg_match( '/(?:^|\s)yes$/i', $text ) ) {
				$want = 'Reef Safe';
			} else {
				continue;
			}
			foreach ( $tags as $key => $name ) {
				if ( ! in_array( $key, $drop, true ) && self::same( $name, $want ) ) {
					$links[ $i ] = $key;
					$drop[]      = $key;
					break;
				}
			}
		}
		return [ 'links' => $links, 'drop' => $drop ];
	}

	/**
	 * Is the page printed without a buy form? Coming Soon (the arrival
	 * panel stands in its place) or a product that cannot be bought. A gift
	 * card and an Amazon medication print their own form or button.
	 */
	public static function no_buy_form( $is_coming_soon, $is_unavailable, $is_gift_card, $is_amazon_med ) {
		return (bool) $is_coming_soon || ( $is_unavailable && ! $is_gift_card && ! $is_amazon_med );
	}

	/**
	 * Class added to .fh-product-layout: where the glance row sits.
	 * '' when there is no glance row.
	 */
	public static function top_modifier( $glance_cells, $no_buy_form ) {
		if ( $glance_cells < self::GLANCE_MIN_CELLS ) {
			return '';
		}
		return $no_buy_form ? 'fh-product-layout--facts-beside' : 'fh-product-layout--facts-below';
	}

	/**
	 * Last word of the story heading: "Fish", "Product", "Food", or ''
	 * (the heading is then "Description").
	 *
	 * @param bool   $is_fish
	 * @param bool   $is_med     Medication / Amazon product, or in the Medications category.
	 * @param string $about_word FisHotel_Med_Listing::about_word().
	 * @param bool   $is_food    In a food category.
	 */
	public static function story_word( $is_fish, $is_med, $about_word, $is_food ) {
		if ( $is_fish ) {
			return 'Fish';
		}
		if ( $is_med ) {
			return '' !== (string) $about_word ? (string) $about_word : 'Product';
		}
		return $is_food ? 'Food' : '';
	}

	/**
	 * What the band under the top area prints.
	 *
	 * On a FISH page (not a medication) the band is a stack of pieces that
	 * even themselves out (v1.30.2, "flow"): About This Fish, its text in
	 * two even columns; the Fun Facts card across the band; the Fish
	 * Dossier, its entries in two even columns. Two rules on the content:
	 *  - lone: a description and exactly ONE entry (a single care note,
	 *    only "Also Known As"): no "Fish Dossier" of its own; the entry is
	 *    an h3 printed as the last block of the story;
	 *  - beside(): the Dossier beside a short description, worked out by
	 *    the page once the entries' texts are known.
	 *
	 * Every other product (medication, food, gift card …) keeps the
	 * v1.30.0 band. There, three places can hold the entries (the longer
	 * facts and the care notes):
	 *  - the details column, right of the story — the Fish Dossier;
	 *  - the same column printed BEFORE the story in the HTML when its rows
	 *    have no heading (a food's or a medication's rows): on a phone
	 *    "Contains" is then above the description, not the last thing on
	 *    the page. On a wide screen it is still the right-hand column;
	 *  - a short list above the description ("lede") when there are only
	 *    one or two such rows: no second column for them.
	 *
	 * The quarantine-planning heading and its two tool buttons are gone
	 * (v1.30.2): the two tools are in the site menu and footer on every page.
	 *
	 * @param array $in has_text (bool: description text), facts (int: fun
	 *                  facts), before / care / after (int: entries),
	 *                  is_fish (bool), is_med (bool: a medication page).
	 * @return array{
	 *   band: bool, story: bool, prose: bool, card: bool, lede: bool,
	 *   details: bool, details_first: bool, entries: int, flow: bool,
	 *   lone: bool, band_class: string, dossier_class: string,
	 *   dossier_title: bool, entry_tag: string
	 * }
	 */
	public static function body( array $in ) {
		$has_text = ! empty( $in['has_text'] );
		$facts    = (int) ( $in['facts'] ?? 0 );
		$care     = (int) ( $in['care'] ?? 0 );
		$entries  = (int) ( $in['before'] ?? 0 ) + $care + (int) ( $in['after'] ?? 0 );
		$is_fish  = ! empty( $in['is_fish'] );
		$flow     = $is_fish && empty( $in['is_med'] );

		$story = $has_text || $facts > 0;

		if ( $flow ) {
			$lone    = $has_text && 1 === $entries;
			$details = $entries > 0 && ! $lone;
			return [
				'band'          => $story || $details,
				'story'         => $story,
				'prose'         => $has_text,
				'card'          => $facts > 0,
				'lede'          => false,
				'details'       => $details,
				'details_first' => false,
				'entries'       => $entries,
				'flow'          => true,
				'lone'          => $lone,
				'band_class'    => 'fh-pdp-body fh-pdp-body--flow',
				'dossier_class' => 'fh-dossier',
				'dossier_title' => $details,
				// The lone entry is an h3 under "About This Fish"; the
				// others are h3 under "Fish Dossier".
				'entry_tag'     => 'h3',
			];
		}

		// "Fish Dossier" only over entries, and only on a fish or over a
		// care note; a food's or medication's rows stand as a plain list.
		$title = $entries > 0 && ( $is_fish || $care > 0 );

		$lede    = $story && $entries > 0 && $entries <= self::LEDE_MAX && ! $title;
		$details = $entries > 0 && ! $lede;
		$first   = $details && $story && ! $title;

		$band_class = 'fh-pdp-body';
		if ( $story xor $details ) {
			$band_class .= ' fh-pdp-body--solo';
			if ( $details ) {
				$band_class .= ' fh-pdp-body--care-only';
			}
		} elseif ( $first ) {
			$band_class .= ' fh-pdp-body--details-first';
		}
		$dossier_class = 'fh-dossier';
		if ( $entries > 0 && ! $title ) {
			$dossier_class .= ' fh-dossier--untitled';
		}

		return [
			'band'          => $story || $details,
			'story'         => $story,
			'prose'         => $has_text,
			'card'          => $facts > 0,
			'lede'          => $lede,
			'details'       => $details,
			'details_first' => $first,
			'entries'       => $entries,
			'flow'          => false,
			'lone'          => false,
			'band_class'    => $band_class,
			'dossier_class' => $dossier_class,
			'dossier_title' => $title,
			// Headings never skip a level: an entry is an h3 under the
			// column's or the story's h2, an h2 when it has neither above
			// it (rows printed before the story come before its h2).
			'entry_tag'     => ( $title || ( $story && ! $first ) ) ? 'h3' : 'h2',
		];
	}

	/** Lines a text of $n characters takes in a beside column. */
	private static function lines( $n ) {
		return max( 1, (int) ceil( $n / self::BESIDE_CPL ) );
	}

	/**
	 * The description's height (px) in the narrow column, or null when it
	 * holds something whose height cannot be guessed from its characters.
	 */
	private static function prose_height( $html ) {
		$html = (string) $html;
		if ( preg_match( '~<(?:img|table|iframe|video|audio|embed|object|figure|blockquote|h[1-6]|pre|hr)\b~i', $html ) ) {
			return null;
		}
		if ( ! preg_match_all( '~<(p|li)\b[^>]*>(.*?)</\1>~is', $html, $m, PREG_SET_ORDER ) ) {
			return null;
		}
		$h    = 0;
		$prev = '';
		foreach ( $m as $i => $block ) {
			$tag = strtolower( $block[1] );
			$h  += self::lines( self::length( self::plain( $block[2] ) ) ) * self::PROSE_LINE;
			if ( $i > 0 ) {
				$h += ( 'li' === $tag && 'li' === $prev ) ? self::LI_GAP : self::BLOCK_GAP;
			}
			$prev = $tag;
		}
		return $h;
	}

	/** One entry's height (px): its label, then its text; a line typed in the box starts a new line (pre-line). */
	private static function entry_height( $text ) {
		$lines = 0;
		foreach ( explode( "\n", (string) $text ) as $segment ) {
			$lines += self::lines( self::length( self::plain( $segment ) ) );
		}
		return self::LABEL + $lines * self::NOTE_LINE;
	}

	/**
	 * Is the Fish Dossier printed beside the description?
	 *
	 * @param string   $desc_html   The description as the page prints it (rich() html).
	 * @param string[] $entry_texts Each entry's text as printed (escaped), in print order.
	 */
	public static function beside( $desc_html, array $entry_texts ) {
		$entry_texts = array_values( $entry_texts );
		$n           = count( $entry_texts );
		if ( $n < 2 ) {
			return false;
		}
		$prose = self::prose_height( $desc_html );
		if ( null === $prose ) {
			return false;
		}
		$heights = array_map( [ __CLASS__, 'entry_height' ], $entry_texts );
		// The two Dossier columns: entries whole and in order, split where
		// the taller column is shortest.
		$best = null;
		for ( $k = 1; $k < $n; $k++ ) {
			$left  = array_sum( array_slice( $heights, 0, $k ) ) + self::ENTRY_GAP * ( $k - 1 );
			$right = array_sum( array_slice( $heights, $k ) ) + self::ENTRY_GAP * ( $n - $k - 1 );
			if ( null === $best || max( $left, $right ) < max( $best ) ) {
				$best = [ $left, $right ];
			}
		}
		$cols = [ self::HEAD + $prose, self::HEAD + $best[0], self::HEAD + $best[1] ];
		return min( $cols ) / max( $cols ) >= self::BESIDE_MIN;
	}

	/**
	 * May the description go on from one column into the next mid-paragraph?
	 * Only when it is ONE paragraph of SPLIT_MIN characters or more: every
	 * other paragraph, list item and quote is kept whole (a short paragraph
	 * cut in two leaves a line alone at the top of a column).
	 */
	public static function split_prose( $desc_html ) {
		$html = trim( (string) $desc_html );
		if ( ! preg_match( '~^<p\b[^>]*>(.*)</p>$~is', $html, $m ) ) {
			return false;
		}
		// One paragraph: no other block opens inside or after the first.
		if ( preg_match( '~</p>|<(?:p|ul|ol|li|blockquote|div|h[1-6]|pre|table|figure|hr)\b~i', $m[1] ) ) {
			return false;
		}
		return self::length( self::plain( $m[1] ) ) >= self::SPLIT_MIN;
	}

	/**
	 * The order of a product's categories in the breadcrumb above its
	 * name. Every category is one link there (the "Category" row under the
	 * buy box is gone), so a fish filed under "Quarantined Fish" and
	 * "Wrasses" keeps a link to both.
	 *
	 *  - a parent comes before its child, the child right after it;
	 *  - otherwise the category holding the most products comes first
	 *    ("Quarantined Fish" before "Wrasses", "Medications" before
	 *    "Medicated Food"), whichever name sorts first;
	 *  - then by name, then by id, so the order never flips between visits.
	 *
	 * @param array[] $cats key => [ id, parent, count, name ].
	 * @return array Keys of $cats, in print order.
	 */
	public static function crumb_order( array $cats ) {
		$ids = [];
		foreach ( $cats as $key => $cat ) {
			$ids[ (int) ( $cat['id'] ?? 0 ) ] = $key;
		}
		$by_parent = [];
		foreach ( $cats as $key => $cat ) {
			$parent = (int) ( $cat['parent'] ?? 0 );
			// A parent that is not one of this product's categories (or a
			// category named as its own parent) counts as none.
			if ( ! isset( $ids[ $parent ] ) || $ids[ $parent ] === $key ) {
				$parent = 0;
			}
			$by_parent[ $parent ][] = $key;
		}
		$wide_first = function ( $a, $b ) use ( $cats ) {
			$by = ( (int) ( $cats[ $b ]['count'] ?? 0 ) ) <=> ( (int) ( $cats[ $a ]['count'] ?? 0 ) );
			if ( 0 === $by ) {
				$by = strcasecmp( (string) ( $cats[ $a ]['name'] ?? '' ), (string) ( $cats[ $b ]['name'] ?? '' ) );
			}
			return 0 !== $by ? $by : ( (int) ( $cats[ $a ]['id'] ?? 0 ) ) <=> ( (int) ( $cats[ $b ]['id'] ?? 0 ) );
		};
		$order = [];
		$walk  = function ( $parent ) use ( &$walk, &$order, &$by_parent, $cats, $wide_first ) {
			$keys = $by_parent[ $parent ] ?? [];
			unset( $by_parent[ $parent ] ); // each level once: a loop of parents cannot run on
			usort( $keys, $wide_first );
			foreach ( $keys as $key ) {
				$order[] = $key;
				$walk( (int) ( $cats[ $key ]['id'] ?? 0 ) );
			}
		};
		$walk( 0 );
		// Categories caught in a loop of parents (A under B under A): still printed.
		foreach ( array_keys( $cats ) as $key ) {
			if ( ! in_array( $key, $order, true ) ) {
				$order[] = $key;
			}
		}
		return $order;
	}
}
