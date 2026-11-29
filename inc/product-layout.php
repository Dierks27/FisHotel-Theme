<?php
/**
 * Product page layout decisions (v1.30.0; the fish band v1.30.2, v1.31.1) — which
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
 *   facts_beside() on a fish page, the Fun Facts card beside a description
 *                 that would leave a text column empty, and in which split
 *                 (beside_half(): the same for the Dossier, with no card)
 *   runs()        on a fish page, the one long entry far taller than the
 *                 others, which may go on into the next column (lone_runs():
 *                 the same for a lone entry; mark_runs(): the paragraphs
 *                 long enough to go on)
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

	/*
	 * ── Going on into the next column (v1.30.2) ──────────────────────────
	 * In the stacked layout a block is kept whole across the two columns
	 * unless it is long enough to leave three lines on each side. Chromium
	 * keeps the three lines at the start of a block but not always at its
	 * end: a block of four or five lines that may break ends up with one or
	 * two lines alone at the top of a column (measured on every width from
	 * 769 to 1440px). So only a block of RUN_LINES lines or more, counted at
	 * the WIDEST column, may go on: a paragraph (mark_runs()), or an entry
	 * (runs(), lone_runs()). A list may always go on between its items.
	 */

	/** Characters per line in one stacked column at its widest (1280px and up: about 570px of 15px or 14px text, measured 56 to 60; counted at 70 so a guess of six lines is never five). */
	const WIDE_CPL = 70;

	/** The same at 1024px and narrower (about 470px: measured 50 to 54; counted at 60). A paragraph this long goes on only there (.fh-story__run--tablet). */
	const TABLET_CPL = 60;

	/** Lines a block needs before it may go on into the next column: three on each side. */
	const RUN_LINES = 6;

	/**
	 * An entry at least this many times as tall as all the other entries
	 * together (or a lone entry this many times as tall as the description)
	 * may go on into the next column (.fh-dossier__item--runs). Kept whole,
	 * it would stand beside a tall empty column.
	 */
	const RUN_SHARE = 2;

	/*
	 * ── A short description with something beside it (v1.31.1) ──────────
	 * When the description's two text columns in the stacked layout would
	 * come out very uneven (a paragraph of up to about five lines kept
	 * whole, two or three short paragraphs: one column empty or nearly),
	 * from 960px wide:
	 *  - facts_beside(): the Fun Facts card sits beside the description, its
	 *    facts side by side in it. Four arrangements are tried (description
	 *    : card = 1:2 or 2:3 with three facts to a line, 2:3 or 1:1 with
	 *    two) and the one whose two columns come out closest in height is
	 *    taken;
	 *  - beside_half(): with no card, when beside() says no, the Fish Dossier
	 *    sits beside the description in the other half, its entries in one
	 *    column.
	 * Only when that leaves clearly less empty height than the stacked
	 * layout would (BESIDE_GAIN). The heights are a guess from the number of
	 * characters, made twice: with the band's sizes at 1280px and up, and
	 * at 960px (the narrowest). When the second guess comes out worse than
	 * the stacked layout, the layout starts at 1025px and the page keeps the
	 * stacked one up to 1024px (from-1025): there a paragraph of 360 to 419 characters already fills
	 * both text columns (mark_runs()'s --tablet), and long facts would make
	 * the card far taller than the text. Sizes copied from
	 * assets/css/main.css ("A fish page", 4.6 and 4.8): change one there,
	 * re-check the facts_beside() and beside_half() tests.
	 */

	/** The band's content width at 1280px and up (.fh-pdp-body__inner: 1184 to 1204). */
	const BAND = 1200;

	/** The band's content width at 960px: 960 less the page's 48px on each side. */
	const BAND_960 = 864;

	/** Between the two columns of a beside layout (.fh-pdp-body--beside and --facts-beside: column-gap). */
	const GRID_GAP = 56;

	/** Between the two text columns of the stacked layout (.fh-story__flow column-gap). */
	const TEXT_GAP = 64;

	/** Every column gap of the band up to 1024px (4.6, 4.8). */
	const GAP_960 = 36;

	/** Right of each fact up to 1024px (4.6). */
	const FACT_PAD_960 = 28;

	/** Left of the Dossier beside the description up to 1024px: padding 32 + the dividing line 1. */
	const DOSSIER_SIDE_960 = 33;

	/** Width of one character of 15px text (Montserrat), word wrapping included: the description. */
	const CHAR_15 = 7.9;

	/** The same for 14px text: a fact's text, an entry's text. */
	const CHAR_14 = 7.4;

	/** The same for a fact's lead (.fh-funfacts__lead, 15px Roboto Slab bold). */
	const CHAR_LEAD = 8.6;

	/** The card's sides: left border 3 + right border 1 + padding 26 on each side. */
	const CARD_SIDES = 56;

	/** The card above its facts: padding 22 + title 19px × 1.3 + 14 under it. */
	const CARD_TOP = 61;

	/** The card under its facts: padding 6 + the borders. */
	const CARD_FOOT = 8;

	/** Right of each fact (.fh-pdp-body--flow .fh-funfacts__item padding-right). */
	const FACT_PAD = 36;

	/** A line of facts besides its text: padding 13 + 14, the line over it 1, 3 under the lead. */
	const FACT_ROW = 31;

	/** One line of a fact's lead: 15px × 1.4. */
	const LEAD_LINE = 21;

	/** One line of a fact's text: 14px × 1.65. */
	const FACT_LINE = 23.1;

	/** Left of the Dossier beside the description: padding 48 + the dividing line 1. */
	const DOSSIER_SIDE = 49;

	/** The widest an entry's text runs (.fh-dossier__text max-width 39em at 14px). */
	const ENTRY_MAX = 546;

	/** A beside layout is taken only when it leaves at least this much less empty height (px) than the stacked one. */
	const BESIDE_GAIN = 24;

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
			// A line typed with Enter (wpautop's <br>) starts a new line.
			foreach ( preg_split( '~<br\s*/?>~i', $block[2] ) as $segment ) {
				$h += self::lines( self::length( self::plain( $segment ) ) ) * self::PROSE_LINE;
			}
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

	/** Lines of $segments (the lines typed in a block) in one stacked column, at $cpl characters a line; a typed line is at least one. */
	private static function wide_lines( array $segments, $cpl = self::WIDE_CPL ) {
		$lines = 0;
		foreach ( $segments as $segment ) {
			$lines += max( 1, self::length( self::plain( $segment ) ) / $cpl );
		}
		return $lines;
	}

	/** Is this entry (escaped text, lines typed with Enter kept) long enough to go on into the next column? */
	private static function entry_may_run( $text ) {
		return self::wide_lines( explode( "\n", (string) $text ) ) >= self::RUN_LINES;
	}

	/**
	 * The description as printed on a fish page, each paragraph long enough
	 * to go on into the next column marked: class="fh-story__run" at every
	 * width, class="fh-story__run--tablet" at 1024px and narrower only
	 * (where the columns are narrower, so the same text has more lines).
	 * Every other paragraph is kept whole. Run on wp_kses() output, where a
	 * <p> has no attribute left.
	 *
	 * @param string $html The description after wp_kses().
	 */
	public static function mark_runs( $html ) {
		return (string) preg_replace_callback(
			'~<p>(.*?)</p>~s',
			function ( $m ) {
				$lines = preg_split( '~<br\s*/?>~i', $m[1] );
				if ( self::wide_lines( $lines ) >= self::RUN_LINES ) {
					return '<p class="fh-story__run">' . $m[1] . '</p>';
				}
				if ( self::wide_lines( $lines, self::TABLET_CPL ) >= self::RUN_LINES ) {
					return '<p class="fh-story__run--tablet">' . $m[1] . '</p>';
				}
				return $m[0];
			},
			(string) $html
		);
	}

	/**
	 * Which entry of the Fish Dossier may go on from one column into the
	 * next: the one at least RUN_SHARE times as tall as all the others
	 * together, or the only one, and only when it is RUN_LINES lines or
	 * more. Every other entry is kept whole.
	 *
	 * @param string[] $entry_texts Each entry's text as printed (escaped), in print order.
	 * @return int Its index, or -1 for none.
	 */
	public static function runs( array $entry_texts ) {
		$entry_texts = array_values( $entry_texts );
		$heights     = array_map( [ __CLASS__, 'entry_height' ], $entry_texts );
		$n           = count( $heights );
		foreach ( $heights as $i => $h ) {
			$others = 1 === $n ? 0 : array_sum( $heights ) - $h + self::ENTRY_GAP * ( $n - 2 );
			if ( $h >= self::RUN_SHARE * $others && self::entry_may_run( $entry_texts[ $i ] ) ) {
				return $i;
			}
		}
		return -1;
	}

	/**
	 * May the lone entry (a description and exactly one entry) go on from
	 * one column into the next? Only when it is RUN_LINES lines or more,
	 * and then: after a Fun Facts card, where it stands alone across the
	 * band (in two columns of its own), always; under the description only
	 * when it is at least RUN_SHARE times as tall as the description.
	 *
	 * @param string $desc_html  The description as the page prints it (rich() html).
	 * @param string $entry_text The entry's text as printed (escaped).
	 * @param bool   $after_card A Fun Facts card is printed before it.
	 */
	public static function lone_runs( $desc_html, $entry_text, $after_card ) {
		if ( ! self::entry_may_run( $entry_text ) ) {
			return false;
		}
		if ( $after_card ) {
			return true;
		}
		$prose = self::prose_height( $desc_html );
		return null !== $prose && self::entry_height( $entry_text ) >= self::RUN_SHARE * $prose;
	}

	/** Lines a plain text of $n characters takes in a column $px wide, at $char px a character. */
	private static function lines_in( $n, $px, $char ) {
		return max( 1, (int) ceil( $n * $char / max( 1, $px ) ) );
	}

	/**
	 * The description's blocks (each <p> and <li>) as [ tag, height in px ]
	 * in a column $px wide, or null when it holds something whose height
	 * cannot be guessed from its characters (as prose_height()).
	 */
	private static function prose_blocks( $html, $px ) {
		$html = (string) $html;
		if ( preg_match( '~<(?:img|table|iframe|video|audio|embed|object|figure|blockquote|h[1-6]|pre|hr)\b~i', $html ) ) {
			return null;
		}
		if ( ! preg_match_all( '~<(p|li)\b[^>]*>(.*?)</\1>~is', $html, $m, PREG_SET_ORDER ) ) {
			return null;
		}
		$blocks = [];
		foreach ( $m as $block ) {
			$h = 0;
			// A line typed with Enter (wpautop's <br>) starts a new line.
			foreach ( preg_split( '~<br\s*/?>~i', $block[2] ) as $segment ) {
				$h += self::lines_in( self::length( self::plain( $segment ) ), $px, self::CHAR_15 ) * self::PROSE_LINE;
			}
			$blocks[] = [ strtolower( $block[1] ), $h ];
		}
		return $blocks;
	}

	/** The description's height (px) in one column $px wide, or null (see prose_blocks()). */
	private static function prose_px( $html, $px ) {
		$blocks = self::prose_blocks( $html, $px );
		if ( null === $blocks ) {
			return null;
		}
		$h = 0;
		foreach ( $blocks as $i => $block ) {
			$h += $block[1];
			if ( $i > 0 ) {
				$h += ( 'li' === $block[0] && 'li' === $blocks[ $i - 1 ][0] ) ? self::LI_GAP : self::BLOCK_GAP;
			}
		}
		return $h;
	}

	/**
	 * The band's sizes for a guess at $at px wide: 1280 (and up) or 960.
	 *
	 * @return array{band: float, grid: float, text: float, fact_pad: float, dossier_side: float}
	 */
	private static function sizes( $at ) {
		if ( 960 === $at ) {
			return [ 'band' => self::BAND_960, 'grid' => self::GAP_960, 'text' => self::GAP_960, 'fact_pad' => self::FACT_PAD_960, 'dossier_side' => self::DOSSIER_SIDE_960 ];
		}
		return [ 'band' => self::BAND, 'grid' => self::GRID_GAP, 'text' => self::TEXT_GAP, 'fact_pad' => self::FACT_PAD, 'dossier_side' => self::DOSSIER_SIDE ];
	}

	/**
	 * How tall an empty area the description leaves beside itself in the
	 * stacked layout at $at px wide (px, about): the difference between its
	 * two text columns, plus the heading's height when one column is empty
	 * (the heading sits alone over the other half of the band then).
	 *
	 * 0 when the description already fills both columns: a paragraph long
	 * enough to go on into the next column (mark_runs(); at 960, up to
	 * 1024px, its --tablet ones too), or a list (it may go on between its
	 * items). null when it cannot be guessed.
	 */
	private static function stacked_hole( $html, $at ) {
		$html = (string) $html;
		$runs = self::mark_runs( $html );
		if ( preg_match( '~<(?:ul|ol)\b~i', $html ) || false !== strpos( $runs, 'class="fh-story__run"' )
			|| ( 960 === $at && false !== strpos( $runs, 'class="fh-story__run--tablet"' ) ) ) {
			return 0;
		}
		$s      = self::sizes( $at );
		$blocks = self::prose_blocks( $html, ( $s['band'] - $s['text'] ) / 2 );
		if ( null === $blocks ) {
			return null;
		}
		$heights = array_column( $blocks, 1 );
		$n       = count( $heights );
		if ( 1 === $n ) {
			return self::HEAD + $heights[0];
		}
		// Blocks whole and in order, split where the taller column is shortest.
		$best = null;
		for ( $k = 1; $k < $n; $k++ ) {
			$left  = array_sum( array_slice( $heights, 0, $k ) ) + self::BLOCK_GAP * ( $k - 1 );
			$right = array_sum( array_slice( $heights, $k ) ) + self::BLOCK_GAP * ( $n - $k - 1 );
			if ( null === $best || max( $left, $right ) < max( $best ) ) {
				$best = [ $left, $right ];
			}
		}
		return max( $best ) - min( $best );
	}

	/**
	 * The Fun Facts card's height (px) in a column $px wide, its facts
	 * $per_row to a line (exactly four go two and two; a short last line
	 * stretches across the card), $pad px right of each fact.
	 *
	 * @param array[] $facts Each [ 'lead' => string, 'html' => string ] (rich()'s fun_facts).
	 */
	private static function card_px( array $facts, $px, $per_row, $pad ) {
		$facts = array_values( $facts );
		if ( 4 === count( $facts ) ) {
			$per_row = 2;
		}
		$inner = $px - self::CARD_SIDES;
		$h     = self::CARD_TOP + self::CARD_FOOT;
		foreach ( array_chunk( $facts, $per_row ) as $row ) {
			$w    = $inner / count( $row ) - $pad;
			$tall = 0;
			foreach ( $row as $fact ) {
				$lead = self::length( self::plain( $fact['lead'] ?? '' ) );
				$text = self::length( self::plain( $fact['html'] ?? '' ) );
				$item = ( $lead > 0 ? self::lines_in( $lead, $w, self::CHAR_LEAD ) * self::LEAD_LINE : 0 )
					+ ( $text > 0 ? self::lines_in( $text, $w, self::CHAR_14 ) * self::FACT_LINE : 0 );
				$tall = max( $tall, $item );
			}
			$h += self::FACT_ROW + $tall;
		}
		return $h;
	}

	/**
	 * The four arrangements of the card beside the description: the split
	 * (description : card, the card on the wider side) and the facts to a
	 * line. Listed in the order a tie is settled.
	 */
	const FACT_SPLITS = [ [ '1-2', 1, 2, 3 ], [ '2-3', 2, 3, 2 ], [ '2-3', 2, 3, 3 ], [ '1-1', 1, 1, 2 ] ];

	/** How far apart (px) the description and the card beside it come out at $at px wide, in arrangement $a (FACT_SPLITS). */
	private static function facts_gap( $desc_html, array $facts, array $a, $at ) {
		$s      = self::sizes( $at );
		$desc_w = ( $s['band'] - $s['grid'] ) * $a[1] / ( $a[1] + $a[2] );
		$card_w = $s['band'] - $s['grid'] - $desc_w;
		return abs( self::HEAD + self::prose_px( $desc_html, $desc_w ) - self::card_px( $facts, $card_w, $a[3], $s['fact_pad'] ) );
	}

	/**
	 * Does the Fun Facts card sit beside the description, and how? The
	 * arrangement (FACT_SPLITS) whose two columns come out closest in height
	 * at 1280px is taken when that leaves at least BESIDE_GAIN px less empty
	 * height than the stacked layout; from 960px when at 960px it leaves no
	 * more than the stacked layout there, else from 1025px.
	 *
	 * @param string  $desc_html The description as the page prints it (rich() html).
	 * @param array[] $facts     The Fun Facts as rich() gives them ([ 'lead', 'html' ]).
	 * @return string[] The band's extra classes, without "fh-pdp-body--": 'facts-beside',
	 *                  the split ('facts-1-2', 'facts-2-3' or 'facts-1-1'), 'facts-two' for
	 *                  two facts to a line, 'from-1025' when it starts at 1025px; [] stacked.
	 */
	public static function facts_beside( $desc_html, array $facts ) {
		if ( ! $facts ) {
			return [];
		}
		$stacked = self::stacked_hole( $desc_html, 1280 );
		if ( null === $stacked ) {
			return [];
		}
		$best = null;
		$gap  = null;
		foreach ( self::FACT_SPLITS as $a ) {
			$diff = self::facts_gap( $desc_html, $facts, $a, 1280 );
			if ( null === $gap || $diff < $gap ) {
				$best = $a;
				$gap  = $diff;
			}
		}
		if ( $gap + self::BESIDE_GAIN > $stacked ) {
			return [];
		}
		$classes = [ 'facts-beside', 'facts-' . $best[0] ];
		if ( 2 === $best[3] ) {
			$classes[] = 'facts-two';
		}
		$narrow = self::stacked_hole( $desc_html, 960 );
		if ( self::facts_gap( $desc_html, $facts, $best, 960 ) > (float) $narrow ) {
			$classes[] = 'from-1025';
		}
		return $classes;
	}

	/** How far apart (px) the description and the Dossier beside it in the other half come out at $at px wide. */
	private static function half_gap( $desc_html, array $entry_texts, $at ) {
		$s     = self::sizes( $at );
		$half  = ( $s['band'] - $s['grid'] ) / 2;
		$text  = min( $half - $s['dossier_side'], self::ENTRY_MAX );
		$notes = self::HEAD + self::ENTRY_GAP * ( count( $entry_texts ) - 1 );
		foreach ( $entry_texts as $entry ) {
			$notes += self::LABEL;
			foreach ( explode( "\n", (string) $entry ) as $segment ) {
				$notes += self::lines_in( self::length( self::plain( $segment ) ), $text, self::CHAR_14 ) * self::NOTE_LINE;
			}
		}
		return abs( self::HEAD + self::prose_px( $desc_html, $half ) - $notes );
	}

	/**
	 * With no Fun Facts card, and when beside() says no: does the Fish
	 * Dossier sit beside the description in the other half of the band, its
	 * entries in one column? When the two come out closer in height at
	 * 1280px than the stacked layout leaves empty beside the description,
	 * by at least BESIDE_GAIN px; from 960px when at 960px it leaves no more
	 * empty height than the stacked layout there, else from 1025px.
	 *
	 * @param string   $desc_html   The description as the page prints it (rich() html).
	 * @param string[] $entry_texts Each entry's text as printed (escaped), in print order.
	 * @return string[] The band's extra classes, without "fh-pdp-body--": 'beside',
	 *                  'beside-half', and 'from-1025' when it starts at 1025px; [] stacked.
	 */
	public static function beside_half( $desc_html, array $entry_texts ) {
		$entry_texts = array_values( $entry_texts );
		if ( count( $entry_texts ) < 2 ) {
			return [];
		}
		$stacked = self::stacked_hole( $desc_html, 1280 );
		if ( null === $stacked || self::half_gap( $desc_html, $entry_texts, 1280 ) + self::BESIDE_GAIN > $stacked ) {
			return [];
		}
		$classes = [ 'beside', 'beside-half' ];
		if ( self::half_gap( $desc_html, $entry_texts, 960 ) > (float) self::stacked_hole( $desc_html, 960 ) ) {
			$classes[] = 'from-1025';
		}
		return $classes;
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
