<template>
  <div class="pw-card p-4 sm:p-5">
    <div class="flex items-start justify-between gap-3">
      <div class="min-w-0">
        <div class="text-[12.5px] font-medium text-gray-500 truncate">{{ label }}</div>
        <div class="mt-2 text-[29px] font-semibold leading-none tracking-tight text-gray-900 tabular-nums">{{ value }}</div>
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
