<?php
/**
 * FisHotel Theme — functions.php
 *
 * @package FisHotel
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;

define( 'FISHOTEL_THEME_VERSION', '1.36.0' );
define( 'FISHOTEL_THEME_DIR', get_template_directory() );
define( 'FISHOTEL_THEME_URI', get_template_directory_uri() );

// Composer autoloader — bundles dompdf for the EA packing-slip PDF. Guarded
// so the theme still boots if vendor/ hasn't been deployed to the server yet.
if ( file_exists( FISHOTEL_THEME_DIR . '/vendor/autoload.php' ) ) {
	require_once FISHOTEL_THEME_DIR . '/vendor/autoload.php';
}

/**
 * Cache-bust helper — returns filemtime() for a theme-relative asset path,
 * falling back to FISHOTEL_THEME_VERSION if the file is missing. Pass to
 * wp_enqueue_style/script as $ver so browsers (and most edge caches) drop
 * the cached copy whenever the file actually changes on disk.
 */
function fishotel_asset_version( $relative_path ) {
	$path = FISHOTEL_THEME_DIR . '/' . ltrim( $relative_path, '/' );
	return ( file_exists( $path ) ? filemtime( $path ) : 0 ) . '-' . FISHOTEL_THEME_VERSION;
}

// US dates (1.30.1): the one place the theme writes a date for a person to
// read as digits — MM-DD-YY. What is stored or sent stays YYYY-MM-DD. Loaded
// first; the files that use it also require it themselves.
require_once FISHOTEL_THEME_DIR . '/inc/us-dates.php';
// In the narrow Order notes column of the order screen a date such as
// 12-08-26 stays on one line instead of breaking at its hyphen ("12-" /
// "08-26"). Only what is shown changes; the note as stored is untouched.
if ( is_admin() ) {
	add_filter( 'woocommerce_get_order_note', 'fishotel_order_note_dates_together' );
	add_action( 'admin_head', 'fishotel_order_note_dates_style' );
}
function fishotel_order_note_dates_together( $note ) {
	if ( is_array( $note ) && isset( $note['content'] ) ) {
		$note['content'] = FisHotel_Theme_US_Dates::keep_together( $note['content'] );
	}
	return $note;
}
function fishotel_order_note_dates_style() {
	echo '<style id="fishotel-date-nowrap">.fishotel-date{white-space:nowrap}</style>' . "\n";
}

// Medication Dosing Calculator
require_once FISHOTEL_THEME_DIR . '/inc/calculator/init.php';
// QT Scheduler
require_once FISHOTEL_THEME_DIR . '/inc/scheduler/init.php';
// Medication Store (Phase 1) — universal product model, EA sync, disclaimer wall.
require_once FISHOTEL_THEME_DIR . '/inc/medication-store/init.php';
// Local pickup (v1.33.0) — "is this order a pickup?", the Collected button,
// the cart/checkout wording. Loaded before the open-order and combine code
// below, which ask it. The constant tells the Batch plugin (10.39+) that
// this theme never lets a pickup be ridden on or folded into a box; without
// it the plugin offers no local pickup.
define( 'FISHOTEL_THEME_PICKUP_AWARE', 1 );
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/pickup.php';
FisHotel_Theme_Pickup::init();
// Order Fulfillment (Phase 1) — opt-in split fulfillment for mixed orders.
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-order-fulfillment.php';
FisHotel_Order_Fulfillment::init();
// Fulfillment Orders (Phase 2.5) — aggregate source orders into a single
// operational shipping unit. Replaces Phase 2 primary/secondary linking.
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-fulfillment.php';
FisHotel_Fulfillment::init();
// Re-order detection helpers — "does this customer have an open order in
// flight?" Shared by the checkout lock, free-shipping piggyback, and My
// Account address propagation. Loaded before the consumers below.
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/reorder-helpers.php';
// Checkout Shipping Reuse (Phase 3) — zero duplicate shipping when a customer
// already has an unshipped order/fulfillment to the same address.
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-checkout-reuse.php';
FisHotel_Checkout_Reuse::init();
// Re-order checkout lock (Piece 2a) — lock the shipping destination to the
// customer's open order so it auto-combines + piggybacks. Kill switch:
// FISHOTEL_REORDER_CHECKOUT_LOCK_OFF (also disables the piggyback above).
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-reorder-checkout-lock.php';
FisHotel_Reorder_Checkout_Lock::init();
// Shipment cost (v1.26.0) — label cost / box size / label source on the
// Shipments meta box, shown only when ShipTracker records them (v1.9.17+);
// with ShipTracker v1.9.18+ also the packing of each box (materials) and
// how an order without a label went out (local pickup / another order's box).
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-shipment-cost.php';
// Packing's box on the Shipments meta box (v1.27.0) — the Add Shipment form
// starts on the box the FisHotel Misc plugin's Packing section picked
// (Misc v0.46.15+); without it the box is the one of v1.26.
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-packing-prefill.php';
// Unified Shipments meta box (v1.17.0) — replaces Phase 1 per-line UI + the
// default ShipTracker sidebar widget. Kill switch: FISHOTEL_NEW_SHIPMENTS_UI_OFF.
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-shipments-metabox.php';
FisHotel_Shipments_Metabox::init();
// Per-line "Sent to EA" status — dropdown in the Shipments meta box + orders-list badge.
require_once FISHOTEL_THEME_DIR . '/inc/order-fulfillment/class-fishotel-ea-status.php';
FisHotel_EA_Status::init();
// Consolidated fulfillment shipping email — one customer email per physical box
// (depends on ShipTracker v1.9.9+ fst_send_customer_email filter).
require_once FISHOTEL_THEME_DIR . '/inc/email/class-fishotel-consolidated-shipping-email.php';
FisHotel_Consolidated_Shipping_Email::init();
// Shipping settings helper (reads Batch Plugin options). Loaded first so the
// self-serve module below can call into it.
require_once FISHOTEL_THEME_DIR . '/inc/customer/shipping-days-helper.php';
// Customer self-serve delivery date change (v1.18.0). Kill switch:
// FISHOTEL_SELF_SERVE_DATES_OFF in wp-config.php.
require_once FISHOTEL_THEME_DIR . '/inc/customer/class-fishotel-self-serve-date.php';
FisHotel_Self_Serve_Date::init();
require_once FISHOTEL_THEME_DIR . '/inc/customer/class-fishotel-date-unlock-metabox.php';
FisHotel_Date_Unlock_Metabox::init();
// My Account address propagation (Piece 3) — push a saved shipping-address
// change out to the customer's open unshipped orders. Kill switch:
// FISHOTEL_ADDRESS_PROPAGATION_OFF.
require_once FISHOTEL_THEME_DIR . '/inc/customer/class-fishotel-address-propagation.php';
FisHotel_Address_Propagation::init();
// Quarantined Fish shipping-class safety net (v1.19.2) — auto-assign the
// Premium class to a classless quarantined fish so a batch release can never
// silently break checkout (the US table_rate method is keyed on shipping
// class). Fills the empty state only; any manual override always wins.
require_once FISHOTEL_THEME_DIR . '/inc/class-fishotel-quarantined-fish-shipping-class.php';
FisHotel_Quarantined_Fish_Shipping_Class::init();
// ─────────────────────────────────────────
// THEME SETUP
// ─────────────────────────────────────────
function fishotel_setup() {
	load_theme_textdomain( 'fishotel', FISHOTEL_THEME_DIR . '/languages' );

	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'html5', [ 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ] );
	add_theme_support( 'customize-selective-refresh-widgets' );

	// Custom logo
	add_theme_support( 'custom-logo', [
		'height'      => 80,
		'width'       => 200,
		'flex-width'  => true,
		'flex-height' => true,
	] );

	// WooCommerce
	add_theme_support( 'woocommerce', [
		'thumbnail_image_width'         => 600,
		'single_image_width'            => 800,
		'product_grid'                  => [
			'default_rows'    => 3,
			'min_rows'        => 1,
			'default_columns' => 4,
			'min_columns'     => 2,
			'max_columns'     => 4,
		],
	] );
	add_theme_support( 'wc-product-gallery-zoom' );
	add_theme_support( 'wc-product-gallery-lightbox' );
	add_theme_support( 'wc-product-gallery-slider' );

	// Image sizes
	add_image_size( 'fishotel-product-card',  480, 480, true );
	add_image_size( 'fishotel-product-hero',  800, 800, true );
	add_image_size( 'fishotel-product-thumb', 120, 120, true );
	add_image_size( 'fishotel-hero-banner',  1920, 700, true );

	// Nav menus
	register_nav_menus( [
		'primary-left'  => __( 'Primary — Left Side',  'fishotel' ),
		'primary-right' => __( 'Primary — Right Side', 'fishotel' ),
		'footer'        => __( 'Footer Navigation',    'fishotel' ),
	] );
}
add_action( 'after_setup_theme', 'fishotel_setup' );

// ─────────────────────────────────────────
// ENQUEUE SCRIPTS & STYLES
// ─────────────────────────────────────────
function fishotel_enqueue_assets() {
	// Google Fonts
	wp_enqueue_style(
		'fishotel-fonts',
		'https://fonts.googleapis.com/css2?family=Courier+Prime&family=Montserrat:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,300;1,400&family=Roboto+Slab:wght@300;400;700&display=swap',
		[],
		null
	);

	// Main stylesheet
	wp_enqueue_style(
		'fishotel-style',
		FISHOTEL_THEME_URI . '/assets/css/main.css',
		[ 'fishotel-fonts' ],
		fishotel_asset_version( 'assets/css/main.css' )
	);

	// WooCommerce override styles
	if ( class_exists( 'WooCommerce' ) ) {
		wp_enqueue_style(
			'fishotel-woocommerce',
			FISHOTEL_THEME_URI . '/assets/css/woocommerce.css',
			[ 'fishotel-style' ],
			fishotel_asset_version( 'assets/css/woocommerce.css' )
		);
	}

	// Main JS
	wp_enqueue_script(
		'fishotel-main',
		FISHOTEL_THEME_URI . '/assets/js/main.js',
		[ 'jquery' ],
		fishotel_asset_version( 'assets/js/main.js' ),
		true
	);

	// Pass data to JS
	wp_localize_script( 'fishotel-main', 'fishotelData', [
		'ajaxUrl' => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'fishotel_nonce' ),
	] );

	// Comments
	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}
}
add_action( 'wp_enqueue_scripts', 'fishotel_enqueue_assets' );

/**
 * Re-add a cache-bust param to theme asset URLs after the security
 * plugin strips `?ver=`. Really Simple Security's "Hide your WordPress
 * version" hardening removes every `?ver=` query string from enqueued
 * CSS/JS — which also kills the cache-bust timestamps `fishotel_asset_version()`
 * generates, leaving customers on stale CSS/JS after deploys.
 *
 * Uses a different query key (`fhv`) so the security plugin's `?ver=`
 * filter doesn't strip it again, and only touches URLs containing
 * `/fishotel-theme/` so WP core + plugin assets stay unversioned.
 * Priority 999 runs last, after any stripping filters.
 */
function fishotel_cachebust_src( $src ) {
	if ( ! is_string( $src ) || strpos( $src, '/fishotel-theme/' ) === false ) {
		return $src;
	}
	$relative = str_replace( FISHOTEL_THEME_URI . '/', '', strtok( $src, '?' ) );
	$file     = FISHOTEL_THEME_DIR . '/' . $relative;
	$stamp    = file_exists( $file ) ? filemtime( $file ) : FISHOTEL_THEME_VERSION;
	$sep      = ( strpos( $src, '?' ) !== false ) ? '&' : '?';
	return $src . $sep . 'fhv=' . $stamp;
}
add_filter( 'style_loader_src',  'fishotel_cachebust_src', 999 );
add_filter( 'script_loader_src', 'fishotel_cachebust_src', 999 );

/**
 * Always show the WC Gift Cards balance checkbox at checkout, even when
 * the cart contains gift card products. The plugin's WC_GC_Cart bails out
 * of its balance calculation when `cart_contains_gift_card()` is true,
 * which zeroes `available_total` and hides the "Use $X from your balance"
 * checkbox — blocking customers from spending balance on the fish/med
 * portion of a mixed cart. Forcing the contains-check to false keeps the
 * balance calc (and the checkbox) alive for every cart.
 *
 * Trade-off: balance then applies to the whole cart total (the plugin has
 * no per-line exclusion), so it can also pay toward gift-card items. That
 * edge case is acceptable. "Block gift card discounts" (WC → Settings →
 * Gift Cards) still governs coupon discounts separately.
 */
add_filter( 'woocommerce_gc_cart_contains_gift_card', '__return_false' );

// ─────────────────────────────────────────
// INCLUDE MODULES
// ─────────────────────────────────────────
$includes = [
	'/inc/account-icons.php',     // My Account inline-SVG icon set
	'/inc/account-relabels.php',  // My Account labels, copy, page-header lookup
	'/inc/giftcards-account.php', // Gift Cards tab: reveal codes, copy button, unclaimed section + redeem
	'/inc/template-functions.php',
	'/inc/template-tags.php',
	'/inc/woocommerce.php',
	'/inc/gift-card-checkout.php', // Gift Card ↔ PPCP safeguards (smart-button suppression + capture guard)
	'/inc/order-emails.php',     // FisHotel Delivery Date in transactional emails
	'/inc/pdf-invoice.php',      // PDF Invoices & Packing Slips (WP Overnight): refund rows + marker, customer notes
	'/inc/invoice-lines.php',    // Invoice products → itemised fish lines + credit fees at checkout, purchase lock, backfill tool
	'/inc/login-first.php',      // "Already have an open order with us? Log in first…" on the checkout and an invoice page (v1.34.1)
	'/inc/tracking-lookup-guard.php', // ShipTracker's look-up by order number and e-mail answers for the order's own logged-in customer and staff (v1.34.1)
	'/inc/shop-load-more.php', // Shop archive Load More (AJAX) + enqueue
	'/inc/product-facts.php',    // Facts typed in the description: product-page text (plain + with formatting), per-product copy, old-style test
	'/inc/product-layout.php',   // Product page: which fact goes where, what is printed when a field is empty
	'/inc/care-notes.php',       // Care notes by fish category: the ladder own → category → site default, the settings table (v1.31.0)
	'/inc/card-facts.php',       // Shop card: "Grows to 8"" and "Reef safe" on a fish's card (v1.31.0)
	'/inc/card-price.php',       // Shop card of a product that cannot be bought: "Unavailable" + its last price (v1.34.0)
	'/inc/hotel-data.php',       // Fish facts box + Staff notes box (product screen)
	'/inc/fish-notes.php',       // One-time list of fish whose Notes the product page showed (Notes are private since 1.28.0)
	'/inc/admin-product-screen.php', // Product screen: Medication & food tab only on meds/food, Copy-facts button script
	'/inc/hotel-journal.php',    // Quarantine journal entries
	'/inc/variation-display.php', // Visual variation buttons
	'/inc/variation-gallery.php', // The picture a product page opens on (default / only-in-stock variation)
	'/inc/widgets.php',
	'/inc/admin-settings.php',   // FisHotel admin settings page
	'/inc/placeholder-library.php', // Product image placeholder library
	'/inc/cart-presets.php',     // Category-aware cart copy presets
	'/inc/coming-soon.php',      // Coming Soon (Arriving Soon) UI helpers
	'/inc/qt-record.php',        // Real quarantine dates on a fish page, from the Clean Room's stored answer (v1.32.0)
	'/inc/invoice-qt-dates.php', // The customer's own fish's quarantine dates as a small pill on an invoice's fish lines: invoice page, cart, checkout, order pages; never e-mails or the PDF (v1.35.0)
	'/inc/contact-form.php',     // Native /contacts/ form handler
	'/inc/compatibility-guide-bootstrap.php',    // /compatibility-guide/ template assignment
	'/inc/compatibility-guide-data.php',         // JSON loaders + volume modifier helpers
	'/inc/compatibility-guide-enqueue.php',      // Conditional CSS/JS for the guide
	'/inc/compatibility-guide-product-meta.php', // WC product → matrix category meta box
	'/inc/compatibility-guide-rest.php',         // REST endpoint for inventory panel
	'/inc/compatibility-guide-backfill.php',     // Admin backfill tool for product → category meta
	'/inc/bleach-calculator-bootstrap.php',      // /bleach-calculator/ template assignment
	'/inc/bleach-calculator-enqueue.php',        // Conditional CSS/JS for the bleach calculator
	'/inc/tool-product-links.php',               // Calculator / QT Scheduler ↔ medication product links (needs calculator + medication-store above)
	'/inc/theme-updater.php',    // Self-updater via raw GitHub branch
];

foreach ( $includes as $file ) {
	$path = FISHOTEL_THEME_DIR . $file;
	if ( file_exists( $path ) ) {
		require_once $path;
	}
}

// ─────────────────────────────────────────
// REMOVE UNNEEDED WOOCOMMERCE STYLES
// ─────────────────────────────────────────
add_filter( 'woocommerce_enqueue_styles', function( $styles ) {
	// We handle all WooCommerce styling ourselves
	unset( $styles['woocommerce-general'] );
	unset( $styles['woocommerce-layout'] );
	unset( $styles['woocommerce-smallscreen'] );
	return $styles;
} );

// ─────────────────────────────────────────
// REMOVE WOOCOMMERCE SIDEBAR (we handle layout)
// ─────────────────────────────────────────
remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 );

// ─────────────────────────────────────────
// BODY CLASSES
// ─────────────────────────────────────────
add_filter( 'body_class', function( $classes ) {
	$classes[] = 'fishotel-theme';
	if ( is_product() ) {
		$classes[] = 'fishotel-product-page';
	}
	if ( is_shop() || is_product_category() ) {
		$classes[] = 'fishotel-shop-page';
	}
	return $classes;
} );

// Enqueue homepage styles
function fishotel_enqueue_home_assets() {
    if ( is_front_page() ) {
        wp_enqueue_style(
            'fishotel-home',
            FISHOTEL_THEME_URI . '/assets/css/home.css',
            ['fishotel-style'],
            fishotel_asset_version( 'assets/css/home.css' )
        );
    }
}
add_action( 'wp_enqueue_scripts', 'fishotel_enqueue_home_assets' );

// Enqueue My Account styles + display fonts only on the WooCommerce account area
function fishotel_enqueue_account_assets() {
	if ( ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
		return;
	}
	wp_enqueue_style(
		'fishotel-account-fonts',
		'https://fonts.googleapis.com/css2?family=EB+Garamond:ital@0;1&family=Josefin+Sans:wght@300;400;500&family=Playfair+Display:ital,wght@0,500;0,700;1,500&display=swap',
		[],
		null
	);
	wp_enqueue_style(
		'fishotel-my-account',
		FISHOTEL_THEME_URI . '/assets/css/my-account.css',
		[ 'fishotel-style', 'fishotel-account-fonts' ],
		fishotel_asset_version( 'assets/css/my-account.css' )
	);
	wp_enqueue_script(
		'fishotel-my-account',
		FISHOTEL_THEME_URI . '/assets/js/my-account.js',
		[],
		fishotel_asset_version( 'assets/js/my-account.js' ),
		true
	);
}
add_action( 'wp_enqueue_scripts', 'fishotel_enqueue_account_assets' );

// Enqueue FAQ page styles only on pages using the FAQ template
function fishotel_enqueue_faq_assets() {
    if ( is_page_template( 'page-faq.php' ) ) {
        wp_enqueue_style(
            'fishotel-faq',
            FISHOTEL_THEME_URI . '/assets/css/faq.css',
            [ 'fishotel-style' ],
            fishotel_asset_version( 'assets/css/faq.css' )
        );
    }
}
add_action( 'wp_enqueue_scripts', 'fishotel_enqueue_faq_assets' );

// Enqueue Contacts-page styles only on pages using the Contacts template
function fishotel_enqueue_contacts_assets() {
    if ( is_page_template( 'page-contacts.php' ) ) {
        wp_enqueue_style(
            'fishotel-contacts',
            FISHOTEL_THEME_URI . '/assets/css/contacts.css',
            [ 'fishotel-style' ],
            fishotel_asset_version( 'assets/css/contacts.css' )
        );
    }
}
add_action( 'wp_enqueue_scripts', 'fishotel_enqueue_contacts_assets' );

// Enqueue About-page styles + display fonts only on the About template
function fishotel_enqueue_about_assets() {
    if ( is_page_template( 'page-about.php' ) ) {
        wp_enqueue_style(
            'fishotel-about-fonts',
            'https://fonts.googleapis.com/css2?family=Lora:ital,wght@0,400;0,500;0,700;1,400;1,500&family=Playfair+Display:ital,wght@0,400;0,500;0,700;0,800;0,900;1,400;1,500;1,700&display=swap',
            [],
            null
        );
        wp_enqueue_style(
            'fishotel-about',
            FISHOTEL_THEME_URI . '/assets/css/about.css',
            [ 'fishotel-style', 'fishotel-about-fonts' ],
            fishotel_asset_version( 'assets/css/about.css' )
        );
    }
}
add_action( 'wp_enqueue_scripts', 'fishotel_enqueue_about_assets' );

/**
 * Gate for the admin_init page/taxonomy bootstraps.
 *
 * admin_init fires on every wp-admin, admin-post and admin-ajax request;
 * the seven bootstraps together cost ~45 small queries and re-create any
 * page Jeff trashed on purpose. Nothing they assert can drift between two
 * admin loads of the same theme build, so they only need to run ONCE per
 * FISHOTEL_THEME_VERSION (option fishotel_bootstrap_v, autoloaded = zero
 * extra queries on the skip path), and never on AJAX / cron / REST.
 *
 * The decision is memoised per request so every bootstrap on the same
 * admin_init sees the same answer; the version stamp is written at the
 * very end of that admin_init (see fishotel_mark_bootstraps_done), so a
 * fatal inside one bootstrap leaves the stamp unset and the next admin
 * load retries. after_switch_theme stays the forced re-run path — it
 * never consults this gate.
 *
 * @return bool True when the bootstraps should run on this request.
 */
function fishotel_should_run_bootstraps() {
    static $run = null;
    if ( null !== $run ) {
        return $run;
    }
    if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
        $run = false;
        return $run;
    }
    if ( (string) get_option( 'fishotel_bootstrap_v', '' ) === FISHOTEL_THEME_VERSION ) {
        $run = false;
        return $run;
    }
    $run = true;
    // Stamp after every bootstrap hooked to this admin_init has run.
    add_action( 'admin_init', 'fishotel_mark_bootstraps_done', PHP_INT_MAX );
    return $run;
}

/** Record that the bootstraps ran for the current theme version. */
function fishotel_mark_bootstraps_done() {
    update_option( 'fishotel_bootstrap_v', FISHOTEL_THEME_VERSION, true );
}

/**
 * Generic page bootstrap: ensure a page exists at $slug and is bound to
 * $template. Durable against the case where the page already existed on
 * the default template (the symptom we hit on Contacts and Newsletter).
 *
 * On admin_init it runs once per theme version (fishotel_should_run_bootstraps);
 * from after_switch_theme — or a direct call — it always runs, so
 * re-activating the theme remains the forced re-run path. Creates the page
 * as a Draft if it doesn't exist; reasserts the template meta if it does
 * but the binding is missing or wrong.
 */
function fishotel_bootstrap_template_page( $slug, $template, $title ) {
    if ( 'admin_init' === current_action() && ! fishotel_should_run_bootstraps() ) {
        return;
    }
    $page = get_page_by_path( $slug );
    if ( ! $page ) {
        $page_id = wp_insert_post( [
            'post_title'   => $title,
            'post_name'    => $slug,
            'post_status'  => 'draft',
            'post_type'    => 'page',
            'post_content' => '', // Body lives in FisHotel Settings / template parts.
        ] );
        if ( ! $page_id || is_wp_error( $page_id ) ) {
            return;
        }
        update_post_meta( $page_id, '_wp_page_template', $template );
        return;
    }
    $current = (string) get_post_meta( $page->ID, '_wp_page_template', true );
    if ( $current !== $template ) {
        update_post_meta( $page->ID, '_wp_page_template', $template );
    }
}

function fishotel_bootstrap_about_page()    { fishotel_bootstrap_template_page( 'about-us',  'page-about.php',     'About Us' ); }
function fishotel_bootstrap_contacts_page() { fishotel_bootstrap_template_page( 'contacts',  'page-contacts.php',  'Contacts' ); }
function fishotel_bootstrap_newsletter_page(){ fishotel_bootstrap_template_page( 'newsletter','page-newsletter.php','Newsletter' ); }
add_action( 'admin_init', 'fishotel_bootstrap_about_page' );
add_action( 'admin_init', 'fishotel_bootstrap_contacts_page' );
add_action( 'admin_init', 'fishotel_bootstrap_newsletter_page' );
// Forced re-run on theme (re)activation — bypasses the once-per-version gate.
add_action( 'after_switch_theme', 'fishotel_bootstrap_about_page' );
add_action( 'after_switch_theme', 'fishotel_bootstrap_contacts_page' );
add_action( 'after_switch_theme', 'fishotel_bootstrap_newsletter_page' );

// Live cart-count badge — WooCommerce swaps this fragment on AJAX add/remove,
// so the count in the header updates without a page reload.
add_filter( 'woocommerce_add_to_cart_fragments', function ( $fragments ) {
    $count = ( function_exists( 'WC' ) && WC()->cart ) ? WC()->cart->get_cart_contents_count() : 0;
    ob_start();
    ?>
    <span class="site-header__icon-count fishotel-cart-count" data-count="<?php echo esc_attr( $count ); ?>"><?php echo esc_html( $count ); ?></span>
    <?php
    $fragments['span.fishotel-cart-count'] = ob_get_clean();

    // Mobile drawer's "Cart (N)" — distinct class so it doesn't inherit
    // the desktop pill styling.
    $fragments['span.fishotel-drawer-cart-count'] = sprintf(
        '<span class="fishotel-drawer-cart-count">%d</span>',
        intval( $count )
    );

    return $fragments;
} );

// Override the browser-tab title for the Medication Dosing calculator page
// so it matches the on-page heading. The post itself is still titled
// "Quarantine Help" in WP admin (used elsewhere); we only swap the
// document title for this template.
add_filter( 'document_title_parts', function ( $parts ) {
	if ( is_page_template( 'page-quarantine-help.php' ) ) {
		$parts['title'] = 'Medication Dosing';
	}
	return $parts;
} );

// Normalize "Contacts" → "Contact" in nav menu items so the label matches the
// page heading without forcing an admin menu edit. Preserves casing so a
// "CONTACTS" item becomes "CONTACT" and "Contacts" becomes "Contact".
add_filter( 'wp_nav_menu_objects', function ( $items ) {
	foreach ( $items as $item ) {
		if ( ! isset( $item->title ) ) continue;
		if ( $item->title === 'CONTACTS' ) {
			$item->title = 'CONTACT';
		} elseif ( $item->title === 'Contacts' ) {
			$item->title = 'Contact';
		}
	}
	return $items;
} );

// Homepage bubble animation
function fishotel_hero_inline_js() {
    if ( is_front_page() ) : ?>
    <script>
    (function(){
        var c = document.getElementById('fh-bubbles');
        if (!c) return;
        for (var i=0;i<16;i++){
            var b=document.createElement('div');
            var s=Math.random()*40+8;
            b.style.cssText='position:absolute;bottom:-20px;border-radius:50%;width:'+s+'px;height:'+s+'px;background:rgba(74,157,184,0.12);border:1px solid rgba(74,157,184,0.15);left:'+Math.random()*100+'%;animation:fh-rise '+(Math.random()*12+8)+'s linear '+(Math.random()*10)+'s infinite;';
            c.appendChild(b);
        }
        if(!document.getElementById('fh-bubble-style')){
            var style=document.createElement('style');
            style.id='fh-bubble-style';
            style.textContent='@keyframes fh-rise{0%{transform:translateY(0) scale(1);opacity:0}10%{opacity:1}90%{opacity:.3}100%{transform:translateY(-110vh) scale(.4);opacity:0}}';
            document.head.appendChild(style);
        }
    })();
    </script>
    <?php endif;
}
add_action('wp_footer', 'fishotel_hero_inline_js');
