import { defineStore } from 'pinia'
import { ref } from 'vue'

export const useUiStore = defineStore('ui', () => {
  const shiftModalOpen = ref(false)
  const darkMode = ref(localStorage.getItem('dark_mode') === 'true')

  function openShiftModal() {
    shiftModalOpen.value = true
  }

  function closeShiftModal() {
    shiftModalOpen.value = false
  }

  function toggleDarkMode() {
    darkMode.value = !darkMode.value
    localStorage.setItem('dark_mode', darkMode.value)
  }

  return { shiftModalOpen, openShiftModal, closeShiftModal, darkMode, toggleDarkMode }
})
