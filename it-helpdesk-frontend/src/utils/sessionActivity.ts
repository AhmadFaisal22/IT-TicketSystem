import { useStorage } from '@vueuse/core'

// A deadline shared between tabs only controls the UI. The server enforces
// session expiry independently, even when local storage is modified.
export const sessionDeadline = useStorage('helpdesk.idleDeadline', 0)
