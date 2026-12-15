<template>
  <div class="min-h-screen bg-gray-100 lg:grid lg:grid-cols-[minmax(0,11fr)_minmax(0,9fr)]">

    <!-- Animated brand panel (desktop only) -->
    <LoginHeroPanel class="hidden lg:grid" />

    <div class="min-h-screen flex items-center justify-center p-4 sm:p-8">
    <div class="pw-auth w-full max-w-sm">

      <!-- Logo (the brand panel carries it on desktop) -->
      <div class="flex items-center gap-3 mb-8 justify-center lg:hidden">
        <AppLogo class="h-9" />
        <span class="text-sm text-gray-400 font-medium">IT Ticketing System</span>
      </div>

      <!-- Card -->
      <div class="pw-card p-8">

        <!-- Heading -->
        <div class="mb-6">
          <h1 class="text-xl font-semibold tracking-tight text-gray-900">{{ t('auth.welcomeTitle') }}</h1>
          <p class="text-gray-500 text-sm mt-1">{{ t('auth.welcomeSubtitle') }}</p>
        </div>

        <div v-if="auth.logoutPending" role="alert" class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
          <p>{{ t('auth.logoutUnconfirmed') }}</p>
          <button type="button" class="mt-2 font-medium underline" :disabled="retryingLogout || loading || ssoLoading"
            @click="retryLogout">{{ retryingLogout ? t('common.loading') : t('auth.retryLogout') }}</button>
        </div>

        <!-- Error / lockout banner -->
        <Transition name="error-slide">
        <div v-if="error || isLocked" role="alert"
          class="mb-4 rounded-lg border px-4 py-3 text-sm transition-all"
          :class="isLocked
            ? 'bg-red-50 border-red-300 text-red-700'
            : attemptsLeft <= 1
              ? 'bg-red-50 border-red-300 text-red-700'
              : 'bg-orange-50 border-orange-200 text-orange-700'">

          <!-- Icon + message -->
          <div class="flex items-start gap-2">
            <svg v-if="isLocked" class="w-4 h-4 mt-0.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
            </svg>
            <svg v-else class="w-4 h-4 mt-0.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <div class="flex-1">
              <p v-if="isLocked" class="font-medium">{{ t('auth.tooManyAttempts') }}</p>
              <p v-else class="font-medium">{{ error }}</p>
              <p v-if="isLocked" class="mt-0.5 text-xs opacity-80">
                {{ t('auth.lockoutWait', { n: lockCountdown }) }}
              </p>
            </div>
          </div>

          <!-- Attempt progress bar -->
          <div v-if="!isLocked && credentialError && failedAttempts > 0"
            class="mt-3 pt-2.5 border-t"
            :class="attemptsLeft <= 1 ? 'border-red-200' : 'border-orange-200'">
            <div class="flex items-center justify-between mb-2">
              <span class="text-xs opacity-70 dark:opacity-100">{{ t('auth.loginAttempts') }}</span>
              <span class="text-xs font-semibold"
                :class="attemptsLeft <= 1 ? 'text-red-700' : attemptsLeft <= 2 ? 'text-orange-600' : 'text-amber-600'">
                {{ attemptsLeft }} / {{ MAX_ATTEMPTS }} {{ t('auth.attemptsLeft') }}
              </span>
            </div>
            <div class="flex items-center gap-1.5">
              <div v-for="i in MAX_ATTEMPTS" :key="i"
                class="flex-1 h-1.5 rounded-full transition-all duration-300"
                :class="i <= attemptsLeft
                  ? attemptsLeft <= 1 ? 'bg-red-500'
                    : attemptsLeft <= 2 ? 'bg-orange-400'
                    : attemptsLeft <= 3 ? 'bg-amber-400'
                    : 'bg-amber-300'
                  : 'bg-gray-200'">
              </div>
            </div>
          </div>
        </div>
        </Transition>

        <!-- Form -->
        <p v-if="!passwordEntryAllowed" role="alert" class="text-sm text-red-700">{{ t('auth.insecureConnection') }}</p>
        <form v-else @submit.prevent="loginWithPassword" :aria-busy="loading" :class="['space-y-4', { shake: shaking }]">
          <!-- Email -->
          <div>
            <label for="email" class="block text-sm font-medium text-gray-700 mb-1.5">{{ t('auth.email') }}</label>
            <input
              id="email"
              name="email"
              v-model.trim="email"
              type="email"
              required
              autocomplete="email"
              :placeholder="t('auth.emailPlaceholder')"
              @input="clearError"
              class="w-full px-4 py-2.5 border rounded-input text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent transition"
              :class="error && credentialError ? 'border-red-400 bg-red-50' : 'border-gray-300'"
            />
          </div>

          <!-- Password -->
          <div>
            <div class="flex items-center justify-between mb-1.5">
              <label for="password" class="block text-sm font-medium text-gray-700">{{ t('auth.password') }}</label>
              <router-link to="/forgot-password" class="text-sm text-red-600 hover:text-red-700 font-medium">{{ t('auth.forgotPassword') }}</router-link>
            </div>
            <div class="relative">
              <input
                id="password"
                name="password"
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                required
                autocomplete="current-password"
                :placeholder="t('auth.passwordPlaceholder')"
                @input="clearError"
                class="w-full px-4 py-2.5 pr-12 border rounded-input text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent transition"
                :class="error && credentialError ? 'border-red-400 bg-red-50' : 'border-gray-300'"
              />
              <button
                type="button"
                @click="showPassword = !showPassword"
                class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
              >
                <svg v-if="!showPassword" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                </svg>
                <svg v-else class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                </svg>
              </button>
            </div>
          </div>

          <!-- Sign In button -->
          <button
            type="submit"
            :disabled="loading || isLocked || retryingLogout || ssoLoading"
            class="w-full py-2.5 text-white font-medium rounded-btn transition disabled:cursor-not-allowed text-sm"
            :class="isLocked
              ? 'bg-gray-400 hover:bg-gray-400 opacity-80'
              : 'bg-brand-600 hover:bg-brand-700 disabled:opacity-50'"
          >
            <span v-if="isLocked" class="flex items-center justify-center gap-2">
              <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
              </svg>
              {{ t('auth.lockedOut') }} ({{ lockCountdown }}s)
            </span>
            <span v-else-if="loading" class="flex items-center justify-center gap-2">
              <svg class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
              </svg>
              {{ t('auth.signingIn') }}
            </span>
            <span v-else>{{ t('auth.login') }}</span>
          </button>
        </form>

        <!-- Microsoft sign-in: only shown once the server has it switched on -->
        <template v-if="microsoftEnabled && passwordEntryAllowed">
          <div class="my-5 flex items-center gap-3 text-xs text-gray-400">
            <span class="h-px flex-1 bg-gray-200"></span>
            {{ t('auth.orDivider') }}
            <span class="h-px flex-1 bg-gray-200"></span>
          </div>
          <button
            type="button"
            :disabled="ssoLoading || loading || retryingLogout"
            @click="loginWithMicrosoft"
            class="w-full py-2.5 flex items-center justify-center gap-2.5 border border-gray-300 rounded-btn text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition disabled:opacity-50 disabled:cursor-not-allowed"
          >
            <svg class="w-4 h-4" viewBox="0 0 21 21" aria-hidden="true">
              <rect x="1" y="1" width="9" height="9" fill="#f25022" />
              <rect x="11" y="1" width="9" height="9" fill="#7fba00" />
              <rect x="1" y="11" width="9" height="9" fill="#00a4ef" />
              <rect x="11" y="11" width="9" height="9" fill="#ffb900" />
            </svg>
            {{ t('auth.loginWith', { provider: t('auth.microsoft') }) }}
          </button>
        </template>

        <!-- Register link -->
        <div class="mt-6 dark:mt-5 text-center text-sm text-gray-500">
          {{ t('auth.noAccount') }}
          <router-link to="/register" class="text-red-600 font-medium hover:text-red-700 transition">{{ t('auth.register') }}</router-link>
        </div>

        <!-- Locale + theme toggle -->
        <div class="mt-8 dark:mt-6 flex justify-center items-center gap-4 text-sm border-t border-gray-200 pt-6 dark:pt-5">
          <ThemeToggle />
          <span aria-hidden="true" class="text-gray-300">|</span>
          <button
            @click="setLocale('en')"
            :class="locale === 'en' ? 'text-red-600 font-semibold' : 'text-gray-400 hover:text-gray-600'"
            class="transition"
          >English</button>
          <span aria-hidden="true" class="text-gray-300">|</span>
          <button
            @click="setLocale('zh')"
            :class="locale === 'zh' ? 'text-red-600 font-semibold' : 'text-gray-400 hover:text-gray-600'"
            class="transition"
          >中文</button>
        </div>

      </div>
    </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import AppLogo from '@/components/ui/AppLogo.vue'
import LoginHeroPanel from '@/components/auth/LoginHeroPanel.vue'
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { isAxiosError } from 'axios'
import { authApi, MissingCsrfCookie } from '@/api'
import { passwordEntryAllowed } from '@/utils/passwordPolicy'
import { consumeRedirect } from '@/utils/postLoginRedirect'
import { consumeSsoError, newSsoState } from '@/utils/sso'
import ThemeToggle from '@/components/ui/ThemeToggle.vue'
import { useAuthStore } from '@/stores/auth'

const { t, locale } = useI18n()
const router = useRouter()
const auth = useAuthStore()

const MAX_ATTEMPTS = 5
const LOGIN_TIMEOUT_MS = 15_000

const loading = ref(false)
const error = ref('')
const email = ref('')
const password = ref('')
const retryingLogout = ref(false)
const showPassword = ref(false)
const failedAttempts = ref(0)
const credentialError = ref(false)
const isLocked = ref(false)
const lockCountdown = ref(0)
const shaking = ref(false)
const microsoftEnabled = ref(false)
const ssoLoading = ref(false)

let countdownTimer: ReturnType<typeof setInterval> | null = null
let loginRequest: AbortController | undefined

const attemptsLeft = computed(() => Math.max(0, MAX_ATTEMPTS - failedAttempts.value))

function triggerShake() {
  shaking.value = true
  setTimeout(() => { shaking.value = false }, 600)
}

function startLockout(seconds: number) {
  isLocked.value = true
  lockCountdown.value = seconds
  error.value = ''
  if (countdownTimer) clearInterval(countdownTimer)
  countdownTimer = setInterval(() => {
    lockCountdown.value--
    if (lockCountdown.value <= 0) {
      clearInterval(countdownTimer!)
      countdownTimer = null
      isLocked.value = false
      failedAttempts.value = 0
      error.value = ''
    }
  }, 1000)
}

function clearError() {
  if (error.value) error.value = ''
}

async function retryLogout() {
  if (!auth.logoutPending || retryingLogout.value || loading.value || ssoLoading.value) return
  retryingLogout.value = true
  try {
    await auth.logout()
  } finally {
    retryingLogout.value = false
  }
}

async function loginWithPassword() {
  if (!passwordEntryAllowed || isLocked.value || retryingLogout.value || loading.value || ssoLoading.value) return
  loading.value = true
  error.value = ''
  credentialError.value = false
  showPassword.value = false
  // Use one deadline for CSRF initialization and the subsequent login request.
  const controller = new AbortController()
  loginRequest = controller
  const timeout = setTimeout(() => controller.abort(), LOGIN_TIMEOUT_MS)
  try {
    const { data } = await authApi.login(email.value, password.value, controller.signal)
    if (loginRequest !== controller) return
    if (!data?.user?.id) {
      error.value = t('auth.loginUnavailable')
      return
    }
    password.value = ''
    auth.signedIn(data.user)
    failedAttempts.value = 0
    error.value = ''
    const redirect = consumeRedirect()
    router.push(redirect ? { path: redirect } : { name: 'dashboard' })
  } catch (e) {
    if (loginRequest !== controller) return
    const response = isAxiosError(e) ? e.response : undefined
    const status = response?.status
    if (e instanceof MissingCsrfCookie) {
      error.value = t('auth.loginCookieError')
    } else if (status === 429) {
      const retryAfter = parseInt(response.headers?.['retry-after'] ?? '60', 10)
      startLockout(retryAfter || 60)
    } else if (status === 419) {
      error.value = t('auth.loginSessionError')
    } else if (controller.signal.aborted || (isAxiosError(e) && (e.code === 'ECONNABORTED' || e.code === 'ETIMEDOUT'))) {
      error.value = t('auth.loginTimeout')
    } else if (status === 403) {
      error.value = response.data?.message || t('auth.loginBlocked')
    } else if (status === 401 && response.config.method === 'post') {
      credentialError.value = true
      failedAttempts.value = Math.min(failedAttempts.value + 1, MAX_ATTEMPTS)
      error.value = t('auth.invalidCredentials')
      triggerShake()
    } else {
      error.value = t('auth.loginUnavailable')
    }
  } finally {
    clearTimeout(timeout)
    loginRequest = undefined
    loading.value = false
  }
}

async function loginWithMicrosoft() {
  ssoLoading.value = true
  try {
    const { data } = await authApi.redirectMicrosoft(newSsoState())
    window.location.assign(data.url)
  } catch {
    error.value = t('auth.ssoFailed')
    ssoLoading.value = false
  }
}

onMounted(async () => {
  // Why a Microsoft sign-in that just bounced back here did not go through.
  const ssoError = consumeSsoError()
  if (ssoError) error.value = ssoError
  window.addEventListener('online', retryLogout)

  try {
    const { data } = await authApi.providers()
    microsoftEnabled.value = data.microsoft === true
  } catch {
    microsoftEnabled.value = false
  }
})

function setLocale(l: string) {
  locale.value = l
  auth.changeLocale(l)
}

onUnmounted(() => {
  loginRequest?.abort()
  loginRequest = undefined
  window.removeEventListener('online', retryLogout)
  if (countdownTimer) clearInterval(countdownTimer)
})
</script>

<style scoped>
@keyframes shake {
  0%, 100% { transform: translateX(0); }
  15%       { transform: translateX(-7px); }
  30%       { transform: translateX(7px); }
  45%       { transform: translateX(-5px); }
  60%       { transform: translateX(5px); }
  75%       { transform: translateX(-3px); }
  90%       { transform: translateX(3px); }
}
.shake { animation: shake 0.55s ease-in-out; }

.error-slide-enter-active { transition: all 0.25s ease-out; }
.error-slide-leave-active  { transition: all 0.2s ease-in; }
.error-slide-enter-from    { opacity: 0; transform: translateY(-8px); }
.error-slide-leave-to      { opacity: 0; transform: translateY(-4px); }
</style>
