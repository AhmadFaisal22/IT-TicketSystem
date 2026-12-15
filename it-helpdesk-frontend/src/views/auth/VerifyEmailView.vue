<template>
  <div class="min-h-screen flex items-center justify-center bg-gray-100 p-4">
    <div class="pw-auth w-full max-w-sm">

      <!-- Logo -->
      <div class="flex items-center gap-3 mb-8 justify-center">
        <AppLogo class="h-8" />
        <span class="text-sm text-gray-400 font-medium">IT Ticketing System</span>
      </div>

      <!-- Card -->
      <div class="pw-card p-8">

        <p v-if="!passwordEntryAllowed" role="alert" class="text-sm text-red-700">{{ $t('auth.insecureConnection') }}</p>
        <!-- Success -->
        <div v-else-if="state === 'success'" class="text-center">
          <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
            <svg class="w-8 h-8 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
            </svg>
          </div>
          <h2 class="text-xl font-semibold text-gray-800 mb-2">Your account is ready</h2>
          <p class="text-sm text-gray-500 mb-6">{{ message }}</p>
          <router-link to="/login"
            class="block w-full text-center py-2.5 rounded-btn bg-brand-600 hover:bg-brand-700 text-sm font-semibold text-white transition">
            Sign in
          </router-link>
        </div>

        <!-- Link missing, expired or already used -->
        <div v-else-if="state === 'failure'" class="text-center">
          <div class="w-16 h-16 bg-red-100 rounded-full flex items-center justify-center mx-auto mb-4">
            <svg class="w-8 h-8 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
          </div>
          <h2 class="text-xl font-semibold text-gray-800 mb-2">This link can't be used</h2>
          <p class="text-sm text-gray-500 mb-6">{{ message }}</p>
          <router-link to="/register"
            class="block w-full text-center py-2.5 rounded-btn bg-brand-600 hover:bg-brand-700 text-sm font-semibold text-white transition">
            Register again
          </router-link>
        </div>

        <!-- Choose a password -->
        <div v-else>
          <div class="mb-6">
            <h2 class="text-xl font-semibold text-gray-800">Choose your password</h2>
            <p class="text-sm text-gray-500 mt-1">
              This finishes setting up the account for <span class="font-medium">{{ email }}</span>.
            </p>
          </div>

          <form @submit.prevent="submit" class="space-y-4">
            <div>
              <label for="password" class="block text-sm font-medium text-gray-700 mb-1.5">Password</label>
              <div class="relative">
                <input id="password" v-model="password" :type="showPassword ? 'text' : 'password'" required
                  :minlength="PASSWORD_MIN_LENGTH" autocomplete="new-password" autofocus
                  class="w-full px-4 py-2.5 pr-12 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent transition"
                  :class="fieldError('password') ? 'border-red-400 bg-red-50' : ''" />
                <button type="button" @click="showPassword = !showPassword"
                  :title="showPassword ? 'Hide password' : 'Show password'"
                  class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                  <EyeSlashIcon v-if="showPassword" class="w-5 h-5" />
                  <EyeIcon v-else class="w-5 h-5" />
                </button>
              </div>
              <p class="text-xs mt-1.5" :class="fieldError('password') ? 'text-red-600' : 'text-gray-400'">
                {{ fieldError('password') || PASSWORD_HINT }}
              </p>
            </div>

            <div>
              <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-1.5">Confirm password</label>
              <input id="password_confirmation" v-model="passwordConfirmation" :type="showPassword ? 'text' : 'password'" required
                autocomplete="new-password"
                class="w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent transition" />
            </div>

            <p v-if="genericError" class="text-xs text-red-600 bg-red-50 border border-red-200 rounded-lg px-3 py-2">
              {{ genericError }}
            </p>

            <button type="submit" :disabled="loading"
              class="w-full py-2.5 bg-red-600 text-white rounded-lg text-sm font-semibold hover:bg-red-700 disabled:opacity-50 transition flex items-center justify-center gap-2">
              <div v-if="loading" class="w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin"></div>
              {{ loading ? 'Saving…' : 'Set password' }}
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import AppLogo from '@/components/ui/AppLogo.vue'
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { consumeEmailLink } from '@/utils/emailLink'
import { EyeIcon, EyeSlashIcon } from '@heroicons/vue/24/outline'
import { authApi } from '@/api'
import { PASSWORD_HINT, PASSWORD_MIN_LENGTH, passwordEntryAllowed, passwordProblem } from '@/utils/passwordPolicy'

const router = useRouter()

const state   = ref<'form' | 'success' | 'failure'>('form')
const message = ref('')
const token   = ref('')
const email   = ref('')

const password             = ref('')
const passwordConfirmation = ref('')
const showPassword         = ref(false)
const loading              = ref(false)
const errors               = ref<Record<string, string[]>>({})
const genericError         = ref('')

onMounted(() => {
  const link = consumeEmailLink(router)
  token.value = link.token
  email.value = link.email

  if (!token.value || !email.value) {
    state.value = 'failure'
    message.value = 'This link is missing required parameters.'
  }
})

function fieldError(field: string): string {
  return errors.value[field]?.[0] ?? ''
}

async function submit() {
  errors.value = {}
  genericError.value = ''

  const problem = passwordProblem(password.value)
  if (problem) {
    errors.value = { password: [problem] }
    return
  }
  if (password.value !== passwordConfirmation.value) {
    errors.value = { password: ['The two passwords do not match.'] }
    return
  }

  loading.value = true
  try {
    await authApi.verifyEmail(token.value, email.value, password.value, passwordConfirmation.value)
    state.value = 'success'
    message.value = 'You can now sign in with your new password.'
  } catch (e: any) {
    const data = e?.response?.data
    if (e?.response?.status === 422 && data?.errors) {
      errors.value = data.errors
    } else if (e?.response?.status === 422) {
      state.value = 'failure'
      message.value = data?.message || 'This link is invalid or has expired.'
    } else {
      genericError.value = data?.message || 'Something went wrong. Please try again.'
    }
  } finally {
    loading.value = false
  }
}
</script>
