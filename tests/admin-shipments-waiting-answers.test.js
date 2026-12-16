/**
 * Shipments meta box — ShipTracker's answers about a waiting shipping cost
 * (theme 1.36.2, round 2; ShipTracker 1.10.2).
 *
 * Run: `node tests/admin-shipments-waiting-answers.test.js` from the theme
 * root. No dependencies, exits non-zero on failure.
 *
 * assets/js/admin-shipments.js exports the pure helpers behind it:
 *   addReloadDelay( fields )      → how long Add Shipment's answer stays on the
 *                                   screen before the box is drawn again: 800 ms
 *                                   as before, 4000 ms when use_waiting_cost was
 *                                   sent (ShipTracker's sentence about the cost
 *                                   is shown as it comes, nothing added)
 *   useWaitingRequest( v )        → "Use the waiting cost" on a card: also
 *                                   waiting_from_order_id, the order whose cost
 *                                   the button names (data-waiting-order-id)
 *   removeAnswer( response )      → what Remove shows before the page is drawn
 *                                   again: ShipTracker's message when it says
 *                                   more than "Tracking removed." (the cost
 *                                   waits again / went with the box), shown for
 *                                   4000 ms; else nothing and at once, as before
 *                                   (also with ShipTracker 1.10.1's plain string)
 *
 * The amounts and ids are invented.
 *
 * @package fishotel-theme
 */
'use strict';

var assert = require('assert');
var path = require('path');

var mod = require(path.join(__dirname, '..', 'assets/js/admin-shipments.js'));
['addReloadDelay', 'useWaitingRequest', 'removeAnswer'].forEach(function (name) {
  assert.strictEqual(typeof mod[name], 'function', name + ' exported');
});

var checks = 0;
function same(actual, expected, label) {
  assert.deepStrictEqual(actual, expected, label);
  checks++;
}

// ── addReloadDelay ─────────────────────────────────────────────────────
same(mod.addReloadDelay({ label_cost: '18.40' }), 800, 'a typed cost: 800 ms, as before');
same(mod.addReloadDelay({}), 800, 'no cost: 800 ms, as before');
same(mod.addReloadDelay(null), 800, 'nothing: 800 ms');
same(mod.addReloadDelay({ use_waiting_cost: '1' }), 4000, 'use_waiting_cost sent: 4000 ms to read the sentence');
same(mod.addReloadDelay(mod.waitingAddFields({ label_cost: '1.00', box_dims: '12x12x12' }, true)), 4000, 'the tick box\'s fields: 4000 ms');
same(mod.addReloadDelay(mod.waitingAddFields({ label_cost: '1.00' }, false)), 800, 'the tick box off: 800 ms');

// ── useWaitingRequest ──────────────────────────────────────────────────
same(mod.useWaitingRequest({ nonce: 'n', shipmentId: 95, waitingFromOrderId: 7310 }), {
  action: 'fst_set_label_cost',
  nonce: 'n',
  shipment_id: '95',
  use_waiting_cost: '1',
  waiting_from_order_id: '7310'
}, 'the order whose cost the button names is sent');
same(mod.useWaitingRequest({ nonce: 'n', shipmentId: 89 }), {
  action: 'fst_set_label_cost',
  nonce: 'n',
  shipment_id: '89',
  use_waiting_cost: '1'
}, 'no order named on the button: the request of round 1');
same(mod.useWaitingRequest({ nonce: 'n', shipmentId: 89, waitingFromOrderId: '' }), {
  action: 'fst_set_label_cost',
  nonce: 'n',
  shipment_id: '89',
  use_waiting_cost: '1'
}, 'an empty order id is not sent');

// ── removeAnswer ───────────────────────────────────────────────────────
var back = 'Tracking removed. Its shipping cost $12.50 (EverythingAquatic) waits for a tracking number again.';
same(mod.removeAnswer({ success: true, data: { message: back, waiting_cost_back: true, waiting_cost_order_id: 7208 } }),
  { text: back, delay: 4000 }, 'the cost waits again: ShipTracker\'s message, 4000 ms');
var went = 'Tracking removed. Its shipping cost $12.50 went with it: another shipping cost is already waiting on this order.';
same(mod.removeAnswer({ success: true, data: { message: went, waiting_cost_back: false } }),
  { text: went, delay: 4000 }, 'the cost went with the box: the message, 4000 ms');
same(mod.removeAnswer({ success: true, data: { message: 'Tracking removed.', waiting_cost_back: false } }),
  { text: '', delay: 0 }, 'a plain removal (1.10.2): nothing shown, at once as before');
same(mod.removeAnswer({ success: true, data: 'Tracking removed.' }),
  { text: '', delay: 0 }, 'ShipTracker 1.10.1 (a string): nothing shown, at once as before');
same(mod.removeAnswer({ success: false, data: 'Shipment ID required.' }),
  { text: '', delay: 0 }, 'a refusal: drawn again at once, as before');
same(mod.removeAnswer(null), { text: '', delay: 0 }, 'no answer (network): at once, as before');

console.log('admin-shipments-waiting-answers: ' + checks + ' checks passed');
