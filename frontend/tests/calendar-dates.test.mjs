import test from 'node:test';
import assert from 'node:assert/strict';
import { findTodayAttendanceRecord, isEmployeeOnLeaveToday } from '../src/utils/attendanceUtils.js';
import { getBusinessCalendarDate, formatCalendarMonth, formatBusinessDateTime, formatBusinessDate, formatBusinessTime, formatCalendarMonthYear, businessDateKey, businessMonthKey, calendarDateKey, shiftCalendarDay, shiftCalendarMonth, localCalendarDate, formatCalendarDate, formatWallClockTime, businessClockKey, parseAttendanceTimestamp, nextBusinessActivitySlot } from '../src/utils/calendarDates.js';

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

test('IST day and month keys roll at the same instant regardless of device timezone', () => {
  const before = new Date('2026-12-31T18:29:59Z');
  const after = new Date('2026-12-31T18:30:00Z');
  assert.equal(businessDateKey(before), '2026-12-31');
  assert.equal(businessDateKey(after), '2027-01-01');
  assert.equal(businessMonthKey(after), '2027-01');
});
test('calendar date-only values, leap days and month navigation are independent of device timezone', () => {
  assert.equal(calendarDateKey('2028-02-29'), '2028-02-29');
  assert.equal(calendarDateKey('2027-02-29'), '');
  assert.equal(calendarDateKey('2026-12-31T18:30:00Z'), '2027-01-01');
  assert.equal(calendarDateKey('2026-12-31T18:30:00'), '');
  assert.equal(shiftCalendarDay('2028-02-28', 1), '2028-02-29');
  assert.equal(shiftCalendarDay('2028-02-29', 1), '2028-03-01');
  assert.equal(shiftCalendarDay('2027-01-01', -1), '2026-12-31');
  assert.equal(shiftCalendarMonth('2026-12', 1), '2027-01');
  assert.equal(shiftCalendarMonth('2027-03', -1), '2027-02');
  assert.equal(shiftCalendarMonth('2027-13', 1), '');
  const local = localCalendarDate('2027-01-01');
  assert.equal(local.getFullYear(), 2027);
  assert.equal(local.getMonth(), 0);
  assert.equal(local.getDate(), 1);
  assert.equal(formatCalendarDate('2027-01-01', 'en-GB', {weekday:'long'}), 'Friday');
});
test('legacy IST attendance timestamps and explicit offsets represent the same instant', () => {
  const legacy = parseAttendanceTimestamp('2027-01-01 00:15:00');
  assert.equal(legacy.toISOString(), '2026-12-31T18:45:00.000Z');
  assert.equal(parseAttendanceTimestamp('2026-12-31T18:45:00Z').getTime(), legacy.getTime());
  assert.equal(parseAttendanceTimestamp('2027-01-01T00:15:00+05:30').getTime(), legacy.getTime());
  assert.equal(businessClockKey(legacy), '00:15');
  assert.equal(businessClockKey(parseAttendanceTimestamp('2027-01-01 09:30:00')), '09:30');
  assert.equal(formatWallClockTime('09:30:00','en-GB',{hour:'2-digit',minute:'2-digit',hourCycle:'h23'}), '09:30');
  assert.equal(formatWallClockTime('24:30','en-GB'), '—');
  assert.equal(Number.isNaN(parseAttendanceTimestamp('invalid').getTime()), true);
  const end = parseAttendanceTimestamp('2027-01-01 17:30:00');
  assert.equal((end-parseAttendanceTimestamp('2027-01-01 09:30:00'))/3600000,8);
});
test('attendance record and approved leave use business day rather than UTC/browser day', () => {
  const now = new Date('2026-12-31T18:30:00Z');
  const previous = {date:'2026-12-31',status:'present'};
  const current = {date:'2027-01-01',status:'paid leave'};
  assert.equal(findTodayAttendanceRecord([previous,current],now),current);
  assert.equal(findTodayAttendanceRecord([previous],now),undefined);
  assert.equal(isEmployeeOnLeaveToday([{status:'approved',startDate:'2027-01-01',endDate:'2027-01-02'}],null,businessDateKey(now)),true);
  assert.equal(isEmployeeOnLeaveToday([{status:'pending',startDate:'2027-01-01',endDate:'2027-01-02'}],null,businessDateKey(now)),false);
  assert.equal(isEmployeeOnLeaveToday([],current,businessDateKey(now)),true);
});

test('activity defaults follow IST across midnight and keep quick-create on one day', () => {
  const now = new Date('2026-12-31T17:50:00Z'); // 23:20 IST
  assert.deepEqual(nextBusinessActivitySlot('2026-12-31',now),{
    startDate:'2027-01-01',endDate:'2027-01-01',startTime:'00:00',endTime:'01:00'
  });
  assert.deepEqual(nextBusinessActivitySlot('2026-12-31',now,15,true),{
    startDate:'2027-01-01',endDate:'2027-01-01',startTime:'10:00',endTime:'11:00'
  });
  assert.deepEqual(nextBusinessActivitySlot('2027-01-02',now),{
    startDate:'2027-01-02',endDate:'2027-01-02',startTime:'10:00',endTime:'11:00'
  });
  assert.deepEqual(nextBusinessActivitySlot('2026-12-31',new Date('2026-12-31T04:00:00Z'),15,true),{
    startDate:'2026-12-31',endDate:'2026-12-31',startTime:'09:45',endTime:'10:45'
  });
});
