<?php
/**
 * Care notes by fish category (v1.31.0).
 *
 * The two care notes of the Fish Dossier — Foods & Feeding and Habitat &
 * Behavior — can be typed once per fish category instead of once per
 * fish. For each note, a fish page shows the first of:
 *
 *   1. the fish's own text (product screen → "Fish facts" box);
 *   2. the text of one of its categories (FisHotel Theme → Product Page →
 *      "Care notes by fish category");
 *   3. the site-wide default (same screen → "Care Guide Defaults");
 *   4. nothing — the entry is not printed.
 *
 * Which category, when a fish is in several:
 *
 *   - For each category the fish is ticked in: start there and climb
 *     towards Quarantined Fish; stop at the first category that has text
 *     for this note. So a fish ticked only in "Bristletooth Tangs" still
 *     gets the "Tangs" text when Bristletooth Tangs has none.
 *   - A sub-category beats its parent.
 *   - Between two unrelated categories the OLDER one wins (the lower
 *     category id). That never changes when fish are added or moved, so
 *     one fish's care text cannot change because of a different fish. The
 *     fish's edit screen says which category is used.
 *   - Quarantined Fish itself never has text: "every fish" is what the
 *     site-wide defaults are for.
 *
 * Not said twice: when the fish's own box is empty and its description
 * still has a typed "Foods & Feeding: …" line, the category text is not
 * added for that note — the typed line is the fish's own word.
 *
 * Fish only. A product that is not in Quarantined Fish never gets
 * category or default text; a medication page prints no care note at all
 * (FisHotel_Product_Layout::care_notes(), unchanged).
 *
 * Stored: one option, `fh_care_by_cat`:
 *   [ <category id> => [ 'foods' => '…', 'habitat' => '…' ] ]
 * keyed by category id, so renaming a category keeps its text. Plain
 * text. Nothing else is stored, and nothing that was typed before is
 * moved or changed: until a category box is filled the option does not
 * exist and every page is what it was.
 *
 * Emptying a box and saving removes that text (the settings screen's
 * other text fields refuse to save "empty" over "filled"; this table has
 * its own cleaner). A row with both boxes empty is dropped, and so is a
 * row whose category no longer exists. A row that was not on the form at
 * all is left as it is.
 *
 * Everything above the "WordPress edge" line is pure PHP, covered by
 * tests/care-notes-test.php.
 *
 * For other FisHotel plugins:
 *   FisHotel_Care_Notes::for_product( $product_id )
 *     → [ 'foods' => [ 'source' => 'own'|'category'|'site'|'none', 'text' => '…', … ], 'habitat' => … ]
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

class FisHotel_Care_Notes {

	const OPTION         = 'fh_care_by_cat';
	const FISH_ROOT_SLUG = 'quarantined-fish';

	/** The two notes: what each is called and where its other rungs live. */
	const NOTES = [
		'foods'   => [ 'label' => 'Foods & Feeding',    'meta' => '_fh_foods_feeding', 'default' => 'fh_default_foods',   'fact' => 'foods_feeding' ],
		'habitat' => [ 'label' => 'Habitat & Behavior', 'meta' => '_fh_habitat',       'default' => 'fh_default_habitat', 'fact' => 'habitat' ],
	];

	/**
	 * Categories that are not fish categories — the Medications tree and
	 * the food categories (the slugs inc/template-functions.php tests).
	 * They and their sub-categories never get a row and never give text.
	 */
	const NOT_FISH_SLUGS = [
		'medications', 'flakes', 'pellets', 'powders', 'liquid', 'antibacterial', 'antiparasitic', 'dewormer',
		'powders-chemicals', 'water-chemistry',
		'freeze-dried-foods', 'fish-food', 'foods', 'medicated-food', 'medicated-foods',
	];

	/** The product editor quotes this much of a category's text. */
	const QUOTE_CHARS = 150;

	// ── Pure rules ─────────────────────────────────────────────────────

	/** Spaces only is empty. */
	public static function filled( $text ) {
		return is_scalar( $text ) && '' !== trim( (string) $text );
	}

	/**
	 * Whether a fish's own box counts as its own text: what the product
	 * page prints. Spaces only, or only "0", is printed by no page
	 * (single-product.php has always tested `! $text`), so the category
	 * text stands in for it, and the edit screen's hint says so.
	 */
	public static function own_counts( $text ) {
		return self::filled( $text ) && (bool) $text;
	}

	/**
	 * A category's name as the owner reads it in a hint: its own name, or,
	 * when another category has the same name, "Angelfish › Dwarf" (its
	 * parents up to Quarantined Fish, as the settings screen shows them).
	 */
	public static function label( $id, array $tree, $fish_root_id ) {
		$id   = (int) $id;
		$name = isset( $tree[ $id ] ) ? (string) $tree[ $id ]['name'] : '';
		$same = 0;
		foreach ( $tree as $term ) {
			if ( 0 === strcasecmp( trim( (string) $term['name'] ), trim( $name ) ) ) {
				$same++;
			}
		}
		if ( $same < 2 ) {
			return $name;
		}
		$path = [];
		foreach ( self::ancestors( $id, $tree ) as $parent ) {
			if ( $parent === (int) $fish_root_id || ! isset( $tree[ $parent ] ) ) {
				break;
			}
			array_unshift( $path, (string) $tree[ $parent ]['name'] );
		}
		return $path ? implode( ' › ', $path ) . ' › ' . $name : $name;
	}

	/**
	 * The parents of a category, nearest first.
	 *
	 * @param int   $id
	 * @param array $tree Category id => [ 'name', 'parent', 'slug' ].
	 * @return int[]
	 */
	public static function ancestors( $id, array $tree ) {
		$id   = (int) $id;
		$out  = [];
		$seen = [ $id => true ];
		$next = isset( $tree[ $id ] ) ? (int) $tree[ $id ]['parent'] : 0;
		while ( $next > 0 && ! isset( $seen[ $next ] ) && count( $out ) < 20 ) {
			$out[]         = $next;
			$seen[ $next ] = true;
			$next          = isset( $tree[ $next ] ) ? (int) $tree[ $next ]['parent'] : 0;
		}
		return $out;
	}

	/**
	 * The stored table in its one shape: [ id => [ 'foods' => string,
	 * 'habitat' => string ] ], ids above zero, rows with both boxes empty
	 * left out, in id order.
	 *
	 * @param mixed $raw
	 * @param bool  $clean True to clean each text as the save does.
	 * @return array
	 */
	public static function shape( $raw, $clean = false ) {
		$out = [];
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		foreach ( $raw as $id => $row ) {
			$id = (int) $id;
			if ( $id <= 0 || ! is_array( $row ) ) {
				continue;
			}
			$texts = [];
			$any   = false;
			foreach ( array_keys( self::NOTES ) as $note ) {
				$text = ( isset( $row[ $note ] ) && is_scalar( $row[ $note ] ) ) ? (string) $row[ $note ] : '';
				if ( $clean ) {
					$text = self::clean_text( $text );
				}
				$texts[ $note ] = self::filled( $text ) ? $text : '';
				$any            = $any || '' !== $texts[ $note ];
			}
			if ( $any ) {
				$out[ $id ] = $texts;
			}
		}
		ksort( $out );
		return $out;
	}

	/** Plain text, cleaned like the fish's own care boxes. */
	public static function clean_text( $text ) {
		$text = is_scalar( $text ) ? (string) $text : '';
		return function_exists( 'sanitize_textarea_field' ) ? sanitize_textarea_field( $text ) : trim( strip_tags( $text ) );
	}

	/**
	 * What a save stores.
	 *
	 *  - A box that was on the form is stored as posted: an EMPTY box
	 *    removes that text.
	 *  - A row with both boxes empty is dropped.
	 *  - A row whose category no longer exists is dropped.
	 *  - A row (or one box of a row) that was not on the form is kept as
	 *    it is stored: a form that lists no categories, or a request that
	 *    was cut short, cannot wipe the table.
	 *
	 * @param mixed $posted   The posted table (null when nothing was posted).
	 * @param mixed $stored   The table as stored now.
	 * @param int[] $existing Ids of the categories that exist.
	 * @return array
	 */
	public static function clean_table( $posted, $stored, array $existing ) {
		$stored = self::shape( $stored );
		// No category known at all: the category list could not be read
		// (WooCommerce off, a database error). Nothing can be checked, so
		// nothing is changed: the table is kept exactly as stored.
		if ( ! $existing ) {
			return $stored;
		}
		$alive  = array_fill_keys( array_map( 'intval', $existing ), true );
		$out    = [];
		$seen   = [];
		if ( is_array( $posted ) ) {
			foreach ( $posted as $id => $row ) {
				$id = (int) $id;
				if ( $id <= 0 || ! is_array( $row ) ) {
					continue;
				}
				$seen[ $id ] = true;
				if ( ! isset( $alive[ $id ] ) ) {
					continue;
				}
				$texts = [];
				foreach ( array_keys( self::NOTES ) as $note ) {
					if ( array_key_exists( $note, $row ) ) {
						$text           = self::clean_text( $row[ $note ] );
						$texts[ $note ] = self::filled( $text ) ? $text : '';
					} else {
						$texts[ $note ] = isset( $stored[ $id ][ $note ] ) ? $stored[ $id ][ $note ] : '';
					}
				}
				if ( '' !== implode( '', $texts ) ) {
					$out[ $id ] = $texts;
				}
			}
		}
		foreach ( $stored as $id => $row ) {
			if ( ! isset( $seen[ $id ] ) && isset( $alive[ $id ] ) ) {
				$out[ $id ] = $row;
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Categories that never hold or give care text: Quarantined Fish
	 * itself, Uncategorized, and the Medications and food categories with
	 * everything under them.
	 *
	 * @param array $tree
	 * @param int   $fish_root_id   Quarantined Fish (0 = none).
	 * @param int   $default_cat_id Uncategorized (0 = none).
	 * @return int[]
	 */
	public static function excluded_ids( array $tree, $fish_root_id, $default_cat_id ) {
		$out = [];
		foreach ( $tree as $id => $term ) {
			foreach ( array_merge( [ (int) $id ], self::ancestors( $id, $tree ) ) as $cid ) {
				if ( isset( $tree[ $cid ]['slug'] ) && in_array( (string) $tree[ $cid ]['slug'], self::NOT_FISH_SLUGS, true ) ) {
					$out[] = (int) $id;
					break;
				}
			}
		}
		foreach ( [ (int) $fish_root_id, (int) $default_cat_id ] as $id ) {
			if ( $id > 0 ) {
				$out[] = $id;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The categories whose text a fish in $cat_ids could show for one
	 * note, the one that is used first.
	 *
	 * @param string $note         'foods' | 'habitat'.
	 * @param int[]  $cat_ids      The categories the fish is ticked in.
	 * @param array  $tree
	 * @param array  $rows         The stored table (shape()).
	 * @param int    $fish_root_id
	 * @return int[]
	 */
	public static function hits( $note, array $cat_ids, array $tree, array $rows, $fish_root_id ) {
		$root = (int) $fish_root_id;
		$has  = function ( $id ) use ( $note, $tree, $rows ) {
			return isset( $tree[ $id ] ) && isset( $rows[ $id ][ $note ] ) && self::filled( $rows[ $id ][ $note ] );
		};
		$hits = [];
		foreach ( $cat_ids as $cat_id ) {
			$cat_id = (int) $cat_id;
			if ( $cat_id <= 0 || $cat_id === $root ) {
				continue;
			}
			foreach ( array_merge( [ $cat_id ], self::ancestors( $cat_id, $tree ) ) as $id ) {
				if ( $id === $root ) {
					break;
				}
				if ( $has( $id ) ) {
					$hits[ $id ] = true;
					break;
				}
			}
		}
		$ids = array_keys( $hits );
		// A sub-category beats its parent.
		$ids = array_filter( $ids, function ( $id ) use ( $ids, $tree ) {
			foreach ( $ids as $other ) {
				if ( $other !== $id && in_array( $id, self::ancestors( $other, $tree ), true ) ) {
					return false;
				}
			}
			return true;
		} );
		// Between unrelated categories the older one wins.
		sort( $ids, SORT_NUMERIC );
		return array_values( $ids );
	}

	/**
	 * The ladder for one note of one fish.
	 *
	 * @param string $note         'foods' | 'habitat'.
	 * @param mixed  $own          The fish's own text.
	 * @param int[]  $cat_ids      The categories the fish is ticked in.
	 * @param array  $tree         Category id => [ 'name', 'parent', 'slug' ].
	 * @param array  $rows         The stored table (shape()).
	 * @param mixed  $site_default The site-wide default text.
	 * @param int    $fish_root_id Quarantined Fish.
	 * @param bool   $typed        True when the fish's description has a typed
	 *                             line for this note: no category text then.
	 * @return array{ source: string, text: string, id: int, name: string, also: string[], held: string }
	 *   source  'own' | 'category' | 'site' | 'none'
	 *   id/name the category used (source 'category')
	 *   also    other unrelated categories of the fish that have text too
	 *   held    the category whose text was NOT added because of $typed
	 */
	public static function pick( $note, $own, array $cat_ids, array $tree, array $rows, $site_default, $fish_root_id, $typed = false ) {
		$out = [ 'source' => 'none', 'text' => '', 'id' => 0, 'name' => '', 'also' => [], 'held' => '' ];
		if ( self::own_counts( $own ) ) {
			$out['source'] = 'own';
			$out['text']   = (string) $own;
			return $out;
		}
		$hits = self::hits( $note, $cat_ids, $tree, $rows, $fish_root_id );
		if ( $hits && ! $typed ) {
			$id            = $hits[0];
			$out['source'] = 'category';
			$out['text']   = (string) $rows[ $id ][ $note ];
			$out['id']     = $id;
			$out['name']   = self::label( $id, $tree, $fish_root_id );
			foreach ( array_slice( $hits, 1 ) as $other ) {
				$out['also'][] = self::label( $other, $tree, $fish_root_id );
			}
			return $out;
		}
		if ( $hits ) {
			$out['held'] = self::label( $hits[0], $tree, $fish_root_id );
		}
		if ( self::filled( $site_default ) ) {
			$out['source'] = 'site';
			$out['text']   = (string) $site_default;
		}
		return $out;
	}

	/**
	 * The categories listed on the settings screen, in order: A to Z, a
	 * sub-category under its parent.
	 *
	 * Listed: every category under Quarantined Fish at any depth; any
	 * other category at least one fish is ticked in, or that holds text,
	 * with its parents. Never: the $excluded ones.
	 *
	 * @param array $tree
	 * @param array $fish_cats    Category id => ids of the fish ticked in it.
	 * @param array $rows         The stored table (shape()).
	 * @param int   $fish_root_id
	 * @param int[] $excluded     excluded_ids().
	 * @return array[] [ 'id', 'name', 'path' (parents' names, outermost first), 'fish' (count) ]
	 */
	public static function listed( array $tree, array $fish_cats, array $rows, $fish_root_id, array $excluded ) {
		$root = (int) $fish_root_id;
		$skip = array_fill_keys( array_map( 'intval', $excluded ), true );
		$want = [];
		if ( $root > 0 ) {
			foreach ( $tree as $id => $term ) {
				if ( in_array( $root, self::ancestors( $id, $tree ), true ) ) {
					$want[ (int) $id ] = true;
				}
			}
		}
		foreach ( array_merge( array_keys( $fish_cats ), array_keys( $rows ) ) as $id ) {
			$id = (int) $id;
			if ( ! isset( $tree[ $id ] ) || isset( $skip[ $id ] ) ) {
				continue;
			}
			$want[ $id ] = true;
			foreach ( self::ancestors( $id, $tree ) as $parent ) {
				if ( $parent === $root ) {
					break;
				}
				$want[ $parent ] = true;
			}
		}

		// Fish per category: its own and those of every category under it.
		$fish_in = [];
		foreach ( $fish_cats as $cat_id => $fish_ids ) {
			foreach ( array_merge( [ (int) $cat_id ], self::ancestors( $cat_id, $tree ) ) as $id ) {
				foreach ( (array) $fish_ids as $fish_id ) {
					$fish_in[ $id ][ (int) $fish_id ] = true;
				}
			}
		}

		$list = [];
		foreach ( array_keys( $want ) as $id ) {
			if ( isset( $skip[ $id ] ) || ! isset( $tree[ $id ] ) ) {
				continue;
			}
			$path = [];
			foreach ( self::ancestors( $id, $tree ) as $parent ) {
				if ( $parent === $root || ! isset( $tree[ $parent ] ) ) {
					break;
				}
				array_unshift( $path, (string) $tree[ $parent ]['name'] );
			}
			$name   = (string) $tree[ $id ]['name'];
			$list[] = [
				'id'   => $id,
				'name' => $name,
				'path' => $path,
				'fish' => isset( $fish_in[ $id ] ) ? count( $fish_in[ $id ] ) : 0,
				// "\x01" between names, "\x00" before the id: a parent's key
				// ends where its sub-categories' keys go on, so it always
				// sorts first ("Tangs" before "Tangs › 2 Inch And Under").
				'sort' => strtolower( implode( "\x01", array_merge( $path, [ $name ] ) ) ) . "\x00" . $id,
			];
		}
		usort( $list, function ( $a, $b ) {
			return strcmp( $a['sort'], $b['sort'] );
		} );
		foreach ( $list as $i => $item ) {
			unset( $list[ $i ]['sort'] );
		}
		return $list;
	}

	/**
	 * The name of the nearest parent category that has text for a note
	 * ('' = none): what the fish of a sub-category show while its own box
	 * is empty.
	 */
	public static function parent_with_text( $note, $id, array $tree, array $rows, $fish_root_id ) {
		foreach ( self::ancestors( $id, $tree ) as $parent ) {
			if ( $parent === (int) $fish_root_id ) {
				break;
			}
			if ( isset( $tree[ $parent ] ) && isset( $rows[ $parent ][ $note ] ) && self::filled( $rows[ $parent ][ $note ] ) ) {
				return self::label( $parent, $tree, $fish_root_id );
			}
		}
		return '';
	}

	/** Height of a box: two lines when empty, else as tall as its text (3 to 8). */
	public static function box_rows( $text ) {
		if ( ! self::filled( $text ) ) {
			return 2;
		}
		$lines = 0;
		foreach ( explode( "\n", str_replace( "\r", '', (string) $text ) ) as $line ) {
			$lines += max( 1, (int) ceil( strlen( $line ) / 52 ) );
		}
		return min( 8, max( 3, $lines + 1 ) );
	}

	/** The start of a text, cut at a word, for the quote on the product editor. */
	public static function clip( $text, $max = self::QUOTE_CHARS ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
		$max  = max( 1, (int) $max );
		if ( preg_match( '/^.{0,' . $max . '}$/su', $text ) ) {
			return $text;
		}
		if ( ! preg_match( '/^(.{1,' . $max . '})(?=\s)/su', $text, $m ) ) {
			preg_match( '/^.{1,' . $max . '}/su', $text, $m );
			$m[1] = $m[0];
		}
		return rtrim( $m[1], ' .,;:' ) . ' …';
	}

	/**
	 * What the product editor says under one care box.
	 *
	 * @param mixed $own   The fish's own text for the note.
	 * @param array $empty pick() for the same fish with an EMPTY box and
	 *                     $typed false: what the categories would give.
	 * @param bool  $typed The description has a typed line for the note.
	 * @return array{ kind: string, name: string, id: int, quote: string, also: string[] }
	 *   kind 'default'  today's line (no category text for this fish)
	 *        'category' box empty: the fish shows the category's text
	 *        'own'      box filled: the fish shows its own; a category has text
	 *        'typed'    box empty: the category's text is held back by the
	 *                   line typed in the description
	 */
	public static function hint( $own, array $empty, $typed ) {
		$out = [ 'kind' => 'default', 'name' => '', 'id' => 0, 'quote' => '', 'also' => [] ];
		if ( ! isset( $empty['source'] ) || 'category' !== $empty['source'] ) {
			return $out;
		}
		$out['name'] = (string) $empty['name'];
		$out['id']   = (int) $empty['id'];
		if ( $typed ) {
			$out['kind'] = self::own_counts( $own ) ? 'default' : 'typed';
			return $out;
		}
		if ( self::own_counts( $own ) ) {
			$out['kind'] = 'own';
			return $out;
		}
		$out['kind']  = 'category';
		$out['quote'] = self::clip( $empty['text'] );
		$out['also']  = array_values( (array) $empty['also'] );
		return $out;
	}

	// ── WordPress edge ─────────────────────────────────────────────────

	/** Per-request memory; flush() empties it (tests). */
	private static $memo = [];

	public static function flush() {
		self::$memo = [];
	}

	public static function init() {
		// Saving the table changes many fish pages at once: clear the page
		// cache, once, and only when what is stored really changed (both
		// hooks fire only then).
		add_action( 'update_option_' . self::OPTION, [ __CLASS__, 'clear_page_cache' ] );
		add_action( 'add_option_' . self::OPTION, [ __CLASS__, 'clear_page_cache' ] );
	}

	/** Breeze (Cloudways): files + Varnish. Silent when Breeze is absent. */
	public static function clear_page_cache() {
		self::flush();
		if ( has_action( 'breeze_clear_all_cache' ) ) {
			do_action( 'breeze_clear_all_cache' );
		}
	}

	/** The stored table. */
	public static function rows() {
		if ( ! isset( self::$memo['rows'] ) ) {
			self::$memo['rows'] = self::shape( get_option( self::OPTION, [] ) );
		}
		return self::$memo['rows'];
	}

	/**
	 * Every product category: id => [ 'name', 'parent', 'slug' ]. Empty
	 * when the list cannot be read; a failed read is not remembered.
	 */
	public static function tree() {
		if ( ! isset( self::$memo['tree'] ) ) {
			$tree = self::read_tree();
			if ( null === $tree ) {
				return [];
			}
			self::$memo['tree'] = $tree;
		}
		return self::$memo['tree'];
	}

	/** The category list from WordPress; null when it could not be read. */
	private static function read_tree() {
		$terms = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false ] );
		if ( ! is_array( $terms ) ) {
			return null;
		}
		$tree = [];
		foreach ( $terms as $term ) {
			$tree[ (int) $term->term_id ] = [
				'name'   => (string) $term->name,
				'parent' => (int) $term->parent,
				'slug'   => (string) $term->slug,
			];
		}
		return $tree;
	}

	/** The id of Quarantined Fish (0 = the category does not exist). */
	public static function fish_root_id() {
		foreach ( self::tree() as $id => $term ) {
			if ( self::FISH_ROOT_SLUG === $term['slug'] ) {
				return (int) $id;
			}
		}
		return 0;
	}

	/** excluded_ids() for this site. */
	public static function excluded() {
		if ( ! isset( self::$memo['excluded'] ) ) {
			self::$memo['excluded'] = self::excluded_ids( self::tree(), self::fish_root_id(), (int) get_option( 'default_product_cat', 0 ) );
		}
		return self::$memo['excluded'];
	}

	/** The stored rows that can give text: their category exists and is a fish category. */
	public static function usable_rows() {
		$rows = self::rows();
		if ( ! $rows ) {
			return $rows;
		}
		$tree = self::tree();
		$skip = array_fill_keys( self::excluded(), true );
		foreach ( array_keys( $rows ) as $id ) {
			if ( ! isset( $tree[ $id ] ) || isset( $skip[ $id ] ) ) {
				unset( $rows[ $id ] );
			}
		}
		return $rows;
	}

	/** The product_cat ids a product is ticked in (the cache the page has already filled). */
	private static function product_cat_ids( $product_id ) {
		$terms = get_the_terms( (int) $product_id, 'product_cat' );
		if ( ! is_array( $terms ) ) {
			return [];
		}
		$ids = [];
		foreach ( $terms as $term ) {
			$ids[] = (int) $term->term_id;
		}
		return $ids;
	}

	/** True when the product's description has a typed line for the note. */
	private static function typed_in_description( $product_id, $note ) {
		if ( ! class_exists( 'FisHotel_Product_Facts' ) ) {
			return false;
		}
		$found = FisHotel_Product_Facts::extract( FisHotel_Product_Facts::product_text( $product_id ) );
		$fact  = self::NOTES[ $note ]['fact'];
		return isset( $found[ $fact ] ) && self::filled( $found[ $fact ] );
	}

	private static function is_fish( $product_id ) {
		return $product_id > 0 && function_exists( 'fishotel_is_quarantined_fish' ) && fishotel_is_quarantined_fish( $product_id );
	}

	/**
	 * Both care notes of one product, each with where its text comes from.
	 * A product that is not a fish gets its own text or nothing. While no
	 * category has text this is exactly the v1.30.0 ladder and no category
	 * is looked up.
	 *
	 * @param int $product_id
	 * @return array{ foods: array, habitat: array } pick() per note.
	 */
	public static function for_product( $product_id ) {
		$product_id = (int) $product_id;
		if ( isset( self::$memo['product'][ $product_id ] ) ) {
			return self::$memo['product'][ $product_id ];
		}
		$is_fish = self::is_fish( $product_id );
		$rows    = $is_fish ? self::usable_rows() : [];
		$out     = [];
		foreach ( self::NOTES as $note => $def ) {
			$own = $product_id > 0 ? get_post_meta( $product_id, $def['meta'], true ) : '';
			if ( ! $is_fish ) {
				$out[ $note ] = self::pick( $note, $own, [], [], [], '', 0 );
				continue;
			}
			// The default is looked up only when the fish's own text does not
			// count (as the page did before v1.31.0): no extra option read.
			$site = ( ! self::own_counts( $own ) && class_exists( 'FisHotel_Admin_Settings' ) ) ? FisHotel_Admin_Settings::get( $def['default'] ) : '';
			if ( ! $rows ) {
				$out[ $note ] = self::pick( $note, $own, [], [], [], $site, 0 );
				continue;
			}
			$cat_ids = self::product_cat_ids( $product_id );
			$pick    = self::pick( $note, $own, $cat_ids, self::tree(), $rows, $site, self::fish_root_id() );
			if ( 'category' === $pick['source'] && self::typed_in_description( $product_id, $note ) ) {
				$pick = self::pick( $note, $own, $cat_ids, self::tree(), $rows, $site, self::fish_root_id(), true );
			}
			$out[ $note ] = $pick;
		}
		self::$memo['product'][ $product_id ] = $out;
		return $out;
	}

	/**
	 * The category rung alone, for the product page: the text a fish's
	 * category gives for each note ('' when its own text, the site default
	 * or nothing is what shows).
	 *
	 * @param int $product_id
	 * @return array{ foods: string, habitat: string }
	 */
	public static function category_text( $product_id ) {
		$out = [];
		foreach ( self::for_product( $product_id ) as $note => $pick ) {
			$out[ $note ] = 'category' === $pick['source'] ? $pick['text'] : '';
		}
		return $out;
	}

	/**
	 * hint() for one care box of one product, plus the address of the
	 * category's card on the settings screen ('' for a user who cannot
	 * open that screen).
	 *
	 * @param int    $product_id
	 * @param string $note 'foods' | 'habitat'.
	 * @return array hint() + [ 'url' => string, 'label' => string ]
	 */
	public static function hint_for( $product_id, $note ) {
		$product_id = (int) $product_id;
		$label      = isset( self::NOTES[ $note ] ) ? self::NOTES[ $note ]['label'] : '';
		$default    = self::hint( '', [], false ) + [ 'url' => '', 'label' => $label ];
		if ( '' === $label || ! self::is_fish( $product_id ) ) {
			return $default;
		}
		$rows = self::usable_rows();
		if ( ! $rows ) {
			return $default;
		}
		$own   = get_post_meta( $product_id, self::NOTES[ $note ]['meta'], true );
		$empty = self::pick( $note, '', self::product_cat_ids( $product_id ), self::tree(), $rows, '', self::fish_root_id() );
		$typed = 'category' === $empty['source'] && self::typed_in_description( $product_id, $note );
		$hint  = self::hint( $own, $empty, $typed );

		$hint['label'] = $label;
		$hint['url']   = ( $hint['id'] > 0 && current_user_can( 'manage_options' ) )
			? admin_url( 'admin.php?page=fishotel-product' ) . '#fh-care-cat-' . $hint['id']
			: '';
		return $hint;
	}

	/**
	 * The settings screen's cleaner for the table (register_setting). When
	 * the category list cannot be read (WooCommerce off, a database error)
	 * clean_table() is given no category and keeps the stored table as it
	 * is: a save of this screen never wipes what was typed.
	 */
	public static function sanitize_table( $posted ) {
		self::flush();
		return self::clean_table( $posted, get_option( self::OPTION, [] ), array_keys( self::tree() ) );
	}

	/**
	 * Category id => ids of the fish ticked in it. A fish is a product
	 * ticked in Quarantined Fish, published or not (not in the bin). Two
	 * queries; the settings screen only.
	 */
	public static function fish_cats() {
		$root = self::fish_root_id();
		if ( ! $root ) {
			return [];
		}
		$fish_ids = get_posts( [
			'post_type'      => 'product',
			'post_status'    => [ 'publish', 'private', 'draft', 'pending', 'future' ],
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'tax_query'      => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- one admin screen.
				[ 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => [ $root ], 'include_children' => false ],
			],
		] );
		if ( ! $fish_ids ) {
			return [];
		}
		$out   = [];
		$terms = wp_get_object_terms( $fish_ids, 'product_cat', [ 'fields' => 'all_with_object_id' ] );
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$out[ (int) $term->term_id ][] = (int) $term->object_id;
			}
		}
		return $out;
	}

	/**
	 * The table on FisHotel Theme → Product Page: one card per fish
	 * category, two boxes each, and a Save button of its own under the
	 * list (the same form as the button at the foot of the page).
	 *
	 * @param string $key The option name.
	 */
	public static function render_table( $key ) {
		$tree = self::tree();
		$root = self::fish_root_id();
		$rows = self::rows();
		$list = self::listed( $tree, self::fish_cats(), $rows, $root, self::excluded() );

		if ( ! $list ) {
			echo '<p>No fish categories yet. A category made under Quarantined Fish (Products &rsaquo; Categories) is listed here.</p>';
			return;
		}

		echo '<div class="fh-care-cats" id="fh-care-cats">';
		foreach ( $list as $cat ) {
			$id  = (int) $cat['id'];
			$row = isset( $rows[ $id ] ) ? $rows[ $id ] : [];
			echo '<div class="fh-care-cat" id="fh-care-cat-' . esc_attr( $id ) . '">';
			echo '<h4>';
			if ( $cat['path'] ) {
				echo '<span class="fh-care-cat__parent">' . esc_html( implode( ' › ', $cat['path'] ) ) . ' &rsaquo;</span> ';
			}
			echo esc_html( $cat['name'] ) . ' <span class="fh-care-cat__count">' . esc_html( $cat['fish'] ) . ' fish</span></h4>';
			echo '<div class="fh-row">';
			foreach ( self::NOTES as $note => $def ) {
				$text  = isset( $row[ $note ] ) ? (string) $row[ $note ] : '';
				$field = 'fh-care-' . $id . '-' . $note;
				echo '<div>';
				printf(
					'<label for="%1$s">%2$s<span class="screen-reader-text"> for %3$s</span></label>',
					esc_attr( $field ),
					esc_html( $def['label'] ),
					esc_html( $cat['name'] )
				);
				printf(
					'<textarea id="%1$s" name="%2$s[%3$d][%4$s]" rows="%5$d">%6$s</textarea>',
					esc_attr( $field ),
					esc_attr( $key ),
					$id,
					esc_attr( $note ),
					(int) self::box_rows( $text ),
					// The save stores a typed "<" as "&lt;" (WordPress's
					// text cleaner): show it as "<" again.
					esc_textarea( function_exists( 'wp_specialchars_decode' ) ? wp_specialchars_decode( $text, ENT_QUOTES ) : $text )
				);
				if ( '' === $text ) {
					$parent = self::parent_with_text( $note, $id, $tree, $rows, $root );
					if ( '' !== $parent ) {
						echo '<p class="fh-care-cat__use">Empty = these fish show the ' . esc_html( $parent ) . ' text.</p>';
					}
				}
				echo '</div>';
			}
			echo '</div></div>';
		}
		echo '</div>';
		echo '<p class="description">A sub-category beats its parent. Each fish&rsquo;s edit screen says which text it shows.</p>';
		echo '<p class="submit fh-care-cats__save"><input type="submit" name="submit" class="button button-primary" value="Save Settings"></p>';
		self::print_table_script();
	}

	/**
	 * Two small helps for the table, plain script, nothing sent anywhere:
	 *  - typing in the list and leaving the screen without saving asks
	 *    first (the browser's own "Leave site?" question);
	 *  - the Save button under the list brings the owner back to the list
	 *    after the save, not to the top of the screen. WordPress returns to
	 *    the address in the form's _wp_http_referer field, "#" part kept.
	 */
	private static function print_table_script() {
		?>
<script>
( function () {
	var list = document.getElementById( 'fh-care-cats' );
	var form = list && list.closest ? list.closest( 'form' ) : null;
	if ( ! form ) {
		return;
	}
	var changed = false;
	var under   = false;
	list.addEventListener( 'input', function () {
		changed = true;
	} );
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( changed ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );
	form.addEventListener( 'click', function ( e ) {
		if ( e.target && 'submit' === e.target.type ) {
			under = !! e.target.closest( '.fh-care-cats__save input' );
		}
	} );
	form.addEventListener( 'submit', function () {
		changed = false;
		var ref = form.querySelector( 'input[name="_wp_http_referer"]' );
		if ( ref ) {
			ref.value = ref.value.split( '#' )[0] + ( under ? '#fh-care-cats' : '' );
		}
	} );
} )();
</script>
		<?php
	}
}

FisHotel_Care_Notes::init();
