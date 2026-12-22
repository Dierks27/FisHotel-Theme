# FisHotel Theme

Custom WordPress + WooCommerce theme for [fishotel.com](https://fishotel.com)

## Design System

| Token | Value | Notes |
|-------|-------|-------|
| Base background | `#252525` | The exact grey |
| Dark background | `#1c1c1c` | Sections, header |
| Gold accent | `#c9963a` | Primary accent |
| Gold light | `#deb96a` | Headings, prices |
| Font — UI | Montserrat | All UI text |
| Font — Display | Roboto Slab | Headings, prices |

## File Structure

```
fishotel-theme/
├── style.css              Theme declaration
├── functions.php          Theme setup, WooCommerce support, asset loading, module includes
├── index.php              Fallback template
├── header.php / footer.php  Site nav (centered logo, split left/right links) + 4-column footer
├── front-page.php         Homepage
├── archive-product.php    Shop + category grid (Load More, Coming Soon cards)
├── page-*.php             About, Contacts, FAQ, Newsletter, Quarantine Help (dosing calculator),
│                          QT Scheduler, Compatibility Guide, Bleach Calculator templates
├── inc/
│   ├── admin-settings.php     ★ FisHotel Theme admin pages (all editable copy + images)
│   ├── hotel-data.php         ★ Fish facts box + Staff notes box (product screen)
│   ├── product-facts.php      ★ Facts typed in the description: product-page text (plain, and with formatting + Fun Facts card), copy, old-style test
│   ├── product-layout.php     ★ Product page: which fact goes where, what is printed when a field is empty (v1.30.0; fish band v1.30.2, v1.31.1)
│   ├── care-notes.php         ★ Care notes by fish category: own text → category → site default, the settings table (v1.31.0)
│   ├── card-facts.php         ★ Shop card: "Grows to 8"" and "Reef safe" on a fish's card (v1.31.0)
│   ├── qt-record.php          ★ Fish page: real quarantine dates from the Clean Room's stored answer (v1.32.0)
│   ├── fish-notes.php         One-time list of fish whose Notes the product page showed (v1.28.0)
│   ├── admin-product-screen.php  Medication & food tab only on meds / foods
│   ├── hotel-journal.php      ★ Quarantine journal entries (repeatable)
│   ├── variation-display.php  ★ Visual variation buttons (replaces WC dropdowns)
│   ├── placeholder-library.php  Placeholder images for products without a photo
│   ├── tool-product-links.php   Calculator / QT Scheduler → product links (unused since v1.29.0)
│   ├── invoice-lines.php      ★ Invoice products → itemised fish lines at checkout, purchase lock, backfill
│   ├── theme-updater.php      Self-updater from the GitHub main branch
│   ├── us-dates.php           ★ How a date is written for a person: MM-DD-YY (stored dates stay YYYY-MM-DD)
│   ├── woocommerce.php        WooCommerce wrappers + hooks
│   ├── template-functions.php Helper functions
│   ├── calculator/            Medication Dosing Calculator data + wiring
│   ├── scheduler/             QT Scheduler wiring
│   ├── medication-store/      Medication / food store (EA sync, pricing, packing slip, checkout terms record — see disclaimer.php docblock)
│   ├── order-fulfillment/     Split fulfillment, shipments meta box (+ what each box cost: label, packing; local pickups;
│   │                          the box the Packing section picked, filled in), checkout reuse
│   ├── customer/              Self-serve delivery date, address propagation
│   └── email/                 Consolidated shipping email
├── parts/                 Compatibility Guide + Bleach Calculator template parts
├── template-parts/
│   └── product/fish-card.php
├── woocommerce/
│   ├── single-product.php
│   ├── cart/ · checkout/ · myaccount/ · loop/
├── assets/
│   ├── css/               main.css ★ design system, woocommerce.css, per-page sheets
│   └── js/                main.js, calculator/, scheduler/, per-page scripts
├── tests/                 Headless unit tests (`node tests/*.test.js`, `php tests/*-test.php`)
├── tools/                 One-off admin scripts (product field migration)
├── docs/                  Specs; docs/archive/ holds the original planning documents
├── vendor/                Composer deps (dompdf) — committed on purpose, see below
└── .github/workflows/     Lint (php -l / node --check) on push + PR
```

`vendor/` is intentionally committed: the site deploys by git pull on Cloudways with no
Composer step, so dompdf (used for the EA packing-slip PDF) has to ship in the repo.

## ★ FisHotel Custom Features

### The stock tag is a line under the picture (v1.37.0)
Files: `template-parts/product/fish-card.php`, `woocommerce/single-product.php` (related products),
`inc/template-functions.php` (`fishotel_stock_badge_label()`), `inc/coming-soon.php` (`fishotel_cs_render_card_badge()`),
`assets/css/main.css` (`.fh-fish-card__tag-line`, `.fh-fish-card__tag`), `assets/css/woocommerce.css`.
Tests: `php tests/card-tag-line-test.php`, `php tests/card-tags-contrast-test.php`.

- **What a visitor sees.** Nothing sits on a product's picture any more. "In Stock — Ready to Ship", "Only 3 left in
  stock", "Last one — Just 1 left", "Sold Out" and "Arriving Soon" are one quiet line right under the picture, above
  the name: a small dot and the words in small capitals, green, amber, soft red, grey or blue. The same on the shop
  and category pages, the front page's "Available Now", search, Load More, and the related products of a product page
  (which show "Arriving Soon" only, as before). When there is a tag, and which one, has not changed.
- **The words stay on one line.** A narrow card shows fewer words: "Ready to ship", "Only 3 left", "Last one", "Sold
  out". Both wordings are in the page and exactly one is shown; the other is `display: none`, so a screen reader reads
  one. The line itself is a CSS container: the long words show from 21em (189px) of room; the widest needs 183px. All
  tags change at the same width, so a row reads the same way. On a phone up to 480px wide the grid is one card across
  and the long words fit; the short ones show in narrow windows just above 480px and, on the front page and search,
  just above 768px. A browser without container queries shows the short words at every width.
- **Names line up.** Every card prints the line, tag or no tag, so a card without one keeps the space. When no card of
  a grid has a tag the line goes away (`:has()`; a browser without it keeps the space).
- **Colours.** At least 4.5:1 on the card's tile, at rest and under the mouse: green 5.1 / 4.5, amber 5.4 / 4.8, red
  5.4 / 4.9, grey 5.4 / 4.8, blue 5.3 / 4.8. Red (`#e58484`) and blue (`#56a8c2`) are a little lighter than before.
- **The words come from one place.** `fishotel_stock_badge_label()` gives `short` beside `state` and `text`; those two
  are unchanged, and the product page's own badge and `assets/js/main.js` still use `text`.
- Removed with it: the styles of the tags on the picture (`.fh-fish-card__stock`, `.fh-cs-badge`) and of two older ones
  nothing printed any more (`.fh-fish-card__status`, `.fh-fish-card__days`).

### My Account → Gift Cards: the cards you bought, and adding one by its code (v1.37.0)
Files: `inc/giftcards-account.php` (`fishotel_giftcard_is_buyer()`), `woocommerce/myaccount/giftcards.php`,
`inc/gift-card-checkout.php` (`fishotel_giftcard_code_tail()`), `assets/css/my-account.css`. Tests:
`php tests/giftcards-account-test.php`, `php tests/gift-card-notes-test.php`.

- **"Unclaimed Gift Cards"** lists the cards this account bought that nobody has added to a balance yet: the card's
  sender e-mail is the account's e-mail and the card's order was placed by the account. Each row has the full code,
  "Sent to …" and Redeem, as before. The Redeem link follows the same rule.
- **A card received by e-mail is added by its code**, in the "Redeem a Gift Card" form on the same page. The form says
  so: `Got a gift card by e-mail? Enter the code from that e-mail here and press Redeem.` Every account sees that line.
- **Staff notes and logs** name a gift card by the last four characters of its code (`…WXYZ`). The customer's own Gift
  Cards page shows codes in full.

### A shipping cost that waits for its tracking number (v1.36.2 — needs ShipTracker 1.10.2)
Files: `inc/order-fulfillment/class-fishotel-shipments-metabox.php` (`waiting_supported()`, `waiting_cost()`,
`render_waiting_cost()`, `render_waiting_use()`), `inc/order-fulfillment/templates/shipments-metabox.php`,
`inc/order-fulfillment/class-fishotel-ea-status.php` (`on_waiting_cost_saved()`, `on_tracking_added()`),
`assets/js/admin-shipments.js`, `assets/css/admin-shipments.css`. Tests: `php tests/shipments-waiting-render-test.php`,
`php tests/ea-auto-status-test.php`, `php tests/ea-listener-guard-test.php`, `php tests/ea-status-time-test.php`,
`node tests/admin-shipments-waiting.test.js`, `node tests/admin-shipments-waiting-answers.test.js`.

EverythingAquatic says what the shipping costs when the order is placed on its site; the tracking number comes days
later, and a backordered part follows with a tracking number of its own. ShipTracker 1.10.2 keeps that cost on the
order until a box takes it.

- **The row.** On an order with supplier lines it sits in "Items at EverythingAquatic", under the two bulk buttons:
  `Shipping EverythingAquatic charges for this order: $ [amount]  Bought through [label sources]  [Save]`, with
  `Saving marks the items above as Sent. The cost waits here until you add the tracking number.` The dropdown picks
  the saved label source called EverythingAquatic (any capitals or spaces) when there is one. On an order without
  supplier lines the same row is just above Add Shipment: `Shipping cost known before the tracking number: …` and
  `The cost waits here until you add the tracking number.` Once saved: `Waiting for a tracking number: $12.50 ·
  EverythingAquatic · saved 12-16-26` with **Change** and **Remove**. When a box has taken the cost the empty row is
  back, so the backordered rest can get its own. A combined order shows the row on itself; the cost is stored on the
  order whose screen it is. No empty row on a local pickup (ShipTracker's or the theme's own), on an order that went in
  another order's box, or where the box has no Add Shipment (every line went by letter). A cost that waits is always
  shown with **Change** and **Remove** wherever the box is drawn, those places included; the tick box and the card
  button below are printed only where the cost can go on a box (no local pickup, not in another order's box).
- **Sent by itself.** Saving a cost (ShipTracker's `fst_waiting_cost_saved`) makes every Not Sent supplier line of the
  order Sent, with the time — on a combined order, the supplier lines of its source orders. Sent and Confirmed lines
  keep their status and time; removing the cost changes no status.
- **Confirmed by itself.** Adding a tracking number (ShipTracker's `fst_tracking_added`) makes the supplier lines in
  that box Confirmed, with the time: with every line ticked all of them, with a backorder only the ones ticked; the
  rest stay Sent until their own tracking number. A line already Confirmed keeps its time. Statuses only move forward;
  removing a tracking number changes none, and any status can still be set by hand. The two listeners never throw at
  ShipTracker: a failure is written to WooCommerce's log (source `fishotel-ea-status`) and nothing is shown.
- **The age under a status** ("(2 minutes ago)") reads `_fishotel_ea_status_at` in the shop's time zone
  (`FisHotel_Shipments_Metabox::ea_status_time()`): it is stored with `current_time( 'mysql' )`, shop time, and was
  read as UTC before, so a status changed a moment ago said "(6 hours ago)" in Chicago. Stored values are unchanged.
- **Add Shipment, while a cost waits:** `This box is the one that cost $12.50 (EverythingAquatic)`. It starts ticked
  when a ticked line is a supplier line, when nothing is ticked yet, or when the order has no supplier lines; unticked
  when lines are ticked and none is a supplier line; once clicked it stays as the person left it. While ticked the
  form's own label cost and source show the waiting ones and cannot be changed, and the post carries
  `use_waiting_cost=1` and no label cost. Unticked, the form posts exactly what it did in 1.36.1.
- **A box with no label cost**, while a cost waits: `Use the waiting cost ($12.50)` (`fst_set_label_cost` with
  `use_waiting_cost=1` and `waiting_from_order_id` = the order whose cost the button names — on a combined order's card
  the combined order, so ShipTracker 1.10.2 moves that cost and no other). The line under the list ends with `$12.50 waiting for a tracking number`; the cost is in no
  total until a box has it.
- After each of these the page is drawn again, as after the box's other actions; a refusal shows ShipTracker's
  sentence and keeps what was typed. After an add that asked for the waiting cost ShipTracker's message (for example
  "The waiting shipping cost $12.50 is now on this box." or "No shipping cost was waiting any more: this box has no cost
  yet.") stays 4 seconds before the box is drawn again; it is shown as ShipTracker sends it.
- **Remove on a box that took the waiting cost:** ShipTracker 1.10.2 puts the box's cost back on the order ("Tracking
  removed. Its shipping cost $12.50 (EverythingAquatic) waits for a tracking number again.") or, when another cost
  already waits, says it went with the box. That message stays 4 seconds next to Remove, then the box is drawn again
  and the row shows the cost waiting. Lines already Sent or Confirmed keep their status (statuses only move forward;
  set them by hand if needed). With ShipTracker 1.10.1, or a plain removal, Remove draws the box again at once as before.
- **With an older ShipTracker** (no `FST_Order::set_waiting_cost()`) none of this is printed and the box is, to the
  character, the box of 1.36.1 (`tests/shipments-waiting-render-test.php` holds the sha256 of 1.36.1's output and, with
  `FISHOTEL_THEME_BASE=<a copy of 1.36.1>` or where git has commit db329974774d, compares with it).

DOM for tests: the row `.fhsm-waiting` (`data-place` `ea` / `plain`, `data-cost`, `data-source`), `#fhsm-waiting-cost`,
`#fhsm-waiting-source`, `.fhsm-waiting-save`, `.fhsm-waiting-text`, `.fhsm-waiting-change` (controls
`#fhsm-waiting-form`), `.fhsm-waiting-remove`, `.fhsm-waiting-message`; Add Shipment's `#fhsm-use-waiting` (`data-cost`,
`data-source`, `data-has-ea`) and `data-ea="1"` on the supplier lines' tick boxes; a box card's
`.fhsm-use-waiting-cost` (`data-shipment-id`, `data-waiting-order-id`) with `.fhsm-cost-waiting-message`; the
summary's `.fhsm-cost-waiting-total`; Remove's answer `.fhsm-remove-message`.

### The desktop header: links next to the logo (v1.36.1 — layout A)
Files: `assets/css/main.css` ("Header layout A (1.36.1)" after NAV FIXES, and two dropdown rules in NAV DROPDOWNS),
`assets/js/main.js` (`navPanelPlace()` and the placement after it). Tests: `tests/header-layout-test.php`,
`tests/header-panel-place.test.js`, `tests/header-layout-browser.test.js` (skipped where Playwright is not installed).

- **What changed.** On desktop (769px and wider) the left menu's links end next to the logo and the right menu's links
  begin next to it, the same distance on both sides (the header grid's 40px gap; 86 / 86px to the logo mark at 1240px
  with four links left and three right, where it was 237 / 123px). The links keep their 32px spacing. The free space
  goes to the outer side: before the first left link, and between the last right link and the account / cart icons.
  The icons stay at the far right and keep their own 20px, so the space before them is never smaller than before.
  It is the theme's normal header: no setting and no body class. The trial classes `fh-nav-hug`, `fh-nav-spread` and
  `fh-nav-justify` are not part of the theme.
- **Dropdowns.** The link next to the logo opens its panel away from the logo: the last link shown on the left (a 5th
  link is still hidden) opens to the left, the first link on the right opens to the right. Any other panel that would
  still cover the logo or its tagline, or leave the window, is moved just before it opens (mouse or keyboard) by
  `navPanelPlace()`: lined up with its link where it fits, else as close to it as the room allows, and in a very
  narrow window made as narrow as the room (never under 140px; its links then wrap). Plain DOM, no jQuery, desktop
  widths only.
- **Scrolled header at 769–1100px.** The tagline is hidden there, so the logo box is only as wide as the logo picture.
  When the header shrinks on scroll the picture keeps its 60px place and is drawn at 45px, so the links next to it do
  not slide sideways (as in 1.36.0, the links never move on scroll).
- **Unchanged:** the phone / tablet drawer (pixel for pixel at 390 and 768px), the scrolled header's behaviour, the
  admin bar and announcement bar offsets, the cart count, keyboard order, hover and focus colours.

### Gift cards stay out of combined boxes (v1.36.0 — Batch Manager 10.41 leaves them off the pick list)
One rule, `fishotel_line_ships_in_box()` in `inc/order-fulfillment/reorder-helpers.php`: a gift card (product meta `_gift_card` = `yes`),
a product with the Virtual tick, or a line marked N/A has nothing to put in a box (a customer's invoice always ships). An order of only such
lines is never offered "ships with your order", $0.00 shipping or the box's day, is never combined after paying, is not listed by Scan
Combinable, and Combine / Force combine refuse it with one plain line. An order with fish and a gift card joins as before, but only its
shippable lines are copied onto the box and counted in its total; the gift card stays on the customer's order. Boxes made earlier are not
changed: open boxes that hold a gift card are listed (read only, with the steps to fix one by hand) on Scan Combinable and on the box's own
Fulfillment panel. A gift card sold with choices is known by its parent product's flag. In the box's Add Shipment form the gift card line says
it is not in the box, needs no fish bag, and goes with its order's tracking number when a line of that order is ticked (ShipTracker marks an
order Shipped only when every line is in a shipment); the customer's "combined box shipped" e-mail lists only what is in the box. A box made
earlier keeps counting its copied gift card in its total. Tests: `tests/gift-cards-out-of-boxes-test.php`,
`tests/shipments-gift-card-render-test.php`, `tests/admin-shipments-not-shipped.test.js`.

### An order joins an open order or combined box only while the box is open to it (v1.36.0 — needs Batch Manager 10.41)
Files: `inc/order-fulfillment/reorder-helpers.php` (`fishotel_open_order_takes_new_order()`), `class-fishotel-reorder-checkout-lock.php`,
`class-fishotel-checkout-reuse.php`, `class-fishotel-fulfillment.php`. Tests: `tests/fish-notice-join-test.php`, `tests/combined-box-join-test.php`.

- **The rule** (it lives in Batch Manager, `FisHotel_Delivery_Rules::FISH_NOTICE_HOURS`, and the theme asks
  `fishotel_delivery_day_open_to()`): **a fish order cannot ship on the day it is placed**. An order may join a box
  only until 00:00 on the box's ship day (the day before the delivery day), in the shop's time zone: placed Monday, it
  may join a box that ships Tuesday; placed Tuesday, it may not. The same for an order without live fish. (Batch
  Manager's two filters can set a stricter notice for fish; then the staff note names the hours.) A box whose
  delivery day has passed takes nothing.
- **Asked everywhere a new order is put with an open one:** the checkout's card and the delivery day it hands to the
  order form, the $0.00 shipping line and the "Shipping combined" notice, the address and "rides with" mark saved
  on the order, the combining after payment (also for an order set to Processing later and a paid invoice), and the
  day the pay page takes from the customer's other open orders. Staff combining by hand (Combine Orders, Force
  combine, Scan Combinable) is never asked.
- **When the box is closed:** the customer gets the ordinary list of delivery days and ordinary shipping, and one line:
  "Your order #1234 ships too soon to add to, so this order ships on its own." If another open order of theirs is
  still open to it, that one is offered instead. After payment the order is not put in the box; staff get one private
  note naming the order (and box) and saying how to combine by hand if there is still time.
  A box whose delivery day has already passed gets "Your order #1234 can no longer be added to, so this order ships on its own."
- **A page drawn before the cut-off, Place order pressed after it:** the card posts the open order it named
  (`fishotel_joins_order`); when that order no longer takes this one, the order is refused with one plain line and the
  checkout is drawn again (ordinary days and shipping) before anything is charged.
- A combined box's own day counts; a box with no day of its own counts from the open order's day.
- Unchanged: a box that ships on a later day is joined as before; a visitor who is not logged in is offered nothing.
  With a Batch Manager older than 10.41 only the start of the ship day closes a box. Install theme 1.36.0 and
  Batch Manager 10.41 together.
- `tests/fish-notice-join-test.php` also runs on Batch Manager's real rule when `FISHOTEL_BATCH_DIR` names a Batch
  Manager folder (e.g. `FISHOTEL_BATCH_DIR=../fishotel-batch-manager php tests/fish-notice-join-test.php`).

### Theme home opens every theme page (v1.36.0 — for the FisHotel Misc "One FisHotel menu")
File: `inc/admin-settings.php` (`render_dashboard`). Test: `tests/theme-home-cards-test.php`.
This section only touches the card page.

- **Why.** The FisHotel Misc plugin's "One FisHotel menu" section (off until the owner switches
  it on) hides the FisHotel Theme top menu and gives the theme one entry, "FisHotel Theme
  (website look)", which opens Theme home (`admin.php?page=fishotel-theme`). The theme's other
  pages are reached from Theme home's cards. Until now the grid had no card for **Cart Page**
  or **Checkout Page**, so with the menu on those two pages could only be opened by typing
  their address.
- **What changed.** Two cards, in the sidebar's order right after Product Page: *Cart Page*
  ("Cart hero, empty-cart card and the five cart presets") and *Checkout Page* ("Checkout hero,
  card headings (DELIVERY DATE & NOTES over the delivery date) and the Place Order button
  wording"). The line under the "FisHotel Theme" heading now starts "The website look:", the
  words the menu entry uses. Nothing else: no page, slug, capability, menu entry or setting
  changed, and the theme's own menu is exactly as before while the Misc section is off.
- **Tested** by rendering the real Theme home through stand-ins: every page in
  `FisHotel_Admin_Settings::pages()` but Theme home has exactly one card, linking to its own
  address, in the sidebar's order, titled with the page's own title; the heading and the
  "website look" words; refused to someone who may not manage options.
- Still without a card (they have their own entries in the Misc menu, and their own places in
  this theme's menu): Medication Store (`fishotel-medication-store`) and Scan Combinable
  (`fishotel-scan-combinable`).
- **No "release" in anything the theme prints** (staff or customer). Three staff lines still had
  it and now read: a fulfillment order's Combine box "This is a fulfillment order. To put its
  orders back on their own, press Delete Fulfillment in the Fulfillment box."; the gift-card
  safeguard's order note "… before taking the order off hold."; the compatibility report "… in
  the next matrix update." Only the words changed. Test: `tests/release-words-test.php` reads
  every printed string of the theme's PHP files (not comments, not the stored answer word
  `released` that FisHotel Tools sends).

### Your own fish's quarantine days on your invoice: Received · Finished QT · From (v1.35.0 — needs FisHotel Misc 0.46.30, built against 0.46.28; follows its switch)
Files: `inc/invoice-qt-dates.php` (rewritten), `inc/invoice-lines.php` (`raw_fish_rows()`, `raw_rows()`),
`woocommerce/checkout/review-order.php` (the list row; the cart pill's word), `woocommerce/cart/cart.php`
(the cart pill's word), `woocommerce/single-product.php` (the pills' span attributes),
`inc/qt-record.php` and `inc/coming-soon.php` (the fish page's words), `assets/css/woocommerce.css`,
`functions.php`, `style.css`. Tests: `tests/invoice-qt-dates-test.php` (rewritten),
`tests/qt-record-test.php` (the new words), `tests/qt-words-copy-test.php`, `tests/phone-width-test.php`
(one check narrowed to the cart's own grids).

Customers who pre-bought a fish look at their invoice, not the shop. The owner: "Customer should see
the Received Date - Finished QT Date - And the Release Date - Just that simple... Also the location
of origin if we can", and "Released" alone "could be so many things". Then, on a row of three days:
"we change that 'Ready to Ship' to simply 'Finished QT'. Then we will only have two dates - will be a
bit less crowded... and it will give me a bit of wiggle room on the backend for times when they don't
come out right on time", and on the mock-up: "Yes switch to that - keep the origin". So under each
fish line of an invoice there is **one row of small calm capsules** with **that customer's own
fish's** days, in this order, always the same names and **always the same look**:

`Received 11-10` `Finished QT 12-08` `From Invented Isle`

**Two words for customers, three days for staff.** Staff screens (Misc, Systems) keep three days:
Received · Finished QT (the day the group moved from the Spa into the Clean Room) · Ready to ship. A
customer reads only two, and **the customer's "Finished QT" is the group's ready-to-ship day**. The
real Clean Room day, and its planned day, never reach a customer page: not in text, a title, a
screen-reader text, an attribute, JSON or the fish page. Misc (0.46.30, after the owner's "wiggle room"
decision) no longer even hands them to the theme; test section 15 still marks them in an older Misc's
answer and scans every place.

| Capsule | The day | A day still to come |
|---|---|---|
| Received | the day the group's fish arrived (check-in) | — |
| Finished QT | the day the fish may ship (the Clean Room's "Goes on sale", by the fish page's strict rule; Misc's `ready`) | the planned ready day: the group's set day, else the suggested one (Misc's `ready_planned`) |
| From | where the fish came from: the fish order's Origin (Misc; only when it has one and the Clean Room setting "Show where fish came from (origin) to customers" is on; it lives under Systems → Settings in Misc) | — |

A shipped line shows the ready day it shipped with (Misc keeps the days as they stood on the day its
fish went). Once the order has left (shipped or completed), a line shows only a ready day its fish reached;
a planned one is left out, Received and From stay (`left_line()`; the review found "Finished QT 12-18"
under a fish shipped from the Spa on 12-03). No Finished QT day is ever before the first Received day: the theme drops an answer that
has one. Misc no longer sends the Clean Room day. An answer from an older Misc that still carries it
(`finished_qt` and `finished_qt_planned`, both) is accepted during the update, and `clean()` throws
those two keys away unread, so an odd one can never hide a line either.

- **No "In QT" capsule, no lighter, dashed or greyed style, no tick that only some get.** The owner,
  on a plan that did that: "No - just put all of the ones that we discussed on there. Don't even
  change it. It will simply leave a hole of info that I want the client to have." A planned day
  looks exactly like a day that came; only the title (on hover) and the screen-reader text say
  "Finished QT 12-08-26 (planned)". A planned day already past is still shown as Misc gives it.
- **A line over two or more groups:** `Received 10-25 & 11-03` (each day; three: `10-20, 10-25 &
  11-07`), Finished QT the latest ready day (Misc), the places distinct: `From A & B`, then `From A,
  B +1`, in the order the groups were received. No ready day from Misc at all: the Finished QT
  capsule is left out (never the Clean Room day in its place). No group or no check-in day: no
  capsules (as before).
- **No "Ready to ship", "release", "cleared" or "checked in" in anything a customer reads**: not on
  a capsule, a title or screen-reader text, nor in the fish page's quarantine box (`Received
  10-30-26` / `Finished QT 11-27-26`, `Received on different days`, `All finished QT by …`, `Every
  size finished QT by …`; the day is the stored sale day, as before), the Coming Soon panel in its
  observation week (`Finished QT` over the moment the fish is ready, `N available when ready`,
  `Notify Me When Ready`; it turns to this on the day Misc says the fish is in observation, so a fish
  late in the Spa keeps `Arriving Soon` until it moves — left as it is for the owner to decide, the
  theme cannot tell it apart without Misc), the Coming Soon panel outside that week (`N available when ready`, was `N
  available at release`) or the cart pill — words only, no layout change, no other day. The tests
  scan all of them.
- **The cart and checkout pill** (`FisHotel_QT_Record::cart_pill()`): `Finished QT` while Misc shows
  the quarantine dates (`fishotel_cleanroom_dates_shown()`, Misc 0.46.28), never on a sticker
  giveaway line; with the dates switched off, or an older Misc, exactly as before: `QT Complete` on
  every quarantined-fish line.
- **Dates are MM-DD**, with "-YY" added only when the year is not this one ("01-05-27" seen in
  December); the title keeps the full MM-DD-YY.
- **Colours**: one look for every capsule — the label `#c2bab0`, the day `#ece4d6` on a 5% white tint
  with a soft gold edge; each at least 5.2:1 even over `#383838` (the test works it out). 11px,
  weight 500, 16px line.
- **Wrapping:** a capsule has two parts, the label and the day; the label and each date never break,
  so a date never splits at its dashes. The row wraps between capsules; in a cell too narrow for one
  capsule it wraps between its two parts, and the words of a long place wrap inside their capsule
  (found on the walk at 390px: "Invented Isle & Lagoon Reef" ran out of its capsule). In the order
  tables the capsules never make the product column wider (`contain: inline-size`), so on a wide
  screen the price column stays where it is with no dates. On a phone (767px and less) an order table
  that holds capsules gives its price column only the room its price needs (`:has(.fh-inv-qt-pills)`),
  so the capsules keep one line on My Account as on the approved mock-up; with no capsules the table is
  as before. In the checkout and cart lists each name has its row of capsules
  under it. Nothing scrolls sideways.
- On an invoice written with `<br>` lines, the `<br>` right after the capsules is hidden.

**Where it shows (web pages only).**
- The invoice's own page: a row of capsules under each fish line of its description, whether the lines are a
  list, lines split by `<br>`, or paragraphs. The k-th fish line pairs with the k-th fish row of the
  invoice's lines, and only when the names agree. A hand-made invoice (no lines from the Invoices
  section) shows dates only after payment, once the Clean Room has placed the fish. Once an invoice
  is bought, Misc answers its page from the order, so the owner's picks and splits show there exactly
  as on the order page.
- Page cache: an invoice page, while the switch is on with Misc 0.46.28, sends `nocache_headers()`
  and defines `DONOTCACHEPAGE` (template_redirect), so Breeze or Varnish does not keep yesterday's
  planned day. Not provable on a copy without a page cache: the owner's cache check covers it.
- The checkout: when any fish of an invoice has dates, the invoice's "Includes:" comma list leaves
  the narrow item column and its lines are printed one per row in the full-width row under the
  invoice (`tr.fh-statement-item__qt`): each name, then its row of capsules under it. A fish with no
  dates has none; credits and notes are lines of their own. No "Quarantine dates" heading. With no dates, the checkout is exactly as in 1.34.0.
- The cart page: the same list in place of the "Includes" row. Never in the mini-cart or the cart
  fragments (kept in the browser, they would go stale).
- Order received and the My Account order view (and the order's pay page): the capsules under the
  fish name and quantity (`woocommerce_order_item_meta_end`, on those pages only). An invoice kept as
  one order line lists each dated fish with its capsules.
- **Not in customer e-mails (HTML or plain text) and not on the PDF invoice**, whatever sends them
  (a page, a scheduled run, wp-admin): the owner did not want dates there — and no origin either. The PDF hook is gone and
  the e-mails ask Misc nothing; both read exactly as before 1.34.0.
- Unchanged: the packing slip, the wp-admin order screen, ShipTracker e-mails, a combined-box
  fulfillment copy (never asked), ordinary shop orders (their fish were bought on the fish page).

**Where the days come from.** The FisHotel Misc plugin (0.46.28) answers per line, from the Clean
Room group(s) that line itself is reserved in, or, before that, the group the invoice was built from
in Misc's Invoices section: `fishotel_cleanroom_order_dates( order id )` (keys `"<item id>"`, or
`"<item id>:<n>"` for a fish row of an invoice kept as one line) and
`fishotel_cleanroom_invoice_dates( invoice product id )` (keys `"<n>"`, the row's raw index in the
invoice's `_fh_invoice_lines`, as `FisHotel_Invoice_Lines::raw_fish_rows()` gives it). The theme asks
once per order or invoice per page, checks each answer (exactly `name, state, checked_in, ready,
ready_planned, origin` — an older Misc's two Clean Room keys, both or neither, are dropped unread; real dates; no check-in and no day
that came after today; a day never both came and planned; the answer's name equal to the line's
name; a ready day that came never before the last check-in, a planned one never before the first; the origin a
list of plain words, cut as Misc cuts it — at a word with "…", at most 40 characters — so a place Misc
already cut is printed as it came) and prints nothing on any doubt. It does not look
products up by name or read the fish-page answer (`FisHotel_QT_Record::answer()`), which only knows
fish nobody holds: that is why 1.34.0 was parked. Days are worked out at each page view, so a swapped
fish, an edited date or a group cleared shows at once. Only dates, the two names, "From" and the
place are shown: never a group, tank, batch, supplier, order ref, count or cost, never the Clean Room
day, and never anyone else's fish.

**The switch.** Misc's "Show real quarantine dates on fish pages" (Systems → Settings; the page was called Clean Room before Misc 0.46.30). Off (as on
the live site): Misc answers null and runs no query, and nothing new appears anywhere, with no page
header changed. Misc 0.46.27 or older (the two functions missing): nothing, nothing looked up. The
filter `fishotel_invoice_qt_dates` defaults to on and stays as an emergency off switch
(`add_filter( 'fishotel_invoice_qt_dates', '__return_false' );`).

**The theme's older copy says the same two words** (test: `tests/qt-words-copy-test.php`). Text
written in the theme's files that still said "checked in", "cleared", "release" or "ready to ship"
about a fish now reads: the footer line `Every fish received, observed, treated, and finished QT
before it ever reaches your tank.` (medication pages: `Every fish received and observed before it
ever reaches your tank.`, still with no treatment word — "QT" is one there); the Hotel Journal entry type `Finished QT`
(was `Cleared`; its stored type `cleared` and green style are unchanged); the cart card's eyebrow `Items`
over `Price · Qty · Total` (was `Checked In`; not a second `Your Reservations` under the page title); the home page's first stage `Received` (was `Check-In`) and its
"it ships only once it has finished QT"; the QT Scheduler's last marker `End QT — quarantine
finished.`; and these defaults, which show only where the owner never saved their own text: the first
quarantine stage `Received` ("… before any fish goes in."), the empty cart's `No fish in your cart
yet.`, the trust strip's `from the day they arrive to the day they ship`, the My Account dashboard's
`Everything for your stay, in one place.`. In wp-admin: the protocol lines' description `These two
lines show on a fish page when Systems has no quarantine dates for that fish. When it has them,
customers see Received and Finished QT instead; Finished QT is the day the fish is ready to ship, not
the day it moved into the Clean Room.` and the Coming Soon
images' `until its Coming Soon countdown ends`. Text the owner saved in Theme Settings or wrote in a
page is not changed. (1.36.0 also takes "release" out of the three staff lines that still had it; see
the 1.36.0 section.)

### An open order is used at the checkout only for the logged-in customer (v1.34.1 — Batch Manager 10.40.1)
Files: `inc/order-fulfillment/reorder-helpers.php`, `class-fishotel-reorder-checkout-lock.php`,
`class-fishotel-checkout-reuse.php`, `class-fishotel-fulfillment.php`, `inc/login-first.php` (new),
`woocommerce/checkout/form-checkout.php`, `woocommerce/myaccount/form-login.php`,
`assets/css/woocommerce.css`, `functions.php`.
Tests: `tests/open-order-login-test.php`, `tests/login-first-line-test.php` (and
`tests/pickup-open-orders-test.php`, whose shoppers are now logged in).

The rule: **an e-mail address typed into a form proves nothing.** Everything the checkout does
with a customer's open order — the card "We are using the shipping address and delivery date from
your existing order #…", the filled-in shipping boxes, "Shipping combined", the $0 "Piggybacking
on order #…" line, the inherited delivery day (Batch plugin), the address and the "rides with"
mark on the new order — happens for **the logged-in customer who owns that order, and nobody else**.

- **One answer, one place.** `fishotel_reorder_customer_id()` is the account id of the logged-in
  customer, 0 for a visitor who is not logged in. `fishotel_open_order_candidates()` (and so
  `fishotel_get_open_unshipped_order_for_customer()` / `…orders_for_customer()`) answers for an
  account id only: asked with an e-mail address it finds nothing, whoever asks. The lock
  (`anchor_order()`), the $0 rule (`reuse_state()`), the Batch plugin's delivery-day lock and the
  Misc plugin's sticker letter all read through these, so the classic checkout, its refreshes and
  WooCommerce's Store API all get the same answer.
- **A logged-in customer with their own open order: nothing changed.** Same card, same $0 line,
  same day, same combined box after payment.
- **An order paid without logging in stays its own order.** `maybe_auto_create()` never puts it
  in a box with another order by itself. When open orders carry its e-mail it
  writes one note **only staff can read** (never sent to the customer): which open order, same or
  different shipping address, and how to combine by hand when it really is the same customer —
  open the open order, **Combine Orders** box, search for the new order, **Combine**; the
  combined box takes the earlier delivery day, and its "Shipping refund pending" box offers the
  refund of the second shipping charge.
  **Scan Combinable** lists such a pair too when both orders were placed without an account and
  both are Processing (it groups account orders by account and the rest by e-mail), and the note
  says so only then. An order whose open partner ships to another address still gets the yellow
  "auto-combine skipped" box with its buttons. The same note is written on **an account's order**
  whose e-mail is also on an open order that does not belong to that account (a customer who made
  an account after ordering without one). An open order that holds only a billing address is
  compared by that address. An order from before this version that the checkout of the time gave
  $0.00 shipping and the open order's address gets a note that says so ("Check both"). Nothing is
  noted for a pickup, or when the other order's box has left.
- **"Log in first".** Every visitor who is not logged in reads one line above the checkout form,
  the same words for everybody: *Already have an open order with us? Log in first and this
  order ships in the same box.* (`fishotel_login_first_line()`; it reads no order and no session.)
  The link goes to My Account with `?redirect_to=<the page>`; `form-login.php` hands an address
  on this site (`fishotel_login_return_url()`, `wp_validate_redirect`) to WooCommerce as its own
  `redirect` field, so the customer lands back on the checkout. (WooCommerce 11 prints such a
  field for `redirect_to` by itself; the theme's own does not depend on that, and either way
  WooCommerce checks the address again before it sends the customer anywhere — another site ends
  on My Account.) A customer's invoice page prints the same line above its button, coming back
  to the invoice.
- **The order form is printed for every visitor**, whatever WooCommerce's two account settings
  say (guest checkout, "create an account during checkout") — as before 1.34.1. With both off,
  WooCommerce itself makes the account when the order is placed. The rules above do not depend
  on those settings (`tests/login-first-line-test.php`).

What a returning customer who is not logged in gets: the line, the ordinary form, shipping at its
price, their own choice of delivery day, their own order. Logging in first gives them the combined
box as before. If they do not, staff see the note on the new order and combine by hand.

### The tracking look-up answers for the order's own customer (v1.34.1)
File: `inc/tracking-lookup-guard.php`. Test: `tests/tracking-lookup-guard-test.php`.

The ShipTracker plugin has a look-up by order number and e-mail address
(`POST /wp-json/fst/v1/track`). No page of the shop uses it: customers see their tracking under
My Account → Orders and in the shop's e-mails. The theme makes it follow the shop's rule
(`rest_request_before_callbacks`): a visitor who is not logged in gets "Please log in to your
account to see the tracking of your order. It is under My Account → Orders." — the same answer
whatever was sent; a logged-in customer gets ShipTracker's answer for their own order and "No
matching order found" for anything else; staff (`edit_shop_orders`) as before. ShipTracker itself
and its other routes are not changed. To leave the look-up as ShipTracker ships it:
`define( 'FISHOTEL_TRACK_LOOKUP_OPEN', true );` in `wp-config.php`.

### An unpaid order whose delivery day has passed (v1.34.1 — Batch Manager 10.40.1)
Files: `inc/customer/shipping-days-helper.php` (`fishotel_unpaid_order_day_line()`),
`woocommerce/myaccount/view-order.php`. Test: `tests/unpaid-order-day-line-test.php`.

An order that was placed but not paid keeps the delivery day picked at the checkout. When the
customer pays it later (My Account → the order → Pay), the **Batch plugin's pay page** (10.40.1,
`FisHotel_Pay_Day`) now gives it a new day before the payment is taken: the customer picks one
("The delivery day on this order, …, has passed. Please pick a new one."), or — when they are
logged in and have another open order to the same address whose day the shop's notice still
allows — the order takes that order's day, the day
`FisHotel_Fulfillment::day_for_next_order()` gives, because the paid order is packed with it.

The theme's part is one line. The order's page in My Account used to show the passed day under
"Your Reserved Delivery Date" with "Date changes are no longer available for this order". For an
order that still waits for its payment, whose own day is before today (the shop's calendar day),
it now reads: **"This day has passed. You will get a new delivery day when you pay."** For a day
that has not passed but that the pay page will ask to replace (`FisHotel_Pay_Day::state()`), it
reads **"This day is no longer available. You will get a new delivery day when you pay."** Nothing
changes for a paid order, a day that is still good, an order with no day, or next to a Batch
plugin older than 10.40.1 (which does not ask on the pay page, so nothing is promised).

### A logged-in customer's next order joins their open combined box (v1.34.1 — Batch Manager 10.40.1)
Files: `inc/order-fulfillment/class-fishotel-fulfillment.php`, `reorder-helpers.php`,
`class-fishotel-reorder-checkout-lock.php`, `class-fishotel-checkout-reuse.php`.
Tests: `tests/combined-box-join-test.php` (second, third and fourth order and every case below),
`tests/invoice-box-join-test.php` (an invoice paid while a box is open),
`tests/combined-box-rules-test.php` (days that differ, once per order, one order named on the page,
who shares a box, two payments at once, combining switched off), `tests/combined-box-leave-test.php`
(a cancelled or refunded order and the box's shipping charge, an unpaid On hold order),
`tests/same-email-note-test.php` (the staff note); all walk the real files
through `tests/lib/checkout-stubs.php`: what the checkout **tells** the customer, the order it
**saves**, the payment hook.

The promise the checkout makes to a logged-in customer with an open order — "ships with your open
order #…", no shipping charge, the same delivery day — now holds for every order, not only the
second.

- **One box.** A logged-in customer's open orders to one address share one combined box.
  `FisHotel_Fulfillment::maybe_auto_create()` asks `join_plan()`: when one of those orders is
  already in a combined box that can still take an order, the paid order **joins that box** (the
  third order, the fourth, an invoice); only when none is in a box is a new one made, as before.
  An open order of theirs to the same address that is still on its own goes into that box at the
  same moment, when its delivery day is the box's day.
- **A box keeps the day its customer was told.** An order whose own delivery day is another day
  that can still happen (an old unpaid order paid later, the checkout lock switched off) is **not**
  put in a box by itself, and no box is moved to it (`fishotel_days_agree()`). It stays its own
  order; staff get one note only they can read with both days, and the yellow box on the order
  screen ("Not combined by itself — the delivery days differ") with **Force combine anyway**
  (the box then takes the earlier day: tell the customer first) and **Dismiss flag**. A day that
  has passed, no day, or text that is not a date is no promise and gives way.
- **One order named on the page.** The card looks past an open order that can take no more (every
  line packed, its box gone) exactly as the $0 rule and the payment step do, and it names the
  order the shipping line names.
- **Once per order.** An order the checkout said combines is put in a box by itself when it is
  paid or first turns Processing (`_fishotel_join_looked`). If staff delete the box or take the
  order out, a later status change does not box it again.
- **One payment at a time** builds or joins a box for a customer (`take_customer_lock()`: the
  database's own named lock, ten seconds at most; without it the step goes on as before).
- **A cancelled order leaves its open box** (`source_cancelled()` on
  `woocommerce_order_status_cancelled`): its lines leave the box's list and it is no longer one of
  the box's orders, so it is not packed, gets no tracking number and its customer is not told it
  shipped. A box left empty is closed as Cancelled. If part of it was already marked shipped or refunded, or
  the box has shipped, nothing is changed and an open box gets a note asking staff to look.
- **Whose shipping charge is the box's.** A cancelled, refunded or failed order's charge is not
  (`duplicate_shipping_sources()`), so "Shipping refund pending" never offers a live order's
  charge because of it. When the order that carried the charge is cancelled or refunded and no
  live order in the box has shipping paid, the box gets one staff note: "No shipping is paid on
  this box now … What to do …".
- **An order that is On hold and not paid yet** (no payment date) is pointed out on the box it
  goes into, once: "do not pack its items until it is paid".
- **A box that takes no more orders is never promised.** `fishotel_box_takes_orders()`: the box
  exists, its status is still Fulfillment (not Shipped, Completed, Cancelled), not every line is
  marked shipped, no shipment covers it. `fishotel_open_order_is_unshipped()` asks it for an order
  that is in a box — and the checkout (card, forced address, "Shipping combined", the $0 line, the
  inherited day, the "rides with" mark) and the payment hook both ask that one function. So when
  the box has shipped or is fully packed: no card, shipping at its price, the customer's own
  choice of day, and the paid order joins nothing.
- **One delivery day.** `FisHotel_Reorder_Checkout_Lock::inherited_delivery_day()` is the day the
  box will keep once the new order has joined it (`FisHotel_Fulfillment::day_for_next_order()`).
  The card shows it and the Batch plugin hands it to the order form (hidden day field, both
  validators), so the day on the card, in the confirmation e-mail and on the box are one day.
  **A day that has passed is never handed over and never kept when a real day was chosen**
  (`fishotel_day_a_box_keeps()`): the card then names the address only ("We are using the
  shipping address from your existing order #…"), the customer picks a day on the ordinary picker,
  and the box moves to that day with a note. A box with a real day is never moved back to an
  order's passed one.
- **An order that is On hold** (paid by check) is told the same and joins when staff set it to
  Processing — once the order screen has finished saving (`join_when_page_is_done()` on
  `woocommerce_order_status_processing`, then `shutdown`). Only an order the checkout said combines
  (it carries `_fishotel_piggyback_of`); any other order set to Processing by hand is left alone,
  as before. While it is On hold and unpaid it is in no box.
- **Told, but in no box.** If the open order was packed, shipped or cancelled between the checkout
  page and the payment, the paid order gets one note only staff can read: which order the customer
  was told about, that no shipping was charged, and what to do.
- **Unchanged:** a local pickup never joins and is never marked; an order placed without logging in
  is told nothing and joins nothing (it gets the staff note of the section below); the switches
  (`FISHOTEL_AUTO_FULFILLMENT_OFF` / option `fishotel_auto_fulfillment` = '0' — nothing joins;
  an order the checkout said combines gets one staff note saying so and what to do; option `fishotel_checkout_reuse` = '0' or `FISHOTEL_CHECKOUT_REUSE_OFF` — shipping at
  its price, and a paid order that still joins shows under "Shipping refund pending";
  `FISHOTEL_REORDER_CHECKOUT_LOCK_OFF` — no card, no $0 line, no inherited day).
- Installing this version moves no order by itself. An open order that is on its own beside the
  customer's box goes into that box the next time the customer pays an order to the same address.

### Shop polish: suitability lines, unavailable cards, solid tags, phone widths (v1.34.0; invoice dates parked)
Files: `inc/product-facts.php`, `inc/card-price.php` (new), `inc/invoice-qt-dates.php` (new),
`inc/qt-record.php`, `template-parts/product/fish-card.php`, `woocommerce/single-product.php`,
`assets/css/main.css`, `assets/css/woocommerce.css`, `assets/css/my-account.css`, `functions.php`.
Tests: `tests/suitability-lines-test.php`, `tests/card-unavailable-test.php`,
`tests/card-tags-contrast-test.php`, `tests/phone-width-test.php`, `tests/invoice-qt-dates-test.php`.

Five small fixes the owner approved on 2 Dec 2026. Four are live; the fifth (invoice dates) is built
but parked behind a gate of its own, off, until it can be true for each customer (see the last point).

- **"Aquarium Suitability" lines are no longer printed.** A line typed in a fish's description such
  as `Aquarium Suitability: Hardy` (any capitalisation, after a bullet, in bold, with "Index",
  "Rating" or "Level" after it, alone or as one line of a paragraph) is left out of the "About This
  Fish" text by the same pure rules as the other labelled lines (`FisHotel_Product_Facts::always_hidden()`,
  used by `prose()` and `rich()`). When the label stands alone on its line, a short answer on the
  next line ("Hardy", at most 4 words, no full stop) goes with it; a longer line stays. The stored
  description is not changed: nothing is lost, and the line is not a fact the copy tools offer.
  A sentence that only starts with the words ("Aquarium suitability is good …", "Aquarium
  suitability-wise, …") stays. On the page (`rich()`) the short answer is taken only from the same
  kind of block as the label: a heading, a paragraph after a list item or a list after a paragraph
  stays. A "Fun Facts" label whose only fact was the suitability line goes with it (no bare
  "Fun Facts:" left over). (`prose()`, the plain fallback, cannot see headings: there a one-word
  heading right under a label typed alone would go with it.)
- **A card that cannot be bought says so.** WooCommerce puts a product on the grid by its stock, not
  its price, so a fish whose in-stock size has an empty price box shows on the grid while its page
  says "Not available right now". Its card printed an empty price row; now the row says
  `UNAVAILABLE  Last listed $129.00` in muted grey (`Last listed from …` when its sizes had different
  prices; not "Last price", which can read as a final offer), or `UNAVAILABLE` alone when no price is known, on the same line as the other cards'
  prices. Nothing on it can be bought. The rule is the product page's own (simple or variable, not
  purchasable; not a gift card, a Coming Soon product or an Amazon medication). The last price is the
  lowest regular price still stored on the product or on any of its sizes (a switched-off or sold-out
  size keeps its price box), else the price the theme remembered when a price box was emptied
  (product meta `_fh_last_price`, kept from 1.34.0 on; not written while the product itself is being
  deleted), else the Selling Price the FisHotel Batch plugin keeps on the product
  (`_fishotel_selling_price`, read only: Batch keeps it when Regular price is emptied). The regular
  price is shown, not a sale price. Orders are never read. The product page is unchanged.
- **Solid tags on card photos** (until 1.37.0, which moved the tags under the picture). "In stock — Ready to ship", "Only 3 left", "Last one", "Sold out",
  the older status tags and "Arriving Soon" now sit on a solid dark background instead of a
  see-through tint, so they read the same over a light photo and a dark one. Each text is at least
  4.5:1 (green 6.2:1, amber 6.6:1, red 6.3:1, grey 6.8:1, Arriving Soon 5.8:1); the red and grey
  texts are a little lighter than before for that. Same place; the stock and status tags' text is a
  bit bigger, 9px instead of 7px (the owner's ask).
- **No sideways scroll on phones.** At 320–414px the category / shop / tag / search pages scrolled
  sideways because the sort drop-down shared one row with the count and the category buttons; now
  the count and the drop-down share a row and the buttons wrap below. The cart and checkout scrolled
  because the shipping line's note ("Shipping — Piggybacking on order #…") could not wrap, and My
  Account at 320px because its column was as wide as the menu button. A long fish name in the cart
  ("Yellowbanded Butterflyfish" at 320px) breaks inside the word only when it must, and at 480px and
  narrower the cart and checkout card is no longer inset twice (the name had 96px at 320px; now 176px),
  with a slightly smaller photo and name. Every new rule is inside
  `@media (max-width: 767px)`: 768px and wider look exactly as before.
- **Quarantine dates beside an invoice's fish lines — PARKED in 1.34.0**, built properly in 1.35.0
  (see "Your own fish's quarantine dates on your invoice" above). 1.34.0 read the fish-page answer,
  which only knows fish nobody holds, so after payment a line could show another group's days.

### Local pickup (v1.33.0 — needs FisHotel Batch Manager 10.39, switched off until the owner ticks it)
Files: `inc/order-fulfillment/pickup.php` (new), `functions.php`,
`inc/order-fulfillment/reorder-helpers.php`, `class-fishotel-checkout-reuse.php`,
`class-fishotel-fulfillment.php`, `class-fishotel-order-fulfillment.php`,
`class-fishotel-shipments-metabox.php`, `templates/shipments-metabox.php`,
`woocommerce/cart/cart.php`, `woocommerce/checkout/review-order.php`,
`woocommerce/checkout/form-checkout.php`, `woocommerce/myaccount/orders.php`,
`assets/css/woocommerce.css`, `assets/js/admin-shipments.js`.

Customers in Minnesota, Wisconsin, South Dakota, North Dakota and Iowa can choose to collect
their order at the shop. The Batch plugin (10.39) offers it, keeps the pickup day and the
settings (Batch HQ → Delivery → Local pickup, off until ticked), and writes every customer text.
The theme only has to know a pickup when it meets one. A pickup is an order with order meta
`_fishotel_pickup = '1'`; its day is `_fishotel_pickup_date` (YYYY-MM-DD) and it never has a
delivery date. With the Batch plugin there, its `fishotel_is_pickup_order()` and
`fishotel_pickup_date()` answer (Batch 10.39 also counts an order with only a WooCommerce
`local_pickup` / `pickup_location` shipping line, but only while its pickup switch is on, and then
marks it); without it, or with Batch 10.38, the theme reads the marker only
(`fishotel_theme_is_pickup_order()`, `fishotel_theme_pickup_date()`), so an order that only has
such a line is treated exactly as by 1.32.1. The theme defines
`FISHOTEL_THEME_PICKUP_AWARE`; the Batch plugin offers no pickup without it.

Nothing below changes an order that is not a pickup, and no pickup exists until the owner
switches pickup on.

- **A pickup is never an open order another checkout rides on.** The open-order list
  (`fishotel_get_open_unshipped_orders_for_customer()`) leaves pickups out, so a pickup never
  locks the next checkout's address, never makes its shipping $0, never lends it a delivery
  date, and is not re-addressed when the customer changes their address in My Account.
- **The newest open order is looked up behind a pickup.** `fishotel_get_open_unshipped_order_for_customer()`
  passes over pickups, newest first; the first order that is not a pickup decides exactly as the
  newest order did in 1.32.1 (box gone, fully shipped or a combined box: no open order). So a
  newest pickup never hides the shipped order behind it, and a customer with no pickup gets
  exactly what 1.32.1 gave.
- **The $0 rule never touches a pickup rate**, and `FisHotel_Checkout_Reuse::host_order_for_cart( $destination )`
  (new, public) gives the Batch plugin the order the $0 rule rides on, so pickup is offered only
  to a cart that rides on nothing. A new pickup order is never marked as riding with another.
- **A pickup is never folded into a combined box** — not on payment (auto-combine skips it, and
  raises no "address differs" flag against it), not by Combine into this order (refused: `Order
  #N is a local pickup. Untick Local pickup on it first if it is going in a box.`), not by
  Force combine anyway (refused with the same line and an order note), not by Scan for
  Combinable Orders (left out of every group). `create_fulfillment()` and `add_source()` refuse
  a pickup whoever calls them.
- **Cart and checkout say "Local pickup · Free"** in the shipping row when pickup is chosen
  (`fishotel_theme_pickup_ledger_row()`), and the cart says `Local pickup is available at
  checkout — free.` under the shipping row when the Batch plugin offers this cart pickup and
  shipping is still chosen (`fishotel_theme_cart_pickup_hint()`) — and only once the customer has
  given an address (WooCommerce places a new visitor in the shop's own state until then). The theme draws no chooser of
  its own: the Batch plugin draws "Ship to me / Local pickup" inside the date block.
- **The date-and-notes card follows the choice without a page load.** With the Batch plugin's
  block wrapper (`#fishotel-date-zone`) in it, WooCommerce swaps the block when the address or
  the choice changes; the card prints its three titles and the stylesheet shows `DELIVERY OR
  PICKUP DATE & NOTES` while the choice is there, the date title while only the date is, `ORDER
  NOTES` otherwise, and hides the card while it holds no field and no message (a card holding only
  "No delivery dates are currently available…" or "This order will travel with your open order…"
  stays, as in 1.32.1). The choice's labels are body size (`.fh-pickup-choice label`) (`fishotel_theme_notes_card()`,
  CSS `:has()`; an older browser keeps the title of page load). Without the wrapper (Batch 10.38
  or off) the card is to the character the card of v1.32.1.
- **My Account → orders** shows `Pickup · Dec 5, 2026` in the date column of a pickup with its day.
- **The Shipments box opens on "Local pickup".** On a pickup with no shipment and nothing marked,
  "How it went out" shows "Local pickup — no label" (shown, not stored), the bags the box already
  suggests, `Pickup day: Saturday, December 5, 2026` (or `not chosen yet — set it in the date
  box.`) and one button, **Collected — complete the order** (off, with `Not paid yet`, while
  the order is On hold). It asks ShipTracker's own service
  (`FisHotel_ShipTracker::instance()->order->set_ship_mode()`, ShipTracker 1.9.18 and 1.10.x
  alike) for the "Local pickup" mark with those bags and no date — ShipTracker stamps today in
  the site's time zone — then sets the order Completed with the note `Local pickup collected.`
  If ShipTracker refuses (the order has a label, other orders went in its box, an unknown
  supply) its message is shown and the order is not completed. Without ShipTracker the order is
  completed and nothing is marked. Above Add Shipment, while the pickup is not finished:
  `This order is a local pickup. To ship it instead, see the date box.`
- **Completed any other way** (the orders list, the status box): the same mark is asked for
  without bags; a mark already stored is kept; if ShipTracker refuses, one order note says why.
- **ShipTracker's "FisHotel Pickup" side box is hidden on pickup orders.** Its "Send Pickup Ready
  Email" button sends the carrier-style "available for pickup" e-mail, with no day and no
  address; customers now choose their day. The theme's own "Date Change Override" box is not shown
  on a pickup either (it has no delivery date to change).
- **Holidays** (Batch 10.39 closes UPS holidays): the customer's own date change reads the
  blocked dates through `get_option( 'fishotel_shipping_blacklist' )`
  (`inc/customer/shipping-days-helper.php`), which the Batch plugin extends with the closed
  delivery dates — no theme change.

Tests: `php tests/pickup-open-orders-test.php` (the list, the look-up behind a pickup and behind
a box that left, the $0 rule and `host_order_for_cart()` case by case, every combine door),
`php tests/pickup-collected-test.php` (Collected with packing and no date, ShipTracker's
refusals, who it is for, ShipTracker off or older, the request's nonce and rights, the completed
hook, the hidden side box; it runs itself again with the Batch plugin's helpers stubbed),
`php tests/pickup-checkout-wording-test.php` (ledger row, cart line, notes card and its CSS,
My Account), `php tests/shipments-pickup-render-test.php` (the real box: paid, unpaid, no day,
collected; a shipped order's box to the character the same with and without the pickup code),
`node tests/admin-shipments-pickup.test.js` (what Collected posts, when Save hides). Shared
stand-ins: `tests/lib/pickup-stubs.php` (not a test; CI runs `tests/*.php` only).

By hand, on a copy with Batch 10.39 and pickup ticked: an MN checkout shows "Ship to me / Local
pickup", the card title follows the choice, the ledger reads "Local pickup · Free"; the paid
order's Shipments box opens on Local pickup with the button; Collected completes it and
ShipTracker's "Local pickup" mark carries today's date; no "FisHotel Pickup" box on the order.

### A sticker that went by letter is not left to ship (v1.32.1 — ShipTracker v1.10.0)
Files: `inc/order-fulfillment/class-fishotel-shipments-metabox.php`,
`inc/order-fulfillment/templates/shipments-metabox.php`,
`inc/order-fulfillment/class-fishotel-shipment-cost.php`, `assets/css/admin-shipments.css`,
`assets/js/admin-shipments.js`.

ShipTracker v1.10.0 mails a sticker as a stamped letter. The letter's shipment row lists the
order's sticker lines, and ShipTracker counts those lines as shipped exactly as it counts the
lines of a box: once every line of an order is in a box or a letter it marks the order Shipped.
Since v1.28.1 the Shipments box knows a letter is not a box (one plain line, no costs — see "A
USPS letter is not a box" below), but it still showed the sticker line in the Add Shipment form
as not shipped and tickable, "Select all unshipped items" picked it up, and an order with only
a letter read "No shipments yet." — an invitation to tick the sticker into the supplier's box.

How an order is shipped has not changed: tick the lines that are in the box, type the tracking
number, Add Shipment. That is also how a medication the supplier ships is marked — tick its line
and type the supplier's tracking number. The Sent / Confirmed dropdown under "Items at
EverythingAquatic" stays a reminder and ships nothing.

- **A line a letter covers says so, and cannot be ticked.** In the Add Shipment form it reads
  `Reef Sticker × 1 — letter label printed, not mailed yet`, and `— mailed by letter` once Mark
  mailed was clicked in ShipTracker's "USPS Letter Tracking" box (or USPS has scanned the
  letter). Its tick box is off, so "Select all unshipped items" leaves it out and the fish bag
  count never includes it. A line that is in a box as well stays `[shipped]`. The line is
  greyed, and struck through like a shipped one only once the letter is mailed. After a Resend,
  or with a second envelope, it reads "not mailed yet" while one of the letters is still to
  mail.
- **A sticker that waits for its letter says so before the label is printed.** When ShipTracker
  says the order's sticker goes by letter and no letter is made yet
  (`FST_Letters::lines_waiting_for_a_letter()`, read by `get_letter_waiting_ids()`), the line
  reads `Reef Sticker × 1 — goes by letter (label not printed yet)`. It can still be ticked by
  hand — for the day a sticker really goes in a box — but "Select all unshipped items" leaves
  it out (`admin-shipments.js`), and a line under the list says so. On a combined order the
  note names the order to print the label on. Before, the supplier's tracking number typed in
  with "Select all" put the sticker in the supplier's box and marked the order Shipped.
- **The same rule as ShipTracker.** `get_letter_covered_items()` covers a line when the letter's
  row lists it, the line is on the letter's own order, and ShipTracker still has the letter on
  record (`FST_Letters::get_by_shipment()`, which leaves voided letters out).
  `get_covered_item_ids()` is now the boxes' lines (`get_box_covered_item_ids()`, unchanged)
  plus those. So "medication ticked + sticker by letter" is every line covered here on the same
  click that makes ShipTracker mark the order Shipped.
- **A voided letter covers nothing again**: the sticker line can be ticked as before. A letter
  that lists no line (an order without stickers) covers none.
- **No more "No shipments yet." above a letter.** With a letter on the order and no box the line
  reads `No box has gone out yet — only the letter listed below.` ("letters" with two). When
  every line went by letter there is nothing left to go out: "How it went out" is not asked,
  there is no Add Shipment button, and the form says `Nothing to ship in a box: every item on
  this order goes by letter.` With a box on the order as well: `Nothing left to ship: every
  item on this order is in a shipment or goes by letter.` — and a line refunded in full is
  named too (`… goes by letter or was refunded.`), never counted as gone by letter
  (`line_counts()`, `all_done_line()`).
- **"Nothing left to ship" is not "done" while the letter is on the desk.** While a letter's
  label is printed and it is not mailed, the form adds: `The letter is not mailed yet. Once it
  is in the mail, click Mark mailed in the USPS Letter Tracking box.`
- **No tracking number to type, no tracking number field.** Once no line can be ticked and a
  line went by letter, the "Add Shipment" heading and its Tracking number and Carrier fields are
  left out; the lines and what became of them stay, under "Items on this order:". An order
  whose lines are all in boxes keeps the form of v1.32.0.
- **Combined orders**: a source order's letter covers that source's sticker line only. Its line
  now ends `— managed in USPS Letter Tracking on its own order, #N` with the number a link
  (before: `(source: #N)` in plain text), because the letter box on the combined order's own
  screen is not where that letter is marked mailed. A letter made on the combined order's own
  screen is listed too (it was missing, and the box read "No shipments yet." above nothing); it
  covers no line — a sticker's letter is printed on the order the sticker was bought on.
- **Unchanged**: letters are still no box cards and stay out of box counts, costs, packing and
  Packing's next box. A letter still does not lock the customer's delivery date or stop an
  address change (once every line is covered ShipTracker marks a Processing order Shipped, and
  that status locks both). The checkout's "has this order's box left?"
  (`fishotel_order_has_shiptracker_shipment()`) already read a letter's lines the way
  ShipTracker does. Letters are made, printed, marked mailed and voided in ShipTracker's own
  box only.
- **ShipTracker 1.9.18 and older, or switched off**: there are no letters, and the box is to the
  character the box of v1.32.0.

`php tests/shipments-letter-covered-test.php` renders the real box for a sticker-only order
(label printed, mailed, scanned), a supplier medication + sticker order before and after its
box, a line in a box and a letter, a refunded sticker, a refunded medication beside a sticker
letter, a voided and a resent letter, a second envelope, a letter that lists another order's
line, a plain letter, a sticker that waits for its letter, and combined orders (a source's
letter, a letter made on the combined order itself) — with ShipTracker 1.10.0, with 1.9.18,
with letter rows but no letters class, and with ShipTracker off — and checks the checkout
helper against ShipTracker's own rule.

### Fish facts and Staff notes (inc/hotel-data.php, inc/product-facts.php — v1.28.0)
Every WooCommerce product gets two boxes (until v1.28.0 one box, "FisHotel — Product Data"):

**Fish facts — the table on the product page** (id `fishotel_hotel_data`)
- *Species Info* (the table under "About This Species", Quarantined Fish only): **Scientific
  Name** (`_fh_scientific_name`), **Common Names** (`_fh_common_names`), **Max Length**
  (`_fh_max_length`), **Min Tank Size** (`_fh_min_tank_size`), **Temperament**
  (`_fh_temperament`), **Reef Safe** — yes / no / with caution (`_fh_reef_safe`), **Region**
  (`_fh_region`; a region tag such as Indo-Pacific overrides it — the box says so).
- *Care Guide (Fish Dossier)*: **Foods & Feeding** (`_fh_foods_feeding`), **Habitat & Behavior**
  (`_fh_habitat`) — empty = the default text in FisHotel Theme settings (the box says so).
- Filter `fishotel_fish_facts_box_fields` (array of field keys) lets another box draw a fact
  instead — the FisHotel Misc plugin's "Fish essentials" box takes `scientific_name`. A fact not
  drawn is not posted, so this box leaves it alone on Update. It cannot add fields or Notes.
- **Old style.** Facts used to be typed in the description as labelled lines ("Scientific Name:
  …", "Maximum Length: …", "Foods and Feeding: …"). When at least two different facts are typed
  that way and at least one of them has an empty field that the copy can fill, a yellow line says
  "This fish's facts are still typed in the description" with **Copy them into these fields**: it
  fills only the EMPTY boxes on screen from the description (never a typed one) and says "Copied
  N facts — press Update to keep them". It does not write to the database itself: the next
  Update posts the boxes as they are on screen and would undo it. A fact the box does not draw is
  handed on with the jQuery event `fishotel-copy-facts` (values) on `document`; a listener may
  set `event.taken[key] = true` for each fact it filled (a listener that says nothing is trusted
  with all of them). When nothing listens, the message names the fact ("Scientific Name was not
  copied — type it in by hand") instead of counting it as copied.
- Every labelled line the old-style test recognises can be read by the copy ("Minimum Tank
  Size:", "Foods & Feeding:", "Habitat and Behaviour:", "Temperament – calm", a heading on its
  own line with the text under it). A label with nothing after it ("Minimum Tank Size:" and no
  size) is not a fact, is never copied, and never keeps a fish flagged — so a flagged fish can
  always be cleared with one click.
- **Medications and foods are never old style and never get fish facts**, whoever asks (the box,
  the Tools migration, another plugin's bulk action): their descriptions often say "Reef Safe:
  Yes" or "Region: …" about the product.
- **Saving never adds empty rows.** A blank box for a fact the product never had is not written
  (a dry good used to get ten empty `_fh_*` rows on every save); clearing a stored fact still
  clears it. The Medication & food tab and the EA Wholesale / EA Retail boxes follow the same
  rule, so saving a fish no longer adds empty medication rows (an EA product id of 0 counts as
  empty).
- For other FisHotel plugins: `fishotel_copy_facts_from_description( $product_id )` copies the
  facts into the empty fields of one product and returns the meta keys written (the Misc
  plugin's "Product checks" row action); `fishotel_fish_facts_old_style( $product_id )` is the
  old-style test above. FisHotel Theme → Tools → "Migrate Product Descriptions" runs the same
  copy for every published product. Since v1.28.0 the reading splits paragraphs saved without
  line breaks, and a feeding block stops at the next labelled line (it used to run into
  "Habitat and Behavior: …").
- **The "About This Fish" text** hides a labelled line only when that fact is shown elsewhere on
  the page: its field is filled and the facts are printed (Quarantined Fish — a table until
  v1.30.0, now the row under the photo and the Fish Dossier), or it is Foods / Habitat (the
  Dossier is printed for every product); the Region line also goes when a region tag is set. A fish whose fields are empty keeps its facts readable in the text. "Fun Facts" and
  everything after it are no longer cut off. Until v1.28.0 every labelled line was removed
  whatever the field held, and a description saved as `<p>…</p><p>…</p>` lost everything after
  the first label.

**Staff notes — never shown on the website** (id `fishotel_staff_notes`, its own nonce)
- **Notes** (`_fh_notes`). Until v1.28.0 the box said "not shown on website" but the product
  page printed a Quarantined Fish's Notes on its quarantine certificate. They are now read
  nowhere on the storefront (`fishotel_render_purchase_badge()` ignores `hotel_notes`;
  `FisHotel_Hotel_Data::get_all()` leaves Notes out).
- **One-time list** (inc/fish-notes.php): the first admin page load after the update writes down
  which published Quarantined Fish had a note (option `fishotel_notes_were_public`, not
  autoloaded). People who can edit products see "N fish have Notes that the product page showed
  to customers until now — Show them · Don't show this again". **Show them** opens
  `edit.php?post_type=product&fh_notes=were_public`: those fish that still have a note, with a
  line saying what to do (move text meant for customers into the description). The notice stops
  for good once none of them has a note left (option `fishotel_notes_notice_done`); "Don't show
  this again" stops it for that person (user meta `fishotel_notes_notice_dismissed`).

Tests: `php tests/product-facts-test.php` (the labels, the old-style test, the product-page text,
the reading of every label form, never overwriting, the copy, medications and foods left alone),
`php tests/product-screen-test.php` (both boxes, the filter, the old-style line and its plan, each
box saving only its own fields, no empty rows from the facts box or the Medication & food tab),
`php tests/fish-notes-test.php` (the list, the wording, the certificate without a note),
`node tests/admin-product.test.js` (what the Copy button fills, which handed-on facts were taken,
the message).

### Real quarantine dates on fish pages (v1.32.0 — inc/qt-record.php)
Files: `inc/qt-record.php` (new), `woocommerce/single-product.php` (the green box and the Coming
Soon panel ask it), `inc/coming-soon.php` (the panel's observation words), `woocommerce/cart/cart.php`
and `woocommerce/checkout/review-order.php` (the "Finished QT" pill), `assets/css/woocommerce.css`
("Real quarantine dates"), `assets/js/main.js` (the box follows the picked size; the countdown's
one reload), `inc/admin-settings.php` (one sentence under Protocol line 2).

**Needs FisHotel Misc 0.46.24 or later, with "Show real quarantine dates on fish pages" ticked**
(Clean Room → Settings; off after the update). Misc works out, in wp-admin and cron, a small stored
answer per fish: a state word and at most four stored days. The theme reads it with one call,
`fishotel_cleanroom_public_facts()`, and copies only those keys (`FisHotel_QT_Record::clean()`).
With Misc missing, older or switched off, every page is exactly what 1.31.0 printed.

What a fish page prints:

- **Released** (every group the shop could send moved into observation after its check-in day,
  stayed in clean water, and its sale date has passed, at least 28 days after check-in): the green
  box reads `Quarantine Complete` / `Received 10-30-26` / `Finished QT 11-27-26` (until 1.35.0:
  `Checked in` / `Released`). The customer's "Finished QT" is the
  sale date the shop stored (the ready-to-ship day), **never** the Clean Room's cleared date (that is
  the day observation began). Several groups: `Received on different days` and/or `All finished QT
  by 11-27-26` (the latest), never two dates on one line.
- **Can be bought but not released yet** (a group still in a QT tank, or its sale date ahead): **no
  green box at all**, and no quarantine pill ("Finished QT" while the dates are shown, else "QT
  Complete") on that line in the cart and at checkout.
- **Coming Soon, in its observation week** (every group in observation, released on the Coming Soon
  day, within 14 days): the arrival panel reads `In Observation`, `Received 11-07-26`, a small
  `Finished QT` over `Sat 12-05-26 · 9:00 AM CST`, the countdown, `N available when ready` and
  `Notify Me When Ready` (until 1.35.0: `Checked in`, `Release date`, `Notify Me at Release`). When
  the Coming Soon day and the sale date differ, or anything else is not vouched for, the panel is
  the 1.31.0 panel. Shop cards keep "Arriving Soon".
- **Anything the record cannot vouch for** (no record, a sale date short of 28 days, check-in not
  known, stock above the fish in the tanks, backorders on, sold out, cannot be bought): the 1.31.0
  box with the two Protocol lines, byte for byte (`fishotel_render_purchase_badge()` is unchanged).
- **A fish with sizes**: before a size is picked, one box true for every size on sale (`All sizes`,
  or `Every size finished QT by …` / `Pick a size to see its dates`, or the 1.31.0 box, or no box when a
  size on sale is not released). Picking a size shows that size's own dates (`Size 2–3"` beside the
  title) in the same place; nothing below moves. With scripts off the page is the "before a pick"
  page. `?attribute_pa_size=…` opens on that size's box.

Nothing is printed but the words above, stored days (MM-DD-YY through `inc/us-dates.php`) and the
panel's own release moment: no tank, count, supplier, note, group or reason, and nothing is added to
the variations data, REST or any attribute. Medication, food, gift card and other pages are not
touched.

**The countdown** (every Coming Soon panel): at the release moment it shows 0 / 0 / 0 and waits; it
reloads the page at most twice in that tab — within a minute of the moment (at the first tick of the
countdown 20 seconds or more after it: a page the cache does not hold, or has already cleared, comes
back as the buy page) and six minutes after it (Misc clears the
page at the moment + 1 s, and a cron hit comes within five minutes) — and never again: a cached panel
no longer reloads in a loop. A page first opened more than six minutes after the moment reloads once.
A browser that blocks site storage does not reload at all.

**Theme settings → QT Certificate**: the hint now sits under Protocol line 1 and covers both lines
("These two lines show when the Clean Room has no released dates for the fish.").

- **Installing 1.32.0: clear the page cache (Breeze / Varnish) once after replacing the theme.**
- Leave the switch off until the cache check in the Misc README has been done on the real host
  (a changed answer refreshes the page; a Coming Soon page passes its moment by itself).

Tests: `php tests/qt-record-test.php` (the allow-list and every date rule, every box and panel
shape, the words, the sizes, the cart pill, the 1.31.0 panel byte for byte, the source: one call to
Misc in one file, no new class outside the list, nothing new in the variations data or REST, and a
second run with no Misc at all).

### A short description no longer stands beside an empty half (v1.31.1 — inc/product-layout.php)
Files: `woocommerce/single-product.php`, `inc/product-layout.php` (`facts_beside()`,
`beside_half()`), `assets/css/main.css` (section 4.8 "A short description with something beside
it").

A fish whose description is one paragraph of up to about five lines kept that paragraph whole in
the left text column, and the whole right half beside it stayed empty (the 1.30.2 "still weak"
case, seen on a live fish with Fun Facts and a short Dossier). The same happens, a little less,
with two or three short paragraphs. Now, when the two text columns would come out very uneven,
from 960px wide:

- **The Fun Facts card sits beside the description** (`--facts-beside`): the description on the
  left under About This Fish, the card on the right with its top level with the heading. The Fish
  Dossier stays under them across the band, and a single care note runs across under both.
  `facts_beside()` tries four arrangements (description : card = 1:2 or 2:3 with three facts to a
  line, 2:3 or 1:1 with two facts to a line), guesses both heights from the number of characters
  with sizes copied from the CSS, and takes the one that comes out most even, but only when that
  leaves clearly less empty space than the stacked layout would. Two facts to a line keep the
  fact lines wider (the live case: about 41 characters a line at 1440 instead of 24).
- **With no card, the Dossier beside it in the other half** (`--beside-half`): when `beside()`
  (the 1.30.2 thirds layout) says no and the same test says yes, the description takes one half
  and the Dossier the other, its entries in one column, behind the 1.30.0 dividing line.
- **The guess is made twice**, at the widest band and at 960px. Where the layout would come out
  worse than the stacked one at 960px, it starts at 1025px instead (`--from-1025`) and the page
  keeps exactly the stacked layout up to 1024px. That is the case for one paragraph of about 360
  to 420 characters: up to 1024px it already fills both text columns.
- A description that already fills both text columns (a paragraph of six lines or more, a list),
  or that holds a picture, table, frame, quote or heading, stays stacked; so do two short
  paragraphs that already sit one in each column.
- Measured on the test site (tallest empty area beside text, px, at 1440 / 1280 / 1024, before →
  after): the live case 180 / 180 / 236 → 72 / 72 / 72; five facts and no notes 180 / 180 / 208
  → 16 / 16 / 8; a four-line paragraph 156 / 156 / 180 → 24 / 24 / 20; a two-line description
  100 → 80 at all three. A six-line paragraph with three facts 208 / 208 / 76 → 48 / 48 / 76, and
  the 1.30.2 page with a 399-character paragraph and two notes 184 / 184 / 28 → 52 / 52 / 28: both
  unchanged up to 1024px. The 1.30.2 page with a medium description and three facts goes from 24 /
  72 / 72 to 24 / 24 / 24. Every other 1.30.2 page measures as before, and no page measures worse
  at any width from 360 to 1440.
- The HTML order is unchanged (description, Fun Facts, care notes, Also Known As), and so is the
  page below 960px: phones and tablets see exactly what they saw. No script, font or image; there
  is nothing new to type. **Medication, food and every other product: unchanged.**
- After installing, clear the page cache once so cached fish pages pick up the new stylesheet.

Tests: `php tests/product-layout-test.php` (`facts_beside()` on the test site's fish — the five,
four and six line paragraphs with three facts, five and seven facts, one and two facts, a
two-line description, two short paragraphs, a description that fills both columns, lines typed
with Enter, a long fact, the 360/361/421-character edges of `--from-1025` — `beside_half()`,
inputs that fail when one rule is left out, the template asking at the right moment, every 4.8
rule only from 960px, `--from-1025` putting back the stacked values, the sizes the guesses copy).

### Care notes by fish category, and two facts on the shop cards (v1.31.0)
Files: `inc/care-notes.php`, `inc/card-facts.php`, `inc/admin-settings.php` (the table),
`inc/hotel-data.php` (the line under the two care boxes), `woocommerce/single-product.php` (one
rung in the care ladder), `template-parts/product/fish-card.php` (one call), `assets/css/main.css`
(section 9, "FISH CARD").

**Care notes by category.** The two care notes of the Fish Dossier — Foods & Feeding and Habitat
& Behavior — can be typed once per fish category instead of once per fish: FisHotel Theme →
Product Page → **Care notes by fish category** (directly above "Care Guide Defaults"). One card
per category, two boxes each, and a Save Settings button of its own under the list (the same
form as the button at the foot of the page).

- **The ladder**, for each note separately: the fish's own text (product screen → "Fish facts"
  box) → its category's text → the site-wide default → nothing. A fish with its own text always
  shows its own. The page prints a category's text exactly as it prints a fish's own: nothing
  says where it came from.
- **Which category**, when a fish is in several: for each category the fish is ticked in, start
  there and climb towards Quarantined Fish, stopping at the first category that has text for the
  note — so a fish ticked only in "Bristletooth Tangs" still gets the "Tangs" text when
  Bristletooth Tangs has none. A sub-category beats its parent. Between two unrelated categories
  that both have text, **the older category wins** (the lower category id): that never changes
  when fish are added or moved, so one fish's care text cannot change because of a different
  fish. Quarantined Fish itself has no card: text for "every fish" is what the defaults are for.
- **Which categories are listed**: every category under Quarantined Fish at any depth, and any
  other category at least one fish is ticked in. Never Quarantined Fish itself, Uncategorized,
  the Medications tree or the food categories. A to Z; a sub-category sits under its parent and
  reads "Tangs › Bristletooth Tangs". The count beside the name is the fish ticked in the
  category or in one under it (a product that is not in Quarantined Fish is not a fish).
- **Emptying a box and saving removes that text.** (The other text fields of the theme's
  settings screens refuse to save "empty" over "filled", so a broken form cannot wipe the site's
  copy; this table has its own cleaner, `FisHotel_Care_Notes::clean_table()`.) A category with
  both boxes empty stores nothing; a category that was deleted loses its row at the next save; a
  row that was not on the form at all is left as it is. **When the category list cannot be read
  during a save** (WooCommerce switched off, a database error), the table is kept exactly as
  stored: a save of this screen never wipes what was typed.
- Typing in the list and leaving the screen without saving asks first (the browser's own "Leave
  site?" question). The Save Settings button under the list comes back to the list after the
  save instead of the top of the screen. A `<` typed in a box shows as `<` again after the save.
- **The fish's edit screen says which text the page shows**, under each of the two care boxes:
  "Empty = this fish shows the Tangs text:", the first 150 characters of that text, and "Change
  it for all Tangs (opens in a new tab), or type here for this fish only." With its own text:
  "This fish shows its own text. Clear the box to show the Tangs text instead." With two
  unrelated categories it also says which one is used and why ("Also in Bristletooth Tangs,
  which has text too. Nano Fish is used because it was made first."); two categories with the
  same name are told apart by their parent ("Angelfish › Dwarf"). The hint and the page use one
  rule for the fish's own box (`FisHotel_Care_Notes::own_counts()`): a box holding only spaces or
  only "0" is printed by no page, so the category text is shown in its place. A fish whose categories have no
  text, and every product that is not a fish, keep the line they had ("Empty = the site's
  default text …"). On a phone the "Fish facts" box is now one column.
- **Not said twice**: when a fish's own box is empty and its description still has a typed
  "Foods & Feeding: …" line, the category's text is not added for that note (the typed line is
  the fish's own word; the site default behaves as before). The edit screen says so, and says
  that deleting that line from the description shows the category's text.
- **Fish only.** A product that is not ticked in Quarantined Fish never gets category or default
  text — also when it is ticked in "Tangs". Medication and food pages keep every v1.29.0 /
  v1.30.0 rule: `FisHotel_Product_Layout::care_notes()` is unchanged and prints no care note on
  a medication page.
- **Stored** in one new option, `fh_care_by_cat` (`[ category id => [ 'foods' => '…', 'habitat'
  => '…' ] ]`, plain text, keyed by id so a renamed category keeps its text). Nothing that was
  typed before is moved, copied or changed, and until a category box is filled the option does
  not exist and every page is what it was before v1.31.0. A category's text is Dossier text
  like a fish's own, so it counts when the fish page band evens itself out (v1.30.2).
- Saving the table clears the page cache once (Breeze, when it is there), and only when what is
  stored really changed. Other plugins can ask `FisHotel_Care_Notes::for_product( $product_id )`
  for both notes and where each comes from (`own`, `category`, `site`, `none`).

**Two facts on the shop cards.** A fish's card on the shop, category and tag grids, Load More,
the home page row and search gets one quiet line under the Latin name:
`Grows to 8"  ● Reef safe`.

- Read from the fish's own **Max Length** and **Reef Safe** fields; nothing new to type and
  nothing stored. `● Reef safe` (green dot), `● Reef safe with caution` (amber dot),
  `○ Not reef safe` (amber ring). Only one of the two filled: only that one. Neither: no line at
  all — no dash, no "unknown", no empty row.
- **Max Length is free text**, so the card reads it carefully (`FisHotel_Card_Facts::size()`):
  the part before a bracket ("8 inches (20 cm)" → `8"`), without a leading "up to", "max",
  "about", "approx." or "~", and every way of writing inches (inches, inch, in, in., ″, ”, '',
  ’’) becomes `"`; a ½, ¼ or ¾ is part of the number (`5½"`). **A size is printed only when the typed text has a unit** (`"`, cm or mm after a
  digit) and is at most 16 characters: a bare "8", "Large" or a sentence prints no size. The
  product page still shows the text whole, and the edit screen says under Max Length: "Type a
  unit, such as 8" or 8 inches, for the size to show on shop cards." A space before a typed `"`
  is dropped (`8 "` → `8"`), and a script's or a style's text never reaches the card.
- A fish whose facts are still typed in its description shows no line until "Copy them into
  these fields" is used (product screen → "Fish facts" box).
- **Fish cards only.** Medication, food, gift card, sticker, invoice and dry-goods cards get no
  new markup — whatever their fields hold. Coming Soon and sold-out fish get the line (it is
  about the species). Not on the "More Available Now" row of a product page, and not on the
  Build-a-Tank tool's own cards.
- **Rows stay level**: the price line is now pinned to the bottom edge of the tile, so every
  card in a row has its price rule on the same line whatever is above it. This makes every shop
  card a little taller on a row that holds a facts line, non-fish cards and the "More Available
  Now" row included (nothing is printed on them; only the price sits lower). On a narrow card
  the second fact drops to a second line; it is never cut off.
- No new database query per card: the two fields come from the post-meta cache WordPress has
  already filled for every product of the query. The whole card is still one link.
- **Installing 1.31.0: clear the page cache (Breeze / Varnish) once after replacing the
  theme**, so no cached shop page mixes old card markup with the new stylesheet.

Tests: `php tests/care-notes-test.php` (the ladder and which category wins, fish only, the typed
description line, the save — an emptied box, an empty row, a deleted category, a row that was
not on the form, a category list that cannot be read — through the screen's real settings
registration, the list of categories and its order, the table, every hint on the edit screen,
the template's own care lines run against invented fish, escaping), `php tests/card-facts-test.php` (every way of typing a
size and what is printed, the reef words, the line, not a fish, where it is printed, no new
query).

### The fish page band evens itself out (v1.30.2 — inc/product-layout.php)
Files: `woocommerce/single-product.php`, `inc/product-layout.php` (`body()`, `beside()`,
`mark_runs()`, `runs()`, `lone_runs()`), `assets/css/main.css` ("PRODUCT PAGE BODY", section 4
"A fish page").

On a fish whose description is short, 1.30.0 put the description in a wide left column beside a
tall Fish Dossier, and the left side looked empty. Now the band under the photo looks balanced
whatever the fish has, with nothing new to type and nothing added to the page:

- **Stacked pieces, each in two even columns** (the default on a fish page): About This Fish (the
  description in two text columns), then the Fun Facts card across the band (facts side by side,
  three to a line; four go two and two), then the Fish Dossier under a thin line, its entries in
  two columns. The browser evens each piece out. A list item and a quote are never cut across the
  two columns. A paragraph is cut only when it is six lines or more at the widest column (lines
  typed with Enter count; `mark_runs()`; 420 characters, or 360 at 1024px and narrower), three
  lines at least on each side: a shorter one cut in two would leave a line or two alone at the top
  of a column (Chromium does that). A list may go on between its items. An entry is kept whole,
  except one of six lines or more that is at least twice as tall as all the others together, or
  is the only one (`runs()`; `lone_runs()` for a lone entry), so one long care note no longer
  stands beside an empty column.
- **The Dossier beside a short description** (`--beside`, from 960px wide): with no Fun Facts card,
  two or more entries, and the description, the Dossier's first column and its second column
  coming out within 75% of each other's height (`beside()` estimates them from the number of
  characters and the lines typed with Enter, with the line heights and gaps copied from the CSS),
  the description takes the first
  third and the Dossier the other two thirds, in two columns, behind the 1.30.0 dividing line. This
  is the "short description + both care notes" page that will soon be the most common. A
  description with a picture, table, frame, quote or heading is never put beside.
- **One entry alone** (a single care note, or only "Also Known As") gets no "Fish Dossier" heading
  of its own: it is the last block of About This Fish, after the card when there is one.
- **"Plan this fish's quarantine" is gone**: its heading, the Build a QT Schedule and Check Tank
  Compatibility buttons and their CSS. The tool pages, and their links in the menu and footer,
  are unchanged.
- The HTML order is the same at every width and with styles off: description, Fun Facts, care
  notes, Also Known As. Up to 768px everything is one column, as before. Lines are at most about
  82 characters at 1440. No script, font or image is added; every new rule hangs on
  `.fh-pdp-body--flow` / `.fh-pdp-body--beside`, which only a fish page prints.
- **Medication, food and every other product: unchanged** (the v1.30.0 band, the v1.29.0 rules).

Tests: `php tests/product-layout-test.php` (body() on a fish and off it — every other product
answers exactly as v1.30.0 did — the lone entry, `beside()` on the mock-up texts and its limits,
`mark_runs()` at 359 / 360 / 420 characters and six typed lines, `runs()` / `lone_runs()` (the
long note, the only entry, five lines kept whole), the Plan section gone from the page, the layout
code and the CSS, the labels and care notes escaped, the new CSS hung on the fish classes only), `php tests/product-rich-test.php` (the
description wrapped for its columns on a fish page, never the medication's plain text).

### The product page: facts at a glance, the story, the Fish Dossier (v1.30.0)
Files: `woocommerce/single-product.php`, `inc/product-layout.php`, `FisHotel_Product_Facts::rich()`
in `inc/product-facts.php`, `assets/css/main.css` ("PRODUCT PAGE BODY").

Until v1.30.0 the page stacked five bands under the photo: a facts table and the description
(both using only the left half of the page), a "Fish Dossier" with one or two boxes, a "Plan this
fish's quarantine" strip, then "More Available Now". The description was flattened to plain text,
so a blockquote of fun facts came out as loose lines. Now there are three bands, and every piece
is optional — nothing new to type, no field added, nothing stored:

- **At a glance** — the short facts (28 characters or fewer; the Reef Safe badge always counts)
  in one row under the photo and the buy box. On a page with no buy form (a fish that cannot be
  bought, Coming Soon) the same row sits beside the photo instead, one fact to a line, right
  under the "Currently unavailable" notice. Its rows stretch so the list ends on the photo's
  bottom edge (two facts = two tall rows; five = five ordinary ones); when the right side is
  taller than the photo anyway (Coming Soon) the list simply follows the panel. Up to 1024px
  wide the photo is small, so there the row goes across the page under the photo as on every
  other product. It needs at least two short facts; a single one becomes a Dossier entry.
- **The story** (left) — "About This Fish" (or "… Food", "… Product", or "Description") and the
  description with its paragraphs, bullet and numbered lists, bold, italics, links and quotes.
  Nothing else gets through: no pictures, scripts, styles, classes or `target`; a link keeps only
  a safe `href`. The page prints it through `wp_kses()` with that same short list as a second
  lock. **Shortcodes are not run** — `[gallery]` shows as the typed words, as it always has.
- **Fun Facts card** — a blockquote that starts with "Fun Facts:" becomes a card: one row per
  fact, the words before the first colon in bold as the lead-in ("Night Owl: It naps all day").
  The same card for "Fun Facts:" typed with no blockquote (a list under it, lines in the same
  paragraph, "Lead-in: sentence" paragraphs, or the blockquote right under the label). A fact
  with no colon is a plain row; "10:30" does not split a fact; a lead-in is at most 40
  characters and 6 words; only a colon makes a lead-in (a dash does not).
  - **The label** is "Fun Facts" or "Fun Fact" in any capitals, at the start of a line, ending
    in ":", "!", a dash, or nothing at all when it is alone on its line. A symbol may be typed
    in front ("★ Fun Facts:") and a few words may follow — up to six before a ":" or "!"
    ("Fun Facts about this fish:"), up to four when the label is the whole line; those words
    become part of the card's heading. A sentence that merely begins "Fun facts are …" is left
    alone. "Did you know?" is not a label (`FUN_REGEX` in `inc/product-facts.php`).
  - **Inside a blockquote** every line after the label is a fact, even one that begins
    "Habitat:" or "Region:" while that field is filled: the owner grouped them.
  - **With no blockquote** the card ends at a line that is a fact label of its own
    ("Temperament: …", "Scientific Name: …", a second "Fun Facts"). That line is an old-style
    fact: it is hidden when its field is filled and stays readable in the text when it is not,
    exactly as before v1.30.0 — it is never printed as a fun fact. When the label's own line
    already holds a fact ("Fun fact: it hums."), a plain line after it in the same paragraph
    stays text; only "Lead-in: sentence" lines go on into the card.
  - "Fun Facts:" with nothing left under it (the last line, or only hidden facts below) prints
    no card and no heading. A blockquote that is not fun facts is styled as a quote. No text is
    ever dropped by these rules.
- **Fish Dossier** (right) — a plain list of labelled entries, no boxes: a Scientific Name that
  differs from the line under the name, any fact too long for the row, Foods & Feeding, Habitat
  & Behavior, "Also Known As" (Common Names). With no entries there is no column, and with no
  story either there is no band. (Until v1.30.2 "Plan this fish's quarantine" and its two
  buttons sat at the foot; on a fish page the band is now laid out as the v1.30.2 section
  above describes.) The two care notes come from
  the product's own boxes (product screen → "Fish facts" box → "Care Guide (Fish Dossier)" →
  "Foods & Feeding" and "Habitat & Behavior"). The site-wide defaults (FisHotel Theme → Product
  Page → Care Guide Defaults → "Default Foods & Feeding text" / "Default Habitat & Behavior
  text") fill an empty box **on a fish only**: before v1.30.0 they also put a "Fish Dossier" on
  gift card, sticker and invoice pages.
- **A food's or a medication's rows** ("Contains", "Food Source", "Nutrition Value" …) have no
  heading of their own. One or two of them are a short list above the description (one row
  alone in a column of its own looked lost). Three or more are the right-hand column on a wide
  screen and are printed **before** the description in the HTML, so a phone shows "Contains"
  above the text instead of last on the page. No word is added on a medication page.
- **Nothing twice** — a fact that only repeats the line under the name (the scientific name) is
  not printed again; Region is no longer on the green certificate; the Category row under the
  buy box is gone — **every** category of the product is a link in the breadcrumb above the
  name instead ("Home / Quarantined Fish / Wrasses / …": a parent before its child, otherwise
  the category holding the most products first; `FisHotel_Product_Layout::crumb_order()`), so
  no link to a category was lost; the SKU strip prints only when there is a SKU. On a
  fish with the row, a tag pill that says the same as a cell (Peaceful, Reef Safe, Red Sea) is
  not printed and the cell links to that tag's page instead.
- **Medication pages keep every v1.29.0 rule.** Their description is still plain text in one
  paragraph — `rich()` is never called there, so no link, bold, list, quote or Fun Facts card
  can come from a medication's description. No care notes, no quarantine buttons, no tag pills.
  "Contains" and Reef Safe are the same words in the new row instead of a table.
- **When the markup is beyond the rules** (a broken character, a comment that never closes, a
  "<" glued to a word) the description is printed as the plain text it was before v1.30.0.
  The same when the result would be many times longer than what was typed: a bold or a link
  that was never closed is opened once (not once more on every line), an unclosed link ends
  with its paragraph, and past 8× the typed length (+4 KB) the plain text is printed.
- The photo no longer follows the scroll on a page that has the facts row under it (it would
  slide over the row); it still does on pages without one.
- "Currently unavailable — contact us" and the SKU line are in the body grey (5.5:1 on the page
  background); the muted grey they had was 2.5:1.
- Private things are still read nowhere on this page: Staff notes, costs, supplier and batch
  figures, tank numbers, counts, customer names, the Misc plugin's Clean Room dates.
- **Installing 1.30.0: clear the page cache (Breeze / Varnish) straight after replacing the
  theme.** A product page still held by the cache has the old bands' markup, and their CSS is
  gone from the new stylesheet: until the cache is cleared such a page shows its facts table,
  Dossier boxes and quarantine strip unstyled. Pages built after the install are right.

Tests: `php tests/product-rich-test.php` (every way of typing fun facts and their label,
old-style lines under a "Fun Facts" heading in each of the three shapes, lead-ins, hostile
markup, the size limit, the plain fallback, the medication branch of the page),
`php tests/product-layout-test.php` (28 / 29 characters, one short fact, the line under the
name, pills and cells, every combination of filled and empty pieces, the order of the
breadcrumb's categories, the fields the page reads).

### A product that cannot be bought: one calm notice (v1.31.2)
Files: `woocommerce/single-product.php` (the "cannot be bought" branch of the buy box),
`assets/css/main.css` (`.fh-purchase__unavailable`).

A product WooCommerce will not sell (no price, so not purchasable; this is not "sold out")
showed, to the right of the photo, the quarantine box, then a tall empty gap, then
"Currently unavailable — contact us" alone between two thin lines. Now the right side reads as
one block:

- The price slots ("Starting from" and the price) are not printed on such a page, so nothing
  empty sits between the quarantine box and the notice.
- The notice is a small grey status pill drawn like the stock badge ("NOT AVAILABLE RIGHT NOW",
  grey dot as on a sold-out badge) and one line under it, a link to the contact page
  (`/contacts/`): **Ask us about the next one** on a fish, **Ask us when it's back** on anything
  else (a medication, a food), using the page's own "is this a fish" check. No lines above and
  below it. No sign-up or notify-me form: nothing new is stored or read.
- The facts beside the photo still end on the photo's bottom edge (1.30.0's design); on a phone
  the block sits under the photo with the facts under it.
- The same branch prints the notice on a fish, a medication and a food that cannot be bought:
  all three get it (only the line under the pill differs, as above). A gift card and an Amazon medication print their own buttons and are not
  touched; so are sold-out, in-stock and Coming Soon pages, which are printed byte for byte as
  before.
- Words 13.4:1 on the pill, link 8.2:1 on the page; the link shows the gold focus ring and
  has 3px more tap area above and below it (24px tall on a phone) without moving the line.

Tests: `php tests/unavailable-notice-test.php` (the notice printed from the template itself for a
fish and for anything else, every word and the link escaped, no form, the price slots left out
only there, the CSS, the contrast).

### Product and order screens — the theme's boxes only where they matter (v1.28.0)
- **"Medication & food" tab** (was "FisHotel Medication"; inc/medication-store/product-meta.php)
  sits right after General. It and the **EA Wholesale / EA Retail** boxes on each variation are
  shown only when the product has no category yet, or a medication / food category (`medications`,
  `flakes`, `pellets`, `powders`, `liquid`, `antibacterial`, `antiparasitic`, `dewormer`, `foods`,
  `freeze-dried-foods`, `fish-food`, `medicated-food`, or any category under one of them), or
  "Who ships it" / an Amazon ASIN is set. Ticking a category switches them at once
  (inc/admin-product-screen.php sets `body.fh-hide-med` on load, assets/js/admin-product.js
  switches it). Hidden fields are still in the form and still posted: nothing saves differently.
  Those categories are read in one query per product screen (not one per category slug).
- **"Fulfillment mode"** reads **"Who ships it (EA / Amazon / us)"** (same field
  `_fishotel_fulfillment`), so it is not confused with combined-box Fulfillment orders.
- **EA Packing Slip** box only on an order with a line set to EA — its own lines, a combined
  secondary's, or a combined box's live sources' (an EA line missing its EA SKU still counts, so
  the box can name it). A fish-only order no longer gets a box saying "No EA-mode items".
- **Combine Orders** box not on a combined box (it only pointed to the Fulfillment box there).
- **Date Change Override stays on a source order folded into a combined box**: the customer's
  self-serve date change (inc/customer/class-fishotel-self-serve-date.php) runs from that source
  order and reads the override from it, so it is the only place the override can be set for a
  combined box.
- Under the items of a combined box, the raw `_fishotel_source_line_item_id` number is hidden
  (`woocommerce_hidden_order_itemmeta`); the linked "Source order" line stays.

Tests: `php tests/product-screen-test.php` (the tab, its rule, the variation boxes, the CSS),
`node tests/admin-product.test.js` (the same rule in the browser), `php tests/order-boxes-test.php`
(the slip box for each order kind, Combine Orders, the override, the hidden item meta).

### Quarantine Journal (inc/hotel-journal.php)
- Repeatable journal entries per product
- Types: arrival, observation, treatment, cleared, eating, note
- Color-coded timeline on the product page
- Sorted newest-first

### Visual Variation Selectors (inc/variation-display.php)
- Replaces WooCommerce dropdowns with button groups
- Supports: Size, Sex, Phase, Color, and any custom attribute
- Hidden `<select>` keeps WooCommerce JS working underneath
- Since v1.26.1 the product page's gallery follows the picked variation (assets/js/main.js,
  `variationImagePlan()`): a variation with a picture of its own shows it in the big image, and
  its thumb becomes the active one when a thumb carries that picture. A variation that only has
  the product's main image — every size of a fish — leaves the gallery where the customer put it.
  Un-picking a variation takes its picture away again: the gallery goes back to the product's own
  picture. A page that opens with a variation already picked (default attributes, the only choice
  in stock) is printed with that variation's picture, so the main image never flashes by first
  (inc/variation-gallery.php).

### Medication Terms Record (inc/medication-store/terms-record.php + terms-display.php)
When the cart holds a medication, checkout shows the required "ornamental use only" checkbox
with a "Read the terms" link (opens the disclaimer in a read-only modal, or the Terms page when
one is set). On order creation the full acceptance record is stored as `_fishotel_med_terms`
order meta: timestamp (UTC + site time), IP, user agent, the exact checkbox text, terms version
and hash, the medication lines in the cart and any extra acknowledgements. It shows on the admin
order screen ("Medication terms" box — an order with meds and no record is flagged NOT RECORDED
with a "Record manual acknowledgement" button for phone / admin-created orders; a fulfillment
lists its source orders' records), in the processing / completed / invoice / new-order emails,
on the WPO PDF invoice and packing slip, on the EA packing slip (date + version, no IP) and on
My Account → view order.

Settings (FisHotel Theme → Medication Store):
- **Terms version** (`fishotel_med_terms_version`, default `2026-10`) — bump when the wording changes;
  every order records the version it accepted.
- **Terms page** (`fishotel_med_terms_page`) — optional public page containing `[fishotel_med_terms]`
  (prints the body, version and checkbox label); the "Read the terms" links then go there.
- **Extra checkout acknowledgement** — per-product textarea (`_fishotel_med_extra_ack`) on the
  FisHotel Medication tab; each distinct text adds one more required checkbox at checkout
  (e.g. chloroquine) and the accepted text is stored on the order.

### Invoices become itemised orders (inc/invoice-lines.php)
An invoice is a hidden product in the `invoices` category (or with "Invoice" in its name) whose
description lists the fish — `Blue Tang x2 — $90`, `Firefish x1 — $12`, `Credit: lost Cleaner
Wrasse — -$82` — and whose regular price is the total. The customer adds it by link and checks
out normally. Since v1.25.0 the resulting order shows the fish, not the invoice:

- **Cart / checkout:** an "Includes: Blue Tang × 2, Firefish × 1, Credit: lost Cleaner Wrasse"
  row under the invoice; an invoice is sold individually (never twice in one cart).
- **At checkout** (`woocommerce_checkout_create_order`, priority 20, i.e. after WooCommerce has
  added the items, fees, shipping, taxes and coupons to the not-yet-saved order) every invoice
  line is **expanded** into one line item per fish line (`Blue Tang × 2`, `Firefish × 1`, no
  product behind them) and one negative fee per credit (`Credit: lost Cleaner Wrasse −$82.00`).
  A coupon discount and every tax amount are split across the fish lines in proportion to their
  subtotal, in whole cents (leftover cents go to the lines that lost most in rounding, the last
  line first, so no line is ever discounted below zero or above its own subtotal), so the new rows
  add up to exactly what the invoice line was. The order total, tax and coupon lines are never
  recalculated — what the customer pays does not change.
- **Fallback:** the invoice stays a single line when the item quantity is not 1, the description
  has no fish lines, a fish line has no price, or the lines (fish qty × price plus credits) do not
  add up to the line subtotal within a cent (so an invoice sold at a sale price, whose lines add
  up to the regular price, stays one line). The line then carries a visible "Includes" meta with
  the fish list and a hidden line snapshot. Either way the order gets a note: `Invoice reefkeeper_example
  Invoice (7/3/26) (#123) itemised into 2 fish lines and 1 credit.` or `Invoice … kept as one
  line: <reason>.`
- **Paid orders stay in Processing:** WooCommerce would auto-complete a paid order whose lines have
  no product; the theme keeps an itemised invoice order in Processing so it ships like any other.
- **Lock after purchase:** when the order is paid / on hold / processing / completed the invoice
  product is set out of stock and remembers the order (`_fh_invoice_order_id`). Adding it to a
  cart again shows "This invoice was already paid on order #N. Contact us if you need a new one."
  (for an On-hold order: "…already has an order (#N) that is waiting for its payment…") until that
  order is cancelled, failed or refunded; cancelling the order puts the invoice back in stock
  (after a refund or failure it simply stays out of stock until you restock it by hand).
- **Hold while unpaid (v1.25.1):** an order that is still Pending payment keeps the invoice away
  from every other shopper for WooCommerce's "Hold stock (minutes)" (WooCommerce → Settings →
  Products → Inventory; 60 by default, empty = no hold): "This invoice is being paid for on
  another order right now…" on Add to cart and at Place order. The shopper who owns that unpaid
  order can retry. The product records it as `_fh_invoice_pending_order_id`.
- **Backfill:** FisHotel Theme → Tools → "Add fish lines to past invoice orders" ("Scan the next
  100 orders" button) scans 100 orders per click (newest first, cursor in option
  `fishotel_invoice_backfill_page`) and adds the "Includes" meta + line snapshot to invoice lines
  on older orders — nothing else changes.
- **Explicit lines:** product meta `_fh_invoice_lines` (JSON `[{"name","qty","price","kind","product_id"}]`,
  kind `fish` | `credit` | `note`) wins over the description; a `product_id` makes the fish line
  reference that product.

Meta keys (shared with the Batch plugin's Ship Day pick list, which reads them):

| Where | Key | Meaning |
|-------|-----|---------|
| fish line item | `_fh_invoice_fish` = 1, `_fh_invoice_product_id`, `_fh_invoice_title` | one fish of an invoice; the invoice product id / name |
| credit fee item | `_fh_invoice_credit` = 1, `_fh_invoice_product_id` | an invoice credit (money only, never a pick row) |
| invoice line kept whole | `Includes` (visible), `_fh_invoice_lines` (JSON), `_fh_invoice_product_id` | the fallback shape and the backfill shape |
| invoice product | `_fh_invoice_order_id` | the order that paid for it (lock); `_fh_invoice_pending_order_id` the unpaid order checking it out; `_fh_invoice_lines` optional line override |

The parser (same grammar as the Batch plugin's `parse_invoice_lines()`, credits returned instead
of skipped), the expand/fallback decision and the money split are pure PHP, tested by
`php tests/invoice-lines-test.php`.

### What each box cost to ship (inc/order-fulfillment/class-fishotel-shipment-cost.php)
The price of a label is known the moment it is bought, so since v1.26.0 the Shipments box on the
order screen records it with the tracking number and shows it against the shipping the customer
paid. The data lives in ShipTracker (v1.9.17+, one cost per tracking number = one physical box);
the theme only shows and posts it.

- **Only when ShipTracker understands it.** Detected by capability, not version text:
  `method_exists( 'FST_Shipment', 'get_order_boxes' )` (`FisHotel_Shipment_Cost::supported()`).
  Against an older ShipTracker none of the below is rendered and Add Shipment posts exactly what
  it always did.
- **Add Shipment** gets four optional inputs above the button (no `name` attributes, like the
  rest of the box): label cost `#fhsm-new-cost`; box size `#fhsm-new-box` — ShipTracker's standard
  boxes by name with their size (value = the size, e.g. `10x10x10`) plus "Custom…" (value
  `custom`), which reveals `#fhsm-new-dims` for a typed `LxWxH`; weight in lb `#fhsm-new-weight`;
  and "Bought through" `#fhsm-new-source`, ShipTracker's label sources (e.g. Partner A,
  Partner B), left out when that list is empty. They ride along with the existing
  `fst_add_tracking` request as `label_cost`, `box_dims`, `box_weight`, `label_source` — only the
  ones filled in. Both lists are edited under ShipTracker → Settings → Boxes & label costs; with
  no standard boxes saved the size is simply typed.
- **The last source used is remembered per browser** (`localStorage` key
  `fishotelLastLabelSource`) and preselected with a "Same as last time" note. Labels are bought
  wherever the rate is best, so that default never records itself: it is sent only together with
  a cost, size or weight, or when it was picked in that page view.
- **Existing shipments** show `Label cost $53.73 · Small (10x10x10) · 11 lb · Partner A` with an
  Edit link, or `No cost recorded` with an Add link. The inline form saves through ShipTracker's
  `fst_set_label_cost`: every field is sent, so an emptied field is cleared (a form without a
  source dropdown does not send `label_source`, which leaves it alone). A box shared by several
  orders says so — "One box for 2 orders (#201, #202) — this is the cost of the whole box" — and
  on a fulfillment, where the box has one card per source order, the cost is shown on the first
  card only. The cost is always read per box (`FST_Shipment::get_order_boxes()`), never from a
  shipment row: the sibling rows of a shared box are empty.
- **Under the list**, one line for the order on screen: `Shipping paid $45.00 · Label cost
  recorded $53.73 · Difference -$8.73` (red when the labels cost more) and how many boxes have no
  cost yet. Shipping paid is the order's shipping total excluding tax, less any shipping refunded
  — the figure ShipTracker's Analytics report uses; a fulfillment adds up its source orders. A
  box is counted once. A missing cost is never treated as 0: with none recorded there is no
  difference, and while some boxes still lack one it reads "Difference so far"; a recorded
  `0.00` is a cost. When a box is shared with an order that is not on screen, what that order
  paid towards the box is included and named ("includes $25.00 paid on #201, in the same box");
  if that order also went out in other boxes only its even share counts. Unlike the Analytics
  report the line counts a box as soon as it has a tracking number, whatever its status.
- **A value ShipTracker refuses** (an amount that is not 0 or more, a box size that is not three
  sizes or a standard box name, a weight that is not above 0) is reported in ShipTracker's own
  words next to the field; nothing is saved and nothing typed is lost. Enter in a cost field
  never submits the order form around the box: on an existing shipment it saves the cost, in the
  Add Shipment form it does nothing (adding a shipment emails the customer, so that stays a click).
- **No writes in the theme.** Both AJAX actions belong to ShipTracker, which checks the
  `fst_nonce` nonce and `manage_woocommerce`; everything printed is escaped and money goes
  through `wc_price()`, summed in whole cents.

The display maths (which card shows a shared box's cost, the totals line, the split of an
order's shipping over its boxes) and the capability probe are tested by
`php tests/shipment-cost-test.php`; what the form posts (untouched form, remembered source,
cleared vs left alone, which field a ShipTracker message belongs to) by
`node tests/admin-shipments.test.js`.

### Packing, and how an order went out (same files, ShipTracker v1.9.18+)
A box costs more than its label: the box itself, a bag per fish (two or three with the Packing
section of FisHotel Misc — see "Packing's box, filled in" below), a heat pack or ice packs, foam,
paper. ShipTracker v1.9.18 keeps the supplies (with a purchase log and stock) and records the
materials of each box; the Shipments box shows and posts them. Still v1.26.0 of the theme.

- **Only when ShipTracker understands it** (`FisHotel_Shipment_Cost::packing_supported()`):
  `class_exists( 'FST_Supplies' )`, `method_exists( 'FST_Supplies', 'get_default_materials' )`
  and `method_exists( 'FST_Order', 'set_ship_mode' )`. Against v1.9.17 the box is exactly the
  label cost box described above; against anything older, the plain box.
- **Add Shipment → "Packing".** Picking a box (`#fhsm-new-box`) opens `.fhsm-packing` under the
  cost inputs, filled with ShipTracker's own defaults for that box and this order
  (`FST_Supplies::get_default_materials()`): one line per supply with a quantity — the box
  itself (when the standard box has a supply), fish bags, heat packs, ice packs — the foam cost
  `#fhsm-new-foam`, the paper cost `#fhsm-new-paper` and a running total. Any other supply is
  added through "Add supply…" (`#fhsm-new-supply`; the supplies kept as foam and as paper are
  left out — they are the two amounts). Each line shows the price each and, for a counted
  supply, what is on hand.
  - A line added through "Add supply…" has its own cost each, in an input
    (`.fhsm-packing-rate`): it starts at the supply's price each — empty when the supply has
    none — and what the input shows is what is recorded. That is where a custom box that was
    paid for gets its price (`4.50`), and a free one its `0`. Left empty it is 0.
  - Fish bags = the fish of the items ticked (all unshipped items while none is ticked); a
    refunded fish is not bagged. With FisHotel Misc's Packing section the number is the bags
    it plans, not the fish — see below.
  - A note says when a pack is there because of the weather check: "Heat pack added: the weather
    check says Heat pack." / "Ice pack added (2): the weather check says Cooling packs." The
    action comes from ShipTracker (`FST_Supplies::order_pack_action()`), which reads what the
    FisHotel Misc plugin's Weather section noted on the order; with no weather data there is no
    pack and no note.
  - Changing the box (or the items ticked) re-fills only the lines, foam and paper the owner
    has not touched. "Use the usual for this box" drops everything for the defaults.
  - A custom size starts with foam and paper at 0 and no box line.
  - It is sent with `fst_add_tracking` as `materials` — a JSON string
    `{"lines":[{"supply_id":6,"qty":"1"},…],"foam_cost":"1.80","paper_cost":"0.40"}`; lines at 0
    are left out. An added line also carries its `unit_cost`
    (`{"supply_id":9,"qty":"1","unit_cost":"4.50"}`); every other line is priced by ShipTracker.
    With no box picked nothing is sent, as before. A block with nothing in it and
    nothing touched (no supplies saved yet) is not sent either — a line then points at
    ShipTracker → Settings → Boxes & label costs, where supplies are saved.
  - A tracking number that is already a box with its packing recorded — another order went out
    in it — is asked about first ("This tracking number is already a box on order #100 …"): the
    order joins that box and the packing is not sent, because ShipTracker takes `materials` as
    sent and would replace what the box has on record. This order's bags are then added on the
    shipment card.
- **Existing shipments** show the full cost — `Label $53.73 + materials $6.10 = $59.83 · Small
  (10x10x10) · …` — and what went in: `Packing: 1 × Small box · 6 × Fish bag · foam $1.80`. The
  inline form holds the same block, filled from the record (a recorded line keeps the name,
  the unit and the unit cost it was recorded with; changing the box rewrites nothing by itself)
  and saved with `fst_set_label_cost`. Two things about the unit cost there: a line recorded
  at 0 before its supply had a price shows the price each it now has, because ShipTracker
  gives it that price when the box is saved; and an added line shows the cost each it was
  recorded at in its input, which is sent back as it stands — so a box entered as free stays
  free whatever the supply costs by then. A box with no packing recorded says so; its block
  stays closed behind "Add packing", so saving a label cost never records packing unseen
  (ShipTracker leaves `materials` alone when it is not sent).
- **How it went out** (`.fhsm-ship-mode`, on an order with no shipment): `#fhsm-ship-mode` —
  "Shipped with a label" (the default; nothing is stored), "Local pickup" (with its own packing
  block: a bag per fish, no pack) or "Went in another order's box" (an order number,
  `#fhsm-ship-with`, with Find: the customer and the box or boxes found on that order). Saved
  through ShipTracker's `fst_set_ship_mode`, which stores order meta only — no shipment, no
  e-mail to the customer, no status change. The order then says it plainly ("Local pickup — no
  label, so no label cost", "Went in the box of order #100"), the totals line is its own
  (packing against shipping paid; "counted towards what the box of order #100 cost") and no
  "no cost yet" is counted for it. Picking "Shipped with a label" again clears it; so does
  adding a shipment. A fulfillment order carries no shipping of its own, so there the control
  is left out and a line points at the source orders.
- **The order that carried it** lists who went along ("Also in this order's box, with no label
  of its own: #102") and counts what they paid for shipping towards the box, exactly like an
  order sharing a fan-out box (`FisHotel_Shipment_Cost::rider_ids()` → `summarize()`).
- **Under the list** the cost is the full cost once a box has packing — `Shipping paid $45.00 ·
  Cost $59.83 (label $53.73 + materials $6.10) · Difference -$14.83` — and free shipping is
  named instead of shown as a loss: "Shipped free: this box cost $59.83". A box without a label
  cost still counts as "no cost yet"; its materials are named apart, never added on their own.
- **A value ShipTracker refuses** (a quantity that is not 0 or more with at most 2 decimals, a
  unit cost, a foam or paper amount, an unknown supply, an order that cannot carry another or
  that carries others and so cannot be a local pickup) is reported in
  its own words — next to the packing lines, the foam or the paper field when it is about one.
- **Two requests are the theme's own, both read-only** (nonce `fst_nonce`,
  `manage_woocommerce`): `wp_ajax_fishotel_ship_with_lookup`, the order lookup behind Find, and
  `wp_ajax_fishotel_box_lookup`, "is this tracking number already a box with its packing
  recorded?". Everything that writes is posted to ShipTracker, which checks the same nonce and
  capability.

The helpers behind it (supplies / materials as shown, full cost, the fish of a refunded line,
ship mode, the rules for the order it went with, free shipping, a rider counted like a sharer)
are tested by `php tests/shipment-packing-test.php`; the packing block (what a box fills in,
what a box change keeps, the running total, what is sent, the unit cost of an added line, the
weather note, the ship mode fields, when to ask about a box that is already recorded) by
`node tests/admin-shipments-packing.test.js`.

### Packing's box, filled in (v1.27.0 — inc/order-fulfillment/class-fishotel-packing-prefill.php)
The Packing section of the FisHotel Misc plugin already picks the box and the bag of every fish
on an order. Since v1.27.0 the Shipments box starts from that, so the box is corrected when it
is wrong instead of entered a second time. Needs FisHotel Misc v0.46.15+; ShipTracker is not
changed.

- **Only when Misc answers.** `function_exists( 'fishotel_packing_shipment_plan' )`, asked
  inside try / catch, and only an answer with `available === true` whose boxes all have a size
  counts (`FisHotel_Packing_Prefill::plan()`). Misc missing, older, its Packing section off, no
  plan for the order, an answer that is not a plan, an exception: the Shipments box is, to the
  character, the one of v1.26.
- **Add Shipment starts on Packing's box.** The box size dropdown (`#fhsm-new-box`) is on the
  standard box with the NAME Packing gives (two standard boxes may share a size, and the packing
  of a box is filled from the one picked), else on the first standard box of that size, else on
  "Custom…" with the size typed in (`#fhsm-new-dims`) and a word saying so. Under the dropdown:
  `From Packing (confirmed)` once the owner confirmed the box in the Packing box of the order,
  `From Packing (suggested)` before that, with a **clear** link. The packing block is open with
  that box's usual packing, exactly as if the box had been picked by hand. The label cost, the
  weight and the tracking number are never filled in, and no item is ticked.
- **Picking another box by hand** (or typing another size) takes the mark off; a
  `Use Packing's box: Tall 12 (12x12x12)` link puts the form back on it. "clear" empties the
  box, and the form then posts nothing extra again.
- **An order in several boxes** starts on the first of Packing's boxes not used up by a box
  already on the order, and says which: `From Packing (confirmed) · Box 2 of 3`. A recorded box
  uses up the first Packing box of its size; boxes of the same size are taken in Packing's order,
  because nothing tells which physical box a tracking number is. A box recorded in a size
  Packing never planned — corrected by hand — was still one of the boxes: it uses up the next
  one left, so the form moves on to "Box 2" instead of offering box 1 again. Once every Packing
  box is used up nothing is filled in.
- **Dry goods sent ahead of the fish** are not Packing's box. Each Packing box comes with the
  order lines in it (`items`, handed to the form as `data-items`). Ticking only items that are in
  none of them takes the form off Packing's box — no box, no packing, and a line saying why, with
  the `Use Packing's box` link still there; ticking a fish as well puts it back. And a recorded
  box whose shipment lists only such lines uses up none of Packing's boxes, whatever its size,
  so the fish box is still filled in afterwards.
- **A tracking number that is already a box of another order** keeps the size it has: while the
  form is still on the box Packing filled in, neither that size nor its packing is posted for
  such a number (the form looks the number up first — `fishotel_box_lookup`). A box picked by
  hand is posted as before.
- **A box changed in the Packing box reaches the form without a reload.** Misc's Packing box
  triggers `fishotel-packing-changed` on `document` each time it is drawn again; the Shipments
  box then asks for Packing's box as it is now (`wp_ajax_fishotel_packing_box`, read-only). A
  form still on Packing's box follows it; a form with a box picked by hand keeps it and only
  gets the new `Use Packing's box: …` link.
- **A recorded box keeps its record.** A box that has a size is never touched. A box recorded
  without a size gets the `Use Packing's box: …` link in its form (Edit / Add on the card) — a
  click selects the box there; nothing is saved until "Save box cost".
- **A source order packed with a combined box** gets no box filled in, only
  `Packed with combined box #5900.` with a link: the box is planned on the combined order, whose
  own Shipments box is filled in from it.
- **The fish bags are Packing's bags.** Misc answers ShipTracker's fish count
  (`fst_box_fish_count`) with the bags to pull — every bag doubled, tripled for a fish with
  spines — so the number each order line carries (`data-fish`), the usual packing of every box
  and the fish bag line are bags, and the stock of the fish bag supply counts down by them. The
  fish bag line says so: `Double-bagged, triple for spiny fish — from Packing`, until the owner
  changes the quantity. While the form is on Packing's box the quantity is the number of bags
  of that box — while no item is ticked, and while exactly the box's lines are ticked (an order
  in several boxes does not put all its bags in the first, and a line Packing split over two
  boxes carries all its bags). With any other ticks it is the sum of the ticked lines, as
  before. Without Misc it is a bag per fish and the line says nothing.
- **What an untouched form posts.** With Packing's box filled in, typing only a tracking number
  and ticking the items posts the box (`box_dims`) and its packing (`materials`) with the
  shipment — that is the point. The remembered "Bought through" still never records itself: it
  goes along only with a cost, a weight, a box picked by hand or a source picked in that page
  view.
- **Nothing is written by the theme**, and nothing is recorded before Add Shipment or a card's
  Save is clicked.

Which box is selected, which box is next (a corrected size, dry goods sent ahead), what a
recorded box is offered, the words, and Misc missing / without a plan / answering nonsense /
throwing are tested by `php tests/packing-prefill-test.php`;
`php tests/shipments-prefill-render-test.php` renders the real meta box against stand-ins for
WordPress, ShipTracker and Misc (and checks that without a plan not a character differs) and
reads what the box answers when the Packing box changed; the bags before and after items are
ticked (the box's own number when its lines are ticked), the words on the bag line, the box
found by name, use / clear / a box picked by hand, dry goods alone taking the form off
Packing's box, what is posted for a tracking number that is already another order's box, what
a changed Packing box does to a form, and what an untouched form posts by the two
`node tests/admin-shipments*.test.js`.

### Medication pages are plain listings (v1.29.0 — inc/medication-store/listing-rules.php)
FDA warning letters to aquarium-medication sellers quote the seller's own website as proof that a
product is a drug. Since v1.29.0 a medication or medicated-food page says what the product is,
what is in it, its sizes and price, and who ships it. Nothing on it says what it treats. The
products stay for sale. The theme only changes what its code prints. The text stored on each
product (description, short description, category and tag names, Yoast fields) is cleaned with
the owner's tool in the FisHotel Misc plugin.

**No longer printed** (the fields stay in wp-admin with their data; each field's description says
it is not shown):
- the eyebrow tagline ("The Persistent Worm Specialist"), the "Dose it with our Medication
  Calculator →" link, and the Treats and Use In rows. "Best For" is not printed on a medication
  (a plain food still shows it). The Care Guide block is not printed on a medication.
- tag pills on a medication page (its tags are disease and drug-class names linking to tag pages),
  and the colours the theme gave those tags.
- the "Treats" row (Antibiotics / Dewormers / External) of the Medications filter strip. Form stays.
- an extra checkout acknowledgement whose text mentions dosing, treatment, quarantine, QT or a
  disease (`FisHotel_Med_Listing::carries_treatment_text()`). It is not shown, not required and
  not stored on the order. The product screen says so in red. A plain handling warning ("Toxic to
  corals and invertebrates.") is still shown.
- review texts in WooCommerce's product JSON-LD on a medication page (the star rating stays).
- product links on the Medication Dosing calculator and the QT Scheduler. They name medications as
  plain text, the page no longer gets `FISHOTEL_MED_LINKS`, and there is no fallback to the
  Medications shop. The Tool Links settings are kept but unused. On a medication page the footer's
  Tools column keeps Bleach Calculator and Build-a-Tank only.

**Reworded:**
- "Fulfilled by EverythingAquatic, our trusted medication partner." is now "Ships direct from our
  supplier."
- The badge "From the Pharmacy / Sourced direct · Therapeutic-grade" is now "From the Supply Room /
  Sourced direct".
- The modal button "I Agree — Show Me the Pharmacy" is now "I Agree — Continue".
- The table row "Active Ingredients" is now "Contains". "About This Medication" is now "About This
  Food" (medicated flake or pellet) or "About This Product".
- Medication trust strip: "Authentic product, sourced direct · For ornamental aquarium use only ·
  Ships in 1-2 business days". Amazon item 1 is now empty.
- Cart meds preset: FROM THE SUPPLY ROOM · SOURCED DIRECT · FAST SHIPPING · ORNAMENTAL USE ONLY.
  Before, it said PHARMACY, "reef and quarantine use" and DOSING CALCULATOR.

**Stored copies of the old wording.** These settings fall back to the code default only when they
are blank, so a site that once saved its settings page still holds the old text. On the first
wp-admin load after the update (`fishotel_med_listing_v` = 1), any of these settings that still
equals its old default, word for word, is deleted so the new default shows. After that the page
cache is emptied (Breeze `breeze_clear_all_cache`, only if Breeze is there). Wording the owner
typed differently is never changed. When it still reads like a claim, a notice on the FisHotel
Theme screens names it.

**Which products count.** A product counts as a medication when it is in any category under
Medications, not only the old fixed slug list. So a product moved from Antibacterial / Dewormer
into a neutral category under Medications keeps its plain medication page. The theme no longer
creates the therapeutic subcategories or the Treats / Use In attributes. Existing ones are left
for the owner's tool.

Tests: `php tests/med-listings-test.php` checks the rules with an invented, claim-heavy flake,
plus the theme files themselves. `node tests/med-listings-tools.test.js` checks that the scheduler
names medications without links and that neither tool script knows a product or shop URL.

### A USPS letter is not a box (v1.28.1 — ShipTracker v1.10.0)
ShipTracker v1.10.0 can track a USPS letter — first used for stickers mailed in an envelope on an
order with nothing else for the shop to send. A letter is a `wp_fst_shipments` row with carrier
`usps_letter`, its barcode as the tracking number and no order lines. To the Shipments box a row
with no order lines is a box that holds every item, so until v1.28.1 one letter marked every item
shipped, took away Add Shipment and "How it went out", counted as a box with no cost, used up one
of Packing's boxes, and showed a card with a "#" link, Re-check and a Remove that left
ShipTracker's own record of the letter behind.

- **Letters are left out of everything worked out from the boxes**: `resolve_shipments()` and
  `FisHotel_Shipment_Cost::order_boxes()` skip `usps_letter` rows, so the items shipped, the box
  cards, the costs line ("N boxes have no cost yet"), packing, Packing's "Box 2 of 3", the orders
  that went in this order's box, and "How it went out" (offered while the order has no box) are
  the boxes' only. `box_fish_count()` skips them too.
- **Each letter is one plain line under the boxes**, with no link and no buttons:
  `Sticker letter · mailed — managed in USPS Letter Tracking` ("Sticker letter" when ShipTracker
  recorded stickers inside it — `FST_Letters::get_by_shipment()->contents` is `sticker` — and
  "Letter" for anything else; with no record the order's `_fishotel_sticker_mail_letter` flag
  decides; "label printed, not mailed yet", "mailed", "likely
  delivered", "coming back to us" or "mailed, USPS reports a problem"; on a combined order with
  `(source: #N)` — since v1.32.1 `on its own order, #N`, the number a link). The line is there so the box does not read "No shipments yet" as if nothing
  went out; the letter itself is printed, voided and regenerated in ShipTracker's "USPS Letter
  Tracking" box (`fst-letter`), which keeps its own record — a Remove here would orphan it.
- **A letter does not lock the customer's delivery date or stop an address change**: the
  self-serve date change (`FisHotel_Self_Serve_Date::can_change()` / `lock_reason()`, which look
  at every order of a combined box) and the My Account address update
  (`FisHotel_Address_Propagation::has_shipment_in_motion()`) count boxes only. Before, a sticker
  letter on the EA-only order of a combined box locked the fish order's date as "shipped", and a
  fish order with only a letter stopped taking address changes. A real box still locks both.
- **ShipTracker 1.9.18 and older** have no letters: the box is what it was.
- **v1.32.1**: the finished ShipTracker v1.10.0 lists the order's sticker lines on the letter's
  row and counts them as shipped; the box now shows those lines as mailed by letter (the
  section "A sticker that went by letter is not left to ship", at the top of this list). The
  line above "How it went out" then reads "No box has gone out yet — only the letter listed
  below."

`php tests/shipments-letters-render-test.php` renders the real box for a fish order with a box
and a sticker letter, a letter before any box, a letter-only EA order, a combined order and a
sticker letter on an order without the flag, and checks that apart from the letter line each
page is the page without the letter. `php tests/letters-customer-locks-test.php` runs the date
lock and the address check with a letter on a combined box's EA-only order and on a fish order.

### Dates read month-day-year (v1.30.1 — inc/us-dates.php)
In the United States a date is written month, day, year. Wherever the theme printed a date as
digits with the year first (`2026-11-27`), a person now reads `11-27-26`. Dates already written
in words ("Friday, November 27, 2026", "Nov 27") are left as they are, and nothing that is
stored or sent changes.

**One helper, `FisHotel_Theme_US_Dates`** (pure: no WordPress, no clock, no time zone — the digits
are moved as text, so a date can never slip to the day before or after):

| Call | Gives |
|---|---|
| `show( '2026-11-27' )` | `11-27-26` (empty stays empty; text that is not a real date is shown as stored) |
| `show_datetime( '2026-10-17 14:03 EDT' )` | `10-17-26 14:03 EDT` — the time and zone exactly as stored |
| `parse( '11/27/26' )` | `2026-11-27`. Reads MM-DD-YY, MM/DD/YY, MM-DD-YYYY, M/D/YY and YYYY-MM-DD; a two-digit year is 20YY; `''` for nothing typed; `null` for a date that does not exist (02-30-26, month 13) — never changed into a nearby one |
| `refusal( '02-30-26' )` | the one sentence to show for a refused date |

To write dates another way later, change `write()` in that file — nothing else builds the form.
The Batch Manager and Misc plugins carry the same helper under their own names. The theme has no
script that shows a date as digits, so there is no JavaScript twin, and no screen of the theme
takes a typed date, so `parse()` is there for the day one does.

**Where it shows**

| Where | Before | Now |
|---|---|---|
| Order note when a customer changes their delivery date (also on every order of a combined box) | `…date change: 2026-12-03 → 2026-12-08.` | `…date change: 12-03-26 → 12-08-26.` |
| E-mail to staff "Delivery date changed" | `Old date: 2026-12-03` / `New date: 2026-12-08` | `Old date: 12-03-26` / `New date: 12-08-26` |
| Order notes when an order joins a combined box | `Delivery date moved to 2026-12-01 — … (was 2026-12-09).`, `Requested delivery date 2026-12-09 superseded …, which ships on 2026-12-01.` | the same sentences with `12-01-26`, `12-09-26` |
| Medication terms: the wp-admin "Medication terms" box, the line in the order e-mails, My Account → an order, the PDF invoice / packing slip and the EA packing slip | `Medication terms accepted 2026-10-17 14:03 EDT` | `Medication terms accepted 10-17-26 14:03 EDT` |

In the narrow Order notes column of the order screen, a date such as `12-08-26` stays on one line
instead of breaking at its hyphen ("12-" / "08-26"), whichever plugin wrote the note: wp-admin
shows each note through `keep_together()`, which wraps the date in `<span class="fishotel-date">`
(styled `white-space:nowrap`). Only what is shown changes; the note as stored is untouched.

A year typed with two digits in the QT Scheduler's calendar ("26", which the browser writes as
the year 0026) is read as 2026, and a day typed with a leading zero (12 03 26) is no longer
snapped back to today half-way through: an empty field is only set to today once the person
leaves it. `parse()` refuses years outside 1900–2100.

The medication terms line is the one place customers saw a year-first date. "terms v2026-10" in
that line is the name of the terms version, not a date, and stays.

**What does not change**: `_fishotel_shipping_date` and the `_fishotel_*_orig_ship_date` backups,
the `new_date` the My Account picker sends and gets back, the terms record
(`accepted_at_local` is still stored as `2026-10-17 14:03 EDT`, `accepted_at_utc` and
`accepted_at` as before — the record is formatted when shown, through
`FisHotel_Med_Terms::accepted_time()`, never rewritten), the QT Scheduler's calendar file, and
every sort that compares the stored dates. Notes and e-mails already written are stored text and
stay as written.

**Picking a date**: the theme has two places, both for customers and both already calendars or
worded lists — the QT Scheduler's "Day 1 starts on" (the browser's own calendar) and My Account →
Change Delivery Date (a list of the days on offer, in words). No wp-admin screen of the theme
asks for a date; `tests/us-dates-screens-test.php` fails if a pop-up question (`prompt()`) or a
text box with a date pattern is ever added.

**Left as they are, on purpose**: the local pickup line in the Shipments box ("Marked …") and the
dates on the customer's account pages follow WordPress → Settings → General → Date Format, which
writes them in words unless that setting is changed.

`php tests/us-dates-test.php` covers the helper (every form a person may type, two-digit years,
impossible dates, empty, the minutes around midnight, the two days the clocks change, every day
of 2026 with the server in seven time zones). `php tests/us-dates-screens-test.php` runs the real
date change, the combined-box notes and every medication terms line against stand-ins and pins
both what is read (month-day-year) and what is saved or sent (year first).

## Build Phases

- **Phase 1** ✅ Foundation — Design system, meta fields, variation display
- **Phase 2** ✅ Templates — header.php, single-product.php, archive-product.php, woocommerce.css
- **Phase 3** ✅ Homepage, cart/checkout styling, admin settings pages
- **Phase 4** 🔄 Mobile polish, performance, go live

Current status and remaining work: see `FISHOTEL-PROJECT-STATUS.md`.

## Staging

Live at: `Staging-fishotel` on Cloudways (fishotel-server, Atlanta)

## Notes for Claude

When continuing this project, tell Claude:
> "Continue the FisHotel theme — check the GitHub repo at Dierks27/FisHotel-Theme for current state"

Key decisions made:
- Base grey is exactly `#252525` — do NOT change this
- Montserrat is the existing site font — keep it as primary
- Roboto Slab for display headers (Safari2 influence)
- ALL CAPS for product names — retro personality
- Centered logo nav (Safari2 influence)
- No RevSlider, no Elementor, no TRX Addons — clean slate
- WooCommerce variable products with Phase/Color/Size/Sex attributes
