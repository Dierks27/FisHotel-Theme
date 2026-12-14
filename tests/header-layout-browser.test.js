/**
 * The desktop header's layout A in a real browser (v1.36.1).
 *
 * Run: `node tests/header-layout-browser.test.js` from the theme root. Needs
 * Playwright with its Chromium; where they are not installed (as in CI) it
 * prints SKIPPED and exits 0. Exits non-zero on failure.
 *
 * It draws the header's markup (the shape header.php prints: the two menus,
 * the logo with its tagline, the account / cart icons) with the theme's own
 * assets/css/main.css and assets/js/main.js, every request blocked, and
 * checks at widths 769–1920, normal and scrolled (compact), with 1 to 4
 * links a side:
 *   - the last left link and the first right link are the same distance
 *     from the logo (its tagline included), at least the grid's 40px;
 *   - the links keep their 32px spacing;
 *   - the icons stay where they were (the far right) with at least 32 + 20px
 *     before them;
 *   - the links do not move sideways when the header shrinks on scroll
 *     (1.36.0's links never did; at 769–1100px the logo box is only as wide
 *     as the logo picture, which shrinks);
 *   - nothing makes the page wider than the window where the same header
 *     without the layout-A rules (1.36.0's layout, made here by taking the
 *     block out of main.css) fits: a very crowded header at 769–800px
 *     overflowed before too;
 *   - a dropdown on any link (first, middle, last, only; either side), opened
 *     by hover and by keyboard focus, is open, inside the window and clear
 *     of the logo and its tagline.
 * The menu words and the logo are invented.
 *
 * @package fishotel-theme
 */
'use strict';

var fs = require('fs');
var path = require('path');

var pw = null;
try {
  pw = require('playwright');
} catch (e) {
  try {
    pw = require(path.join(path.dirname(process.execPath), '..', 'lib', 'node_modules', 'playwright'));
  } catch (e2) {
    pw = null;
  }
}
if (!pw) {
  console.log('header-layout-browser: SKIPPED (Playwright is not installed)');
  process.exit(0);
}

var root = path.join(__dirname, '..');
var css = fs.readFileSync(path.join(root, 'assets/css/main.css'), 'utf8');
// 1.36.0's layout for comparison: main.css without the layout-A block.
var LAYOUT_A = /\/\* Header layout A \(1\.36\.1\)[\s\S]*?\*\/\s*@media \(min-width: 769px\) \{(?:[^{}]*\{[^{}]*\})*[^{}]*\}\s*/;
if (!LAYOUT_A.test(css)) {
  console.error('header-layout-browser: the "Header layout A (1.36.1)" block is not in main.css');
  process.exit(1);
}
var cssBefore = css.replace(LAYOUT_A, '');
var js = fs.readFileSync(path.join(root, 'assets/js/main.js'), 'utf8');

var LOGO = 'data:image/svg+xml,' + encodeURIComponent(
  '<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80"><rect width="80" height="80" fill="#d4a574"/></svg>');

function menu(spec) {
  return spec.split('|').map(function (entry, i) {
    var parts = entry.split('>');
    var title = parts.shift();
    var kids = parts.map(function (c) {
      return '<li class="menu-item"><a href="#' + c.replace(/\W/g, '') + '">' + c + '</a></li>';
    }).join('');
    return '<li class="menu-item menu-item-' + (i + 1) + (kids ? ' menu-item-has-children' : '') + '">' +
      '<a href="#' + title.replace(/\W/g, '') + '">' + title + '</a>' + (kids ? '<ul class="sub-menu">' + kids + '</ul>' : '') + '</li>';
  }).join('');
}

function page(left, right, compact, before) {
  return '<!doctype html><html><head><meta charset="utf-8"><style>' + (before ? cssBefore : css) + '</style>' +
    '<style>*,*::before,*::after{transition:none!important;animation:none!important}</style></head><body>' +
    '<header class="site-header' + (compact ? ' site-header--compact' : '') + '" id="masthead"><div class="site-header__inner">' +
    '<nav class="site-header__nav site-header__nav--left"><ul class="site-header__menu">' + menu(left) + '</ul></nav>' +
    '<a href="#home" class="site-logo"><img src="' + LOGO + '" alt="Logo" class="site-logo__img custom-logo" width="80" height="80">' +
    '<span class="site-logo__tagline">We test. You read.</span></a>' +
    '<nav class="site-header__nav site-header__nav--right"><ul class="site-header__menu">' + menu(right) + '</ul>' +
    '<div class="site-header__icons"><a href="#account" class="site-header__icon site-header__icon--account" aria-label="My Account">' +
    '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/></svg></a>' +
    '<a href="#cart" class="site-header__icon site-header__icon--cart" aria-label="View Cart">' +
    '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l-1 12H6z"/></svg>' +
    '<span class="site-header__icon-count fishotel-cart-count" data-count="3">3</span></a></div></nav>' +
    '<button class="site-header__toggle" aria-label="Menu" aria-expanded="false"><span></span><span></span><span></span></button>' +
    '</div></header><main style="height:3000px"></main>' +
    // main.js runs with a stand-in jQuery whose ready() does nothing: only
    // the header's own (jQuery-free) dropdown placement is under test.
    '<script>window.jQuery=function(){return{ready:function(){}}};</script><script>' + js + '</script></body></html>';
}

var L = ['Shop', 'Livestock', 'FAQ', 'About Us'], R = ['Events', 'Newsletter', 'Contact', 'Blog'];
var KIDS = '>Fish Finder>Tank Calculator';
function words(pool, n, dd) {
  return pool.slice(0, n).map(function (w, i) { return i === dd ? w + KIDS : w; }).join('|');
}
var CASES = [];
[[1, 1], [2, 2], [3, 3], [4, 4], [4, 1], [1, 4], [2, 4], [4, 3]].forEach(function (c) {
  CASES.push({ name: c[0] + '/' + c[1], left: words(L, c[0], -1), right: words(R, c[1], -1) });
});
for (var n = 1; n <= 4; n++) {
  for (var pos = 0; pos < n; pos++) {
    CASES.push({ name: 'dropdown left ' + (pos + 1) + ' of ' + n, left: words(L, n, pos), right: words(R, 3, -1), dd: true });
    CASES.push({ name: 'dropdown right ' + (pos + 1) + ' of ' + n, left: words(L, 4, -1), right: words(R, n, pos), dd: true });
  }
}
CASES.push({ name: 'dropdown on the 4th left link, 5th hidden', left: words(L, 4, 3) + '|Extra', right: words(R, 3, -1), dd: true });

var WIDTHS = [769, 800, 880, 960, 1024, 1029, 1100, 1101, 1240, 1440, 1920];
var failures = [];
var checks = 0;
var crowded = 0;
var linksAt = {}; // case @ width -> the links' left edges in the normal header.
function expect(ok, label) { checks++; if (!ok) failures.push(label); }

(async function () {
  var browser;
  try {
    browser = await pw.chromium.launch();
  } catch (e) {
    console.log('header-layout-browser: SKIPPED (no Chromium for Playwright: ' + String(e.message).split('\n')[0] + ')');
    process.exit(0);
  }
  var ctx = await browser.newContext({ viewport: { width: 1240, height: 800 } });
  await ctx.route('**/*', function (r) { return r.abort(); });
  var p = await ctx.newPage();
  var pb = await ctx.newPage();
  function iconsAndWidth(pg) {
    return pg.evaluate(function () {
      var vw = document.documentElement.clientWidth;
      return { icR: document.querySelector('.site-header__icons').getBoundingClientRect().right,
        fit: document.documentElement.scrollWidth <= vw };
    });
  }
  for (var c = 0; c < CASES.length; c++) {
    var k = CASES[c];
    for (var compact = 0; compact < 2; compact++) {
      await p.setContent(page(k.left, k.right, !!compact));
      await pb.setContent(page(k.left, k.right, !!compact, true));
      for (var wi = 0; wi < WIDTHS.length; wi++) {
        var w = WIDTHS[wi];
        await p.setViewportSize({ width: w, height: 800 });
        await pb.setViewportSize({ width: w, height: 800 });
        var before = await iconsAndWidth(pb);
        var tag = k.name + ' @' + w + (compact ? ' scrolled' : '');
        var m = await p.evaluate(function () {
          function R(e) { var r = e.getBoundingClientRect(); return { l: r.left, r: r.right }; }
          function shown(e) { return getComputedStyle(e).display !== 'none'; }
          var la = [].slice.call(document.querySelectorAll('.site-header__nav--left .site-header__menu > li')).filter(shown).map(function (li) { return R(li.querySelector('a')); });
          var ra = [].slice.call(document.querySelectorAll('.site-header__nav--right .site-header__menu > li')).filter(shown).map(function (li) { return R(li.querySelector('a')); });
          var logo = R(document.querySelector('.site-logo'));
          var ic = R(document.querySelector('.site-header__icons'));
          var between = [];
          [la, ra].forEach(function (a) { for (var i = 1; i < a.length; i++) between.push(a[i].l - a[i - 1].r); });
          return { la: la, ra: ra, logo: logo, ic: ic, between: between, vw: document.documentElement.clientWidth, docW: document.documentElement.scrollWidth,
            pad: parseFloat(getComputedStyle(document.querySelector('.site-header__inner')).paddingRight) };
        });
        var xs = m.la.concat(m.ra).map(function (a) { return a.l; });
        if (!compact) {
          linksAt[k.name + '@' + w] = xs;
        } else {
          var was = linksAt[k.name + '@' + w];
          expect(was && was.every(function (x, i) { return Math.abs(x - xs[i]) <= 0.6; }),
            tag + ': links stay put when the header shrinks (' + (was || []).map(function (x) { return x.toFixed(1); }).join(',') + ' -> ' + xs.map(function (x) { return x.toFixed(1); }).join(',') + ')');
        }
        var gl = m.logo.l - m.la[m.la.length - 1].r, gr = m.ra[0].l - m.logo.r;
        expect(Math.abs(gl - gr) <= 1, tag + ': same gap at the logo (' + gl.toFixed(1) + ' / ' + gr.toFixed(1) + ')');
        expect(gl >= 39.5 && gr >= 39.5, tag + ': at least 40px at the logo (' + gl.toFixed(1) + ' / ' + gr.toFixed(1) + ')');
        expect(m.between.every(function (b) { return Math.abs(b - 32) <= 0.6; }), tag + ': links 32px apart (' + m.between.join(', ') + ')');
        expect(m.ic.l - m.ra[m.ra.length - 1].r >= 51.5, tag + ': icons keep 32 + 20px (' + (m.ic.l - m.ra[m.ra.length - 1].r).toFixed(1) + ')');
        expect(Math.abs(m.ic.r - before.icR) <= 0.6, tag + ': icons where they were (' + m.ic.r.toFixed(1) + ', before ' + before.icR.toFixed(1) + ')');
        if (before.fit) {
          expect(m.docW <= m.vw, tag + ': page no wider than the window (' + m.docW + ' > ' + m.vw + ')');
        } else {
          crowded++;
        }
        if (!k.dd) continue;
        for (var how = 0; how < 2; how++) {
          var li = await p.$('.site-header__nav .site-header__menu > li.menu-item-has-children');
          if (how === 0) { await li.hover(); } else { await li.evaluate(function (e) { e.querySelector('a').focus(); }); }
          var d = await p.evaluate(function () {
            function R(e) { var r = e.getBoundingClientRect(); return { l: r.left, r: r.right, t: r.top, b: r.bottom }; }
            var li = document.querySelector('.site-header__nav .site-header__menu > li.menu-item-has-children');
            var sm = li.querySelector('.sub-menu'), cs = getComputedStyle(sm), s = R(sm);
            var img = R(document.querySelector('.site-logo img')), tg = document.querySelector('.site-logo__tagline');
            var t = getComputedStyle(tg).display !== 'none' && getComputedStyle(tg).opacity !== '0' ? R(tg) : null;
            function ov(x, y) { return !!(y && x.l < y.r && x.r > y.l && x.t < y.b && x.b > y.t); }
            return { open: cs.visibility === 'visible' && cs.opacity === '1', s: s, overImg: ov(s, img), overTag: ov(s, t), vw: document.documentElement.clientWidth };
          });
          var dt = tag + (how ? ' focus' : ' hover');
          expect(d.open, dt + ': the panel opens');
          expect(d.s.l >= 0 && d.s.r <= d.vw, dt + ': the panel stays in the window (' + d.s.l.toFixed(1) + '–' + d.s.r.toFixed(1) + ')');
          expect(!d.overImg && !d.overTag, dt + ': the panel is clear of the logo and tagline');
          await p.mouse.move(5, 700);
          await p.evaluate(function () { if (document.activeElement) document.activeElement.blur(); });
        }
      }
    }
  }
  await browser.close();
  if (failures.length) {
    console.log(failures.slice(0, 400).join('\n'));
    console.log('header-layout-browser: ' + failures.length + ' of ' + checks + ' checks FAILED');
    process.exit(1);
  }
  console.log('header-layout-browser: ' + checks + ' checks passed (' + crowded + ' crowded cases were too wide without layout A too: page width not judged).');
})().catch(function (e) { console.error(e); process.exit(1); });
