<template>
  <div class="flex flex-col" style="height: calc(100vh - 60px); background:#f1f5f9">

    <!-- Top bar -->
    <div class="flex items-center gap-3 px-4 py-2 bg-white border-b-2 border-amber-200 shrink-0 shadow-sm flex-wrap">
      <h2 class="text-sm font-bold text-gray-800">Floor Plan</h2>

      <!-- Section tabs -->
      <div class="flex gap-1.5 flex-wrap ml-2">
        <button
          v-for="sec in ['All', ...sections]" :key="sec"
          @click="activeSection = sec"
          class="px-3 py-1 rounded-full text-xs font-semibold transition-colors"
          :class="activeSection === sec ? 'bg-amber-500 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'"
        >{{ sec }}</button>
      </div>

      <!-- Legend -->
      <div class="ml-auto flex items-center gap-3 text-xs text-gray-500">
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-green-400 inline-block"></span>Available</span>
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-orange-400 inline-block"></span>Occupied</span>
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-purple-400 inline-block"></span>Reserved</span>
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-gray-300 inline-block"></span>Maintenance</span>
        <button @click="refresh" :disabled="loading" class="ml-2 px-3 py-1 rounded-lg bg-gray-100 hover:bg-gray-200 font-semibold transition-colors disabled:opacity-40">
          <ArrowPathIcon :class="loading ? 'animate-spin' : ''" class="w-4 h-4 inline" /> Refresh
        </button>
      </div>
    </div>

    <!-- Floor canvas -->
    <div class="flex-1 overflow-auto p-4">
      <div v-if="loading" class="flex items-center justify-center h-full text-gray-400">
        <ArrowPathIcon class="w-8 h-8 animate-spin mr-2" /> Loading floor plan…
      </div>
      <div v-else-if="!filteredTables.length" class="flex flex-col items-center justify-center h-full text-gray-400 gap-3">
        <Squares2X2Icon class="w-14 h-14 opacity-20" />
        <p class="text-sm">No tables to display. Add tables from the Tables page.</p>
      </div>
      <template v-else>
        <div class="relative" :style="canvasStyle">
          <!-- Table furniture icons -->
          <div
            v-for="table in filteredTables"
            :key="table.id"
            class="absolute cursor-pointer select-none transition-transform hover:scale-105 hover:z-10"
            :style="tableStyle(table)"
            @click="selectTable(table)"
          >
            <!-- Active sale badge -->
            <span v-if="table.active_sale"
              class="absolute -top-1 -right-1 z-10 w-5 h-5 bg-amber-400 rounded-full border-2 border-white text-[9px] flex items-center justify-center font-black text-amber-900">!</span>

            <!-- SVG table icon: surface + chairs -->
            <svg :width="tableStyle(table).width" :height="tableStyle(table).height"
              :viewBox="'0 0 ' + svgW(table) + ' ' + svgH(table)"
              xmlns="http://www.w3.org/2000/svg">

              <!-- Chair pill size constants: cw=chair width, ch=chair height, gap, pad -->
              <g :fill="chairColor(table.status)">
                <!-- Top chairs -->
                <rect v-for="i in topChairs(table)" :key="'t'+i"
                  :x="chairX(table, 'top', i, topChairs(table))"
                  y="2"
                  :width="cw" :height="ch"
                  rx="4" />
                <!-- Bottom chairs -->
                <rect v-for="i in topChairs(table)" :key="'b'+i"
                  :x="chairX(table, 'top', i, topChairs(table))"
                  :y="svgH(table) - ch - 2"
                  :width="cw" :height="ch"
                  rx="4" />
                <!-- Left chairs -->
                <rect v-for="i in sideChairs(table)" :key="'l'+i"
                  x="2"
                  :y="chairY(table, i, sideChairs(table))"
                  :width="ch" :height="cw"
                  rx="4" />
                <!-- Right chairs -->
                <rect v-for="i in sideChairs(table)" :key="'r'+i"
                  :x="svgW(table) - ch - 2"
                  :y="chairY(table, i, sideChairs(table))"
                  :width="ch" :height="cw"
                  rx="4" />
              </g>

              <!-- Table surface -->
              <rect
                :x="pad" :y="pad"
                :width="svgW(table) - pad*2" :height="svgH(table) - pad*2"
                :rx="table.shape === 'circle' ? (svgW(table) - pad*2)/2 : 10"
                :fill="tableColor(table.status)"
                filter="url(#shadow)"
              />

              <!-- Drop shadow filter -->
              <defs>
                <filter id="shadow" x="-10%" y="-10%" width="120%" height="120%">
                  <feDropShadow dx="0" dy="2" stdDeviation="3" flood-opacity="0.25"/>
                </filter>
              </defs>

              <!-- Table number -->
              <text
                :x="svgW(table)/2" :y="svgH(table)/2 - 5"
                text-anchor="middle" dominant-baseline="middle"
                fill="white" font-weight="800" font-size="13" font-family="sans-serif">
                {{ table.table_number }}
              </text>
              <!-- Capacity -->
              <text
                :x="svgW(table)/2" :y="svgH(table)/2 + 11"
                text-anchor="middle" dominant-baseline="middle"
                fill="rgba(255,255,255,0.75)" font-size="10" font-family="sans-serif">
                {{ table.capacity }}p
              </text>
              <!-- Active sale amount -->
              <text v-if="table.active_sale"
                :x="svgW(table)/2" :y="svgH(table)/2 + 24"
                text-anchor="middle" dominant-baseline="middle"
                fill="rgba(255,255,255,0.65)" font-size="8" font-family="sans-serif">
                {{ lkr(table.active_sale.total) }}
              </text>
            </svg>
          </div>
        </div>
      </template>
    </div>

    <!-- Table detail sidebar -->
    <transition name="slide-in">
      <div
        v-if="selected"
        class="fixed inset-y-0 right-0 w-80 bg-white shadow-2xl border-l border-gray-200 z-50 flex flex-col"
        style="top:60px"
      >
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
          <div>
            <h3 class="text-base font-bold text-gray-900">Table {{ selected.table_number }}</h3>
            <p class="text-xs text-gray-400 mt-0.5 capitalize">{{ selected.status }} · {{ selected.capacity }} seats</p>
          </div>
          <button @click="selected = null" class="text-gray-400 hover:text-gray-700 text-xl leading-none">✕</button>
        </div>

        <!-- Active sale info -->
        <div class="flex-1 overflow-y-auto p-5 space-y-4">
          <div v-if="selected.active_sale" class="rounded-xl border border-amber-200 bg-amber-50 p-4 space-y-3">
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-amber-700 uppercase tracking-wide">Active Order</span>
              <span class="text-xs font-mono text-amber-600 bg-amber-100 px-2 py-0.5 rounded">{{ selected.active_sale.invoice_number }}</span>
            </div>
            <div class="text-2xl font-black text-amber-800">LKR {{ lkr(selected.active_sale.total) }}</div>
            <div class="grid grid-cols-2 gap-1 text-xs text-gray-600">
              <span>Items: <strong>{{ selected.active_sale.items_count }}</strong></span>
              <span v-if="selected.active_sale.order_type" class="capitalize">Type: <strong>{{ selected.active_sale.order_type?.replace('_', ' ') }}</strong></span>
              <span v-if="selected.active_sale.guest_count">Guests: <strong>{{ selected.active_sale.guest_count }}</strong></span>
              <span v-if="selected.active_sale.waiter">Waiter: <strong>{{ selected.active_sale.waiter }}</strong></span>
            </div>
            <div class="flex gap-2 pt-1">
              <router-link
                :to="'/sales/new?draft=' + selected.active_sale.id"
                class="flex-1 text-center py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-lg text-xs font-bold transition-colors"
              >Edit Order</router-link>
              <router-link
                :to="'/sales/' + selected.active_sale.id"
                class="flex-1 text-center py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-xs font-bold transition-colors"
              >View Bill</router-link>
            </div>
          </div>
          <div v-else class="rounded-xl border border-green-200 bg-green-50 p-4 text-center">
            <p class="text-sm font-semibold text-green-700">Table is {{ selected.status }}</p>
            <router-link
              :to="'/sales/new'"
              class="mt-3 inline-block px-5 py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-lg text-xs font-bold transition-colors"
            >New Order for this Table</router-link>
          </div>

          <!-- Table metadata -->
          <div class="space-y-2 text-sm">
            <div class="flex justify-between text-gray-500"><span>Section</span><span class="font-medium text-gray-800">{{ selected.section || '—' }}</span></div>
            <div class="flex justify-between text-gray-500"><span>Shape</span><span class="font-medium text-gray-800 capitalize">{{ selected.shape || 'rectangle' }}</span></div>
            <div class="flex justify-between text-gray-500"><span>Notes</span><span class="font-medium text-gray-800">{{ selected.notes || '—' }}</span></div>
          </div>
        </div>
      </div>
    </transition>

    <!-- Overlay when sidebar open -->
    <div v-if="selected" class="fixed inset-0 z-40 bg-black/20" @click="selected = null" style="top:60px"></div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { ArrowPathIcon, Squares2X2Icon } from '@heroicons/vue/24/outline'
import axios from 'axios'

const floorData     = ref({})
const loading       = ref(false)
const selected      = ref(null)
const activeSection = ref('All')

const CELL = 110  // px per grid cell

// Chair geometry constants
const cw  = 20   // chair width
const ch  = 10   // chair depth
const pad = ch + 6 // table surface inset from svg edge

async function refresh() {
  loading.value = true
  try {
    const { data } = await axios.get('/api/tables/floor-plan')
    floorData.value = data
  } finally { loading.value = false }
}

const allTables = computed(() => Object.values(floorData.value).flat())
const sections  = computed(() => Object.keys(floorData.value).filter(Boolean))

const filteredTables = computed(() => {
  let all = activeSection.value === 'All'
    ? allTables.value
    : allTables.value.filter(t => t.section === activeSection.value)

  // Identify duplicate positions (tables stacked on same cell)
  const posCount = {}
  for (const t of all) {
    const key = `${t.pos_x},${t.pos_y}`
    posCount[key] = (posCount[key] || 0) + 1
  }
  const duplicateKeys = new Set(
    Object.keys(posCount).filter(k => posCount[k] > 1 || k.includes('null'))
  )

  // Auto-assign a grid slot for unpositioned or stacked tables
  let col = 0, row = 0
  const COLS = 10
  return all.map(t => {
    const key = `${t.pos_x},${t.pos_y}`
    if (t.pos_x != null && t.pos_y != null && !duplicateKeys.has(key)) return t
    const tw = t.width || 2
    const placed = { ...t, pos_x: col, pos_y: row }
    col += tw
    if (col >= COLS) { col = 0; row += (t.height || 2) }
    return placed
  })
})

const canvasStyle = computed(() => {
  if (!filteredTables.value.length) return { width: '800px', height: '500px' }
  const maxX = Math.max(...filteredTables.value.map(t => (t.pos_x || 0) + (t.width || 2))) * CELL + 40
  const maxY = Math.max(...filteredTables.value.map(t => (t.pos_y || 0) + (t.height || 2))) * CELL + 40
  return { width: Math.max(maxX, 800) + 'px', height: Math.max(maxY, 400) + 'px' }
})

function tableStyle(table) {
  const x = (table.pos_x || 0) * CELL + 20
  const y = (table.pos_y || 0) * CELL + 20
  const w = (table.width  || 2) * CELL - 8
  const h = (table.height || 2) * CELL - 8
  return { left: x + 'px', top: y + 'px', width: w + 'px', height: h + 'px' }
}

// SVG dimensions from table style (numbers)
function svgW(table) { return (table.width  || 2) * CELL - 8 }
function svgH(table) { return (table.height || 2) * CELL - 8 }

// How many chairs on top/bottom vs sides, based on capacity
function topChairs(table)  { return Math.max(1, Math.round((table.capacity || 2) / 2.5)) }
function sideChairs(table) { return Math.floor((table.capacity || 2) / 4) }

// X position of chair i (1-based) in top/bottom row
function chairX(table, _side, i, total) {
  const surfW = svgW(table) - pad * 2
  const spacing = surfW / (total + 1)
  return pad + spacing * i - cw / 2
}

// Y position of chair i (1-based) in left/right column
function chairY(table, i, total) {
  const surfH = svgH(table) - pad * 2
  const spacing = surfH / (total + 1)
  return pad + spacing * i - cw / 2
}

function tableColor(status) {
  return { available: '#22c55e', occupied: '#f97316', reserved: '#a855f7', maintenance: '#9ca3af' }[status] ?? '#9ca3af'
}

function chairColor(status) {
  return { available: '#16a34a', occupied: '#c2410c', reserved: '#7e22ce', maintenance: '#6b7280' }[status] ?? '#6b7280'
}

function selectTable(table) { selected.value = table }

function lkr(val) {
  return Number(val || 0).toLocaleString('en-LK', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

onMounted(refresh)
</script>

<style scoped>
.slide-in-enter-active, .slide-in-leave-active { transition: transform 0.2s ease; }
.slide-in-enter-from, .slide-in-leave-to { transform: translateX(100%); }
</style>
