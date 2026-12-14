<template>
  <div class="pw-card p-4 sm:p-5 dark:max-[360px]:p-3 dark:flex dark:flex-col">
    <div class="flex items-start justify-between gap-3 dark:grid dark:grow dark:grid-cols-[minmax(0,1fr)_auto] dark:gap-x-2 dark:gap-y-0">
      <div class="min-w-0 dark:contents">
        <div class="text-[12.5px] dark:text-sm font-medium text-gray-500 truncate dark:whitespace-normal dark:break-words">{{ label }}</div>
        <div class="mt-2 text-[29px] font-semibold leading-none tracking-tight text-gray-900 tabular-nums dark:col-span-2 dark:row-start-2 dark:self-end dark:break-words">{{ value }}</div>
      </div>
      <div v-if="$slots.icon || icon" class="flex-shrink-0" :class="toneClass">
        <slot name="icon">
          <component :is="icon" v-if="icon" class="w-5 h-5" />
        </slot>
      </div>
    </div>
    <div v-if="trend" class="mt-3 text-xs text-gray-500">{{ trend }}</div>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'

const props = withDefaults(defineProps<{
  variant?: 'open' | 'progress' | 'pending' | 'resolved' | 'closed' | 'brand'
  value: string | number
  label: string
  icon?: any
  trend?: string
}>(), { variant: 'brand' })

// The variant only colours the small icon; the card itself stays neutral.
const map: Record<string, string> = {
  open: 'text-brand-600',
  brand: 'text-brand-600',
  progress: 'pw-tone-info',
  pending: 'pw-tone-warn',
  resolved: 'pw-tone-ok',
  closed: 'pw-tone-neutral',
}

const toneClass = computed(() => map[props.variant] || map.brand)
</script>
