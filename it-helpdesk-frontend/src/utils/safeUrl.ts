/**
 * Returns the value only if it is an http(s) address, otherwise null.
 * Use before binding user-entered text to an href: a `javascript:` or `data:`
 * URL in a link would run in the session of whoever clicks it.
 */
export function httpUrl(value: string | null | undefined): string | null {
  if (!value) return null
  try {
    const url = new URL(value.trim())
    return url.protocol === 'http:' || url.protocol === 'https:' ? url.href : null
  } catch {
    return null
  }
}
