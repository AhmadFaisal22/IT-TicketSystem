<template>
  <LoadError v-if="loadError" :reason="loadError" :title="t('feedback.asset')" @retry="reload">
    <button type="button" class="text-gray-600 hover:text-gray-900" @click="goBack">{{ t('common.backToAssets') }}</button>
  </LoadError>
  <div v-else-if="asset" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Back -->
    <div class="lg:col-span-3 -mb-2">
      <button @click="goBack" class="inline-flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700">
        ← {{ t('common.backToAssets') }}
      </button>
    </div>

    <!-- Main -->
    <div class="lg:col-span-2 space-y-6">
      <div class="bg-white rounded-card shadow-soft border border-gray-100 p-6">
        <div class="flex items-start justify-between dark:flex-wrap dark:gap-3">
          <div class="dark:min-w-0 dark:break-words">
            <p class="text-sm font-mono text-red-600">{{ asset.asset_tag }}</p>
            <h1 class="text-xl font-semibold text-gray-800">{{ asset.name || categoryLabel(asset.category) }}</h1>
          </div>
          <div class="flex gap-2 dark:flex-wrap dark:max-sm:[&>*]:px-2">
            <router-link :to="`/assets/create?from=${asset.id}`"
              class="px-3 py-1.5 text-sm border rounded-lg text-gray-700 hover:bg-gray-50">
              {{ t('asset.actions.duplicate') }}
            </router-link>
            <router-link :to="`/assets/${asset.id}/edit`"
              class="px-3 py-1.5 text-sm border rounded-lg text-gray-700 hover:bg-gray-50">
              {{ t('asset.actions.edit') }}
            </router-link>
            <button v-if="auth.isAdmin" @click="handleDelete"
              class="px-3 py-1.5 text-sm border border-red-300 rounded-lg text-red-600 hover:bg-red-50">
              {{ t('common.delete') }}
            </button>
          </div>
        </div>

        <LoadError v-if="categoriesError && locale === 'zh'" compact
          :reason="categoriesError" :title="t('feedback.categories')" @retry="loadCategories" />
        <dl class="grid grid-cols-2 gap-x-6 gap-y-3 mt-5 text-sm dark:break-words">
          <div><dt class="text-gray-400">{{ t('asset.category') }}</dt><dd class="text-gray-800">{{ categoryLabel(asset.category) }}</dd></div>
          <div><dt class="text-gray-400">{{ t('asset.status') }}</dt>
            <dd><span class="px-2 py-0.5 rounded-full text-xs font-medium" :class="statusClass(asset.status)">{{ t(`asset.status_labels.${asset.status}`) }}</span></dd></div>
          <div><dt class="text-gray-400">{{ t('asset.lastName') }}</dt><dd class="text-gray-800">{{ asset.last_name || '—' }}</dd></div>
          <div><dt class="text-gray-400">{{ t('asset.firstName') }}</dt><dd class="text-gray-800">{{ asset.first_name || '—' }}</dd></div>
          <div><dt class="text-gray-400">{{ t('asset.department') }}</dt><dd class="text-gray-800">{{ (locale === 'zh' ? asset.department?.name_zh : asset.department?.name) || '—' }}</dd></div>
          <div><dt class="text-gray-400">{{ t('asset.serialNumber') }}</dt><dd class="text-gray-800">{{ asset.serial_number || '—' }}</dd></div>
          <div><dt class="text-gray-400">{{ t('asset.assignee') }}</dt><dd class="text-gray-800">{{ asset.assignee?.name || t('asset.unassigned') }}</dd></div>
          <div><dt class="text-gray-400">{{ t('asset.manufacturer') }}</dt><dd class="text-gray-800">{{ asset.manufacturer || '—' }}</dd></div>
          <div><dt class="text-gray-400">{{ t('asset.model') }}</dt><dd class="text-gray-800">{{ asset.model || '—' }}</dd></div>
          <div><dt class="text-gray-400">{{ t('asset.location') }}</dt><dd class="text-gray-800">{{ asset.location || '—' }}</dd></div>
          <div><dt class="text-gray-400">{{ t('asset.warrantyExpiry') }}</dt><dd class="text-gray-800">{{ asset.warranty_expiry?.slice(0,10) || '—' }}</dd></div>
          <div><dt class="text-gray-400">{{ t('asset.assignDate') }}</dt><dd class="text-gray-800">{{ asset.assign_date?.slice(0,10) || '—' }}</dd></div>
          <div><dt class="text-gray-400">{{ t('asset.purchaseLink') }}</dt>
            <dd><a v-if="httpUrl(asset.purchase_link)" :href="httpUrl(asset.purchase_link)!" target="_blank" rel="noopener noreferrer" class="text-blue-600 hover:underline break-all">{{ asset.purchase_link }}</a><span v-else class="text-gray-800 break-all">{{ asset.purchase_link || '—' }}</span></dd></div>
          <div class="col-span-2" v-if="asset.notes"><dt class="text-gray-400">{{ t('asset.notes') }}</dt><dd class="text-gray-800 whitespace-pre-wrap">{{ asset.notes }}</dd></div>
        </dl>
      </div>

      <!-- Attachments -->
      <div class="bg-white rounded-card shadow-soft border border-gray-100 p-6">
        <div class="flex items-center justify-between mb-3">
          <h2 class="font-semibold text-gray-800">{{ t('asset.attachments') }}</h2>
          <button @click="fileInput?.click()" class="text-sm text-red-600 hover:text-red-800">+ {{ t('asset.actions.uploadFile') }}</button>
          <input ref="fileInput" type="file" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf" class="hidden" @change="onUpload" />
        </div>
        <p v-if="uploadError" role="alert" class="mb-2 text-sm text-red-600">{{ uploadError }}</p>
        <ul class="space-y-2">
          <li v-for="att in asset.attachments" :key="att.id" class="flex items-center justify-between gap-2 text-sm">
            <button type="button" @click="openPreview(att)" :title="t('asset.actions.preview')"
              class="text-blue-600 hover:underline truncate text-left cursor-pointer">{{ att.original_name }}</button>
            <div class="flex shrink-0 items-center gap-2">
              <button type="button" @click="downloadAttachment(att)" :aria-label="t('asset.actions.download')"
                class="text-gray-400 hover:text-red-600"><ArrowDownTrayIcon class="h-4 w-4" /></button>
              <button @click="removeAttachment(att.id)" :aria-label="t('common.delete')" class="text-gray-400 hover:text-red-600">✕</button>
            </div>
          </li>
          <li v-if="!asset.attachments?.length" class="text-sm text-gray-400">—</li>
        </ul>
      </div>

      <!-- History -->
      <div class="bg-white rounded-card shadow-soft border border-gray-100 p-6">
        <h2 class="font-semibold text-gray-800 mb-3">{{ t('asset.history') }}</h2>
        <ul class="space-y-3">
          <li v-for="h in asset.histories" :key="h.id" class="text-sm flex gap-3">
            <span class="text-gray-400 whitespace-nowrap">{{ formatDate(h.created_at) }}</span>
            <span class="text-gray-700">
              <b>{{ h.user?.name }}</b> — {{ actionLabel(h.action) }}
              <template v-if="h.field">({{ valueLabel(h, h.old_value) }} → {{ valueLabel(h, h.new_value) }})</template>
            </span>
          </li>
          <li v-if="!asset.histories?.length" class="text-sm text-gray-400">—</li>
        </ul>
      </div>
    </div>

    <!-- Sidebar -->
    <div class="space-y-6">
      <!-- Actions -->
      <div class="bg-white rounded-card shadow-soft border border-gray-100 p-6 space-y-4">
        <div ref="assignPicker" class="relative">
          <label class="block text-sm font-medium text-gray-700 mb-1">{{ t('asset.actions.assign') }}</label>
          <div class="flex flex-col sm:flex-row gap-2">
            <div class="relative flex-1 min-w-0">
              <MagnifyingGlassIcon class="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-gray-400" />
              <input
                v-model="assigneeSearch"
                :disabled="assignSaving || statusSaving"
                type="search"
                class="assignee-search-input"
                :placeholder="selectedAssigneeName || t('asset.selectUser')"
                autocomplete="off"
                @focus="openAssigneePicker"
                @input="onAssigneeSearchInput"
                @keydown.down.prevent="moveAssigneeHighlight(1)"
                @keydown.up.prevent="moveAssigneeHighlight(-1)"
                @keydown.enter.prevent="chooseHighlightedAssignee"
                @keydown.esc="closeAssigneePicker"
              />
              <div
                v-if="assigneePickerOpen"
                class="absolute z-20 mt-1 w-full overflow-hidden rounded-lg border border-gray-200 bg-white shadow-lg"
              >
                <button
                  type="button"
                  class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-gray-50"
                  :class="highlightedAssigneeIndex === 0 ? 'bg-gray-50' : ''"
                  @mouseenter="highlightedAssigneeIndex = 0"
                  @mousedown.prevent="selectAssignee(null)"
                >
                  <span class="font-medium text-gray-700">{{ t('asset.actions.returnToStock') }}</span>
                  <CheckIcon v-if="assignTo === null" class="h-4 w-4 text-red-600" />
                </button>

                <div class="max-h-64 overflow-y-auto border-t border-gray-100">
                  <button
                    v-for="(u, index) in assignableUsers"
                    :key="u.id"
                    type="button"
                    class="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-gray-50"
                    :class="highlightedAssigneeIndex === index + 1 ? 'bg-gray-50' : ''"
                    @mouseenter="highlightedAssigneeIndex = index + 1"
                    @mousedown.prevent="selectAssignee(u)"
                  >
                    <span class="min-w-0">
                      <span class="block truncate font-medium text-gray-800">{{ u.name }}</span>
                      <span v-if="u.email" class="block truncate text-xs text-gray-500">{{ u.email }}</span>
                    </span>
                    <span class="flex shrink-0 items-center gap-2">
                      <span v-if="u.role" class="rounded-full bg-gray-100 px-2 py-0.5 text-[11px] dark:text-xs font-medium text-gray-600">
                        {{ roleLabel(u.role) }}
                      </span>
                      <CheckIcon v-if="assignTo === u.id" class="h-4 w-4 text-red-600" />
                    </span>
                  </button>
                  <div v-if="assignableLoading" class="px-3 py-2 text-sm text-gray-400">
                    {{ t('common.loading') }}
                  </div>
                  <LoadError v-else-if="assignableError" :reason="assignableError" :title="t('feedback.staff')" @retry="loadAssignableUsers()" />
                  <div v-else-if="!assignableUsers.length" class="px-3 py-2 text-sm text-gray-400">
                    {{ t('asset.noAssignableUsers') }}
                  </div>
                </div>
              </div>
            </div>

            <button
              type="button"
              @click="doAssign"
              :disabled="assignButtonDisabled"
              class="inline-flex min-w-[8.5rem] items-center justify-center gap-1.5 rounded-lg bg-red-600 px-3 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"
            >
              <CheckIcon class="h-4 w-4" />
              <span>{{ assignSaving ? t('common.loading') : assignButtonLabel }}</span>
            </button>
          </div>
        </div>
        <div>
          <label for="asset-status" class="block text-sm font-medium text-gray-700 mb-1">{{ t('asset.actions.changeStatus') }}</label>
          <select id="asset-status" v-model="newStatus" @change="doStatus" class="input"
            :disabled="statusSaving || assignSaving" :aria-busy="statusSaving">
            <option v-for="s in statuses" :key="s" :value="s">{{ t(`asset.status_labels.${s}`) }}</option>
          </select>
        </div>
      </div>

      <!-- QR label -->
      <div class="bg-white rounded-card shadow-soft border border-gray-100 p-6 text-center">
        <h2 class="font-semibold text-gray-800 mb-3">{{ t('asset.qrLabel') }}</h2>
        <img v-if="qrDataUrl" :src="qrDataUrl" class="mx-auto w-40 h-40" />
        <button @click="printLabel" class="mt-3 px-3 py-1.5 text-sm border rounded-lg text-gray-700 hover:bg-gray-50">
          {{ t('asset.print') }}
        </button>
      </div>

      <!-- Related tickets -->
      <div class="bg-white rounded-card shadow-soft border border-gray-100 p-6">
        <h2 class="font-semibold text-gray-800 mb-3">{{ t('asset.relatedTickets') }}</h2>
        <ul class="space-y-2">
          <li v-for="tk in asset.tickets" :key="tk.id">
            <router-link :to="`/tickets/${tk.id}`" class="text-sm text-blue-600 hover:underline">
              {{ tk.ticket_number }} — {{ tk.title }}
            </router-link>
          </li>
          <li v-if="!asset.tickets?.length" class="text-sm text-gray-400">—</li>
        </ul>
      </div>
    </div>
  </div>
  <div v-else class="p-8 text-center text-gray-400">{{ t('common.loading') }}</div>

  <ImageLightbox v-if="lightbox" :src="lightbox.url" :name="lightbox.name" @close="closeLightbox" />
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { formError } from '@/utils/requestError'
import QRCode from 'qrcode'
import { CheckIcon, MagnifyingGlassIcon, ArrowDownTrayIcon } from '@heroicons/vue/24/outline'
import { useAssetStore, ASSET_STATUSES, type Asset } from '@/stores/assets'
import { useLoad } from '@/composables/useLoad'
import LoadError from '@/components/ui/LoadError.vue'
import { useAuthStore } from '@/stores/auth'
import { assetApi, userApi, assetCategoryApi } from '@/api'
import { attachmentsFit, downloadAttachment } from '@/utils/attachments'
import { useAttachmentPreview } from '@/composables/useAttachmentPreview'
import { backToList } from '@/utils/backToList'
import { httpUrl } from '@/utils/safeUrl'
import ImageLightbox from '@/components/ui/ImageLightbox.vue'

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const store = useAssetStore()
const auth = useAuthStore()

interface AssignableUser {
  id: number
  name: string
  email?: string | null
  role?: string | null
  avatar?: string | null
}

const id = Number(route.params.id)
const asset = computed(() => store.currentAsset?.id === id ? store.currentAsset : null)
const statuses = ASSET_STATUSES
const assignableUsers = ref<AssignableUser[]>([])
const assignPicker = ref<HTMLElement | null>(null)
const assigneeSearch = ref('')
const assigneePickerOpen = ref(false)
const assignSaving = ref(false)
const statusSaving = ref(false)
const highlightedAssigneeIndex = ref(0)
const categories = ref<any[]>([])
const { load: loadCategories, loadError: categoriesError } =
  useLoad(assetCategoryApi.list, ({ data }) => { categories.value = data })
// Category translations are optional. Don't report a second load error
// when the main asset request already failed.
watch(() => !!asset.value && locale.value === 'zh', needed => {
  if (needed && !categories.value.length) loadCategories()
})
let assigneeSearchTimer: ReturnType<typeof setTimeout> | null = null

function categoryLabel(name: string) {
  if (locale.value === 'zh') {
    const match = categories.value.find(c => c.name === name)
    if (match?.name_zh) return match.name_zh
  }
  return name
}
const assignTo = ref<number | null>(null)
const newStatus = ref<string>('in_stock')
const qrDataUrl = ref('')
const fileInput = ref<HTMLInputElement | null>(null)
const uploadError = ref('')
const selectedAssigneeName = computed(() => {
  if (assignTo.value === null) return ''
  return assignableUsers.value.find(u => u.id === assignTo.value)?.name || asset.value?.assignee?.name || ''
})
const assignButtonLabel = computed(() =>
  assignTo.value === null ? t('asset.actions.returnToStock') : t('asset.actions.assign')
)
const assignButtonDisabled = computed(() =>
  assignSaving.value || statusSaving.value || !asset.value || assignTo.value === asset.value.assigned_to
)

function syncControls(a: Asset) {
  assignTo.value = a.assigned_to
  assigneeSearch.value = a.assignee?.name ?? ''
  newStatus.value = a.status
}

const { load: reload, loadError } = useLoad(() => store.fetchAsset(id), syncControls)

function goBack() {
  backToList(router, '/assets')
}

async function handleDelete() {
  if (!confirm(t('asset.deleteConfirm', { tag: asset.value!.asset_tag }))) return
  await assetApi.remove(id)
  goBack()
}

async function doAssign() {
  if (assignButtonDisabled.value) return

  assignSaving.value = true
  try {
    await store.assignAsset(id, assignTo.value)
    assigneePickerOpen.value = false
    if (asset.value) await reload()
  } finally {
    if (asset.value) syncControls(asset.value)
    assignSaving.value = false
  }
}

async function doStatus() {
  statusSaving.value = true
  try {
    await store.changeStatus(id, newStatus.value)
    if (asset.value) await reload()
  } finally {
    if (asset.value) newStatus.value = asset.value.status
    statusSaving.value = false
  }
}

const { load: loadAssignableUsers, loading: assignableLoading, loadError: assignableError } = useLoad(() => {
  assignableUsers.value = []
  return userApi.assignable({
    search: assigneeSearch.value.trim() || undefined,
    selected_id: assignTo.value ?? undefined,
    limit: 25,
  })
}, ({ data }) => {
  assignableUsers.value = data
  highlightedAssigneeIndex.value = 0
})

function openAssigneePicker() {
  assigneePickerOpen.value = true
  void loadAssignableUsers()
}

function closeAssigneePicker() {
  assigneePickerOpen.value = false
}

function onAssigneeSearchInput() {
  assigneePickerOpen.value = true
  if (!assigneeSearch.value.trim()) {
    assignTo.value = null
  }
  if (assigneeSearchTimer) clearTimeout(assigneeSearchTimer)
  assigneeSearchTimer = setTimeout(() => {
    void loadAssignableUsers()
  }, 200)
}

function selectAssignee(user: AssignableUser | null) {
  assignTo.value = user?.id ?? null
  assigneeSearch.value = user?.name ?? ''
  assigneePickerOpen.value = false
}

function moveAssigneeHighlight(delta: number) {
  assigneePickerOpen.value = true
  const optionCount = assignableUsers.value.length + 1
  highlightedAssigneeIndex.value = (highlightedAssigneeIndex.value + delta + optionCount) % optionCount
}

function chooseHighlightedAssignee() {
  if (!assigneePickerOpen.value) {
    openAssigneePicker()
    return
  }

  if (highlightedAssigneeIndex.value === 0) {
    selectAssignee(null)
    return
  }

  const user = assignableUsers.value[highlightedAssigneeIndex.value - 1]
  if (user) selectAssignee(user)
}

function onDocumentClick(event: MouseEvent) {
  if (!assignPicker.value?.contains(event.target as Node)) {
    closeAssigneePicker()
  }
}

function roleLabel(role: string) {
  if (role === 'admin') return t('admin.users.admin')
  if (role === 'it_staff') return t('admin.users.it_staff')
  return t('admin.users.user')
}

async function onUpload(e: Event) {
  const input = e.target as HTMLInputElement
  const files = Array.from(input.files ?? [])
  input.value = ''
  if (!files.length) return
  uploadError.value = attachmentsFit(files) ? '' : t('ticket.maxFiles')
  if (uploadError.value) return
  try {
    const fd = new FormData()
    files.forEach(f => fd.append('attachments[]', f))
    await assetApi.uploadAttachments(asset.value!.id, fd)
    await reload()
  } catch (e) {
    uploadError.value = formError(e, t)
  }
}

async function removeAttachment(id: number) {
  await assetApi.deleteAttachment(asset.value!.id, id)
  await reload()
}

const { lightbox, openPreview, closeLightbox } = useAttachmentPreview()

function printLabel() {
  const w = window.open('', '_blank', 'width=400,height=400')
  if (!w) return
  // Build the label from DOM nodes: the tag and name are user-entered text and
  // must never be parsed as HTML in the print window.
  const doc = w.document
  const label = doc.createElement('div')
  label.style.cssText = 'text-align:center;font-family:sans-serif'

  const qr = doc.createElement('img')
  qr.src = qrDataUrl.value
  qr.style.cssText = 'width:200px;height:200px'

  const tag = doc.createElement('p')
  tag.style.font = '14px monospace'
  tag.textContent = asset.value!.asset_tag

  const name = doc.createElement('p')
  name.textContent = asset.value!.name || ''

  label.append(qr, tag, name)
  doc.body.replaceChildren(label)
  w.print()
}

function statusClass(s: string) {
  const map: Record<string, string> = {
    in_stock: 'bg-blue-50 text-blue-700', assigned: 'bg-green-50 text-green-700',
    in_repair: 'bg-yellow-50 text-yellow-700', retired: 'bg-gray-100 text-gray-600',
    lost: 'bg-red-50 text-red-700',
  }
  return map[s] || 'bg-gray-100 text-gray-600'
}

function formatDate(dt: string) {
  return new Date(dt).toLocaleString()
}

const KNOWN_ACTIONS = ['created', 'updated', 'assigned', 'returned', 'status_changed']
function actionLabel(action: string) {
  return KNOWN_ACTIONS.includes(action) ? t(`asset.history_actions.${action}`) : action
}

function valueLabel(h: { field: string | null }, value: string | null) {
  if (!value) return '∅'
  if (h.field === 'status' && (ASSET_STATUSES as readonly string[]).includes(value)) {
    return t(`asset.status_labels.${value}`)
  }
  return value
}

onMounted(async () => {
  document.addEventListener('click', onDocumentClick)
  store.currentAsset = null
  reload()
  // Labels must use the public URL so they scan outside the office.
  const base = import.meta.env.VITE_PUBLIC_URL || window.location.origin
  qrDataUrl.value = await QRCode.toDataURL(`${base}/assets/${id}`)
})

onBeforeUnmount(() => {
  document.removeEventListener('click', onDocumentClick)
  if (assigneeSearchTimer) clearTimeout(assigneeSearchTimer)
})
</script>

<style scoped>
.input {
  @apply w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none;
}

.assignee-search-input {
  @apply w-full py-2 pl-9 pr-9 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none;
}
</style>
