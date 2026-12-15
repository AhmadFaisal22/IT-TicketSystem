<template>
  <div>
    <!-- Toolbar -->
    <div class="bg-white rounded-card shadow-soft border border-gray-100 p-4 mb-4">
      <div class="grid grid-cols-2 lg:flex lg:flex-wrap gap-3 lg:items-center
                  dark:max-sm:[&>select]:px-2 dark:max-[360px]:[&>select]:col-span-2">
        <input v-model="filters.search" @input="debouncedFilter" :placeholder="t('asset.search')"
          class="col-span-2 lg:flex-1 lg:min-w-48 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" />

        <select v-model="filters.status" @change="onFilterChange"
          class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
          <option value="">{{ t('common.all') }} {{ t('asset.status') }}</option>
          <option v-for="s in statuses" :key="s" :value="s">{{ t(`asset.status_labels.${s}`) }}</option>
        </select>

        <select v-model="filters.category" :disabled="filtersLoading || !!filtersError" @change="onFilterChange"
          class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
          <option value="">{{ t('common.all') }} {{ t('asset.category') }}</option>
          <option v-for="c in categories" :key="c.id" :value="c.name">
            {{ locale === 'zh' && c.name_zh ? c.name_zh : c.name }}
          </option>
        </select>

        <select v-model="filters.department_id" :disabled="filtersLoading || !!filtersError" @change="onFilterChange"
          class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
          <option value="">{{ t('common.all') }} {{ t('asset.department') }}</option>
          <option v-for="d in departments" :key="d.id" :value="d.id">
            {{ locale === 'zh' && d.name_zh ? d.name_zh : d.name }}
          </option>
        </select>

        <select v-model="filters.location" :disabled="filtersLoading || !!filtersError" @change="onFilterChange"
          class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
          <option value="">{{ t('common.all') }} {{ t('asset.location') }}</option>
          <option v-for="l in locations" :key="l.id" :value="l.name">
            {{ locale === 'zh' && l.name_zh ? l.name_zh : l.name }}
          </option>
        </select>

        <button v-if="hasActiveFilters" @click="resetFilters"
          class="px-3 py-2 border border-gray-300 rounded-lg text-sm text-gray-500 hover:bg-gray-50 hover:text-gray-700">
          ✕ {{ t('common.resetFilters') }}
        </button>

        <button @click="triggerImport" :disabled="importing"
          class="px-3 py-2 border border-gray-300 rounded-lg text-sm text-gray-700 hover:bg-gray-50">
          {{ t('asset.importBtn') }}
        </button>
        <input ref="importInput" type="file" accept=".xlsx,.xls,.csv" class="hidden" @change="onImport" />

        <button @click="onExport" :disabled="exporting"
          class="px-3 py-2 border border-gray-300 rounded-lg text-sm text-gray-700 hover:bg-gray-50">
          {{ t('asset.exportBtn') }}
        </button>

        <router-link to="/assets/create"
          class="col-span-2 lg:col-auto text-center px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium">
          + {{ t('asset.actions.create') }}
        </router-link>
      </div>
      <LoadError v-if="filtersError && !store.loading && !store.loadError" compact
        :reason="filtersError" :title="t('feedback.filters')" @retry="loadFilters" />
    </div>

    <!-- List -->
    <div class="pw-list bg-white rounded-card shadow-soft border border-gray-100 overflow-hidden">
      <div v-if="store.loading" class="p-8 text-center text-gray-400">
        <div class="w-8 h-8 border-4 border-red-600 border-t-transparent rounded-full animate-spin mx-auto mb-2"></div>
        {{ t('common.loading') }}
      </div>

      <LoadError v-else-if="store.loadError" :reason="store.loadError"
        :title="t('feedback.assets')" @retry="fetchData" />

      <div v-else-if="!store.assets.length" class="p-12 text-center">
        <p class="text-gray-400 mb-3">{{ t('asset.noAssets') }}</p>
        <router-link to="/assets/create" class="text-red-600 hover:text-red-800 text-sm font-medium">
          {{ t('asset.addFirst') }}
        </router-link>
      </div>

      <template v-else>
        <!-- Mobile cards -->
        <div class="pw-list-cards md:hidden divide-y divide-gray-100">
          <div v-for="a in store.assets" :key="a.id"
            @click="$router.push(`/assets/${a.id}`)"
            class="p-4 hover:bg-gray-50 active:bg-gray-100 cursor-pointer transition">
            <div class="flex items-start justify-between gap-2 mb-1.5">
              <span class="text-xs font-mono text-red-600 shrink-0">{{ a.asset_tag }}</span>
              <span class="px-2 py-0.5 rounded-full text-xs font-medium shrink-0" :class="statusClass(a.status)">
                {{ t(`asset.status_labels.${a.status}`) }}
              </span>
            </div>
            <p class="text-sm font-medium text-gray-800 mb-2 leading-snug">
              {{ [a.last_name, a.first_name].filter(Boolean).join(' ') || t('asset.unassigned') }}
            </p>
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs mb-2">
              <span class="text-gray-500">{{ (locale === 'zh' ? a.department?.name_zh : a.department?.name) || '—' }}</span>
              <span class="text-gray-300">•</span>
              <span class="text-gray-500">{{ categoryLabel(a.category) }}</span>
              <template v-if="a.model">
                <span class="text-gray-300">•</span>
                <span class="text-gray-400">{{ a.model }}</span>
              </template>
            </div>
            <div v-if="auth.isAdmin" class="flex gap-2" @click.stop>
              <button @click.stop="handleDelete(a)"
                class="flex items-center gap-1 px-2.5 py-1 text-xs text-gray-600 bg-gray-100 hover:bg-red-50 hover:text-red-600 rounded-lg transition">
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                </svg>
                {{ t('common.delete') }}
              </button>
            </div>
          </div>
        </div>

        <!-- Desktop table -->
        <table class="w-full hidden md:table">
        <thead class="bg-gray-50 border-b">
          <tr>
            <th @click="toggleSort('asset_tag')" class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase cursor-pointer select-none hover:text-gray-700">
              {{ t('asset.assetTag') }}<span v-if="sortBy === 'asset_tag'"> {{ sortDir === 'asc' ? '▲' : '▼' }}</span>
            </th>
            <th @click="toggleSort('last_name')" class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase cursor-pointer select-none hover:text-gray-700">
              {{ t('asset.lastName') }}<span v-if="sortBy === 'last_name'"> {{ sortDir === 'asc' ? '▲' : '▼' }}</span>
            </th>
            <th @click="toggleSort('first_name')" class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase cursor-pointer select-none hover:text-gray-700">
              {{ t('asset.firstName') }}<span v-if="sortBy === 'first_name'"> {{ sortDir === 'asc' ? '▲' : '▼' }}</span>
            </th>
            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">{{ t('asset.department') }}</th>
            <th @click="toggleSort('category')" class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase cursor-pointer select-none hover:text-gray-700">
              {{ t('asset.category') }}<span v-if="sortBy === 'category'"> {{ sortDir === 'asc' ? '▲' : '▼' }}</span>
            </th>
            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">{{ t('asset.manufacturer') }}</th>
            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">{{ t('asset.model') }}</th>
            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">{{ t('asset.serialNumber') }}</th>
            <th @click="toggleSort('status')" class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase cursor-pointer select-none hover:text-gray-700">
              {{ t('asset.status') }}<span v-if="sortBy === 'status'"> {{ sortDir === 'asc' ? '▲' : '▼' }}</span>
            </th>
            <th v-if="auth.isAdmin" class="px-4 py-3 w-12"></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <tr v-for="a in store.assets" :key="a.id"
            @click="$router.push(`/assets/${a.id}`)"
            class="hover:bg-gray-50 cursor-pointer transition">
            <td class="px-4 py-3 text-sm font-mono text-red-600">{{ a.asset_tag }}</td>
            <td class="px-4 py-3 text-sm text-gray-600">{{ a.last_name || '—' }}</td>
            <td class="px-4 py-3 text-sm text-gray-600">{{ a.first_name || '—' }}</td>
            <td class="px-4 py-3 text-sm font-medium text-gray-800">{{ (locale === 'zh' ? a.department?.name_zh : a.department?.name) || '—' }}</td>
            <td class="px-4 py-3 text-sm text-gray-600">{{ categoryLabel(a.category) }}</td>
            <td class="px-4 py-3 text-sm text-gray-600 hidden md:table-cell">{{ a.manufacturer || '—' }}</td>
            <td class="px-4 py-3 text-sm text-gray-600 hidden md:table-cell">{{ a.model || '—' }}</td>
            <td class="px-4 py-3 text-sm text-gray-500 hidden md:table-cell">{{ a.serial_number || '—' }}</td>
            <td class="px-4 py-3">
              <span class="px-2 py-1 rounded-full text-xs font-medium" :class="statusClass(a.status)">
                {{ t(`asset.status_labels.${a.status}`) }}
              </span>
            </td>
            <td v-if="auth.isAdmin" class="px-3 py-3" @click.stop>
              <button @click="handleDelete(a)"
                class="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition"
                :title="t('common.delete')">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                </svg>
              </button>
            </td>
          </tr>
        </tbody>
        </table>
      </template>

      <div v-if="!store.loading && !store.loadError && store.pagination.last_page > 1"
        class="px-4 py-3 border-t flex items-center justify-between text-sm text-gray-600">
        <span>{{ store.pagination.total }} total</span>
        <div class="flex gap-1 flex-wrap">
          <button v-for="page in store.pagination.last_page" :key="page" @click="goToPage(page)"
            class="w-8 h-8 rounded-lg text-sm transition"
            :class="page === store.pagination.current_page ? 'bg-red-600 text-white' : 'hover:bg-gray-100'">
            {{ page }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useDebounceFn } from '@vueuse/core'
import { useAssetStore, ASSET_STATUSES, type Asset } from '@/stores/assets'
import { useAuthStore } from '@/stores/auth'
import { useFeedbackStore } from '@/stores/feedback'
import { useLoad } from '@/composables/useLoad'
import LoadError from '@/components/ui/LoadError.vue'
import { assetApi, assetCategoryApi, assetLocationApi, departmentApi } from '@/api'

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const store = useAssetStore()
const auth = useAuthStore()
const feedback = useFeedbackStore()
const importing = ref(false)
const exporting = ref(false)

const categories = ref<any[]>([])
const departments = ref<any[]>([])
const locations = ref<any[]>([])
const { load: loadFilters, loadError: filtersError, loading: filtersLoading } = useLoad(
  () => Promise.all([assetCategoryApi.list(), departmentApi.list(), assetLocationApi.list()]),
  ([cats, depts, locs]) => {
    categories.value = cats.data
    departments.value = depts.data
    locations.value = locs.data
  },
)
const statuses = ASSET_STATUSES

function categoryLabel(name: string) {
  if (locale.value === 'zh') {
    const match = categories.value.find(c => c.name === name)
    if (match?.name_zh) return match.name_zh
  }
  return name
}
const importInput = ref<HTMLInputElement | null>(null)

// Filters, sort, and page live in the URL query so they survive
// back-navigation, refresh, and link sharing.
const q = route.query
const currentPage = ref(Number(q.page) || 1)
const filters = reactive({
  search: (q.search as string) || '',
  status: (q.status as string) || '',
  category: (q.category as string) || '',
  department_id: ((q.department_id as string) || '') as string | number,
  location: (q.location as string) || '',
})
const sortBy = ref((q.sort as string) || 'asset_tag')
const sortDir = ref<'asc' | 'desc'>(q.dir === 'desc' ? 'desc' : 'asc')

const hasActiveFilters = computed(() =>
  Boolean(filters.search || filters.status || filters.category || filters.department_id || filters.location)
)

function syncQuery() {
  const query: Record<string, string> = {}
  if (filters.search) query.search = filters.search
  if (filters.status) query.status = filters.status
  if (filters.category) query.category = filters.category
  if (filters.department_id) query.department_id = String(filters.department_id)
  if (filters.location) query.location = filters.location
  if (sortBy.value !== 'asset_tag' || sortDir.value !== 'asc') {
    query.sort = sortBy.value
    query.dir = sortDir.value
  }
  if (currentPage.value > 1) query.page = String(currentPage.value)
  router.replace({ query })
}

function fetchData() {
  syncQuery()
  if (filtersError.value) loadFilters()
  store.fetchAssets({ ...filters, page: currentPage.value, sort: sortBy.value, dir: sortDir.value })
}

function onFilterChange() {
  currentPage.value = 1
  fetchData()
}

const debouncedFilter = useDebounceFn(onFilterChange, 350)

function resetFilters() {
  filters.search = ''
  filters.status = ''
  filters.category = ''
  filters.department_id = ''
  filters.location = ''
  onFilterChange()
}

function toggleSort(column: string) {
  if (sortBy.value === column) {
    sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc'
  } else {
    sortBy.value = column
    sortDir.value = 'asc'
  }
  fetchData()
}

function goToPage(page: number) {
  currentPage.value = page
  fetchData()
}

function triggerImport() {
  importInput.value?.click()
}

async function onImport(e: Event) {
  const file = (e.target as HTMLInputElement).files?.[0]
  if (!file) return
  const fd = new FormData()
  fd.append('file', file)
  importing.value = true
  try {
    const { data } = await assetApi.import(fd)
    feedback.show({ title: 'importResult', created: data.created, rejected: data.rejected.length })
    fetchData()
  } finally {
    importing.value = false
    if (importInput.value) importInput.value.value = ''
  }
}

async function onExport() {
  exporting.value = true
  try {
    const { data } = await assetApi.export({ ...filters })
    const url = URL.createObjectURL(data)
    const link = document.createElement('a')
    link.href = url
    link.download = 'assets.xlsx'
    link.click()
    URL.revokeObjectURL(url)
  } finally {
    exporting.value = false
  }
}

async function handleDelete(a: Asset) {
  if (!confirm(t('asset.deleteConfirm', { tag: a.asset_tag }))) return
  await assetApi.remove(a.id)
  fetchData()
}

function statusClass(s: string) {
  const map: Record<string, string> = {
    in_stock: 'bg-blue-50 text-blue-700',
    assigned: 'bg-green-50 text-green-700',
    in_repair: 'bg-yellow-50 text-yellow-700',
    retired: 'bg-gray-100 text-gray-600',
    lost: 'bg-red-50 text-red-700',
  }
  return map[s] || 'bg-gray-100 text-gray-600'
}

onMounted(() => {
  fetchData()
  loadFilters()
})
</script>
