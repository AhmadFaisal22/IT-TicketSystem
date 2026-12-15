<template>
  <div class="mb-4">
    <label for="ticket-assignee" class="block text-sm font-medium text-gray-700 mb-1">{{ t('ticket.assignee') }}</label>
    <select id="ticket-assignee" :value="ticket.assigned_to ?? ''" @change="chooseAssignee"
      :disabled="loading || saving" :aria-busy="saving"
      class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
      <option value="">{{ t('ticket.unassigned') }}</option>
      <option v-if="ticket.assignee && !staff.some(s => s.id === ticket.assigned_to)" :value="ticket.assigned_to" disabled>
        {{ ticket.assignee.name }}
      </option>
      <option v-for="person in staff" :key="person.id" :value="person.id">{{ person.name }}</option>
    </select>
  </div>

  <dialog ref="dialog" aria-labelledby="assignment-title" @cancel.prevent="cancel"
    class="m-auto w-[calc(100%-2rem)] max-w-md rounded-card border border-gray-200 bg-white p-0 text-gray-800 shadow-xl backdrop:bg-black/50">
    <form v-if="draft" @submit.prevent="confirm" class="p-5 sm:p-6 space-y-5">
      <div>
        <p class="mb-1 font-mono text-xs text-gray-500">{{ ticket.ticket_number }}</p>
        <h2 id="assignment-title" class="text-lg font-semibold text-gray-900">{{ t(`ticket.assignment.${action}`) }}</h2>
      </div>
      <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-3 rounded-lg bg-gray-50 p-3">
        <dl class="min-w-0">
          <dt class="text-xs text-gray-500">{{ t('ticket.assignment.from') }}</dt>
          <dd class="mt-1 text-sm font-medium break-words">{{ draft.fromName ?? t('ticket.unassigned') }}</dd>
        </dl>
        <ArrowRightIcon class="w-4 h-4 text-gray-500" aria-hidden="true" />
        <dl class="min-w-0">
          <dt class="text-xs text-gray-500">{{ t('ticket.assignment.to') }}</dt>
          <dd class="mt-1 text-sm font-semibold break-words">{{ draft.toName ?? t('ticket.unassigned') }}</dd>
        </dl>
      </div>
      <div>
        <div class="mb-1.5 flex justify-between items-center gap-2">
          <label for="assignment-reason" class="text-sm font-medium">{{ t(action === 'transfer' ? 'ticket.assignment.transferReason' : 'ticket.assignment.reasonOptional') }}</label>
          <span class="text-xs text-gray-500">{{ reason.length }}/500</span>
        </div>
        <textarea id="assignment-reason" v-model="reason" rows="3" maxlength="500" autofocus
          aria-describedby="assignment-privacy" :disabled="saving"
          class="w-full resize-y rounded-lg border border-gray-300 px-3 py-2 text-base sm:text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" />
        <p id="assignment-privacy" class="mt-1 flex gap-1.5 items-start text-xs text-gray-500">
          <LockClosedIcon class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
          {{ t('ticket.assignment.privacy') }}
        </p>
      </div>
      <div v-if="error" role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">
        <p class="font-medium">{{ t('feedback.assign') }}</p>
        <p>{{ t(`feedback.reason.${error}`) }}</p>
      </div>
      <div class="flex justify-end gap-3">
        <button type="button" @click="cancel" :disabled="saving"
          class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium hover:bg-gray-50 disabled:opacity-50">
          {{ t('common.cancel') }}
        </button>
        <button type="submit" :disabled="saving || error === 'conflict'"
          class="px-4 py-2 bg-red-600 text-white rounded-lg text-sm font-medium hover:bg-red-700 disabled:opacity-50">
          {{ saving ? t('common.loading') : t(`ticket.assignment.confirm.${action}`) }}
        </button>
      </div>
    </form>
  </dialog>
</template>

<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { ArrowRightIcon, LockClosedIcon } from '@heroicons/vue/24/outline'
import { useTicketStore, type Ticket } from '@/stores/tickets'
import { failureReason, type FailureReason } from '@/utils/requestError'

const props = defineProps<{
  ticket: Ticket
  staff: { id: number; name: string }[]
  loading: boolean
}>()
const saving = defineModel<boolean>('saving', { required: true })
const { t } = useI18n()
const store = useTicketStore()
const dialog = ref<HTMLDialogElement>()
const draft = ref<{
  from: number | null; fromName: string | null
  to: number | null; toName: string | null
} | null>(null)
const reason = ref('')
const failure = ref<FailureReason>()
const action = computed(() => draft.value?.to === null ? 'remove' : draft.value?.from === null ? 'assign' : 'transfer')
const error = computed(() => draft.value && !saving.value && draft.value.from !== props.ticket.assigned_to
  ? 'conflict' : failure.value)

async function chooseAssignee(event: Event) {
  const select = event.target as HTMLSelectElement
  const from = props.ticket.assigned_to
  const to = select.value === '' ? null : Number(select.value)
  if (from === to) return

  // Keep the picker on the confirmed owner while the dialog holds the proposed change.
  draft.value = {
    from, fromName: props.ticket.assignee?.name ?? null,
    to, toName: to === null ? null : select.selectedOptions[0].text,
  }
  select.value = String(from ?? '')
  await nextTick()
  dialog.value?.showModal()
}

function cancel() {
  if (!saving.value) closeDialog()
}

function closeDialog() {
  // The native close event can arrive after the next selection. Clear only this draft, now.
  dialog.value?.close()
  draft.value = null
  reason.value = ''
  failure.value = undefined
}

async function confirm() {
  if (!draft.value || saving.value || error.value === 'conflict') return
  saving.value = true
  failure.value = undefined
  try {
    await store.assignTicket(props.ticket.id, {
      assigned_to: draft.value.to,
      expected_assigned_to: draft.value.from,
      reason: reason.value.trim() || null,
    })
    closeDialog()
  } catch (e) {
    failure.value = failureReason(e)
  } finally {
    saving.value = false
  }
}
</script>
