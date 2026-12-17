/**
 * Shipments meta box — a shipping cost that waits for its tracking number
 * (theme 1.36.2, ShipTracker 1.10.2).
 *
 * Run: `node tests/admin-shipments-waiting.test.js` from the theme root. No
 * dependencies, exits non-zero on failure.
 *
 * assets/js/admin-shipments.js exports the pure helpers behind it:
 *   waitingTickStart( o )            → whether "This box is the one that cost
 *                                      $12.50" is ticked: ticked when a ticked
 *                                      line is a supplier line, when the order
 *                                      has no supplier lines, or when nothing
 *                                      is ticked; unticked when lines are
 *                                      ticked and none is a supplier line;
 *                                      once the person clicked it, their choice
 *   waitingAddFields( fields, use )  → what Add Shipment posts: with the tick,
 *                                      use_waiting_cost=1 and no label_cost /
 *                                      label_source; without it, exactly the
 *                                      fields it was given (1.36.1's post)
 *   waitingSaveRequest( v )          → Save of the row: fst_set_waiting_cost
 *                                      with the amount (and the source when the
 *                                      row has a dropdown); null with no amount
 *   waitingRemoveRequest( v )        → Remove: the same action, label_cost ''
 *   useWaitingRequest( v )           → "Use the waiting cost" on a box card:
 *                                      fst_set_label_cost with use_waiting_cost=1
 *                                      and nothing else
 *   waitingAnswer( response, fb )    → what the box shows after the answer:
 *                                      the server's sentence; a success reloads
 *                                      the page (the box then shows the
 *                                      server's state), an error keeps
 *                                      everything typed
 *
 * The amounts and ids are invented.
 *
 * @package fishotel-theme
 */
'use strict';

var assert = require('assert');
var path = require('path');

var mod = require(path.join(__dirname, '..', 'assets/js/admin-shipments.js'));
['waitingTickStart', 'waitingAddFields', 'waitingSaveRequest', 'waitingRemoveRequest', 'useWaitingRequest', 'waitingAnswer'].forEach(function (name) {
  assert.strictEqual(typeof mod[name], 'function', name + ' exported');
});

var checks = 0;
function same(actual, expected, label) {
  assert.deepStrictEqual(actual, expected, label);
  checks++;
}

// ── waitingTickStart ───────────────────────────────────────────────────
var ea = { checked: true, ea: true };
var fish = { checked: true, ea: false };
var eaOff = { checked: false, ea: true };
var fishOff = { checked: false, ea: false };

same(mod.waitingTickStart({ lines: [ea, fishOff], hasEa: true }), true, 'a ticked line is a supplier line: ticked');
same(mod.waitingTickStart({ lines: [ea, fish], hasEa: true }), true, 'a supplier line and a fish ticked: ticked');
same(mod.waitingTickStart({ lines: [eaOff, fish], hasEa: true }), false, 'lines ticked, none a supplier line: unticked');
same(mod.waitingTickStart({ lines: [eaOff, fishOff], hasEa: true }), true, 'nothing ticked yet: ticked');
same(mod.waitingTickStart({ lines: [fish], hasEa: false }), true, 'an order with no supplier lines: ticked');
same(mod.waitingTickStart({ lines: [fishOff], hasEa: false }), true, 'an order with no supplier lines, nothing ticked: ticked');
same(mod.waitingTickStart({ lines: [ea], hasEa: true, touched: true, current: false }), false, 'clicked off by hand: stays off when a supplier line is ticked');
same(mod.waitingTickStart({ lines: [fish], hasEa: true, touched: true, current: true }), true, 'clicked on by hand: stays on when only a fish is ticked');
same(mod.waitingTickStart({ lines: [eaOff, fish], hasEa: true, touched: false, current: true }), false, 'not clicked: it follows the ticked lines');
same(mod.waitingTickStart(null), true, 'nothing given: ticked, no crash');

// ── waitingAddFields ───────────────────────────────────────────────────
var typed = { label_cost: '12.50', label_source: 'EverythingAquatic', box_dims: '12x12x12', box_weight: '3' };
same(mod.waitingAddFields(typed, true), { box_dims: '12x12x12', box_weight: '3', use_waiting_cost: '1' },
  'ticked: use_waiting_cost=1, the cost and source shown in the form are not sent');
same(mod.waitingAddFields({}, true), { use_waiting_cost: '1' }, 'ticked, nothing else filled in');
same(mod.waitingAddFields(typed, false), typed, 'unticked: exactly the fields given');
assert.notStrictEqual(mod.waitingAddFields(typed, true), typed, 'a copy, the fields given are not changed');
same(typed.label_cost, '12.50', 'the fields given keep their cost');
same(mod.waitingAddFields({ materials: '{"lines":[]}' }, true), { materials: '{"lines":[]}', use_waiting_cost: '1' }, 'the packing still goes along');
same(mod.waitingAddFields(undefined, false), {}, 'no fields, unticked: nothing');

// ── waitingSaveRequest / waitingRemoveRequest ─────────────────────────
same(mod.waitingSaveRequest({ nonce: 'n1', orderId: '7202', cost: ' 12.50 ', source: 'EverythingAquatic' }),
  { action: 'fst_set_waiting_cost', nonce: 'n1', order_id: '7202', label_cost: '12.50', label_source: 'EverythingAquatic' },
  'Save: the order, the amount trimmed and the source');
same(mod.waitingSaveRequest({ nonce: 'n1', orderId: '7202', cost: '$12.50', source: '' }),
  { action: 'fst_set_waiting_cost', nonce: 'n1', order_id: '7202', label_cost: '$12.50', label_source: '' },
  'the amount as typed (ShipTracker reads the spellings), "Not recorded" sent empty');
same(mod.waitingSaveRequest({ nonce: 'n1', orderId: '7204', cost: '9.75', source: null }),
  { action: 'fst_set_waiting_cost', nonce: 'n1', order_id: '7204', label_cost: '9.75' },
  'no dropdown on the row: no source sent');
same(mod.waitingSaveRequest({ nonce: 'n1', orderId: '7204', cost: '0', source: null }).label_cost, '0', '0 is a real cost');
same(mod.waitingSaveRequest({ nonce: 'n1', orderId: '7204', cost: '  ', source: 'Partner A' }), null, 'no amount: nothing to send (Remove is its own button)');
same(mod.waitingRemoveRequest({ nonce: 'n1', orderId: '7202' }),
  { action: 'fst_set_waiting_cost', nonce: 'n1', order_id: '7202', label_cost: '' },
  'Remove: the same action with an empty cost');

// ── useWaitingRequest ──────────────────────────────────────────────────
same(mod.useWaitingRequest({ nonce: 'n1', shipmentId: 87 }),
  { action: 'fst_set_label_cost', nonce: 'n1', shipment_id: '87', use_waiting_cost: '1' },
  'the box card button: its shipment and use_waiting_cost=1, no label_cost');

// ── waitingAnswer ──────────────────────────────────────────────────────
same(mod.waitingAnswer({ success: true, data: { message: 'Shipping cost saved. It waits for a tracking number.', waiting_cost: { label_cost: '12.50' } } }, 'x'),
  { ok: true, text: 'Shipping cost saved. It waits for a tracking number.', reload: true },
  'saved: the server\'s sentence, then the page is drawn again');
same(mod.waitingAnswer({ success: true, data: {} }, 'Saved.'), { ok: true, text: 'Saved.', reload: true }, 'saved with no sentence: the fallback');
same(mod.waitingAnswer({ success: false, data: 'This order is marked as a local pickup, so it has no box of its own to put a shipping cost on. Change "How it went out" first.' }, 'Could not save.'),
  { ok: false, text: 'This order is marked as a local pickup, so it has no box of its own to put a shipping cost on. Change "How it went out" first.', reload: false },
  'refused: the server\'s sentence, no reload (nothing typed is cleared)');
same(mod.waitingAnswer({ success: false, data: { message: 'No shipping cost is waiting on this order.' } }, 'Could not save.'),
  { ok: false, text: 'No shipping cost is waiting on this order.', reload: false }, 'refused with data.message');
same(mod.waitingAnswer(null, 'Network error — please retry.'), { ok: false, text: 'Network error — please retry.', reload: false }, 'no answer: the fallback');
same(mod.waitingAnswer('-1', 'Could not save.'), { ok: false, text: 'Could not save.', reload: false }, 'a bare "-1" (nonce refused): the fallback');

console.log('admin-shipments-waiting: OK (' + checks + ' checks — the tick box\'s start and stickiness, what is posted, what is shown after the answer)');
