<template>
  <router-view />
</template>

<script setup>
import { onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import axios from 'axios'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'

const auth   = useAuthStore()
const ui     = useUiStore()
const router = useRouter()

function applyDark(val) {
  document.documentElement.classList.toggle('dark', val)
}

watch(() => ui.darkMode, applyDark, { immediate: true })

let handlingAuth = false
axios.interceptors.response.use(
  res => res,
  async err => {
    if (err.response?.status === 401 && !handlingAuth && !err.config?.url?.includes('/login') && !err.config?.url?.includes('/logout')) {
      handlingAuth = true
      try {
        await auth.logout()
        router.push('/login')
      } finally {
        handlingAuth = false
      }
    }
    return Promise.reject(err)
  }
)

onMounted(() => {
  auth.refreshUser()
})
</script>
