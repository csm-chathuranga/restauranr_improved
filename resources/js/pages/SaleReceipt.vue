<template>
  <div>
    <!-- Screen toolbar (hidden when printing) -->
    <div class="no-print flex items-center justify-between mb-6">
      <div class="flex items-center gap-3">
        <router-link to="/sales"
          class="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-800 transition-colors">
          <ArrowLeftIcon class="w-4 h-4" /> Back to Bills
        </router-link>
        <span class="text-gray-300">/</span>
        <span class="text-sm font-medium text-gray-700">{{ sale?.invoice_number }}</span>
      </div>
      <div class="flex gap-2">
        <!-- Receive payment — for held (draft) bills awaiting payment -->
        <button v-if="sale && sale.status === 'draft'" @click="openPaymentModal"
          class="inline-flex items-center gap-2 px-4 py-2 bg-green-500 hover:bg-green-600 text-white rounded-lg font-medium text-sm shadow-sm transition-colors">
          <CreditCardIcon class="w-4 h-4" /> Receive Payment
        </button>
        <!-- Change Payment button — only for completed sales -->
        <button v-if="sale && sale.status === 'completed'" @click="openPaymentModal"
          class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 rounded-lg font-medium text-sm shadow-sm transition-colors">
          <CreditCardIcon class="w-4 h-4" /> Change Payment
        </button>
        <router-link to="/sales/new"
          class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 rounded-lg font-medium text-sm shadow-sm transition-colors">
          <PlusIcon class="w-4 h-4" /> New Sale
        </router-link>
        <button @click="printReceipt" :disabled="loading || !sale || printing"
          class="inline-flex items-center gap-2 px-4 py-2 bg-amber-500 hover:bg-amber-600 disabled:opacity-60 text-white rounded-lg font-medium text-sm shadow-sm transition-colors">
          <svg v-if="printing" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"/>
          </svg>
          <PrinterIcon v-else class="w-4 h-4" />
          {{ printing ? 'Printing…' : (isPreBill ? 'Print Bill' : 'Print Receipt') }}
        </button>
        <button v-if="restaurant.show_kot !== false" @click="printKotThenInvoice" :disabled="loading || !sale || printing"
          class="inline-flex items-center gap-2 px-4 py-2 bg-white hover:bg-gray-50 disabled:opacity-60 text-gray-700 border border-gray-300 rounded-lg font-medium text-sm shadow-sm transition-colors">
          <PrinterIcon class="w-4 h-4" />
          {{ printing ? 'Printing…' : 'Print KOT + Invoice' }}
        </button>
      </div>
    </div>

    <!-- Change Payment Modal -->
    <Teleport to="body">
      <div v-if="showPaymentModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 no-print">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-sm mx-4 p-6">
          <h2 class="text-base font-semibold text-gray-800 mb-4">{{ sale?.status === 'draft' ? 'Receive Payment' : 'Change Payment Method' }}</h2>

          <div class="space-y-3">
            <label class="block text-sm text-gray-600">Payment Method</label>
            <div class="grid grid-cols-3 gap-2">
              <button v-for="m in paymentMethods" :key="m.value"
                @click="newPaymentMethod = m.value"
                :class="[
                  'px-3 py-2 rounded-lg border text-sm font-medium transition-colors',
                  newPaymentMethod === m.value
                    ? 'bg-amber-500 border-amber-500 text-white'
                    : 'border-gray-300 text-gray-700 hover:bg-gray-50'
                ]">
                {{ m.label }}
              </button>
            </div>

            <!-- Card reference -->
            <div v-if="newPaymentMethod === 'card'" class="mt-1">
              <label class="block text-sm text-gray-600 mb-1">Card Reference (optional)</label>
              <input v-model="newCardReference" type="text" placeholder="e.g. last 4 digits"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-amber-400" />
            </div>

            <!-- Split amounts -->
            <div v-if="newPaymentMethod === 'split'" class="space-y-2 mt-1">
              <div>
                <label class="block text-sm text-gray-600 mb-1">Cash Amount (LKR)</label>
                <input v-model.number="splitCash" type="number" min="0" placeholder="0.00"
                  class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-amber-400" />
              </div>
              <div>
                <label class="block text-sm text-gray-600 mb-1">Card Amount (LKR)</label>
                <input v-model.number="splitCard" type="number" min="0" placeholder="0.00"
                  class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-amber-400" />
              </div>
              <div class="text-xs text-gray-500 text-right">
                Total: LKR {{ ((splitCash || 0) + (splitCard || 0)).toLocaleString('en-LK', {minimumFractionDigits:2}) }}
                / {{ lkr(sale?.total) }}
              </div>
            </div>

            <p v-if="paymentError" class="text-red-500 text-sm">{{ paymentError }}</p>
          </div>

          <div class="flex gap-2 mt-5">
            <button @click="showPaymentModal = false; paymentError = ''"
              class="flex-1 px-4 py-2 border border-gray-300 rounded-lg text-sm text-gray-700 hover:bg-gray-50">
              Cancel
            </button>
            <button @click="savePaymentChange" :disabled="savingPayment"
              class="flex-1 px-4 py-2 bg-amber-500 hover:bg-amber-600 disabled:opacity-60 text-white rounded-lg text-sm font-medium">
              {{ savingPayment ? 'Saving…' : (sale?.status === 'draft' ? 'Mark Paid & Print' : 'Save & Reprint') }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- Loading -->
    <div v-if="loading" class="flex items-center justify-center py-20 text-gray-400">
      <ArrowPathIcon class="w-5 h-5 animate-spin mr-2" /> Loading…
    </div>

    <!-- Receipt (76mm thermal preview) -->
    <div v-else-if="sale" :class="{ 'kot-print-mode': printMode === 'kot' }">
      <div id="kot-wrapper" class="kot-paper">
        <div class="kot-header">KITCHEN ORDER TICKET</div>
        <div class="kot-header" style="font-size:18pt; letter-spacing:2px;">KOT #{{ kotNumber }}</div>
        <div class="kot-rule"></div>
        <div class="kot-meta"><span>Order</span><strong>{{ sale.invoice_number }}</strong></div>
        <div class="kot-meta"><span>Date</span><strong>{{ formatDate(sale.sold_at) }}</strong></div>
        <div v-if="sale.order_type" class="kot-meta">
          <span>Type</span>
          <strong>{{ sale.order_type === 'dine_in' ? '🍽 DINE IN' : sale.order_type === 'takeaway' ? '🥡 TAKE AWAY' : sale.order_type.replace('_',' ').toUpperCase() }}</strong>
        </div>
        <div v-if="sale.table_number" class="kot-meta"><span>Table</span><strong>{{ sale.table_number }}</strong></div>
        <div class="kot-rule"></div>
        <div v-for="(item, idx) in sale.items" :key="item.id" class="kot-item">
          <div class="kot-item-main"><strong>{{ idx + 1 }}. {{ item.product?.name ?? 'Unknown' }}</strong><strong>× {{ item.quantity }}</strong></div>
          <div v-if="item.serving_ml > 0 || item.item_notes" class="kot-item-detail">
            <span v-if="item.serving_ml > 0">{{ item.serving_ml }}ml</span>
            <span v-if="item.item_notes">{{ item.item_notes }}</span>
          </div>
        </div>
        <div v-if="sale.notes" class="kot-notes"><strong>Notes:</strong> {{ sale.notes }}</div>
        <div class="kot-rule"></div>
        <div class="kot-footer">KITCHEN COPY</div>
      </div>

      <div id="receipt-wrapper">

      <!-- ── PRE-BILL: short bill handed to the table before payment ── -->
      <div v-if="isPreBill" id="receipt" class="receipt-paper">
        <div style="text-align:center; margin-bottom:4px;">
          <div style="font-size:19px; font-weight:700; letter-spacing:1px; text-transform:uppercase;">
            {{ receiptCompanyName }}
          </div>
          <div style="font-size:14px; margin-top:2px; font-weight:700; letter-spacing:2px;">BILL</div>
        </div>

        <hr class="receipt-divider-double" />

        <div style="font-size:12px; line-height:1.6;">
          <div v-if="sale.table_number" style="display:flex; justify-content:space-between;">
            <span>Table</span><strong>{{ sale.table_number }}</strong>
          </div>
          <div style="display:flex; justify-content:space-between;">
            <span>Bill No</span><span>{{ sale.invoice_number }}</span>
          </div>
          <div style="display:flex; justify-content:space-between;">
            <span>{{ formatDate(sale.created_at ?? sale.sold_at) }}</span><span>{{ formatTime(sale.created_at ?? sale.sold_at) }}</span>
          </div>
        </div>

        <hr class="receipt-divider-solid" />

        <div style="font-size:12px;">
          <div v-for="item in sale.items" :key="item.id" style="display:flex; align-items:baseline; gap:6px; margin-bottom:3px;">
            <span style="flex:1; word-break:break-word;">{{ Number(item.quantity) }} x {{ item.product?.name ?? 'Unknown' }}</span>
            <span style="font-weight:800; white-space:nowrap;">{{ lkr(item.total) }}</span>
          </div>
        </div>

        <hr class="receipt-divider-solid" />

        <div style="font-size:12px;">
          <div v-if="Number(sale.subtotal) !== Number(sale.total)" style="display:flex; justify-content:space-between; margin-bottom:2px;">
            <span>Subtotal</span><span>{{ lkr(sale.subtotal) }}</span>
          </div>
          <div v-if="Number(sale.service_charge) > 0" style="display:flex; justify-content:space-between; margin-bottom:2px;">
            <span>Service Charge</span><span>{{ lkr(sale.service_charge) }}</span>
          </div>
          <div v-if="Number(sale.tax) > 0" style="display:flex; justify-content:space-between; margin-bottom:2px;">
            <span>Tax ({{ sale.tax_rate }}%)</span><span>{{ lkr(sale.tax) }}</span>
          </div>
          <div v-if="Number(sale.discount) > 0" style="display:flex; justify-content:space-between; margin-bottom:2px;">
            <span>Discount</span><span>-{{ lkr(sale.discount) }}</span>
          </div>
        </div>

        <hr class="receipt-divider-double" />

        <div style="display:flex; justify-content:space-between; font-size:16px; font-weight:900; margin:4px 0;">
          <span>TOTAL</span><span>LKR {{ lkr(sale.total) }}</span>
        </div>

        <hr class="receipt-divider" />

        <div style="text-align:center; font-size:11px; line-height:1.6; font-weight:800;">
          Thank You! Please Come Again
        </div>
      </div>

      <div v-else id="receipt" class="receipt-paper">

        <!-- ── HEADER ── -->
        <div style="text-align:center; margin-bottom:4px;">
          <div v-if="restaurant.logo_url" style="margin-bottom:2px;">
            <img :src="restaurant.logo_url" alt="Logo" class="receipt-logo"
              style="width:100%; height:auto; display:block; object-fit:contain;" />
          </div>
          <div style="font-size:19px; font-weight:700; letter-spacing:1px; text-transform:uppercase;">
            {{ receiptCompanyName }}
          </div>
          <div v-if="receiptAddress" style="font-size:11px; margin-top:2px; line-height:1.4; white-space:pre-line; font-weight:400;">
            {{ receiptAddress }}
          </div>
          <div style="font-size:14px; margin-top:2px; font-weight:400;">Bill Receipt</div>
          <div style="font-size:12px; margin-top:1px; font-weight:700; white-space:nowrap;">{{ sale.invoice_number }}</div>
        </div>

        <hr class="receipt-divider-double" />

        <!-- ── INVOICE META: 2-column grid ── -->
        <div style="font-size:11px; font-weight:600; line-height:1.6; margin-bottom:4px; color:#000; display:grid; grid-template-columns:1fr 1fr; gap:0; border-bottom:1px dashed #000; padding-bottom:4px;">
          <!-- LEFT column -->
          <div style="border-right:1px dashed #000; padding-right:6px;">
            <div style="display:flex; justify-content:space-between; gap:4px;"><span>Date</span><span>{{ formatDate(sale.sold_at) }}</span></div>
            <div style="display:flex; justify-content:space-between; gap:4px;"><span>Time</span><span>{{ formatTime(sale.sold_at) }}</span></div>
            <div style="display:flex; justify-content:space-between; gap:4px;"><span>Cashier</span><span>{{ sale.user?.name ?? '—' }}</span></div>
            <div style="display:flex; justify-content:space-between; gap:4px;"><span>Payment</span><span style="text-transform:capitalize;">{{ paymentSummary }}</span></div>
          </div>
          <!-- RIGHT column -->
          <div style="padding-left:6px;">
            <div style="display:flex; justify-content:space-between; gap:4px; align-items:flex-start;"><span style="flex-shrink:0;">Customer</span><span style="text-align:right; word-break:break-word;">{{ sale.customer?.name ?? 'Walk-in' }}</span></div>
            <div v-if="sale.customer?.phone" style="display:flex; justify-content:space-between; gap:4px;"><span>Phone</span><span>{{ sale.customer.phone }}</span></div>
            <div v-if="sale.order_type" style="display:flex; justify-content:space-between; gap:4px;"><span>Type</span>
              <strong>{{ sale.order_type === 'dine_in' ? 'Dine In' : sale.order_type === 'takeaway' ? 'Take Away' : sale.order_type.replace('_',' ') }}</strong>
            </div>
            <div v-if="sale.table_number" style="display:flex; justify-content:space-between; gap:4px;"><span>Table</span><span>{{ sale.table_number }}</span></div>
            <div style="display:flex; justify-content:space-between; gap:4px;"><span>Status</span><strong>{{ (sale.payment_status || sale.status || 'completed').toUpperCase() }}</strong></div>
          </div>
        </div>

        <!-- ── ITEMS ── -->
        <div style="font-size:11.5px;">
          <!-- Column headers -->
          <div style="display:flex; font-weight:800; border-bottom:1px solid #333; padding-bottom:3px; margin-bottom:3px;">
            <span style="flex:1;">Item</span>
            <span style="text-align:right;">Total</span>
          </div>

          <!-- Each item -->
          <div v-for="(item, idx) in sale.items" :key="item.id" style="margin-bottom:4px; padding-bottom:4px; border-bottom:1px dotted #ccc;">
            <!-- Line 1: number + name + total -->
            <div style="display:flex; align-items:baseline;">
              <span style="flex-shrink:0; color:#000; margin-right:2px;">{{ idx + 1 }}.</span>
              <span style="flex:1; font-weight:500; word-break:break-word; padding-right:6px; font-size:10.5px;">{{ item.product?.name ?? 'Unknown' }}</span>
              <span style="font-weight:800; white-space:nowrap;">{{ lkr(item.total) }}</span>
            </div>
            <!-- Line 2: qty x unit price (indented, smaller) -->
            <div style="padding-left:14px; color:#000; font-size:11px;">
              {{ item.quantity }} x {{ lkr(item.unit_price) }}
            </div>
            <!-- Sub-detail line -->
            <div style="color:#000; font-size:11px; padding-left:2px; line-height:1.35;">
              <span v-if="item.open_bottle_id" style="font-style:italic;">[Opened bottle]  </span>
              <span v-if="Number(item.serving_ml) > 0">{{ item.serving_ml }}ml/shot  </span>
              <span v-if="item.product?.karat">{{ item.product.karat }}</span>
              <span v-if="item.product?.weight"> {{ item.product.weight }}g</span>
            </div>
            <!-- Value breakdown -->
            <div v-if="Number(item.gold_value) > 0 || Number(item.making_charge) > 0 || Number(item.wastage_amount) > 0 || Number(item.gemstone_value) > 0"
              style="font-size:11px; color:#000; padding-left:2px;">
              <span v-if="Number(item.gold_value) > 0">Gold:{{ lkr(item.gold_value) }}  </span>
              <span v-if="Number(item.gemstone_value) > 0">Gem:{{ lkr(item.gemstone_value) }}  </span>
              <span v-if="Number(item.making_charge) > 0">MC:{{ lkr(item.making_charge) }}  </span>
              <span v-if="Number(item.wastage_amount) > 0">Wst:{{ lkr(item.wastage_amount) }}</span>
            </div>
            <div v-if="Number(item.discount) > 0" style="font-size:11px; color:#000; padding-left:2px;">
              Item Disc: -{{ lkr(item.discount) }}
            </div>
          </div>
        </div>

        <hr class="receipt-divider-solid" />

        <!-- ── TOTALS ── -->
        <div>
          <div v-if="Number(sale.subtotal) !== Number(sale.total)" style="display:flex; justify-content:space-between; margin-bottom:2px;">
            <span>Subtotal</span><span>LKR {{ lkr(sale.subtotal) }}</span>
          </div>
          <div v-if="Number(sale.discount) > 0" style="display:flex; justify-content:space-between; margin-bottom:2px;">
            <span>Discount</span><span>-LKR {{ lkr(sale.discount) }}</span>
          </div>
          <div v-if="Number(sale.tax) > 0" style="display:flex; justify-content:space-between; margin-bottom:2px;">
            <span>Tax ({{ sale.tax_rate }}%)</span><span>+LKR {{ lkr(sale.tax) }}</span>
          </div>
          <div v-if="Number(sale.service_charge) > 0" style="display:flex; justify-content:space-between; margin-bottom:2px;">
            <span>Service Charge</span><span>+LKR {{ lkr(sale.service_charge) }}</span>
          </div>
        </div>

        <hr class="receipt-divider-double" />

        <div style="display:flex; justify-content:space-between; font-size:16px; font-weight:900; margin:4px 0;">
          <span>TOTAL</span><span>LKR {{ lkr(sale.total) }}</span>
        </div>

        <hr class="receipt-divider" />

        <div>
          <!-- Split / multi-payment breakdown -->
          <template v-if="sale.payments && sale.payments.length > 1">
            <div v-for="(payment, index) in sale.payments" :key="payment.id ?? index"
              style="display:flex; justify-content:space-between; margin-bottom:2px; font-weight:800;">
              <span style="text-transform:capitalize;">{{ payment.payment_method?.replace(/_/g, ' ') }}</span>
              <span>LKR {{ lkr(payment.amount) }}</span>
            </div>
            <div style="display:flex; justify-content:space-between; margin-bottom:2px; border-top:1px dashed #999; padding-top:2px; font-weight:800;">
              <span>Total Paid</span><span>LKR {{ lkr(sale.amount_paid) }}</span>
            </div>
          </template>
          <!-- Single payment -->
          <template v-else>
            <div v-if="sale.payments && sale.payments.length === 1"
              style="display:flex; justify-content:space-between; margin-bottom:2px;">
              <span style="text-transform:capitalize;">{{ sale.payments[0].payment_method?.replace(/_/g, ' ') }}</span>
              <span>LKR {{ lkr(sale.payments[0].amount) }}</span>
            </div>
            <div style="display:flex; justify-content:space-between; margin-bottom:2px;">
              <span>Paid</span><span>LKR {{ lkr(sale.amount_paid) }}</span>
            </div>
          </template>
          <!-- Change / balance due -->
          <div v-if="Number(sale.amount_paid) > Number(sale.total)"
            style="display:flex; justify-content:space-between; font-weight:800;">
            <span>Change</span><span>LKR {{ lkr(Number(sale.amount_paid) - Number(sale.total)) }}</span>
          </div>
          <div v-if="Number(sale.amount_paid) < Number(sale.total)"
            style="display:flex; justify-content:space-between; font-weight:800;">
            <span>Balance Due</span><span>LKR {{ lkr(Number(sale.total) - Number(sale.amount_paid)) }}</span>
          </div>
        </div>

        <!-- ── NOTES ── -->
        <div v-if="sale.notes" style="margin-top:6px; font-size:11px; color:#000;">
          <hr class="receipt-divider" />
          Note: {{ sale.notes }}
        </div>

        <hr class="receipt-divider" />

        <!-- ── FOOTER ── -->
        <div style="text-align:center; font-size:11px; line-height:1.6;">
          <div style="font-weight:800;">*** Thank You! Come Again ***</div>
          <div style="color:#000;">{{ formatDate(sale.sold_at) }}</div>
          <div style="font-size:10px; font-weight:400; margin-top:3px; letter-spacing:0.5px;">Powered by lumac.lk</div>
        </div>

      </div>
      </div>
    </div>

    <!-- Error -->
    <div v-else class="text-center py-20 text-gray-400">
      <p>Bill not found.</p>
      <router-link to="/sales" class="text-amber-600 hover:underline text-sm mt-2 inline-block">← Back to Bills</router-link>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, nextTick, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import axios from 'axios'
import { ArrowLeftIcon, PrinterIcon, ArrowPathIcon, CreditCardIcon, PlusIcon } from '@heroicons/vue/24/outline'

const route          = useRoute()
const router         = useRouter()
const sale           = ref(null)
const loading        = ref(true)
const printing       = ref(false)
const printMode      = ref('invoice')

// Change-payment modal
const showPaymentModal  = ref(false)
const newPaymentMethod  = ref('cash')
const newCardReference  = ref('')
const splitCash         = ref(0)
const splitCard         = ref(0)
const savingPayment     = ref(false)
const paymentError      = ref('')

const paymentMethods = [
  { value: 'cash',  label: 'Cash' },
  { value: 'card',  label: 'Card' },
  { value: 'split', label: 'Split' },
]

let _updatingSplit = false
watch(splitCash, (val) => {
  if (_updatingSplit || newPaymentMethod.value !== 'split' || !sale.value) return
  _updatingSplit = true
  const remainder = Math.max(0, Math.round((Number(sale.value.total) - (val || 0)) * 100) / 100)
  splitCard.value = remainder
  _updatingSplit = false
})
watch(splitCard, (val) => {
  if (_updatingSplit || newPaymentMethod.value !== 'split' || !sale.value) return
  _updatingSplit = true
  const remainder = Math.max(0, Math.round((Number(sale.value.total) - (val || 0)) * 100) / 100)
  splitCash.value = remainder
  _updatingSplit = false
})

function openPaymentModal() {
  const existing = sale.value?.payments ?? []
  if (existing.length > 1) {
    newPaymentMethod.value = 'split'
    splitCash.value = existing.find(p => p.payment_method === 'cash')?.amount ?? 0
    splitCard.value = existing.find(p => p.payment_method === 'card')?.amount ?? 0
  } else {
    newPaymentMethod.value = sale.value?.payment_method === 'other' ? 'cash' : (sale.value?.payment_method ?? 'cash')
    splitCash.value = Number(sale.value?.total ?? 0)
    splitCard.value = 0
  }
  newCardReference.value = sale.value?.card_reference ?? ''
  paymentError.value = ''
  showPaymentModal.value = true
}

async function savePaymentChange() {
  paymentError.value = ''

  if (newPaymentMethod.value === 'split') {
    const total = (splitCash.value || 0) + (splitCard.value || 0)
    if ((splitCash.value || 0) <= 0 && (splitCard.value || 0) <= 0) {
      paymentError.value = 'Enter cash and/or card amounts.'
      return
    }
    if (Math.abs(total - sale.value.total) > 0.01) {
      paymentError.value = `Split total (${total.toFixed(2)}) must equal bill total (${Number(sale.value.total).toFixed(2)}).`
      return
    }
  }

  savingPayment.value = true
  try {
    const isDraft = sale.value.status === 'draft'
    let payload

    if (newPaymentMethod.value === 'split') {
      const payments = []
      if ((splitCash.value || 0) > 0) payments.push({ payment_method: 'cash', amount: splitCash.value })
      if ((splitCard.value || 0) > 0) payments.push({ payment_method: 'card', amount: splitCard.value })
      payload = { payments, amount_paid: (splitCash.value || 0) + (splitCard.value || 0) }
    } else {
      payload = { payment_method: newPaymentMethod.value }
      if (newPaymentMethod.value === 'card' && newCardReference.value.trim()) {
        payload.card_reference = newCardReference.value.trim()
      }
    }

    let data
    if (isDraft) {
      // Settling a held bill: complete it (stock, KOT, accounting) and free its table
      const s = sale.value
      const settle = {
        ...payload,
        amount_paid:    payload.amount_paid ?? Number(s.total),
        payment_status: 'paid',
        status:         'completed',
        customer_id:    s.customer_id || null,
        discount:       Number(s.discount || 0),
        tax:            Number(s.tax || 0),
        tax_rate:       Number(s.tax_rate || 0),
        service_charge: Number(s.service_charge || 0),
        table_number:   s.table_number || null,
        notes:          s.notes || null,
        order_type:     s.order_type || null,
        waiter_id:      s.waiter_id || null,
        guest_count:    s.guest_count || null,
        items: (s.items || []).map(i => ({
          product_id:            i.product_id,
          quantity:              Number(i.quantity),
          unit_price:            Number(i.unit_price),
          discount:              Number(i.discount || 0),
          serving_ml:            Number(i.serving_ml || 0),
          open_bottle_id:        i.open_bottle_id || null,
          empty_bottle_returned: false,
          bottle_deposit_amount: Number(i.product?.bottle_deposit_amount || 0),
        })),
      }
      ;({ data } = await axios.put(`/api/sales/${s.id}`, settle))
      localStorage.setItem('pos_last_receipt_id', String(s.id))
    } else {
      ;({ data } = await axios.patch(`/api/sales/${sale.value.id}/payment`, payload))
    }
    sale.value = data
    showPaymentModal.value = false
    await nextTick()
    printReceipt()
  } catch (err) {
    paymentError.value = err.response?.data?.message ?? 'Failed to update payment.'
  } finally {
    savingPayment.value = false
  }
}
// Unpaid dine-in bill printed for the table before payment: short layout
const isPreBill = computed(() => sale.value?.status === 'draft' && sale.value?.order_type === 'dine_in')

const kotNumber = computed(() => {
  const inv = sale.value?.invoice_number ?? ''
  const match = inv.match(/(\d+)$/)
  return match ? String(parseInt(match[1])) : sale.value?.id ?? ''
})

const appName        = import.meta.env.VITE_APP_NAME ?? 'Liquor Shop POS'
const restaurant     = ref({ name: '', address: '', city: '', country: '' })

const receiptCompanyName = computed(() => (restaurant.value.name || appName))
const receiptAddress = computed(() => {
  const lines = [
    restaurant.value.address,
    [restaurant.value.city, restaurant.value.country].filter(Boolean).join(', '),
    restaurant.value.phone || restaurant.value.mobile || restaurant.value.tel || '',
  ].map(v => (v || '').trim()).filter(Boolean)
  return lines.join('\n')
})
const paymentSummary = computed(() => {
  const payments = sale.value?.payments ?? []
  const methods = [...new Set(payments.map(payment => payment.payment_method).filter(Boolean))]

  if (methods.length > 1) {
    return methods.map(method => method.replace('_', ' ')).join(' + ')
  }

  if (methods.length === 1) {
    return methods[0].replace('_', ' ')
  }

  return sale.value?.payment_method?.replace('_', ' ') ?? 'Unpaid'
})

function lkr(val) {
  return Number(val || 0).toLocaleString('en-LK', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}
function formatDate(d) {
  return new Date(d).toLocaleDateString('en-LK', { day: '2-digit', month: 'short', year: 'numeric' })
}
function formatTime(d) {
  return new Date(d).toLocaleTimeString('en-LK', { hour: '2-digit', minute: '2-digit' })
}

async function printReceipt(autoRedirect = false) {
  printMode.value = 'invoice'
  printing.value = true
  try {
    if (window.electronAPI?.printReceipt) {
      await window.electronAPI.printReceipt()
    } else {
      window.print()
      await new Promise(r => setTimeout(r, 600))
    }
  } finally {
    printing.value = false
  }
  if (autoRedirect) router.push('/sales/new')
}

async function printKotThenInvoice() {
  printing.value = true
  try {
    printMode.value = 'kot'
    await nextTick()
    if (window.electronAPI?.printKot) {
      await window.electronAPI.printKot()
    } else {
      window.print()
      await new Promise(r => setTimeout(r, 600))
    }
    printMode.value = 'invoice'
    await nextTick()
    if (window.electronAPI?.printReceipt) {
      await window.electronAPI.printReceipt()
    } else {
      window.print()
      await new Promise(r => setTimeout(r, 600))
    }
  } finally {
    printMode.value = 'invoice'
    printing.value = false
  }
}


onMounted(async () => {
  try {
    const [saleRes, settingsRes] = await Promise.all([
      axios.get(`/api/sales/${route.params.id}`),
      axios.get('/api/settings/restaurant').catch(() => ({ data: {} })),
    ])

    sale.value = saleRes.data
    restaurant.value = settingsRes.data || {}
    await nextTick()

    if (route.query.print === '1') {
      setTimeout(() => printReceipt(true), 400)
    }
  } catch {
    sale.value = null
  } finally {
    loading.value = false
  }
})
</script>

<style>
/* ── Screen preview ─────────────────────────────────────── */
#receipt-wrapper, #receipt-wrapper * { color: #000 !important; }
#receipt-wrapper a { color: #000 !important; text-decoration: none !important; }
.receipt-paper {
  width: 287px;           /* 76mm ≈ 287px at 96dpi */
  padding: 0 14px 4px 10px;
  margin: 0 auto 16px;
  background: #fff;
  box-shadow: 0 0 0 1px #e5e7eb, 0 4px 24px rgba(0,0,0,0.08);
  border-radius: 4px;
  font-family: Arial, Helvetica, sans-serif;
  font-size: 12px;
  line-height: 1.45;
  font-weight: 600;
  color: #000;
}

.receipt-divider        { border: none; border-top: 1px dashed #666; margin: 3px 0; }
.receipt-divider-solid  { border: none; border-top: 1px solid #555; margin: 3px 0; }
.receipt-divider-double { border: none; border-top: 1px solid #333; margin: 4px 0; }
.kot-paper { display: none; }

/* ── 76mm Thermal print ──────────────────────────────────── */
@media print {
  html, body {
    margin: 0 !important;
    padding: 0 !important;
    height: auto !important;
    overflow: visible !important;
    background: #fff !important;
  }

  /* Reset application layout wrappers to avoid clipping and extra whitespace */
  #app,
  #app > div,
  #app > div > div,
  #app > div > div > div,
  #app main {
    display: block !important;
    width: auto !important;
    min-width: 0 !important;
    height: auto !important;
    min-height: 0 !important;
    max-height: none !important;
    overflow: visible !important;
    padding: 0 !important;
    margin: 0 !important;
    background: #fff !important;
    flex: none !important;
  }

  aside, header, .no-print { display: none !important; }

  #receipt-wrapper {
    position: static !important;
    width: 75mm !important;
    padding: 0 !important;
    margin: 0 !important;
    margin-left: 0 !important;
    overflow: visible !important;
    page-break-before: auto;
    page-break-after: auto;
  }

  .receipt-paper {
    width: 75mm !important;
    max-width: 75mm !important;
    margin: 0 !important;
    padding: 0 4mm 1mm 2mm !important;
    box-shadow: none !important;
    border-radius: 0 !important;
    font-size: 10pt !important;
    font-weight: 600 !important;
    font-family: Arial, Helvetica, sans-serif !important;
    color: #000 !important;
    background: #fff !important;
    break-inside: auto;
    page-break-inside: auto;
  }

  #kot-wrapper {
    display: none;
  }

  .kot-print-mode #receipt-wrapper {
    display: none !important;
  }

  .kot-print-mode #kot-wrapper {
    display: block !important;
    width: 75mm;
    box-sizing: border-box;
    padding: 1mm 7mm 1mm 3mm;
    margin: 0 !important;
    margin-left: 0 !important;
    overflow: hidden;
    color: #000;
    background: #fff;
    font-family: 'Courier New', Courier, monospace;
    font-size: 9pt;
    line-height: 1.15;
  }

  .kot-header,
  .kot-footer {
    text-align: center;
    font-weight: bold;
  }

  .kot-header {
    font-size: 11pt;
    margin-bottom: 1mm;
  }

  .kot-rule {
    border-top: 1px dashed #000;
    margin: 1.5mm 0;
  }

  .kot-meta,
  .kot-item-main {
    display: flex;
    justify-content: space-between;
    gap: 4mm;
    min-width: 0;
    overflow-wrap: anywhere;
  }

  .kot-item-main strong:first-child {
    min-width: 0;
    overflow-wrap: anywhere;
  }

  .kot-item-main strong:last-child {
    flex-shrink: 0;
  }

  .kot-item {
    margin-bottom: 1mm;
  }

  .kot-item-detail,
  .kot-notes {
    margin-top: 0.5mm;
    padding-left: 3mm;
  }

  .kot-item-detail {
    display: flex;
    flex-direction: column;
  }

  .receipt-paper div[style*="font-size:15px"] { font-size: 14pt !important; font-weight: 900 !important; }

  /* Force black — thermal has no colour ink */
  #receipt-wrapper,
  #receipt-wrapper * {
    font-family: Arial, Helvetica, sans-serif !important;
    color: #000 !important;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
    background: transparent !important;
  }

  /* Keep logo visible when printing */
  #receipt-wrapper img.receipt-logo {
    display: inline-block !important;
    max-width: 160px !important;
    max-height: 90px !important;
  }


  @page {
    size: 76mm auto;
    margin: 0;
  }
}

#receipt-wrapper {
  font-family: Arial, Helvetica, sans-serif;
}
</style>

