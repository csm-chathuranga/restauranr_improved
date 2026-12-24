<template>
  <div class="flex flex-1 overflow-hidden min-w-0" :style="isDark ? 'background:#0f172a' : 'background:#f1f5f9'">

    <!-- ── LEFT: Menu ── -->
    <div class="flex flex-col flex-1 min-w-0 overflow-hidden">

      <!-- Table bar + search -->
      <div class="flex items-center gap-3 px-4 py-2.5 bg-white dark:bg-slate-800 border-b border-gray-200 dark:border-slate-700 shrink-0 shadow-sm">
        <button @click="$emit('back')" type="button"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-gray-100 text-gray-600 hover:bg-gray-200 transition-colors shrink-0">
          <ArrowLeftIcon class="w-4 h-4" /> Tables
        </button>
        <div class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-amber-50 border border-amber-300 text-amber-700 font-bold text-sm shrink-0">
          🍽️ {{ tableLabel }}
        </div>
        <button @click="openTableSwitch" type="button"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-blue-50 text-blue-600 border border-blue-200 hover:bg-blue-100 transition-colors shrink-0">
          <ArrowsRightLeftIcon class="w-4 h-4" /> Switch Table
        </button>
        <div class="relative flex-1 max-w-md">
          <MagnifyingGlassIcon class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" />
          <input v-model="search" type="text" placeholder="Search menu…"
            class="w-full pl-9 pr-3 py-2 rounded-lg border border-gray-200 bg-gray-50 text-sm focus:outline-none focus:border-amber-500" />
        </div>
      </div>

      <!-- Category pills -->
      <div class="flex gap-2 px-4 py-2 bg-white dark:bg-slate-800 border-b border-gray-200 dark:border-slate-700 overflow-x-auto shrink-0">
        <button v-for="cat in categories" :key="cat" @click="activeCategory = cat" type="button"
          class="px-4 py-1.5 rounded-full text-xs font-bold whitespace-nowrap transition-colors"
          :class="activeCategory === cat ? 'bg-amber-500 text-white shadow-sm' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'">
          {{ cat }}
        </button>
      </div>

      <!-- Menu grid -->
      <div class="flex-1 overflow-y-auto p-4">
        <div v-if="loadingProducts || loadingOrder" class="flex items-center justify-center h-40 text-gray-400">
          <ArrowPathIcon class="w-6 h-6 animate-spin mr-2" /> Loading menu…
        </div>
        <div v-else-if="!menu.length" class="flex items-center justify-center h-40 text-gray-400 text-sm">
          No items found.
        </div>
        <div v-else class="grid gap-3" style="grid-template-columns:repeat(auto-fill,minmax(150px,1fr))">
          <button
            v-for="p in menu" :key="p.id" type="button"
            @click="addProduct(p)"
            :disabled="isOutOfStock(p)"
            class="relative flex flex-col text-left rounded-2xl overflow-hidden bg-white dark:bg-slate-800 border-2 shadow-sm transition-all select-none"
            :class="isOutOfStock(p)
              ? 'border-gray-100 opacity-40 cursor-not-allowed'
              : qtyOf(p.id) > 0
                ? 'border-amber-400 shadow-md shadow-amber-100'
                : 'border-gray-200 hover:border-amber-300 hover:shadow-md active:scale-95'"
          >
            <span v-if="qtyOf(p.id) > 0"
              class="absolute top-2 right-2 z-10 min-w-[1.5rem] h-6 px-1.5 rounded-full text-white text-xs font-bold flex items-center justify-center shadow"
              :class="kotStatusOf(p.id) === 'sent' ? 'bg-green-500' : kotStatusOf(p.id) === 'mixed' ? 'bg-orange-500' : 'bg-red-500'">
              {{ qtyOf(p.id) }}
            </span>
            <div class="w-full aspect-[16/10] bg-gray-100 overflow-hidden">
              <img v-if="p.image" :src="p.image" :alt="p.name" class="w-full h-full object-cover" />
              <div v-else class="w-full h-full flex items-center justify-center text-3xl"
                style="background:linear-gradient(135deg,#fff7ed,#fed7aa)">🍴</div>
            </div>
            <div class="p-2.5">
              <p class="text-sm font-semibold text-gray-800 leading-tight line-clamp-2">{{ p.name }}</p>
              <p class="text-sm font-bold text-amber-600 mt-1">LKR {{ lkr(p.selling_price) }}</p>
              <span v-if="canMake(p) !== null"
                class="inline-block mt-1.5 px-2 py-0.5 rounded-md text-[10px] font-extrabold text-white"
                :class="canMake(p) === 0 ? 'bg-red-500' : canMake(p) <= 10 ? 'bg-amber-500' : 'bg-green-500'">
                {{ canMake(p) === 0 ? 'No ingredients' : `${canMake(p)} left` }}
              </span>
            </div>
          </button>
        </div>
      </div>
    </div>

    <!-- ── RIGHT: Table order ── -->
    <div class="flex flex-col w-[36rem] max-w-[48%] shrink-0 border-l overflow-hidden"
         :class="isDark ? 'bg-slate-900 border-slate-700' : 'bg-white border-gray-200'">

      <!-- Header -->
      <div class="px-4 py-3 border-b shrink-0"
           :class="isDark ? 'border-slate-700' : 'border-gray-200'"
           :style="isDark ? 'background:linear-gradient(135deg,#1e293b,#1e3a5f)' : 'background:linear-gradient(135deg,#fffbeb,#fef3c7)'">
        <div class="flex items-center justify-between">
          <div>
            <p class="text-xs font-semibold text-amber-600 uppercase tracking-wide">Dine-in order</p>
            <h3 class="text-lg font-black text-gray-900 leading-tight">{{ tableLabel }}</h3>
          </div>
          <div class="flex items-center gap-2">
            <span class="text-[11px] font-bold px-2.5 py-1 rounded-full"
              :class="saleId ? 'bg-orange-100 text-orange-700' : 'bg-green-100 text-green-700'">
              {{ saleId ? (invoiceNumber || 'Open order') : 'New order' }}
            </span>
            <button v-if="items.length || saleId" @click="showCancelConfirm = true" type="button"
              class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-red-50 text-red-600 border border-red-200 hover:bg-red-100 transition-colors">
              🗑 Cancel Bill
            </button>
          </div>
        </div>

        <div class="flex items-center gap-2 mt-3 flex-wrap">
          <!-- Seats: table capacity and how many are free -->
          <div v-if="capacity" class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-xs font-bold text-white"
            :class="overCapacity ? 'bg-red-500' : 'bg-amber-500'">
            <UsersIcon class="w-4 h-4" />
            <span>{{ capacity }} seats</span>
            <span class="opacity-80">·</span>
            <span>{{ overCapacity ? `${guests - capacity} over` : `${seatsLeft} free` }}</span>
          </div>
          <div class="flex items-center gap-1 rounded-lg border border-amber-200 px-1"
               :class="isDark ? 'bg-slate-700' : 'bg-white'">
            <button @click="guests = Math.max(1, guests - 1)" type="button" class="w-6 h-7 text-gray-500 hover:text-amber-600 font-bold">−</button>
            <span class="text-xs font-bold text-gray-700 w-14 text-center">{{ guests }} guest{{ guests === 1 ? '' : 's' }}</span>
            <button @click="guests++" type="button" class="w-6 h-7 text-gray-500 hover:text-amber-600 font-bold">+</button>
          </div>
          <select v-if="waiters.length" v-model="waiterId" :disabled="isWaiterUser"
            :class="isDark ? 'bg-slate-700 text-slate-200 disabled:bg-slate-600' : 'bg-white text-gray-700 disabled:bg-amber-50 disabled:text-amber-800'"
            class="flex-1 min-w-[8rem] px-2 py-1.5 rounded-lg border border-amber-200 text-xs font-medium focus:outline-none focus:border-amber-500">
            <option value="">Assign waiter…</option>
            <option v-for="w in waiters" :key="w.id" :value="w.id">{{ w.name }}</option>
          </select>
        </div>
      </div>

      <!-- Items -->
      <div class="flex-1 overflow-y-auto px-3 py-2 space-y-2">
        <div v-if="!items.length" class="flex flex-col items-center justify-center h-full text-gray-300 gap-2">
          <span class="text-5xl">🍽️</span>
          <p class="text-sm font-medium">Tap menu items to add them to this table</p>
        </div>

        <div v-for="(item, idx) in items" :key="item.product_id"
          class="rounded-xl border px-3 py-2"
          :class="isDark ? 'border-slate-700 bg-slate-800' : 'border-gray-200 bg-gray-50'">
          <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
              <p class="text-sm font-semibold text-gray-800 leading-tight">{{ item.name }}</p>
              <p class="text-xs text-gray-400">LKR {{ lkr(item.price) }}<span v-if="deposit(item) > 0"> · +{{ lkr(deposit(item)) }} deposit</span></p>
            </div>
            <button @click="removeItem(idx)" type="button" title="Remove"
              class="shrink-0 p-1.5 rounded-lg text-white bg-red-500 hover:bg-red-600 shadow-sm transition-colors">
              <TrashIcon class="w-4 h-4" />
            </button>
          </div>
          <div class="flex items-center justify-between mt-2">
            <div class="flex items-center gap-2">
              <div class="flex items-center gap-1 rounded-lg border"
                   :class="isDark ? 'bg-slate-700 border-slate-600' : 'bg-white border-gray-200'">
                <button @click="changeQty(item, -1)" type="button" class="w-8 h-8 flex items-center justify-center text-gray-500 hover:text-red-500">
                  <MinusIcon class="w-4 h-4" />
                </button>
                <span class="w-8 text-center text-sm font-bold text-gray-800">{{ item.quantity }}</span>
                <button @click="changeQty(item, 1)" type="button" class="w-8 h-8 flex items-center justify-center text-gray-500 hover:text-green-600">
                  <PlusIcon class="w-4 h-4" />
                </button>
              </div>
              <!-- KOT status badge -->
              <span v-if="item.kot_sent"
                class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-green-100 text-green-700 border border-green-200">
                ✓ Sent
              </span>
              <span v-else
                class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-orange-100 text-orange-600 border border-orange-200">
                ● New
              </span>
            </div>
            <div class="flex items-center gap-2">
              <button @click="item.showNote = !item.showNote" type="button"
                class="text-xs font-semibold px-3 py-1.5 rounded-md border transition-colors"
                :class="item.note ? 'bg-amber-500 border-amber-500 text-white' : 'bg-amber-50 border-amber-300 text-amber-600 hover:bg-amber-100'">
                🍳 Extra Kitchen Note
              </button>
              <span class="text-sm font-bold text-gray-900 w-24 text-right">{{ lkr(lineTotal(item)) }}</span>
            </div>
          </div>
          <p v-if="itemWarning(item)" class="mt-2 inline-flex items-center gap-1 px-2 py-1 rounded-md bg-red-500 text-white text-[11px] font-bold">
            <ExclamationTriangleIcon class="w-3.5 h-3.5" /> {{ itemWarning(item) }} — check ingredient stock
          </p>
          <div v-if="item.showNote" class="mt-2 space-y-1.5">
            <div class="flex flex-wrap gap-1">
              <button v-for="n in quickNotes" :key="n" type="button" @click="toggleNote(item, n)"
                class="text-[10px] font-semibold px-2 py-0.5 rounded-full border transition-colors"
                :class="hasNote(item, n) ? 'bg-amber-500 border-amber-500 text-white' : 'bg-white border-gray-200 text-gray-500 hover:border-amber-300'">
                {{ n }}
              </button>
            </div>
            <input v-model="item.note" type="text" placeholder="Special instructions…"
              class="w-full px-2 py-1 rounded-md border border-gray-200 text-xs focus:outline-none focus:border-amber-500" />
          </div>
        </div>
      </div>

      <!-- Totals + actions -->
      <div class="shrink-0 border-t-2 border-amber-200 px-4 py-3 space-y-2"
           :class="isDark ? 'bg-slate-800' : 'bg-white'">
        <div class="grid grid-cols-3 gap-2 text-xs text-gray-500 font-semibold">
          <label class="flex flex-col gap-1">Service %
            <input v-model.number="servicePct" type="number" min="0" max="100" @wheel.prevent
              class="px-2 py-1.5 rounded-md border text-sm focus:outline-none focus:border-amber-500"
              :class="isDark ? 'bg-slate-700 border-slate-600 text-slate-100' : 'border-gray-200 text-gray-800'" />
          </label>
          <label class="flex flex-col gap-1">Tax
            <select v-model="taxId" class="px-2 py-1.5 rounded-md border text-sm focus:outline-none focus:border-amber-500"
                    :class="isDark ? 'bg-slate-700 border-slate-600 text-slate-100' : 'border-gray-200 text-gray-800'">
              <option value="">None</option>
              <option v-for="t in taxes" :key="t.id" :value="t.id">{{ t.name }} ({{ t.rate }}%)</option>
            </select>
          </label>
          <label class="flex flex-col gap-1">Discount
            <input v-model.number="discount" type="number" min="0" @wheel.prevent
              class="px-2 py-1.5 rounded-md border text-sm focus:outline-none focus:border-amber-500"
              :class="isDark ? 'bg-slate-700 border-slate-600 text-slate-100' : 'border-gray-200 text-gray-800'" />
          </label>
        </div>

        <div class="text-xs text-gray-500 space-y-0.5">
          <div class="flex justify-between"><span>Subtotal</span><span>LKR {{ lkr(subtotal) }}</span></div>
          <div v-if="serviceCharge > 0" class="flex justify-between"><span>Service charge</span><span>+ {{ lkr(serviceCharge) }}</span></div>
          <div v-if="taxAmount > 0" class="flex justify-between"><span>Tax</span><span>+ {{ lkr(taxAmount) }}</span></div>
          <div v-if="discountAmount > 0" class="flex justify-between text-green-600"><span>Discount</span><span>− {{ lkr(discountAmount) }}</span></div>
        </div>
        <div class="flex items-center justify-between">
          <span class="text-sm font-bold text-gray-700">TOTAL</span>
          <span class="text-2xl font-black text-amber-600">LKR {{ lkr(total) }}</span>
        </div>

        <!-- Cash given by the customer — printed on the bill with the change -->
        <div v-if="items.length" class="rounded-xl border px-3 py-2 space-y-1.5"
             :class="isDark ? 'border-slate-600 bg-slate-700/50' : 'border-amber-200 bg-amber-50/50'">
          <div class="flex items-center gap-2">
            <label class="text-xs font-bold text-gray-600 shrink-0">💵 Cash given</label>
            <input v-model.number="cashGiven" type="number" min="0" placeholder="0.00" @wheel.prevent
              class="flex-1 min-w-0 px-2 py-1.5 rounded-md border text-sm font-bold text-right focus:outline-none focus:border-amber-500"
              :class="isDark ? 'bg-slate-700 border-slate-600 text-slate-100' : 'bg-white border-gray-200 text-gray-800'" />
            <button type="button" @click="cashGiven = total"
              class="px-2.5 py-1.5 rounded-md text-xs font-bold bg-amber-100 text-amber-700 border border-amber-300 hover:bg-amber-200 shrink-0">Exact</button>
            <button v-if="cashGiven !== ''" type="button" @click="cashGiven = ''" title="Clear"
              class="px-2 py-1.5 rounded-md text-xs text-gray-400 hover:text-gray-700 shrink-0">✕</button>
          </div>
          <div class="flex gap-1.5 flex-wrap">
            <button v-for="d in quickAmounts" :key="d" type="button" @click="cashGiven = d"
              class="px-2.5 py-1 rounded-md bg-white border border-gray-200 text-xs font-semibold text-gray-600 hover:bg-amber-100 hover:text-amber-700">
              {{ lkr(d) }}
            </button>
          </div>
          <div v-if="cashShort" class="flex justify-between text-xs font-bold text-red-600">
            <span>Short by</span><span>LKR {{ lkr(total - cashGiven) }}</span>
          </div>
          <div v-else-if="cashGiven !== '' && Number(cashGiven) > 0" class="flex justify-between text-sm font-bold text-green-600">
            <span>Change</span><span>LKR {{ lkr(cashChange) }}</span>
          </div>
        </div>

        <p v-if="error" class="text-xs text-red-600 bg-red-50 border border-red-200 rounded-lg px-3 py-2">{{ error }}</p>

        <div class="space-y-2">
          <!-- Send to Kitchen — primary action when there are new items -->
          <button @click="sendToKitchen" :disabled="!newItemCount || sendingKot || saving" type="button"
            class="w-full py-3.5 rounded-xl font-bold text-base shadow-lg transition-all disabled:opacity-40 disabled:cursor-not-allowed relative overflow-hidden"
            :class="newItemCount ? 'bg-red-600 hover:bg-red-700 text-white' : 'bg-gray-200 text-gray-400'">
            <span v-if="sendingKot">Sending…</span>
            <span v-else>
              🍳 Send to Kitchen
              <span v-if="newItemCount" class="ml-2 inline-flex items-center justify-center w-5 h-5 rounded-full bg-white text-red-600 text-xs font-black">{{ newItemCount }}</span>
            </span>
          </button>

          <div class="grid grid-cols-2 gap-2">
            <button @click="holdOrder" :disabled="!items.length || saving || sendingKot" type="button"
              class="py-2.5 rounded-xl bg-gray-700 hover:bg-gray-800 text-white font-bold text-sm shadow transition-colors disabled:opacity-40 disabled:cursor-not-allowed">
              {{ saving ? 'Saving…' : '💾 Hold' }}
            </button>
            <button @click="printBill" :disabled="!items.length || saving || sendingKot" type="button"
              class="py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-sm shadow transition-colors disabled:opacity-40 disabled:cursor-not-allowed">
              🖨️ Print Bill
            </button>
          </div>
          <button @click="openPayment" :disabled="!items.length || saving || sendingKot" type="button"
            class="w-full py-3 rounded-xl bg-green-600 hover:bg-green-700 text-white font-bold text-base shadow-lg transition-colors disabled:opacity-40 disabled:cursor-not-allowed">
            💳 Pay Now
          </button>
        </div>
      </div>
    </div>

    <!-- ── Payment modal ── -->
    <div v-if="showPayment" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4" @click.self="showPayment = false">
      <div class="w-full max-w-sm rounded-2xl shadow-2xl"
           :class="isDark ? 'bg-slate-800 border border-slate-700' : 'bg-white'">
        <div class="px-5 py-4 border-b flex items-center justify-between rounded-t-2xl"
             :class="isDark ? 'border-slate-700' : 'border-gray-100'">
          <div>
            <h3 class="text-base font-bold text-gray-900">Pay {{ tableLabel }}</h3>
            <p class="text-xs text-gray-400">Total LKR {{ lkr(total) }}</p>
          </div>
          <button @click="showPayment = false" type="button" class="w-8 h-8 text-gray-400 hover:text-gray-700 hover:bg-gray-100 rounded-lg text-xl leading-none">✕</button>
        </div>
        <div class="p-5 space-y-4 rounded-b-2xl overflow-visible">
          <div class="grid grid-cols-2 gap-2">
            <button v-for="m in ['cash', 'card']" :key="m" type="button" @click="selectMethod(m)"
              class="py-2.5 rounded-xl border-2 font-bold text-sm capitalize transition-all"
              :class="paymentMethod === m ? 'border-amber-500 bg-amber-50 text-amber-700' : 'border-gray-200 text-gray-500 hover:border-gray-300'">
              {{ m === 'cash' ? '💵 Cash' : '💳 Card' }}
            </button>
          </div>

          <div v-if="paymentMethod === 'cash'" class="space-y-2">
            <label class="text-xs font-semibold text-gray-500">Amount received</label>
            <input v-model.number="amountPaid" type="number" min="0" @wheel.prevent ref="amountRef"
              class="w-full px-3 py-2.5 rounded-xl border-2 border-gray-200 text-lg font-bold focus:outline-none focus:border-amber-500" />
            <div class="flex gap-1.5 flex-wrap">
              <button v-for="d in quickAmounts" :key="d" type="button" @click="amountPaid = d"
                class="px-3 py-1 rounded-lg bg-gray-100 text-xs font-semibold text-gray-600 hover:bg-amber-100 hover:text-amber-700">
                {{ lkr(d) }}
              </button>
            </div>
            <div class="flex justify-between text-sm font-bold" :class="changeDue > 0 ? 'text-green-600' : 'text-gray-400'">
              <span>Change</span><span>LKR {{ lkr(changeDue) }}</span>
            </div>
          </div>

          <div v-else class="space-y-2">
            <label class="text-xs font-semibold text-gray-500">Card reference (optional)</label>
            <input v-model="cardReference" type="text"
              class="w-full px-3 py-2.5 rounded-xl border-2 border-gray-200 text-sm focus:outline-none focus:border-amber-500" />
          </div>

          <div class="relative" ref="customerDropdownRef">
            <label class="text-xs font-semibold text-gray-500">Customer (optional)</label>
            <div class="relative mt-1">
              <input
                v-model="customerSearch"
                type="text"
                :placeholder="selectedCustomerName || 'Walk-in customer'"
                @focus="customerOpen = true"
                @input="customerOpen = true"
                class="w-full px-3 py-2 rounded-xl border-2 border-gray-200 text-sm focus:outline-none focus:border-amber-500 pr-8"
              />
              <button v-if="customerId" @click.prevent="clearCustomer" type="button"
                class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">✕</button>
            </div>
            <div v-if="customerOpen && filteredCustomers.length"
              class="absolute z-20 w-full mt-1 bg-white border-2 border-amber-300 rounded-xl shadow-xl max-h-48 overflow-y-auto">
              <button type="button" @click="selectCustomer(null)"
                class="w-full text-left px-3 py-2 text-sm text-gray-400 hover:bg-amber-50 border-b border-gray-100">
                Walk-in customer
              </button>
              <button v-for="c in filteredCustomers" :key="c.id" type="button" @click="selectCustomer(c)"
                class="w-full text-left px-3 py-2 text-sm text-gray-700 hover:bg-amber-50"
                :class="customerId == c.id ? 'bg-amber-50 font-bold text-amber-700' : ''">
                {{ c.name }}
                <span v-if="c.phone" class="text-xs text-gray-400 ml-1">{{ c.phone }}</span>
              </button>
            </div>
          </div>

          <p v-if="error" class="text-xs text-red-600 bg-red-50 border border-red-200 rounded-lg px-3 py-2">{{ error }}</p>

          <button @click="confirmPayment" :disabled="saving" type="button"
            class="w-full py-3 rounded-xl bg-green-500 text-white font-bold hover:bg-green-600 transition-colors disabled:opacity-50">
            {{ saving ? 'Processing…' : 'Confirm Payment' }}
          </button>
        </div>
      </div>
    </div>
  </div>

  <!-- ── Cancel Bill Confirm ── -->
  <Teleport to="body">
    <div v-if="showCancelConfirm" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm">
      <div class="rounded-2xl shadow-2xl w-80 p-6 mx-4"
           :class="isDark ? 'bg-slate-800 border border-slate-700' : 'bg-white'">
        <div class="flex flex-col items-center text-center gap-3">
          <div class="w-14 h-14 rounded-full bg-red-100 flex items-center justify-center text-2xl">🗑️</div>
          <div>
            <h3 class="text-base font-black text-gray-900">Cancel this bill?</h3>
            <p class="text-sm text-gray-500 mt-1">
              This will delete the order for <strong>{{ tableLabel }}</strong> and clear the table.
              <span v-if="invoiceNumber" class="block mt-1 text-xs text-gray-400">{{ invoiceNumber }}</span>
            </p>
          </div>
          <p class="text-xs text-red-500 font-semibold">This cannot be undone.</p>
        </div>
        <div class="flex gap-3 mt-5">
          <button @click="showCancelConfirm = false" type="button"
            class="flex-1 py-2.5 rounded-xl border border-gray-200 text-sm font-semibold text-gray-600 hover:bg-gray-50 transition-colors">
            Keep Order
          </button>
          <button @click="cancelBill" :disabled="cancelling" type="button"
            class="flex-1 py-2.5 rounded-xl bg-red-500 hover:bg-red-600 disabled:opacity-60 text-white text-sm font-bold transition-colors">
            {{ cancelling ? 'Cancelling…' : 'Yes, Cancel' }}
          </button>
        </div>
      </div>
    </div>
  </Teleport>

  <!-- ── Table Switch Modal ── -->
  <Teleport to="body">
    <div v-if="showTableSwitch" class="fixed inset-0 z-50 flex flex-col"
         :class="isDark ? 'bg-slate-900' : 'bg-white'">
      <!-- Header -->
      <div class="flex items-center gap-3 px-4 py-2 border-b-2 border-amber-200 shrink-0 shadow-sm flex-wrap"
           :class="isDark ? 'bg-slate-800' : 'bg-white'">
        <button @click="showTableSwitch = false" type="button"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-gray-100 text-gray-600 hover:bg-gray-200">
          <ArrowLeftIcon class="w-4 h-4" /> Cancel
        </button>
        <h2 class="text-sm font-black text-gray-800">Switch Table</h2>
        <div class="flex gap-1.5 flex-wrap ml-2">
          <button v-for="sec in ['All', ...switchSections]" :key="sec"
            @click="activeSwitchSection = sec" type="button"
            class="px-3 py-1 rounded-full text-xs font-semibold transition-colors"
            :class="activeSwitchSection === sec ? 'bg-amber-500 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'">
            {{ sec }}
          </button>
        </div>
        <div class="ml-auto flex items-center gap-3 text-xs text-gray-500 flex-wrap">
          <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-amber-400 inline-block"></span>Current</span>
          <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-green-400 inline-block"></span>Available</span>
          <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-orange-400 inline-block"></span>Occupied</span>
          <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-purple-400 inline-block"></span>Reserved</span>
        </div>
      </div>
      <div class="px-5 py-2 border-b shrink-0 text-xs font-semibold"
           :class="isDark ? 'bg-slate-800 border-slate-700 text-amber-400' : 'bg-amber-50 border-amber-200 text-amber-700'">
        Currently on: <strong>{{ tableLabel }}</strong> — order will be held automatically before switching
      </div>
      <!-- Floor canvas -->
      <div class="flex-1 overflow-auto p-4" :style="isDark ? 'background:#0f172a' : 'background:#f1f5f9'">
        <div v-if="floorLoading" class="flex items-center justify-center h-full text-gray-400">
          <ArrowPathIcon class="w-6 h-6 animate-spin mr-2" /> Loading floor plan…
        </div>
        <div v-else class="relative" :style="switchCanvas">
          <div v-for="t in switchFiltered" :key="t.id"
            class="absolute select-none transition-transform"
            :class="isCurrent(t) ? 'cursor-not-allowed' : 'cursor-pointer hover:scale-105 hover:z-10'"
            :style="tStyle(t)"
            @click="switchToTable(t)">
            <!-- Current table ring -->
            <div v-if="isCurrent(t)"
              class="absolute inset-0 rounded-xl ring-4 ring-amber-400 ring-offset-2 z-10 pointer-events-none" />
            <svg :width="tStyle(t).width" :height="tStyle(t).height"
              :viewBox="'0 0 '+svgW(t)+' '+svgH(t)" xmlns="http://www.w3.org/2000/svg">
              <g :fill="isCurrent(t) ? '#d97706' : cColor(t.status)">
                <rect v-for="i in topChairs(t)" :key="'t'+i" :x="chairX(t,'top',i,topChairs(t))" y="2" :width="cw" :height="ch" rx="4"/>
                <rect v-for="i in topChairs(t)" :key="'b'+i" :x="chairX(t,'top',i,topChairs(t))" :y="svgH(t)-ch-2" :width="cw" :height="ch" rx="4"/>
                <rect v-for="i in sideChairs(t)" :key="'l'+i" x="2" :y="chairY(t,i,sideChairs(t))" :width="ch" :height="cw" rx="4"/>
                <rect v-for="i in sideChairs(t)" :key="'r'+i" :x="svgW(t)-ch-2" :y="chairY(t,i,sideChairs(t))" :width="ch" :height="cw" rx="4"/>
              </g>
              <rect :x="pad" :y="pad" :width="svgW(t)-pad*2" :height="svgH(t)-pad*2"
                :rx="t.shape==='circle'?(svgW(t)-pad*2)/2:10"
                :fill="isCurrent(t) ? '#f59e0b' : tColor(t.status)"
                filter="url(#sw)"/>
              <defs><filter id="sw" x="-10%" y="-10%" width="120%" height="120%"><feDropShadow dx="0" dy="2" stdDeviation="3" flood-opacity="0.25"/></filter></defs>
              <text :x="svgW(t)/2" :y="svgH(t)/2-5" text-anchor="middle" dominant-baseline="middle"
                fill="white" font-weight="800" font-size="13" font-family="sans-serif">
                {{ t.table_number ?? t.number }}
              </text>
              <text :x="svgW(t)/2" :y="svgH(t)/2+9" text-anchor="middle" dominant-baseline="middle"
                fill="rgba(255,255,255,0.8)" font-size="10" font-family="sans-serif">
                {{ isCurrent(t) ? '← HERE' : t.capacity+'p' }}
              </text>
              <text v-if="t.active_sale && !isCurrent(t)" :x="svgW(t)/2" :y="svgH(t)/2+22"
                text-anchor="middle" dominant-baseline="middle"
                fill="rgba(255,255,255,0.65)" font-size="8" font-family="sans-serif">
                LKR {{ Number(t.active_sale.total||0).toLocaleString() }}
              </text>
            </svg>
          </div>
        </div>
      </div>
    </div>
  </Teleport>

</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import axios from 'axios'
import { useUiStore } from '@/stores/ui'
import {
  ArrowLeftIcon, ArrowPathIcon, ExclamationTriangleIcon, MagnifyingGlassIcon,
  MinusIcon, PlusIcon, TrashIcon, UsersIcon, ArrowsRightLeftIcon,
} from '@heroicons/vue/24/outline'
import { useDineInOrder } from '@/composables/useDineInOrder'

const props = defineProps({
  tableNumber:     { type: String, required: true },
  capacity:        { type: Number, default: 0 },
  products:        { type: Array, default: () => [] },
  customers:       { type: Array, default: () => [] },
  taxes:           { type: Array, default: () => [] },
  draftBills:      { type: Array, default: () => [] },
  loadingProducts: { type: Boolean, default: false },
})
const emit = defineEmits(['back', 'saved', 'printed', 'paid', 'kot-sent', 'switch-table'])

const ui     = useUiStore()
const isDark = computed(() => ui.darkMode)

const {
  items, saleId, invoiceNumber, loadingOrder, saving, sendingKot, error,
  guests, waiterId, waiters, isWaiterUser, customerId, tableLabel, seatsLeft, overCapacity,
  servicePct, taxId, discount, search, activeCategory,
  showPayment, paymentMethod, amountPaid, cardReference, amountRef, cashGiven,
  newItemCount,
  categories, menu, subtotal, serviceCharge, taxAmount, discountAmount, total, changeDue, quickAmounts,
  cashChange, cashShort,
  quickNotes, lkr, isOutOfStock, qtyOf, kotStatusOf, deposit, lineTotal, hasNote, canMake, itemWarning, warningCount,
  addProduct, changeQty, removeItem, toggleNote,
  holdOrder, printBill, sendToKitchen, openPayment, selectMethod, confirmPayment,
} = useDineInOrder(props, emit)

// ── Cancel bill ─────────────────────────────────────────
const showCancelConfirm = ref(false)
const cancelling        = ref(false)

async function cancelBill() {
  cancelling.value = true
  try {
    if (saleId.value) {
      await axios.delete(`/api/sales/${saleId.value}`)
    }
    showCancelConfirm.value = false
    emit('back')
  } catch (e) {
    error.value = e.response?.data?.message ?? 'Failed to cancel bill.'
    showCancelConfirm.value = false
  } finally { cancelling.value = false }
}

// ── Table switch floor plan ──────────────────────────────
const showTableSwitch  = ref(false)
const floorData        = ref({})
const floorLoading     = ref(false)
const activeSwitchSection = ref('All')

const CELL = 110
const cw = 20, ch = 10, pad = ch + 6

const switchSections = computed(() => Object.keys(floorData.value).filter(Boolean))
const switchAllTables = computed(() => Object.values(floorData.value).flat())
const switchFiltered  = computed(() => {
  let list = activeSwitchSection.value === 'All'
    ? switchAllTables.value
    : switchAllTables.value.filter(t => t.section === activeSwitchSection.value)
  const posCount = {}
  for (const t of list) { const k = `${t.pos_x},${t.pos_y}`; posCount[k] = (posCount[k]||0)+1 }
  const dups = new Set(Object.keys(posCount).filter(k => posCount[k] > 1 || k.includes('null')))
  let col = 0, row = 0
  return list.map(t => {
    const k = `${t.pos_x},${t.pos_y}`
    if (t.pos_x != null && t.pos_y != null && !dups.has(k)) return t
    const tw = t.width || 2
    const placed = { ...t, pos_x: col, pos_y: row }
    col += tw; if (col >= 10) { col = 0; row += (t.height || 2) }
    return placed
  })
})
const switchCanvas = computed(() => {
  if (!switchFiltered.value.length) return { width: '800px', height: '500px' }
  const maxX = Math.max(...switchFiltered.value.map(t => (t.pos_x||0)+(t.width||2))) * CELL + 40
  const maxY = Math.max(...switchFiltered.value.map(t => (t.pos_y||0)+(t.height||2))) * CELL + 40
  return { width: Math.max(maxX,800)+'px', height: Math.max(maxY,400)+'px' }
})
function tStyle(t) {
  return { left:(t.pos_x||0)*CELL+20+'px', top:(t.pos_y||0)*CELL+20+'px',
           width:(t.width||2)*CELL-8+'px', height:(t.height||2)*CELL-8+'px' }
}
function svgW(t) { return (t.width||2)*CELL-8 }
function svgH(t) { return (t.height||2)*CELL-8 }
function topChairs(t)  { return Math.max(1, Math.round((t.capacity||2)/2.5)) }
function sideChairs(t) { return Math.floor((t.capacity||2)/4) }
function chairX(t,_,i,total) { return pad + (svgW(t)-pad*2)/(total+1)*i - cw/2 }
function chairY(t,i,total)   { return pad + (svgH(t)-pad*2)/(total+1)*i - cw/2 }
function tColor(status) {
  return {available:'#22c55e',occupied:'#f97316',reserved:'#a855f7',maintenance:'#9ca3af'}[status]??'#9ca3af'
}
function cColor(status) {
  return {available:'#16a34a',occupied:'#c2410c',reserved:'#7e22ce',maintenance:'#6b7280'}[status]??'#6b7280'
}
function isCurrent(t) { return String(t.table_number ?? t.number) === String(props.tableNumber) }

async function openTableSwitch() {
  showTableSwitch.value = true
  activeSwitchSection.value = 'All'
  floorLoading.value = true
  try {
    const { data } = await axios.get('/api/tables/floor-plan')
    floorData.value = data
  } catch { floorData.value = {} }
  finally { floorLoading.value = false }
}

async function switchToTable(t) {
  if (isCurrent(t)) return
  showTableSwitch.value = false
  await holdOrder()
  emit('switch-table', String(t.table_number ?? t.number))
}

// ── Searchable customer dropdown ────────────────────────
const customerSearch = ref('')
const customerOpen   = ref(false)
const customerDropdownRef = ref(null)

const selectedCustomerName = computed(() => {
  if (!customerId.value) return ''
  return props.customers.find(c => c.id == customerId.value)?.name || ''
})

const filteredCustomers = computed(() => {
  const q = customerSearch.value.trim().toLowerCase()
  if (!q) return props.customers
  return props.customers.filter(c =>
    (c.name || '').toLowerCase().includes(q) ||
    (c.phone || '').includes(q)
  )
})

function selectCustomer(c) {
  customerId.value    = c ? c.id : ''
  customerSearch.value = ''
  customerOpen.value  = false
}

function clearCustomer() {
  customerId.value    = ''
  customerSearch.value = ''
  customerOpen.value  = false
}

function onClickOutside(e) {
  if (customerDropdownRef.value && !customerDropdownRef.value.contains(e.target)) {
    customerOpen.value = false
  }
}

onMounted(() => document.addEventListener('mousedown', onClickOutside))
onUnmounted(() => document.removeEventListener('mousedown', onClickOutside))
</script>
