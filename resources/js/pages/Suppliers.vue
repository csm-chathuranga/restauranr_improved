<template>
  <div class="space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center gap-3 justify-between">
      <input v-model="search" type="search" placeholder="Search suppliers…" class="form-input w-full sm:w-64" @input="debouncedFetch" />
      <button @click="openCreate" class="btn-primary flex items-center gap-2 shrink-0">
        <PlusIcon class="w-4 h-4" /> Add Supplier
      </button>
    </div>

    <!-- Mobile tiles -->
    <div class="md:hidden space-y-3">
      <div v-if="!suppliers.data?.length" class="text-center py-12 text-gray-400">No suppliers</div>
      <div v-for="s in suppliers.data" :key="s.id"
        class="bg-white rounded-2xl shadow-sm border border-gray-200 p-4 space-y-2">
        <div class="flex items-start justify-between gap-2">
          <div>
            <p class="font-semibold text-gray-800">{{ s.name }}</p>
            <p class="text-xs text-gray-500">{{ s.company || '—' }}</p>
          </div>
          <span :class="s.is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'" class="badge text-xs shrink-0">
            {{ s.is_active ? 'Active' : 'Inactive' }}
          </span>
        </div>
        <div class="text-xs text-gray-500 space-y-0.5">
          <p v-if="s.phone">📞 {{ s.phone }}</p>
          <p v-if="s.email">✉️ {{ s.email }}</p>
          <p>{{ s.products_count }} product{{ s.products_count !== 1 ? 's' : '' }}</p>
        </div>
        <div class="flex gap-2 pt-1">
          <button @click="openEdit(s)" class="flex-1 inline-flex items-center justify-center gap-1 py-1.5 rounded-lg text-xs font-semibold bg-blue-500 text-white hover:bg-blue-600">
            <PencilSquareIcon class="w-3.5 h-3.5" /> Edit
          </button>
          <button @click="del(s)" class="flex-1 inline-flex items-center justify-center gap-1 py-1.5 rounded-lg text-xs font-semibold bg-red-500 text-white hover:bg-red-600">
            <TrashIcon class="w-3.5 h-3.5" /> Delete
          </button>
        </div>
      </div>
    </div>

    <!-- Desktop table -->
    <div class="hidden md:block card p-0 overflow-hidden">
      <table class="w-full">
        <thead class="bg-gray-50 border-b"><tr>
          <th class="table-th">Name</th><th class="table-th">Company</th>
          <th class="table-th">Email</th><th class="table-th">Phone</th>
          <th class="table-th">Products</th><th class="table-th">Status</th>
          <th class="table-th">Actions</th>
        </tr></thead>
        <tbody class="divide-y divide-gray-100">
          <tr v-for="s in suppliers.data" :key="s.id" class="hover:bg-gray-50">
            <td class="table-td font-medium">{{ s.name }}</td>
            <td class="table-td text-gray-500">{{ s.company }}</td>
            <td class="table-td">{{ s.email }}</td>
            <td class="table-td">{{ s.phone }}</td>
            <td class="table-td">{{ s.products_count }}</td>
            <td class="table-td">
              <span :class="s.is_active ? 'badge bg-green-100 text-green-700' : 'badge bg-gray-100 text-gray-500'">
                {{ s.is_active ? 'Active' : 'Inactive' }}
              </span>
            </td>
            <td class="table-td"><div class="flex gap-2">
            <button @click="openEdit(s)" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-blue-500 text-white hover:bg-blue-600">
              <PencilSquareIcon class="w-3.5 h-3.5" /> Edit
            </button>
            <button @click="del(s)" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-red-500 text-white hover:bg-red-600">
              <TrashIcon class="w-3.5 h-3.5" /> Delete
            </button>
            </div></td>
          </tr>
          <tr v-if="!suppliers.data?.length"><td colspan="7" class="table-td text-center text-gray-400 py-8">No suppliers</td></tr>
        </tbody>
      </table>
    </div>

    <!-- Modal -->
    <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
      <div class="bg-white rounded-xl shadow-xl overflow-hidden w-full max-w-lg p-6">
        <h3 class="text-lg font-semibold mb-4">{{ editing ? 'Edit' : 'Add' }} Supplier</h3>
        <div class="grid grid-cols-2 gap-3">
          <div><label class="form-label">Name *</label><input v-model="form.name" required class="form-input" /></div>
          <div><label class="form-label">Company</label><input v-model="form.company" class="form-input" /></div>
          <div><label class="form-label">Email</label><input v-model="form.email" type="email" class="form-input" /></div>
          <div><label class="form-label">Phone</label><input v-model="form.phone" class="form-input" /></div>
          <div><label class="form-label">City</label><input v-model="form.city" class="form-input" /></div>
          <div><label class="form-label">Country</label><input v-model="form.country" class="form-input" /></div>
          <div class="col-span-2"><label class="form-label">Address</label><textarea v-model="form.address" rows="2" class="form-input"></textarea></div>
          <div class="col-span-2"><label class="form-label">Notes</label><textarea v-model="form.notes" rows="2" class="form-input"></textarea></div>
          <div class="col-span-2"><label class="flex items-center gap-2 text-sm"><input type="checkbox" v-model="form.is_active" class="rounded text-gold-600" /> Active</label></div>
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
import { ref, reactive, onMounted } from 'vue'
import axios from 'axios'
import { PlusIcon, PencilSquareIcon, TrashIcon } from '@heroicons/vue/24/outline'
import ConfirmModal from '@/components/ConfirmModal.vue'

const suppliers     = ref({ data: [] })
const search        = ref(''); const page = ref(1)
const showModal     = ref(false); const editing = ref(null)
const saving        = ref(false); const error   = ref('')
const confirmDelete  = ref(null)
const confirmMessage = ref('')
const form      = reactive({ name:'',company:'',email:'',phone:'',address:'',city:'',country:'',is_active:true,notes:'' })

let debounceTimer = null
function debouncedFetch() { clearTimeout(debounceTimer); debounceTimer = setTimeout(() => { page.value=1; fetch() }, 400) }

async function fetch() {
  const { data } = await axios.get('/api/suppliers', { params: { page: page.value, search: search.value } })
  suppliers.value = data
}

function openCreate() { editing.value=null; Object.assign(form,{name:'',company:'',email:'',phone:'',address:'',city:'',country:'',is_active:true,notes:''}); showModal.value=true }
function openEdit(s)  { editing.value=s; Object.assign(form,s); showModal.value=true }

async function save() {
  saving.value=true; error.value=''
  try {
    if (editing.value) await axios.put(`/api/suppliers/${editing.value.id}`, form)
    else               await axios.post('/api/suppliers', form)
    showModal.value=false; fetch()
  } catch(e) { error.value = Object.values(e.response?.data?.errors??{}).flat().join(', ')||'Error' }
  finally { saving.value=false }
}

function del(s) {
  confirmDelete.value  = s
  confirmMessage.value = `Delete "${s.name}"? This cannot be undone.`
}

async function doDelete() {
  await axios.delete(`/api/suppliers/${confirmDelete.value.id}`)
  confirmDelete.value = null
  fetch()
}

onMounted(fetch)
</script>
