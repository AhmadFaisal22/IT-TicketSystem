<template>
  <span class="pw-chip" :class="cls">{{ label }}</span>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = withDefaults(defineProps<{
  kind?: 'status' | 'priority'
  value: string
}>(), { kind: 'status' })

const { t } = useI18n()

// Tone classes are defined in main.css and switch colour with the theme.
const statusMap: Record<string, string> = {
  open: 'pw-tone-danger',
  in_progress: 'pw-tone-info',
  pending: 'pw-tone-warn',
  resolved: 'pw-tone-ok',
  closed: 'pw-tone-neutral',
}

const priorityMap: Record<string, string> = {
  critical: 'pw-tone-danger',
  high: 'pw-tone-warn',
  medium: 'pw-tone-info',
  low: 'pw-tone-neutral',
}

const cls = computed(() =>
  (props.kind === 'priority' ? priorityMap : statusMap)[props.value] || 'pw-tone-neutral'
)

const label = computed(() => t(`ticket.${props.value}`))
</script>
