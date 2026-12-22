<?php
/**
 * FisHotel — Single Product Page
 * @package FisHotel
 */
defined('ABSPATH') || exit;

get_header();

while ( have_posts() ) :
    the_post();
    global $product;
    $product_id  = $product->get_ID();

    // WC Gift Cards does NOT register a custom product type — gift-card
    // products stay `simple`/`variable` and are flagged only by the
    // `_gift_card` meta. Detect that here so the add-to-cart path can defer
    // to the plugin's native denomination + gift form rather than building
    // our own variation UI over the top of it.
    $is_gift_card = ( $product instanceof WC_Product ) && 'yes' === $product->get_meta( '_gift_card' );

    // The theme overrides the default `woocommerce_template_single_add_to_cart`
    // action in inc/woocommerce.php, which is what normally enqueues
    // `wc-add-to-cart-variation` (it ships with WC's variable.php template
    // part). Enqueue it explicitly for variable products so wc_variation_form()
    // auto-initialises and the hidden `variation_id` input gets populated when
    // the user picks a combo. Skipped for gift cards — the GC plugin runs
    // its own denomination JS.
    if ( $product && 'variable' === $product->get_type() && ! $is_gift_card ) {
        wp_enqueue_script( 'wc-add-to-cart-variation' );
    }

    $hotel       = function_exists('fishotel_get_hotel_data') ? fishotel_get_hotel_data($product_id) : [];
    $tags        = get_the_terms($product_id, 'product_tag') ?: [];
    $gallery_ids = $product->get_gallery_image_ids();
    $main_img_id = $product->get_image_id();

    // Region from tags
    $known_regions = ['Indo-Pacific', 'Caribbean', 'Red Sea', 'Eastern Pacific', 'Atlantic'];
    $region = '';
    if ($tags) {
        foreach ($tags as $tag) {
            foreach ($known_regions as $r) {
                if (strcasecmp($tag->name, $r) === 0) {
                    $region = $r;
                    break 2;
                }
            }
        }
    }
    // Fallback: check hotel data region field
    if (!$region && !empty($hotel['region'])) {
        $region = $hotel['region'];
    }

    /**
     * Fires once per product on the PDP, before any of our markup.
     * Standard WC hook — plugins (e.g. Coming Soon) inject countdowns,
     * notices, badges here.
     */
    do_action( 'woocommerce_before_single_product' );

    // Coming Soon detection — single source of truth in inc/coming-soon.php.
    // When active, our QT cert + variations + Add-to-Cart block is
    // suppressed and the theme renders its own Arrival Panel in its place.
    $cs_release_ts  = fishotel_cs_release_ts( $product_id );
    $is_coming_soon = (bool) $cs_release_ts;

    // Amazon-mode medication detection — when true, the medication
    // store module renders a "Buy on Amazon" outbound CTA in place
    // of the QT cert + variations + Add-to-Cart block.
    $is_amazon_med = function_exists( 'fishotel_med_is_amazon_panel' )
        ? fishotel_med_is_amazon_panel( $product )
        : false;

    // Allowlist gate for fish-specific UI (QT badge, trust strip,
    // "About This Species" data table, prose heading copy). Anything
    // not in the quarantined-fish category — meds, foods, future
    // categories Jeff adds — falls through to the non-fish branches.
    $is_fish = function_exists( 'fishotel_is_quarantined_fish' )
        ? fishotel_is_quarantined_fish( $product_id )
        : false;

    // Variation data for the purchase form. Resolved up here, ahead of the
    // gallery, because the gallery has to know which variation the form
    // opens on (see $opening_picture below). The Coming Soon and Amazon
    // panels print no form and never asked for it.
    $is_variable     = ( 'variable' === $product->get_type() ) && ! $is_gift_card;
    $variations_data = ( $is_variable && ! $is_coming_soon && ! $is_amazon_med ) ? $product->get_available_variations() : [];

    // Drop OOS variations entirely. The size row never renders an
    // unpurchaseable button, the data-product_variations JSON only
    // exposes valid combos to WC's variation form, and when filtering
    // leaves exactly one variation the single-variation auto-select
    // (JS) kicks in so the customer doesn't have to pick.
    $variations_data = array_values( array_filter( $variations_data, function ( $v ) {
        return ! empty( $v['is_in_stock'] );
    } ) );

    // The page can open with a variation already picked (default
    // attributes, ?attribute_…= in the address, the only choice in stock).
    // When that variation has a picture of its own, the gallery is printed
    // with it — otherwise the customer would see the main image first and
    // watch it change once WooCommerce's script has caught up. Null for
    // every product whose variations have no pictures (the sizes of a
    // fish): its gallery is printed as it always was. A product that
    // cannot be bought prints no form, so nothing is picked on it.
    $opening_picture = ( $variations_data && function_exists( 'fishotel_pdp_opening_picture' ) && $product->is_purchasable() )
        ? fishotel_pdp_opening_picture( $product, $variations_data, $main_img_id, $gallery_ids )
        : null;
    $opening_thumb   = $opening_picture ? (int) $opening_picture['thumb'] : -1;

    // Not purchasable at all (no price, unpublished, filtered out) is
    // a different state from "sold out": WC would reject the add-to-
    // cart POST, so rendering the stock badge + qty + button would
    // only lead the customer into an error. Mirror WC core's own
    // simple.php (which bails before the form when ! is_purchasable)
    // and show a muted contact line instead. Worked out once, here: the
    // buy box and the place of the facts row both depend on it.
    $is_unavailable = in_array( $product->get_type(), array( 'simple', 'variable' ), true )
        && ! $product->is_purchasable();

    // ── What the page prints around the photo and the buy box (v1.30.0) ──
    // Resolved up here, ahead of the title band, because the tag pills and
    // the top area depend on it: a pill that only repeats a fact is not
    // printed, and the short facts sit in a row inside the top area. The
    // rules — which fact goes where, what is printed when a field is
    // empty — are in inc/product-layout.php and inc/product-facts.php.
    // Everything read here was already printed by this page; nothing new
    // is read and nothing is stored.

    // Subtitle under the H1. Fish products surface the short
    // description (where the italicized scientific name lives).
    // Medications + Tier 2 surface their active ingredient(s);
    // foods surface their source species. Short description acts
    // as the fallback for everything else (gift cards, merch,
    // future categories Jeff adds). The tag pill row's genus
    // deny-list (fishotel_pdp_display_tags) drops any pill that
    // duplicates the first word of this subtitle so the same
    // word never appears in both places.
    $short    = (string) $product->get_short_description();
    $subtitle = '';
    if ( $is_fish ) {
        $subtitle = $short;
    } elseif ( function_exists( 'fishotel_is_amazon_affiliate_product' )
        && ( fishotel_is_amazon_affiliate_product( $product_id )
            || ( function_exists( 'fishotel_is_medication_product' ) && fishotel_is_medication_product( $product_id ) ) ) ) {
        // The ingredient is in the "Contains" row and the description
        // (v1.29.0): no third copy under the name.
        $subtitle = class_exists( 'FisHotel_Med_Listing' )
            ? FisHotel_Med_Listing::med_subtitle( (string) get_post_meta( $product_id, '_fishotel_active_ingredient', true ), $short )
            : $short;
    } elseif ( function_exists( 'fishotel_is_food_product' ) && fishotel_is_food_product( $product_id ) ) {
        $subtitle = (string) get_post_meta( $product_id, '_fishotel_food_source', true );
        if ( $subtitle === '' ) { $subtitle = $short; }
    } else {
        $subtitle = $short;
    }

    $desc_raw = $product->get_description();

    // Build the fact rows per category. Empty fields skip. Medicated foods
    // (a medication product that's also a flake or pellet, e.g.
    // Praziquantel Pellet) merge both sets — meds first, then the
    // food-specific rows. Phase 3.6.
    $spec_rows         = [];
    $is_amazon_aff     = function_exists( 'fishotel_is_amazon_affiliate_product' ) && fishotel_is_amazon_affiliate_product( $product_id );
    $is_med_or_aff     = $is_amazon_aff || ( function_exists( 'fishotel_is_medication_product' ) && fishotel_is_medication_product( $product_id ) );
    $is_food           = function_exists( 'fishotel_is_food_product' ) && fishotel_is_food_product( $product_id );
    $_card_cat_slugs   = wp_get_post_terms( $product_id, 'product_cat', [ 'fields' => 'slugs' ] );
    $_card_cat_slugs   = is_wp_error( $_card_cat_slugs ) ? [] : (array) $_card_cat_slugs;
    $is_medicated_food = $is_med_or_aff && (
        in_array( 'flakes', $_card_cat_slugs, true ) || in_array( 'pellets', $_card_cat_slugs, true )
        || in_array( 'medicated-food', $_card_cat_slugs, true ) || in_array( 'medicated-foods', $_card_cat_slugs, true )
    );

    $reef_labels = [
        'yes'     => '<span class="fh-spec-badge fh-spec-badge--green">&#10003; Yes</span>',
        'no'      => '<span class="fh-spec-badge fh-spec-badge--amber">&#10007; No</span>',
        'caution' => '<span class="fh-spec-badge fh-spec-badge--amber">&#9888; With Caution</span>',
    ];

    if ( $is_fish ) {
        $sci_name    = get_post_meta( $product_id, '_fh_scientific_name', true );
        $common      = get_post_meta( $product_id, '_fh_common_names', true );
        $max_length  = get_post_meta( $product_id, '_fh_max_length', true );
        $tank_size   = get_post_meta( $product_id, '_fh_min_tank_size', true );
        $temperament = get_post_meta( $product_id, '_fh_temperament', true );
        $reef_safe   = get_post_meta( $product_id, '_fh_reef_safe', true );
        if ( $sci_name )    $spec_rows[] = [ 'Scientific Name', esc_html( $sci_name ) ];
        if ( $common )      $spec_rows[] = [ 'Common Names',    esc_html( $common ) ];
        if ( $max_length )  $spec_rows[] = [ 'Max Length',      esc_html( $max_length ) ];
        if ( $tank_size )   $spec_rows[] = [ 'Min Tank Size',   esc_html( $tank_size ) ];
        if ( $temperament ) $spec_rows[] = [ 'Temperament',     esc_html( $temperament ) ];
        if ( $reef_safe )   $spec_rows[] = [ 'Reef Safe', $reef_labels[ $reef_safe ] ?? esc_html( $reef_safe ) ];
        if ( $region )      $spec_rows[] = [ 'Region',          esc_html( $region ) ];
    } elseif ( class_exists( 'FisHotel_Med_Listing' ) ) {
        // Plain product listing (v1.29.0): "Contains" (active ingredients),
        // Reef Safe and the food rows. Treats and Use In are kept in wp-admin
        // but never printed; "Best For" is printed on a plain food only.
        $spec_rows = FisHotel_Med_Listing::spec_rows( [
            'active_ingredient' => (string) get_post_meta( $product_id, '_fishotel_active_ingredient', true ),
            'reef_safe'         => (string) get_post_meta( $product_id, '_fishotel_reef_safe',          true ),
            'food_source'       => (string) get_post_meta( $product_id, '_fishotel_food_source',        true ),
            'best_for'          => (string) get_post_meta( $product_id, '_fishotel_best_for',           true ),
            'nutrition'         => (string) get_post_meta( $product_id, '_fishotel_nutrition',          true ),
            'additives'         => (string) get_post_meta( $product_id, '_fishotel_additives',          true ),
        ], $is_med_or_aff, $is_food, $is_medicated_food, $reef_labels );
    }

    // Short facts → the "at a glance" row; longer ones → entries beside
    // the description. A row that only repeats the line under the name is
    // not printed again.
    $pdp_split  = FisHotel_Product_Layout::split( $spec_rows, wp_strip_all_tags( $subtitle ) );
    $pdp_glance = $pdp_split['glance'];

    // Care notes (Foods & Feeding, Habitat & Behavior): the product's own
    // text; on a fish, else the text of its category (v1.31.0,
    // inc/care-notes.php), else the site-wide default text. Category and
    // default text are fish care text, so they fill a fish's empty box
    // only: before v1.30.0 the defaults also put a "Fish Dossier" on gift
    // card, sticker and invoice pages.
    $foods_feeding = get_post_meta( $product_id, '_fh_foods_feeding', true );
    $habitat       = get_post_meta( $product_id, '_fh_habitat', true );
    if ( $is_fish && class_exists( 'FisHotel_Admin_Settings' ) ) {
        // The category text is '' unless the fish's own box is empty for
        // the page (FisHotel_Care_Notes::own_counts(), the rule the edit
        // screen's hint uses too) and a category has text for the note.
        if ( class_exists( 'FisHotel_Care_Notes' ) && ( ! FisHotel_Care_Notes::own_counts( $foods_feeding ) || ! FisHotel_Care_Notes::own_counts( $habitat ) ) ) {
            $pdp_cat_care = FisHotel_Care_Notes::category_text( $product_id );
            if ( '' !== $pdp_cat_care['foods'] )   { $foods_feeding = $pdp_cat_care['foods']; }
            if ( '' !== $pdp_cat_care['habitat'] ) { $habitat       = $pdp_cat_care['habitat']; }
        }
        if ( ! $foods_feeding ) { $foods_feeding = FisHotel_Admin_Settings::get( 'fh_default_foods' ); }
        if ( ! $habitat )       { $habitat       = FisHotel_Admin_Settings::get( 'fh_default_habitat' ); }
    }
    // Never on a medication page (v1.29.0): care_notes() gives none there.
    $pdp_care = FisHotel_Product_Layout::care_notes( $foods_feeding ? $foods_feeding : '', $habitat ? $habitat : '', $is_med_or_aff );

    // The description. The facts typed in it ("old style"): a labelled
    // line is hidden only when its field is filled — the facts above show
    // it. Empty fields leave their line readable (v1.28.0;
    // inc/product-facts.php).
    //
    // A medication page prints it as plain text in one paragraph, exactly
    // as v1.29.0 did: no link, bold, list, quote or Fun Facts card can
    // come out of a medication's description. Every other product keeps
    // its paragraphs, lists, bold, italics, links and quotes, and its
    // "Fun Facts" become a card (v1.30.0; rich() in inc/product-facts.php).
    $pdp_is_med_page = $is_med_or_aff
        || in_array( 'medications', $_card_cat_slugs, true )
        || ( class_exists( 'FisHotel_Med_Listing' ) && FisHotel_Med_Listing::is_med( $product_id ) );
    $facts_shown = class_exists( 'FisHotel_Product_Facts' )
        ? FisHotel_Product_Facts::shown_elsewhere(
            FisHotel_Product_Facts::current( $product_id ),
            (bool) $is_fish,
            $region !== ''
        )
        : [];
    $pdp_desc_plain = '';      // medication page: plain text
    $pdp_desc_html  = '';      // every other page: safe HTML
    $pdp_fun_title  = '';
    $pdp_fun_facts  = [];
    if ( $desc_raw ) {
        if ( ! class_exists( 'FisHotel_Product_Facts' ) ) {
            $pdp_desc_plain = trim( wp_strip_all_tags( $desc_raw ) );
        } elseif ( ! $pdp_is_med_page ) {
            $pdp_rich      = FisHotel_Product_Facts::rich( $desc_raw, $facts_shown );
            $pdp_desc_html = $pdp_rich['html'];
            // An invoice's page: a small pill under each fish line with the
            // customer's own fish's quarantine dates (v1.35.0, inc/invoice-qt-dates.php; Misc
            // 0.46.28+). Any other page, the Misc switch off or an older
            // Misc: the same bytes.
            if ( '' !== $pdp_desc_html && class_exists( 'FisHotel_Invoice_QT_Dates' ) ) {
                $pdp_desc_undated = $pdp_desc_html;
                $pdp_desc_html    = FisHotel_Invoice_QT_Dates::product_description( $pdp_desc_html, $product );
                $pdp_desc_dated   = $pdp_desc_html !== $pdp_desc_undated;
            }
            $pdp_fun_title = $pdp_rich['fun_title'];
            $pdp_fun_facts = $pdp_rich['fun_facts'];
        } else {
            $pdp_desc_plain = FisHotel_Product_Facts::prose( $desc_raw, $facts_shown );
        }
    }

    // Story heading by category: "About This Fish" / "… Product" / "… Food";
    // anything else (gift cards, merch, future categories) says "Description".
    $about_word = class_exists( 'FisHotel_Med_Listing' )
        ? FisHotel_Med_Listing::about_word( $is_med_or_aff, $is_food, $is_medicated_food )
        : '';
    $pdp_story_word = FisHotel_Product_Layout::story_word(
        $is_fish,
        $pdp_is_med_page,
        $about_word,
        $is_food || in_array( 'foods', $_card_cat_slugs, true ) || in_array( 'freeze-dried-foods', $_card_cat_slugs, true )
    );

    // Which columns and headings the band under the top area prints.
    $pdp_body = FisHotel_Product_Layout::body( [
        'has_text'  => ( $pdp_desc_html !== '' || $pdp_desc_plain !== '' ),
        'facts'     => count( $pdp_fun_facts ),
        'before'    => count( $pdp_split['before'] ),
        'care'      => count( $pdp_care ),
        'after'     => count( $pdp_split['after'] ),
        'is_fish'   => (bool) $is_fish,
        'is_med'    => $pdp_is_med_page,
    ] );

    // Where the glance row sits: beside the photo when the page prints no
    // buy form (Coming Soon, or a product that cannot be bought), under
    // the photo and buy box otherwise.
    $pdp_no_form   = FisHotel_Product_Layout::no_buy_form( $is_coming_soon, $is_unavailable, $is_gift_card, $is_amazon_med );
    $pdp_top_class = FisHotel_Product_Layout::top_modifier( count( $pdp_glance ), $pdp_no_form );

    // Tag pills. No pills on a medication page (v1.29.0): its tags are
    // therapeutic labels and disease names (Antibacterial, Ich, Flukes …),
    // each linking to a tag page. Plain listing only.
    $display_tags = function_exists( 'fishotel_pdp_display_tags' )
        ? fishotel_pdp_display_tags( $tags, $product_id )
        : $tags;
    if ( class_exists( 'FisHotel_Med_Listing' ) && FisHotel_Med_Listing::is_med( $product_id ) ) {
        $display_tags = [];
    }
    // On a fish page with a glance row, a pill that says the same as a
    // glance cell is not printed; the cell links to the tag's page instead.
    $pdp_glance_links = [];
    if ( $is_fish && $pdp_glance && $display_tags ) {
        $pdp_tag_names = [];
        foreach ( $display_tags as $tag_i => $tag ) {
            $pdp_tag_names[ $tag_i ] = $tag->name;
        }
        $pdp_tag_plan = FisHotel_Product_Layout::link_tags( $pdp_glance, $pdp_tag_names );
        foreach ( $pdp_tag_plan['links'] as $cell_i => $tag_i ) {
            $tag_url = get_term_link( $display_tags[ $tag_i ] );
            if ( is_wp_error( $tag_url ) ) {
                continue; // no page to link to: the pill stays
            }
            $pdp_glance_links[ $cell_i ] = $tag_url;
            unset( $display_tags[ $tag_i ] );
        }
        $display_tags = array_values( $display_tags );
    }
?>

<?php /* ── PAGE HERO BANNER ── */ ?>
<div class="page-hero">
    <div class="page-hero__inner">
        <nav class="page-hero__breadcrumb" aria-label="Breadcrumb">
            <a href="<?php echo esc_url( home_url('/') ); ?>">Home</a>
            <span>/</span>
            <?php /* Every category of the product is one link here, the
                    widest first ("Quarantined Fish / Wrasses"): the
                    "Category" row under the buy box is gone (v1.30.0), and
                    no link to a category went with it. */
            $product_cats = get_the_terms( $product_id, 'product_cat' );
            $product_cats = ( $product_cats && ! is_wp_error( $product_cats ) ) ? array_values( $product_cats ) : [];
            $pdp_crumbs   = [];
            foreach ( $product_cats as $pdp_cat ) {
                $pdp_crumbs[] = [ 'id' => $pdp_cat->term_id, 'parent' => $pdp_cat->parent, 'count' => $pdp_cat->count, 'name' => $pdp_cat->name ];
            }
            $pdp_crumbs_out = 0;
            foreach ( FisHotel_Product_Layout::crumb_order( $pdp_crumbs ) as $pdp_cat_i ) :
                $pdp_cat_url = get_term_link( $product_cats[ $pdp_cat_i ] );
                if ( is_wp_error( $pdp_cat_url ) ) { continue; }
                $pdp_crumbs_out++; ?>
                <a href="<?php echo esc_url( $pdp_cat_url ); ?>"><?php echo esc_html( $product_cats[ $pdp_cat_i ]->name ); ?></a>
                <span>/</span>
            <?php endforeach;
            if ( 0 === $pdp_crumbs_out ) : ?>
                <a href="<?php echo esc_url( get_permalink( wc_get_page_id('shop') ) ); ?>">Shop</a>
                <span>/</span>
            <?php endif; ?>
            <span style="color:var(--fh-text-2)"><?php the_title(); ?></span>
        </nav>

        <h1 class="page-hero__title">
            <?php
            $words = explode(' ', get_the_title(), 2);
            echo '<span class="word-1">' . esc_html($words[0]) . '</span>';
            if (!empty($words[1])) { echo ' <span class="word-2">' . esc_html($words[1]) . '</span>'; }
            ?>
        </h1>

        <div class="page-hero__meta">
            <?php /* $subtitle and $display_tags are resolved at the top of this template. */
            if ( $subtitle !== '' ) : ?>
                <span class="page-hero__latin"><?php echo wp_kses_post( $subtitle ); ?></span>
            <?php endif; ?>

            <?php
            if ( $display_tags ) : ?>
            <div class="fh-tag-list">
                <?php foreach ($display_tags as $tag) :
                    $mod = function_exists( 'fishotel_tag_modifier_class' )
                        ? fishotel_tag_modifier_class( $tag->slug )
                        : '';
                ?>
                    <a href="<?php echo esc_url( get_term_link($tag) ); ?>" class="fh-tag <?php echo esc_attr($mod); ?>">
                        <?php echo esc_html($tag->name); ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php /* ── MAIN 2-COL: GALLERY + PURCHASE ── */ ?>
<div class="fh-product-layout<?php echo $pdp_top_class !== '' ? ' ' . esc_attr( $pdp_top_class ) : ''; ?>">

    <?php /* ── GALLERY ── */ ?>
    <div class="fh-gallery">
        <div class="fh-gallery__main">
            <?php /* Real <button> so keyboard users get the lightbox too
                    (Enter/Space fire click natively); main.js binds the
                    click on .fh-gallery__main and it bubbles up from here. */ ?>
            <button type="button" class="fh-gallery__zoom" aria-label="<?php esc_attr_e( 'Open image viewer', 'fishotel' ); ?>">
            <?php if ( $opening_picture ) : /* the page opens on a variation with a picture of its own */ ?>
                <?php echo wp_get_attachment_image($opening_picture['image_id'], 'fishotel-product-hero', false, ['class' => '', 'id' => 'fh-main-img', 'alt' => '' !== $opening_picture['alt'] ? $opening_picture['alt'] : get_the_title(), 'data-full' => esc_url(wp_get_attachment_url($opening_picture['image_id']))]); ?>
            <?php elseif ($main_img_id) : ?>
                <?php echo wp_get_attachment_image($main_img_id, 'fishotel-product-hero', false, ['class' => '', 'id' => 'fh-main-img', 'alt' => get_the_title(), 'data-full' => esc_url(wp_get_attachment_url($main_img_id))]); ?>
            <?php else : ?>
                <?php echo FisHotel_Placeholder_Library::render( $product_id, 'fishotel-product-hero', ['id' => 'fh-main-img', 'alt' => get_the_title()] ); ?>
            <?php endif; ?>
            </button>
<?php /* The product's own hero, kept aside when the page opens on a
        variation's picture (a <template> is not rendered and its picture
        is not downloaded): main.js goes back to it when the variation is
        un-picked. The PHP tags start at the margin so that every other
        page is printed byte for byte as before. */ ?>
<?php if ( $opening_picture ) : ?>
            <template class="fh-gallery__own">
            <?php if ($main_img_id) : ?>
                <?php echo wp_get_attachment_image($main_img_id, 'fishotel-product-hero', false, ['class' => '', 'alt' => get_the_title(), 'data-full' => esc_url(wp_get_attachment_url($main_img_id))]); ?>
            <?php else : ?>
                <?php echo FisHotel_Placeholder_Library::render( $product_id, 'fishotel-product-hero', ['alt' => get_the_title()] ); ?>
            <?php endif; ?>
            </template>
<?php endif; ?>
        </div>

        <?php if (!empty($gallery_ids)) : ?>
        <div class="fh-gallery__thumbs">
            <?php $thumb_n = 0; ?>
            <?php if ($main_img_id) : $thumb_n++; ?>
                <button type="button" class="fh-gallery__thumb<?php echo $opening_picture ? '' : ' active'; ?>"<?php echo $opening_picture ? '' : ' aria-current="true"'; ?> aria-label="<?php echo esc_attr( sprintf( __( 'View image %d', 'fishotel' ), $thumb_n ) ); ?>" data-full="<?php echo esc_url(wp_get_attachment_url($main_img_id)); ?>">
                    <?php echo wp_get_attachment_image($main_img_id, 'fishotel-product-thumb', false, ['alt' => '']); ?>
                </button>
            <?php endif;
            foreach (array_slice($gallery_ids, 0, 3) as $gid) : $thumb_n++; ?>
                <button type="button" class="fh-gallery__thumb<?php echo $opening_thumb === $thumb_n - 1 ? ' active' : ''; ?>"<?php echo $opening_thumb === $thumb_n - 1 ? ' aria-current="true"' : ''; ?> aria-label="<?php echo esc_attr( sprintf( __( 'View image %d', 'fishotel' ), $thumb_n ) ); ?>" data-full="<?php echo esc_url(wp_get_attachment_url($gid)); ?>">
                    <?php echo wp_get_attachment_image($gid, 'fishotel-product-thumb', false, ['alt' => '']); ?>
                </button>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <?php /* ── PURCHASE PANEL ── */ ?>
    <div class="fh-purchase">

        <?php
        if ( $is_coming_soon ) {
            // Coming Soon PDP — render our own panel in place of the
            // live purchase UI. We deliberately skip the summary
            // lifecycle hooks here so the plugin's own price /
            // availability output can't leak above the panel.
            // A fish in its observation week gets the panel's observation
            // words (v1.32.0, inc/qt-record.php): only when the Clean Room's
            // stored answer vouches for it; otherwise null and the call below
            // is the 1.31.0 one.
            $pdp_qt_obs = ( $is_fish && class_exists( 'FisHotel_QT_Record' ) )
                ? FisHotel_QT_Record::panel( $product_id, $cs_release_ts )
                : null;
            if ( $pdp_qt_obs ) {
                fishotel_cs_render_arrival_panel( $product, $cs_release_ts, $pdp_qt_obs );
            } else {
                fishotel_cs_render_arrival_panel( $product, $cs_release_ts );
            }
        } elseif ( $is_amazon_med ) {
            // Amazon-mode medication — render the outbound CTA panel.
            // We still fire `before_single_product_summary` so the
            // medication eyebrow + any plugin badges render above it.
            // The Tier 2 trust strip + the "From the Pharmacy" badge
            // are rendered immediately after the Amazon CTA so affiliate
            // products visually parallel the EA-fulfilled meds layout
            // (Phase 3.5.1 + 3.6).
            do_action( 'woocommerce_before_single_product_summary' );
            fishotel_med_render_amazon_panel( $product );
            if ( function_exists( 'fishotel_render_purchase_badge' ) ) {
                fishotel_render_purchase_badge( $product_id );
            }
            if ( function_exists( 'fishotel_get_trust_strip_items' ) && function_exists( 'fishotel_render_trust_strip' ) ) {
                fishotel_render_trust_strip( fishotel_get_trust_strip_items( $product_id ) );
            }
        } else {
            /**
             * Standard WC summary lifecycle hooks. Defaults (title, price,
             * add-to-cart, etc.) are removed in inc/woocommerce.php so only
             * plugin callbacks fire here.
             */
            do_action( 'woocommerce_before_single_product_summary' );
            do_action( 'woocommerce_single_product_summary' );
        }
        ?>

        <?php if ( ! $is_coming_soon && ! $is_amazon_med ) : ?>

        <?php /* QT Certificate Panel — quarantined-fish gets the QT lines;
                medications + Tier 2 get "FROM THE PHARMACY"; foods get
                "FROM THE PANTRY". Gift cards / merch render nothing. Same
                fh-qt-cert markup for all three so they share styling. */ ?>
        <?php
        // A fish that can be bought (v1.32.0, inc/qt-record.php): the
        // Clean Room's stored answer may give the box its real dates
        // ("Received … / Finished QT …"), or no box at all when the record
        // says the fish is not released yet. Null — no answer, Misc missing,
        // older or switched off, sold out, cannot be bought — keeps the
        // 1.31.0 box below.
        $pdp_qt_box = ( $is_fish && ! $is_gift_card && class_exists( 'FisHotel_QT_Record' ) )
            ? FisHotel_QT_Record::render( $product, $variations_data, $is_unavailable )
            : null;
        if ( null !== $pdp_qt_box ) {
            echo $pdp_qt_box; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built; '' prints no box
        } elseif ( function_exists( 'fishotel_render_purchase_badge' ) ) {
            // Staff Notes are never passed: they are private (v1.28.0).
            // Region is not passed either (v1.30.0): it is in the facts
            // under the photo, so the certificate does not say it again.
            fishotel_render_purchase_badge( $product_id );
        }
        ?>

        <?php
        // Resolve buy-box state once: drives the initial price/eyebrow,
        // the stock badge, and the auto-select hint on the variations form.
        // JS (main.js) updates these slots on found_variation/reset_data so
        // layout never shifts as the user picks a combo.
        // $is_variable and $variations_data (in-stock variations only) are
        // resolved at the top of this template, ahead of the gallery.

        // Per-attribute set of in-stock values, used to filter the buttons
        // + hidden <select> options below. sanitize_title() on both sides
        // so taxonomy-slug values match display-name option strings.
        $attr_in_stock    = []; // attr_key => [ sanitized_value => true ]
        $attr_any_stocked = []; // attr_key => true (variation with "any" value)
        foreach ( $variations_data as $v ) {
            if ( empty( $v['attributes'] ) ) continue;
            foreach ( $v['attributes'] as $attr_key => $val ) {
                if ( $val === '' ) {
                    $attr_any_stocked[ $attr_key ] = true;
                } else {
                    $attr_in_stock[ $attr_key ][ sanitize_title( $val ) ] = true;
                }
            }
        }

        $variation_count = count( $variations_data );
        $is_multi_var    = $variation_count > 1;
        $is_single_var   = $variation_count === 1;

        if ( $is_multi_var || $is_single_var ) {
            // Min price across in-stock variations only — never advertise a
            // "Starting from $X" price for an OOS option.
            $prices          = array_map( function ( $v ) { return (float) $v['display_price']; }, $variations_data );
            $price_initial   = wc_price( min( $prices ) );
            $eyebrow_initial = $is_multi_var ? __( 'Starting from', 'fishotel' ) : '';
        } else {
            $eyebrow_initial = '';
            $price_initial   = $product->get_price_html();
        }

        // Initial stock badge. Single-variation reads the lone variation so
        // the badge already shows the per-size detail before JS auto-selects.
        if ( $is_single_var ) {
            $v = $variations_data[0];
            // WC returns max_qty '' for unmanaged stock; (int) '' is 0 which
            // reads as "Sold Out". Treat '' as unlimited (-1), mirroring the
            // max_qty guard in main.js found_variation.
            $stock_badge = fishotel_stock_badge_label(
                ! empty( $v['is_in_stock'] ),
                ( isset( $v['max_qty'] ) && '' !== $v['max_qty'] ) ? (int) $v['max_qty'] : -1
            );
        } else {
            $stock_badge = fishotel_stock_badge_label(
                $product->is_in_stock(),
                (int) $product->get_max_purchase_quantity()
            );
        }
        $is_sold_out = ( $stock_badge['state'] === 'soldout' );

        // $is_unavailable ("cannot be bought at all", not "sold out") is
        // resolved at the top of this template. Coming Soon and Amazon-
        // mode products never reach the branch that prints its notice.

        // Set true in the attribute loop below when any rendered attribute
        // has no pre-selected value — drives the initial "choose an option"
        // state of the Add to Cart button (main.js keeps it in sync after).
        $needs_selection = false;
        ?>

        <?php /* Price — eyebrow slot is always rendered so layout doesn't
                shift between simple/single-variation (empty) and multi-
                variation (STARTING FROM / SELECTED) cases. CSS reserves the
                min-height; the &nbsp; here keeps initial render exact. */ ?>
<?php if ( ! $is_unavailable || $is_gift_card ) : /* A product that cannot be bought has no price to show: no empty slots above its notice (v1.31.2). Tags at the margin: every other page is printed byte for byte as before. */ ?>
        <div class="fh-purchase__from"><?php echo $eyebrow_initial !== '' ? esc_html( $eyebrow_initial ) : '&nbsp;'; ?></div>
        <div class="fh-purchase__price"><?php echo wp_kses_post( $price_initial ); ?></div>
<?php endif; ?>

        <?php /* Variation selectors + Add to Cart form. Gift cards (any
                product type, flagged by `_gift_card` meta) defer to the WC
                Gift Cards native form — denomination picker, "Send as gift?"
                toggle, recipient/sender/message, and its own Add to Cart
                button. `simple`/`variable` non-gift-card products use our
                custom form; any other type also falls through to its own
                product-type template. */ ?>
        <?php if ( $is_gift_card ) : ?>
        <?php do_action( 'woocommerce_' . $product->get_type() . '_add_to_cart' ); ?>
        <?php elseif ( $is_unavailable ) : ?>
        <?php /* Cannot be bought (v1.31.2): a status pill like the stock
                badge and one next step, a link to the contact page. "The
                next one" fits a fish; a medication or a food gets a
                neutral line ($is_fish is the page's own check, above). */ ?>
        <div class="fh-purchase__unavailable">
            <p class="fh-purchase__unavailable-badge"><span class="fh-purchase__unavailable-dot" aria-hidden="true"></span><?php esc_html_e( 'Not available right now', 'fishotel' ); ?></p>
            <p class="fh-purchase__unavailable-next"><a href="<?php echo esc_url( home_url( '/contacts/' ) ); ?>"><?php if ( $is_fish ) { esc_html_e( 'Ask us about the next one', 'fishotel' ); } else { esc_html_e( "Ask us when it's back", 'fishotel' ); } ?></a></p>
        </div>
        <?php elseif ( in_array( $product->get_type(), array( 'simple', 'variable' ), true ) ) : ?>
        <?php do_action('woocommerce_before_add_to_cart_form'); ?>
        <form class="fh-purchase__form variations_form cart"
              action="<?php echo esc_url(apply_filters('woocommerce_add_to_cart_form_action', $product->get_permalink())); ?>"
              method="post"
              enctype='multipart/form-data'
              data-product_id="<?php echo absint($product->get_id()); ?>"
              data-fh-multi-variations="<?php echo $is_multi_var ? '1' : '0'; ?>"
              data-product_variations="<?php echo esc_attr(htmlspecialchars(wp_json_encode($variations_data))); ?>">

            <?php if ( 'variable' === $product->get_type() ) : ?>
            <?php /* `variations` is the class WC's variation form binds to:
                    wc_variation_form() listens for change events delegated
                    against `.variations select` and reads chosen attributes
                    from the same selector. The hidden selects below must be
                    descendants of an element carrying that class or WC never
                    matches a combo and `variation_id` stays empty. */ ?>
            <div class="fh-variations variations">
                <?php foreach ($product->get_variation_attributes() as $attr_name => $options) :
                    $attr_key = 'attribute_' . sanitize_title($attr_name);
                    $has_any  = ! empty( $attr_any_stocked[ $attr_key ] );
                    $has_some = ! empty( $attr_in_stock[ $attr_key ] );
                    // Every option for this attribute is OOS — skip the group
                    // entirely. The outer .fh-variations wrapper still reserves
                    // the slot, so an all-OOS product renders an empty size row.
                    if ( ! $has_any && ! $has_some ) continue;
                    $label = wc_attribute_label($attr_name);
                    $selected = isset($_REQUEST['attribute_' . sanitize_title($attr_name)]) ? wc_clean(wp_unslash($_REQUEST['attribute_' . sanitize_title($attr_name)])) : $product->get_variation_default_attribute($attr_name);
                    // Sort numerically when labels carry an extractable number
                    // (e.g. 0.25oz / 0.5oz / 1oz / 2oz) — WC's default
                    // alphabetic order on slugs produces the wrong sequence.
                    $options = fishotel_sort_variation_options( $options, $attr_name );
                    $selected_label = $selected !== '' ? fishotel_variation_option_label( $attr_name, $selected ) : '';
                    if ( '' === (string) $selected ) {
                        $needs_selection = true;
                    }
                ?>
                <div class="fh-variation-group">
                    <div class="fh-variation-label">
                        <?php echo esc_html($label); ?>
                        <span class="fh-variation-selected">
                            <?php echo $selected_label !== '' ? '— ' . esc_html($selected_label) . ' selected' : ''; ?>
                        </span>
                    </div>
                    <div class="fh-var-buttons" data-attribute="<?php echo esc_attr( $attr_key ); ?>">
                        <?php foreach ($options as $option) :
                            if ( ! $has_any && ! isset( $attr_in_stock[ $attr_key ][ sanitize_title( $option ) ] ) ) continue;
                            $is_sel  = sanitize_title($option) === sanitize_title($selected);
                            // Display label uses the term name; data-value
                            // keeps the slug so WC's variation matcher and
                            // our availability tracker can still resolve it.
                            $display = fishotel_variation_option_label( $attr_name, $option );
                        ?>
                            <button type="button"
                                    class="fh-var-btn <?php echo $is_sel ? 'selected' : ''; ?>"
                                    data-value="<?php echo esc_attr($option); ?>"
                                    data-attribute="<?php echo esc_attr( $attr_key ); ?>">
                                <?php echo esc_html($display); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <select name="<?php echo esc_attr( $attr_key ); ?>"
                            id="<?php echo esc_attr( $attr_key ); ?>"
                            class="fh-var-select-hidden"
                            style="display:none"
                            data-attribute_name="<?php echo esc_attr( $attr_key ); ?>">
                        <option value=""><?php esc_html_e('Choose an option', 'fishotel'); ?></option>
                        <?php foreach ($options as $option) :
                            if ( ! $has_any && ! isset( $attr_in_stock[ $attr_key ][ sanitize_title( $option ) ] ) ) continue;
                            $display = fishotel_variation_option_label( $attr_name, $option );
                        ?>
                            <option value="<?php echo esc_attr($option); ?>" <?php selected($selected, $option); ?>>
                                <?php echo esc_html($display); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="fh-variation-summary" id="fh-variation-summary" style="display:none">
                <div>
                    <div class="fh-variation-summary__label">Selected</div>
                    <div class="fh-variation-summary__combo" id="fh-variation-combo"></div>
                </div>
                <div style="text-align:right">
                    <div class="fh-variation-summary__price" id="fh-variation-price"></div>
                    <div class="fh-variation-summary__stock" id="fh-variation-stock"></div>
                </div>
            </div>

            <input type="hidden" name="variation_id" id="variation_id" value="">
            <?php endif; ?>

            <?php /* Stock badge — slot always rendered. JS updates state +
                    label on found_variation; this initial render covers
                    simple products, multi-variation aggregates, and the
                    single-variation case (so there's no flicker before
                    auto-select fires). */ ?>
            <div class="fh-stock-badge" data-state="<?php echo esc_attr( $stock_badge['state'] ); ?>" data-fh-stock-slot>
                <span class="fh-stock-badge__dot" aria-hidden="true"></span>
                <span class="fh-stock-badge__text"><?php echo esc_html( $stock_badge['text'] ); ?></span>
            </div>

            <?php
            /* Add to cart row. The qty input gets an initial `max` so the
               up-arrow can't overshoot stock on simple products and on the
               single-variation case (variable products' max is set on
               found_variation by main.js). max_qty < 0 means "unlimited" —
               leave the attribute off. */
            $initial_qty_max = '';
            if ( $is_single_var && isset( $variations_data[0]['max_qty'] ) ) {
                $mq = (int) $variations_data[0]['max_qty'];
                if ( $mq > 0 ) {
                    $initial_qty_max = $mq;
                }
            } elseif ( ! $product->is_type( 'variable' ) ) {
                $mq = (int) $product->get_max_purchase_quantity();
                if ( $mq > 0 ) {
                    $initial_qty_max = $mq;
                }
            }
            ?>
            <div class="fh-add-to-cart">
                <div class="fh-qty">
                    <div class="fh-qty__num" id="fh-qty-display">1</div>
                    <button type="button" class="fh-qty__up" aria-label="Increase">&#9650;</button>
                    <button type="button" class="fh-qty__down" aria-label="Decrease">&#9660;</button>
                    <input type="hidden" name="quantity" id="fh-qty-input" value="1" min="1"<?php
                        if ( '' !== $initial_qty_max ) {
                            echo ' max="' . esc_attr( $initial_qty_max ) . '"';
                        }
                    ?>>
                </div>
                <?php /* Standard WC injection point for plugins that add fields
                        to the add-to-cart form (WC Gift Cards' recipient email /
                        sender name / message, custom-fields plugins, etc.).
                        Required: WC Gift Cards refuses cart submissions when
                        its fields aren't rendered ("required data is missing"). */ ?>
                <?php do_action( 'woocommerce_before_add_to_cart_button' ); ?>
                <?php
                /* Multi-variation with nothing chosen yet: paint WC's own
                   selection-needed state (classes + aria-disabled, NOT the
                   disabled property) so the button stays clickable and the
                   click surfaces the inline hint instead of a full POST.
                   Single-variation products auto-select in main.js, so they
                   skip this to avoid a disabled-looking flash before JS. */
                $selection_needed = $is_multi_var && $needs_selection && ! $is_sold_out;
                ?>
                <button type="submit"
                        name="add-to-cart"
                        value="<?php echo esc_attr($product->get_id()); ?>"
                        class="fh-btn fh-btn--gold fh-btn--full single_add_to_cart_button<?php echo $is_sold_out ? ' fh-btn--notify' : ''; ?><?php echo $selection_needed ? ' disabled wc-variation-selection-needed' : ''; ?>"
                        data-fh-label-add="<?php echo esc_attr__( 'Add to Cart', 'fishotel' ); ?>"
                        data-fh-label-notify="<?php echo esc_attr__( 'Notify Me', 'fishotel' ); ?>"
                        <?php disabled( $is_sold_out, true ); ?><?php echo $selection_needed ? ' aria-disabled="true"' : ''; ?>>
                    <?php echo $is_sold_out ? esc_html__( 'Notify Me', 'fishotel' ) : esc_html__( 'Add to Cart', 'fishotel' ); ?>
                </button>
            </div>
            <?php if ( $is_multi_var ) : ?>
            <?php /* Inline "choose an option" hint — revealed by main.js when
                    Add to Cart is clicked with no variation resolved. JS swaps
                    in WC's own i18n_make_a_selection_text when available. */ ?>
            <p class="fh-purchase__hint" role="alert" hidden><?php esc_html_e( 'Please choose your options above before adding to cart.', 'fishotel' ); ?></p>
            <?php endif; ?>

            <?php /* Trust strip — content swaps by product category:
                    quarantined-fish gets the QT/live-arrival/Mon-Wed lines,
                    medications get "the same meds we use in QT"-style copy,
                    foods get "the same foods we feed in-house"-style copy,
                    everything else (gift cards, merch) gets no strip. The
                    helper resolves the lines + the renderer emits the
                    same markup for all three so visual layout matches. */ ?>
            <?php
            if ( function_exists( 'fishotel_get_trust_strip_items' ) && function_exists( 'fishotel_render_trust_strip' ) ) {
                fishotel_render_trust_strip( fishotel_get_trust_strip_items( $product_id ) );
            }
            ?>

            <?php do_action('woocommerce_after_add_to_cart_button'); ?>
        </form>
        <?php do_action('woocommerce_after_add_to_cart_form'); ?>
        <?php else : ?>
        <?php /* Any other (non-simple/variable, non-gift-card) product type
                builds its own complete add-to-cart form via the
                product-type-specific hook, exactly as WC core's
                content-single-product.php does. The type hook fires
                `woocommerce_before_add_to_cart_form` / `_after_add_to_cart_form`
                itself, so we don't fire them here. */ ?>
        <?php do_action( 'woocommerce_' . $product->get_type() . '_add_to_cart' ); ?>
        <?php endif; ?>

        <?php endif; /* ! $is_coming_soon && ! $is_amazon_med */ ?>

        <?php /* Product meta — the SKU strip. Printed only when it has
                something in it (a SKU, or a plugin's own lines): both hooks
                still fire in the same place. The Category row is gone
                (v1.30.0) — the breadcrumb above the name already says it. */ ?>
        <?php
        ob_start();
        do_action( 'woocommerce_product_meta_start' );
        if ( $product->get_sku() ) : ?>
            <div class="fh-product-meta__row">
                <span class="fh-product-meta__label">SKU</span>
                <span><?php echo esc_html($product->get_sku()); ?></span>
            </div>
        <?php endif;
        do_action( 'woocommerce_product_meta_end' );
        $pdp_meta = ob_get_clean();
        if ( trim( $pdp_meta ) !== '' ) : ?>
        <div class="fh-product-meta product_meta">
            <?php echo $pdp_meta; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built ?>
        </div>
        <?php endif; ?>

    </div><!-- .fh-purchase -->

    <?php /* ── AT A GLANCE — the short facts, one row. Printed inside the
            top area as its third child: under the photo and the buy box,
            or beside the photo when the page has no buy form. Only with
            two or more short facts (inc/product-layout.php). ── */ ?>
    <?php if ( $pdp_top_class !== '' ) : ?>
    <dl class="fh-glance">
        <?php foreach ( $pdp_glance as $glance_i => $glance_cell ) :
            $glance_url   = isset( $pdp_glance_links[ $glance_i ] ) ? $pdp_glance_links[ $glance_i ] : '';
            $glance_badge = false !== strpos( $glance_cell[1], 'fh-spec-badge' );
        ?>
        <div class="fh-glance__cell">
            <dt><?php echo esc_html( $glance_cell[0] ); ?></dt>
            <dd><?php
            if ( $glance_url !== '' && $glance_badge ) {
                echo '<a class="fh-glance__badge-link" href="' . esc_url( $glance_url ) . '">' . wp_kses_post( $glance_cell[1] )
                    . '<span class="fh-sr-only"> &ndash; ' . esc_html__( 'more reef safe fish', 'fishotel' ) . '</span></a>';
            } elseif ( $glance_url !== '' ) {
                echo '<a href="' . esc_url( $glance_url ) . '">' . wp_kses_post( $glance_cell[1] ) . '</a>';
            } else {
                echo wp_kses_post( $glance_cell[1] );
            }
            ?></dd>
        </div>
        <?php endforeach; ?>
    </dl>
    <?php endif; ?>
</div><!-- .fh-product-layout -->

<?php do_action( 'woocommerce_after_single_product_summary' ); ?>

<?php /* ── THE BODY — one band under the top area.
        A FISH page (v1.30.2): pieces stacked in HTML order, each evening
        itself out in two columns — About This Fish (the description, then a
        lone entry when there is exactly one), the Fun Facts card, the Fish
        Dossier. When the Dossier and a short description come out about as
        tall as each other (beside() in inc/product-layout.php, no card) the
        Dossier sits beside the description instead (--beside, from 960px).
        A description whose two text columns would come out very uneven
        (v1.31.1): the Fun Facts card beside it (facts_beside(),
        --facts-beside), or with no card the Dossier in the other half
        (beside_half(), --beside-half); --from-1025 when that holds only on
        the wider screens. The HTML order never changes.
        Every other product (v1.30.0): the story on the left — the
        description with its paragraphs, lists, bold, italics and links, then
        the Fun Facts card — and the details on the right, a plain list of
        labelled entries. Every piece is optional: a column with nothing in
        it is not printed, and with neither there is no band
        (inc/product-layout.php decides).
        A food's or a medication's rows have no heading of their own: one
        or two of them are a short list above the description; more are
        the details column, printed BEFORE the story in the HTML so that a
        phone shows "Contains" above the description (a wide screen still
        has it on the right). ── */ ?>
<?php if ( ! empty( $pdp_body['band'] ) ) :
    $pdp_entry_tag = $pdp_body['entry_tag'];
    $pdp_rich_tags = class_exists( 'FisHotel_Product_Facts' ) ? FisHotel_Product_Facts::rich_allowed_html() : [];
    if ( ! empty( $pdp_desc_dated ) ) {
        $pdp_rich_tags['span'] = [ 'class' => true, 'title' => true, 'aria-hidden' => true ]; // the dates' own pill spans (inc/invoice-qt-dates.php); rich() never writes a span
    }
    $pdp_fact_tags = array_intersect_key( $pdp_rich_tags, [ 'strong' => 1, 'b' => 1, 'em' => 1, 'i' => 1, 'a' => 1 ] );

    // Every entry, in print order: the longer facts, the care notes, then
    // "Also Known As". A fact's value was escaped where its row was built
    // (it may hold the Reef Safe badge); a care note is plain text.
    $pdp_entries = [];
    foreach ( $pdp_split['before'] as $pdp_entry ) { $pdp_entries[] = [ $pdp_entry[0], wp_kses_post( $pdp_entry[1] ) ]; }
    // Care notes. care_notes() already gives none on a medication page; the
    // fence is repeated here because tests/med-listings-test.php pins it
    // (v1.29.0: the site-wide "Default Foods & Feeding" text would print a
    // feeding schedule under a medicated food).
    if ( $pdp_care && ! $is_med_or_aff ) : ?><?php
        foreach ( $pdp_care as $pdp_entry ) { $pdp_entries[] = [ $pdp_entry[0], esc_html( $pdp_entry[1] ) ]; }
    endif;
    foreach ( $pdp_split['after'] as $pdp_entry )  { $pdp_entries[] = [ $pdp_entry[0], wp_kses_post( $pdp_entry[1] ) ]; }

    // A fish page: the Dossier beside a short description when the three
    // columns come out about as tall as each other (v1.30.2).
    if ( $pdp_body['flow'] && $pdp_body['details'] && $pdp_body['prose'] && ! $pdp_body['card']
        && $pdp_desc_html !== ''
        && FisHotel_Product_Layout::beside( $pdp_desc_html, array_column( $pdp_entries, 1 ) ) ) {
        $pdp_body['band_class'] .= ' fh-pdp-body--beside';
    }
    // A fish page whose description's two text columns would come out very
    // uneven (v1.31.1): the Fun Facts card beside it, arranged the way that
    // comes out most even; with no card, the Dossier beside it in the other
    // half. Each gives the band's extra classes (a fixed set).
    if ( $pdp_body['flow'] && $pdp_body['prose'] && $pdp_desc_html !== '' && false === strpos( $pdp_body['band_class'], '--beside' ) ) {
        $pdp_more = [];
        if ( $pdp_body['card'] ) {
            $pdp_more = FisHotel_Product_Layout::facts_beside( $pdp_desc_html, $pdp_fun_facts );
        } elseif ( $pdp_body['details'] ) {
            $pdp_more = FisHotel_Product_Layout::beside_half( $pdp_desc_html, array_column( $pdp_entries, 1 ) );
        }
        foreach ( $pdp_more as $pdp_m ) { $pdp_body['band_class'] .= ' fh-pdp-body--' . $pdp_m; }
    }
    // A fish page: the one entry far taller than the others (or the only
    // one) may go on into the next column (v1.30.2).
    $pdp_runs = $pdp_body['flow'] ? FisHotel_Product_Layout::runs( array_column( $pdp_entries, 1 ) ) : -1;

    // A fish page with a description and exactly ONE entry: no "Fish
    // Dossier" of its own; the entry is the last block of the story.
    $pdp_lone_html = '';
    if ( $pdp_body['lone'] && $pdp_entries ) :
        $pdp_lone_runs = FisHotel_Product_Layout::lone_runs( $pdp_desc_html, $pdp_entries[0][1], $pdp_body['card'] );
        ob_start(); ?>
            <div class="fh-dossier__item fh-story__note<?php echo $pdp_lone_runs ? ' fh-dossier__item--runs' : ''; ?>">
                <<?php echo $pdp_entry_tag; ?> class="fh-dossier__label"><?php echo esc_html( $pdp_entries[0][0] ); ?></<?php echo $pdp_entry_tag; ?>>
                <p class="fh-dossier__text"><?php echo $pdp_entries[0][1]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where $pdp_entries is built ?></p>
            </div>
        <?php
        $pdp_lone_html = ob_get_clean();
    endif;

    // The details column, built once and printed in one of two places.
    $pdp_details_html = '';
    if ( $pdp_body['details'] ) :
        ob_start(); ?>
        <div class="<?php echo esc_attr( $pdp_body['dossier_class'] ); ?>">
            <?php if ( $pdp_body['dossier_title'] ) : ?>
            <h2 class="fh-serif-head fh-pdp-h2">Fish <em>Dossier</em></h2>
            <?php endif; ?>

            <?php if ( $pdp_entries ) : ?>
            <div class="fh-dossier__items">
                <?php foreach ( $pdp_entries as $pdp_i => $pdp_entry ) : ?>
                <div class="fh-dossier__item<?php echo $pdp_i === $pdp_runs ? ' fh-dossier__item--runs' : ''; ?>">
                    <<?php echo $pdp_entry_tag; ?> class="fh-dossier__label"><?php echo esc_html( $pdp_entry[0] ); ?></<?php echo $pdp_entry_tag; ?>>
                    <p class="fh-dossier__text"><?php echo $pdp_entry[1]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where $pdp_entries is built ?></p>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

        </div>
        <?php
        $pdp_details_html = ob_get_clean();
    endif;
?>
<div class="<?php echo esc_attr( $pdp_body['band_class'] ); ?>">
    <div class="fh-pdp-body__inner">

        <?php if ( $pdp_body['details_first'] ) { echo $pdp_details_html; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above, escaped there ?>

        <?php if ( $pdp_body['story'] ) : ?>
        <div class="fh-story">
            <h2 class="fh-serif-head fh-pdp-h2"><?php
                if ( $pdp_story_word !== '' ) {
                    echo 'About This <em>' . esc_html( $pdp_story_word ) . '</em>';
                } else {
                    echo 'Description';
                }
            ?></h2>

            <?php if ( $pdp_body['lede'] ) : ?>
            <dl class="fh-story__specs">
                <?php foreach ( $pdp_entries as $pdp_entry ) : ?>
                <div class="fh-story__spec">
                    <dt><?php echo esc_html( $pdp_entry[0] ); ?></dt>
                    <dd><?php echo $pdp_entry[1]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where $pdp_entries is built ?></dd>
                </div>
                <?php endforeach; ?>
            </dl>
            <?php endif; ?>

            <?php if ( $pdp_desc_plain !== '' ) : /* medication page: plain text, as v1.29.0 printed it */ ?>
            <div class="fh-story__prose">
                <p><?php echo wp_kses_post( nl2br( esc_html( $pdp_desc_plain ) ) ); ?></p>
            </div>
            <?php if ( $pdp_body['lone'] && ! $pdp_body['card'] ) { echo $pdp_lone_html; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above, escaped there ?>
            <?php elseif ( $pdp_desc_html !== '' ) : ?>
            <?php if ( $pdp_body['flow'] ) : ?><div class="fh-story__flow"><?php endif; ?>
            <div class="fh-story__prose">
                <?php $pdp_desc_out = wp_kses( $pdp_desc_html, $pdp_rich_tags ); echo $pdp_body['flow'] ? FisHotel_Product_Layout::mark_runs( $pdp_desc_out ) : $pdp_desc_out; ?>
            </div>
            <?php if ( $pdp_body['lone'] && ! $pdp_body['card'] ) { echo $pdp_lone_html; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above, escaped there ?>
            <?php if ( $pdp_body['flow'] ) : ?></div><?php endif; ?>
            <?php endif; ?>

            <?php if ( $pdp_fun_facts ) :
                // "Fun Facts" → Fun <em>Facts</em>, two-tone like the other
                // headings; words typed after the label ("Fun Facts about
                // this fish") follow in the first colour.
                $pdp_fun_words = explode( ' ', $pdp_fun_title, 3 );
            ?>
            <section class="fh-funfacts" aria-labelledby="fh-funfacts-h">
                <h3 class="fh-funfacts__title" id="fh-funfacts-h"><?php
                    echo esc_html( $pdp_fun_words[0] );
                    if ( ! empty( $pdp_fun_words[1] ) ) {
                        echo ' <em>' . esc_html( $pdp_fun_words[1] ) . '</em>';
                    }
                    if ( ! empty( $pdp_fun_words[2] ) ) {
                        echo ' ' . esc_html( $pdp_fun_words[2] );
                    }
                ?></h3>
                <ul class="fh-funfacts__list">
                    <?php foreach ( $pdp_fun_facts as $pdp_fact ) : ?>
                    <li class="fh-funfacts__item">
                        <?php if ( $pdp_fact['lead'] !== '' ) : ?>
                        <strong class="fh-funfacts__lead"><?php echo esc_html( $pdp_fact['lead'] ); ?><span class="fh-sr-only">:</span></strong>
                        <?php endif; ?>
                        <span class="fh-funfacts__text"><?php echo wp_kses( $pdp_fact['html'], $pdp_fact_tags ); ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php endif; ?>
            <?php if ( $pdp_body['lone'] && $pdp_body['card'] ) { echo $pdp_lone_html; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above, escaped there ?>
        </div>
        <?php endif; ?>

        <?php if ( ! $pdp_body['details_first'] ) { echo $pdp_details_html; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above, escaped there ?>

    </div>
</div>
<?php endif; ?>

<?php /* ── RELATED PRODUCTS — Also in Quarantine ── */ ?>
<?php
$related_ids = wc_get_related_products($product_id, 4);
if (!empty($related_ids)) :
    $related_products = array_map('wc_get_product', $related_ids);
    $related_products = array_filter($related_products);
?>
<div class="fh-related">
    <div class="fh-related__inner">
        <h2 class="fh-serif-head" style="font-size:30px; margin-bottom:6px;">More Available <em style="font-style:normal; color:var(--fh-gold);">Now</em></h2>
        <p style="font-size:11px; color:var(--fh-text-3); margin-bottom:36px;">Ready to Check Out Today</p>
        <div class="fh-product-grid">
            <?php foreach ($related_products as $rel) :
                $rel_id = $rel->get_ID();
                // Set up the WC product loop globals so plugin callbacks
                // hooked into woocommerce_*_shop_loop_item see the right
                // product instead of the parent PDP product.
                $GLOBALS['post']    = get_post( $rel_id );
                $GLOBALS['product'] = $rel;
                setup_postdata( $GLOBALS['post'] );
            ?>
                <div class="fh-fish-card-wrap product">
                    <?php do_action( 'woocommerce_before_shop_loop_item' ); ?>
                    <a href="<?php echo esc_url($rel->get_permalink()); ?>" class="fh-fish-card">
                        <div class="fh-fish-card__image">
                            <?php fishotel_product_thumbnail( $rel_id, 'fishotel-product-card' ); ?>
                            <?php do_action( 'woocommerce_before_shop_loop_item_title' ); ?>
                        </div>
                        <div class="fh-fish-card__body">
                            <?php /* The tag line of the shop card; no stock tag here, only "Arriving Soon". */ ?>
                            <div class="fh-fish-card__tag-line"><?php fishotel_cs_render_card_badge( $rel_id ); ?></div>
                            <div class="fh-fish-card__name"><?php echo esc_html($rel->get_name()); ?></div>
                            <?php do_action( 'woocommerce_after_shop_loop_item_title' ); ?>
                            <div class="fh-fish-card__latin"><?php echo wp_kses_post($rel->get_short_description()); ?></div>
                            <div class="fh-fish-card__footer">
                                <?php $rel_cs = fishotel_cs_release_ts( $rel_id ); ?>
                                <?php if ( $rel_cs ) : ?>
                                    <?php fishotel_cs_render_card_line( $rel_id ); ?>
                                <?php else : ?>
                                <span class="fh-fish-card__price"><?php echo $rel->get_price_html(); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </a>
                    <?php do_action( 'woocommerce_after_shop_loop_item' ); ?>
                </div>
            <?php endforeach; wp_reset_postdata(); ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php do_action( 'woocommerce_after_single_product' ); ?>

<?php endwhile; ?>

<?php get_footer(); ?>
