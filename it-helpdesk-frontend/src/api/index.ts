import axios, { AxiosError, type AxiosResponse } from 'axios'
import { sessionDeadline } from '@/utils/sessionActivity'

const api = axios.create({
  baseURL: '/api',
  headers: { 'Accept': 'application/json' }
})

// A proxy can return an HTML sign-in/block page with HTTP 200, including
// for a file download. Never treat that as saved data or a valid file.
function checkResponse(res: AxiosResponse) {
  const type = String(res.headers['content-type'] ?? '')
  if (res.status !== 204 && (/^text\/html\b/i.test(type) ||
      (typeof res.data === 'string' && res.data.trimStart().startsWith('<')) ||
      (res.config.responseType === 'blob' && /^application\/json\b/i.test(type)))) {
    throw new AxiosError('Unexpected API response', AxiosError.ERR_BAD_RESPONSE, res.config, res.request, res)
  }
}

// A link from email can open directly on a form, before any API GET has
// established the session. Share initialization across concurrent writes.
const loginPath = '/auth/login'
export class MissingCsrfCookie extends Error {}
const hasCsrfCookie = () => /(?:^|;\s*)XSRF-TOKEN=[^;]+/.test(document.cookie)
let initializingCsrf: Promise<void> | undefined
let csrfStale = false
function ensureCsrfCookie() {
  if (initializingCsrf) return initializingCsrf
  if (!csrfStale && hasCsrfCookie()) return
  initializingCsrf = axios.get('/api/auth/csrf-cookie', {
    headers: { Accept: 'application/json' }, timeout: 10000,
  }).then(res => {
    checkResponse(res)
    csrfStale = false
  }).finally(() => { initializingCsrf = undefined })
  return initializingCsrf
}

api.interceptors.request.use(async config => {
  // Bound ordinary requests without cutting off larger uploads or exports.
  if (!config.timeout && config.responseType !== 'blob' && !(config.data instanceof FormData)) {
    config.timeout = 30_000
  }
  if (!['get', 'head', 'options'].includes(config.method ?? 'get')) {
    await ensureCsrfCookie()
    if (config.url === loginPath && !hasCsrfCookie()) throw new MissingCsrfCookie()
  }
  // Set JSON content-type for non-FormData requests
  if (!(config.data instanceof FormData)) {
    config.headers['Content-Type'] = 'application/json'
  }
  return config
})

api.interceptors.response.use(
  res => {
    checkResponse(res)
    const seconds = Number(res.headers['x-session-idle-seconds'])
    if (seconds > 0) sessionDeadline.value = Date.now() + 1000 * seconds
    return res
  },
  async err => {
    const config = err.config
    if (err.response?.status === 419 && config && config.method !== 'get') {
      csrfStale = true
      // A login can also fail with 419 when Sanctum doesn't recognize the
      // origin. Refresh on the next click, never replay the password.
      if (config.url === loginPath || config.csrfRetried) return Promise.reject(err)
      config.csrfRetried = true
      await ensureCsrfCookie()
      return api.request(config)
    }
    if (err.response?.status === 401 && ![loginPath, '/auth/me', '/auth/logout', '/api/auth/csrf-cookie'].includes(config?.url)) {
      window.location.replace('/login')
    }
    return Promise.reject(err)
  }
)

export default api

export const authApi = {
  login: (email: string, password: string, signal: AbortSignal) => api.post(loginPath, { email, password }, { signal }),
  providers: () => api.get<{ microsoft: boolean }>('/auth/providers', { timeout: 10000 }),
  redirectMicrosoft: (state: string) => api.get<{ url: string }>('/auth/redirect/microsoft', { params: { state }, timeout: 10000 }),
  me: () => api.get('/auth/me', { timeout: 10000 }),
  logout: () => api.post('/auth/logout', null, { timeout: 10000 }),
  updateLocale: (locale: string) => api.patch('/auth/locale', { locale }),
  completeDepartment: (department_id: number) => api.patch('/auth/department', { department_id }),
  forgotPassword: (email: string) => api.post('/auth/forgot-password', { email }),
  resetPassword: (token: string, email: string, password: string, password_confirmation: string) =>
    api.post('/auth/reset-password', { token, email, password, password_confirmation }),
  register: (data: { name: string; email: string; department_id: number }) =>
    api.post('/auth/register', data),
  verifyEmail: (token: string, email: string, password: string, password_confirmation: string) =>
    api.post('/auth/verify-email', { token, email, password, password_confirmation }),
  registerDepartments: () => api.get('/auth/register/departments'),
}

const backgroundHeaders = { 'X-Helpdesk-Background': '1' }

export interface TicketAssignment {
  assigned_to: number | null
  expected_assigned_to: number | null
  reason: string | null
}

export const ticketApi = {
  list: (params?: object) => api.get('/tickets', { params }),
  get: (id: number, background = false) => api.get(`/tickets/${id}`, {
    headers: background ? backgroundHeaders : undefined,
  }),
  create: (data: object | FormData) => api.post('/tickets', data),
  update: (id: number, data: object) => api.put(`/tickets/${id}`, data),
  updateStatus: (id: number, status: string) => api.patch(`/tickets/${id}/status`, { status }),
  assign: (id: number, assignment: TicketAssignment) => api.patch(`/tickets/${id}/assign`, assignment),
  delete: (id: number) => api.delete(`/tickets/${id}`),
  export: (params?: object) => api.get('/tickets/export', { params, responseType: 'blob' })
}

export const attachmentApi = {
  download: (id: number, preview = false) => api.get(`/attachments/${id}/download`, {
    responseType: 'blob', headers: preview ? backgroundHeaders : undefined,
  }),
}

export const commentApi = {
  list: (ticketId: number, background = false) => api.get(`/tickets/${ticketId}/comments`, {
    headers: background ? backgroundHeaders : undefined,
  }),
  create: (ticketId: number, data: object) => api.post(`/tickets/${ticketId}/comments`, data),
  delete: (ticketId: number, commentId: number) => api.delete(`/tickets/${ticketId}/comments/${commentId}`)
}

export const departmentApi = {
  list: () => api.get('/departments'),
  create: (data: object) => api.post('/departments', data),
  update: (id: number, data: object) => api.put(`/departments/${id}`, data),
  delete: (id: number) => api.delete(`/departments/${id}`)
}

export const userApi = {
  list: (params?: object) => api.get('/users', { params }),
  itStaff: () => api.get('/users/it-staff'),
  assignable: (params?: object) => api.get('/users/assignable', { params }),
  create: (data: object) => api.post('/users', data),
  update: (id: number, data: object) => api.put(`/users/${id}`, data),
  delete: (id: number) => api.delete(`/users/${id}`),
  toggleActive: (id: number) => api.patch(`/users/${id}/toggle-active`)
}

export const securityLogApi = {
  list: (params: object, signal: AbortSignal) => api.get('/admin/security-logs', { params, signal }),
  export: (params: object) => api.get<Blob>('/admin/security-logs/export', { params, responseType: 'blob' }),
}

export const dashboardApi = {
  stats: (range?: number) => api.get('/dashboard/stats', { params: { range } }),
  sla: (range?: number) => api.get('/dashboard/sla', { params: { range } })
}

export const resourceFileApi = {
  list: () => api.get('/resources'),
  get: (key: string) => api.get(`/resources/${key}`),
  download: (key: string) => api.get(`/resources/${key}/download`, { responseType: 'blob' }),
  upload: (key: string, formData: FormData) => api.post(`/resources/${key}`, formData),
}

export const notificationApi = {
  list: () => api.get('/notifications'),
  unreadCount: () => api.get('/notifications/unread-count', { headers: backgroundHeaders }),
  markRead: (id: string) => api.patch(`/notifications/${id}/read`),
  markAllRead: () => api.patch('/notifications/mark-all-read'),
  clearRead: () => api.delete('/notifications/read')
}

export const slaApi = {
  list: () => api.get('/sla-policies'),
  save: (data: object) => api.post('/sla-policies', data),
  delete: (id: number) => api.delete(`/sla-policies/${id}`)
}

export const assetCategoryApi = {
  list: () => api.get('/asset-categories'),
  create: (data: object) => api.post('/asset-categories', data),
  update: (id: number, data: object) => api.put(`/asset-categories/${id}`, data),
  delete: (id: number) => api.delete(`/asset-categories/${id}`),
}

export const assetLocationApi = {
  list: () => api.get('/asset-locations'),
  create: (data: object) => api.post('/asset-locations', data),
  update: (id: number, data: object) => api.put(`/asset-locations/${id}`, data),
  delete: (id: number) => api.delete(`/asset-locations/${id}`),
}

export const assetManufacturerApi = {
  list: () => api.get('/asset-manufacturers'),
  create: (data: object) => api.post('/asset-manufacturers', data),
  update: (id: number, data: object) => api.put(`/asset-manufacturers/${id}`, data),
  delete: (id: number) => api.delete(`/asset-manufacturers/${id}`),
}

export const assetApi = {
  list: (params?: object) => api.get('/assets', { params }),
  meta: () => api.get('/assets/meta'),
  nextTag: () => api.get('/assets/next-tag'),
  get: (id: number) => api.get(`/assets/${id}`),
  create: (data: object) => api.post('/assets', data),
  bulkCreate: (data: object) => api.post('/assets/bulk', data),
  update: (id: number, data: object) => api.put(`/assets/${id}`, data),
  remove: (id: number) => api.delete(`/assets/${id}`),
  assign: (id: number, assigned_to: number | null, department_id?: number | null) =>
    api.patch(`/assets/${id}/assign`, { assigned_to, department_id }),
  updateStatus: (id: number, status: string) => api.patch(`/assets/${id}/status`, { status }),
  uploadAttachments: (id: number, formData: FormData) => api.post(`/assets/${id}/attachments`, formData),
  deleteAttachment: (id: number, attachmentId: number) =>
    api.delete(`/assets/${id}/attachments/${attachmentId}`),
  export: (params?: object) => api.get('/assets/export', { params, responseType: 'blob' }),
  import: (formData: FormData) => api.post('/assets/import', formData),
}
