<template>
  <span class="pw-chip" :class="cls">{{ label }}</span>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { ticketStatusTones } from '@/constants/ticketStatus'

const props = withDefaults(defineProps<{
  kind?: 'status' | 'priority'
  value: string
}>(), { kind: 'status' })

const { t } = useI18n()

// Tone classes are defined in main.css and switch colour with the theme.
const priorityMap: Record<string, string> = {
  critical: 'pw-tone-danger',
  high: 'pw-tone-warn',
  medium: 'pw-tone-info',
  low: 'pw-tone-neutral',
}

const cls = computed(() =>
  (props.kind === 'priority' ? priorityMap : ticketStatusTones)[props.value] || 'pw-tone-neutral'
)

const label = computed(() => t(`ticket.${props.value}`))
</script>
