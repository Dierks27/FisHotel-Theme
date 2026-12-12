/**
 * Shipments meta box — a line that is not in the box (theme v1.36.0).
 *
 * Run: `node tests/admin-shipments-not-shipped.test.js` from the theme
 * root. No dependencies, exits non-zero on failure.
 *
 * ShipTracker marks an order Shipped only when every line of it is in a
 * shipment. A gift card (or another item that is not shipped) is never in
 * the box, so the Add Shipment form sends it along with the order's other
 * lines: itemsToSend( lines ) gives the ids to post, where each line is
 * { id, source, checked, notShipped }:
 *   - every ticked line is sent;
 *   - a line marked notShipped is sent too when a line of the SAME order is
 *     ticked (never for an order with nothing ticked);
 *   - nothing else changes: with no line marked notShipped the ids are the
 *     ticked ones, in the same order.
 *
 * @package fishotel-theme
 */
'use strict';

var assert = require('assert');
var path = require('path');
var mod = require(path.join(__dirname, '..', 'assets/js/admin-shipments.js'));

assert.strictEqual(typeof mod.itemsToSend, 'function', 'itemsToSend exported');

var checks = 0;
function same(actual, expected, label) {
  assert.deepStrictEqual(actual, expected, label);
  checks++;
}

same(mod.itemsToSend([]), [], 'nothing ticked: nothing sent');
same(mod.itemsToSend([
  { id: '11', source: '7201', checked: true, notShipped: false },
  { id: '12', source: '7201', checked: false, notShipped: true },
  { id: '21', source: '7202', checked: true, notShipped: false }
]), [11, 21, 12], 'the gift card goes with the fish of its own order');
same(mod.itemsToSend([
  { id: '11', source: '7201', checked: false, notShipped: false },
  { id: '12', source: '7201', checked: false, notShipped: true },
  { id: '21', source: '7202', checked: true, notShipped: false }
]), [21], 'an order with nothing ticked sends nothing, its gift card neither');
same(mod.itemsToSend([
  { id: '11', source: '7201', checked: true, notShipped: false },
  { id: '12', source: '7201', checked: true, notShipped: true }
]), [11, 12], 'a gift card ticked by hand is sent once');
same(mod.itemsToSend([
  { id: '12', source: '7201', checked: true, notShipped: true }
]), [12], 'a gift card ticked on its own is sent (staff chose it)');
same(mod.itemsToSend([
  { id: '12', source: '7201', checked: true, notShipped: true },
  { id: '13', source: '7201', checked: false, notShipped: true },
  { id: '11', source: '7201', checked: false, notShipped: false }
]), [12], 'a gift card ticked by hand does not pull in the order\'s other gift card (only a line in the box does)');
same(mod.itemsToSend([
  { id: '31', source: '7300', checked: true, notShipped: false },
  { id: '32', source: '7300', checked: true, notShipped: false },
  { id: '33', source: '7300', checked: false, notShipped: false }
]), [31, 32], 'no line marked: exactly the ticked lines, as before');
same(mod.itemsToSend([
  { id: 'x', source: '7300', checked: true, notShipped: false },
  { id: '0', source: '7300', checked: true, notShipped: false }
]), [], 'ids that are not numbers above 0 are never sent');

console.log('admin-shipments-not-shipped: ' + checks + ' checks passed');
