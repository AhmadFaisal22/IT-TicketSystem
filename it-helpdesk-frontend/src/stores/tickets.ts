import { defineStore } from 'pinia'
import { ref } from 'vue'
import { useLoad } from '@/composables/useLoad'
import { ticketApi, commentApi, type TicketAssignment } from '@/api'

export interface Attachment {
  id: number
  original_name: string
  mime_type: string
  size: number
  url: string
}

export interface Ticket {
  id: number
  ticket_number: string
  title: string
  description: string
  status: 'open' | 'in_progress' | 'pending' | 'resolved' | 'closed'
  priority: 'low' | 'medium' | 'high' | 'critical'
  category: string | null
  subcategory: string | null
  department_id: number
  asset_id: number | null
  created_by: number
  assigned_to: number | null
  sla_response_due_at: string | null
  sla_resolution_due_at: string | null
  first_response_at: string | null
  resolved_at: string | null
  sla_response_breached: boolean
  sla_resolution_breached: boolean
  created_at: string
  creator?: { id: number; name: string; avatar: string | null }
  assignee?: { id: number; name: string; avatar: string | null } | null
  department?: { id: number; name: string; name_zh: string }
  asset?: { id: number; asset_tag: string; name: string | null } | null
  comments?: Comment[]
  histories?: TicketHistory[]
  attachments?: Attachment[]
}

export interface Comment {
  id: number
  ticket_id: number
  user_id: number
  body: string
  is_internal: boolean
  created_at: string
  user: { id: number; name: string; avatar: string | null }
  attachments?: Attachment[]
}

export interface TicketHistory {
  id: number
  action: string
  field: string | null
  old_value: string | null
  new_value: string | null
  reason?: string | null
  created_at: string
  user: { id: number; name: string }
}

export const useTicketStore = defineStore('tickets', () => {
  const tickets = ref<Ticket[]>([])
  const currentTicket = ref<Ticket | null>(null)
  const pagination = ref({ current_page: 1, last_page: 1, total: 0 })
  const { loading, loadError, load: fetchTickets } = useLoad(ticketApi.list, ({ data }) => {
    tickets.value = data.data
    pagination.value = { current_page: data.current_page, last_page: data.last_page, total: data.total }
  })

  // A poll that started before a successful assignment must not undo it.
  let detailVersion = 0
  async function fetchTicket(id: number, background = false) {
    const version = ++detailVersion
    const { data } = await ticketApi.get(id, background)
    if (version === detailVersion) currentTicket.value = data
    return data as Ticket
  }

  async function createTicket(payload: object | FormData) {
    const { data } = await ticketApi.create(payload)
    return data
  }

  async function updateStatus(id: number, status: string) {
    const { data } = await ticketApi.updateStatus(id, status)
    if (currentTicket.value?.id === id) {
      currentTicket.value.status = data.status
      // Re-fetch so the History timeline (and SLA fields) reflect the change
      // immediately, instead of only after a manual page reload.
      await fetchTicket(id)
    }
  }

  async function assignTicket(id: number, assignment: TicketAssignment) {
    const { data } = await ticketApi.assign(id, assignment)
    if (currentTicket.value?.id === id) {
      detailVersion++
      currentTicket.value.assignee = data.assignee
      currentTicket.value.assigned_to = data.assigned_to
      currentTicket.value.first_response_at = data.first_response_at
      currentTicket.value.histories = data.histories ?? currentTicket.value.histories
    }
  }

  async function addComment(ticketId: number, body: string, isInternal = false, files: File[] = []) {
    let payload: object | FormData = { body, is_internal: isInternal }
    if (files.length) {
      const fd = new FormData()
      if (body) fd.append('body', body)
      // Laravel's boolean rule accepts '1'/'0' but not 'true'/'false' strings
      fd.append('is_internal', isInternal ? '1' : '0')
      files.forEach(f => fd.append('attachments[]', f))
      payload = fd
    }
    const { data } = await commentApi.create(ticketId, payload)
    if (currentTicket.value?.id === ticketId) {
      currentTicket.value.comments?.push(data)
    }
    return data
  }

  return {
    tickets, currentTicket, pagination, loading, loadError,
    fetchTickets, fetchTicket, createTicket, updateStatus, assignTicket, addComment
  }
})
