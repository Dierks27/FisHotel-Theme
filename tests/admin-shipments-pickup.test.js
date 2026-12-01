/**
 * Shipments meta box — local pickup (theme v1.33.0).
 *
 * Run: `node tests/admin-shipments-pickup.test.js` from the theme root. No
 * dependencies, exits non-zero on failure.
 *
 * assets/js/admin-shipments.js exports two pure helpers for it:
 *   pickupCollectedFields( v )  → what "Collected — complete the order" posts
 *                                 (wp_ajax_fishotel_pickup_collected)
 *   shipModeActionsHidden( picked, stored, hasCollected )
 *                               → whether the plain Save of "How it went out" is hidden
 *
 * The rules: Collected posts the order, this order's nonce and — only when
 * the packing block was read — the packing as a JSON string; never a date,
 * a mode or another order (the theme fixes those). While Local pickup is
 * picked on a pickup order the Collected button does the work, so the
 * plain Save stays hidden; any other choice brings it back, as before.
 *
 * @package fishotel-theme
 */
'use strict';

var assert = require('assert');
var path = require('path');

var mod = require(path.join(__dirname, '..', 'assets/js/admin-shipments.js'));
['pickupCollectedFields', 'shipModeActionsHidden'].forEach(function (name) {
  assert.strictEqual(typeof mod[name], 'function', name + ' exported');
});

var checks = 0;
function same(actual, expected, label) {
  assert.deepStrictEqual(actual, expected, label);
  checks++;
}

var packing = { lines: [{ supply_id: 3, qty: '4' }], foam_cost: '0.00', paper_cost: '0.00' };

same(mod.pickupCollectedFields({ orderId: '6101', nonce: 'abc', materials: packing }),
  { action: 'fishotel_pickup_collected', nonce: 'abc', order_id: '6101', materials: JSON.stringify(packing) },
  'the order, its nonce and the packing as JSON');
same(mod.pickupCollectedFields({ orderId: ' 6101 ', nonce: 'abc', materials: null }),
  { action: 'fishotel_pickup_collected', nonce: 'abc', order_id: '6101' },
  'no packing read: none is sent (ShipTracker then leaves the packing alone)');
same(Object.keys(mod.pickupCollectedFields({ orderId: '6101', nonce: 'abc', materials: packing, date: '2026-01-01', mode: 'with_order', withOrder: '7' })).sort(),
  ['action', 'materials', 'nonce', 'order_id'],
  'never a date, a mode or another order');
same(mod.pickupCollectedFields(null), { action: 'fishotel_pickup_collected', nonce: '', order_id: '' }, 'nothing given: empty fields, no crash');

same(mod.shipModeActionsHidden('label', 'label', false), true, 'with a label and nothing stored: hidden, as before');
same(mod.shipModeActionsHidden('local', 'label', false), false, 'local pickup picked on an order that is no pickup: Save shown, as before');
same(mod.shipModeActionsHidden('with_order', 'label', false), false, 'went in another box: Save shown, as before');
same(mod.shipModeActionsHidden('label', 'local', false), false, 'a stored mark can be cleared: Save shown, as before');
same(mod.shipModeActionsHidden('local', 'label', true), true, 'a pickup order on Local pickup: Collected does it, Save hidden');
same(mod.shipModeActionsHidden('with_order', 'label', true), false, 'a pickup order put on another box: Save shown');
same(mod.shipModeActionsHidden('label', 'label', true), true, 'a pickup order put on "with a label": hidden, as before');

console.log('admin-shipments-pickup: OK (' + checks + ' checks — Collected posts order, nonce and packing only; Save hidden only while Collected does the work)');
