// Small helpers for the Microsoft sign-in round trip. Both values live in
// sessionStorage so they survive the redirect to Microsoft and back but never
// outlive the tab.

const STATE_KEY = 'ssoState'
const ERROR_KEY = 'ssoError'

// A random value sent with the sign-in request. Microsoft returns it unchanged,
// and the callback page only continues when it matches, so a sign-in this
// browser did not start is ignored.
export function newSsoState(): string {
  const bytes = new Uint8Array(24)
  crypto.getRandomValues(bytes)
  const state = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('')
  sessionStorage.setItem(STATE_KEY, state)
  return state
}

export function consumeSsoState(): string | null {
  const state = sessionStorage.getItem(STATE_KEY)
  sessionStorage.removeItem(STATE_KEY)
  return state
}

// Carries the reason a sign-in failed from the callback page to the sign-in page.
export function saveSsoError(message: string): void {
  sessionStorage.setItem(ERROR_KEY, message)
}

export function consumeSsoError(): string | null {
  const message = sessionStorage.getItem(ERROR_KEY)
  sessionStorage.removeItem(ERROR_KEY)
  return message
}
