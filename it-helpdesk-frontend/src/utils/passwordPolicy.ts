// Browser secure contexts cover HTTPS and loopback development servers.
export const passwordEntryAllowed = window.isSecureContext

/**
 * Mirrors the server's password rule (Password::defaults() in
 * AppServiceProvider): at least 8 characters with letters and numbers, at
 * least one uppercase letter and one symbol, no spaces. The server stays the
 * authority; this only gives faster feedback.
 */
export const PASSWORD_MIN_LENGTH = 8

export const PASSWORD_HINT = `At least ${PASSWORD_MIN_LENGTH} characters, with a number, an uppercase letter and a symbol.`

/** Returns what is wrong with the password, or '' when it meets the rule. */
export function passwordProblem(password: string): string {
  if (/\s/.test(password)) return 'Password must not contain spaces.'
  if (password.length < PASSWORD_MIN_LENGTH) return `Password must be at least ${PASSWORD_MIN_LENGTH} characters.`
  if (!/\p{L}/u.test(password)) return 'Password must contain at least one letter.'
  if (!/\p{N}/u.test(password)) return 'Password must contain at least one number.'
  if (!/\p{Lu}/u.test(password)) return 'Password must contain at least one uppercase letter.'
  if (!/[\p{S}\p{P}]/u.test(password)) return 'Password must contain at least one symbol.'
  return ''
}
