<template>
  <div class="min-h-screen flex items-center justify-center bg-gray-100">
    <div class="text-center">
      <div class="w-12 h-12 border-4 border-brand-500 border-t-transparent rounded-full animate-spin mx-auto mb-4"></div>
      <p class="text-gray-600">{{ t('auth.signingIn') }}</p>
    </div>
  </div>
</template>

<script setup lang="ts">
import { onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter, useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { consumeRedirect } from '@/utils/postLoginRedirect'
import { consumeSsoState, saveSsoError } from '@/utils/sso'
import api from '@/api'

const router = useRouter()
const route = useRoute()
const auth = useAuthStore()
const { t } = useI18n()

onMounted(async () => {
  // Microsoft is the only single sign-on provider. Continue only when it
  // returned a code together with the state value this browser sent.
  const expected = consumeSsoState()
  const { code, state } = route.query
  if (typeof code !== 'string' || !code || !expected || state !== expected) {
    saveSsoError(t('auth.ssoFailed'))
    router.replace({ name: 'login' })
    return
  }

  try {
    await router.replace({ path: route.path })
    const { data } = await api.post('/auth/callback/microsoft', { code, state })
    auth.signedIn(data.user)
    const redirect = consumeRedirect()
    router.replace(redirect ? { path: redirect } : { name: 'dashboard' })
  } catch (e: any) {
    saveSsoError(e.response?.data?.message || t('auth.ssoFailed'))
    router.replace({ name: 'login' })
  }
})
</script>
