/**
 * QT Scheduler — the Start Date calendar and a year typed with two digits
 * (v1.30.1).
 *
 * Run: `node tests/scheduler-start-date.test.js` from the theme root. No
 * dependencies, exits non-zero on failure.
 *
 * In the United States a year is typed with two digits. A browser's calendar
 * field (<input type="date">) writes a typed "26" as the year 0026, and the
 * schedule's day labels and its calendar file would then be dated in the year
 * 26. startDateMeant() reads that as 2026; the page uses it for the schedule
 * on every change and puts it in the field once the person leaves it.
 *
 * The script is a browser IIFE that only registers a DOMContentLoaded handler
 * at load, so a stub `document` is enough to require() it.
 *
 * @package fishotel-theme
 */
'use strict';

var assert = require('assert');
var fs = require('fs');
var path = require('path');

global.window = global.window || {};
global.document = global.document || { addEventListener: function () {} };

var FILE = path.join(__dirname, '..', 'assets/js/scheduler/qt-scheduler.js');
var sched = require(FILE);
var source = fs.readFileSync(FILE, 'utf8');

assert.strictEqual(typeof sched.startDateMeant, 'function', 'scheduler must export startDateMeant');

// What the field holds → the date it means.
[
  ['0026-11-27', '2026-11-27'], // typed 11 27 26
  ['0000-01-01', '2000-01-01'],
  ['0099-12-31', '2099-12-31'],
  ['2026-11-27', '2026-11-27'], // picked on the calendar, or typed in full
  ['0126-11-27', '0126-11-27'], // half-way through typing a four-digit year: not guessed at
  ['1126-02-07', '1126-02-07'],
  ['', '']
].forEach(function (row) {
  assert.strictEqual(sched.startDateMeant(row[0]), row[1], 'startDateMeant(' + JSON.stringify(row[0]) + ')');
});
assert.strictEqual(sched.startDateMeant(null), '', 'nothing: nothing');
assert.strictEqual(sched.startDateMeant(undefined), '', 'nothing: nothing');

// A day typed with a leading zero (12 03 26): after "12 0" the field is empty
// for a moment. While the person is still in the field that is left alone —
// the page used to snap it back to today right there, so the rest of the
// typing landed in today's date. Empty and left: today, as before.
assert.strictEqual(typeof sched.startDateSettled, 'function', 'scheduler must export startDateSettled');
assert.strictEqual(sched.startDateSettled('', true, '2026-11-28'), null, 'empty while still typing: left alone');
assert.strictEqual(sched.startDateSettled('', false, '2026-11-28'), '2026-11-28', 'emptied and left: today');
assert.strictEqual(sched.startDateSettled(null, false, '2026-11-28'), '2026-11-28', 'nothing and left: today');
assert.strictEqual(sched.startDateSettled('0026-12-03', true, '2026-11-28'), '2026-12-03', 'typed 12 03 26: 2026-12-03');
assert.strictEqual(sched.startDateSettled('0026-12-03', false, '2026-11-28'), '2026-12-03', 'typed 12 03 26 and left: 2026-12-03');
assert.strictEqual(sched.startDateSettled('2026-12-01', true, '2026-11-28'), '2026-12-01', 'picked on the calendar');
assert.ok(/var v = startDateSettled\(\$startDateInput\.value, document\.activeElement === \$startDateInput, todayIso\(\)\);\s*if \(v === null\) \{\s*return;/.test(source), 'a change while the day is half-typed does nothing');
assert.ok(/var meant = startDateSettled\(\$startDateInput\.value, false, todayIso\(\)\);/.test(source), 'leaving the field settles it');

// The page: the schedule is built from the year that was meant, and the field
// shows it once the person leaves it (never while the year is being typed).
assert.ok(/state\.startDate = v; \/\/ typed "26" → 2026/.test(source), 'a change builds the schedule from the year that was meant');
assert.ok(/\$startDateInput\.addEventListener\('blur', function \(\) \{\s*var meant = startDateSettled\(/.test(source), 'leaving the field puts that year in it');
assert.ok(!/addEventListener\('input', function \(\) \{[^}]*startDateMeant/.test(source), 'the field is not rewritten while the year is being typed');

// The field stays the browser's own calendar; its value is the stored form.
var page = fs.readFileSync(path.join(__dirname, '..', 'page-qt-scheduler.php'), 'utf8');
assert.ok(/<input id="fst-start-date" class="fst-startdate-input" type="date"/.test(page), 'the Start Date field is a calendar (type="date")');

console.log('scheduler-start-date: all checks passed');
