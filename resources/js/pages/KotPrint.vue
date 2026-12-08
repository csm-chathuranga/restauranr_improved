<template>
  <div id="kot-root">
    <div v-for="(kot, idx) in kots" :key="idx" class="kot-block">
      <div class="kot-header">KITCHEN ORDER TICKET</div>
      <div class="kot-header kot-number">{{ kot.kot_number }}</div>
      <div class="kot-rule"></div>
      <div class="kot-meta"><span>Station</span><strong>{{ kot.station.toUpperCase() }}</strong></div>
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
      <div v-if="idx < kots.length - 1" style="page-break-after:always;"></div>
    </div>
  </div>
</template>

<script setup>
import { onMounted } from 'vue'

const rawData = JSON.parse(localStorage.getItem('__pendingKot') || 'null')
localStorage.removeItem('__pendingKot')
const data = rawData || {}
const kots = data.kots || []

onMounted(async () => {
  if (!kots.length) { window.close(); return }

  await new Promise(r => setTimeout(r, 300)) // let page render

  if (window.electronAPI?.printKotHtml) {
    // Capture rendered HTML + styles for silent printing in a hidden Electron window
    const styles = [...document.styleSheets].map(ss => {
      try { return [...ss.cssRules].map(r => r.cssText).join('\n') } catch { return '' }
    }).join('\n')
    const body = document.getElementById('kot-root')?.outerHTML || ''
    const html = `<!DOCTYPE html><html><head><meta charset="utf-8"><style>${styles}</style></head><body>${body}</body></html>`
    await window.electronAPI.printKotHtml(html)
    window.close()
  } else {
    window.print()
    window.close()
  }
})
</script>

<style>
html, body {
  margin: 0;
  padding: 0;
  background: #fff;
}

#kot-root {
  font-family: 'Courier New', Courier, monospace;
  font-size: 9pt;
  line-height: 1.15;
  color: #000;
  background: #fff;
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

.kot-item-main strong:last-child {
  flex-shrink: 0;
}

.kot-item {
  margin-bottom: 1mm;
}

.kot-item-detail {
  margin-top: 0.5mm;
  padding-left: 3mm;
}

@media print {
  html, body { margin: 0 !important; padding: 0 !important; }
  .kot-block { width: 75mm !important; }
}
</style>
