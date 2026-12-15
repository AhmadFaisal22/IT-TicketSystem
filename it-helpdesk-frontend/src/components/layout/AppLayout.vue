<template>
  <div class="min-h-screen bg-gray-100 flex">

    <!-- Mobile sidebar overlay -->
    <div v-if="sidebarOpen" @click="sidebarOpen = false"
      class="fixed inset-0 bg-black/50 z-20 lg:hidden"></div>

    <!-- Sidebar -->
    <aside
      class="pw-sidebar w-64 text-gray-600 border-r border-gray-200 flex flex-col fixed h-full z-30 transition-[width,transform] duration-300 ease-in-out"
      :class="[collapsed ? 'lg:w-16' : 'lg:w-64', sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0']">

      <div class="h-16 flex items-center px-4 sm:pl-6 sm:pr-3 border-b border-gray-200"
        :class="collapsed ? 'lg:px-0' : ''">
        <div class="flex items-center justify-between w-full" :class="collapsed ? 'lg:justify-center' : ''">
          <div class="flex flex-col items-start gap-1 overflow-hidden transition-[max-width,opacity,transform] duration-200 ease-out"
            :class="collapsed ? 'lg:max-w-0 lg:opacity-0 lg:-translate-x-1' : 'lg:max-w-48 lg:opacity-100 lg:translate-x-0'">
            <AppLogo class="h-7" />
            <span class="font-semibold text-[11px] dark:text-xs leading-none tracking-wide whitespace-nowrap text-gray-500">IT Ticketing System</span>
          </div>
          <!-- Mobile close -->
          <button @click="sidebarOpen = false"
            class="lg:hidden p-1.5 rounded text-gray-500 hover:text-gray-900 hover:bg-gray-100 transition">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
          </button>
          <!-- Desktop collapse toggle -->
          <button @click="toggleCollapsed" :title="collapsed ? t('nav.expand') : t('nav.collapse')"
            class="hidden lg:flex p-1.5 rounded text-gray-500 hover:text-gray-900 hover:bg-gray-100 transition">
            <svg class="w-5 h-5 transition-transform" :class="collapsed ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7"/>
            </svg>
          </button>
        </div>
      </div>

      <nav class="flex-1 px-3 py-4 space-y-1 overflow-x-hidden overflow-y-auto">
        <router-link v-for="item in navItems" :key="item.name" :to="item.to" :title="t(item.label)"
          class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium transition-[background-color,color,gap] duration-200"
          :class="[navLinkClass(item), collapsed ? 'lg:justify-center lg:gap-0' : '']">
          <component :is="item.icon" class="w-5 h-5 flex-shrink-0" />
          <span :class="[sidebarLabelBase, sidebarLabelClass]">{{ t(item.label) }}</span>
        </router-link>

        <template v-if="auth.isAdmin">
          <div class="h-8 px-3 text-xs font-semibold text-gray-400 uppercase tracking-wider flex items-center"
            :class="collapsed ? 'lg:justify-center lg:px-0' : ''">
            <span :class="[sidebarLabelBase, sidebarLabelClass]">{{ t('nav.admin') }}</span>
          </div>
          <router-link v-for="item in adminItems" :key="item.name" :to="item.to" :title="t(item.label)"
            class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium transition-[background-color,color,gap] duration-200"
            :class="[navLinkClass(item), collapsed ? 'lg:justify-center lg:gap-0' : '']">
            <component :is="item.icon" class="w-5 h-5 flex-shrink-0" />
            <span :class="[sidebarLabelBase, sidebarLabelClass]">{{ t(item.label) }}</span>
          </router-link>

          <!-- Inventory Options: expandable group with three sub-pages -->
          <button @click="inventoryOpen = !inventoryOpen" :title="t('nav.assetOptions')"
            class="w-full flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium transition-[background-color,color] duration-200"
            :class="[inventoryActive ? 'pw-nav-active' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900', collapsed ? 'lg:hidden' : '']">
            <AdjustmentsHorizontalIcon class="w-5 h-5 flex-shrink-0" />
            <span class="flex-1 text-left" :class="[sidebarLabelBase, sidebarLabelClass]">{{ t('nav.assetOptions') }}</span>
            <svg class="w-4 h-4 flex-shrink-0 transition-transform" :class="inventoryOpen ? 'rotate-180' : ''"
              fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
            </svg>
          </button>
          <!-- Collapsed icon rail: link straight to the first sub-page -->
          <router-link :to="inventoryChildren[0].to" :title="t('nav.assetOptions')"
            class="hidden items-center justify-center px-3 py-2 rounded-lg transition-[background-color,color] duration-200"
            :class="[collapsed ? 'lg:flex' : '', inventoryActive ? 'pw-nav-active' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900']">
            <AdjustmentsHorizontalIcon class="w-5 h-5 flex-shrink-0" />
          </router-link>
          <!-- Sub-pages -->
          <div v-if="inventoryOpen" class="mt-1 space-y-1" :class="collapsed ? 'lg:hidden' : ''">
            <router-link v-for="child in inventoryChildren" :key="child.name" :to="child.to"
              class="flex items-center pl-11 pr-3 py-2 rounded-lg text-sm transition-[background-color,color] duration-200"
              :class="navLinkClass(child)">
              {{ t(child.label) }}
            </router-link>
          </div>
        </template>
      </nav>

      <!-- User section -->
      <div class="px-3 py-4 border-t border-gray-200">
        <div class="flex items-center gap-3 px-3 mb-3" :class="collapsed ? 'lg:justify-center lg:px-0 lg:mb-2' : ''">
          <img v-if="auth.user?.avatar" :src="auth.user.avatar" class="w-8 h-8 rounded-full flex-shrink-0" />
          <div v-else class="w-8 h-8 rounded-full bg-brand-50 text-brand-700 flex items-center justify-center text-xs font-semibold flex-shrink-0">
            {{ auth.user?.name?.[0]?.toUpperCase() }}
          </div>
          <div class="flex-1 min-w-0" :class="collapsed ? 'lg:hidden' : ''">
            <p class="text-sm font-medium text-gray-900 truncate">{{ auth.user?.name }}</p>
            <p class="text-xs text-gray-500">{{ roleLabel }}</p>
          </div>
        </div>

        <!-- Expanded controls (mobile always, desktop when not collapsed) -->
        <div class="flex items-center justify-between px-3" :class="collapsed ? 'lg:hidden' : ''">
          <div class="flex items-center gap-3 text-xs">
            <ThemeToggle />
            <div class="flex gap-2">
              <button @click="setLocale('en')"
                :class="currentLocale === 'en' ? 'text-brand-700 font-semibold' : 'text-gray-500 hover:text-gray-700'">EN</button>
              <span class="text-gray-300">|</span>
              <button @click="setLocale('zh')"
                :class="currentLocale === 'zh' ? 'text-brand-700 font-semibold' : 'text-gray-500 hover:text-gray-700'">中文</button>
            </div>
          </div>
          <button @click="handleLogout" class="text-gray-500 hover:text-gray-900 text-xs">{{ t('nav.logout') }}</button>
        </div>

        <!-- Collapsed controls (desktop icon-only) -->
        <div class="hidden flex-col items-center gap-3" :class="collapsed ? 'lg:flex' : ''">
          <ThemeToggle />
          <button @click="handleLogout" :title="t('nav.logout')"
            class="p-1.5 rounded text-gray-500 hover:text-gray-900 hover:bg-gray-100 transition">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
            </svg>
          </button>
        </div>
      </div>
    </aside>

    <!-- Main content -->
    <div class="min-w-0 flex-1 flex flex-col min-h-screen transition-[margin-left] duration-300 ease-in-out"
      :class="collapsed ? 'lg:ml-16' : 'lg:ml-64'">

      <!-- Top bar -->
      <header class="pw-topbar border-b border-gray-200 px-4 sm:px-6 h-16 flex items-center justify-between sticky top-0 z-10">
        <div class="flex items-center gap-3">
          <!-- Hamburger (mobile only) -->
          <button @click="sidebarOpen = true"
            class="lg:hidden -ml-1 p-2 rounded-lg text-gray-500 hover:bg-gray-100 transition">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
            </svg>
          </button>
          <h1 class="text-base sm:text-lg font-semibold tracking-tight text-gray-900 truncate">{{ pageTitle }}</h1>
        </div>
        <div class="flex items-center gap-2 sm:gap-4 flex-shrink-0">
          <NotificationBell />
          <router-link to="/tickets/create"
            class="bg-red-600 text-white px-3 sm:px-4 py-2 rounded-lg text-sm font-medium hover:bg-red-700 transition flex items-center">
            <span class="hidden sm:inline">+ {{ t('ticket.actions.create') }}</span>
            <span class="sm:hidden text-xl font-bold leading-none">+</span>
          </router-link>
        </div>
      </header>

      <!-- Page content -->
      <main class="flex-1 p-4 sm:p-6">
        <router-view :key="$route.params.id as string" />
      </main>
    </div>
  </div>
</template>

<script setup lang="ts">
import AppLogo from '@/components/ui/AppLogo.vue'
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { useEventListener } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import {
  AdjustmentsHorizontalIcon, BuildingOffice2Icon, ClipboardDocumentCheckIcon, ClockIcon,
  ComputerDesktopIcon, DocumentArrowDownIcon, ShieldCheckIcon, Squares2X2Icon, TicketIcon, UsersIcon,
} from '@heroicons/vue/24/outline'
import { sessionChangeKey, useAuthStore } from '@/stores/auth'
import { sessionDeadline } from '@/utils/sessionActivity'
import { useNotificationStore } from '@/stores/notifications'
import NotificationBell from '@/components/ui/NotificationBell.vue'
import ThemeToggle from '@/components/ui/ThemeToggle.vue'

const { t, locale } = useI18n()
const route = useRoute()
const auth = useAuthStore()
const notifStore = useNotificationStore()

const sidebarOpen = ref(false)
// Desktop-only: collapse the sidebar to an icon rail. Persisted across reloads.
const collapsed = ref(localStorage.getItem('sidebarCollapsed') === '1')
const currentLocale = computed(() => locale.value)
const sidebarLabelBase = 'inline-block overflow-hidden whitespace-nowrap transition-[max-width,opacity,transform] duration-200 ease-out'
const sidebarLabelClass = computed(() =>
  collapsed.value
    ? 'lg:max-w-0 lg:opacity-0 lg:-translate-x-1'
    : 'lg:max-w-44 lg:opacity-100 lg:translate-x-0'
)

function toggleCollapsed() {
  collapsed.value = !collapsed.value
  localStorage.setItem('sidebarCollapsed', collapsed.value ? '1' : '0')
}

watch(() => route.name, () => {
  sidebarOpen.value = false
  if (inventoryActive.value) inventoryOpen.value = true
})

type NavItem = { name: string; to: string; label: string; icon?: any; prefix?: string }

function isNavActive(item: NavItem) {
  return route.name === item.name || String(route.name).startsWith(item.prefix || item.name)
}

function navLinkClass(item: NavItem) {
  return isNavActive(item)
    ? 'pw-nav-active'
    : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900'
}

const navItems = computed((): NavItem[] => {
  // Dashboard shows IT-only KPIs/charts, so regular users don't see the link
  // (the route itself redirects them to Tickets anyway).
  const items: NavItem[] = [
    { name: 'tickets', to: '/tickets', label: 'nav.tickets', icon: TicketIcon, prefix: 'ticket' },
  ]
  if (auth.isItStaff) {
    items.unshift(
      { name: 'dashboard', to: '/', label: 'nav.dashboard', icon: Squares2X2Icon },
      { name: 'my-tasks', to: '/my-tasks', label: 'nav.myTasks', icon: ClipboardDocumentCheckIcon, prefix: 'my-task' }
    )
    items.push({ name: 'assets', to: '/assets', label: 'nav.assets', icon: ComputerDesktopIcon, prefix: 'asset' })
  }
  return items
})

const adminItems = computed((): NavItem[] => {
  const items: NavItem[] = [
    { name: 'admin-departments', to: '/admin/departments', label: 'nav.departments', icon: BuildingOffice2Icon },
    { name: 'admin-sla', to: '/admin/sla', label: 'nav.sla', icon: ClockIcon },
  ]
  if (auth.isAdmin) {
    items.unshift({ name: 'admin-users', to: '/admin/users', label: 'nav.users', icon: UsersIcon })
    items.push({ name: 'admin-resources', to: '/admin/resources', label: 'nav.resources', icon: DocumentArrowDownIcon })
    items.push({ name: 'admin-security-logs', to: '/admin/security-logs', label: 'nav.securityLogs', icon: ShieldCheckIcon })
  }
  return items
})

// "Inventory Options" is an expandable group (admin only) with three sub-pages.
const inventoryChildren: NavItem[] = [
  { name: 'admin-inventory-categories', to: '/admin/inventory/categories', label: 'admin.assetOptions.categories' },
  { name: 'admin-inventory-locations', to: '/admin/inventory/locations', label: 'admin.assetOptions.locations' },
  { name: 'admin-inventory-manufacturers', to: '/admin/inventory/manufacturers', label: 'admin.manufacturers.title' },
]
const inventoryActive = computed(() => inventoryChildren.some(c => c.name === route.name))
const inventoryOpen = ref(inventoryActive.value)

const roleLabel = computed(() => {
  const map: Record<string, string> = { admin: 'Administrator', it_staff: 'IT Staff', user: 'User' }
  return map[auth.user?.role || 'user']
})

const pageTitle = computed(() => {
  const map: Record<string, string> = {
    dashboard: t('nav.dashboard'),
    tickets: t('nav.tickets'),
    'my-tasks': t('nav.myTasks'),
    'ticket-create': t('ticket.actions.create'),
    'ticket-edit': t('ticket.actions.edit'),
    'ticket-detail': `${t('ticket.ticketNumber')}`,
    assets: t('nav.assets'),
    'asset-create': t('asset.actions.create'),
    'asset-edit': t('asset.actions.edit'),
    'asset-detail': t('asset.title'),
    'admin-users': t('admin.users.title'),
    'admin-departments': t('admin.departments.title'),
    'admin-sla': t('admin.sla.title'),
    'admin-resources': t('admin.resources.title'),
    'admin-security-logs': t('nav.securityLogs'),
    'admin-inventory-categories': t('admin.assetOptions.categories'),
    'admin-inventory-locations': t('admin.assetOptions.locations'),
    'admin-inventory-manufacturers': t('admin.manufacturers.title'),
  }
  return map[String(route.name)] || ''
})

async function setLocale(l: string) {
  locale.value = l
  await auth.changeLocale(l)
}

const loggingOut = ref(false)
let idleTimer: ReturnType<typeof setTimeout> | undefined
function scheduleExpiry() {
  clearTimeout(idleTimer)
  if (!sessionDeadline.value || loggingOut.value) return
  const remaining = sessionDeadline.value - Date.now()
  if (remaining <= 0) window.location.replace('/login')
  else idleTimer = setTimeout(scheduleExpiry, Math.min(remaining, 2_147_483_647))
}
watch(sessionDeadline, scheduleExpiry, { immediate: true })
useEventListener(document, 'visibilitychange', scheduleExpiry)
onUnmounted(() => clearTimeout(idleTimer))

// Discard the previous account's data on logout in another tab, including
// when a suspended page is restored from the browser's history cache.
const initialSession = localStorage.getItem(sessionChangeKey)
function checkSession() {
  const current = localStorage.getItem(sessionChangeKey)
  if (loggingOut.value || initialSession === current) return
  window.location.replace(current?.startsWith('in-') ? '/' : '/login')
}
useEventListener(window, 'storage', checkSession)
useEventListener(window, 'pageshow', event => {
  if (event.persisted) window.location.reload()
})

async function handleLogout() {
  if (loggingOut.value) return
  loggingOut.value = true
  await auth.logout()
  // Discard all cached ticket and notification data before another sign-in.
  window.location.replace('/login')
}

onMounted(() => {
  if (auth.isAuthenticated) {
    return notifStore.fetchUnreadCount()
  }
})
</script>
