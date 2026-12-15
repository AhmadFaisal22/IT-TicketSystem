<template>
  <div class="dashboard">
    <!-- Range selector (segmented) -->
    <div class="flex items-center justify-between mb-6">
      <div class="inline-flex rounded-btn bg-white border border-gray-200 p-1">
        <button v-for="r in ranges" :key="r.value" @click="range = r.value; loadData()"
          class="px-3 dark:max-[370px]:px-1 py-1 rounded-md text-sm font-medium transition"
          :class="range === r.value
            ? 'bg-gray-100 text-gray-900'
            : 'text-gray-500 hover:text-gray-900'">
          {{ t(`dashboard.range.${r.key}`) }}
        </button>
      </div>
    </div>

    <LoadError v-if="loadError" :reason="loadError" @retry="loadData" />
    <template v-else>
    <!-- KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-6">
      <StatCard variant="open" :icon="TicketIcon"
        :value="stats?.total_open ?? '—'" :label="t('dashboard.totalOpen')" />
      <StatCard variant="progress" :icon="ClockIcon"
        :value="stats?.avg_resolution_hours ? t('dashboard.hours', { n: stats.avg_resolution_hours }) : '—'"
        :label="t('dashboard.avgResolution')" />
      <StatCard variant="resolved" :icon="ShieldCheckIcon"
        :value="slaData?.overall_compliance != null ? `${slaData.overall_compliance}%` : '—'"
        :label="t('dashboard.slaCompliance')" />
      <StatCard variant="pending" :icon="ExclamationTriangleIcon"
        :value="slaData?.currently_at_risk ?? '—'" :label="t('dashboard.slaAtRisk')" />
    </div>

    <!-- Charts row 1 -->
    <div class="chart-pair grid grid-cols-1 gap-4 mb-4">
      <BaseCard>
        <h3 class="font-semibold text-gray-900 mb-4">{{ t('dashboard.trend') }}</h3>
        <div ref="trendContainer">
          <ApexChart v-if="trendSeries.length" type="area" height="220"
            :options="trendOptions" :series="trendSeries" />
          <p v-else-if="stats" class="empty-chart">{{ t('ticket.noTickets') }}</p>
        </div>
      </BaseCard>
      <BaseCard>
        <div class="flex items-center justify-between gap-2 mb-4">
          <h3 class="font-semibold text-gray-900">{{ t('dashboard.ticketsByStatus') }}</h3>
          <span class="text-xs text-gray-500">{{ t('dashboard.allTime') }}</span>
        </div>
        <TicketStatusChart v-if="stats" :counts="stats.status_counts" />
      </BaseCard>
    </div>

    <!-- Charts row 2 -->
    <div class="breakdown grid grid-cols-1 gap-4 mb-4">
      <BaseCard>
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
          <h3 class="font-semibold text-gray-900">{{ t('dashboard.ticketsByPriority') }}</h3>
          <span class="text-xs text-gray-500">{{ t('dashboard.unresolved') }}</span>
        </div>
        <ApexChart v-if="prioritySeries.length" type="bar" height="200"
          :options="priorityOptions" :series="prioritySeries" />
        <p v-else-if="stats" class="empty-chart">{{ t('dashboard.noActive') }}</p>
      </BaseCard>
      <BaseCard>
        <h3 class="font-semibold text-gray-900 mb-4">{{ t('dashboard.ticketsByDept') }}</h3>
        <div v-if="departments.length" class="department-chart">
          <ul class="department-bars text-sm" :aria-label="t('dashboard.ticketsByDept')">
            <li v-for="item in departments" :key="item.id">
              <span class="min-w-0 font-medium text-gray-700 [overflow-wrap:anywhere]">{{ item.name }}</span>
              <div class="department-track h-3 rounded-full bg-gray-100" aria-hidden="true">
                <div class="h-full rounded-full pw-tone-info bg-current" :style="{ width: item.width }"></div>
              </div>
              <span class="text-right font-semibold text-gray-900 tabular-nums">{{ item.count.toLocaleString(locale) }}</span>
            </li>
          </ul>
        </div>
        <p v-else-if="stats" class="empty-chart">{{ t('ticket.noTickets') }}</p>
      </BaseCard>
    </div>

    <!-- IT Staff workload -->
    <BaseCard>
      <h3 class="font-semibold text-gray-900 mb-4">{{ t('dashboard.itWorkload') }}</h3>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div v-for="staff in stats?.it_staff_load" :key="staff.id"
          class="flex items-center gap-3 p-3 bg-gray-50 rounded-input">
          <div class="w-9 h-9 rounded-full bg-gray-200 flex items-center justify-center text-sm font-semibold text-gray-700 flex-shrink-0">
            {{ staff.name?.[0]?.toUpperCase() }}
          </div>
          <div class="min-w-0">
            <p class="text-sm font-medium text-gray-800 truncate">{{ staff.name }}</p>
            <p class="text-xs text-gray-500">{{ t('dashboard.staffOpen', { n: staff.open_count }) }}</p>
          </div>
        </div>
        <p v-if="stats && !stats.it_staff_load?.length" class="text-sm text-gray-400">{{ t('dashboard.noStaff') }}</p>
      </div>
    </BaseCard>
    </template>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import ApexChart from 'vue3-apexcharts'
import type { ApexOptions } from 'apexcharts'
import { useI18n } from 'vue-i18n'
import { useElementSize, usePreferredReducedMotion } from '@vueuse/core'
import { TicketIcon, ClockIcon, ShieldCheckIcon, ExclamationTriangleIcon } from '@heroicons/vue/24/outline'
import { dashboardApi } from '@/api'
import { useLoad } from '@/composables/useLoad'
import LoadError from '@/components/ui/LoadError.vue'
import { useThemeStore } from '@/stores/theme'
import TicketStatusChart from '@/components/dashboard/TicketStatusChart.vue'
import StatCard from '@/components/ui/StatCard.vue'
import BaseCard from '@/components/ui/BaseCard.vue'

const { t, locale } = useI18n()

const range = ref(30)
const ranges = [{ key: '7d', value: 7 }, { key: '30d', value: 30 }, { key: '90d', value: 90 }]

interface DashboardStats {
  total_open: number
  avg_resolution_hours: number
  status_counts: Record<string, number> | []
  priority_counts: Record<string, number>
  trends: { date: string, created: number, resolved: number }[]
  department_counts: { department: { id: number, name: string, name_zh?: string } | null, count: number }[]
  it_staff_load: { id: number, name: string, open_count: number }[]
}
const stats = ref<DashboardStats | null>(null)
const slaData = ref<{ overall_compliance: number, currently_at_risk: number } | null>(null)

const { load: loadData, loadError } = useLoad(
  () => Promise.all([dashboardApi.stats(range.value), dashboardApi.sla(range.value)]),
  ([s, sla]) => {
    stats.value = s.data
    slaData.value = sla.data
  },
)

const theme = useThemeStore()
const reducedMotion = usePreferredReducedMotion()
const trendContainer = ref<HTMLElement>()
const { width: trendWidth } = useElementSize(trendContainer)

// ApexCharts needs resolved colours when it draws its SVGs. Read the same
// dark tokens as the cards and status badges each time the theme changes.
const palette = computed(() => {
  if (!theme.isDark) {
    return { accent: '#b8231c', ok: '#15803d', warn: '#b45309', info: '#1d4ed8', neutral: '#a8a29e',
      text: '#57534e', grid: '#e8e5df' }
  }
  const styles = getComputedStyle(document.documentElement)
  const color = (name: string) => styles.getPropertyValue('--' + name).trim()
  return {
    accent: color('accent'), ok: color('ok'), warn: color('warn'), info: color('info'),
    neutral: color('muted'), text: color('secondary'), grid: color('line'),
  }
})

// ApexCharts defaults to dark text; follow the app theme so legends/axes
// stay readable in dark mode.
const baseChart = computed(() => ({
  toolbar: { show: false },
  animations: { enabled: reducedMotion.value !== 'reduce' },
  foreColor: palette.value.text,
  fontFamily: 'inherit',
}))
const baseTooltip = computed<ApexOptions['tooltip']>(() => ({ theme: theme.isDark ? 'dark' : 'light' }))

const gridStyle = computed(() => ({
  borderColor: palette.value.grid,
  strokeDashArray: 4,
  xaxis: { lines: { show: false } },
  padding: { left: 8, right: 8 },
}))

const trendSeries = computed(() => {
  if (!stats.value?.trends?.length) return []
  return [
    { name: t('dashboard.created'), data: stats.value.trends.map(day => day.created) },
    { name: t('ticket.resolved'), data: stats.value.trends.map(day => day.resolved) }
  ]
})

// Keep sparse charts on integer ticks, with optional room for labels above bars.
function countAxis(values: number[], headroom = 0) {
  const peak = Math.max(1, ...values)
  const step = Math.ceil(peak / 4)
  const ticks = Math.ceil(peak * (1 + headroom) / step)
  return { min: 0, max: ticks * step, tickAmount: ticks, decimalsInFloat: 0 }
}

const trendOptions = computed<ApexOptions>(() => ({
  chart: baseChart.value,
  tooltip: {
    ...baseTooltip.value,
    x: { formatter: (label: string, point: { dataPointIndex: number }) =>
      stats.value?.trends[point.dataPointIndex]?.date ?? label },
  },
  xaxis: {
    categories: stats.value?.trends?.map(day => day.date.replace(/^\d{4}-(\d\d)-(\d\d)$/, '$1/$2')) || [],
    tickAmount: Math.max(2, Math.floor((trendWidth.value - 48) / 64)),
    axisBorder: { show: false }, axisTicks: { show: false },
    tooltip: { enabled: false },
    labels: { rotate: 0 },
  },
  yaxis: countAxis(trendSeries.value.flatMap(series => series.data)),
  colors: [palette.value.accent, palette.value.ok],
  stroke: { curve: 'monotoneCubic', width: 2.5, lineCap: 'round' },
  fill: { type: 'gradient', gradient: { shadeIntensity: 0, opacityFrom: 0.24, opacityTo: 0, stops: [0, 100] } },
  grid: gridStyle.value,
  markers: { size: stats.value?.trends?.length <= 10 ? 3.5 : 0, strokeWidth: 0, hover: { size: 5 } },
  dataLabels: { enabled: false },
  legend: { position: 'top', horizontalAlign: 'right', fontSize: '13px', markers: { size: 5, strokeWidth: 0 } },
}))

const priorityLabels = ['critical', 'high', 'medium', 'low']
const prioritySeries = computed(() => {
  const data = priorityLabels.map(p => stats.value?.priority_counts?.[p] || 0)
  return data.some(Boolean) ? [{ name: t('dashboard.ticketCount'), data }] : []
})

const priorityOptions = computed<ApexOptions>(() => ({
  chart: baseChart.value,
  tooltip: baseTooltip.value,
  xaxis: {
    categories: priorityLabels.map(p => t(`ticket.${p}`)),
    tickAmount: priorityLabels.length, labels: { rotate: 0 },
    axisBorder: { show: false }, axisTicks: { show: false },
  },
  yaxis: countAxis(prioritySeries.value[0]?.data ?? [], 0.1),
  colors: [palette.value.accent, palette.value.warn, palette.value.info, palette.value.neutral],
  grid: { ...gridStyle.value, padding: { left: 0, right: 4, top: 22 } },
  fill: { type: 'solid', opacity: 0.9 },
  legend: { show: false },
  dataLabels: { enabled: true, offsetY: -26, style: { fontSize: '13px', fontWeight: 600, colors: [palette.value.text] } },
  plotOptions: { bar: {
    distributed: true, borderRadius: 6, borderRadiusApplication: 'end',
    columnWidth: '40%', dataLabels: { position: 'top' },
  } },
}))

const departments = computed(() => {
  const ordered = [...(stats.value?.department_counts ?? [])].sort((a, b) => b.count - a.count)
  const max = ordered[0]?.count || 1
  return ordered.map(({ department, count }) => ({
    id: department?.id ?? department?.name ?? 'unknown',
    name: (locale.value === 'zh' && department?.name_zh) || department?.name || '—',
    count,
    width: (100 * count / max) + '%',
  }))
})

onMounted(loadData)
</script>

<style scoped>
.dashboard { container-type: inline-size; }
@container (min-width: 56rem) {
  .chart-pair { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@container (min-width: 44rem) {
  .breakdown { grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); }
  .department-chart { display: grid; align-items: center; min-height: 200px; }
}
.department-chart { container-type: inline-size; }
.department-bars {
  display: grid;
  grid-template-columns: fit-content(42%) minmax(0, 1fr) auto;
  column-gap: 1.25rem;
  max-height: 200px;
  overflow-y: auto;
}
.department-bars li {
  display: grid;
  grid-template-columns: subgrid;
  grid-column: 1 / -1;
  align-items: center;
  min-height: 3.125rem;
  padding-block: 0.5rem;
  padding-right: 0.5rem;
}
@container (max-width: 23rem) {
  .department-bars { grid-template-columns: minmax(0, 1fr) auto; row-gap: 0.25rem; max-height: 14.75rem; }
  .department-track { grid-area: 2 / 1 / 3 / -1; margin-top: 0.5rem; }
}
.empty-chart {
  @apply grid place-items-center h-[200px] text-sm text-gray-500;
}
.dark .empty-chart { color: var(--secondary); }
.dark .pw-card :deep(.apexcharts-tooltip.apexcharts-theme-dark) {
  --apx-tt-bg: var(--field);
  --apx-tt-border: var(--stroke);
  --apx-tt-color: var(--heading);
  --apx-tt-color-muted: var(--secondary);
}
.dark .pw-card :deep(.apexcharts-xaxistooltip),
.dark .pw-card :deep(.apexcharts-yaxistooltip) {
  --apx-axt-bg: var(--field);
  --apx-axt-border: var(--stroke);
  --apx-axt-color: var(--heading);
}
</style>
