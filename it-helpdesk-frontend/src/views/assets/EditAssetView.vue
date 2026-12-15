<template>
  <LoadError v-if="loadError" :reason="loadError" :title="t('feedback.asset')" @retry="load">
    <router-link to="/assets" class="text-gray-600 hover:text-gray-900">{{ t('common.backToAssets') }}</router-link>
  </LoadError>
  <AssetForm v-else-if="asset" :asset="asset" />
  <div v-else class="p-8 text-center text-gray-400">{{ t('common.loading') }}</div>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import AssetForm from '@/components/assets/AssetForm.vue'
import { useLoad } from '@/composables/useLoad'
import LoadError from '@/components/ui/LoadError.vue'
import { useAssetStore, type Asset } from '@/stores/assets'

const { t } = useI18n()
const route = useRoute()
const store = useAssetStore()
const asset = ref<Asset | null>(null)

const { loadError, load } = useLoad(() => store.fetchAsset(Number(route.params.id)), data => { asset.value = data })
onMounted(load)
</script>
