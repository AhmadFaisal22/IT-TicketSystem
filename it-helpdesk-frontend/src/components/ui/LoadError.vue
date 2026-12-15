<template>
  <div class="flex items-center gap-3 text-sm"
    :class="compact ? 'flex-wrap pt-3' : 'flex-col px-5 py-10 text-center'">
    <span class="rounded-full bg-red-50 p-2 text-red-700">
      <ExclamationCircleIcon class="h-6 w-6" aria-hidden="true" />
    </span>
    <div role="alert" :class="{ 'min-w-32 flex-1': compact }">
      <p class="font-semibold text-gray-900">{{ title || t('feedback.load') }}</p>
      <p class="mt-1 max-w-md text-gray-600">{{ t(`feedback.reason.${reason}`) }}</p>
    </div>
    <div class="mt-1 flex flex-wrap items-center justify-center gap-4">
      <button type="button" @click="$emit('retry')"
        class="inline-flex items-center gap-1.5 rounded-btn bg-brand-600 px-4 py-2 font-medium text-white hover:bg-brand-700">
        <ArrowPathIcon class="h-4 w-4" aria-hidden="true" />
        {{ t('feedback.retry') }}
      </button>
      <slot />
    </div>
  </div>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { ArrowPathIcon, ExclamationCircleIcon } from '@heroicons/vue/24/outline'
import type { FailureReason } from '@/utils/requestError'

defineProps<{ reason: FailureReason; title?: string; compact?: boolean }>()
defineEmits<{ retry: [] }>()
const { t } = useI18n()
</script>
