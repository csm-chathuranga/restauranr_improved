<template>
  <div class="space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center gap-3 justify-between">
      <input v-model="search" type="search" placeholder="Search customers…" class="form-input w-full sm:w-64" @input="debouncedFetch" />
      <button @click="openCreate" class="btn-primary flex items-center gap-2 shrink-0">
        <PlusIcon class="w-4 h-4" /> Add Customer
      </button>
    </div>

    <!-- Mobile tiles -->
    <div class="md:hidden space-y-3">
      <div v-if="!customers.data?.length" class="text-center py-12 text-gray-400">No customers</div>
      <div v-for="c in customers.data" :key="c.id"
        class="bg-white rounded-2xl shadow-sm border border-gray-200 p-4 space-y-2">
        <div class="flex items-start justify-between gap-2">
          <div>
            <p class="font-semibold text-gray-800">{{ c.name }}</p>
            <p class="text-xs text-gray-500">{{ c.phone || '—' }}</p>
            <p class="text-xs text-gray-400">{{ c.email || '—' }}</p>
          </div>
          <div class="flex flex-col items-end gap-1 shrink-0">
            <span v-if="c.kyc_verified" class="badge bg-green-100 text-green-700 text-xs">✓ Verified</span>
            <span v-else-if="c.id_number" class="badge bg-yellow-100 text-yellow-700 text-xs">ID on file</span>
            <span class="text-xs text-gray-400">{{ c.sales_count }} sale{{ c.sales_count !== 1 ? 's' : '' }}</span>
          </div>
        </div>
        <p v-if="c.city" class="text-xs text-gray-500">📍 {{ c.city }}</p>
        <div class="flex gap-2 pt-1">
          <button @click="openEdit(c)" class="flex-1 inline-flex items-center justify-center gap-1 py-1.5 rounded-lg text-xs font-semibold bg-blue-500 text-white hover:bg-blue-600">
            <PencilSquareIcon class="w-3.5 h-3.5" /> Edit
          </button>
          <button @click="del(c)" class="flex-1 inline-flex items-center justify-center gap-1 py-1.5 rounded-lg text-xs font-semibold bg-red-500 text-white hover:bg-red-600">
            <TrashIcon class="w-3.5 h-3.5" /> Delete
          </button>
        </div>
      </div>
      <div class="flex justify-between items-center text-xs text-gray-500 pt-1">
        <span>{{ customers.total ?? 0 }} customers</span>
        <Pagination :page="page" :last-page="customers.last_page ?? 1" @change="p => { page = p; fetch() }" />
      </div>
    </div>

    <!-- Desktop table -->
    <div class="hidden md:block card p-0 overflow-hidden">
      <table class="w-full">
        <thead class="bg-gray-50 border-b"><tr>
          <th class="table-th">Name</th><th class="table-th">Email</th>
          <th class="table-th">Phone</th><th class="table-th">City</th>
          <th class="table-th">KYC</th><th class="table-th">Sales</th><th class="table-th">Actions</th>
        </tr></thead>
        <tbody class="divide-y divide-gray-100">
          <tr v-for="c in customers.data" :key="c.id" class="hover:bg-gray-50">
            <td class="table-td font-medium">{{ c.name }}</td>
            <td class="table-td text-gray-500">{{ c.email }}</td>
            <td class="table-td">{{ c.phone }}</td>
            <td class="table-td">{{ c.city }}</td>
            <td class="table-td">
              <span v-if="c.kyc_verified" class="badge bg-green-100 text-green-700 text-xs">✓ Verified</span>
              <span v-else-if="c.id_number" class="badge bg-yellow-100 text-yellow-700 text-xs">ID on file</span>
              <span v-else class="text-gray-300 text-xs">—</span>
            </td>
            <td class="table-td">{{ c.sales_count }}</td>
            <td class="table-td"><div class="flex gap-2">
            <button @click="openEdit(c)" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-blue-500 text-white hover:bg-blue-600">
              <PencilSquareIcon class="w-3.5 h-3.5" /> Edit
            </button>
            <button @click="del(c)" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-red-500 text-white hover:bg-red-600">
              <TrashIcon class="w-3.5 h-3.5" /> Delete
            </button>
            </div></td>
          </tr>
          <tr v-if="!customers.data?.length"><td colspan="6" class="table-td text-center text-gray-400 py-8">No customers</td></tr>
        </tbody>
      </table>
      <div class="px-4 py-3 border-t flex justify-between text-sm text-gray-600">
        <span>{{ customers.total ?? 0 }} customers</span>
        <Pagination :page="page" :last-page="customers.last_page ?? 1" @change="p => { page = p; fetch() }" />
      </div>
    </div>

    <!-- Modal -->
    <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
      <div class="bg-white rounded-xl shadow-xl overflow-hidden w-full max-w-lg p-6">
        <h3 class="text-lg font-semibold mb-4">{{ editing ? 'Edit' : 'Add' }} Customer</h3>
        <div class="grid grid-cols-2 gap-3">
          <div class="col-span-2"><label class="form-label">Name *</label><input v-model="form.name" required class="form-input" /></div>
          <div><label class="form-label">Email</label><input v-model="form.email" type="email" class="form-input" /></div>
          <div><label class="form-label">Phone</label><input v-model="form.phone" class="form-input" /></div>
          <div><label class="form-label">City</label><input v-model="form.city" class="form-input" /></div>
          <div><label class="form-label">Country</label><input v-model="form.country" class="form-input" /></div>
          <div><label class="form-label">Date of Birth</label><input v-model="form.date_of_birth" type="date" class="form-input" /></div>
          <div><label class="form-label">Gender</label>
            <select v-model="form.gender" class="form-input">
              <option value="">—</option><option value="male">Male</option><option value="female">Female</option><option value="other">Other</option>
            </select>
          </div>
          <div class="col-span-2"><label class="form-label">Address</label><textarea v-model="form.address" rows="2" class="form-input"></textarea></div>
          <div class="col-span-2"><label class="form-label">Notes</label><textarea v-model="form.notes" rows="2" class="form-input"></textarea></div>

          <!-- KYC / ID Section -->
          <div class="col-span-2 border-t pt-4">
            <p class="text-sm font-semibold text-gray-700 mb-3">KYC / ID Verification</p>
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="form-label">ID Type</label>
                <select v-model="form.id_type" class="form-input">
                  <option value="">None / Not provided</option>
                  <option value="nic">NIC (National ID)</option>
                  <option value="passport">Passport</option>
                  <option value="driving_license">Driving License</option>
                  <option value="other">Other</option>
                </select>
              </div>
              <div>
                <label class="form-label">ID Number</label>
                <input v-model="form.id_number" class="form-input" placeholder="e.g. 199012345678" />
              </div>
              <div>
                <label class="form-label">ID Expiry Date</label>
                <input v-model="form.id_expiry" type="date" class="form-input" />
              </div>
              <div class="flex flex-col justify-end">
                <label class="flex items-center gap-2 text-sm cursor-pointer">
                  <input type="checkbox" v-model="form.kyc_verified" class="rounded text-gold-600" />
                  <span class="font-medium">KYC Verified</span>
                </label>
                <p class="text-xs text-gray-400 mt-1">Check once ID has been physically sighted</p>
              </div>
              <div class="col-span-2">
                <label class="form-label">KYC Notes</label>
                <textarea v-model="form.kyc_notes" rows="2" class="form-input" placeholder="e.g. ID sighted and photocopied on 2026-05-07…"></textarea>
              </div>
            </div>
          </div>
        </div>
        <p v-if="error" class="text-sm text-red-600 mt-2">{{ error }}</p>
        <div class="flex justify-end gap-3 mt-5">
          <button @click="showModal=false" class="btn-secondary">Cancel</button>
          <button @click="save" :disabled="saving" class="btn-primary">{{ saving ? 'Saving…' : 'Save' }}</button>
        </div>
      </div>
    </div>

    <ConfirmModal :show="!!confirmDelete" :message="confirmMessage" @confirm="doDelete" @cancel="confirmDelete = null" />
  </div>
</template>

<script setup>
import Pagination from '@/components/Pagination.vue'
import { ref, reactive, onMounted } from 'vue'
import axios from 'axios'
import { PlusIcon, PencilSquareIcon, TrashIcon } from '@heroicons/vue/24/outline'
import ConfirmModal from '@/components/ConfirmModal.vue'

const customers     = ref({ data: [] })
const search        = ref(''); const page = ref(1)
const showModal     = ref(false); const editing = ref(null)
const saving        = ref(false); const error   = ref('')
const confirmDelete  = ref(null)
const confirmMessage = ref('')
const form      = reactive({ name:'',email:'',phone:'',address:'',city:'',country:'',date_of_birth:'',gender:'',notes:'', id_type:'',id_number:'',id_expiry:'',kyc_verified:false,kyc_notes:'' })

let debounceTimer = null
function debouncedFetch() { clearTimeout(debounceTimer); debounceTimer = setTimeout(() => { page.value=1; fetch() }, 400) }

async function fetch() {
  const { data } = await axios.get('/api/customers', { params: { page: page.value, search: search.value } })
  customers.value = data
}

function openCreate() { editing.value=null; Object.assign(form,{name:'',email:'',phone:'',address:'',city:'',country:'',date_of_birth:'',gender:'',notes:'',id_type:'',id_number:'',id_expiry:'',kyc_verified:false,kyc_notes:''}); showModal.value=true }
function openEdit(c)  { editing.value=c; Object.assign(form,c); showModal.value=true }

async function save() {
  saving.value=true; error.value=''
  try {
    if (editing.value) await axios.put(`/api/customers/${editing.value.id}`, form)
    else               await axios.post('/api/customers', form)
    showModal.value=false; fetch()
  } catch(e) { error.value = Object.values(e.response?.data?.errors??{}).flat().join(', ')||'Error' }
  finally { saving.value=false }
}

function del(c) {
  confirmDelete.value  = c
  confirmMessage.value = `Delete "${c.name}"? This cannot be undone.`
}

async function doDelete() {
  await axios.delete(`/api/customers/${confirmDelete.value.id}`)
  confirmDelete.value = null
  fetch()
}

onMounted(fetch)
</script>
