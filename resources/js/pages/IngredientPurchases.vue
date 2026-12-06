<template>
  <div class="space-y-4">
    <div class="flex items-center justify-between">
      <div class="flex gap-3">
        <input v-model="search" type="search" placeholder="Reference / supplier…" class="form-input w-52" @input="debouncedFetch" />
      </div>
      <router-link to="/ingredient-purchases/new" class="btn-primary flex items-center gap-2">
        <PlusIcon class="w-4 h-4" /> New Purchase
      </router-link>
    </div>

    <div class="card p-0 overflow-hidden">
      <table class="w-full">
        <thead class="bg-gray-50 border-b">
          <tr>
            <th class="table-th w-8"></th>
            <th class="table-th">Reference</th>
            <th class="table-th">Supplier</th>
            <th class="table-th">Invoice #</th>
            <th class="table-th">Date</th>
            <th class="table-th text-right">Total Cost</th>
            <th class="table-th">By</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="loading" class="border-b">
            <td colspan="7" class="table-td text-center py-10 text-gray-400">
              <div class="flex items-center justify-center gap-2">
                <ArrowPathIcon class="w-4 h-4 animate-spin" /> Loading…
              </div>
            </td>
          </tr>
          <tr v-else-if="!purchases.data?.length" class="border-b">
            <td colspan="7" class="table-td text-center py-10 text-gray-400">No ingredient purchases found.</td>
          </tr>
          <template v-else v-for="p in purchases.data" :key="p.id">
            <tr class="hover:bg-gray-50 border-b border-gray-100 cursor-pointer" @click="toggleExpand(p)">
              <td class="table-td w-8 text-center">
                <ChevronRightIcon class="w-4 h-4 text-gray-400 transition-transform inline-block"
                  :class="{ 'rotate-90': expandedId === p.id }" />
              </td>
              <td class="table-td font-mono text-xs font-semibold text-amber-700">{{ p.reference_number }}</td>
              <td class="table-td">{{ p.supplier_name ?? '—' }}</td>
              <td class="table-td text-gray-500 text-xs">{{ p.invoice_number ?? '—' }}</td>
              <td class="table-td text-gray-500 text-xs">{{ fmtDate(p.purchased_at) }}</td>
              <td class="table-td text-right font-semibold">LKR {{ Number(p.total_cost).toLocaleString() }}</td>
              <td class="table-td text-xs text-gray-500">{{ p.user?.name }}</td>
            </tr>

            <!-- Expanded items -->
            <tr v-if="expandedId === p.id" class="bg-amber-50/40">
              <td colspan="7" class="px-6 py-3">
                <div v-if="loadingItems" class="flex items-center gap-2 text-sm text-gray-400 py-2">
                  <ArrowPathIcon class="w-4 h-4 animate-spin" /> Loading items…
                </div>
                <div v-else-if="!(expandedItems[p.id] ?? []).length" class="text-sm text-gray-400 py-2">No items.</div>
                <table v-else class="w-full text-sm">
                  <thead>
                    <tr class="text-xs text-gray-500 uppercase tracking-wide">
                      <th class="pb-2 text-left font-semibold">Ingredient</th>
                      <th class="pb-2 text-right font-semibold">Qty</th>
                      <th class="pb-2 text-right font-semibold">Unit Price</th>
                      <th class="pb-2 text-right font-semibold">Total</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-amber-100">
                    <tr v-for="item in expandedItems[p.id]" :key="item.id">
                      <td class="py-1.5 text-gray-700 font-medium">
                        {{ item.ingredient?.name ?? '—' }}
                        <span class="text-gray-400 text-xs ml-1">{{ item.ingredient?.unit_type }}</span>
                      </td>
                      <td class="py-1.5 text-right text-gray-600">{{ item.quantity }}</td>
                      <td class="py-1.5 text-right text-gray-600">LKR {{ Number(item.unit_price).toLocaleString() }}</td>
                      <td class="py-1.5 text-right font-semibold text-gray-800">LKR {{ Number(item.total).toLocaleString() }}</td>
                    </tr>
                  </tbody>
                </table>
                <p v-if="p.notes" class="mt-2 text-xs text-gray-500 italic">Note: {{ p.notes }}</p>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    <div v-if="purchases.last_page > 1" class="flex items-center justify-between text-sm text-gray-600">
      <span>Page {{ purchases.current_page }} of {{ purchases.last_page }}</span>
      <div class="flex gap-2">
        <button class="btn-secondary" :disabled="purchases.current_page === 1" @click="page--; fetch()">Prev</button>
        <button class="btn-secondary" :disabled="purchases.current_page === purchases.last_page" @click="page++; fetch()">Next</button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import axios from 'axios'
import { PlusIcon, ChevronRightIcon, ArrowPathIcon } from '@heroicons/vue/24/outline'

const purchases    = ref({ data: [], last_page: 1, current_page: 1 })
const loading      = ref(false)
const loadingItems = ref(false)
const search       = ref('')
const page         = ref(1)
const expandedId   = ref(null)
const expandedItems = ref({})

let debounceTimer = null
function debouncedFetch() {
  clearTimeout(debounceTimer)
  debounceTimer = setTimeout(() => { page.value = 1; fetch() }, 300)
}

async function fetch() {
  loading.value = true
  try {
    const { data } = await axios.get('/api/ingredient-purchases', {
      params: { page: page.value, search: search.value || undefined },
    })
    purchases.value = data
  } finally {
    loading.value = false
  }
}

async function toggleExpand(p) {
  if (expandedId.value === p.id) { expandedId.value = null; return }
  expandedId.value = p.id
  if (expandedItems.value[p.id]) return
  loadingItems.value = true
  try {
    const { data } = await axios.get(`/api/ingredient-purchases/${p.id}`)
    expandedItems.value[p.id] = data.items ?? []
  } finally {
    loadingItems.value = false
  }
}

function fmtDate(d) {
  if (!d) return '—'
  return new Date(d).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' })
}

onMounted(fetch)
</script>
