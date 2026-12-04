import test from 'node:test';
import assert from 'node:assert/strict';
import { getBusinessCalendarDate, formatCalendarMonth, formatBusinessDateTime, formatBusinessDate, formatBusinessTime, formatCalendarMonthYear } from '../src/utils/calendarDates.js';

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

test('explicit business formatting preserves IST midnight and caller timezone', () => {
  const instant = new Date('2026-12-31T18:30:00Z');
  const dateOptions = { year: 'numeric', month: '2-digit', day: '2-digit' };
  const timeOptions = { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' };
  assert.equal(formatBusinessDate(instant, 'en-GB', dateOptions), '01/01/2027');
  assert.equal(formatBusinessDate(instant, 'en-GB', { ...dateOptions, timeZone: 'UTC' }), '31/12/2026');
  assert.equal(formatBusinessTime(instant, 'en-GB', timeOptions), '00:00');
  assert.equal(formatBusinessTime(instant, 'en-GB', { ...timeOptions, timeZone: 'UTC' }), '18:30');
  assert.equal(formatBusinessDateTime(instant, 'en-GB', { ...dateOptions, ...timeOptions }), instant.toLocaleString('en-GB', { ...dateOptions, ...timeOptions, timeZone: 'Asia/Kolkata' }));
  assert.equal(formatBusinessDate(new Date(NaN), 'en-GB'), 'Invalid Date');
});
test('payroll calendar labels do not move to the preceding month in other timezones', () => {
  assert.equal(formatCalendarMonthYear(1, 2027, 'en-US'), 'January 2027');
  assert.equal(formatCalendarMonthYear('12', '2026', 'en-US', 'short'), 'Dec 2026');
  assert.equal(formatCalendarMonthYear(13, 2026, 'en-US'), '');
});
