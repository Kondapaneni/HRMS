export const BUSINESS_TIME_ZONE = 'Asia/Kolkata';

const businessDateFormatter = new Intl.DateTimeFormat('en-IN', {
  timeZone: BUSINESS_TIME_ZONE,
  calendar: 'gregory',
  numberingSystem: 'latn',
  year: 'numeric', month: 'numeric', day: 'numeric',
});

/** Calendar parts for an instant in the business time zone, independent of browser locale. */
export function getBusinessCalendarDate(date = new Date()) {
  const parts = Object.fromEntries(businessDateFormatter.formatToParts(date).map(({ type, value }) => [type, value]));
  return { year: Number(parts.year), month: Number(parts.month), day: Number(parts.day) };
}

/** Month labels are calendar values, not instants; fix the day and timezone. */
export function formatCalendarMonth(month, locale) {
  const number = Number(month);
  if (!Number.isInteger(number) || number < 1 || number > 12) return '';
  return new Intl.DateTimeFormat(locale, { month: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2000, number - 1, 1)));
}

/** Explicit business-zone formatting. Preserve explicit caller time-zone options
 * and native Date formatting semantics, including invalid dates and locale defaults.
 */
export function formatBusinessDateTime(date, locales, options) {
  return date.toLocaleString(locales, { timeZone: BUSINESS_TIME_ZONE, ...(options || {}) });
}

export function formatBusinessDate(date, locales, options) {
  return date.toLocaleDateString(locales, { timeZone: BUSINESS_TIME_ZONE, ...(options || {}) });
}

export function formatBusinessTime(date, locales, options) {
  return date.toLocaleTimeString(locales, { timeZone: BUSINESS_TIME_ZONE, ...(options || {}) });
}

/** Payroll periods are month/year labels, not instants in the browser timezone. */
export function formatCalendarMonthYear(month, year, locales, monthStyle = 'long') {
  const m = Number(month);
  const y = Number(year);
  if (!Number.isInteger(m) || m < 1 || m > 12 || !Number.isInteger(y) || y < 100 || y > 9999) return '';
  return new Intl.DateTimeFormat(locales, { month: monthStyle, year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1)));
}

const pad2 = value => String(value).padStart(2, '0');

/** ISO calendar key in India, not UTC midnight or the browser's local midnight. */
export function businessDateKey(date = new Date()) {
  if (!Number.isFinite(date.getTime())) return '';
  const { year, month, day } = getBusinessCalendarDate(date);
  return `${year}-${pad2(month)}-${pad2(day)}`;
}

export function businessMonthKey(date = new Date()) {
  return businessDateKey(date).slice(0, 7);
}

/** Validate date-only strings; never interpret a SQL DATE in the device timezone. */
export function calendarDateKey(value) {
  if (typeof value !== 'string') return '';
  if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
    const date = new Date(value + 'T00:00:00Z');
    return Number.isFinite(date.getTime()) && date.toISOString().slice(0, 10) === value ? value : '';
  }
  // Timestamp inputs must specify their offset; do not guess the device timezone.
  if (!/^\d{4}-\d{2}-\d{2}T.*(?:Z|[+-]\d{2}:?\d{2})$/i.test(value)) return '';
  return businessDateKey(new Date(value));
}

/** Shift date-only values using UTC calendar arithmetic, including leap days. */
export function shiftCalendarDay(key, days) {
  const valid = calendarDateKey(key);
  if (!valid || !Number.isInteger(days)) return '';
  const date = new Date(valid + 'T00:00:00Z');
  date.setUTCDate(date.getUTCDate() + days);
  return date.toISOString().slice(0, 10);
}

export function shiftCalendarMonth(key, months) {
  if (!/^\d{4}-\d{2}$/.test(key) || !calendarDateKey(key + '-01') || !Number.isInteger(months)) return '';
  const date = new Date(key + '-01T00:00:00Z');
  date.setUTCMonth(date.getUTCMonth() + months);
  return date.toISOString().slice(0, 7);
}

/** Local Date adapter only for calendar widgets that use local getters/date-fns.
 * The object represents a calendar day, not a business timestamp.
 */
export function localCalendarDate(key = businessDateKey()) {
  const valid = calendarDateKey(key);
  if (!valid) return new Date(NaN);
  const [year, month, day] = valid.split('-').map(Number);
  return new Date(year, month - 1, day);
}

export function formatCalendarDate(key, locales, options) {
  const valid = calendarDateKey(key);
  if (!valid) return 'Invalid Date';
  return new Date(valid + 'T00:00:00Z').toLocaleDateString(locales, { ...options, timeZone: 'UTC' });
}

/** An HH:mm[:ss] shift is a wall-clock value, not an instant. */
export function formatWallClockTime(value, locales, options) {
  if (typeof value !== 'string' || !/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/.test(value)) return '—';
  const clock = value.length === 5 ? value + ':00' : value;
  return new Date('2000-01-01T' + clock + 'Z').toLocaleTimeString(locales, { ...options, timeZone: 'UTC' });
}

export function businessClockKey(date) {
  if (!Number.isFinite(date.getTime())) return '';
  return formatBusinessTime(date, 'en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
}

/** Attendance timestamps without offsets are stored as IST wall time by PHP.
 * Offset-bearing timestamps already represent instants and must not be reinterpreted.
 */
export function parseAttendanceTimestamp(value) {
  if (typeof value !== 'string') return new Date(NaN);
  const normalized = value.replace(' ', 'T');
  if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?$/.test(normalized)) {
    return new Date(normalized + '+05:30');
  }
  if (/^\d{4}-\d{2}-\d{2}T.*(?:Z|[+-]\d{2}:?\d{2})$/i.test(normalized)) return new Date(normalized);
  return new Date(NaN);
}

/** Next activity slot in the same business clock used by the API.
 * The quick-create form only supports one date, so a slot spanning midnight
 * starts on the following business day instead of producing an invalid range.
 */
export function nextBusinessActivitySlot(requestedDate, now = new Date(), stepMinutes = 60, sameDay = false) {
  const today = businessDateKey(now);
  const requested = calendarDateKey(requestedDate);
  if (requested > today) return { startDate: requested, endDate: requested, startTime: '10:00', endTime: '11:00' };
  const [, minute] = businessClockKey(now).split(':').map(Number);
  const step = stepMinutes === 15 ? 15 : 60;
  const delta = step - (minute % step);
  const start = new Date(now.getTime() + delta * 60000);
  const end = new Date(start.getTime() + 3600000);
  const startDate = businessDateKey(start);
  const endDate = businessDateKey(end);
  if (sameDay && startDate !== endDate) {
    return { startDate: endDate, endDate, startTime: '10:00', endTime: '11:00' };
  }
  return { startDate, endDate, startTime: businessClockKey(start), endTime: businessClockKey(end) };
}
