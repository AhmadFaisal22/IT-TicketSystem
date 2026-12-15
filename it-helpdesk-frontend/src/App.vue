<template>
  <router-view />
  <Teleport to="body">
    <div class="pointer-events-none fixed inset-x-4 bottom-[max(1rem,env(safe-area-inset-bottom))] z-[100] flex flex-col gap-3 sm:left-auto sm:w-96">
      <ToastNotice v-for="notice in feedback.notices" :key="notice.id" :notice="notice" />
    </div>
  </Teleport>
</template>

<script setup lang="ts">
import { onErrorCaptured } from 'vue'
import { useEventListener } from '@vueuse/core'
import { useFeedbackStore } from '@/stores/feedback'
import ToastNotice from '@/components/ui/ToastNotice.vue'

const feedback = useFeedbackStore()
onErrorCaptured(error => {
  if (feedback.handle(error)) return false
})
// Promises started by a timer or a detached callback can escape Vue.
useEventListener(window, 'unhandledrejection', event => {
  if (feedback.handle(event.reason)) event.preventDefault()
})
</script>
