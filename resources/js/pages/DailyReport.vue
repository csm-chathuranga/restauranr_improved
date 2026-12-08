<template>
  <div class="flex flex-col" style="height:calc(100vh - 60px); background:#f1f5f9">

    <!-- Toolbar -->
    <div class="no-print flex items-center gap-3 px-4 py-2.5 bg-white border-b border-gray-200 shrink-0 shadow-sm flex-wrap">
      <input type="date" v-model="selectedDate"
        class="border border-gray-200 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-amber-400" />
      <button @click="loadAll" :disabled="loading"
        class="px-4 py-1.5 bg-amber-500 hover:bg-amber-600 disabled:opacity-60 text-white rounded-lg text-sm font-semibold">
        {{ loading ? 'Loading…' : 'Load' }}
      </button>
      <span class="text-sm text-gray-500 font-medium">{{ formatDateLabel(selectedDate) }}</span>
    </div>

    <!-- Body -->
    <div class="flex flex-1 overflow-hidden">

      <!-- LEFT: thermal receipt -->
      <div class="shrink-0 overflow-y-auto p-4" style="width:320px; background:#e5e7eb;">
        <div v-if="loading" class="flex items-center justify-center h-40 text-gray-400">
          <ArrowPathIcon class="w-5 h-5 animate-spin mr-2" /> Loading…
        </div>
        <div v-else-if="!report" class="text-center py-16 text-gray-400 text-sm">
          Select a date and click Load.
        </div>
        <div v-else>
        <div id="daily-report-wrapper">
          <div id="daily-report" class="report-paper">
            <div style="text-align:center; margin-bottom:6px;">
              <div style="font-size:17px;font-weight:800;letter-spacing:1px;text-transform:uppercase;">{{ restaurantName }}</div>
              <div style="font-size:13px;font-weight:800;margin-top:2px;">DAILY POS REPORT</div>
              <div style="font-size:12px;font-weight:800;margin-top:1px;">{{ formatDateLabel(report.date) }}</div>
            </div>
            <hr class="rpt-divider-double" />
            <div class="rpt-section">
              <div class="rpt-row"><span>Total Bills</span><span>{{ report.totals.bill_count }}</span></div>
              <div v-if="Number(report.totals.subtotal) !== Number(report.totals.total_revenue)" class="rpt-row"><span>Subtotal</span><span>{{ lkr(report.totals.subtotal) }}</span></div>
              <div v-if="Number(report.totals.total_discount)>0" class="rpt-row"><span>Discounts</span><span>-{{ lkr(report.totals.total_discount) }}</span></div>
              <div v-if="Number(report.totals.total_tax)>0" class="rpt-row"><span>Tax</span><span>+{{ lkr(report.totals.total_tax) }}</span></div>
              <div v-if="Number(report.totals.total_service_charge)>0" class="rpt-row"><span>Service</span><span>+{{ lkr(report.totals.total_service_charge) }}</span></div>
            </div>
            <hr class="rpt-divider-double" />
            <div class="rpt-row rpt-total"><span>TOTAL REVENUE</span><span>{{ lkr(report.totals.total_revenue) }}</span></div>
            <hr class="rpt-divider" />
            <div style="font-size:11px;font-weight:800;margin-bottom:3px;">PAYMENT BREAKDOWN</div>
            <div class="rpt-section">
              <div v-for="p in report.payments" :key="p.payment_method" class="rpt-row">
                <span style="text-transform:capitalize;">{{ p.payment_method?.replace(/_/g,' ') }}</span>
                <span>{{ lkr(p.amount) }}</span>
              </div>
              <div v-if="!report.payments.length" style="font-size:11px;color:#555;">—</div>
            </div>
            <hr class="rpt-divider" />
            <div style="font-size:11px;font-weight:800;margin-bottom:3px;">ALL ITEMS</div>
            <div class="rpt-section">
              <div v-for="(item, idx) in report.top_items" :key="idx" style="margin-bottom:3px;">
                <div class="rpt-row">
                  <span style="flex:1;padding-right:4px;word-break:break-word;">{{ idx+1 }}. {{ item.name }}</span>
                  <span style="white-space:nowrap;">×{{ formatQty(item.qty) }}</span>
                </div>
                <div class="rpt-row" style="font-size:10px;color:#555;">
                  <span>@ LKR {{ Number(item.unit_price).toLocaleString('en-LK',{minimumFractionDigits:2,maximumFractionDigits:2}) }}</span>
                  <span>LKR {{ Number(item.revenue).toLocaleString('en-LK',{minimumFractionDigits:2,maximumFractionDigits:2}) }}</span>
                </div>
              </div>
              <div v-if="!report.top_items.length" style="font-size:11px;color:#555;">No items</div>
            </div>
            <hr class="rpt-divider" />
            <div v-if="report.cashiers.length>1">
              <div style="font-size:11px;font-weight:800;margin-bottom:3px;">BY CASHIER</div>
              <div class="rpt-section">
                <div v-for="c in report.cashiers" :key="c.name" class="rpt-row">
                  <span style="flex:1;">{{ c.name }}</span>
                  <span style="white-space:nowrap;margin-right:6px;">{{ c.bill_count }} bills</span>
                  <span>{{ lkr(c.revenue) }}</span>
                </div>
              </div>
              <hr class="rpt-divider" />
            </div>
            <div style="text-align:center;font-size:11px;font-weight:800;line-height:1.6;margin-top:4px;">
              <div>*** End of Day Report ***</div>
              <div>Printed: {{ printedAt }}</div>
              <div style="letter-spacing:0.5px;">www.lumac.lk</div>
            </div>
          </div>
        </div>
        </div>
        <div class="no-print mt-3 flex justify-center">
          <button @click="printReport" :disabled="printing"
            class="inline-flex items-center gap-2 px-5 py-2 bg-amber-500 hover:bg-amber-600 disabled:opacity-60 text-white rounded-xl font-semibold text-sm shadow-sm transition-colors">
            <PrinterIcon class="w-4 h-4" />
            {{ printing ? 'Printing…' : 'Print Receipt' }}
          </button>
        </div>
      </div>

      <!-- RIGHT: dashboard -->
      <div v-if="report" class="flex-1 overflow-y-auto p-4 space-y-5">

        <!-- KPI tiles -->
        <div>
          <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wide mb-2">Day Summary</h3>
          <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
            <div class="rounded-2xl p-4 shadow" style="background:#1e293b;">
              <p class="text-xs font-bold uppercase tracking-wide" style="color:#94a3b8;">Total Bills</p>
              <p class="text-2xl font-black mt-1" style="color:#f1f5f9;">{{ report.totals.bill_count }}</p>
            </div>
            <div class="rounded-2xl p-4 shadow" style="background:#16a34a;">
              <p class="text-xs font-bold uppercase tracking-wide" style="color:#bbf7d0;">Total Revenue</p>
              <p class="text-xl font-black mt-1" style="color:#fff;">{{ lkr(report.totals.total_revenue) }}</p>
            </div>
            <div class="rounded-2xl p-4 shadow" style="background:#0369a1;">
              <p class="text-xs font-bold uppercase tracking-wide" style="color:#bae6fd;">Subtotal</p>
              <p class="text-xl font-black mt-1" style="color:#fff;">{{ lkr(report.totals.subtotal) }}</p>
            </div>
            <div class="rounded-2xl p-4 shadow" style="background:#7c3aed;">
              <p class="text-xs font-bold uppercase tracking-wide" style="color:#ddd6fe;">Service Charge</p>
              <p class="text-xl font-black mt-1" style="color:#fff;">{{ lkr(report.totals.total_service_charge ?? 0) }}</p>
            </div>
            <div class="rounded-2xl p-4 shadow" style="background:#9333ea;">
              <p class="text-xs font-bold uppercase tracking-wide" style="color:#f3e8ff;">Tax</p>
              <p class="text-xl font-black mt-1" style="color:#fff;">{{ lkr(report.totals.total_tax ?? 0) }}</p>
            </div>
            <div class="rounded-2xl p-4 shadow" style="background:#dc2626;">
              <p class="text-xs font-bold uppercase tracking-wide" style="color:#fecaca;">Discounts</p>
              <p class="text-xl font-black mt-1" style="color:#fff;">-{{ lkr(report.totals.total_discount ?? 0) }}</p>
            </div>
            <div v-for="p in report.payments" :key="p.payment_method" class="rounded-2xl p-4 shadow" style="background:#d97706;">
              <p class="text-xs font-bold uppercase tracking-wide capitalize" style="color:#fef3c7;">{{ p.payment_method?.replace(/_/g,' ') }}</p>
              <p class="text-xl font-black mt-1" style="color:#fff;">{{ lkr(p.amount) }}</p>
            </div>
          </div>
        </div>

        <!-- Items sold today -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
          <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-sm font-bold text-gray-800">Items Sold Today</h3>
            <span class="text-xs text-gray-400">{{ report.top_items.length }} items</span>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead class="bg-gray-50 text-xs text-gray-500 font-semibold">
                <tr>
                  <th class="text-left px-4 py-2">#</th>
                  <th class="text-left px-4 py-2">Item</th>
                  <th class="text-right px-4 py-2">Qty</th>
                  <th class="text-right px-4 py-2">Unit Price</th>
                  <th class="text-right px-4 py-2">Revenue</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(item, idx) in report.top_items" :key="idx"
                  class="border-t border-gray-50 hover:bg-amber-50 transition-colors">
                  <td class="px-4 py-2 text-gray-400 text-xs">{{ idx+1 }}</td>
                  <td class="px-4 py-2 font-medium text-gray-800">{{ item.name }}</td>
                  <td class="px-4 py-2 text-right font-bold text-gray-700">×{{ formatQty(item.qty) }}</td>
                  <td class="px-4 py-2 text-right text-gray-500">{{ lkr(item.unit_price) }}</td>
                  <td class="px-4 py-2 text-right font-bold text-green-700">{{ lkr(item.revenue) }}</td>
                </tr>
                <tr v-if="!report.top_items.length">
                  <td colspan="5" class="px-4 py-6 text-center text-gray-400 text-xs">No items sold</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Today GRN -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
          <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-sm font-bold text-gray-800">Today's GRN (Goods Received)</h3>
            <span class="text-xs text-gray-400">{{ todayGrn.length }} entries</span>
          </div>
          <div v-if="loadingExtra" class="px-4 py-6 text-center text-gray-400 text-xs">Loading…</div>
          <div v-else class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead class="bg-gray-50 text-xs text-gray-500 font-semibold">
                <tr>
                  <th class="text-left px-4 py-2">GRN #</th>
                  <th class="text-left px-4 py-2">Supplier</th>
                  <th class="text-left px-4 py-2">Product</th>
                  <th class="text-right px-4 py-2">Qty</th>
                  <th class="text-right px-4 py-2">Cost</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="g in todayGrn" :key="g.id" class="border-t border-gray-50 hover:bg-blue-50 transition-colors">
                  <td class="px-4 py-2 text-xs text-gray-500 font-mono">{{ g.grn_number ?? g.id }}</td>
                  <td class="px-4 py-2 text-gray-700">{{ g.supplier?.name ?? '—' }}</td>
                  <td class="px-4 py-2 text-gray-700">{{ g.product?.name ?? g.items?.map(i=>i.product?.name).join(', ') ?? '—' }}</td>
                  <td class="px-4 py-2 text-right font-semibold">{{ g.quantity ?? g.items?.reduce((s,i)=>s+Number(i.quantity),0) }}</td>
                  <td class="px-4 py-2 text-right font-bold text-blue-700">{{ lkr(g.total_cost ?? g.total ?? 0) }}</td>
                </tr>
                <tr v-if="!todayGrn.length">
                  <td colspan="5" class="px-4 py-6 text-center text-gray-400 text-xs">No GRN today</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Kitchen Ingredient Purchases -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
          <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-sm font-bold text-gray-800">Kitchen Ingredient Purchases</h3>
            <span class="text-xs text-gray-400">{{ kitchenPurchases.length }} entries</span>
          </div>
          <div v-if="loadingExtra" class="px-4 py-6 text-center text-gray-400 text-xs">Loading…</div>
          <div v-else class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead class="bg-gray-50 text-xs text-gray-500 font-semibold">
                <tr>
                  <th class="text-left px-4 py-2">Ingredient</th>
                  <th class="text-right px-4 py-2">Qty</th>
                  <th class="text-left px-4 py-2">Unit</th>
                  <th class="text-right px-4 py-2">Unit Cost</th>
                  <th class="text-right px-4 py-2">Total</th>
                  <th class="text-left px-4 py-2">Supplier</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="kp in kitchenPurchases" :key="kp.id" class="border-t border-gray-50 hover:bg-green-50 transition-colors">
                  <td class="px-4 py-2 font-medium text-gray-800">{{ kp.ingredient?.name ?? '—' }}</td>
                  <td class="px-4 py-2 text-right font-bold">{{ kp.quantity }}</td>
                  <td class="px-4 py-2 text-xs text-gray-400">{{ kp.ingredient?.unit ?? kp.unit ?? '—' }}</td>
                  <td class="px-4 py-2 text-right text-gray-500">{{ lkr(kp.unit_cost ?? kp.cost_per_unit ?? 0) }}</td>
                  <td class="px-4 py-2 text-right font-bold text-green-700">{{ lkr(kp.total_cost ?? kp.total ?? 0) }}</td>
                  <td class="px-4 py-2 text-gray-500 text-xs">{{ kp.supplier?.name ?? kp.supplier_name ?? '—' }}</td>
                </tr>
                <tr v-if="!kitchenPurchases.length">
                  <td colspan="6" class="px-4 py-6 text-center text-gray-400 text-xs">No kitchen purchases today</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Today Stock Used -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
          <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-sm font-bold text-gray-800">Stock Used Today</h3>
            <span class="text-xs text-gray-400">{{ todayUsed.length }} movements</span>
          </div>
          <div v-if="loadingExtra" class="px-4 py-6 text-center text-gray-400 text-xs">Loading…</div>
          <div v-else class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead class="bg-gray-50 text-xs text-gray-500 font-semibold">
                <tr>
                  <th class="text-left px-4 py-2">Product</th>
                  <th class="text-left px-4 py-2">Type</th>
                  <th class="text-right px-4 py-2">Qty Change</th>
                  <th class="text-right px-4 py-2">Time</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="m in todayUsed" :key="m.id" class="border-t border-gray-50 hover:bg-red-50 transition-colors">
                  <td class="px-4 py-2 font-medium text-gray-800">{{ m.product?.name ?? '—' }}</td>
                  <td class="px-4 py-2">
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                      :class="Number(m.quantity_change)<0 ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700'">
                      {{ m.movement_type ?? m.type }}
                    </span>
                  </td>
                  <td class="px-4 py-2 text-right font-bold"
                    :class="Number(m.quantity_change)<0 ? 'text-red-600' : 'text-green-600'">
                    {{ Number(m.quantity_change) > 0 ? '+' : '' }}{{ m.quantity_change }}
                  </td>
                  <td class="px-4 py-2 text-right text-xs text-gray-400">
                    {{ new Date(m.created_at).toLocaleTimeString('en-LK',{hour:'2-digit',minute:'2-digit'}) }}
                  </td>
                </tr>
                <tr v-if="!todayUsed.length">
                  <td colspan="4" class="px-4 py-6 text-center text-gray-400 text-xs">No stock movements today</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Kitchen available stock -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
          <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-sm font-bold text-gray-800">Kitchen Ingredient Stock</h3>
            <span class="text-xs text-gray-400">{{ kitchenStock.length }} ingredients</span>
          </div>
          <div v-if="loadingExtra" class="px-4 py-6 text-center text-gray-400 text-xs">Loading…</div>
          <div v-else class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead class="bg-gray-50 text-xs text-gray-500 font-semibold">
                <tr>
                  <th class="text-left px-4 py-2">Ingredient</th>
                  <th class="text-left px-4 py-2">Unit</th>
                  <th class="text-right px-4 py-2">Current Stock</th>
                  <th class="text-right px-4 py-2">Min Level</th>
                  <th class="text-right px-4 py-2">Status</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="ing in kitchenStock" :key="ing.id" class="border-t border-gray-50 hover:bg-amber-50 transition-colors">
                  <td class="px-4 py-2 font-medium text-gray-800">{{ ing.name }}</td>
                  <td class="px-4 py-2 text-gray-500 text-xs">{{ ing.unit }}</td>
                  <td class="px-4 py-2 text-right font-bold text-gray-800">{{ ing.stock_quantity ?? ing.current_stock ?? 0 }}</td>
                  <td class="px-4 py-2 text-right text-gray-400">{{ ing.min_stock_level ?? ing.reorder_level ?? '—' }}</td>
                  <td class="px-4 py-2 text-right">
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                      :class="Number(ing.stock_quantity ?? ing.current_stock ?? 0) <= Number(ing.min_stock_level ?? ing.reorder_level ?? 0)
                        ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700'">
                      {{ Number(ing.stock_quantity ?? ing.current_stock ?? 0) <= Number(ing.min_stock_level ?? ing.reorder_level ?? 0) ? 'Low' : 'OK' }}
                    </span>
                  </td>
                </tr>
                <tr v-if="!kitchenStock.length">
                  <td colspan="5" class="px-4 py-6 text-center text-gray-400 text-xs">No ingredients found</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

      </div>

      <!-- Right side empty state -->
      <div v-else class="flex-1 flex items-center justify-center text-gray-400 text-sm">
        Load a report to see the full summary.
      </div>

    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import axios from 'axios'
import { PrinterIcon, ArrowPathIcon } from '@heroicons/vue/24/outline'

const selectedDate   = ref(new Date().toLocaleDateString('en-CA'))
const loading        = ref(false)
const loadingExtra   = ref(false)
const printing       = ref(false)
const report         = ref(null)
const kitchenStock        = ref([])
const todayUsed           = ref([])
const todayGrn            = ref([])
const kitchenPurchases    = ref([])
const restaurantName = ref('Restaurant')
const printedAt      = ref('')

function lkr(val) {
  return 'LKR ' + Number(val||0).toLocaleString('en-LK',{minimumFractionDigits:2,maximumFractionDigits:2})
}
function formatDateLabel(d) {
  return new Date(d+'T00:00:00').toLocaleDateString('en-LK',{day:'2-digit',month:'long',year:'numeric',weekday:'long'})
}
function formatQty(qty) {
  const n = Number(qty)
  return n%1===0 ? n.toFixed(0) : n.toFixed(2)
}

async function loadAll() {
  loading.value = true
  loadingExtra.value = true
  report.value = null
  kitchenStock.value = []
  todayUsed.value = []
  todayGrn.value = []
  kitchenPurchases.value = []
  try {
    const [rpt] = await Promise.all([
      axios.get('/api/reports/daily-pos', { params: { date: selectedDate.value } }),
    ])
    report.value = rpt.data
    printedAt.value = new Date().toLocaleString('en-LK',{day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'})
  } finally { loading.value = false }

  // Load extra data in parallel after report shown
  try {
    const [ing, moves, grns, kpurch] = await Promise.all([
      axios.get('/api/ingredients').catch(()=>({data:[]})),
      axios.get('/api/stock-movements', { params: { date: selectedDate.value, per_page: 200 } }).catch(()=>({data:{data:[]}})),
      axios.get('/api/grns', { params: { date: selectedDate.value, per_page: 100 } }).catch(()=>({data:{data:[]}})),
      axios.get('/api/ingredient-purchases', { params: { date: selectedDate.value, per_page: 100 } }).catch(()=>({data:{data:[]}})),
    ])
    kitchenStock.value     = ing.data?.data ?? ing.data ?? []
    todayUsed.value        = moves.data?.data ?? moves.data ?? []
    todayGrn.value         = grns.data?.data ?? grns.data ?? []
    kitchenPurchases.value = kpurch.data?.data ?? kpurch.data ?? []
  } finally { loadingExtra.value = false }
}

async function printReport() {
  printing.value = true
  try {
    if (window.electronAPI?.printReceipt) {
      await window.electronAPI.printReceipt()
    } else {
      window.print()
      await new Promise(r => setTimeout(r, 600))
    }
  } finally { printing.value = false }
}

onMounted(async () => {
  try {
    const { data } = await axios.get('/api/settings/restaurant').catch(()=>({data:{}}))
    restaurantName.value = data?.name || 'Restaurant'
  } catch {}
  await loadAll()
})
</script>

<style>
.report-paper {
  width: 275px;
  padding: 16px 22px 16px 14px;
  margin: 0 auto;
  background: #fff;
  box-shadow: 0 0 0 1px #e5e7eb, 0 4px 24px rgba(0,0,0,0.08);
  border-radius: 4px;
  font-family: 'Courier New', Courier, monospace;
  font-size: 12px;
  line-height: 1.5;
  font-weight: 800;
  color: #111;
}
.rpt-section { margin-bottom: 4px; }
.rpt-row {
  display: flex;
  justify-content: space-between;
  gap: 6px;
  font-size: 11px;
  font-weight: 800;
  margin-bottom: 2px;
}
.rpt-total { font-size: 14px !important; font-weight: 800; margin: 4px 0; }
.rpt-divider        { border: none; border-top: 1px dashed #666; margin: 5px 0; }
.rpt-divider-double { border: none; border-top: 3px double #333; margin: 5px 0; }

@media print {
  html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; }
  #app, #app > div, #app > div > div, #app > div > div > div, #app main {
    display: block !important; width: auto !important; min-width: 0 !important;
    height: auto !important; min-height: 0 !important; max-height: none !important;
    overflow: visible !important; padding: 0 !important; margin: 0 !important;
    background: #fff !important; flex: none !important;
  }
  aside, header, .no-print { display: none !important; }
  #daily-report-wrapper { position: static !important; width: 75mm !important; padding: 0 !important; margin: 0 !important; overflow: visible !important; }
  .report-paper {
    width: 75mm !important; max-width: 75mm !important; margin: 0 !important;
    padding: 4mm 7mm 4mm 3mm !important; box-shadow: none !important;
    border-radius: 0 !important; font-size: 9pt !important;
    font-weight: 800 !important; font-family: 'Courier New', Courier, monospace !important;
    color: #000 !important; background: #fff !important;
  }
  .rpt-total { font-size: 11pt !important; }
  #daily-report-wrapper * { color: #000 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; background: transparent !important; }
  @page { size: 76mm auto; margin: 0; }
}
</style>
