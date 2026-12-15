<template>
  <div class="pointer-events-auto flex items-start gap-3 rounded-card border border-gray-200 bg-white p-4 shadow-soft-lg"
    @mouseenter="hovered = true" @mouseleave="hovered = false"
    @focusin="focused = true" @focusout="focused = false">
    <CheckCircleIcon v-if="notice.title === 'importResult' && !notice.rejected"
      class="h-6 w-6 shrink-0 text-green-700" aria-hidden="true" />
    <ExclamationTriangleIcon v-else-if="notice.title === 'importResult'"
      class="h-6 w-6 shrink-0 text-yellow-700" aria-hidden="true" />
    <ExclamationCircleIcon v-else class="h-6 w-6 shrink-0 text-red-600" aria-hidden="true" />
    <div class="min-w-0 flex-1 text-sm" :role="notice.title === 'importResult' ? 'status' : 'alert'">
      <template v-if="notice.title === 'importResult'">
        <p class="font-semibold text-gray-900">{{ t('feedback.importResult') }}</p>
        <p class="mt-1 text-gray-600">{{ t('asset.importResult', { created: notice.created, rejected: notice.rejected }) }}</p>
      </template>
      <template v-else>
        <p class="font-semibold text-gray-900">{{ t(`feedback.${notice.title}`) }}</p>
        <p class="mt-1 text-gray-600">{{ t(`feedback.reason.${notice.reason}`) }}</p>
        <p v-if="checkResult" class="mt-1 text-gray-700">{{ t('feedback.checkResult') }}</p>
      </template>
    </div>
    <button type="button" :aria-label="t('feedback.dismiss')" @click="dismiss"
      class="-m-2 shrink-0 rounded-btn p-2 text-gray-600 hover:bg-gray-100 hover:text-gray-900">
      <XMarkIcon class="h-5 w-5" aria-hidden="true" />
    </button>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useTimeoutFn } from '@vueuse/core'
import { CheckCircleIcon, ExclamationCircleIcon, ExclamationTriangleIcon, XMarkIcon } from '@heroicons/vue/24/outline'
import { useFeedbackStore } from '@/stores/feedback'

const feedback = useFeedbackStore()
const props = defineProps<{ notice: (typeof feedback.notices)[number] }>()
const checkResult = computed(() => {
  const n = props.notice
  return n.title !== 'importResult' && ['save', 'assign', 'status', 'remove', 'import'].includes(n.title)
    && ['timeout', 'network', 'server', 'unexpected'].includes(n.reason)
})
const { t } = useI18n()
const hovered = ref(false)
const focused = ref(false)
const dismiss = () => feedback.dismiss(props.notice.id)
const { start, stop } = useTimeoutFn(dismiss, 8000)
watch([hovered, focused], ([over, focus]) => over || focus ? stop() : start())
</script>
