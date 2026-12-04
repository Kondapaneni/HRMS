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
