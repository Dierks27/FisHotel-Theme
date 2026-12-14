/**
 * Header dropdown panels stay clear of the logo and inside the window (v1.36.1).
 *
 * Run: `node tests/header-panel-place.test.js` from the theme root. No
 * dependencies, exits non-zero on failure.
 *
 * assets/js/main.js exports the decision:
 *   navPanelPlace({ side, li: {left, right}, panel: {left, width},
 *                   logo: {left, right}, view, edge?, gap? })
 *     → null                (the panel stays where the CSS put it)
 *     | { left }            (the panel's left, from the link's <li> left edge)
 *     | { left, width }     (the room is narrower than the panel: it fills the room)
 *
 * The rules: a panel that is clear of the logo (16px kept) and inside the
 * window (8px kept) is left alone; otherwise it is lined up with its link's
 * far edge from the logo (the left menu's panel ends where its link ends,
 * the right menu's starts where its link starts), or else with the link's
 * other edge; when neither fits it goes as close to the link as the room
 * allows; with less room than the panel it is made as wide as the room
 * (never narrower than 140px); with less than that it stays inside the
 * window.
 *
 * Geometry is invented, in window pixels.
 *
 * @package fishotel-theme
 */
'use strict';

var assert = require('assert');
var path = require('path');

var mod = require(path.join(__dirname, '..', 'assets/js/main.js'));
assert.strictEqual(typeof mod.navPanelPlace, 'function', 'navPanelPlace exported');
var place = mod.navPanelPlace;

var checks = 0;
function same(actual, expected, label) {
  assert.deepStrictEqual(actual, expected, label);
  checks++;
}

// A 1240px window: logo (with its tagline) from 515 to 725.
var LOGO = { left: 515, right: 725 }, VIEW = 1240;
function left(li, panelLeft, w) {
  return place({ side: 'left', li: li, panel: { left: panelLeft, width: w || 220 }, logo: LOGO, view: VIEW });
}
function right(li, panelLeft, w) {
  return place({ side: 'right', li: li, panel: { left: panelLeft, width: w || 220 }, logo: LOGO, view: VIEW });
}
// Where the panel ends up, in window pixels.
function at(li, r, cssLeft) { return r === null ? cssLeft : li.left + r.left; }

// ── Left menu ──────────────────────────────────────────────────────────
// Clear of the logo, opened rightwards as the CSS does: left alone.
var shop = { left: 120, right: 160 };
same(left(shop, 120), null, 'left: a far link opening rightwards is left alone');

// The link next to the logo, opened leftwards by the CSS: left alone.
var about = { left: 390, right: 475 };
same(left(about, 475 - 220), null, 'left: the last link opening leftwards is left alone');

// A middle link opening rightwards would run over the logo → lined up with its own right edge.
var faq = { left: 300, right: 345 };
var r = left(faq, 300);
same(r, { left: 345 - 220 - 300 }, 'left: a middle link over the logo opens leftwards from its own right edge');
same(at(faq, r) + 220 <= LOGO.left - 16, true, 'left: …and ends clear of the logo');

// The same link without a CSS rule (no-JS default was rightwards) but the
// window is narrow: neither direction fits → as close to the link as the room allows.
var narrowLogo = { left: 290, right: 350 };
var tools = { left: 130, right: 190 };
r = place({ side: 'left', li: tools, panel: { left: 130, width: 220 }, logo: narrowLogo, view: 769 });
same(r, { left: 8 - 130 }, 'left: no direction fits → starts 8px from the window edge');
var x = at(tools, r);
same(x >= 8 && x + 220 <= narrowLogo.left - 16, true, 'left: …inside the window and clear of the logo');

// Less room than the panel: the panel fills the room (8px from the window
// edge to 16px before the logo).
r = place({ side: 'left', li: tools, panel: { left: 130, width: 300 }, logo: narrowLogo, view: 769 });
same(r, { left: 8 - 130, width: 290 - 16 - 8 }, 'left: less room than the panel → as wide as the room');
r = place({ side: 'right', li: { left: 600, right: 640 }, panel: { left: 600, width: 260 }, logo: { left: 470, right: 590 }, view: 800 });
same(r, { left: 606 - 600, width: 792 - 606 }, 'right: less room than the panel → as wide as the room');

// Hardly any room (under 140px): at least inside the window.
r = place({ side: 'left', li: { left: 20, right: 60 }, panel: { left: 20, width: 220 }, logo: { left: 120, right: 200 }, view: 769 });
same(r, { left: 8 - 20 }, 'left: under 140px of room → stays inside the window');
r = place({ side: 'left', li: { left: 20, right: 60 }, panel: { left: 20, width: 220 }, logo: { left: 120, right: 200 }, view: 769, min: 60 });
same(r, { left: 8 - 20, width: 96 }, 'left: the narrowest width can be given');

// A crowded left menu: the first link opening leftwards would leave the window.
var first = { left: 40, right: 90 };
r = left(first, 90 - 220);
same(r, { left: 0 }, 'left: off the window → lined up with its own left edge');

// ── Right menu ─────────────────────────────────────────────────────────
// The first link (CSS: rightwards) is clear already.
var events = { left: 765, right: 830 };
same(right(events, 765), null, 'right: the first link opening rightwards is left alone');

// A middle link opening leftwards (the 1.36.0 rule) would run over the logo → rightwards.
var news = { left: 862, right: 960 };
r = right(news, 960 - 220);
same(r, { left: 0 }, 'right: over the logo → lined up with its own left edge');

// The last link near the icons, opening leftwards: clear, left alone.
var contact = { left: 1000, right: 1070 };
same(right(contact, 1070 - 220), null, 'right: a far link opening leftwards is left alone');

// A link near the window's right edge opening rightwards would leave the window → leftwards.
var edge = { left: 1100, right: 1180 };
r = right(edge, 1100);
same(r, { left: 1180 - 220 - 1100 }, 'right: off the window → lined up with its own right edge');

// Room on neither side of the link: pushed in from the window edge.
r = place({ side: 'right', li: { left: 600, right: 640 }, panel: { left: 600, width: 220 }, logo: { left: 470, right: 530 }, view: 800 });
same(r, { left: 800 - 8 - 220 - 600 }, 'right: no direction fits → ends 8px from the window edge');
x = 600 + r.left;
same(x >= 530 + 16 && x + 220 <= 792, true, 'right: …inside the window and clear of the logo');

// The edge away from the logo comes first: a wide link where both of its
// edges would fit, and the panel's CSS place (shifted, as another stylesheet
// might do) covers the logo.
var wideL = { left: 240, right: 480 };
same(left(wideL, 290), { left: 480 - 220 - 240 }, 'left: both edges fit → lined up with the edge away from the logo (its right)');
var wideR = { left: 760, right: 1000 };
same(right(wideR, 730), { left: 0 }, 'right: both edges fit → lined up with the edge away from the logo (its left)');

// ── Any link, any width: the result is always inside the window, and clear
// of the logo whenever there is room for it. ─────────────────────────────
var n = 0;
for (var view = 769; view <= 1920; view += 37) {
  for (var shift = -200; shift <= 200; shift += 100) {
  var mid = view / 2 + shift;
  var logo = { left: mid - 60, right: mid + 60 };
  for (var side = 0; side < 2; side++) {
    for (var lx = 0; lx < view; lx += 23) {
      var li = { left: lx, right: lx + 55 };
      if (side === 0 ? li.right > logo.left - 40 : li.left < logo.right + 40) continue;
      for (var w = 180; w <= 320; w += 70) {
        for (var css = 0; css < 2; css++) {
          var cssLeft = css ? li.left : li.right - w;
          var g = { side: side ? 'right' : 'left', li: li, panel: { left: cssLeft, width: w }, logo: logo, view: view };
          var res = place(g);
          var p = res === null ? cssLeft : li.left + res.left;
          var pw = res && res.width != null ? res.width : w;
          var lo = side ? logo.right + 16 : 8, hi = side ? view - 8 : logo.left - 16;
          assert.ok(p >= -0.01 && p + pw <= view + 0.01, 'inside the window ' + JSON.stringify(g));
          assert.ok(pw <= w && (pw === w || pw >= 140), 'never wider, never under 140px ' + JSON.stringify(g));
          if (hi - lo >= 140) {
            assert.ok(p >= lo - 0.51 && p + pw <= hi + 0.51, 'clear of the logo ' + JSON.stringify(g) + ' → ' + p + ' +' + pw);
          }
          n++;
        }
      }
    }
  }
  }
}
assert.ok(n > 5000, 'enough cases (' + n + ')');
checks++;

console.log('header-panel-place: ' + checks + ' checks passed (' + n + ' generated cases).');
