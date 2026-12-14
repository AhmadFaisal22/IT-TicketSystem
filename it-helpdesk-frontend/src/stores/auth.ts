import { defineStore } from 'pinia'
import { isAxiosError } from 'axios'
import { ref, computed } from 'vue'
import { authApi } from '@/api'
import { sessionDeadline } from '@/utils/sessionActivity'

export interface User {
  id: number
  name: string
  email: string
  avatar: string | null
  role: 'admin' | 'it_staff' | 'user'
  department_id: number | null
  department?: { id: number; name: string; name_zh: string }
  locale: string
}

// This cross-tab signal carries no credentials. Only /auth/me can restore a user.
export const sessionChangeKey = 'helpdesk.sessionChange'

export const useAuthStore = defineStore('auth', () => {
  // Remove obsolete browser tokens on the first visit after upgrading.
  localStorage.removeItem('token')
  const user = ref<User | null>(null)
  const logoutPending = ref(localStorage.getItem(sessionChangeKey) === 'pending')

  const isAuthenticated = computed(() => !!user.value)
  const isAdmin = computed(() => user.value?.role === 'admin')
  const isItStaff = computed(() => user.value?.role === 'admin' || user.value?.role === 'it_staff')

  async function fetchUser() {
    if (logoutPending.value) return
    const previous = localStorage.getItem(sessionChangeKey)
    try {
      const { data } = await authApi.me()
      if (localStorage.getItem(sessionChangeKey) === previous) user.value = data
    } catch {
      user.value = null
    }
  }

  function signedIn(account: User) {
    user.value = account
    sessionDeadline.value = 0
    logoutPending.value = false
    localStorage.setItem(sessionChangeKey, 'in-' + Date.now())
  }

  async function logout() {
    const previous = localStorage.getItem(sessionChangeKey)
    if (logoutPending.value && previous !== 'pending') {
      logoutPending.value = false
      return
    }
    let confirmed = false
    try {
      await authApi.logout()
      confirmed = true
    } catch (error) {
      confirmed = isAxiosError(error) && error.response?.status === 401
    } finally {
      user.value = null
      // A script cannot erase an HttpOnly cookie. Block automatic restoration
      // until the server confirms logout or the user signs in deliberately.
      if (localStorage.getItem(sessionChangeKey) === previous) {
        logoutPending.value = !confirmed
        sessionDeadline.value = 0
        localStorage.setItem(sessionChangeKey, confirmed ? 'out-' + Date.now() : 'pending')
      }
    }
  }

  async function changeLocale(locale: string) {
    localStorage.setItem('locale', locale)
    if (user.value) {
      await authApi.updateLocale(locale)
      user.value.locale = locale
    }
  }

  return { user, logoutPending, isAuthenticated, isAdmin, isItStaff, fetchUser, signedIn, logout, changeLocale }
})
