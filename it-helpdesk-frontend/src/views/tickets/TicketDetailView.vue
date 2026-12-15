<template>
  <div v-if="!ticket && loading" class="flex items-center justify-center py-20 text-gray-400">
    <div class="w-8 h-8 border-4 border-brand-600 border-t-transparent rounded-full animate-spin mr-3"></div>
    {{ t('common.loading') }}
  </div>

  <div v-else-if="notFound || loadError === 'missing'" class="flex flex-col items-center justify-center py-20 text-center">
    <svg class="w-12 h-12 text-gray-300 mb-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
        d="M9.75 9.75l4.5 4.5m0-4.5l-4.5 4.5M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
    </svg>
    <p class="text-gray-500 mb-4">{{ t('common.ticketNotFound') }}</p>
    <router-link to="/tickets"
      class="px-4 py-2 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700 transition">
      {{ t('common.backToTickets') }}
    </router-link>
  </div>

  <LoadError v-else-if="loadError" :reason="loadError" :title="t('feedback.ticket')" @retry="loadTicket">
    <button type="button" class="text-gray-600 hover:text-gray-900" @click="goBack">{{ t('common.backToTickets') }}</button>
  </LoadError>

  <div v-else-if="ticket" class="max-w-5xl mx-auto grid grid-cols-1 lg:grid-cols-3 gap-4">
    <!-- Back -->
    <div class="lg:col-span-3 -mb-1">
      <button @click="goBack" class="inline-flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700">
        ← {{ t('common.backToTickets') }}
      </button>
    </div>

    <!-- Main content (left 2/3) -->
    <div class="lg:col-span-2 space-y-4">

      <!-- Ticket info -->
      <div class="bg-white rounded-card shadow-soft border border-gray-100 p-4 sm:p-6">
        <div class="flex items-start justify-between mb-4 gap-3">
          <div class="min-w-0">
            <p class="text-sm text-gray-400 font-mono mb-1">{{ ticket.ticket_number }}</p>
            <h2 class="text-lg sm:text-xl font-semibold text-gray-900">{{ ticket.title }}</h2>
          </div>
          <div class="flex items-center gap-2 flex-shrink-0 flex-wrap justify-end">
            <StatusBadge kind="status" :value="ticket.status" />
            <span v-if="ticket.sla_resolution_breached" class="px-2 py-1 text-xs bg-red-50 text-red-700 rounded-full">
              {{ t('common.breached') }}
            </span>
          </div>
        </div>
        <p class="text-gray-700 whitespace-pre-wrap text-sm sm:text-base">{{ ticket.description }}</p>
      </div>

      <!-- Attachments -->
      <div v-if="ticket.attachments && ticket.attachments.length"
        class="bg-white rounded-card shadow-soft border border-gray-100 p-4 sm:p-6">
        <h3 class="font-semibold text-gray-700 mb-4">{{ t('ticket.attachments') }}</h3>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
          <div v-for="att in ticket.attachments" :key="att.id"
            class="group rounded-lg border border-gray-200 overflow-hidden hover:border-red-300 transition">
            <button type="button" @click="openPreview(att)"
              class="block w-full text-left cursor-pointer">
              <img v-if="att.mime_type.startsWith('image/') && previewUrls[att.id]" :src="previewUrls[att.id]" :alt="att.original_name"
                class="w-full h-28 sm:h-32 object-cover" />
              <div v-else class="w-full h-28 sm:h-32 flex flex-col items-center justify-center bg-gray-50 p-3 gap-2">
                <svg class="w-8 h-8 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <span class="text-xs text-gray-500 text-center truncate w-full px-1">{{ att.original_name }}</span>
              </div>
            </button>
            <div class="px-2 py-1.5 bg-white border-t border-gray-100 flex items-center justify-between gap-1">
              <p class="text-xs text-gray-500 truncate">{{ att.original_name }}</p>
              <button type="button" @click="downloadAttachment(att)" :aria-label="t('asset.actions.download')"
                class="text-gray-400 hover:text-red-600 shrink-0">
                <ArrowDownTrayIcon class="h-4 w-4" />
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Comments -->
      <div class="bg-white rounded-card shadow-soft border border-gray-100 p-4 sm:p-6">
        <h3 class="font-semibold text-gray-700 mb-4">{{ t('comment.title') }}</h3>

        <LoadError v-if="commentsError" :reason="commentsError" :title="t('feedback.comments')" @retry="loadComments" />
        <div v-else-if="commentsLoading" class="text-sm text-gray-500 text-center py-6">{{ t('common.loading') }}</div>
        <div v-else-if="!comments.length" class="text-sm text-gray-400 text-center py-6">
          {{ t('comment.noComments') }}
        </div>

        <div class="space-y-4 mb-6">
          <div v-for="comment in comments" :key="comment.id"
            class="flex gap-3"
            :class="comment.is_internal ? 'opacity-75 dark:opacity-100' : ''">
            <div class="w-8 h-8 rounded-full bg-red-100 flex items-center justify-center text-sm font-bold text-red-700 flex-shrink-0">
              {{ comment.user.name[0]?.toUpperCase() }}
            </div>
            <div class="flex-1 min-w-0">
              <div class="flex items-center gap-2 mb-1 flex-wrap">
                <span class="text-sm font-medium text-gray-800">{{ comment.user.name }}</span>
                <span v-if="comment.is_internal" class="text-xs bg-yellow-100 text-yellow-700 px-1.5 py-0.5 rounded">
                  {{ t('comment.private') }}
                </span>
                <span class="text-xs text-gray-400">{{ formatDateTime(comment.created_at) }}</span>
              </div>
              <div v-if="comment.body" class="bg-gray-50 rounded-lg p-3 text-sm text-gray-700 whitespace-pre-wrap">{{ comment.body }}</div>
              <div v-if="comment.attachments?.length" class="mt-2 flex flex-wrap gap-2">
                <template v-for="att in comment.attachments" :key="att.id">
                  <button v-if="att.mime_type.startsWith('image/') && previewUrls[att.id]" type="button"
                    @click="openPreview(att)" :title="att.original_name"
                    class="block rounded-lg border border-gray-200 overflow-hidden hover:border-red-300 transition cursor-pointer">
                    <img :src="previewUrls[att.id]" :alt="att.original_name" class="h-20 w-20 object-cover" />
                  </button>
                  <button v-else type="button" @click="openPreview(att)"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-gray-50 px-2.5 py-1.5 text-xs text-gray-600 hover:border-red-300 transition cursor-pointer max-w-[14rem]">
                    <PaperClipIcon class="h-3.5 w-3.5 shrink-0 text-gray-400" />
                    <span class="truncate">{{ att.original_name }}</span>
                  </button>
                </template>
              </div>
            </div>
          </div>
        </div>

        <!-- Comment form -->
        <div class="border-t pt-4">
          <textarea v-model="newComment" :placeholder="t('comment.placeholder')" rows="3"
            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none mb-2" />
          <p v-if="commentError" role="alert" class="mb-2 text-sm text-red-600">{{ commentError }}</p>
          <div v-if="commentFiles.length" class="mb-2 flex flex-wrap gap-2">
            <span v-for="(file, i) in commentFiles" :key="`${file.name}-${i}`"
              class="inline-flex items-center gap-1.5 rounded-lg bg-gray-100 px-2.5 py-1 text-xs text-gray-600 max-w-[14rem]">
              <PaperClipIcon class="h-3.5 w-3.5 shrink-0 text-gray-400" />
              <span class="truncate">{{ file.name }}</span>
              <button type="button" @click="removeCommentFile(i)" class="text-gray-400 hover:text-red-600">✕</button>
            </span>
          </div>
          <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-3">
              <template v-if="auth.isItStaff">
                <button type="button" @click="commentFileInput?.click()" :title="t('comment.attach')"
                  class="text-gray-400 hover:text-red-600 transition">
                  <PaperClipIcon class="h-5 w-5" />
                </button>
                <input ref="commentFileInput" type="file" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.xlsx,.xls,.doc,.docx"
                  class="hidden" @change="onCommentFilesPicked" />
                <label class="flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
                  <input v-model="isInternal" type="checkbox" class="rounded" />
                  <span class="text-xs sm:text-sm">{{ t('comment.internal') }}</span>
                </label>
              </template>
            </div>
            <button @click="submitComment" :disabled="(!newComment.trim() && !commentFiles.length) || submitting"
              class="px-4 py-2 bg-red-600 text-white rounded-lg text-sm font-medium hover:bg-red-700 transition disabled:opacity-50 flex-shrink-0">
              {{ t('comment.send') }}
            </button>
          </div>
        </div>
      </div>

      <!-- History -->
      <div class="bg-white rounded-card shadow-soft border border-gray-100 p-4 sm:p-6">
        <h3 class="font-semibold text-gray-700 mb-4">{{ t('ticket.history') }}</h3>
        <div class="space-y-2">
          <div v-for="h in ticket.histories" :key="h.id"
            class="flex items-start sm:items-center gap-3 text-xs sm:text-sm text-gray-500 flex-wrap">
            <div class="w-1.5 h-1.5 rounded-full bg-gray-300 mt-1.5 sm:mt-0 flex-shrink-0"></div>
            <span class="font-medium text-gray-700">{{ h.user.name }}</span>
            <span>{{ h.action }}</span>
            <span v-if="h.field" class="text-gray-400">{{ h.old_value }} → {{ h.new_value }}</span>
            <span class="ml-auto text-xs text-gray-400">{{ formatDateTime(h.created_at) }}</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Sidebar (right 1/3) -->
    <div class="space-y-4">

      <!-- Details -->
      <div class="bg-white rounded-card shadow-soft border border-gray-100 p-4 sm:p-5">
        <h3 class="font-semibold text-gray-700 mb-4">{{ t('ticket.details') }}</h3>
        <dl class="space-y-3 text-sm">
          <div>
            <dt class="text-gray-500">{{ t('ticket.priority') }}</dt>
            <dd class="mt-0.5">
              <StatusBadge kind="priority" :value="ticket.priority" />
            </dd>
          </div>
          <div v-if="ticket.category">
            <dt class="text-gray-500">{{ t('ticket.category') }}</dt>
            <dd class="flex items-center gap-1.5 text-gray-800 font-medium text-sm mt-0.5">
              <CategoryIcon :category="ticket.category" class="w-4 h-4 text-gray-400 shrink-0" />
              {{ getCategoryLabel(ticket.category, locale) }}
            </dd>
            <dd v-if="ticket.subcategory" class="text-gray-500 text-xs mt-0.5 pl-[22px]">
              ↳ {{ getSubCategoryLabel(ticket.category, ticket.subcategory, locale) }}
            </dd>
          </div>
          <div>
            <dt class="text-gray-500">{{ t('ticket.department') }}</dt>
            <dd class="text-gray-800 font-medium">
              {{ locale === 'zh' ? ticket.department?.name_zh : ticket.department?.name }}
            </dd>
          </div>
          <div v-if="ticket.asset">
            <dt class="text-gray-500">{{ t('asset.title') }}</dt>
            <dd class="font-medium">
              <router-link :to="`/assets/${ticket.asset.id}`" class="text-blue-600 hover:underline">
                {{ ticket.asset.asset_tag }}{{ ticket.asset.name ? ` — ${ticket.asset.name}` : '' }}
              </router-link>
            </dd>
          </div>
          <div>
            <dt class="text-gray-500">{{ t('ticket.createdBy') }}</dt>
            <dd class="text-gray-800 font-medium">{{ ticket.creator?.name }}</dd>
          </div>
          <div>
            <dt class="text-gray-500">{{ t('ticket.createdAt') }}</dt>
            <dd class="text-gray-800">{{ formatDateTime(ticket.created_at) }}</dd>
          </div>
          <div v-if="ticket.sla_resolution_due_at">
            <dt class="text-gray-500">{{ t('ticket.slaDeadline') }}</dt>
            <dd class="font-medium" :class="ticket.sla_resolution_breached ? 'text-red-600' : 'text-gray-800'">
              {{ formatDateTime(ticket.sla_resolution_due_at) }}
            </dd>
          </div>
        </dl>
      </div>

      <!-- IT Actions (staff only) -->
      <div v-if="auth.isItStaff" class="bg-white rounded-card shadow-soft border border-gray-100 p-4 sm:p-5">
        <h3 class="font-semibold text-gray-700 mb-4">{{ t('ticket.manage') }}</h3>

        <LoadError v-if="staffError" :reason="staffError" :title="t('feedback.staff')" @retry="loadStaff" />
        <div v-else class="mb-4">
          <label for="ticket-assignee" class="block text-sm font-medium text-gray-700 mb-1">{{ t('ticket.assignee') }}</label>
          <select id="ticket-assignee" v-model="assignedTo" @change="handleAssign"
            :disabled="staffLoading || saving" :aria-busy="saving"
            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
            <option :value="null">{{ t('ticket.unassigned') }}</option>
            <option v-if="ticket.assignee && !itStaff.some(s => s.id === ticket?.assigned_to)" :value="ticket.assigned_to" disabled>
              {{ ticket.assignee.name }}
            </option>
            <option v-for="staff in itStaff" :key="staff.id" :value="staff.id">{{ staff.name }}</option>
          </select>
        </div>

        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">{{ t('ticket.status') }}</label>
          <div class="flex flex-col gap-2">
            <button v-for="s in availableStatuses" :key="s" @click="handleStatusChange(s)" :disabled="saving"
              class="w-full px-3 py-2 border rounded-lg text-sm font-medium transition text-left"
              :class="ticket.status === s
                ? 'border-red-500 bg-red-50 text-red-700'
                : 'border-gray-200 hover:border-gray-300 hover:bg-gray-50 text-gray-700'">
              {{ t(`ticket.${s}`) }}
            </button>
          </div>
        </div>
      </div>
    </div>

  </div>

  <ImageLightbox v-if="lightbox" :src="lightbox.url" :name="lightbox.name" @close="closeLightbox" />
</template>

<script setup lang="ts">
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { formError } from '@/utils/requestError'
import { useRoute, useRouter } from 'vue-router'
import { useTicketStore } from '@/stores/tickets'
import { useLoad } from '@/composables/useLoad'
import LoadError from '@/components/ui/LoadError.vue'
import { useAuthStore } from '@/stores/auth'
import { userApi, commentApi } from '@/api'
import type { Comment, Attachment } from '@/stores/tickets'
import { getCategoryLabel, getSubCategoryLabel } from '@/constants/categories'
import { attachmentsFit, downloadAttachment, attachmentPreviewUrl } from '@/utils/attachments'
import { useAttachmentPreview } from '@/composables/useAttachmentPreview'
import { backToList } from '@/utils/backToList'
import StatusBadge from '@/components/ui/StatusBadge.vue'
import CategoryIcon from '@/components/tickets/CategoryIcon.vue'
import ImageLightbox from '@/components/ui/ImageLightbox.vue'
import { ArrowDownTrayIcon, PaperClipIcon } from '@heroicons/vue/24/outline'

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const ticketStore = useTicketStore()
const auth = useAuthStore()

function goBack() {
  backToList(router, '/tickets')
}

const id = Number(route.params.id)
const notFound = ref(false)
const ticket = computed(() => ticketStore.currentTicket?.id === id ? ticketStore.currentTicket : null)
let pollTimer: ReturnType<typeof setInterval> | null = null
const comments = ref<Comment[]>([])
const itStaff = ref<any[]>([])
const newComment = ref('')
const isInternal = ref(false)
const submitting = ref(false)
const assignedTo = ref<number | null>(null)
const saving = ref(false)
watch(() => ticket.value?.assigned_to, value => {
  if (!saving.value) assignedTo.value = value ?? null
})

const statuses = ['open', 'in_progress', 'pending', 'resolved', 'closed']
const availableStatuses = computed(() => statuses.filter(s => s !== ticket.value?.status))

const previewUrls = ref<Record<number, string>>({})

const { lightbox, openPreview, closeLightbox } = useAttachmentPreview(
  att => previewUrls.value[att.id]
)

async function loadImagePreviews(attachments: Attachment[]) {
  for (const att of attachments) {
    if (att.mime_type.startsWith('image/') && !previewUrls.value[att.id]) {
      try {
        previewUrls.value[att.id] = await attachmentPreviewUrl(att.id)
      } catch {
        // leave the generic file tile if the preview fails to load
      }
    }
  }
}

watch(() => ticket.value?.attachments, atts => loadImagePreviews(atts ?? []), { immediate: true })

function showComments(data: Comment[]) {
  comments.value = data
  loadImagePreviews(data.flatMap(c => c.attachments ?? []))
}

async function readComments(background = false) {
  const count = comments.value.length
  const { data } = await commentApi.list(id, background)
  // A slow read may predate a reply just confirmed by the server.
  const rows: Comment[] = data
  for (const reply of comments.value.slice(count)) {
    if (!rows.some(row => row.id === reply.id)) rows.push(reply)
  }
  return rows
}

const { load: loadComments, loading: commentsLoading, loadError: commentsError } =
  useLoad(() => readComments(), showComments)
const { load: loadStaff, loading: staffLoading, loadError: staffError } =
  useLoad(userApi.itStaff, ({ data }) => { itStaff.value = data })
const { load: loadTicket, loading, loadError } = useLoad(() => ticketStore.fetchTicket(id), data => {
  assignedTo.value = data.assigned_to
  loadComments()
  if (auth.isItStaff) loadStaff()
})

// Comment attachment upload (IT staff tool)
const commentFileInput = ref<HTMLInputElement | null>(null)
const commentFiles = ref<File[]>([])
const commentError = ref('')

function onCommentFilesPicked(e: Event) {
  const files = (e.target as HTMLInputElement).files
  if (files?.length) {
    const selected = [...commentFiles.value, ...Array.from(files)]
    commentError.value = attachmentsFit(selected) ? '' : t('ticket.maxFiles')
    if (!commentError.value) commentFiles.value = selected
  }
  if (commentFileInput.value) commentFileInput.value.value = ''
}

function removeCommentFile(index: number) {
  commentError.value = ''
  commentFiles.value.splice(index, 1)
}

async function submitComment() {
  if (!newComment.value.trim() && !commentFiles.value.length) return
  submitting.value = true
  commentError.value = ''
  try {
    const c = await ticketStore.addComment(
      id, newComment.value.trim(), isInternal.value, commentFiles.value
    )
    if (!comments.value.some(row => row.id === c.id)) comments.value.push(c)
    loadImagePreviews(c.attachments ?? [])
    newComment.value = ''
    isInternal.value = false
    commentFiles.value = []
  } catch (e) {
    commentError.value = formError(e, t)
  } finally {
    submitting.value = false
  }
}

async function handleAssign() {
  saving.value = true
  try {
    await ticketStore.assignTicket(id, assignedTo.value)
  } finally {
    // The store changes only after the server confirms the assignment.
    assignedTo.value = ticket.value?.assigned_to ?? null
    saving.value = false
  }
}

async function handleStatusChange(status: string) {
  saving.value = true
  try {
    await ticketStore.updateStatus(id, status)
  } finally {
    saving.value = false
  }
}

function formatDateTime(dt: string) {
  return new Date(dt).toLocaleString()
}

onMounted(() => {
  ticketStore.currentTicket = null
  loadTicket()

  let polling = false
  pollTimer = setInterval(async () => {
    if (document.hidden || !ticket.value || polling || saving.value || submitting.value) return
    polling = true
    try {
      await ticketStore.fetchTicket(id, true)
      if (pollTimer && !commentsError.value && !commentsLoading.value && !submitting.value) {
        const data = await readComments(true)
        if (pollTimer && !submitting.value) showComments(data)
      }
    } catch (e: any) {
      if (pollTimer && e?.response?.status === 404 && e.config?.url === `/tickets/${id}`) {
        notFound.value = true
        ticketStore.currentTicket = null
        clearInterval(pollTimer)
      }
    } finally {
      polling = false
    }
  }, 30000)
})

onUnmounted(() => {
  if (pollTimer) clearInterval(pollTimer)
  pollTimer = null
  Object.values(previewUrls.value).forEach(url => URL.revokeObjectURL(url))
})
</script>
