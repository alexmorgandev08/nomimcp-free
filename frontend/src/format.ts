/** A date and time the same way on every page, for example "Dec 5, 2026, 1:55 AM". */
export const formatTime = (time: Date | number | string) =>
  new Date(time).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })
