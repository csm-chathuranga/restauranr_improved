<template>
  <div class="space-y-4">
    <div class="flex items-center justify-between gap-3">
      <div class="flex items-center gap-2">
        <input v-model="search" type="search" placeholder="Reference / ingredient / reason…" class="form-input w-64" @input="debouncedFetch" />
        <select v-model="typeFilter" class="form-input w-36" @change="page = 1; fetchList()">
          <option value="">All types</option>
          <option value="damage">Damage</option>
          <option value="wastage">Wastage</option>
        </select>
      </div>
      <button class="btn-primary flex items-center gap-2" @click="openNew">
        <PlusIcon class="w-4 h-4" /> Record Damage / Wastage
      </button>
    </div>

    <div class="card p-0 overflow-hidden">
      <table class="w-full">
        <thead class="bg-gray-50 border-b">
          <tr>
            <th class="table-th">Reference</th>
            <th class="table-th">Date</th>
            <th class="table-th">Type</th>
            <th class="table-th">Ingredient</th>
            <th class="table-th text-right">Qty</th>
            <th class="table-th">Reason</th>
            <th class="table-th text-right">Est. Loss</th>
            <th class="table-th">By</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="loading" class="border-b">
            <td colspan="8" class="table-td text-center py-10 text-gray-400">
              <div class="flex items-center justify-center gap-2"><ArrowPathIcon class="w-4 h-4 animate-spin" /> Loading…</div>
            </td>
          </tr>
          <tr v-else-if="!list.data?.length" class="border-b">
            <td colspan="8" class="table-td text-center py-10 text-gray-400">No damage or wastage recorded.</td>
          </tr>
          <tr v-else v-for="r in list.data" :key="r.id" class="hover:bg-gray-50 border-b border-gray-100">
            <td class="table-td font-mono text-xs font-semibold text-amber-700">{{ r.reference_number }}</td>
            <td class="table-td text-gray-500 text-xs">{{ fmtDate(r.occurred_at) }}</td>
            <td class="table-td">
              <span class="px-2 py-0.5 rounded-full text-xs font-semibold"
                :class="r.type === 'wastage' ? 'bg-orange-100 text-orange-700' : 'bg-red-100 text-red-700'">
                {{ r.type === 'wastage' ? 'Wastage' : 'Damage' }}
              </span>
            </td>
            <td class="table-td font-medium">{{ r.product?.name ?? '—' }}</td>
            <td class="table-td text-right">{{ r.quantity }} <span class="text-xs text-gray-400">{{ r.product?.unit_type }}</span></td>
            <td class="table-td text-sm">
              {{ r.reason }}
              <p v-if="r.notes" class="text-xs text-gray-400 italic">{{ r.notes }}</p>
            </td>
            <td class="table-td text-right font-semibold text-red-600">LKR {{ Number(r.estimated_loss).toLocaleString() }}</td>
            <td class="table-td text-xs text-gray-500">{{ r.staff_name || r.user?.name }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="list.last_page > 1" class="flex items-center justify-between text-sm text-gray-600">
      <span>Page {{ list.current_page }} of {{ list.last_page }}</span>
      <div class="flex gap-2">
        <button class="btn-secondary" :disabled="list.current_page === 1" @click="page--; fetchList()">Prev</button>
        <button class="btn-secondary" :disabled="list.current_page === list.last_page" @click="page++; fetchList()">Next</button>
      </div>
    </div>
  </div>

  <Teleport v-if="showModal" to="body">
    <div class="fixed inset-0 z-50 flex items-start justify-center pt-12 px-4"
      style="background:rgba(0,0,0,0.5)" @mousedown.self="showModal = false">
      <div class="bg-white rounded-2xl shadow-2xl w-full max-w-xl max-h-[90vh] flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b">
          <h2 class="text-lg font-bold text-gray-800">Record Damage / Wastage</h2>
          <button @click="showModal = false" class="text-gray-400 hover:text-gray-600"><XMarkIcon class="w-5 h-5" /></button>
        </div>

        <div class="overflow-y-auto flex-1 px-6 py-5 space-y-4" @scroll.passive="pickerOpen = false">
          <div class="grid grid-cols-2 gap-2">
            <button v-for="t in types" :key="t.key" type="button" @click="setType(t.key)"
              class="px-4 py-2.5 rounded-lg border-2 text-sm font-semibold transition"
              :class="form.type === t.key ? 'border-amber-500 bg-amber-50 text-amber-700' : 'border-gray-200 text-gray-500 hover:border-gray-300'">
              {{ t.label }}
              <span class="block text-xs font-normal opacity-75">{{ t.hint }}</span>
            </button>
          </div>

          <div>
            <label class="form-label">Ingredient *</label>
            <input type="text" class="form-input w-full" autocomplete="off" placeholder="— Search ingredient —"
              :value="pickerOpen ? ingSearch : selectedLabel"
              @focus="e => openPicker(e.target)"
              @input="ingSearch = $event.target.value"
              @blur="pickerOpen = false"
              @keydown.enter.prevent="filteredIngredients[0] && pick(filteredIngredients[0])"
              @keydown.esc="$event.target.blur()" />
            <Teleport to="body">
              <ul v-if="pickerOpen"
                class="fixed z-[9999] bg-white border border-gray-200 rounded-lg shadow-xl max-h-56 overflow-y-auto text-sm"
                :style="dropStyle">
                <li v-for="ing in filteredIngredients" :key="ing.id" @mousedown.prevent="pick(ing)"
                  class="px-3 py-2 hover:bg-amber-50 cursor-pointer flex justify-between gap-2"
                  :class="{ 'bg-amber-50 font-semibold': ing.id === form.ingredient_id }">
                  <span>{{ ing.name }}</span>
                  <span class="text-xs text-gray-400">{{ ing.stock_quantity }} {{ ing.unit }}</span>
                </li>
                <li v-if="!filteredIngredients.length" class="px-3 py-2 text-gray-400 italic">No match</li>
              </ul>
            </Teleport>
            <p v-if="selected" class="text-xs text-gray-500 mt-1">In stock: <strong>{{ selected.stock_quantity }} {{ selected.unit }}</strong></p>
          </div>

          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="form-label">Quantity * <span v-if="selected" class="text-gray-400 font-normal">({{ selected.unit }})</span></label>
              <input v-model.number="form.quantity" type="number" min="0.001" step="0.001" class="form-input w-full" />
            </div>
            <div>
              <label class="form-label">Reason *</label>
              <select v-model="form.reason" class="form-input w-full">
                <option v-for="r in reasons" :key="r" :value="r">{{ r }}</option>
              </select>
            </div>
            <div>
              <label class="form-label">Staff <span class="text-gray-400 font-normal">(optional)</span></label>
              <input v-model="form.staff_name" class="form-input w-full" />
            </div>
            <div>
              <label class="form-label">Date</label>
              <input v-model="form.occurred_at" type="date" class="form-input w-full" />
            </div>
          </div>

          <div>
            <label class="form-label">Notes <span class="text-gray-400 font-normal">(optional)</span></label>
            <input v-model="form.notes" class="form-input w-full" placeholder="Any notes…" />
          </div>

          <div v-if="selected && form.quantity > 0" class="flex items-center justify-between rounded-lg bg-red-50 border border-red-100 px-4 py-2.5 text-sm">
            <span class="text-gray-600">Estimated loss</span>
            <span class="font-bold text-red-600">LKR {{ estimatedLoss.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}</span>
          </div>
          <p v-if="overStock" class="text-xs text-red-600">Quantity is more than the stock available.</p>
          <p v-if="error" class="text-xs text-red-600 bg-red-50 border border-red-200 rounded-lg px-3 py-2">{{ error }}</p>
        </div>

        <div class="px-6 py-4 border-t flex items-center justify-end gap-3">
          <button class="btn-secondary" @click="showModal = false">Cancel</button>
          <button class="btn-primary flex items-center gap-2" :disabled="saving || !canSave" @click="save">
            <ArrowPathIcon v-if="saving" class="w-4 h-4 animate-spin" />
            Save &amp; Reduce Stock
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import axios from 'axios'
import { PlusIcon, ArrowPathIcon, XMarkIcon } from '@heroicons/vue/24/outline'

const types = [
  { key: 'damage',  label: 'Damage',  hint: 'Spilled, broken, spoiled' },
  { key: 'wastage', label: 'Wastage', hint: 'Prep trimmings, overcooked' },
]
const reasonsByType = {
  damage:  ['Spilled', 'Broken / Dropped', 'Expired', 'Spoiled', 'Pest / Contamination', 'Missing stock'],
  wastage: ['Preparation waste', 'Overcooked / Burnt', 'Customer return', 'Leftover', 'Staff meal', 'Other'],
}

const list       = ref({ data: [], last_page: 1, current_page: 1 })
const loading    = ref(false)
const search     = ref('')
const typeFilter = ref('')
const page       = ref(1)

const showModal   = ref(false)
const saving      = ref(false)
const error       = ref('')
const ingredients = ref([])

const emptyForm = () => ({
  type: 'wastage', ingredient_id: '', quantity: null, reason: reasonsByType.wastage[0],
  staff_name: '', notes: '', occurred_at: new Date().toISOString().slice(0, 10),
})
const form = ref(emptyForm())

const reasons  = computed(() => reasonsByType[form.value.type])
const selected = computed(() => ingredients.value.find(i => i.id === form.value.ingredient_id))
const selectedLabel = computed(() => selected.value ? `${selected.value.name} (${selected.value.unit})` : '')
const estimatedLoss = computed(() => Math.round((form.value.quantity || 0) * (selected.value?.purchase_price || 0) * 100) / 100)
const overStock = computed(() => selected.value && form.value.quantity > selected.value.stock_quantity)
const canSave = computed(() => selected.value && form.value.quantity > 0 && !overStock.value)

const pickerOpen = ref(false)
const ingSearch  = ref('')
const dropStyle  = ref({})
const filteredIngredients = computed(() => {
  const q = ingSearch.value.trim().toLowerCase()
  return q ? ingredients.value.filter(i => i.name.toLowerCase().includes(q)) : ingredients.value
})

function openPicker(el) {
  const r = el.getBoundingClientRect()
  dropStyle.value = { top: `${r.bottom + 4}px`, left: `${r.left}px`, width: `${r.width}px` }
  ingSearch.value = ''
  pickerOpen.value = true
}

function pick(ing) {
  form.value.ingredient_id = ing.id
  pickerOpen.value = false
  document.activeElement?.blur()
}

function setType(t) {
  form.value.type = t
  form.value.reason = reasonsByType[t][0]
}

let debounceTimer = null
function debouncedFetch() {
  clearTimeout(debounceTimer)
  debounceTimer = setTimeout(() => { page.value = 1; fetchList() }, 300)
}

async function fetchList() {
  loading.value = true
  try {
    const { data } = await axios.get('/api/ingredient-wastage', {
      params: { page: page.value, search: search.value || undefined, type: typeFilter.value || undefined },
    })
    list.value = data
  } finally {
    loading.value = false
  }
}

async function openNew() {
  form.value = emptyForm()
  error.value = ''
  const { data } = await axios.get('/api/ingredients')
  ingredients.value = data
  showModal.value = true
}

async function save() {
  saving.value = true
  error.value = ''
  try {
    await axios.post('/api/ingredient-wastage', {
      type:          form.value.type,
      ingredient_id: form.value.ingredient_id,
      quantity:      form.value.quantity,
      reason:        form.value.reason,
      staff_name:    form.value.staff_name || null,
      notes:         form.value.notes || null,
      occurred_at:   form.value.occurred_at || null,
    })
    showModal.value = false
    page.value = 1
    fetchList()
  } catch (e) {
    error.value = e.response?.data?.message ?? 'Failed to save.'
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
