<template>
  <div>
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
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
      <BaseCard>
        <h3 class="text-sm font-semibold text-gray-900 mb-4">{{ t('dashboard.trend') }}</h3>
        <apexchart v-if="trendSeries.length" type="area" height="220"
          :options="trendOptions" :series="trendSeries" />
      </BaseCard>
      <BaseCard>
        <h3 class="text-sm font-semibold text-gray-900 mb-4">{{ t('dashboard.ticketsByStatus') }}</h3>
        <apexchart v-if="statusSeries.length" type="donut" height="220"
          :options="statusOptions" :series="statusSeries" />
      </BaseCard>
    </div>

    <!-- Charts row 2 -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
      <BaseCard>
        <h3 class="text-sm font-semibold text-gray-900 mb-4">{{ t('dashboard.ticketsByPriority') }}</h3>
        <apexchart v-if="prioritySeries.length" type="bar" height="200"
          :options="priorityOptions" :series="prioritySeries" />
      </BaseCard>
      <BaseCard class="lg:col-span-2">
        <h3 class="text-sm font-semibold text-gray-900 mb-4">{{ t('dashboard.ticketsByDept') }}</h3>
        <apexchart v-if="deptSeries.length" type="bar" height="200"
          :options="deptOptions" :series="deptSeries" />
      </BaseCard>
    </div>

    <!-- IT Staff workload -->
    <BaseCard>
      <h3 class="text-sm font-semibold text-gray-900 mb-4">{{ t('dashboard.itWorkload') }}</h3>
      <div class="grid grid-cols-2 md:grid-cols-4 gap-3 sm:gap-4">
        <div v-for="staff in stats?.it_staff_load" :key="staff.id"
          class="flex items-center gap-3 p-3 bg-gray-50 rounded-input">
          <div class="w-9 h-9 rounded-full bg-gray-200 flex items-center justify-center text-sm font-semibold text-gray-700 flex-shrink-0">
            {{ staff.name?.[0]?.toUpperCase() }}
          </div>
          <div class="min-w-0">
            <p class="text-sm font-medium text-gray-800 truncate">{{ staff.name }}</p>
            <p class="text-xs text-gray-500">{{ staff.open_count }} open</p>
          </div>
        </div>
        <p v-if="!stats?.it_staff_load?.length" class="text-sm text-gray-400">No IT staff found</p>
      </div>
    </BaseCard>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { TicketIcon, ClockIcon, ShieldCheckIcon, ExclamationTriangleIcon } from '@heroicons/vue/24/outline'
import { dashboardApi } from '@/api'
import { useThemeStore } from '@/stores/theme'
import StatCard from '@/components/ui/StatCard.vue'
import BaseCard from '@/components/ui/BaseCard.vue'

const { t, locale } = useI18n()

const range = ref(30)
const ranges = [{ key: '7d', value: 7 }, { key: '30d', value: 30 }, { key: '90d', value: 90 }]

const stats = ref<any>(null)
const slaData = ref<any>(null)

async function loadData() {
  const [s, sla] = await Promise.all([
    dashboardApi.stats(range.value),
    dashboardApi.sla(range.value)
  ])
  stats.value = s.data
  slaData.value = sla.data
}

const theme = useThemeStore()

// ApexCharts needs resolved colours when it draws its SVGs. Read the same
// dark tokens as the cards and status badges each time the theme changes.
const palette = computed(() => {
  if (!theme.isDark) {
    return { accent: '#b8231c', ok: '#15803d', warn: '#b45309', info: '#1d4ed8', neutral: '#a8a29e',
      text: '#57534e', strong: '#1c1917', grid: '#e8e5df', panel: '#ffffff' }
  }
  const styles = getComputedStyle(document.documentElement)
  const color = (name: string) => styles.getPropertyValue('--' + name).trim()
  return {
    accent: color('accent'), ok: color('ok'), warn: color('warn'), info: color('info'),
    neutral: color('muted'), text: color('secondary'), strong: color('heading'),
    grid: color('line'), panel: color('panel'),
  }
})
const labelSize = computed(() => theme.isDark ? '13px' : '12px')

// ApexCharts defaults to dark text; follow the app theme so legends/axes
// stay readable in dark mode.
const baseChart = computed(() => ({
  toolbar: { show: false },
  foreColor: palette.value.text,
  fontFamily: 'inherit',
}))
const baseTooltip = computed(() => ({ theme: theme.isDark ? 'dark' : 'light' }))

// Hairline horizontal gridlines only.
const gridStyle = computed(() => ({
  borderColor: palette.value.grid,
  strokeDashArray: 0,
  xaxis: { lines: { show: false } },
  padding: { left: 8, right: 8 },
}))

const trendSeries = computed(() => {
  if (!stats.value?.trends?.length) return []
  return [
    { name: 'Created', data: stats.value.trends.map((t: any) => t.created) },
    { name: 'Resolved', data: stats.value.trends.map((t: any) => t.resolved) }
  ]
})

const trendOptions = computed(() => ({
  chart: baseChart.value,
  tooltip: baseTooltip.value,
  xaxis: { categories: stats.value?.trends?.map((t: any) => t.date) || [], axisBorder: { show: false }, axisTicks: { show: false } },
  colors: [palette.value.accent, palette.value.neutral],
  stroke: { curve: 'straight', width: 2 },
  fill: { type: 'solid', opacity: [0.08, 0] },
  grid: gridStyle.value,
  markers: { size: 0, hover: { size: 4 } },
  dataLabels: { enabled: false },
  legend: { position: 'top', horizontalAlign: 'right', markers: { size: 5, strokeWidth: 0 } },
}))

const statusLabels = ['open', 'in_progress', 'pending', 'resolved', 'closed']
// Same colours as the status pills: open, in_progress, pending, resolved, closed.
const statusColors = computed(() => {
  const p = palette.value
  return [p.accent, p.info, p.warn, p.ok, p.neutral]
})

const statusSeries = computed(() =>
  stats.value ? statusLabels.map(s => stats.value.status_counts[s] || 0) : []
)
const statusOptions = computed(() => ({
  labels: statusLabels.map(s => t(`ticket.${s}`)),
  colors: statusColors.value,
  legend: { position: 'bottom', markers: { size: 5, strokeWidth: 0 } },
  tooltip: baseTooltip.value,
  chart: baseChart.value,
  // A thin gap in the panel colour separates the segments.
  stroke: { width: 2, colors: [palette.value.panel] },
  dataLabels: { enabled: false },
  fill: { type: 'solid' },
  plotOptions: {
    pie: {
      donut: {
        size: '72%',
        labels: {
          show: true,
          value: { fontSize: '22px', fontWeight: 600, color: palette.value.strong },
          total: {
            show: true,
            label: t('ticket.status'),
            fontSize: labelSize.value,
            color: palette.value.text,
            formatter: (w: any) => w.globals.seriesTotals.reduce((a: number, b: number) => a + b, 0),
          },
        },
      },
    },
  },
}))

const priorityLabels = ['critical', 'high', 'medium', 'low']
const prioritySeries = computed(() =>
  stats.value ? [{ name: 'Open', data: priorityLabels.map(p => stats.value.priority_counts[p] || 0) }] : []
)
const priorityOptions = computed(() => ({
  chart: baseChart.value,
  tooltip: baseTooltip.value,
  xaxis: { categories: priorityLabels.map(p => t(`ticket.${p}`)), axisBorder: { show: false }, axisTicks: { show: false } },
  colors: [palette.value.accent, palette.value.warn, palette.value.info, palette.value.neutral],
  plotOptions: { bar: { distributed: true, borderRadius: 4, borderRadiusApplication: 'end', columnWidth: '50%', dataLabels: { position: 'top' } } },
  fill: { type: 'solid' },
  grid: gridStyle.value,
  dataLabels: { enabled: true, offsetY: -20, style: { fontSize: labelSize.value, fontWeight: 600, colors: [palette.value.text] } },
  legend: { show: false },
}))

const deptSeries = computed(() =>
  stats.value?.department_counts?.length
    ? [{ name: 'Tickets', data: stats.value.department_counts.map((d: any) => d.count) }]
    : []
)
const deptOptions = computed(() => ({
  chart: baseChart.value,
  tooltip: baseTooltip.value,
  xaxis: {
    categories: stats.value?.department_counts?.map((d: any) =>
      locale.value === 'zh' ? d.department?.name_zh : d.department?.name) || [],
    axisBorder: { show: false },
    axisTicks: { show: false },
  },
  colors: [palette.value.accent],
  fill: { type: 'solid' },
  grid: gridStyle.value,
  dataLabels: { enabled: true, offsetY: -20, style: { fontSize: labelSize.value, fontWeight: 600, colors: [palette.value.text] } },
  plotOptions: { bar: { borderRadius: 4, borderRadiusApplication: 'end', columnWidth: '40%', dataLabels: { position: 'top' } } },
}))

onMounted(loadData)
</script>

<style scoped>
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
