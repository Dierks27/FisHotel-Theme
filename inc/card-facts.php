<?php
/**
 * Two facts on a fish's shop card (v1.31.0): how big it grows and
 * whether it is reef safe — one quiet line under the Latin name.
 *
 *     Grows to 8"   ● Reef safe
 *
 * Read from the fish's own "Max Length" and "Reef Safe" fields (product
 * screen → "Fish facts" box). Nothing is stored and nothing typed is
 * changed. A fish with neither fact has no line at all; a product that
 * is not a fish (medication, food, gift card, sticker, invoice, dry
 * goods) gets no new markup.
 *
 * Max Length is free text. The card prints a size only when the typed
 * text has a unit, and writes every inch mark the same way ("), so a
 * row of cards reads alike. "8" alone, "Large", or a sentence prints
 * no size: a fact without its unit, or cut off, is worse than no fact —
 * the product page shows the text whole.
 *
 * Printed by template-parts/product/fish-card.php only (shop, category
 * and tag grids, Load More, the home page row, search). Not on the
 * "More Available Now" row of a product page.
 *
 * Cost: two get_post_meta() reads per card, both from the post-meta
 * cache WordPress has already filled for every product of the query.
 * No query, no product load, no option.
 *
 * The rules are pure PHP, covered by tests/card-facts-test.php.
 *
 * @package FisHotel
 */

defined( 'ABSPATH' ) || exit;

class FisHotel_Card_Facts {

	/** The word in front of the size. ("Max" beside a price reads as the biggest size on sale.) */
	const SIZE_WORD = 'Grows to';

	/** A size longer than this is a sentence, not a size: not printed. */
	const SIZE_MAX_CHARS = 16;

	/** Stored Reef Safe value → the words on the card. */
	const REEF_LABELS = [
		'yes'     => 'Reef safe',
		'caution' => 'Reef safe with caution',
		'no'      => 'Not reef safe',
	];

	/**
	 * What a card prints for a typed Max Length ('' = nothing).
	 *
	 *  1. The part before a bracket:      "8 inches (20 cm)" → "8 inches"
	 *  2. No leading "up to", "max", "about", "approx.", "around", "~"
	 *  3. Every inch mark the same:       inches, inch, in, in., ″, ”, '',
	 *     ’’, ′′ → "   (a ½, ¼ or ¾ counts as part of the number)
	 *  4. No unit (", cm or mm after a digit), or longer than 16
	 *     characters: nothing.
	 *
	 * @param mixed $raw The typed Max Length.
	 * @return string "Grows to 8"" (plain text, escape before printing) or ''.
	 */
	public static function size( $raw ) {
		$t = html_entity_decode( (string) $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$t = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1\s*>@si', ' ', $t );
		$t = (string) preg_replace( '/<[^>]*>/', ' ', $t );
		$t = trim( (string) preg_replace( '/\s+/u', ' ', $t ) );
		$t = trim( (string) preg_replace( '/\s*[(\[].*$/u', '', $t ) );
		$t = trim( (string) preg_replace( '/^(?:up to|max(?:imum)?\.?(?: (?:length|size))?:?|about|approx(?:imately|\.)?|around|~)\s*/iu', '', $t ) );
		$t = trim( (string) preg_replace( '/[.,;:]+$/', '', $t ) );
		$t = (string) preg_replace( '/([\d\x{00BC}-\x{00BE}])\s*(?:inches|inch|in\.?|"|\x{2033}|\x{201D}|\'\'|\x{2019}\x{2019}|\x{2032}\x{2032})(?![a-z])/iu', '$1"', $t );
		if ( ! preg_match( '/[\d\x{00BC}-\x{00BE}]\s*(?:"|cm|mm)(?![a-z])/iu', $t ) ) {
			return '';
		}
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $t, 'UTF-8' ) : strlen( $t );
		if ( $length > self::SIZE_MAX_CHARS ) {
			return '';
		}
		return self::SIZE_WORD . ' ' . $t;
	}

	/**
	 * What a card prints for a stored Reef Safe value.
	 *
	 * @param mixed $raw 'yes' | 'no' | 'caution' | anything else.
	 * @return array{ key: string, label: string }|null Null = nothing.
	 */
	public static function reef( $raw ) {
		$key = strtolower( trim( (string) $raw ) );
		if ( ! isset( self::REEF_LABELS[ $key ] ) ) {
			return null;
		}
		return [ 'key' => $key, 'label' => self::REEF_LABELS[ $key ] ];
	}

	/**
	 * The facts line of one card, ready to print ('' = no line).
	 *
	 * @param bool  $is_fish    True for a quarantined fish.
	 * @param mixed $max_length The typed Max Length.
	 * @param mixed $reef_safe  The stored Reef Safe value.
	 * @return string Escaped HTML.
	 */
	public static function html( $is_fish, $max_length, $reef_safe ) {
		if ( ! $is_fish ) {
			return '';
		}
		$size = self::size( $max_length );
		$reef = self::reef( $reef_safe );
		if ( '' === $size && null === $reef ) {
			return '';
		}
		$html = '<div class="fh-fish-card__facts">';
		if ( '' !== $size ) {
			$html .= '<span class="fh-fish-card__fact">' . esc_html( $size ) . '</span>';
		}
		if ( null !== $reef ) {
			$html .= '<span class="fh-fish-card__fact fh-fish-card__fact--reef fh-fish-card__fact--reef-' . esc_attr( $reef['key'] ) . '">' . esc_html( $reef['label'] ) . '</span>';
		}
		return $html . '</div>';
	}
}

/**
 * The facts line for one product's shop card ('' when the product is not
 * a fish or has neither fact). Already escaped: echo it as it is.
 *
 * @param int $product_id
 * @return string
 */
function fishotel_card_facts( $product_id ) {
	$product_id = (int) $product_id;
	if ( ! $product_id || ! function_exists( 'fishotel_is_quarantined_fish' ) || ! fishotel_is_quarantined_fish( $product_id ) ) {
		return '';
	}
	return FisHotel_Card_Facts::html(
		true,
		get_post_meta( $product_id, '_fh_max_length', true ),
		get_post_meta( $product_id, '_fh_reef_safe', true )
	);
}
