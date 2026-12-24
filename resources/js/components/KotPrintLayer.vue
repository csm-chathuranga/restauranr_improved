<template>
  <Teleport to="body">
    <div v-if="visible" id="kot-print-layer">
      <div v-for="(kot, idx) in data.kots" :key="idx" class="kot-block">
        <div class="kot-header">KITCHEN ORDER TICKET</div>
        <div class="kot-header kot-number">{{ kot.kot_number }}</div>
        <div class="kot-rule"></div>
        <div class="kot-meta"><span>Station</span><strong>{{ (kot.station || '').toUpperCase() }}</strong></div>
        <div v-if="data.invoice" class="kot-meta"><span>Order</span><strong>{{ data.invoice }}</strong></div>
        <div class="kot-meta"><span>Type</span><strong>DINE IN</strong></div>
        <div v-if="data.table" class="kot-meta"><span>Table</span><strong>{{ data.table }}</strong></div>
        <div class="kot-meta"><span>Time</span><strong>{{ data.sent_at }}</strong></div>
        <div class="kot-rule"></div>
        <div v-for="(item, i) in kot.items" :key="i" class="kot-item">
          <div class="kot-item-main">
            <strong>{{ i + 1 }}. {{ item.name }}</strong>
            <strong>&times; {{ item.quantity }}</strong>
          </div>
          <div v-if="item.special_instructions" class="kot-item-detail">{{ item.special_instructions }}</div>
        </div>
        <div class="kot-rule"></div>
        <div class="kot-footer">KITCHEN COPY</div>
        <div v-if="idx < data.kots.length - 1" style="page-break-after:always;"></div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { ref, watch, nextTick } from 'vue'
import { useCacheStore } from '@/stores/cache'

const cache = useCacheStore()
const data = ref(null)
const visible = ref(false)

watch(() => cache.pendingKot, async (val) => {
  if (!val) return
  data.value = val

  // Cover the entire screen with the KOT (white overlay over the app)
  visible.value = true
  await nextTick()
  await new Promise(r => setTimeout(r, 300))

  try {
    if (window.electronAPI?.printKot) {
      await window.electronAPI.printKot()
    } else {
      window.print()
    }
  } catch (e) {
    console.error('KOT print failed:', e)
  } finally {
    // Always release the full-screen overlay, even when the printer fails
    visible.value = false
    data.value = null
    cache.takePendingKot()
  }
})
</script>

<style>
#kot-print-layer {
  position: fixed;
  top: 0; left: 0;
  width: 100vw; height: 100vh;
  background: #fff;
  z-index: 999999;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  padding: 4mm;
  box-sizing: border-box;
  overflow: auto;
  font-family: 'Courier New', Courier, monospace;
  font-size: 9pt;
  line-height: 1.15;
  color: #000;
}

.kot-block {
  width: 75mm;
  box-sizing: border-box;
  padding: 1mm 7mm 1mm 3mm;
}

.kot-header, .kot-footer {
  text-align: center;
  font-weight: bold;
  font-size: 11pt;
  margin-bottom: 1mm;
}

.kot-number {
  font-size: 18pt;
  letter-spacing: 2px;
}

.kot-rule {
  border-top: 1px dashed #000;
  margin: 1.5mm 0;
}

.kot-meta, .kot-item-main {
  display: flex;
  justify-content: space-between;
  gap: 4mm;
  min-width: 0;
  overflow-wrap: anywhere;
}

.kot-item-main strong:last-child { flex-shrink: 0; }
.kot-item { margin-bottom: 1mm; }
.kot-item-detail { margin-top: 0.5mm; padding-left: 3mm; }
</style>
