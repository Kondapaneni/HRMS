import test from 'node:test';
import assert from 'node:assert/strict';
import { getBusinessCalendarDate, formatCalendarMonth } from '../src/utils/calendarDates.js';

test('business date rolls at midnight IST, not local browser midnight', () => {
  assert.deepEqual(getBusinessCalendarDate(new Date('2026-12-31T18:29:59Z')), { year: 2026, month: 12, day: 31 });
  assert.deepEqual(getBusinessCalendarDate(new Date('2026-12-31T18:30:00Z')), { year: 2027, month: 1, day: 1 });
});
test('calendar month names do not overflow on the 29th, 30th or 31st', () => {
  assert.equal(formatCalendarMonth(2, 'en-IN'), 'February');
  assert.equal(formatCalendarMonth('4', 'en-IN'), 'April');
  assert.equal(formatCalendarMonth(12, 'en-IN'), 'December');
  assert.equal(formatCalendarMonth(13, 'en-IN'), '');
});
