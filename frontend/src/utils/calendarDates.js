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
