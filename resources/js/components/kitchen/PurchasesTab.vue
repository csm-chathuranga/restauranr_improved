<template>
  <div class="space-y-4">
    <!-- Header -->
    <div class="flex items-center justify-between">
      <input v-model="search" type="search" placeholder="Reference / supplier…" class="form-input w-52" @input="debouncedFetch" />
      <button class="btn-primary flex items-center gap-2" @click="openNew">
        <PlusIcon class="w-4 h-4" /> New Purchase
      </button>
    </div>

    <!-- Table -->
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
          <tr v-else-if="!list.data?.length" class="border-b">
            <td colspan="7" class="table-td text-center py-10 text-gray-400">No purchases yet. Create one to track ingredient stock.</td>
          </tr>
          <template v-else v-for="p in list.data" :key="p.id">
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
            <tr v-if="expandedId === p.id" class="bg-amber-50/40">
              <td colspan="7" class="px-6 py-3">
                <div v-if="loadingItems" class="flex items-center gap-2 text-sm text-gray-400 py-2">
                  <ArrowPathIcon class="w-4 h-4 animate-spin" /> Loading…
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
                      <td class="py-1.5 text-right">{{ item.quantity }}</td>
                      <td class="py-1.5 text-right">LKR {{ Number(item.unit_price).toLocaleString() }}</td>
                      <td class="py-1.5 text-right font-semibold">LKR {{ Number(item.total).toLocaleString() }}</td>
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
    <div v-if="list.last_page > 1" class="flex items-center justify-between text-sm text-gray-600">
      <span>Page {{ list.current_page }} of {{ list.last_page }}</span>
      <div class="flex gap-2">
        <button class="btn-secondary" :disabled="list.current_page === 1" @click="page--; fetchList()">Prev</button>
        <button class="btn-secondary" :disabled="list.current_page === list.last_page" @click="page++; fetchList()">Next</button>
      </div>
    </div>
  </div>

  <!-- New Purchase Modal -->
  <Teleport v-if="showModal" to="body">
    <div class="fixed inset-0 z-50 flex items-start justify-center pt-12 px-4"
      style="background:rgba(0,0,0,0.5)" @mousedown.self="showModal = false">
      <div class="bg-white rounded-2xl shadow-2xl w-full max-w-4xl max-h-[90vh] flex flex-col">
        <!-- Modal header -->
        <div class="flex items-center justify-between px-6 py-4 border-b">
          <h2 class="text-lg font-bold text-gray-800">New Ingredient Purchase</h2>
          <button @click="showModal = false" class="text-gray-400 hover:text-gray-600">
            <XMarkIcon class="w-5 h-5" />
          </button>
        </div>

        <!-- Modal body -->
        <div class="overflow-y-auto flex-1 px-6 py-5 space-y-4" @scroll.passive="activeIdx = null">
          <!-- Purchase info -->
          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="form-label">Supplier <span class="text-gray-400 font-normal">(optional)</span></label>
              <input v-model="form.supplier_name" class="form-input w-full" placeholder="Supplier name" />
            </div>
            <div>
              <label class="form-label">Invoice Number <span class="text-gray-400 font-normal">(optional)</span></label>
              <input v-model="form.invoice_number" class="form-input w-full" placeholder="INV-001" />
            </div>
            <div>
              <label class="form-label">Date</label>
              <input v-model="form.purchased_at" type="date" class="form-input w-full" />
            </div>
            <div>
              <label class="form-label">Notes <span class="text-gray-400 font-normal">(optional)</span></label>
              <input v-model="form.notes" class="form-input w-full" placeholder="Any notes…" />
            </div>
          </div>

          <!-- Line items -->
          <div>
            <div class="flex items-center justify-between mb-2">
              <label class="form-label mb-0">Items</label>
              <button type="button" class="text-sm text-amber-600 hover:text-amber-700 font-semibold flex items-center gap-1" @click="addLine">
                <PlusIcon class="w-4 h-4" /> Add ingredient
              </button>
            </div>

            <!-- Column headers -->
            <div class="flex items-center gap-2 px-2 mb-1 text-xs font-semibold text-gray-500 uppercase tracking-wide">
              <div class="flex-1">Ingredient</div>
              <div class="w-28 text-right">Qty</div>
              <div class="w-32 text-right">Unit Price</div>
              <div class="w-28 text-right">Total</div>
              <div class="w-4"></div>
            </div>

            <div class="space-y-2">
              <div v-for="(line, idx) in form.items" :key="idx"
                class="flex items-center gap-2 p-2 rounded-lg bg-gray-50 border border-gray-200">
                <div class="flex-1">
                  <input
                    type="text"
                    class="form-input w-full text-sm"
                    autocomplete="off"
                    placeholder="— Search ingredient —"
                    :value="activeIdx === idx ? ingSearch : ingredientLabel(line)"
                    @focus="e => openPicker(idx, e.target)"
                    @input="ingSearch = $event.target.value"
                    @blur="activeIdx = null"
                    @keydown.enter.prevent="filteredIngredients[0] && pickIngredient(line, filteredIngredients[0])"
                    @keydown.esc="$event.target.blur()"
                  />
                  <Teleport to="body">
                    <ul v-if="activeIdx === idx"
                      class="fixed z-[9999] bg-white border border-gray-200 rounded-lg shadow-xl max-h-56 overflow-y-auto text-sm"
                      :style="dropStyle">
                      <li v-for="ing in filteredIngredients" :key="ing.id"
                        @mousedown.prevent="pickIngredient(line, ing)"
                        class="px-3 py-2 hover:bg-amber-50 cursor-pointer flex justify-between gap-2"
                        :class="{ 'bg-amber-50 font-semibold': ing.id === line.ingredient_id }">
                        <span>{{ ing.name }}</span>
                        <span class="text-xs text-gray-400">{{ ing.unit }}</span>
                      </li>
                      <li v-if="!filteredIngredients.length" class="px-3 py-2 text-gray-400 italic">No match</li>
                    </ul>
                  </Teleport>
                </div>
                <div class="w-28 flex items-center gap-1">
                  <input v-model.number="line.quantity" type="number" min="0.001" step="0.001"
                    class="form-input w-full text-sm text-right" placeholder="Qty" @input="calcLine(line)" />
                  <span class="text-xs text-gray-400 shrink-0 w-7">{{ ingredients.find(i => i.id === line.ingredient_id)?.unit ?? '' }}</span>
                </div>
                <div class="w-32">
                  <input v-model.number="line.unit_price" type="number" min="0" step="0.01"
                    class="form-input w-full text-sm text-right" placeholder="Unit price" @input="calcLine(line)" />
                </div>
                <div class="w-28 text-right text-sm font-semibold text-gray-700 shrink-0">
                  LKR {{ (line.total || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                </div>
                <button type="button" @click="form.items.splice(idx, 1)"
                  class="text-red-400 hover:text-red-600 shrink-0">
                  <TrashIcon class="w-4 h-4" />
                </button>
              </div>
            </div>

            <div v-if="!form.items.length" class="text-sm text-gray-400 py-3 text-center">
              Add at least one ingredient line to continue.
            </div>
          </div>

          <!-- Grand total -->
          <div class="flex items-center justify-end gap-3 border-t pt-3">
            <span class="text-sm text-gray-500 font-semibold">Total Cost:</span>
            <span class="text-lg font-bold text-gray-800">
              LKR {{ grandTotal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
            </span>
          </div>
        </div>

        <!-- Modal footer -->
        <div class="px-6 py-4 border-t flex items-center justify-end gap-3">
          <button class="btn-secondary" @click="showModal = false">Cancel</button>
          <button class="btn-primary flex items-center gap-2" :disabled="saving || !form.items.length" @click="save">
            <ArrowPathIcon v-if="saving" class="w-4 h-4 animate-spin" />
            Save Purchase
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import axios from 'axios'
import { PlusIcon, ChevronRightIcon, ArrowPathIcon, TrashIcon, XMarkIcon } from '@heroicons/vue/24/outline'

const list         = ref({ data: [], last_page: 1, current_page: 1 })
const loading      = ref(false)
const loadingItems = ref(false)
const search       = ref('')
const page         = ref(1)
const expandedId   = ref(null)
const expandedItems = ref({})

const showModal = ref(false)
const saving    = ref(false)
const ingredients = ref([])

const emptyForm = () => ({
  supplier_name:  '',
  invoice_number: '',
  purchased_at:   new Date().toISOString().slice(0, 10),
  notes:          '',
  items:          [],
})
const form = ref(emptyForm())

const grandTotal = computed(() =>
  form.value.items.reduce((s, l) => s + (l.total || 0), 0)
)

let debounceTimer = null
function debouncedFetch() {
  clearTimeout(debounceTimer)
  debounceTimer = setTimeout(() => { page.value = 1; fetchList() }, 300)
}

async function fetchList() {
  loading.value = true
  try {
    const { data } = await axios.get('/api/ingredient-purchases', {
      params: { page: page.value, search: search.value || undefined },
    })
    list.value = data
  } finally {
    loading.value = false
  }
}

async function fetchIngredients() {
  if (ingredients.value.length) return
  const { data } = await axios.get('/api/ingredients')
  ingredients.value = data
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

async function openNew() {
  form.value = emptyForm()
  await fetchIngredients()
  showModal.value = true
}

function addLine() {
  form.value.items.push({ ingredient_id: '', quantity: 1, unit_price: 0, total: 0 })
}

const activeIdx = ref(null)
const ingSearch = ref('')
const dropStyle = ref({})

const filteredIngredients = computed(() => {
  const q = ingSearch.value.trim().toLowerCase()
  return q ? ingredients.value.filter(i => i.name.toLowerCase().includes(q)) : ingredients.value
})

function ingredientLabel(line) {
  const ing = ingredients.value.find(i => i.id === line.ingredient_id)
  return ing ? `${ing.name} (${ing.unit})` : ''
}

function openPicker(idx, el) {
  const r = el.getBoundingClientRect()
  dropStyle.value = { top: `${r.bottom + 4}px`, left: `${r.left}px`, width: `${r.width}px` }
  ingSearch.value = ''
  activeIdx.value = idx
}

function pickIngredient(line, ing) {
  line.ingredient_id = ing.id
  activeIdx.value = null
  document.activeElement?.blur()
  onIngredientChange(line)
}

function onIngredientChange(line) {
  const ing = ingredients.value.find(i => i.id === line.ingredient_id)
  if (ing && ing.purchase_price > 0) {
    line.unit_price = ing.purchase_price
  }
  calcLine(line)
}

function calcLine(line) {
  line.total = Math.round((line.quantity || 0) * (line.unit_price || 0) * 100) / 100
}

async function save() {
  if (!form.value.items.length) return
  saving.value = true
  try {
    await axios.post('/api/ingredient-purchases', {
      supplier_name:  form.value.supplier_name || null,
      invoice_number: form.value.invoice_number || null,
      purchased_at:   form.value.purchased_at || null,
      notes:          form.value.notes || null,
      items: form.value.items.map(l => ({
        ingredient_id: l.ingredient_id,
        quantity:      l.quantity,
        unit_price:    l.unit_price,
      })),
    })
    showModal.value = false
    page.value = 1
    fetchList()
  } catch (e) {
    alert(e.response?.data?.message ?? 'Failed to save purchase.')
  } finally {
    saving.value = false
  }
}

function fmtDate(d) {
  if (!d) return '—'
  return new Date(d).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' })
}

onMounted(fetchList)

onUnmounted(() => {
  clearTimeout(debounceTimer)
  showModal.value = false
})
</script>
