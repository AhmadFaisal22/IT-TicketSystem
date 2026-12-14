<template>
  <section class="pw-card overflow-hidden" :aria-busy="loading">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-4 py-4 sm:px-6">
      <div>
        <h2 class="text-base font-semibold text-gray-900">{{ label('title') }}</h2>
        <p v-if="retention" class="mt-0.5 text-xs text-gray-500">{{ label('retention', { days: retention }) }}</p>
      </div>
      <div class="flex items-center gap-2">
        <button type="button" class="control" :aria-label="label('refresh')" :title="label('refresh')" :disabled="loading" @click="load(page)">
          <ArrowPathIcon class="size-4" :class="{ 'animate-spin': loading }" />
        </button>
        <button type="button" class="control primary border-brand-600 bg-brand-600 text-white hover:bg-brand-700"
          :disabled="loading || exporting || !total || overLimit || dirty || !!error" @click="download">
          <ArrowDownTrayIcon class="size-4" /> {{ label(exporting ? 'exporting' : 'export') }}
        </button>
      </div>
    </div>

    <form class="grid grid-cols-2 gap-3 p-4 sm:grid-cols-6 sm:px-6 xl:grid-cols-12" :aria-label="label('filters')" @submit.prevent="apply">
      <label class="field col-span-2 xl:col-span-3">
        {{ label('user') }}
        <input v-model.trim="filters.user" class="pw-input" type="search" maxlength="100" :placeholder="label('search')" />
      </label>
      <label class="field col-span-2">
        {{ label('ip') }}
        <input v-model.trim="filters.ip" class="pw-input" maxlength="45" :placeholder="label('ipHint')" :aria-invalid="error === 'invalidIp'" />
      </label>
      <label class="field col-span-2 xl:col-span-3">
        {{ label('action') }}
        <select v-model="filters.action" class="pw-input">
          <option value="">{{ label('allActions') }}</option>
          <option v-for="(text, key) in actions" :key="key" :value="key">{{ text[language] }}</option>
        </select>
      </label>
      <label class="field sm:col-span-2">
        {{ label('from') }}
        <input v-model="filters.from" class="pw-input" type="date" :max="filters.through || undefined" />
      </label>
      <label class="field sm:col-span-2">
        {{ label('through') }}
        <input v-model="filters.through" class="pw-input" type="date" :min="filters.from || undefined" />
      </label>
      <div class="col-span-2 flex items-end justify-end gap-2 xl:col-span-12">
        <button type="button" class="control border-transparent" @click="reset">{{ label('clear') }}</button>
        <button type="submit" class="control"><FunnelIcon class="size-4" />{{ label('apply') }}</button>
      </div>
    </form>

    <div class="flex flex-wrap gap-x-4 border-b border-gray-200 px-4 sm:gap-x-6 sm:px-6">
      <button v-for="key in ['', ...Object.keys(results)]" :key="key" type="button"
        class="flex items-center gap-1.5 border-b-2 py-2.5 text-sm font-medium transition hover:text-brand-700"
        :class="result === key ? 'border-brand-600 text-brand-700' : 'border-transparent text-gray-600'"
        :aria-pressed="result === key" @click="selectResult(key)">
        {{ key ? results[key][language] : label('all') }}
        <span class="rounded-md bg-gray-100 px-1.5 py-0.5 text-xs tabular-nums">{{ number(key ? counts[key] || 0 : allCount) }}</span>
      </button>
    </div>
    <div aria-live="polite">
      <p v-if="error || exportError" class="px-6 py-4 text-sm pw-tone-danger" role="alert">{{ label(error || exportError, { count: number(exportLimit) }) }}</p>
      <p v-else-if="dirty || overLimit" class="px-6 py-3 text-sm text-gray-600">
        {{ dirty ? label('dirty') : label('limit', { count: number(exportLimit) }) }}
      </p>
      <p v-if="loading" class="py-10 text-center text-sm text-gray-500">{{ t('common.loading') }}</p>
      <div v-else-if="!rows.length && !error" class="px-5 py-16 text-center">
        <ClipboardDocumentListIcon class="mx-auto mb-3 size-8 text-gray-400" />
        <p class="text-sm font-semibold text-gray-800">{{ label('empty') }}</p>
        <p class="mt-1 text-sm text-gray-500">{{ label('emptyHint') }}</p>
      </div>
    </div>

    <table v-if="!loading && rows.length" class="block w-full text-left text-sm md:table">
      <thead class="hidden border-b border-gray-200 bg-gray-50 text-xs text-gray-500 md:table-header-group">
        <tr>
          <th v-for="key in ['time', 'account', 'action', 'ip', 'result']" :key="key" scope="col">{{ label(key) }}</th>
        </tr>
      </thead>
      <tbody class="block divide-y divide-gray-100 md:table-row-group">
        <tr v-for="entry in rows" :key="entry.id" class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-2 gap-y-1 p-4 hover:bg-gray-50 md:table-row">
          <td class="text-xs text-gray-500 tabular-nums md:whitespace-nowrap">
            <time :datetime="entry.created_at">{{ formatDate(entry.created_at) }} <span class="md:block">{{ formatTime(entry.created_at) }}</span></time>
          </td>
          <td class="col-start-1 break-words font-medium text-gray-900 [overflow-wrap:anywhere] md:max-w-[12rem]">
            {{ entry.actor_name || entry.target_name || label(entry.action === 'queue_failed' ? 'system' : 'unknown') }}
            <span v-if="entry.actor_id || entry.target_id" class="ml-1 text-xs font-normal text-gray-500">#{{ entry.actor_id || entry.target_id }}</span>
          </td>
          <td class="col-span-2 text-gray-700 [overflow-wrap:anywhere] md:max-w-[17rem]">
            {{ actions[entry.action]?.[language] || entry.action }}
            <div v-if="entry.actor_id && entry.target_id" class="mt-0.5 text-xs text-gray-500">
              {{ label('target') }} · {{ entry.target_name }} #{{ entry.target_id }}
            </div>
            <div v-if="entry.previous_role && entry.new_role" class="mt-0.5 text-xs text-gray-500">
              {{ t('admin.users.' + entry.previous_role) }} → {{ t('admin.users.' + entry.new_role) }}
            </div>
          </td>
          <td class="col-span-2 font-mono text-xs text-gray-600 [overflow-wrap:anywhere] md:max-w-[11rem]">
            {{ entry.ip_address || '—' }}
          </td>
          <td class="col-start-2 row-start-1">
            <span class="pw-chip" :class="tones[entry.result]">{{ results[entry.result]?.[language] || entry.result }}</span>
          </td>
        </tr>
      </tbody>
    </table>

    <div v-if="total && !loading" class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 px-4 py-3 sm:px-6">
      <p class="text-xs tabular-nums text-gray-500">{{ label('range', { from: number(first), to: number(first + rows.length - 1), total: number(total) }) }}</p>
      <div class="flex items-center gap-2">
        <button type="button" class="control" :disabled="page <= 1" @click="load(page - 1)">
          <ChevronLeftIcon class="size-4" />{{ label('previous') }}
        </button>
        <button type="button" class="control" :disabled="page >= lastPage" @click="load(page + 1)">
          {{ label('next') }}<ChevronRightIcon class="size-4" />
        </button>
      </div>
    </div>
  </section>
</template>

<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { ArrowDownTrayIcon, ArrowPathIcon, ChevronLeftIcon, ChevronRightIcon, ClipboardDocumentListIcon, FunnelIcon } from '@heroicons/vue/24/outline'
import { securityLogApi } from '@/api'

type Labels = Record<string, { en: string, zh: string }>
interface EventRow {
  id: number
  created_at: string
  actor_id: number | null
  actor_name: string | null
  target_id: number | null
  target_name: string | null
  action: string
  previous_role: string | null
  new_role: string | null
  ip_address: string | null
  result: 'success' | 'failed' | 'blocked'
}

const { t, locale } = useI18n()
const language = computed(() => locale.value === 'zh' ? 'zh' : 'en')
const label = (key: string, params: Record<string, string | number> = {}) => t('admin.securityLogs.' + key, params)
const number = (n: number) => n.toLocaleString(language.value)
const formatDate = (time: string) => new Date(time).toLocaleDateString(language.value, { year: 'numeric', month: 'short', day: 'numeric' })
const formatTime = (time: string) => new Date(time).toLocaleTimeString(language.value, { hour12: false })
const tones = { success: 'pw-tone-ok', blocked: 'pw-tone-warn', failed: 'pw-tone-danger' }
const empty = () => ({ user: '', ip: '', action: '', from: '', through: '' })
const filters = ref(empty())
const applied = ref(empty())
const dirty = computed(() => JSON.stringify(filters.value) !== JSON.stringify(applied.value))
const result = ref('')
const rows = ref<EventRow[]>([])
const actions = ref<Labels>({})
const results = ref<Labels>({})
const counts = ref<Record<string, number>>({})
const allCount = computed(() => Object.values(counts.value).reduce((n, value) => n + Number(value), 0))
const retention = ref(0)
const page = ref(1)
const lastPage = ref(1)
const total = ref(0)
const first = ref(1)
const exportLimit = ref(0)
const overLimit = computed(() => total.value > exportLimit.value)
const loading = ref(false)
const exporting = ref(false)
const error = ref('')
const exportError = ref('')
let pending: AbortController | undefined

// Include the whole final day in the viewer's timezone, including DST changes.
function boundary(day: string, next = false) {
  if (!day) return undefined
  const date = new Date(day + 'T00:00:00')
  if (next) date.setDate(date.getDate() + 1)
  return date.toISOString()
}

function params() {
  const { user, ip, action, from, through } = applied.value
  return { user: user || undefined, ip: ip || undefined, action: action || undefined,
    from: boundary(from), until: boundary(through, true), result: result.value || undefined }
}

async function load(requested = 1) {
  pending?.abort()
  const controller = new AbortController()
  pending = controller
  loading.value = true
  error.value = ''
  exportError.value = ''
  try {
    const { data } = await securityLogApi.list({ ...params(), page: requested }, controller.signal)
    if (controller.signal.aborted) return
    if (data.last_page < requested) return load(data.last_page)
    rows.value = data.data
    page.value = data.current_page
    lastPage.value = data.last_page
    first.value = data.from
    total.value = data.total
    counts.value = data.counts
    actions.value = data.actions
    results.value = data.results
    retention.value = data.retention_days
    exportLimit.value = data.export_limit
  } catch (e: any) {
    if (controller.signal.aborted) return
    error.value = e.response?.data?.errors?.ip ? 'invalidIp' : 'error'
    rows.value = []
    total.value = 0
    counts.value = {}
  } finally {
    if (!controller.signal.aborted) loading.value = false
  }
}

function apply() {
  if (filters.value.from && filters.value.through && filters.value.from > filters.value.through) {
    error.value = 'invalidDate'
    return
  }
  applied.value = { ...filters.value }
  load()
}

function reset() {
  filters.value = empty()
  result.value = ''
  apply()
}

function selectResult(key: string) {
  result.value = key
  apply()
}

async function download() {
  exporting.value = true
  exportError.value = ''
  try {
    const { data } = await securityLogApi.export({ ...params(), locale: language.value })
    const url = URL.createObjectURL(data)
    const link = document.createElement('a')
    link.href = url
    link.download = 'security-log-' + new Date().toISOString().slice(0, 10) + '.xlsx'
    link.click()
    URL.revokeObjectURL(url)
  } catch (e: any) {
    exportError.value = e.response?.status === 422 ? 'limit' : 'exportError'
  } finally {
    exporting.value = false
  }
}

onMounted(() => load())
onUnmounted(() => pending?.abort())
</script>

<style scoped>
.field {
  @apply flex min-w-0 flex-col gap-1.5 text-xs font-medium;
  color: var(--neutral);
}
.field .pw-input {
  @apply min-w-0 font-normal;
}
.control {
  @apply inline-flex items-center justify-center gap-1.5 rounded-btn border px-3 py-2 text-sm font-medium transition disabled:cursor-not-allowed disabled:opacity-50;
}
.control:not(.primary) {
  @apply border-gray-200 bg-white text-gray-700 hover:bg-gray-50;
}
.dark .control:not(.primary) {
  background-color: var(--panel);
  border-color: var(--stroke);
  color: var(--body);
}
.dark .control:not(.primary):hover { background-color: var(--hover); }
th, td {
  @apply align-middle md:px-4 md:py-3;
}
th {
  @apply font-medium;
}
th:first-child, td:first-child { @apply md:pl-6; }
th:last-child, td:last-child { @apply md:pr-6 md:text-right; }
</style>
