<template>
  <div v-if="loading" class="p-8 text-center text-gray-400">
    <div class="w-8 h-8 border-4 border-red-600 border-t-transparent rounded-full animate-spin mx-auto mb-2"></div>
    {{ t('common.loading') }}
  </div>
  <LoadError v-else-if="loadError" :reason="loadError" :title="t('feedback.asset')" @retry="load">
    <router-link to="/assets" class="text-gray-600 hover:text-gray-900">{{ t('common.backToAssets') }}</router-link>
  </LoadError>
  <AssetForm v-else :prefill="prefill" />
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import AssetForm from '@/components/assets/AssetForm.vue'
import { useLoad } from '@/composables/useLoad'
import LoadError from '@/components/ui/LoadError.vue'
import { assetApi } from '@/api'
import type { Asset } from '@/stores/assets'

const { t } = useI18n()
const route = useRoute()

// ?from=<id> duplicates an existing asset: its common fields prefill the form.
const fromId = Number(route.query.from) || null
const prefill = ref<Asset | null>(null)
const { loading, loadError, load } = useLoad(() => assetApi.get(fromId!), ({ data }) => { prefill.value = data })
if (fromId) load()
</script>
