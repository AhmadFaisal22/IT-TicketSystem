<template>
  <component :is="icon" aria-hidden="true" />
</template>

<script setup lang="ts">
import { computed } from 'vue'
import {
  ArrowPathIcon, ChartBarIcon, CircleStackIcon, CloudIcon, ComputerDesktopIcon,
  DevicePhoneMobileIcon, EnvelopeIcon, GlobeAltIcon, InboxArrowDownIcon, KeyIcon,
  PuzzlePieceIcon, QuestionMarkCircleIcon, ShieldCheckIcon, WindowIcon, WrenchScrewdriverIcon,
} from '@heroicons/vue/24/outline'

// One outline icon per ticket category id (see constants/categories.ts).
const icons: Record<string, any> = {
  hardware: ComputerDesktopIcon,
  software: WindowIcon,
  network: GlobeAltIcon,
  access: KeyIcon,
  email: EnvelopeIcon,
  data: CircleStackIcon,
  cloud: CloudIcon,
  security: ShieldCheckIcon,
  system: WrenchScrewdriverIcon,
  service_request: InboxArrowDownIcon,
  change: ArrowPathIcon,
  monitoring: ChartBarIcon,
  mobile: DevicePhoneMobileIcon,
  app_support: PuzzlePieceIcon,
  general: QuestionMarkCircleIcon,
}

const props = defineProps<{ category: string }>()
const icon = computed(() => icons[props.category] || QuestionMarkCircleIcon)
</script>
