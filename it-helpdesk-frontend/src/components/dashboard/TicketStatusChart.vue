<template>
  <div class="status-chart">
    <div class="status-content">
      <div class="status-ring">
        <!-- The keyboard-accessible links below expose the same data and actions. -->
        <svg viewBox="0 0 184 184" fill="none" aria-hidden="true" class="-rotate-90">
          <circle v-if="!total" cx="92" cy="92" :r="radius" :stroke-width="thickness"
            stroke="var(--line, #e8e5df)" />
          <circle v-for="arc in arcs" :key="arc.key" cx="92" cy="92" :r="radius"
            pathLength="100" stroke="currentColor" :stroke-width="thickness"
            :stroke-linecap="arc.cap" :stroke-dasharray="arc.dash" :stroke-dashoffset="arc.offset"
            class="cursor-pointer motion-safe:transition-opacity" :class="[arc.tone, { 'opacity-30': active && active.key !== arc.key }]"
            @mouseenter="hovered = arc.key" @mouseleave="hovered = ''" @click="$router.push(arc.to)" />
        </svg>
        <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center gap-1">
          <strong class="status-value font-semibold leading-none tracking-tight tabular-nums text-gray-900"
            :style="{ fontSize: Math.min(21, 99 / centerValue.length) + 'cqi' }">{{ centerValue }}</strong>
          <span class="status-label font-medium" :class="active?.tone || 'text-gray-500'">
            {{ active?.label || t('dashboard.totalTickets') }}
          </span>
        </div>
      </div>

      <nav class="status-legend tabular-nums" :aria-label="t('dashboard.ticketsByStatus')">
        <router-link v-for="row in rows" :key="row.key" :to="row.to"
          class="status-row rounded-lg text-sm text-gray-700" :class="{ 'bg-gray-50': active?.key === row.key }"
          @mouseenter="hovered = row.key" @mouseleave="hovered = ''"
          @focus="focused = row.key" @blur="focused = ''">
          <span class="flex items-center gap-2.5 font-medium">
            <span class="size-2.5 shrink-0 rounded-full bg-current" :class="row.tone"></span>
            {{ row.label }}
          </span>
          <strong class="text-right font-semibold text-gray-900">{{ row.count.toLocaleString(locale) }}</strong>
          <span class="text-right text-gray-500">{{ row.percent }}</span>
        </router-link>
      </nav>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { ticketStatusTones } from '@/constants/ticketStatus'

// Laravel serializes an empty status map as [].
const props = defineProps<{ counts: Record<string, number> | [] }>()
const { t, locale } = useI18n()
const hovered = ref('')
const focused = ref('')
const counts = computed(() => Object.entries(ticketStatusTones).map(([key, tone]) => ({
  key, tone, count: Number(props.counts[key] || 0),
})))
const total = computed(() => counts.value.reduce((sum, row) => sum + row.count, 0))

const rows = computed(() => {
  const format = new Intl.NumberFormat(locale.value, { style: 'percent', maximumFractionDigits: 1 })
  return counts.value.map(row => {
    const share = total.value ? row.count / total.value : 0
    let percent = total.value ? format.format(share) : '—'
    if (share > 0 && share < 0.001) percent = '<0.1%'
    if (share < 1 && share > 0.999) percent = '>99.9%'
    return { ...row, share, percent, label: t(`ticket.${row.key}`), to: { name: 'tickets', query: { status: row.key } } }
  })
})
const active = computed(() => rows.value.find(row => row.key === (hovered.value || focused.value)))
const centerValue = computed(() => (active.value?.count ?? total.value).toLocaleString(locale.value))

const radius = 82
const thickness = 16
// All lengths are percentages of the circumference. Allow space for both
// rounded caps. Very small slices use flat ends so they never cover a neighbour.
const capLength = 100 * thickness / (2 * Math.PI * radius)
const arcs = computed(() => {
  let start = 0
  return rows.value.filter(row => row.count > 0).map(row => {
    const length = row.share * 100
    const gap = Math.min(1.2, length / 4)
    const cap: 'round' | 'butt' = length > capLength + gap ? 'round' : 'butt'
    const inset = gap + (cap === 'round' ? capLength : 0)
    const offset = -start - inset / 2
    start += length
    return { ...row, offset, dash: length === 100 ? undefined : `${length - inset} 100`, cap }
  })
})
</script>

<style scoped>
.status-chart { container-type: inline-size; }
.status-content {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(min-content, 1.15fr);
  gap: clamp(1rem, 6cqi, 2.5rem);
  align-items: center;
  min-height: 220px;
}
.status-ring {
  position: relative;
  width: min(100%, 12.75rem);
  justify-self: center;
  container-type: inline-size;
}
.status-label { font-size: clamp(0.8125rem, 8cqi, 0.9375rem); }
.status-legend {
  display: grid;
  grid-template-columns: minmax(min-content, 1fr) auto auto;
  column-gap: clamp(0.625rem, 3.5cqi, 1.5rem);
}
.status-row {
  display: grid;
  grid-column: 1 / -1;
  grid-template-columns: subgrid;
  align-items: center;
  padding: 0.5rem;
  min-height: 2.75rem;
}
@container (max-width: 30rem) {
  .status-content { gap: 1rem; }
  .status-legend { column-gap: 0.625rem; }
  .status-row { padding-inline: 0.25rem; }
}
@container (max-width: 24rem) {
  .status-content { grid-template-columns: 1fr; gap: 0.75rem; }
  .status-ring { width: 10.5rem; }
}
</style>
