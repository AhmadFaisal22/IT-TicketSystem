import type { Router } from 'vue-router'

// New links carry the credentials in a fragment. Keep accepting links already
// delivered by older servers, then remove both forms from browser history.
export function consumeEmailLink(router: Router) {
  const { hash, search } = window.location
  const params = new URLSearchParams(hash ? hash.slice(1) : search)
  if (hash || search) void router.replace({ path: router.currentRoute.value.path })
  return { token: params.get('token') ?? '', email: params.get('email') ?? '' }
}
