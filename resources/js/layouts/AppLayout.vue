<template>
  <!-- Mobile sidebar backdrop -->
  <div v-if="mobileMenuOpen"
    class="fixed inset-0 bg-black/50 z-30 md:hidden"
    @click="mobileMenuOpen = false"></div>

  <div class="flex h-screen overflow-hidden bg-slate-100 dark:bg-slate-900">
    <!-- Sidebar — desktop: inline; mobile: fixed drawer -->
    <aside
      :class="[
        sidebarHidden ? 'w-0 overflow-hidden' : collapsed ? 'w-16' : 'w-[232px]',
        'hidden md:block'
      ]"
      class="shrink-0 relative z-20 transition-all duration-200"
      @mouseenter="sidebarHovered = true"
      @mouseleave="sidebarHovered = false">

      <!-- Inner panel: inline when expanded, absolute overlay when collapsed+hovered -->
      <div class="bg-gray-900 dark:bg-black text-white flex flex-col h-full transition-all duration-200"
        :class="collapsed && sidebarHovered
          ? 'absolute top-0 left-0 w-[232px] shadow-2xl z-50'
          : 'w-full'">

        <!-- Logo -->
        <div class="flex items-center gap-3 px-3 py-5 border-b border-gray-800 min-h-[72px]">
          <img v-if="restaurant.logo_url" :src="restaurant.logo_url" alt="Restaurant logo" class="w-10 h-10 rounded-lg object-cover border border-gray-700 shrink-0" />
          <span v-else class="text-2xl shrink-0">🍻</span>
          <div v-if="isExpanded" class="overflow-hidden">
            <p class="font-bold text-gold-400 text-base leading-tight truncate">{{ restaurant.name }}</p>
            <p class="text-sm text-gray-400">POS & Inventory System</p>
          </div>
        </div>

        <!-- New Bill button -->
        <div class="px-2 py-3 border-b border-gray-800">
          <router-link to="/sales/new"
            class="flex items-center justify-center gap-2 w-full py-2.5 rounded-xl font-bold text-sm text-white transition-all hover:brightness-110 active:scale-95"
            style="background: linear-gradient(135deg, #a855f7, #7c3aed); box-shadow: 0 4px 14px rgba(168,85,247,0.4)">
            <PlusCircleIcon class="w-5 h-5 shrink-0" />
            <span v-if="isExpanded">New Bill</span>
          </router-link>
        </div>

        <!-- Nav -->
        <nav class="flex-1 py-4 overflow-y-auto overflow-x-hidden" style="scrollbar-width:thin; scrollbar-color:#f59e0b #1f2937">
          <div v-if="isExpanded" class="px-4 mb-2 text-sm font-semibold text-gray-500 uppercase tracking-wider">Main</div>
          <router-link v-for="item in navItems" :key="item.to" :to="item.to"
            :class="[
              'flex items-center py-2.5 mx-2 rounded-lg text-base transition-colors',
              !isExpanded ? 'justify-center px-0' : 'gap-3 px-4',
              isNavActive(item.to) ? 'text-white shadow-md' : 'text-gray-300 hover:bg-gray-800 hover:text-white'
            ]"
            :style="isNavActive(item.to) ? 'background: linear-gradient(135deg,#f59e0b,#ea580c)' : ''">
            <component :is="item.icon" class="w-5 h-5 shrink-0 opacity-90" />
            <span v-if="isExpanded">{{ item.label }}</span>
          </router-link>

          <!-- Hotel section -->
          <template v-if="hotelNavItems.length > 0">
            <div v-if="isExpanded" class="px-4 mt-4 mb-2 text-sm font-semibold text-gray-500 uppercase tracking-wider">Hotel</div>
            <div v-else class="my-3 mx-3 border-t border-gray-700"></div>
            <router-link v-for="item in hotelNavItems" :key="item.to" :to="item.to"
              :class="[
                'flex items-center py-2.5 mx-2 rounded-lg text-base transition-colors',
                !isExpanded ? 'justify-center px-0' : 'gap-3 px-4',
                isNavActive(item.to) ? 'text-white shadow-md' : 'text-gray-300 hover:bg-gray-800 hover:text-white'
              ]"
              :style="isNavActive(item.to) ? 'background: linear-gradient(135deg,#f59e0b,#ea580c)' : ''">
              <component :is="item.icon" class="w-5 h-5 shrink-0 opacity-90" />
              <span v-if="isExpanded">{{ item.label }}</span>
            </router-link>
          </template>

          <!-- Admin / feature section -->
          <template v-if="adminNavItems.length > 0">
            <div v-if="isExpanded" class="px-4 mt-4 mb-2 text-sm font-semibold text-gray-500 uppercase tracking-wider">Admin</div>
            <div v-else class="my-3 mx-3 border-t border-gray-700"></div>
            <router-link v-for="item in adminNavItems" :key="item.to" :to="item.to"
              :class="[
                'flex items-center py-2.5 mx-2 rounded-lg text-base transition-colors',
                !isExpanded ? 'justify-center px-0' : 'gap-3 px-4',
                isNavActive(item.to) ? 'text-white shadow-md' : 'text-gray-300 hover:bg-gray-800 hover:text-white'
              ]"
              :style="isNavActive(item.to) ? 'background: linear-gradient(135deg,#f59e0b,#ea580c)' : ''">
              <component :is="item.icon" class="w-5 h-5 shrink-0 opacity-90" />
              <span v-if="isExpanded">{{ item.label }}</span>
            </router-link>
          </template>
        </nav>

        <!-- Collapse toggle -->
        <div class="px-2 py-3 border-t border-gray-800">
          <button @click="toggleCollapse"
            :title="collapsed ? 'Expand sidebar' : 'Collapse sidebar (hover to peek)'"
            class="w-full flex items-center justify-center gap-2 py-1.5 rounded-lg text-gray-400 hover:text-white hover:bg-gray-700 transition-colors text-sm">
            <ChevronDoubleLeftIcon v-if="isExpanded" class="w-4 h-4" />
            <ChevronDoubleRightIcon v-else class="w-4 h-4" />
            <span v-if="isExpanded">Collapse</span>
          </button>
        </div>
      </div>
    </aside>

    <!-- Mobile sidebar drawer -->
    <aside class="fixed inset-y-0 left-0 z-40 w-[232px] md:hidden transition-transform duration-200"
      :class="mobileMenuOpen ? 'translate-x-0' : '-translate-x-full'">
      <div class="bg-gray-900 dark:bg-black text-white flex flex-col h-full">
        <!-- Logo -->
        <div class="flex items-center gap-3 px-3 py-5 border-b border-gray-800 min-h-[72px]">
          <img v-if="restaurant.logo_url" :src="restaurant.logo_url" alt="Restaurant logo" class="w-10 h-10 rounded-lg object-cover border border-gray-700 shrink-0" />
          <span v-else class="text-2xl shrink-0">🍻</span>
          <div class="overflow-hidden">
            <p class="font-bold text-gold-400 text-base leading-tight truncate">{{ restaurant.name }}</p>
            <p class="text-sm text-gray-400">POS & Inventory System</p>
          </div>
          <button @click="mobileMenuOpen = false" class="ml-auto text-gray-400 hover:text-white p-1">
            <XMarkIcon class="w-5 h-5" />
          </button>
        </div>
        <!-- New Bill button -->
        <div class="px-2 py-3 border-b border-gray-800">
          <router-link to="/sales/new" @click="mobileMenuOpen = false"
            class="flex items-center justify-center gap-2 w-full py-2.5 rounded-xl font-bold text-sm text-white transition-all hover:brightness-110 active:scale-95"
            style="background: linear-gradient(135deg, #a855f7, #7c3aed); box-shadow: 0 4px 14px rgba(168,85,247,0.4)">
            <PlusCircleIcon class="w-5 h-5 shrink-0" />
            New Bill
          </router-link>
        </div>
        <!-- Nav -->
        <nav class="flex-1 py-4 overflow-y-auto overflow-x-hidden" style="scrollbar-width:thin; scrollbar-color:#f59e0b #1f2937">
          <div class="px-4 mb-2 text-sm font-semibold text-gray-500 uppercase tracking-wider">Main</div>
          <router-link v-for="item in navItems" :key="item.to + '-m'" :to="item.to" @click="mobileMenuOpen = false"
            :class="['flex items-center gap-3 px-4 py-2.5 mx-2 rounded-lg text-base transition-colors',
              isNavActive(item.to) ? 'text-white shadow-md' : 'text-gray-300 hover:bg-gray-800 hover:text-white']"
            :style="isNavActive(item.to) ? 'background: linear-gradient(135deg,#f59e0b,#ea580c)' : ''">
            <component :is="item.icon" class="w-5 h-5 shrink-0 opacity-90" />
            {{ item.label }}
          </router-link>
          <template v-if="hotelNavItems.length > 0">
            <div class="px-4 mt-4 mb-2 text-sm font-semibold text-gray-500 uppercase tracking-wider">Hotel</div>
            <router-link v-for="item in hotelNavItems" :key="item.to + '-mh'" :to="item.to" @click="mobileMenuOpen = false"
              :class="['flex items-center gap-3 px-4 py-2.5 mx-2 rounded-lg text-base transition-colors',
                isNavActive(item.to) ? 'text-white shadow-md' : 'text-gray-300 hover:bg-gray-800 hover:text-white']"
              :style="isNavActive(item.to) ? 'background: linear-gradient(135deg,#f59e0b,#ea580c)' : ''">
              <component :is="item.icon" class="w-5 h-5 shrink-0 opacity-90" />
              {{ item.label }}
            </router-link>
          </template>
          <template v-if="adminNavItems.length > 0">
            <div class="px-4 mt-4 mb-2 text-sm font-semibold text-gray-500 uppercase tracking-wider">Admin</div>
            <router-link v-for="item in adminNavItems" :key="item.to + '-ma'" :to="item.to" @click="mobileMenuOpen = false"
              :class="['flex items-center gap-3 px-4 py-2.5 mx-2 rounded-lg text-base transition-colors',
                isNavActive(item.to) ? 'text-white shadow-md' : 'text-gray-300 hover:bg-gray-800 hover:text-white']"
              :style="isNavActive(item.to) ? 'background: linear-gradient(135deg,#f59e0b,#ea580c)' : ''">
              <component :is="item.icon" class="w-5 h-5 shrink-0 opacity-90" />
              {{ item.label }}
            </router-link>
          </template>
        </nav>
      </div>
    </aside>

    <!-- Main area -->
    <div class="flex-1 flex flex-col min-h-0 min-w-0">
      <!-- Top bar -->
      <header class="relative bg-white dark:bg-slate-800 border-b border-gray-200 dark:border-slate-700 px-3 md:px-6 py-2 md:py-3 flex items-center gap-2">
        <!-- Hamburger (mobile only) -->
        <button @click="mobileMenuOpen = true"
          class="md:hidden inline-flex items-center justify-center w-9 h-9 rounded-lg border border-gray-200 text-gray-500 hover:text-gray-700 hover:bg-gray-50 transition-colors shrink-0">
          <Bars3Icon class="w-5 h-5" />
        </button>

        <!-- LEFT: home/title -->
        <div class="flex items-center gap-2 flex-1 min-w-0">
          <router-link v-if="sidebarHidden" to="/" title="Dashboard"
            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-white text-xs font-semibold transition-colors shrink-0">
            <HomeIcon class="w-4 h-4" />
            <span class="hidden sm:inline">Home</span>
          </router-link>
          <h1 class="text-sm md:text-lg font-semibold text-gray-800 dark:text-slate-100 truncate">{{ pageTitle }}</h1>
          <button @click="toggleSidebarHidden"
            class="hidden md:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-200 dark:border-slate-600 text-xs font-medium text-gray-500 dark:text-slate-400 hover:text-gray-700 dark:hover:text-slate-100 hover:bg-gray-50 dark:hover:bg-slate-700 transition-colors shrink-0">
            <ArrowsPointingOutIcon v-if="!sidebarHidden" class="w-3.5 h-3.5" />
            <ArrowsPointingInIcon v-else class="w-3.5 h-3.5" />
            {{ sidebarHidden ? 'Exit Full Screen' : 'Full Screen' }}
          </button>
          <button @click="location.reload()"
            class="hidden md:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-200 dark:border-slate-600 text-xs font-medium text-gray-500 dark:text-slate-400 hover:text-gray-700 dark:hover:text-slate-100 hover:bg-gray-50 dark:hover:bg-slate-700 transition-colors shrink-0">
            <ArrowPathIcon class="w-3.5 h-3.5" />
            Refresh
          </button>
        </div>

        <!-- CENTER: page-specific content — absolutely centred so it stays mid-screen -->
        <div id="navbar-center" class="absolute left-1/2 -translate-x-1/2 flex items-center justify-center pointer-events-none [&>*]:pointer-events-auto"></div>

        <!-- RIGHT: shift, user, logout -->
        <div class="flex items-center gap-1.5 md:gap-3 text-sm text-gray-500 shrink-0">
          <button v-if="auth.user?.role === 'cashier'" @click="openShiftModal"
            :class="currentShift
              ? 'bg-green-50 text-green-700 border-green-200 hover:bg-green-100'
              : 'bg-red-50 text-red-600 border-red-200 hover:bg-red-100'"
            class="inline-flex items-center gap-1.5 px-2 md:px-3 py-1.5 rounded-lg border text-xs font-semibold transition-colors">
            <span :class="currentShift ? 'bg-green-500 animate-pulse' : 'bg-red-500'" class="w-2 h-2 rounded-full shrink-0"></span>
            <span class="hidden sm:inline" v-if="currentShift">
              Shift · {{ new Date(currentShift.opened_at).toLocaleTimeString('en-LK', { hour: '2-digit', minute: '2-digit' }) }}
            </span>
            <span class="hidden sm:inline" v-else>No Shift</span>
          </button>
          <button v-if="currentShift && auth.user?.role === 'cashier'" @click="showCashOutModal = true"
            class="inline-flex items-center gap-1.5 px-2 md:px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors bg-orange-50 text-orange-700 border border-orange-200 hover:bg-orange-100 dark:bg-orange-500 dark:text-white dark:border-orange-500 dark:hover:bg-orange-400">
            <BanknotesIcon class="w-3.5 h-3.5" />
            <span class="hidden sm:inline">Cash Out</span>
          </button>
          <!-- Dark mode toggle -->
          <button @click="ui.toggleDarkMode()"
            :title="ui.darkMode ? 'Switch to light mode' : 'Switch to dark mode'"
            class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-gray-200 dark:border-slate-600 text-gray-500 dark:text-slate-400 hover:text-gray-700 dark:hover:text-slate-100 hover:bg-gray-50 dark:hover:bg-slate-700 transition-colors shrink-0">
            <SunIcon v-if="ui.darkMode" class="w-4 h-4" />
            <MoonIcon v-else class="w-4 h-4" />
          </button>
          <button @click="showGuide = true"
            class="hidden sm:inline-flex items-center gap-1.5 px-2 md:px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-100 dark:bg-amber-500 dark:text-white dark:border-amber-500 dark:hover:bg-amber-400">
            <span class="w-4 h-4 rounded-full bg-amber-500 text-white flex items-center justify-center text-[10px] font-bold leading-none">?</span>
            <span class="hidden md:inline">Getting Started</span>
          </button>
          <!-- User info + logout -->
          <div class="flex items-center gap-1.5 pl-2 md:pl-3 border-l border-gray-200">
            <div class="w-8 h-8 rounded-full flex items-center justify-center text-white text-sm font-bold shrink-0"
                 style="background: linear-gradient(135deg,#f59e0b,#ea580c)">
              {{ auth.user?.name?.charAt(0) }}
            </div>
            <div class="hidden xl:block leading-tight">
              <p class="text-xs font-semibold text-gray-800">{{ auth.user?.name }}</p>
              <p class="text-[10px] text-gray-400">{{ auth.user?.email }}</p>
            </div>
            <button @click="doLogout"
              class="inline-flex items-center gap-1.5 px-2 md:px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors bg-red-50 text-red-600 border border-red-200 hover:bg-red-100 dark:bg-red-600 dark:text-white dark:border-red-600 dark:hover:bg-red-500">
              <ArrowRightOnRectangleIcon class="w-3.5 h-3.5" />
              <span class="hidden sm:inline">Logout</span>
            </button>
          </div>
        </div>
      </header>

  

      <!-- Server offline alert -->
      <div v-if="!serverOnline"
        class="no-print flex items-center justify-center gap-2 px-4 py-2 bg-orange-600 text-white text-xs font-semibold shrink-0 animate-pulse">
        <span class="w-2 h-2 rounded-full bg-white shrink-0"></span>
        <span>Server unreachable — check your connection. Data may not save correctly.</span>
      </div>

      <!-- Page -->
      <main :class="route.name === 'sales.new' ? 'flex-1 overflow-hidden' : 'flex-1 overflow-x-hidden overflow-y-auto p-3 md:p-6'"
            class="text-[15px]">
        <router-view />
      </main>
    </div>
  </div>

  <GettingStarted v-model="showGuide" />
  <ShiftModal v-if="showShiftModal" :current-shift="currentShift" :required="shiftRequired || shiftStale" :stale="shiftStale" @close="ui.closeShiftModal()" @shifted="onShifted" />
  <CashOutModal v-if="showCashOutModal" @close="showCashOutModal = false" @saved="showCashOutModal = false" />
  <KotPrintLayer />
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import axios from 'axios'
import GettingStarted from '@/components/GettingStarted.vue'
import ShiftModal from '@/components/ShiftModal.vue'
import CashOutModal from '@/components/CashOutModal.vue'
import KotPrintLayer from '@/components/KotPrintLayer.vue'
import {
  HomeIcon, CubeIcon, TagIcon, UsersIcon,
  TruckIcon, ShoppingCartIcon, ArchiveBoxIcon,
  ArrowRightOnRectangleIcon, SparklesIcon,
  UserGroupIcon, ClipboardDocumentCheckIcon,
  ClipboardDocumentListIcon, CurrencyDollarIcon, FireIcon,
  TableCellsIcon, ChartBarIcon, Cog6ToothIcon, BanknotesIcon,
  ChevronDoubleLeftIcon, ChevronDoubleRightIcon, PlusCircleIcon,
  ArrowsPointingOutIcon, ArrowsPointingInIcon, ArrowPathIcon,
  BuildingOfficeIcon, CalendarDaysIcon,
  ClockIcon, DocumentChartBarIcon, CalendarIcon,
  ReceiptPercentIcon, BeakerIcon, ScaleIcon,
  PresentationChartLineIcon, DocumentTextIcon,
  ArrowUturnLeftIcon, WalletIcon, Squares2X2Icon,
  Bars3Icon, XMarkIcon, MoonIcon, SunIcon,
} from '@heroicons/vue/24/outline'

const auth      = useAuthStore()
const ui        = useUiStore()
const router    = useRouter()
const route     = useRoute()
const showGuide      = ref(false)
const showShiftModal  = computed({
  get: () => ui.shiftModalOpen,
  set: (v) => v ? ui.openShiftModal() : ui.closeShiftModal(),
})
const shiftRequired   = ref(false)
const shiftStale      = ref(false)
const showCashOutModal = ref(false)
const currentShift    = ref(null)
const restaurant = ref({ name: 'Liquor Shop + Bar', logo_url: '', address: '', enabled_product_types: ['food', 'other'] })

const collapsed = ref(localStorage.getItem('sidebar_collapsed') === 'true')
const sidebarHidden = ref(false)
const sidebarHovered = ref(false)
const mobileMenuOpen = ref(false)
const isExpanded = computed(() => !collapsed.value || sidebarHovered.value)

const showMaintenanceAlert = new Date() <= new Date('2026-07-22')

const serverOnline = ref(true)
let healthInterval = null

async function checkHealth() {
  try {
    await axios.get('/api/health', { timeout: 60000 })
    serverOnline.value = true
  } catch {
    serverOnline.value = false
  }
}

watch(() => route.name, (name) => {
  mobileMenuOpen.value = false
  if (name === 'sales.new') {
    collapsed.value = true
  } else {
    collapsed.value = false
    localStorage.setItem('sidebar_collapsed', 'false')
  }
}, { immediate: true })

function toggleCollapse() {
  collapsed.value = !collapsed.value
  localStorage.setItem('sidebar_collapsed', collapsed.value)
}

function toggleSidebarHidden() {
  sidebarHidden.value = !sidebarHidden.value
}

const allNavItems = [
  { to: '/',                 label: 'Dashboard',       icon: HomeIcon,                    feature: 'dashboard' },
  { to: '/products',         label: 'Products',        icon: CubeIcon,                    feature: 'products' },
  { to: '/categories',       label: 'Menu Categories', icon: TagIcon,                     feature: 'menu_categories' },
  { to: '/customers',        label: 'Guests',          icon: UsersIcon,                   feature: 'guests' },
  { to: '/tables',           label: 'Tables',          icon: TableCellsIcon,              feature: 'tables' },
  { to: '/floor-plan',       label: 'Floor Plan',      icon: Squares2X2Icon,              feature: 'floor_plan' },
  { to: '/kitchen',          label: 'Kitchen Display', icon: FireIcon,                    feature: 'kitchen_orders' },
  { to: '/kitchen-stock',    label: 'Kitchen Stock',   icon: BeakerIcon,                  feature: 'ingredients' },
  { to: '/suppliers',        label: 'Suppliers',       icon: TruckIcon,                   feature: 'suppliers' },
  { to: '/sales',            label: 'Invoices',     icon: ShoppingCartIcon,            feature: 'pos_billing' },
  { to: '/open-bottles',     label: 'Open Bottles',    icon: BeakerIcon,                  feature: 'open_bottles' },
  { to: '/my-shift-summary', label: 'My Shift',        icon: ClockIcon,                   feature: 'my_shift' },
  { to: '/reports',          label: 'Reports',         icon: PresentationChartLineIcon,   feature: 'reports' },
  { to: '/daily-report',     label: 'Daily Report',    icon: CalendarIcon,                feature: 'daily_report' },
  { to: '/purchases',        label: 'Purchase Orders', icon: ClipboardDocumentCheckIcon,  feature: 'purchases' },
]

const allAdminNavItems = [
  { to: '/price-matrix',     label: 'Price Matrix',    icon: ScaleIcon,                   feature: 'price_matrix' },
  { to: '/opening-balance',  label: 'Opening Balance', icon: WalletIcon,                  feature: 'opening_balance' },
  { to: '/grn',              label: 'GRN',             icon: ArchiveBoxIcon,              feature: 'grn' },
  { to: '/supplier-returns', label: 'Supplier Returns',icon: ArrowUturnLeftIcon,          feature: 'supplier_returns' },
  { to: '/bottle-deposits',  label: 'Bottle Deposits', icon: CurrencyDollarIcon,          feature: 'bottle_deposits' },
  { to: '/finance',          label: 'Finance',         icon: BanknotesIcon,               feature: 'finance' },
  { to: '/shift-summary',    label: 'Shift Summary',   icon: DocumentChartBarIcon,        feature: 'shift_summary' },
  { to: '/damages',          label: 'Damages',         icon: FireIcon,                    feature: 'damages' },
  { to: '/audit-log',        label: 'Stock Ledger',    icon: ClipboardDocumentListIcon,   feature: 'stock_ledger' },
  { to: '/users',            label: 'Users & Roles',   icon: UserGroupIcon,               feature: 'users_roles' },
  { to: '/settings',         label: 'Settings',        icon: Cog6ToothIcon,               feature: 'settings' },
]

function hasFeature(feature) {
  const user = auth.user
  if (!user) return false
  if (feature === 'open_bottles' && !restaurant.value.enabled_product_types?.includes('other')) return false
  if (user.is_super_admin) return true
  const allowed = user.allowed_features ?? []
  return allowed.includes(feature)
}

const navItems = computed(() =>
  allNavItems.filter(item => hasFeature(item.feature))
)

const adminNavItems = computed(() => {
  const items = allAdminNavItems.filter(item => hasFeature(item.feature))
  if (auth.user?.is_super_admin) {
    items.push({ to: '/role-features', label: 'Role Features', icon: Cog6ToothIcon, feature: null })
  }
  return items
})

const allHotelNavItems = [
  { to: '/hotel/rooms',    label: 'Rooms',    icon: BuildingOfficeIcon, feature: 'hotel_rooms' },
  { to: '/hotel/bookings', label: 'Bookings', icon: CalendarDaysIcon,   feature: 'hotel_bookings' },
  { to: '/hotel/reports',  label: 'Reports',  icon: ChartBarIcon,       feature: 'hotel_reports' },
]

const hotelNavItems = computed(() =>
  allHotelNavItems.filter(item => hasFeature(item.feature))
)

const pageTitles = {
  dashboard:     'Dashboard',
  products:      'Products',
  categories:    'Menu Categories',
  customers:     'Guests',
  tables:        'Restaurant Tables',
  'floor-plan':  'Floor Plan',
  kitchen:       'Kitchen Display',
  'kitchen-stock': 'Kitchen Stock — Ingredients & Recipes',
  suppliers:     'Suppliers',
  sales:         'Invoices',
  'sales.new':   'New Bill',
  'sales.edit':  'Edit Draft Bill',
  'sales.receipt': 'Bill Receipt',
  purchases:     'Purchase Orders',
  'purchases.new': 'New Purchase Order',
  'price-matrix':    'Price Matrix',
  'grn':           'Goods Received Notes',
  'supplier-returns': 'Supplier Returns',
  'open-bottles':  'Open Bottle Tracking',
  'users':         'Users & Roles',
  'settings':      'Restaurant Settings',
  'reports':        'Reports & Analytics',
  'daily-report':   'Daily POS Report',
  'shift-summary':    'Shift Summary Report',
  'my-shift-summary': 'My Shift Summary',
  'finance':        'Finance Management',
  'day-end':       'Shift Close',
  'audit-log':     'Stock Ledger',
  'bottle-deposits':      'Bottle Deposits',
  'damages':         'Damages & Waste',
  'opening-balance': 'Opening Balances',
  'hotel.rooms':     'Hotel — Rooms',
  'hotel.bookings':  'Hotel — Bookings',
  'hotel.reports':   'Hotel — Reports',
  'hotel.bookings.new': 'Hotel — New Booking',
  'hotel.booking':         'Hotel — Booking Detail',
  'hotel.booking.receipt': 'Hotel — Invoice',
}

const pageTitle  = computed(() => pageTitles[route.name] ?? 'Liquor Shop POS')
const currentDate = computed(() => new Date().toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }))

async function doLogout() {
  await auth.logout()
  window.location.href = '/login'
}

async function loadRestaurant() {
  try {
    const { data } = await axios.get('/api/settings/restaurant')
    restaurant.value = {
      name: data.name || 'Liquor Shop + Bar',
      logo_url: data.logo_url || '',
      address: data.address || '',
      enabled_product_types: data.enabled_product_types ?? ['food', 'other'],
    }
  } catch {
    // Keep fallbacks if settings are unavailable.
  }
}

async function openShiftModal() {
  await loadCurrentShift()
  ui.openShiftModal()
}

function isNavActive(targetPath) {
  if (targetPath === '/') {
    return route.path === '/'
  }
  return route.path === targetPath || route.path.startsWith(`${targetPath}/`)
}

async function loadCurrentShift() {
  try {
    const { data } = await axios.get('/api/cashier-shifts/current')
    currentShift.value = (data && data.id) ? data : null
  } catch {
    currentShift.value = null
  }
}

function onShifted(shift) {
  const wasStale = shiftStale.value
  currentShift.value = shift
  shiftRequired.value = false
  shiftStale.value = false
  // After closing a stale shift, immediately prompt to open today's shift
  if (!shift && wasStale && auth.user?.role === 'cashier') {
    shiftRequired.value = true
    ui.openShiftModal()
  }
}

onUnmounted(() => {
  clearInterval(healthInterval)
})

onMounted(async () => {
  // Apply saved UI scale on every page load
  const savedScale = Number(localStorage.getItem('pos_ui_scale') || 100)
  if (savedScale !== 100) {
    document.body.style.zoom = `${savedScale}%`
    document.body.style.width = `${(100 / savedScale) * 100}%`
  }

  checkHealth()
  healthInterval = setInterval(checkHealth, 60000)
  loadRestaurant()
  await loadCurrentShift()
  if (auth.user?.role === 'cashier') {
    if (!currentShift.value) {
      shiftRequired.value = true
      ui.openShiftModal()
    } else {
      const shiftDay = new Date(currentShift.value.opened_at).toDateString()
      if (shiftDay !== new Date().toDateString()) {
        shiftStale.value = true
        ui.openShiftModal()
      }
    }
  }
})
</script>
