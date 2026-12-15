<template>
  <div class="max-w-2xl mx-auto">

    <div v-if="loadingTicket" class="flex items-center justify-center py-20 text-gray-400">
      <div class="w-8 h-8 border-4 border-red-600 border-t-transparent rounded-full animate-spin mr-3"></div>
      {{ t('common.loading') }}
    </div>

    <LoadError v-else-if="loadError" :reason="loadError" :title="t('feedback.ticket')" @retry="loadTicket" />
    <div v-else class="bg-white rounded-card shadow-soft border border-gray-100 p-4 sm:p-6">
      <h2 class="text-lg font-semibold text-gray-800 mb-1">{{ t('ticket.actions.edit') }}</h2>
      <p class="text-sm text-gray-400 font-mono mb-6">{{ ticketNumber }}</p>

      <form @submit.prevent="submit" class="space-y-5">

        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">{{ t('ticket.title') }} *</label>
          <input v-model="form.title" required :placeholder="t('ticket.title')"
            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-500" />
        </div>

        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">{{ t('ticket.description') }} *</label>
          <textarea v-model="form.description" required rows="5" :placeholder="t('ticket.description')"
            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none" />
        </div>

        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">{{ t('ticket.priority') }} *</label>
          <select v-model="form.priority" required
            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-500">
            <option value="low">{{ t('ticket.low') }}</option>
            <option value="medium">{{ t('ticket.medium') }}</option>
            <option value="high">{{ t('ticket.high') }}</option>
            <option value="critical">{{ t('ticket.critical') }}</option>
          </select>
        </div>

        <CategoryPicker v-model:category="form.category" v-model:subcategory="form.subcategory" />

        <div v-if="error" class="p-3 bg-red-50 border border-red-200 text-red-600 rounded-lg text-sm">
          {{ error }}
        </div>

        <div class="flex flex-col-reverse sm:flex-row justify-end gap-3 pt-2">
          <router-link :to="`/tickets/${ticketId}`"
            class="px-4 py-2 border border-gray-300 rounded-lg text-sm text-gray-700 hover:bg-gray-50 transition text-center">
            {{ t('common.cancel') }}
          </router-link>
          <button type="submit" :disabled="loading"
            class="px-6 py-2 bg-red-600 text-white rounded-lg text-sm font-medium hover:bg-red-700 transition disabled:opacity-50">
            {{ loading ? t('common.loading') : t('common.save') }}
          </button>
        </div>
      </form>
    </div>

  </div>
</template>

<script setup lang="ts">
import { ref, reactive, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { formError } from '@/utils/requestError'
import { useRoute, useRouter } from 'vue-router'
import { ticketApi } from '@/api'
import { useAuthStore } from '@/stores/auth'
import CategoryPicker from '@/components/tickets/CategoryPicker.vue'
import { useLoad } from '@/composables/useLoad'
import LoadError from '@/components/ui/LoadError.vue'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const ticketId = Number(route.params.id)
const loading = ref(false)
const error = ref('')
const ticketNumber = ref('')
const version = ref(0)

const form = reactive({
  title: '',
  description: '',
  priority: 'medium',
  category: '',
  subcategory: ''
})

const { loading: loadingTicket, loadError, load: loadTicket } = useLoad(() => ticketApi.get(ticketId), ({ data }) => {
  const canEdit = auth.isItStaff || data.status === 'open'
  if (!canEdit) {
    router.replace(`/tickets/${ticketId}`)
    return
  }
  ticketNumber.value = data.ticket_number
  version.value = data.version
  form.title = data.title
  form.description = data.description
  form.priority = data.priority
  form.category = data.category ?? ''
  form.subcategory = data.subcategory ?? ''
})

async function submit() {
  loading.value = true
  error.value = ''
  try {
    await ticketApi.update(ticketId, {
      version: version.value,
      title: form.title,
      description: form.description,
      priority: form.priority,
      category: form.category || null,
      subcategory: form.subcategory || null,
    })
    router.push(`/tickets/${ticketId}`)
  } catch (e) {
    error.value = formError(e, t)
  } finally {
    loading.value = false
  }
}

onMounted(loadTicket)
</script>
