<template>
  <div class="space-y-5">

    <!-- Header + actions -->
    <div class="flex flex-col sm:flex-row sm:items-center gap-3 justify-between">
      <div class="flex flex-wrap items-center gap-2">
        <div class="relative">
          <MagnifyingGlassIcon class="absolute left-2.5 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none" />
          <input v-model="search" type="search" placeholder="Search table…"
            class="form-input pl-8 w-52" @input="debouncedFetch" />
        </div>
        <select v-model="statusFilter" class="form-input w-32" @change="fetchData">
          <option value="">All status</option>
          <option value="available">Available</option>
          <option value="occupied">Occupied</option>
          <option value="reserved">Reserved</option>
          <option value="maintenance">Maintenance</option>
        </select>
        <button v-if="search || statusFilter" @click="clearFilters"
          class="text-xs text-gray-400 hover:text-gray-600 underline">Clear</button>
      </div>
      <button @click="showNewForm = !showNewForm" type="button"
        class="inline-flex items-center gap-2 px-4 py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-lg font-semibold text-sm shadow-sm transition-colors shrink-0">
        <PlusIcon class="w-4 h-4" /> {{ showNewForm ? 'Cancel' : 'Add Table' }}
      </button>
    </div>

    <!-- New table form -->
    <div v-if="showNewForm" class="card bg-blue-50 border border-blue-200 space-y-4">
      <h3 class="font-semibold text-gray-800 flex items-center gap-2">
        <UserPlusIcon class="w-4 h-4 text-blue-600" /> Add New Table
      </h3>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
        <div>
          <label class="form-label">Table Number <span class="text-red-500">*</span></label>
          <input v-model="newTable.table_number" type="text" placeholder="e.g., T1, A5, Counter"
            class="form-input" />
        </div>
        <div>
          <label class="form-label">Capacity <span class="text-red-500">*</span></label>
          <input v-model.number="newTable.capacity" type="number" min="1" placeholder="e.g., 4"
            class="form-input" />
        </div>
        <div>
          <label class="form-label">Shape</label>
          <select v-model="newTable.shape" class="form-input">
            <option value="rectangle">Rectangle</option>
            <option value="circle">Circle</option>
            <option value="bar">Bar</option>
          </select>
        </div>
        <div>
          <label class="form-label">Section</label>
          <input v-model="newTable.section" type="text" placeholder="e.g., Main, Terrace"
            class="form-input" />
        </div>
        <div>
          <label class="form-label">Status</label>
          <select v-model="newTable.status" class="form-input">
            <option value="available">Available</option>
            <option value="occupied">Occupied</option>
            <option value="reserved">Reserved</option>
            <option value="maintenance">Maintenance</option>
          </select>
        </div>
        <div>
          <label class="form-label">Notes</label>
          <input v-model="newTable.notes" type="text" placeholder="Optional notes"
            class="form-input" />
        </div>
        <div class="flex items-end gap-2">
          <button @click="saveNewTable" :disabled="savingNew || !newTable.table_number || !newTable.capacity"
            class="flex-1 flex items-center justify-center gap-1.5 px-4 py-2 bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white rounded-lg font-semibold text-sm transition-colors">
            <ArrowPathIcon v-if="savingNew" class="w-4 h-4 animate-spin" />
            <CheckCircleIcon v-else class="w-4 h-4" />
            Create
          </button>
        </div>
      </div>
      <p v-if="newTableError" class="text-sm text-red-600">{{ newTableError }}</p>
    </div>

    <!-- Summary cards -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
      <div class="card flex items-center gap-4">
        <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center shrink-0">
          <span class="text-lg font-bold text-blue-600">{{ tables.total ?? 0 }}</span>
        </div>
        <div>
          <p class="text-xs text-gray-500 uppercase tracking-wide">Total Tables</p>
          <p class="text-2xl font-bold text-gray-800">{{ tables.total ?? 0 }}</p>
        </div>
      </div>
      <div class="card flex items-center gap-4">
        <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center shrink-0">
          <CheckCircleIcon class="w-5 h-5 text-green-600" />
        </div>
        <div>
          <p class="text-xs text-gray-500 uppercase tracking-wide">Available</p>
          <p class="text-2xl font-bold text-green-700">{{ availableCount }}</p>
        </div>
      </div>
      <div class="card flex items-center gap-4">
        <div class="w-10 h-10 rounded-full bg-orange-100 flex items-center justify-center shrink-0">
          <UserIcon class="w-5 h-5 text-orange-600" />
        </div>
        <div>
          <p class="text-xs text-gray-500 uppercase tracking-wide">Occupied</p>
          <p class="text-2xl font-bold text-orange-700">{{ occupiedCount }}</p>
        </div>
      </div>
      <div class="card flex items-center gap-4">
        <div class="w-10 h-10 rounded-full bg-purple-100 flex items-center justify-center shrink-0">
          <CalendarDaysIcon class="w-5 h-5 text-purple-600" />
        </div>
        <div>
          <p class="text-xs text-gray-500 uppercase tracking-wide">Reserved</p>
          <p class="text-2xl font-bold text-purple-700">{{ reservedCount }}</p>
        </div>
      </div>
    </div>

    <!-- ── MOBILE: Tile grid ── -->
    <div class="md:hidden">
      <!-- Loading -->
      <div v-if="loading" class="flex items-center justify-center gap-2 py-12 text-gray-400">
        <ArrowPathIcon class="w-5 h-5 animate-spin" /> Loading…
      </div>

      <!-- Empty -->
      <div v-else-if="!tables.data?.length" class="flex flex-col items-center gap-2 py-12 text-gray-400">
        <TableCellsIcon class="w-10 h-10 opacity-30" />
        <span>No tables found</span>
        <button @click="showNewForm = true" class="text-amber-600 hover:underline text-sm font-medium">Create your first table →</button>
      </div>

      <!-- Tiles -->
      <div v-else class="grid grid-cols-2 gap-3">
        <div v-for="t in tables.data" :key="t.id"
          class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden transition-shadow hover:shadow-md">

          <!-- Normal view -->
          <template v-if="editingId !== t.id">
            <!-- Status colour strip + table number -->
            <div class="px-4 pt-4 pb-3 flex items-start justify-between gap-2"
              :class="{
                'bg-green-50':  t.status === 'available',
                'bg-orange-50': t.status === 'occupied',
                'bg-purple-50': t.status === 'reserved',
                'bg-red-50':    t.status === 'maintenance',
              }">
              <div>
                <p class="text-xl font-black text-gray-800 leading-tight">{{ t.table_number }}</p>
                <p class="text-xs text-gray-500 mt-0.5">{{ t.capacity }} seats · <span class="capitalize">{{ t.shape || 'rectangle' }}</span></p>
              </div>
              <span :class="statusBadge(t.status)" class="badge capitalize shrink-0 text-[11px]">{{ t.status }}</span>
            </div>

            <!-- Details -->
            <div class="px-4 py-3 space-y-1 text-xs text-gray-500">
              <p v-if="t.section"><span class="font-medium text-gray-700">Section:</span> {{ t.section }}</p>
              <p v-if="t.notes" class="truncate"><span class="font-medium text-gray-700">Note:</span> {{ t.notes }}</p>
            </div>

            <!-- Actions -->
            <div class="px-3 pb-3 flex gap-2">
              <button @click="startEdit(t)"
                class="flex-1 inline-flex items-center justify-center gap-1 py-1.5 rounded-lg text-xs font-semibold bg-blue-500 text-white hover:bg-blue-600 transition-colors">
                <PencilSquareIcon class="w-3.5 h-3.5" /> Edit
              </button>
              <button @click="deleteTable(t)"
                class="flex-1 inline-flex items-center justify-center gap-1 py-1.5 rounded-lg text-xs font-semibold bg-red-500 text-white hover:bg-red-600 transition-colors">
                <TrashIcon class="w-3.5 h-3.5" /> Delete
              </button>
            </div>
          </template>

          <!-- Edit view -->
          <template v-else>
            <div class="p-3 space-y-2">
              <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">Editing {{ t.table_number }}</p>
              <div>
                <label class="form-label text-[11px]">Table No.</label>
                <input v-model="editForm.table_number" type="text" class="form-input text-sm py-1.5" />
              </div>
              <div>
                <label class="form-label text-[11px]">Capacity</label>
                <input v-model.number="editForm.capacity" type="number" min="1" class="form-input text-sm py-1.5" />
              </div>
              <div>
                <label class="form-label text-[11px]">Status</label>
                <select v-model="editForm.status" class="form-input text-sm py-1.5">
                  <option value="available">Available</option>
                  <option value="occupied">Occupied</option>
                  <option value="reserved">Reserved</option>
                  <option value="maintenance">Maintenance</option>
                </select>
              </div>
              <div>
                <label class="form-label text-[11px]">Section</label>
                <input v-model="editForm.section" type="text" class="form-input text-sm py-1.5" placeholder="e.g. Terrace" />
              </div>
              <div>
                <label class="form-label text-[11px]">Shape</label>
                <select v-model="editForm.shape" class="form-input text-sm py-1.5">
                  <option value="rectangle">Rectangle</option>
                  <option value="circle">Circle</option>
                  <option value="bar">Bar</option>
                </select>
              </div>
              <div>
                <label class="form-label text-[11px]">Notes</label>
                <input v-model="editForm.notes" type="text" class="form-input text-sm py-1.5" placeholder="Optional" />
              </div>
              <div class="flex gap-2 pt-1">
                <button @click="saveEdit(t)"
                  class="flex-1 inline-flex items-center justify-center gap-1 py-1.5 rounded-lg text-xs font-semibold bg-green-500 text-white hover:bg-green-600 transition-colors">
                  <CheckCircleIcon class="w-3.5 h-3.5" /> Save
                </button>
                <button @click="editingId = null"
                  class="flex-1 inline-flex items-center justify-center gap-1 py-1.5 rounded-lg text-xs font-semibold bg-gray-200 text-gray-700 hover:bg-gray-300 transition-colors">
                  Cancel
                </button>
              </div>
            </div>
          </template>
        </div>
      </div>

      <!-- Mobile pagination -->
      <div class="mt-4 flex flex-col items-center gap-2 text-sm text-gray-500">
        <span class="text-xs">
          Showing <strong class="text-gray-700">{{ tables.from ?? 0 }}–{{ tables.to ?? 0 }}</strong>
          of <strong class="text-gray-700">{{ tables.total ?? 0 }}</strong>
        </span>
        <Pagination :page="page" :last-page="tables.last_page ?? 1" @change="p => { page = p; fetchData() }" />
      </div>
    </div>

    <!-- ── DESKTOP: Table list ── -->
    <div class="hidden md:block card p-0 overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full min-w-[700px]">
          <thead class="bg-gray-50 border-b border-gray-200">
            <tr>
              <th class="table-th w-32">Table Number</th>
              <th class="table-th w-20">Capacity</th>
              <th class="table-th w-24">Section</th>
              <th class="table-th w-24">Shape</th>
              <th class="table-th w-32">Status</th>
              <th class="table-th">Notes</th>
              <th class="table-th w-28 text-center">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-if="loading">
              <td colspan="7" class="table-td text-center py-10 text-gray-400">
                <div class="flex items-center justify-center gap-2">
                  <ArrowPathIcon class="w-4 h-4 animate-spin" /> Loading…
                </div>
              </td>
            </tr>
            <template v-else>
              <tr v-for="t in tables.data" :key="t.id"
                class="hover:bg-amber-50/40 transition-colors cursor-default group">
                <td class="table-td">
                  <div v-if="editingId === t.id">
                    <input v-model="editForm.table_number" type="text" class="form-input text-sm flex-1" />
                  </div>
                  <span v-else class="font-bold text-gray-800">{{ t.table_number }}</span>
                </td>
                <td class="table-td">
                  <div v-if="editingId === t.id">
                    <input v-model.number="editForm.capacity" type="number" min="1" class="form-input text-sm w-20" />
                  </div>
                  <span v-else class="font-medium text-gray-700">{{ t.capacity }} seats</span>
                </td>
                <td class="table-td text-sm text-gray-600">
                  <div v-if="editingId === t.id">
                    <input v-model="editForm.section" type="text" class="form-input text-sm w-24" placeholder="Section" />
                  </div>
                  <span v-else>{{ t.section || '—' }}</span>
                </td>
                <td class="table-td text-sm text-gray-600">
                  <div v-if="editingId === t.id">
                    <select v-model="editForm.shape" class="form-input text-sm">
                      <option value="rectangle">Rectangle</option>
                      <option value="circle">Circle</option>
                      <option value="bar">Bar</option>
                    </select>
                  </div>
                  <span v-else class="capitalize">{{ t.shape || 'rectangle' }}</span>
                </td>
                <td class="table-td">
                  <div v-if="editingId === t.id">
                    <select v-model="editForm.status" class="form-input text-sm">
                      <option value="available">Available</option>
                      <option value="occupied">Occupied</option>
                      <option value="reserved">Reserved</option>
                      <option value="maintenance">Maintenance</option>
                    </select>
                  </div>
                  <span v-else :class="statusBadge(t.status)" class="badge capitalize">{{ t.status }}</span>
                </td>
                <td class="table-td text-sm text-gray-600">
                  <div v-if="editingId === t.id">
                    <input v-model="editForm.notes" type="text" class="form-input text-sm flex-1" />
                  </div>
                  <span v-else>{{ t.notes || '—' }}</span>
                </td>
                <td class="table-td text-center">
                  <div class="flex items-center justify-center gap-1.5">
                    <button v-if="editingId === t.id" @click.stop="saveEdit(t)"
                      class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-semibold bg-green-500 text-white hover:bg-green-600">
                      <CheckCircleIcon class="w-3.5 h-3.5" />
                    </button>
                    <button v-else @click.stop="startEdit(t)"
                      class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-semibold bg-blue-500 text-white hover:bg-blue-600">
                      <PencilSquareIcon class="w-3.5 h-3.5" />
                    </button>
                    <button @click.stop="deleteTable(t)"
                      class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-semibold bg-red-500 text-white hover:bg-red-600">
                      <TrashIcon class="w-3.5 h-3.5" />
                    </button>
                  </div>
                </td>
              </tr>
              <tr v-if="!tables.data?.length">
                <td colspan="7" class="table-td text-center py-12">
                  <div class="flex flex-col items-center gap-2 text-gray-400">
                    <TableCellsIcon class="w-10 h-10 opacity-30" />
                    <span>No tables found</span>
                    <button @click="showNewForm = true" class="text-amber-600 hover:underline text-sm font-medium">Create your first table →</button>
                  </div>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div class="px-5 py-3 border-t border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-sm text-gray-500 bg-gray-50/50">
        <span class="text-xs">
          Showing <strong class="text-gray-700">{{ tables.from ?? 0 }}–{{ tables.to ?? 0 }}</strong>
          of <strong class="text-gray-700">{{ tables.total ?? 0 }}</strong> records
        </span>
        <Pagination :page="page" :last-page="tables.last_page ?? 1" @change="p => { page = p; fetchData() }" />
      </div>
    </div>

    <ConfirmModal :show="!!confirmDelete" :message="confirmMessage" @confirm="doDelete" @cancel="confirmDelete = null" />
  </div>
</template>

<script setup>
import Pagination from '@/components/Pagination.vue'
import { ref, computed, onMounted, reactive } from 'vue'
import axios from 'axios'
import {
  PlusIcon, TrashIcon, MagnifyingGlassIcon,
  CheckCircleIcon, ArrowPathIcon,
  UserIcon, UserPlusIcon, CalendarDaysIcon, PencilSquareIcon,
  TableCellsIcon,
} from '@heroicons/vue/24/outline'
import ConfirmModal from '@/components/ConfirmModal.vue'

const tables          = ref({ data: [] })
const search          = ref('')
const page            = ref(1)
const statusFilter    = ref('')
const loading         = ref(false)
const confirmDelete   = ref(null)
const confirmMessage  = ref('')
const showNewForm     = ref(false)
const savingNew       = ref(false)
const newTableError   = ref('')
const editingId       = ref(null)
const editForm        = reactive({})

const newTable = reactive({
  table_number: '',
  capacity: 4,
  status: 'available',
  shape: 'rectangle',
  section: '',
  notes: '',
})

let timer = null
function debouncedFetch() { clearTimeout(timer); timer = setTimeout(() => { page.value = 1; fetchData() }, 400) }

async function fetchData() {
  loading.value = true
  try {
    const { data } = await axios.get('/api/tables', {
      params: {
        page:    page.value,
        search:  search.value,
        status:  statusFilter.value,
      },
    })
    tables.value = data
  } finally { loading.value = false }
}

function clearFilters() {
  search.value = ''; statusFilter.value = ''
  page.value = 1; fetchData()
}

async function saveNewTable() {
  savingNew.value = true; newTableError.value = ''
  try {
    await axios.post('/api/tables', {
      table_number: newTable.table_number,
      capacity: newTable.capacity,
      status: newTable.status,
      shape: newTable.shape,
      section: newTable.section || null,
      notes: newTable.notes || null,
    })
    newTable.table_number = ''
    newTable.capacity = 4
    newTable.status = 'available'
    newTable.shape = 'rectangle'
    newTable.section = ''
    newTable.notes = ''
    showNewForm.value = false
    fetchData()
  } catch (e) {
    newTableError.value = e.response?.data?.message
      ?? Object.values(e.response?.data?.errors ?? {}).flat().join(', ')
      ?? 'Could not save table'
  } finally { savingNew.value = false }
}

function startEdit(table) {
  editingId.value = table.id
  Object.assign(editForm, {
    table_number: table.table_number,
    capacity: table.capacity,
    status: table.status,
    shape: table.shape || 'rectangle',
    section: table.section || '',
    notes: table.notes,
  })
}

async function saveEdit(table) {
  try {
    await axios.put(`/api/tables/${table.id}`, editForm)
    editingId.value = null
    fetchData()
  } catch (e) {
    alert(e.response?.data?.message ?? 'Could not update table')
  }
}

function deleteTable(table) {
  confirmDelete.value  = table
  confirmMessage.value = `Delete table ${table.table_number}? This cannot be undone.`
}

async function doDelete() {
  try {
    await axios.delete(`/api/tables/${confirmDelete.value.id}`)
    confirmDelete.value = null
    fetchData()
  } catch (e) {
    confirmDelete.value = null
  }
}

const availableCount = computed(() => (tables.value.data ?? []).filter(t => t.status === 'available').length)
const occupiedCount = computed(() => (tables.value.data ?? []).filter(t => t.status === 'occupied').length)
const reservedCount = computed(() => (tables.value.data ?? []).filter(t => t.status === 'reserved').length)

function statusBadge(status) {
  return {
    available:   'bg-green-100 text-green-700',
    occupied:    'bg-orange-100 text-orange-700',
    reserved:    'bg-purple-100 text-purple-700',
    maintenance: 'bg-red-100 text-red-700',
  }[status] ?? 'bg-gray-100 text-gray-700'
}

onMounted(fetchData)
</script>
