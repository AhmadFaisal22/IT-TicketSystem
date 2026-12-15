<template>
  <div>
    <!-- Filters -->
    <BaseCard class="mb-4">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:flex lg:flex-wrap gap-3">
        <input v-model="filters.search" @input="debouncedFilter" :placeholder="t('ticket.search')"
          class="pw-input col-span-1 sm:col-span-2 lg:flex-1 lg:min-w-48" />

        <select v-model="filters.status" @change="onFilterChange" class="pw-input lg:w-auto">
          <option value="">{{ t('common.all') }} {{ t('ticket.status') }}</option>
          <option v-for="s in statuses" :key="s" :value="s">{{ t(`ticket.${s}`) }}</option>
        </select>

        <select v-model="filters.priority" @change="onFilterChange" class="pw-input lg:w-auto">
          <option value="">{{ t('common.all') }} {{ t('ticket.priority') }}</option>
          <option v-for="p in priorities" :key="p" :value="p">{{ t(`ticket.${p}`) }}</option>
        </select>

        <select v-model="filters.category" @change="onFilterChange" class="pw-input lg:w-auto">
          <option value="">{{ t('common.all') }} {{ t('ticket.category') }}</option>
          <option v-for="c in CATEGORIES" :key="c.id" :value="c.id">
            {{ locale === 'zh' ? c.short_zh : c.short_en }}
          </option>
        </select>

        <select v-if="auth.isItStaff" v-model="filters.department_id" :disabled="filtersLoading || !!filtersError"
          @change="onFilterChange" class="pw-input lg:w-auto">
          <option value="">{{ t('common.all') }} {{ t('ticket.department') }}</option>
          <option v-for="d in departments" :key="d.id" :value="d.id">
            {{ locale === 'zh' ? d.name_zh : d.name }}
          </option>
        </select>

        <div class="flex items-center gap-2 lg:w-auto dark:min-w-0">
          <input v-model="filters.date_from" @change="onFilterChange" type="date"
            :max="filters.date_to || undefined" :title="t('ticket.dateFrom')" class="pw-input flex-1 lg:w-auto dark:min-w-0 dark:max-sm:px-1" />
          <span class="text-gray-400 text-sm shrink-0">–</span>
          <input v-model="filters.date_to" @change="onFilterChange" type="date"
            :min="filters.date_from || undefined" :title="t('ticket.dateTo')" class="pw-input flex-1 lg:w-auto dark:min-w-0 dark:max-sm:px-1" />
        </div>

        <button v-if="hasActiveFilters" @click="resetFilters"
          class="px-3 py-2 border border-gray-300 rounded-lg text-sm text-gray-500 hover:bg-gray-50 hover:text-gray-700 lg:w-auto">
          ✕ {{ t('common.resetFilters') }}
        </button>

        <button @click="onExport" :disabled="exporting"
          class="px-3 py-2 border border-gray-300 rounded-lg text-sm text-gray-700 hover:bg-gray-50 lg:w-auto disabled:opacity-50">
          {{ exporting ? t('common.loading') : t('ticket.exportBtn') }}
        </button>
      </div>
      <LoadError v-if="filtersError && !ticketStore.loading && !ticketStore.loadError" compact
        :reason="filtersError" :title="t('feedback.filters')" @retry="loadFilters" />
    </BaseCard>

    <!-- Tickets list -->
    <BaseCard :padded="false" class="pw-list overflow-hidden">

      <!-- Loading -->
      <div v-if="ticketStore.loading" class="p-8 text-center text-gray-400">
        <div class="w-8 h-8 border-4 border-brand-600 border-t-transparent rounded-full animate-spin mx-auto mb-2"></div>
        {{ t('common.loading') }}
      </div>

      <LoadError v-else-if="ticketStore.loadError" :reason="ticketStore.loadError"
        :title="t('feedback.tickets')" @retry="fetchData" />

      <div v-else-if="!ticketStore.tickets.length" class="p-12 text-center">
        <svg class="w-12 h-12 text-gray-300 mx-auto mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
        </svg>
        <p class="text-gray-400 mb-3">{{ t('ticket.noTickets') }}</p>
        <router-link to="/tickets/create"
          class="text-brand-600 hover:text-brand-700 text-sm font-medium">{{ t('ticket.createFirst') }}</router-link>
      </div>

      <template v-else>
        <!-- Mobile cards -->
        <div class="pw-list-cards md:hidden divide-y divide-gray-100">
          <div v-for="ticket in ticketStore.tickets" :key="ticket.id"
            @click="$router.push(`/tickets/${ticket.id}`)"
            class="p-4 hover:bg-gray-50 active:bg-gray-100 cursor-pointer transition">
            <div class="flex items-start justify-between gap-2 mb-1.5">
              <span class="text-xs font-mono text-brand-600 shrink-0">{{ ticket.ticket_number }}</span>
              <div class="flex items-center gap-1 shrink-0">
                <span v-if="ticket.sla_resolution_breached"
                  class="px-1.5 py-0.5 text-xs bg-red-50 text-red-700 rounded font-medium">SLA</span>
                <StatusBadge kind="priority" :value="ticket.priority" />
              </div>
            </div>
            <p class="text-sm font-medium text-gray-800 mb-2 leading-snug">{{ ticket.title }}</p>
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs mb-2">
              <StatusBadge kind="status" :value="ticket.status" />
              <template v-if="ticket.category">
                <span class="text-gray-300">•</span>
                <span class="text-gray-500">{{ categoryLabel(ticket.category) }}</span>
              </template>
              <span class="text-gray-300">•</span>
              <span class="text-gray-500">{{ locale === 'zh' ? ticket.department?.name_zh : ticket.department?.name }}</span>
              <span class="text-gray-300">•</span>
              <span class="text-gray-400">{{ formatDate(ticket.created_at) }}</span>
            </div>
            <!-- Mobile action buttons -->
            <div class="flex gap-2" @click.stop>
              <router-link v-if="canEdit(ticket)" :to="`/tickets/${ticket.id}/edit`"
                class="flex items-center gap-1 px-2.5 py-1 text-xs text-gray-600 bg-gray-100 hover:bg-blue-50 hover:text-blue-600 rounded-lg transition">
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                </svg>
                {{ t('common.edit') }}
              </router-link>
              <button v-if="auth.isAdmin" @click.stop="handleDelete(ticket)"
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
          <thead class="bg-gray-50 border-b border-gray-200">
            <tr>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">{{ t('ticket.ticketNumber') }}</th>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">{{ t('ticket.title') }}</th>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">{{ t('ticket.status') }}</th>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">{{ t('ticket.priority') }}</th>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">{{ t('ticket.category') }}</th>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">{{ t('ticket.department') }}</th>
              <th v-if="auth.isItStaff" class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">{{ t('ticket.assignee') }}</th>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">{{ t('ticket.createdAt') }}</th>
              <th class="px-4 py-3 w-20"></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="ticket in ticketStore.tickets" :key="ticket.id"
              @click="$router.push(`/tickets/${ticket.id}`)"
              class="hover:bg-gray-50 cursor-pointer transition">
              <td class="px-4 py-3 text-sm font-mono text-brand-600">{{ ticket.ticket_number }}</td>
              <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                  <span class="text-sm font-medium text-gray-800">{{ ticket.title }}</span>
                  <span v-if="ticket.sla_resolution_breached" class="px-1.5 py-0.5 text-xs bg-red-50 text-red-700 rounded">SLA</span>
                </div>
              </td>
              <td class="px-4 py-3">
                <StatusBadge kind="status" :value="ticket.status" />
              </td>
              <td class="px-4 py-3">
                <StatusBadge kind="priority" :value="ticket.priority" />
              </td>
              <td class="px-4 py-3 text-sm text-gray-600">{{ categoryLabel(ticket.category) }}</td>
              <td class="px-4 py-3 text-sm text-gray-600">
                {{ locale === 'zh' ? ticket.department?.name_zh : ticket.department?.name }}
              </td>
              <td v-if="auth.isItStaff" class="px-4 py-3 text-sm text-gray-600">
                {{ ticket.assignee?.name || t('ticket.unassigned') }}
              </td>
              <td class="px-4 py-3 text-sm text-gray-400">{{ formatDate(ticket.created_at) }}</td>

              <!-- Actions -->
              <td class="px-3 py-3" @click.stop>
                <div class="flex items-center gap-1 justify-end">
                  <router-link v-if="canEdit(ticket)" :to="`/tickets/${ticket.id}/edit`"
                    class="p-1.5 text-gray-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition"
                    :title="t('ticket.actions.edit')">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                  </router-link>
                  <button v-if="auth.isAdmin" @click="handleDelete(ticket)"
                    class="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition"
                    :title="t('ticket.actions.delete')">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </template>

      <!-- Pagination -->
      <div v-if="!ticketStore.loading && !ticketStore.loadError && ticketStore.pagination.last_page > 1"
        class="px-4 py-3 border-t border-gray-200 flex items-center justify-between text-sm text-gray-600">
        <span>{{ ticketStore.pagination.total }} total</span>
        <div class="flex gap-1 sm:gap-2 flex-wrap">
          <button v-for="page in ticketStore.pagination.last_page" :key="page"
            @click="goToPage(page)"
            class="w-8 h-8 rounded-btn text-sm font-medium transition"
            :class="page === ticketStore.pagination.current_page ? 'bg-brand-600 text-white shadow-soft' : 'hover:bg-gray-100'">
            {{ page }}
          </button>
        </div>
      </div>
    </BaseCard>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted, reactive, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useTicketStore } from '@/stores/tickets'
import { useAuthStore } from '@/stores/auth'
import { useLoad } from '@/composables/useLoad'
import LoadError from '@/components/ui/LoadError.vue'
import { departmentApi, ticketApi } from '@/api'
import { useDebounceFn } from '@vueuse/core'
import type { Ticket } from '@/stores/tickets'
import { CATEGORIES } from '@/constants/categories'
import BaseCard from '@/components/ui/BaseCard.vue'
import StatusBadge from '@/components/ui/StatusBadge.vue'

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const ticketStore = useTicketStore()
const auth = useAuthStore()

const departments = ref<any[]>([])
const { load: loadFilters, loadError: filtersError, loading: filtersLoading } =
  useLoad(departmentApi.list, ({ data }) => { departments.value = data })

const statuses = ['open', 'in_progress', 'pending', 'resolved', 'closed']
const priorities = ['critical', 'high', 'medium', 'low']

// Filters and page live in the URL query so they survive back-navigation,
// refresh, and link sharing.
const q = route.query
const currentPage = ref(Number(q.page) || 1)
const filters = reactive({
  search: (q.search as string) || '',
  status: (q.status as string) || '',
  priority: (q.priority as string) || '',
  category: (q.category as string) || '',
  department_id: (q.department_id as string) || '',
  date_from: (q.date_from as string) || '',
  date_to: (q.date_to as string) || ''
})

const hasActiveFilters = computed(() =>
  Boolean(filters.search || filters.status || filters.priority || filters.category
    || filters.department_id || filters.date_from || filters.date_to)
)

function syncQuery() {
  const query: Record<string, string> = {}
  if (filters.search) query.search = filters.search
  if (filters.status) query.status = filters.status
  if (filters.priority) query.priority = filters.priority
  if (filters.category) query.category = filters.category
  if (filters.department_id) query.department_id = filters.department_id
  if (filters.date_from) query.date_from = filters.date_from
  if (filters.date_to) query.date_to = filters.date_to
  if (currentPage.value > 1) query.page = String(currentPage.value)
  router.replace({ query })
}

function fetchData() {
  syncQuery()
  if (filtersError.value) loadFilters()
  ticketStore.fetchTickets({ ...filters, page: currentPage.value })
}

function onFilterChange() {
  currentPage.value = 1
  fetchData()
}

const debouncedFilter = useDebounceFn(onFilterChange, 350)

function resetFilters() {
  filters.search = ''
  filters.status = ''
  filters.priority = ''
  filters.category = ''
  filters.department_id = ''
  filters.date_from = ''
  filters.date_to = ''
  onFilterChange()
}

const exporting = ref(false)

async function onExport() {
  exporting.value = true
  try {
    const params: Record<string, string> = {}
    Object.entries(filters).forEach(([k, v]) => { if (v) params[k] = v })
    const { data } = await ticketApi.export(params)
    const url = URL.createObjectURL(data)
    const link = document.createElement('a')
    link.href = url
    link.download = 'tickets.xlsx'
    link.click()
    URL.revokeObjectURL(url)
  } finally {
    exporting.value = false
  }
}

function goToPage(page: number) {
  currentPage.value = page
  fetchData()
}

function canEdit(ticket: Ticket): boolean {
  if (auth.isItStaff) return true
  return ticket.created_by === auth.user?.id && ticket.status === 'open'
}

async function handleDelete(ticket: Ticket) {
  if (!confirm(t('common.deleteConfirm', { name: ticket.ticket_number }))) return
  await ticketApi.delete(ticket.id)
  fetchData()
}

function formatDate(dt: string) {
  return new Date(dt).toLocaleDateString()
}

function categoryLabel(id: string | null): string {
  if (!id) return '—'
  const cat = CATEGORIES.find(c => c.id === id)
  if (!cat) return id
  return locale.value === 'zh' ? cat.short_zh : cat.short_en
}

onMounted(() => {
  fetchData()
  if (auth.isItStaff) loadFilters()
})
</script>
