<template>
  <div class="space-y-6">
    <div class="flex items-center justify-between">
      <div>
        <h2 class="text-xl font-semibold text-gray-800">User Management</h2>
        <p class="text-sm text-gray-500 mt-0.5">Manage users, roles, permissions, and branch assignments</p>
      </div>
      <button @click="openModal(null)" class="btn-primary flex items-center gap-2">
        <PlusIcon class="w-4 h-4" /> Add User
      </button>
    </div>

    <!-- My Profile -->
    <div class="card">
      <div class="flex items-center gap-3 mb-4">
        <div class="w-10 h-10 rounded-full bg-amber-500 flex items-center justify-center text-lg font-bold text-white shrink-0">
          {{ authUser?.name?.charAt(0)?.toUpperCase() }}
        </div>
        <div>
          <p class="text-sm font-semibold text-gray-800">My Profile</p>
          <p class="text-xs text-gray-400">{{ authUser?.email }} · {{ authUser?.role }}</p>
        </div>
      </div>
      <form @submit.prevent="saveProfile" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div>
          <label class="form-label">Full Name *</label>
          <input v-model="profile.name" required class="form-input" />
        </div>
        <div>
          <label class="form-label">Email *</label>
          <input v-model="profile.email" type="text" required class="form-input" />
        </div>
        <div>
          <label class="form-label">New Password <span class="text-gray-400 font-normal">(blank = keep)</span></label>
          <input v-model="profile.password" type="password" minlength="3" class="form-input" placeholder="Min 3 chars" />
        </div>
        <div class="sm:col-span-3 flex items-center gap-3">
          <button type="submit" :disabled="profileSaving" class="btn-primary px-5">
            {{ profileSaving ? 'Saving…' : 'Update My Profile' }}
          </button>
          <span v-if="profileSuccess" class="text-sm text-green-600">{{ profileSuccess }}</span>
          <span v-if="profileError" class="text-sm text-red-600">{{ profileError }}</span>
        </div>
      </form>
    </div>

    <!-- Filters -->
    <div class="card flex gap-3 flex-wrap">
      <input v-model="search" placeholder="Search name or email…" class="form-input flex-1 min-w-48" @input="load" />
      <select v-model="filterRole" class="form-input w-40" @change="load">
        <option value="">All Roles</option>
        <option v-for="role in roleOptions" :key="role.value" :value="role.value">{{ role.label }}</option>
      </select>
      <select v-model="filterBranch" class="form-input w-48" @change="load">
        <option value="">All Branches</option>
        <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
      </select>
    </div>

    <!-- Mobile tiles -->
    <div class="md:hidden space-y-3">
      <div v-if="!users.length" class="text-center py-12 text-gray-400">No users found</div>
      <div v-for="u in users" :key="u.id"
        class="bg-white rounded-2xl shadow-sm border border-gray-200 p-4 space-y-2">
        <div class="flex items-start justify-between gap-2">
          <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-full flex items-center justify-center text-white text-sm font-bold shrink-0"
              style="background:linear-gradient(135deg,#f59e0b,#ea580c)">
              {{ u.name?.charAt(0)?.toUpperCase() }}
            </div>
            <div>
              <p class="font-semibold text-gray-800 text-sm">{{ u.name }}</p>
              <p class="text-xs text-gray-400">{{ u.email }}</p>
            </div>
          </div>
          <span :class="u.is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'" class="badge text-xs shrink-0">
            {{ u.is_active ? 'Active' : 'Inactive' }}
          </span>
        </div>
        <div class="flex flex-wrap gap-1">
          <span :class="roleClass(u.role)" class="badge capitalize text-xs">{{ roleLabel(u.role) }}</span>
          <span v-if="u.branch?.name" class="badge bg-gray-100 text-gray-600 text-xs">{{ u.branch.name }}</span>
          <span v-if="u.is_super_admin" class="badge bg-purple-100 text-purple-700 text-xs">⭐ Super Admin</span>
          <span v-if="u.can_delete_transactions" class="badge bg-red-100 text-red-700 text-xs">Delete Txn</span>
        </div>
        <div class="flex gap-2 pt-1">
          <button @click="openModal(u)" class="flex-1 inline-flex items-center justify-center gap-1 py-1.5 rounded-lg text-xs font-semibold bg-blue-500 text-white hover:bg-blue-600">
            <PencilSquareIcon class="w-3.5 h-3.5" /> Edit
          </button>
          <button v-if="u.id !== authUser?.id" @click="deleteUser(u)" class="flex-1 inline-flex items-center justify-center gap-1 py-1.5 rounded-lg text-xs font-semibold bg-red-500 text-white hover:bg-red-600">
            <TrashIcon class="w-3.5 h-3.5" /> Delete
          </button>
        </div>
      </div>
    </div>

    <!-- Desktop table -->
    <div class="hidden md:block card p-0 overflow-hidden">
      <table class="w-full">
        <thead class="bg-gray-50 border-b">
          <tr>
            <th class="table-th">Name</th>
            <th class="table-th">Email</th>
            <th class="table-th">Role</th>
            <th class="table-th">Branch</th>
            <th class="table-th">Permissions</th>
            <th class="table-th">Status</th>
            <th class="table-th text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <tr v-for="u in users" :key="u.id" class="hover:bg-gray-50">
            <td class="table-td font-medium">{{ u.name }}</td>
            <td class="table-td text-gray-500 text-sm">{{ u.email }}</td>
            <td class="table-td">
              <span :class="roleClass(u.role)" class="badge capitalize">
                {{ roleLabel(u.role) }}
              </span>
            </td>
            <td class="table-td text-sm text-gray-600">{{ u.branch?.name ?? '—' }}</td>
            <td class="table-td">
              <div class="flex gap-1 flex-wrap">
                <span v-if="u.is_super_admin" class="badge bg-purple-100 text-purple-700 text-xs">⭐ Super Admin</span>
                <span v-if="u.can_override_gold_rate" class="badge bg-gold-100 text-gold-700 text-xs">Rate Override</span>
                <span v-if="u.can_delete_transactions" class="badge bg-red-100 text-red-700 text-xs">Delete Txn</span>
                <span v-if="u.role === 'cashier'" class="badge bg-blue-100 text-blue-700 text-xs">Sell Items</span>
                <span v-if="u.role === 'store_keeper'" class="badge bg-emerald-100 text-emerald-700 text-xs">Stock In</span>
                <span v-if="u.role === 'manager'" class="badge bg-amber-100 text-amber-700 text-xs">Approve</span>
                <span v-if="!u.is_super_admin && !u.can_override_gold_rate && !u.can_delete_transactions && u.role !== 'admin' && u.role !== 'owner'" class="text-xs text-gray-400">Standard</span>
              </div>
            </td>
            <td class="table-td">
              <span :class="u.is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'" class="badge">
                {{ u.is_active ? 'Active' : 'Inactive' }}
              </span>
            </td>
            <td class="table-td text-right">
              <div class="flex justify-end gap-1.5">
                <button @click="openModal(u)"
                  class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-blue-500 text-white hover:bg-blue-600">
                  <PencilSquareIcon class="w-3.5 h-3.5" /> Edit
                </button>
                <button v-if="u.id !== authUser?.id" @click="deleteUser(u)"
                  class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-red-500 text-white hover:bg-red-600">
                  <TrashIcon class="w-3.5 h-3.5" /> Delete
                </button>
              </div>
            </td>
          </tr>
          <tr v-if="!users.length">
            <td colspan="7" class="table-td text-center text-gray-400 py-8">No users found</td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Modal -->
    <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <div class="bg-white rounded-xl shadow-xl overflow-hidden w-full max-w-lg">
        <div class="flex items-center justify-between px-6 py-4 border-b">
          <h3 class="font-semibold text-gray-800">{{ editing ? 'Edit User' : 'Add User' }}</h3>
          <button @click="showModal = false" class="text-gray-400 hover:text-gray-600">✕</button>
        </div>
        <form @submit.prevent="save" class="p-6 space-y-4">
          <div class="grid grid-cols-2 gap-4">
            <div class="col-span-2">
              <label class="form-label">Full Name *</label>
              <input v-model="form.name" required class="form-input" />
            </div>
            <div class="col-span-2">
              <label class="form-label">Email *</label>
              <input v-model="form.email" type="text" required class="form-input" />
            </div>
            <div class="col-span-2">
              <label class="form-label">{{ editing ? 'New Password (leave blank to keep)' : 'Password *' }}</label>
              <input v-model="form.password" type="password" :required="!editing" minlength="3" class="form-input" />
            </div>
            <div>
              <label class="form-label">Role *</label>
              <select v-model="form.role" required class="form-input">
                <option v-for="role in roleOptions" :key="role.value" :value="role.value">{{ role.label }}</option>
              </select>
            </div>
            <div>
              <label class="form-label">Branch</label>
              <select v-model="form.branch_id" class="form-input">
                <option :value="null">— None —</option>
                <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
              </select>
            </div>
          </div>

          <!-- Permissions -->
          <div class="border-t pt-4 space-y-3">
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Extra Permissions</p>
            <label class="flex items-center gap-3 cursor-pointer select-none">
              <input type="checkbox" v-model="form.can_override_gold_rate" class="w-4 h-4 rounded text-gold-600" />
              <div>
                <p class="text-sm font-medium text-gray-700">Can Override Price Matrix</p>
                <p class="text-xs text-gray-400">Allow price control even without owner/admin role</p>
              </div>
            </label>
            <label class="flex items-center gap-3 cursor-pointer select-none">
              <input type="checkbox" v-model="form.can_delete_transactions" class="w-4 h-4 rounded text-red-500" />
              <div>
                <p class="text-sm font-medium text-gray-700">Can Void Bills</p>
                <p class="text-xs text-gray-400">Allow deleting or voiding transactions</p>
              </div>
            </label>
            <label class="flex items-center gap-3 cursor-pointer select-none">
              <input type="checkbox" v-model="form.is_active" class="w-4 h-4 rounded text-green-500" />
              <div>
                <p class="text-sm font-medium text-gray-700">Active</p>
                <p class="text-xs text-gray-400">Inactive users cannot log in</p>
              </div>
            </label>
            <!-- Super Admin — only visible to current super admin -->
            <label v-if="authUser?.is_super_admin" class="flex items-center gap-3 cursor-pointer select-none border-t pt-3">
              <input type="checkbox" v-model="form.is_super_admin" class="w-4 h-4 rounded text-purple-600" />
              <div>
                <p class="text-sm font-medium text-purple-700">Super Admin</p>
                <p class="text-xs text-gray-400">Can manage role feature access for all roles</p>
              </div>
            </label>
          </div>

          <p v-if="formError" class="text-sm text-red-600 bg-red-50 px-3 py-2 rounded-lg">{{ formError }}</p>

          <div class="flex gap-3 pt-2">
            <button type="button" @click="showModal = false" class="btn-secondary flex-1">Cancel</button>
            <button type="submit" :disabled="saving" class="btn-primary flex-1">
              {{ saving ? 'Saving…' : (editing ? 'Update User' : 'Create User') }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <ConfirmModal :show="!!confirmDelete" :message="confirmMessage" @confirm="doDelete" @cancel="confirmDelete = null" />
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { PlusIcon, PencilSquareIcon, TrashIcon } from '@heroicons/vue/24/outline'
import { useAuthStore } from '@/stores/auth'
import ConfirmModal from '@/components/ConfirmModal.vue'
import axios from 'axios'

const auth     = useAuthStore()
const authUser = auth.user

// ── My Profile ────────────────────────────────────────────
const profile = reactive({ name: authUser?.name ?? '', email: authUser?.email ?? '', password: '' })
const profileSaving = ref(false)
const profileError  = ref('')
const profileSuccess = ref('')

async function saveProfile() {
  profileSaving.value = true; profileError.value = ''; profileSuccess.value = ''
  try {
    const { data } = await axios.put('/api/profile', profile)
    auth.user = data
    profile.password = ''
    profileSuccess.value = 'Profile updated.'
    setTimeout(() => { profileSuccess.value = '' }, 3000)
  } catch (e) {
    profileError.value = e.response?.data?.message
      ?? Object.values(e.response?.data?.errors ?? {}).flat().join(', ')
  } finally { profileSaving.value = false }
}

const users       = ref([])
const branches    = ref([])
const showModal      = ref(false)
const editing        = ref(null)
const saving         = ref(false)
const formError      = ref('')
const confirmDelete  = ref(null)
const confirmMessage = ref('')
const search      = ref('')
const filterRole   = ref('')
const filterBranch = ref('')
const roleOptions = [
  { value: 'owner', label: 'Owner' },
  { value: 'admin', label: 'Admin' },
  { value: 'manager', label: 'Manager' },
  { value: 'cashier', label: 'Cashier' },
  { value: 'store_keeper', label: 'Store Keeper' },
  { value: 'waiter', label: 'Waiter' },
  { value: 'kitchen', label: 'Kitchen' },
]

const form = reactive({
  name: '', email: '', password: '', role: 'cashier', branch_id: null,
  can_override_gold_rate: false, can_delete_transactions: false, is_active: true, is_super_admin: false,
})

async function load() {
  const { data } = await axios.get('/api/users', { params: {
    search: search.value, role: filterRole.value, branch_id: filterBranch.value
  }})
  users.value = data.data
}

function openModal(user) {
  editing.value   = user
  formError.value = ''
  Object.assign(form, {
    name: user?.name ?? '', email: user?.email ?? '', password: '',
    role: user?.role ?? 'cashier', branch_id: user?.branch_id ?? null,
    can_override_gold_rate: user?.can_override_gold_rate ?? false,
    can_delete_transactions: user?.can_delete_transactions ?? false,
    is_active: user?.is_active ?? true,
    is_super_admin: user?.is_super_admin ?? false,
  })
  showModal.value = true
}

function roleLabel(role) {
  return roleOptions.find(r => r.value === role)?.label ?? role
}

function roleClass(role) {
  return {
    owner: 'bg-slate-200 text-slate-800',
    admin: 'bg-purple-100 text-purple-700',
    manager: 'bg-amber-100 text-amber-700',
    cashier: 'bg-blue-100 text-blue-700',
    store_keeper: 'bg-emerald-100 text-emerald-700',
    waiter: 'bg-teal-100 text-teal-700',
    kitchen: 'bg-orange-100 text-orange-700',
  }[role] ?? 'bg-gray-100 text-gray-700'
}

async function save() {
  saving.value = true; formError.value = ''
  try {
    if (editing.value) {
      await axios.put(`/api/users/${editing.value.id}`, form)
    } else {
      await axios.post('/api/users', form)
    }
    showModal.value = false
    load()
  } catch (e) {
    formError.value = e.response?.data?.message ?? Object.values(e.response?.data?.errors ?? {}).flat().join(', ')
  } finally { saving.value = false }
}

function deleteUser(user) {
  confirmDelete.value  = user
  confirmMessage.value = `Delete user "${user.name}"? This cannot be undone.`
}

async function doDelete() {
  try {
    await axios.delete(`/api/users/${confirmDelete.value.id}`)
    confirmDelete.value = null
    load()
  } catch (e) {
    formError.value     = e.response?.data?.message ?? 'Error deleting user'
    confirmDelete.value = null
  }
}

onMounted(async () => {
  const [, b] = await Promise.all([load(), axios.get('/api/branches')])
  branches.value = b.data
})
</script>
