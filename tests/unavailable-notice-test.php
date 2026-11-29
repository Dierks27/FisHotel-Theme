<?php
/**
 * Test for the notice on a product that cannot be bought (no price, not
 * purchasable — not the same as sold out), v1.31.2:
 * woocommerce/single-product.php and assets/css/main.css.
 *
 * The right side of such a page reads as one block: no empty price slots
 * above the notice, no line floating between two rules. The notice is a
 * small status pill like the stock badge ("Not available right now") and
 * one link to the contact page: "Ask us about the next one" on a fish,
 * "Ask us when it's back" on anything else (a medication, a food). Every
 * other product page is printed exactly as before. No WordPress, no
 * database.
 *
 *   php tests/unavailable-notice-test.php
 *
 * @package FisHotel
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

$failures = 0;
function check( $label, $ok, $detail = '' ) {
	global $failures;
	if ( $ok ) {
		echo "  ok   $label\n";
	} else {
		$failures++;
		echo "  FAIL $label" . ( $detail !== '' ? " — $detail" : '' ) . "\n";
	}
}

$pdp = file_get_contents( dirname( __DIR__ ) . '/woocommerce/single-product.php' );
$css = file_get_contents( dirname( __DIR__ ) . '/assets/css/main.css' );

// ── The notice, rendered ────────────────────────────────────────────────
echo "the notice\n";
$open  = "<?php elseif ( \$is_unavailable ) : ?>\n";
$start = strpos( $pdp, $open );
$end   = false !== $start ? strpos( $pdp, '<?php elseif (', $start + strlen( $open ) ) : false;
check( 'the page has one branch for a product that cannot be bought', false !== $start && false !== $end && 1 === substr_count( $pdp, $open ) );
$fragment = false !== $end ? substr( $pdp, $start + strlen( $open ), $end - $start - strlen( $open ) ) : '';

// Just enough of WordPress to print the branch. The escaping stand-ins
// mark what they print ([h] text, [u] address), so a word or a link
// printed without going through them shows up as a missing mark.
function esc_html_e( $t, $d = '' ) { echo '[h]' . htmlspecialchars( $t, ENT_QUOTES ); }
function esc_html__( $t, $d = '' ) { return '[h]' . htmlspecialchars( $t, ENT_QUOTES ); }
function esc_url( $u ) { return '[u]' . htmlspecialchars( $u, ENT_QUOTES ); }
function home_url( $p = '' ) { return 'https://shop.example' . $p; }
function render_notice( $fragment, $is_fish ) {
	ob_start();
	eval( '?>' . $fragment );
	return ob_get_clean();
}
$html     = render_notice( $fragment, true );    // a fish
$html_med = render_notice( $fragment, false );   // a medication, a food, anything else

check( 'one block, in the place of the old line', 1 === preg_match_all( '~^\s*<div class="fh-purchase__unavailable">~m', $html ) && 1 === substr_count( $html, '</div>' ), $html );
check( 'a status pill that says "Not available right now", its dot hidden from screen readers',
	false !== strpos( $html, '<p class="fh-purchase__unavailable-badge"><span class="fh-purchase__unavailable-dot" aria-hidden="true"></span>[h]Not available right now</p>' ), $html );
check( 'on a fish, one next step: "Ask us about the next one", a link to the contact page',
	false !== strpos( $html, '<p class="fh-purchase__unavailable-next"><a href="[u]https://shop.example/contacts/">[h]Ask us about the next one</a></p>' )
	&& 1 === substr_count( $html, '<a ' ) && false === strpos( $html, 'back' ), $html );
check( 'on anything else (a medication, a food), the same pill and link with a neutral line: "Ask us when it\'s back"',
	false !== strpos( $html_med, '<p class="fh-purchase__unavailable-badge"><span class="fh-purchase__unavailable-dot" aria-hidden="true"></span>[h]Not available right now</p>' )
	&& false !== strpos( $html_med, '<p class="fh-purchase__unavailable-next"><a href="[u]https://shop.example/contacts/">[h]Ask us when it&#039;s back</a></p>' )
	&& 1 === substr_count( $html_med, '<a ' ) && false === strpos( $html_med, 'next one' ), $html_med );
check( 'the two pages differ only in that one line', str_replace( '[h]Ask us when it&#039;s back', '[h]Ask us about the next one', $html_med ) === $html );
check( 'every word and the address go through the escaping (nothing printed bare)',
	'' === trim( preg_replace( '~\[h\][^<]*|<[^>]*>~', '', preg_replace( '~href="\[u\][^"]*"~', '', $html ) ) )
	&& '' === trim( preg_replace( '~\[h\][^<]*|<[^>]*>~', '', preg_replace( '~href="\[u\][^"]*"~', '', $html_med ) ) )
	&& 1 === substr_count( $html, 'href="[u]' ) && 1 === substr_count( $html_med, 'href="[u]' )
	&& false !== strpos( $fragment, 'esc_url( home_url( \'/contacts/\' ) )' ), $html );
check( 'the old line is gone', false === stripos( $pdp, 'Currently unavailable' ) && false === strpos( $html, 'contact us' ) );
check( 'no form, field, button, sign-up or notify-me in it', ! preg_match( '~<(form|input|button|select|textarea)\b~i', $html ) && false === stripos( $html, 'notify' ) && false === stripos( $html, 'newsletter' ) && false === stripos( $html, 'sign' ) );
preg_match_all( '~\$[a-zA-Z_]\w*~', $fragment, $m_vars );
check( 'nothing new is read for it (no price, stock, date or field); the only thing it asks is the page\'s own "is this a fish"',
	! preg_match( '~get_post_meta|get_option|get_price|get_stock|get_meta|\$product~', $fragment ) && array( '$is_fish' ) === array_values( array_unique( $m_vars[0] ) ), trim( $fragment ) );
check( '$is_fish is worked out by the page before the buy box, as before', false !== strpos( $pdp, "\$is_fish = function_exists( 'fishotel_is_quarantined_fish' )" ) && strpos( $pdp, "\$is_fish = function_exists(" ) < $start );

// ── The price slots ─────────────────────────────────────────────────────
echo "the price slots\n";
$slots = "        <div class=\"fh-purchase__from\"><?php echo \$eyebrow_initial !== '' ? esc_html( \$eyebrow_initial ) : '&nbsp;'; ?></div>\n"
	. "        <div class=\"fh-purchase__price\"><?php echo wp_kses_post( \$price_initial ); ?></div>\n";
check( 'the two slots are printed by the same two lines as before, once', 1 === substr_count( $pdp, $slots ) );
$guarded = (bool) preg_match( '~\n<\?php if \( ! \$is_unavailable \|\| \$is_gift_card \) :[^\n]*\?>\n' . preg_quote( $slots, '~' ) . '<\?php endif; \?>\n~', $pdp );
check( 'they are left out only on a product that cannot be bought (a gift card keeps them)', $guarded );
check( 'the PHP tags around them start at the margin, so every other page is printed byte for byte as before',
	1 === substr_count( $pdp, "\n<?php if ( ! \$is_unavailable || \$is_gift_card ) :" ) && false === strpos( $pdp, " <?php if ( ! \$is_unavailable || \$is_gift_card )" ) );
check( 'the slots and the notice are both in the buy box, slots first',
	false !== strpos( $pdp, $slots ) && strpos( $pdp, $slots ) < $start && strpos( $pdp, '<div class="fh-purchase">' ) < strpos( $pdp, $slots ) );

// ── The CSS ─────────────────────────────────────────────────────────────
echo "the CSS\n";
$flat = preg_replace( '~/\*.*?\*/~s', '', $css );
preg_match( '~\.fh-purchase__unavailable \{([^}]*)\}~', $flat, $m_box );
preg_match( '~\.fh-purchase__unavailable-badge \{([^}]*)\}~', $flat, $m_badge );
preg_match( '~\.fh-purchase__unavailable-next a \{([^}]*)\}~', $flat, $m_link );
check( 'no rules above and below the notice any more', ! empty( $m_box ) && false === strpos( $m_box[1], 'border' ), isset( $m_box[1] ) ? trim( $m_box[1] ) : 'no rule' );
check( 'the pill is drawn like the stock badge: dark ground, thin frame, left bar, small capitals on one line',
	! empty( $m_badge )
	&& false !== strpos( $m_badge[1], 'display: inline-flex;' )
	&& false !== strpos( $m_badge[1], 'background: var(--fh-bg-dk);' )
	&& false !== strpos( $m_badge[1], 'border: 1px solid var(--fh-border);' )
	&& false !== strpos( $m_badge[1], 'border-left: 3px solid' )
	&& false !== strpos( $m_badge[1], 'text-transform: uppercase;' )
	&& false !== strpos( $m_badge[1], 'white-space: nowrap;' )
	&& false !== strpos( $m_badge[1], 'color: var(--fh-text-1);' ),
	isset( $m_badge[1] ) ? trim( $m_badge[1] ) : 'no rule' );
check( 'the link is gold and underlined', ! empty( $m_link ) && false !== strpos( $m_link[1], 'color: var(--fh-gold-lt);' ) && false !== strpos( $m_link[1], 'text-decoration: underline;' ) );
check( 'the link is easier to tap: 3px more above and below it, without moving the line (it stays inline)',
	! empty( $m_link ) && false !== strpos( $m_link[1], 'padding: 3px 0;' ) && false === strpos( $m_link[1], 'display' ) );
check( 'with nothing under it in the buy box, the notice adds no space of its own at the bottom',
	(bool) preg_match( '~\.fh-purchase__unavailable:last-child \{\s*margin-bottom: 0;\s*\}~', $flat ) );
check( 'the link shows the gold focus ring the page uses', (bool) preg_match( '~\.fh-purchase__unavailable a:focus-visible \{\s*outline: 2px solid var\(--fh-gold\);\s*outline-offset: 3px;\s*\}~', $flat ) );
check( 'beside the photo the space under the notice is the gap to the facts', false !== strpos( $flat, '.fh-product-layout--facts-beside .fh-purchase__unavailable { margin-bottom: 0; }' ) );
check( 'the dot is grey, as on a sold-out badge', (bool) preg_match( '~\.fh-purchase__unavailable-dot \{[^}]*background: var\(--fh-text-3\);~', $flat ) );
check( 'the rules for the notice hang on its own classes only (the stock badge, the certificate and the Coming Soon panel are not touched)',
	! preg_match( '~\.fh-(stock-badge|qt-cert|arrival-panel)[^{,]*\.fh-purchase__unavailable|\.fh-purchase__unavailable[^{,]*\.fh-(stock-badge|qt-cert|arrival-panel)~', $flat ) );

// Contrast of the words on their ground (WCAG relative luminance).
function lum( $hex ) {
	$c = array_map( function ( $h ) { $v = hexdec( $h ) / 255; return $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 ); }, str_split( ltrim( $hex, '#' ), 2 ) );
	return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
}
function ratio( $a, $b ) { $x = lum( $a ); $y = lum( $b ); return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 ); }
$tok = function ( $name ) use ( $css ) { return preg_match( '~--' . $name . ':\s*(#[0-9a-f]{6})~i', $css, $m ) ? $m[1] : '#000000'; };
check( 'pill words on the pill: at least 4.5:1', ratio( $tok( 'fh-text-1' ), $tok( 'fh-bg-dk' ) ) >= 4.5, (string) ratio( $tok( 'fh-text-1' ), $tok( 'fh-bg-dk' ) ) );
check( 'the link on the page: at least 4.5:1', ratio( $tok( 'fh-gold-lt' ), $tok( 'fh-bg' ) ) >= 4.5, (string) ratio( $tok( 'fh-gold-lt' ), $tok( 'fh-bg' ) ) );

echo $failures ? "\n$failures FAILED\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
