<template>
  <div>
    <!-- Header -->
    <div class="flex items-center justify-between mb-4">
      <p class="text-sm text-gray-500">{{ t('myTasks.subtitle') }}</p>
    </div>

    <!-- Loading -->
    <div v-if="loading" class="p-8 text-center text-gray-400">
      <div class="w-8 h-8 border-4 border-brand-600 border-t-transparent rounded-full animate-spin mx-auto mb-2"></div>
      {{ t('common.loading') }}
    </div>

    <LoadError v-else-if="loadError" :reason="loadError" :title="t('feedback.tickets')" @retry="fetchTasks" />
    <template v-else>
      <!-- Empty -->
      <div v-if="!tickets.length" class="bg-white rounded-card shadow-soft border border-gray-100 p-12 text-center">
        <p class="text-gray-400">{{ t('myTasks.empty') }}</p>
      </div>

      <!-- Board -->
      <div v-else class="flex items-start gap-4 overflow-x-auto pb-2">
        <div v-for="col in columns" :key="col.key"
          class="flex-shrink-0 w-72 bg-gray-50 rounded-card border border-gray-100">
          <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
            <span class="text-sm font-semibold text-gray-700">{{ t(col.labelKey) }}</span>
            <span class="text-xs text-gray-400">{{ col.tickets.length }}</span>
          </div>
          <div class="p-2 space-y-2 min-h-[60px]"
            @dragover.prevent @drop="onDrop(col.key)">
            <div v-for="ticket in col.tickets" :key="ticket.id"
              :draggable="!saving.has(ticket.id)"
              @dragstart="onDragStart(ticket)"
              @dragend="draggingId = null"
              @click="router.push(`/tickets/${ticket.id}`)"
              :class="['bg-white rounded-input border border-gray-200 p-3 cursor-pointer select-none hover:border-brand-300 hover:shadow-soft transition', draggingId === ticket.id ? 'opacity-50' : '']">
              <div class="flex items-start justify-between gap-2 mb-1.5">
                <span class="text-xs font-mono text-brand-600">{{ ticket.ticket_number }}</span>
                <div class="flex items-center gap-1">
                  <span v-if="ticket.sla_resolution_breached"
                    class="px-1.5 py-0.5 text-xs bg-red-50 text-red-700 rounded font-medium">SLA</span>
                  <StatusBadge kind="priority" :value="ticket.priority" />
                </div>
              </div>
              <p class="text-sm font-medium text-gray-800 mb-2 leading-snug">{{ ticket.title }}</p>
              <select :value="ticket.status" :disabled="saving.has(ticket.id)" @click.stop @change="onStatusSelect(ticket, $event)"
                class="w-full px-2 py-1 border border-gray-200 rounded text-xs text-gray-600 focus:outline-none focus:ring-2 focus:ring-brand-500">
                <option v-for="s in statusOptions" :key="s" :value="s">{{ t(`ticket.${s}`) }}</option>
              </select>
            </div>
            <p v-if="!col.tickets.length" class="text-xs text-gray-300 text-center py-4">-</p>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { ticketApi } from '@/api'
import { useAuthStore } from '@/stores/auth'
import type { Ticket } from '@/stores/tickets'
import StatusBadge from '@/components/ui/StatusBadge.vue'
import { useLoad } from '@/composables/useLoad'
import LoadError from '@/components/ui/LoadError.vue'

const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()

const tickets = ref<Ticket[]>([])
const saving = ref(new Set<number>())
const draggingId = ref<number | null>(null)

const statusOptions = ['open', 'in_progress', 'pending', 'resolved', 'closed'] as const

const columns = computed(() => [
  { key: 'open', labelKey: 'ticket.open', tickets: tickets.value.filter(tk => tk.status === 'open') },
  { key: 'in_progress', labelKey: 'ticket.in_progress', tickets: tickets.value.filter(tk => tk.status === 'in_progress') },
  { key: 'pending', labelKey: 'ticket.pending', tickets: tickets.value.filter(tk => tk.status === 'pending') },
  {
    key: 'done',
    labelKey: 'myTasks.done',
    tickets: tickets.value.filter(tk => tk.status === 'resolved' || tk.status === 'closed'),
  },
])

function onStatusSelect(ticket: Ticket, e: Event) {
  return changeStatus(ticket, (e.target as HTMLSelectElement).value)
}

function onDragStart(ticket: Ticket) {
  draggingId.value = ticket.id
}

function onDrop(columnKey: string) {
  const ticket = tickets.value.find(tk => tk.id === draggingId.value)
  draggingId.value = null
  if (!ticket) return
  // The Done column groups resolved+closed; a drop there resolves the ticket.
  return changeStatus(ticket, columnKey === 'done' ? 'resolved' : columnKey)
}

async function changeStatus(ticket: Ticket, newStatus: string) {
  if (ticket.status === newStatus || saving.value.has(ticket.id)) return
  const old = ticket.status
  ticket.status = newStatus as Ticket['status'] // optimistic
  saving.value.add(ticket.id)
  try {
    const { data } = await ticketApi.updateStatus(ticket.id, newStatus)
    Object.assign(ticket, data) // sync server-updated fields (resolved_at, sla, etc.)
  } catch (err) {
    ticket.status = old // revert
    throw err
  } finally {
    saving.value.delete(ticket.id)
  }
}

const { loading, loadError, load: fetchTasks } = useLoad(
  () => ticketApi.list({ assigned_to: auth.user!.id, per_page: 100 }),
  ({ data }) => { tickets.value = data.data },
)

onMounted(fetchTasks)
</script>
