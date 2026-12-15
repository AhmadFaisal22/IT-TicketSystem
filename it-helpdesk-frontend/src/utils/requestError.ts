import { isAxiosError, isCancel, type AxiosRequestConfig } from 'axios'
import type { Composer } from 'vue-i18n'

// Only translate known reasons. Proxy pages, exception messages and request
// contents must never be rendered in a notice or retained in a store.
export function failureReason(error: unknown) {
  if (!isAxiosError(error)) return 'unknown'
  if (error.code === 'ECONNABORTED' || error.code === 'ETIMEDOUT') return 'timeout'
  const status = error.response?.status
  if (!status) return 'network'
  if (status === 403) return 'forbidden'
  if (status === 404) return 'missing'
  if (status === 409) return 'conflict'
  if (status === 413) return 'tooLarge'
  if (status === 419) return 'session'
  if (status === 422) {
    if (error.config?.method === 'delete' && error.response?.data?.message === 'Cannot delete your own account.') {
      return 'ownAccount'
    }
    return 'invalid'
  }
  if (status === 429) return 'rateLimit'
  if (status >= 500) return 'server'
  if (status < 300) return 'unexpected'
  return 'unknown'
}

export type FailureReason = ReturnType<typeof failureReason>

export function formError(error: unknown, t: Composer['t']) {
  // Keep useful field validation in the form. A technical error from a proxy
  // or server is not a validation message.
  if (isAxiosError(error) && error.response?.status === 422) {
    const message = error.response.data?.message
    if (typeof message === 'string' && message) return message
  }
  return t(`feedback.reason.${failureReason(error)}`)
}

function action({ method, url = '' }: AxiosRequestConfig) {
  if (url.endsWith('/download')) return 'download'
  if (url.endsWith('/export')) return 'export'
  if (url.endsWith('/import')) return 'import'
  if (url.endsWith('/assign')) return 'assign'
  if (url.endsWith('/status') || url.endsWith('/toggle-active')) return 'status'
  if (method === 'delete') return 'remove'
  if (method === 'get') return 'load'
  return 'save'
}

// Called only for errors that reached the Vue or browser boundary. Forms
// and retry panels that already caught an error own their feedback.
export function unhandledRequest(error: unknown) {
  if (!isAxiosError(error)) return
  const config = error.config
  if (!config || (config.baseURL !== '/api' && config.url !== '/api/auth/csrf-cookie')) return
  if (isCancel(error) || error.response?.status === 401 ||
      config.headers?.['X-Helpdesk-Background'] === '1') return null
  return { title: action(config), reason: failureReason(error) } as const
}
