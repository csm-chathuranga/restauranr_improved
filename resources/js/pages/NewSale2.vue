<template>
  <div class="flex flex-col overflow-hidden" :style="`height: calc(100vh - 60px); background:${isDark ? '#0f172a' : '#f1f5f9'}`">

    <!-- Top bar -->
    <div class="flex items-center gap-2 px-4 py-2 bg-white dark:bg-slate-800 border-b-2 border-amber-200 dark:border-slate-700 shrink-0 flex-wrap shadow-sm">
      <router-link to="/sales" class="inline-flex items-center gap-1 text-sm text-gray-500 hover:text-gray-800 shrink-0">
        <ArrowLeftIcon class="w-4 h-4" /> Bills
      </router-link>
      <span class="text-gray-300 shrink-0">/</span>
      <h2 class="text-sm font-semibold text-gray-800 shrink-0">New Bill</h2>

      <div class="ml-auto shrink-0 flex items-center gap-1.5">
        <router-link v-if="lastReceiptId" :to="`/sales/${lastReceiptId}`"
          class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-semibold transition-colors bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100 dark:bg-blue-600 dark:text-white dark:border-blue-600 dark:hover:bg-blue-500">
          <PrinterIcon class="w-3.5 h-3.5" /> Last Receipt
        </router-link>
        <button v-if="kbShortcutsEnabled" @click="showKbHelp = !showKbHelp" type="button"
          class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-xs transition-colors text-gray-400 hover:text-gray-700 hover:bg-gray-100 dark:text-slate-400 dark:hover:text-white dark:hover:bg-slate-700">
          <QuestionMarkCircleIcon class="w-4 h-4" /><span class="hidden sm:inline">Shortcuts</span>
        </button>
      </div>

      <!-- Draft tabs -->
      <div class="flex items-center gap-1.5 flex-wrap">
        <span class="text-xs text-gray-400 font-medium shrink-0">Drafts:</span>
        <button @click="refreshDrafts" :disabled="refreshingDrafts" title="Refresh drafts"
          class="p-0.5 rounded text-gray-400 hover:text-amber-600 transition-colors disabled:opacity-40">
          <svg :class="refreshingDrafts ? 'animate-spin' : ''" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
          </svg>
        </button>
        <button
          v-for="draft in visibleDrafts"
          :key="draft.id"
          @click="onDraftTabClick(draft)"
          class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold border transition-colors"
          :class="(isWalkIn ? activeDraftId === draft.id : form.table_number === String(draft.table_number))
            ? 'bg-amber-500 text-white border-amber-500'
            : 'bg-white text-amber-700 border-amber-300 hover:bg-amber-50'"
        >
          <span class="font-mono">{{ draft.table_number || draft.invoice_number }}</span>
        </button>
        <button
          v-if="activeDraftId && isWalkIn"
          @click="resetForm"
          class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500 hover:bg-gray-200 border border-gray-200"
        >
          <PlusIcon class="w-3 h-3" /> New
        </button>
      </div>
    </div>

    <!-- Main layout: product grid + category sidebar + bill -->
    <div class="flex flex-1 overflow-hidden">

      <!-- ── DINE-IN TABLE SELECTION (dine_in and no table selected) ── -->
      <DineInFloor v-if="showFloor" @select="tn => form.table_number = tn" />

      <!-- ── DINE-IN ORDER SCREEN (table selected) ── -->
      <DineInOrder
        v-if="showDineInOrder"
        :key="form.table_number"
        :table-number="form.table_number"
        :capacity="selectedTableCapacity"
        :products="products"
        :customers="customers"
        :taxes="taxes"
        :draft-bills="draftBills"
        :loading-products="loadingProducts"
        @back="onDineInBack"
        @saved="onDineInSaved"
        @printed="id => router.push(`/sales/${id}`)"
        @paid="onDineInPaid"
        @switch-table="tn => form.table_number = tn"
      />

      <!-- ── LEFT: Product browser (collapsible) ── -->
      <div v-show="showProductPanel && isWalkIn" class="flex flex-col flex-1 overflow-hidden bg-white dark:bg-slate-900 border-r border-gray-200 dark:border-slate-700">

        <!-- Search + barcode -->
        <div class="flex gap-2 px-3 py-2.5 shrink-0 bg-white dark:bg-slate-800 border-b border-gray-200 dark:border-slate-700">
          <div class="relative" style="flex: 0 1 55%;">
            <MagnifyingGlassIcon class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none" />
            <input
              ref="searchInputRef"
              v-model="productGridSearch"
              type="text"
              :placeholder="kbShortcutsEnabled ? 'Search… (F1)' : 'Search products…'"
              class="w-full pl-9 pr-3 py-2.5 rounded-xl text-sm bg-gray-50 dark:bg-slate-700 border border-gray-200 dark:border-slate-600 text-gray-800 dark:text-slate-100 placeholder-gray-400 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500"
              @input="onSearchInput"
            />
          </div>
          <div class="relative flex-1">
            <QrCodeIcon class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none" />
            <input
              ref="barcodeInputRef"
              v-model="barcodeInput"
              type="text"
              :placeholder="kbShortcutsEnabled ? 'Barcode (F2)' : 'Barcode'"
              class="w-full pl-8 pr-3 py-2.5 rounded-xl text-sm bg-gray-50 dark:bg-slate-700 border border-gray-200 dark:border-slate-600 text-gray-800 dark:text-slate-100 placeholder-gray-400 focus:outline-none focus:border-amber-500"
              @keyup.enter="scanBarcode"
            />
          </div>
          <button type="button" @click="openScanner" title="Camera scanner"
            class="w-11 rounded-xl bg-gray-50 border border-gray-200 text-gray-400 hover:border-amber-400 hover:text-amber-600 flex items-center justify-center shrink-0 transition-colors">
            <QrCodeIcon class="w-5 h-5" />
          </button>
          <button type="button" @click="toggleGridView" :title="gridView === 'grid' ? 'Switch to list view' : 'Switch to grid view'"
            class="w-11 rounded-xl border-2 flex items-center justify-center shrink-0 transition-colors"
            :class="gridView === 'list'
              ? 'bg-amber-50 border-amber-400 text-amber-600'
              : 'bg-gray-50 border-gray-200 text-gray-400 hover:border-amber-400 hover:text-amber-600'">
            <ListBulletIcon v-if="gridView === 'grid'" class="w-5 h-5" />
            <Squares2X2Icon v-else class="w-5 h-5" />
          </button>
        </div>

        <!-- Barcode error -->
        <p v-if="barcodeError" class="mx-3 mt-2 text-xs text-red-600 bg-red-50 border border-red-200 rounded-xl px-3 py-2 flex items-center gap-1.5 shrink-0">
          <ExclamationTriangleIcon class="w-3.5 h-3.5 shrink-0" /> {{ barcodeError }}
        </p>

        <!-- Product grid -->
        <div class="flex-1 overflow-y-auto p-3 bg-gray-50 dark:bg-slate-900">

          <!-- Skeleton loading -->
          <div v-if="loadingProducts" class="grid grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-2">
            <div v-for="n in 12" :key="n" class="rounded-xl border-2 border-gray-100 bg-white overflow-hidden animate-pulse">
              <div class="w-full aspect-[4/3] bg-gray-200"></div>
              <div class="p-1.5 space-y-1.5">
                <div class="h-3 bg-gray-200 rounded w-3/4"></div>
                <div class="h-4 bg-gray-200 rounded w-1/2"></div>
              </div>
            </div>
          </div>

          <div v-else-if="!gridProducts.length" class="flex flex-col items-center justify-center py-20 text-gray-400">
            <ShoppingBagIcon class="w-16 h-16 opacity-20 mb-3" />
            <p class="text-sm font-medium">No products found</p>
          </div>

          <!-- ── Big tile grid ── -->
          <div v-else-if="gridView === 'grid'" class="grid grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-2">
            <button
              v-for="(product, idx) in gridProducts"
              :key="product.id"
              :data-grid-idx="idx"
              @click="addProductFromGrid(product)"
              :disabled="isStockTracked(product) && product.stock_quantity < 1 && !(product.open_bottles_remaining_ml > 0)"
              type="button"
              class="relative flex flex-col rounded-xl border-2 text-left transition-all select-none overflow-hidden group bg-white dark:bg-slate-800"
              style="box-shadow:0 2px 8px rgba(0,0,0,0.10),0 1px 3px rgba(0,0,0,0.06)"
              :class="isStockTracked(product) && product.stock_quantity < 1 && !(product.open_bottles_remaining_ml > 0)
                ? 'border-gray-200 opacity-40 cursor-not-allowed'
                : gridFocusIndex === idx
                  ? 'border-amber-500 ring-2 ring-amber-400 shadow-xl shadow-amber-100'
                  : isInBill(product.id)
                    ? 'border-amber-400 shadow-lg shadow-amber-100'
                    : 'border-gray-300 hover:border-amber-400 hover:shadow-lg active:scale-95'"
            >
              <div
                v-if="isInBill(product.id)"
                class="absolute top-1.5 right-1.5 z-10 w-5 h-5 bg-amber-500 text-white rounded-full text-xs font-bold flex items-center justify-center shadow-lg"
              >{{ getBillQty(product.id) }}</div>
              <div class="w-full aspect-[4/3] overflow-hidden bg-gray-100 shrink-0 relative">
                <img v-if="product.image" :src="product.image" :alt="product.name" class="w-full h-full object-cover" />
                <div v-else class="w-full h-full flex flex-col items-center justify-center gap-1.5"
                     style="background:linear-gradient(135deg,#fff7ed 0%,#ffedd5 50%,#fed7aa 100%)">
                  <svg class="w-9 h-9 opacity-40" viewBox="0 0 24 24" fill="none" stroke="#f97316" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 002-2V2"/>
                    <path d="M7 2v20"/>
                    <path d="M21 15V2a5 5 0 00-5 5v6c0 1.1.9 2 2 2h3zm0 0v7"/>
                  </svg>
                  <span class="text-[9px] font-semibold text-orange-300 tracking-wide uppercase">No Image</span>
                </div>
                <div class="absolute inset-x-0 bottom-0 py-1 px-1 bg-gradient-to-t from-black/40 to-transparent opacity-0 group-hover:opacity-100 transition-opacity flex justify-end"
                     v-if="!(isStockTracked(product) && product.stock_quantity < 1 && !(product.open_bottles_remaining_ml > 0))">
                  <span class="w-6 h-6 bg-amber-500 rounded-full flex items-center justify-center text-white font-bold text-base shadow-lg">+</span>
                </div>
              </div>
              <div class="p-1.5 flex flex-col gap-0.5">
                <p class="text-xs font-semibold text-gray-800 leading-tight line-clamp-2">{{ product.name }}</p>
                <p class="text-sm font-bold text-amber-600">LKR {{ lkr(product.selling_price) }}</p>
                <div v-if="product.shot_variants?.length" class="flex flex-wrap gap-0.5 mt-0.5">
                  <span v-for="v in product.shot_variants" :key="v.name"
                    class="text-[10px] font-semibold text-purple-600 bg-purple-50 border border-purple-200 rounded-full px-1 py-0">
                    {{ v.name }} LKR {{ lkr(v.price) }}
                  </span>
                </div>
                <p v-if="isStockTracked(product)" class="text-[10px]"
                  :class="product.stock_quantity < 1 && product.open_bottles_remaining_ml > 0 ? 'text-blue-500' : product.stock_quantity <= product.min_stock_level ? 'text-red-500' : 'text-gray-400'">
                  <template v-if="product.stock_quantity < 1 && product.open_bottles_remaining_ml > 0">
                    ~{{ Math.round(product.open_bottles_remaining_ml) }}ml open
                  </template>
                  <template v-else>
                    {{ product.stock_quantity <= product.min_stock_level ? '⚠ ' : '' }}{{ product.stock_quantity }} in stock
                  </template>
                </p>
              </div>
            </button>
          </div>

          <!-- ── Compact list ── -->
          <div v-else class="flex flex-col gap-1">
            <button
              v-for="(product, idx) in gridProducts"
              :key="product.id"
              :data-grid-idx="idx"
              @click="addProductFromGrid(product)"
              :disabled="isStockTracked(product) && product.stock_quantity < 1 && !(product.open_bottles_remaining_ml > 0)"
              type="button"
              class="relative flex items-center gap-2.5 w-full rounded-xl border-2 text-left transition-all select-none px-2.5 py-2 bg-white dark:bg-slate-800 shadow-sm"
              :class="isStockTracked(product) && product.stock_quantity < 1 && !(product.open_bottles_remaining_ml > 0)
                ? 'border-gray-100 opacity-40 cursor-not-allowed'
                : gridFocusIndex === idx
                  ? 'border-amber-500 ring-2 ring-amber-400 shadow-md shadow-amber-100'
                  : isInBill(product.id)
                    ? 'border-amber-400 bg-amber-50/50'
                    : 'border-gray-200 hover:border-amber-300 hover:shadow-sm active:scale-[0.99]'"
            >
              <!-- Thumbnail -->
              <div class="w-10 h-10 rounded-lg overflow-hidden bg-gray-100 shrink-0 border border-gray-100">
                <img v-if="product.image" :src="product.image" :alt="product.name" class="w-full h-full object-cover" />
                <div v-else class="w-full h-full flex items-center justify-center">
                  <ShoppingBagIcon class="w-5 h-5 text-gray-300" />
                </div>
              </div>

              <!-- Name + price + stock -->
              <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-gray-800 leading-tight line-clamp-2">{{ product.name }}</p>
                <div class="flex items-center gap-2 flex-wrap">
                  <p class="text-xs font-bold text-amber-600">LKR {{ lkr(product.selling_price) }}</p>
                  <p v-if="isStockTracked(product)" class="text-xs"
                    :class="product.stock_quantity < 1 && product.open_bottles_remaining_ml > 0 ? 'text-blue-500' : product.stock_quantity <= product.min_stock_level ? 'text-red-500' : 'text-gray-400'">
                    <template v-if="product.stock_quantity < 1 && product.open_bottles_remaining_ml > 0">
                      ~{{ Math.round(product.open_bottles_remaining_ml) }}ml
                    </template>
                    <template v-else>
                      {{ product.stock_quantity <= product.min_stock_level ? '⚠ ' : '' }}{{ product.stock_quantity }}
                    </template>
                  </p>
                  <div v-if="product.shot_variants?.length" class="flex gap-1 flex-wrap">
                    <span v-for="v in product.shot_variants" :key="v.name"
                      class="text-[10px] font-semibold text-purple-600 bg-purple-50 border border-purple-200 rounded-full px-1.5 py-0.5">
                      {{ v.name }}
                    </span>
                  </div>
                </div>
              </div>

              <!-- In-bill qty badge -->
              <div v-if="isInBill(product.id)"
                class="w-7 h-7 bg-amber-500 text-white rounded-full text-sm font-bold flex items-center justify-center shadow shrink-0">
                {{ getBillQty(product.id) }}
              </div>
              <div v-else
                class="w-7 h-7 bg-amber-100 text-amber-600 rounded-full flex items-center justify-center shrink-0 font-bold text-lg leading-none">
                +
              </div>
            </button>
          </div>
        </div>
      </div>

      <!-- ── Category sidebar (between grid and cart) ── -->
      <div v-if="isWalkIn" class="flex flex-col w-[10rem] overflow-y-auto shrink-0 border-l border-r"
           :class="isDark ? 'bg-slate-900 border-slate-700' : 'bg-white border-gray-200'">
        <!-- Category buttons — 2 per row -->
        <div class="grid grid-cols-2">
          <button
            v-for="(cat, idx) in categoryTabs"
            :key="cat"
            @click="activeCategory = cat; showProductPanel = true"
            class="flex flex-col items-center justify-center gap-0 p-0 text-center transition-all relative overflow-hidden border-b border-r"
            :class="[
              isDark ? 'border-slate-700' : 'border-gray-200',
              activeCategory === cat
                ? 'text-white'
                : isDark ? 'text-slate-400 hover:text-amber-400' : 'text-slate-500 hover:text-amber-700'
            ]"
          >
            <!-- Icon fills the top portion -->
            <div
              class="w-full flex items-center justify-center pt-3 pb-2 transition-all"
              :style="activeCategory === cat
                ? 'background:linear-gradient(160deg,#fbbf24 0%,#f59e0b 60%,#d97706 100%)'
                : isDark
                  ? 'background:linear-gradient(160deg,#1e293b 0%,#0f172a 100%)'
                  : 'background:linear-gradient(160deg,#f8fafc 0%,#f1f5f9 100%)'">
              <div class="w-12 h-12 rounded-2xl flex items-center justify-center"
                   :style="activeCategory === cat
                     ? 'background:rgba(255,255,255,0.22);box-shadow:0 2px 8px rgba(0,0,0,0.18),inset 0 1px 0 rgba(255,255,255,0.5)'
                     : isDark
                       ? 'background:linear-gradient(145deg,#1e293b,#334155);box-shadow:3px 3px 8px rgba(0,0,0,0.4),-2px -2px 6px rgba(255,255,255,0.03)'
                       : 'background:linear-gradient(145deg,#ffffff,#e2e8f0);box-shadow:3px 3px 8px rgba(0,0,0,0.13),-2px -2px 6px rgba(255,255,255,1)'">
                <svg class="w-6 h-6 shrink-0" viewBox="0 0 24 24" fill="none"
                     :stroke="activeCategory === cat ? '#7c2d12' : isDark ? '#94a3b8' : '#475569'"
                     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
                     v-html="getCategoryIcon(cat)"></svg>
              </div>
            </div>
            <!-- Label strip -->
            <div class="w-full py-1.5 px-0.5"
                 :style="activeCategory === cat
                   ? 'background:#f59e0b'
                   : isDark
                     ? 'background:#1e293b;border-top:1px solid #334155'
                     : 'background:#f8fafc;border-top:1px solid #e2e8f0'">
              <span class="text-[10px] font-bold leading-tight w-full text-center line-clamp-1 tracking-wide uppercase block"
                    :style="activeCategory === cat ? 'color:#7c2d12' : isDark ? 'color:#94a3b8' : 'color:#475569'">{{ cat }}</span>
            </div>
          </button>
        </div>
      </div>

      <!-- ── RIGHT: Order panel ── -->
      <div v-if="isWalkIn" class="flex flex-col w-[42%] shrink-0 overflow-hidden" :style="isDark ? 'background:#0f172a' : 'background:#f8fafc'">

        <!-- Cart header strip -->
        <div class="px-3 py-2 shrink-0 flex items-center justify-between bg-white dark:bg-slate-800 border-b border-gray-200 dark:border-slate-700">
          <div class="flex items-center gap-2">
            <ShoppingCartIcon class="w-4 h-4 text-amber-500" />
            <span class="text-sm font-bold text-gray-800 dark:text-slate-100">Order</span>
          </div>
          <span class="text-xs text-gray-400 dark:text-slate-500">{{ form.items.filter(i=>i.product_id).length }} items</span>
        </div>

        <!-- Table + Customer -->
        <div class="px-3 pt-3 pb-2 bg-white dark:bg-slate-800 border-b border-gray-200 dark:border-slate-700 shrink-0 space-y-2">
          <!-- Table picker button -->
          <div class="flex gap-2">
            <button
              @click="showTablePicker = true"
              type="button"
              class="flex-1 flex items-center justify-between px-3 py-2.5 rounded-xl border-2 transition-all font-semibold text-sm"
              :class="form.table_number
                ? 'border-amber-500 bg-amber-50 text-amber-700'
                : 'border-gray-200 bg-gray-50 text-gray-500 hover:border-amber-300'"
            >
              <div class="flex items-center gap-2">
                <TableCellsIcon class="w-4 h-4" />
                <span>{{ form.table_number ? 'Table ' + form.table_number : 'Select Table' }}</span>
              </div>
              <span v-if="form.table_number" @click.stop="form.table_number = ''" class="text-gray-400 hover:text-red-500 text-lg leading-none">×</span>
              <ChevronDownIcon v-else class="w-4 h-4 text-gray-400" />
            </button>

            <div class="flex gap-1 flex-1">
              <select v-model="form.customer_id" class="flex-1 min-w-0 px-2 py-2.5 rounded-xl border-2 border-gray-200 bg-gray-50 text-sm text-gray-700 focus:outline-none focus:border-amber-500 font-medium">
                <option value="">👤 Walk-in</option>
                <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }}</option>
              </select>
              <button
                @click="showNewCustomer = !showNewCustomer"
                type="button"
                class="w-10 shrink-0 rounded-xl border-2 border-gray-200 flex items-center justify-center text-gray-500 hover:border-amber-400 hover:text-amber-600 bg-gray-50"
                title="Add new customer"
              >
                <PlusIcon class="w-4 h-4" />
              </button>
            </div>
          </div>

          <!-- Quick new customer -->
          <div v-if="showNewCustomer" class="bg-blue-50 border border-blue-200 rounded-xl p-2.5 space-y-1.5">
            <div class="grid grid-cols-2 gap-1.5">
              <input v-model="newCustomer.name" type="text" placeholder="Name *" class="px-3 py-2 rounded-lg border border-blue-200 text-sm focus:outline-none focus:border-blue-400" @keyup.enter="saveNewCustomer" />
              <input v-model="newCustomer.phone" type="tel" placeholder="Phone" class="px-3 py-2 rounded-lg border border-blue-200 text-sm focus:outline-none focus:border-blue-400" @keyup.enter="saveNewCustomer" />
            </div>
            <p v-if="newCustomerError" class="text-xs text-red-600">{{ newCustomerError }}</p>
            <button @click="saveNewCustomer" :disabled="savingCustomer || !newCustomer.name.trim()" class="w-full py-2 bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white rounded-lg text-sm font-semibold">
              {{ savingCustomer ? 'Saving…' : 'Save & Select' }}
            </button>
          </div>

        </div>

        <!-- Bill items (scrollable) -->
        <div class="flex-1 overflow-y-auto" :style="isDark ? 'background:#0f172a' : 'background:#fafbfc'">
          <div v-if="!form.items.length" class="flex flex-col items-center justify-center py-16 text-gray-400">
            <ShoppingCartIcon class="w-14 h-14 opacity-15 mb-3" />
            <p class="text-base font-medium text-gray-400">Tap products to add</p>
            <p class="text-sm text-gray-300 mt-1">Items will appear here</p>
          </div>

          <div v-else>
            <!-- Order summary header -->
            <div class="flex items-center justify-between px-3 py-2 border-b"
                 :class="isDark ? 'bg-slate-800 border-slate-700' : 'bg-gray-50 border-gray-100'">
              <span class="text-xs font-bold uppercase tracking-wider"
                    :class="isDark ? 'text-slate-400' : 'text-gray-500'">Order · {{ form.items.filter(i => i.product_id).length }} items</span>
              <span class="text-xs" :class="isDark ? 'text-slate-500' : 'text-gray-400'">{{ form.items.filter(i => i.product_id).reduce((s, i) => s + i.quantity, 0) }} qty</span>
            </div>

            <div class="divide-y" :class="isDark ? 'divide-slate-700' : 'divide-gray-100'">
              <div
                v-for="(item, i) in form.items"
                :key="i"
                class="px-3 py-1.5 transition-colors"
                :class="isDark ? 'hover:bg-slate-800' : 'hover:bg-gray-50'"
              >
                <!-- If no product selected yet (manual line) -->
                <div v-if="!item.product_id" class="space-y-1.5">
                  <select v-model="item.product_id" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm focus:outline-none focus:border-amber-500" @change="fillProduct(item)">
                    <option value="">— Select product —</option>
                    <option v-for="p in products" :key="p.id" :value="p.id" :disabled="isStockTracked(p) && p.stock_quantity < 1 && !(p.open_bottles_remaining_ml > 0)">
                      {{ p.name }} {{ isStockTracked(p) ? '(' + p.stock_quantity + ')' : '' }}
                    </option>
                  </select>
                  <button @click="removeItem(i)" class="text-xs text-red-400 hover:text-red-600">Remove</button>
                </div>

                <!-- Product line -->
                <template v-else>
                  <div class="flex items-center gap-2.5">
                    <!-- Thumbnail -->
                    <div class="w-12 h-12 rounded-xl overflow-hidden shrink-0 border"
                         :class="isDark ? 'bg-slate-700 border-slate-600' : 'bg-gray-100 border-gray-200'">
                      <img v-if="item.product_ref?.image" :src="item.product_ref.image" :alt="item.product_ref?.name" class="w-full h-full object-cover" />
                      <div v-else class="w-full h-full flex items-center justify-center">
                        <ShoppingBagIcon class="w-6 h-6 text-gray-300" />
                      </div>
                    </div>

                    <div class="flex-1 min-w-0">
                      <p class="text-sm font-bold text-gray-800 leading-tight truncate">
                        {{ item.product_ref?.name || 'Product' }}
                      </p>
                      <div class="flex items-center gap-2 mt-0.5 flex-wrap">
                        <p class="text-xs text-amber-600 font-semibold">
                          LKR {{ lkr(getEffectiveUnitPrice(item)) }}
                          <span v-if="item.selected_shot_variant" class="text-purple-500 font-normal"> · {{ item.selected_shot_variant.name }}</span>
                          <span v-else-if="item.serving_ml > 0 && !item.open_bottle_id" class="text-gray-400 font-normal"> · {{ item.serving_ml }}ml</span>
                        </p>
                        <div class="flex items-center gap-1">
                          <span class="text-xs text-gray-400">Disc:</span>
                          <input v-model.number="item.discount" type="number" min="0" class="w-14 px-1.5 py-0.5 rounded border text-xs text-center focus:outline-none focus:border-amber-400"
                                 :class="isDark ? 'bg-slate-700 border-slate-600 text-slate-100' : 'border-gray-200'"
                                 @input="recalcItem(item)" @wheel.prevent placeholder="0" />
                        </div>
                        <label v-if="item.product_ref?.bottle_deposit_required" class="flex items-center gap-1 text-xs text-gray-500 cursor-pointer whitespace-nowrap">
                          <input type="checkbox" v-model="item.empty_bottle_returned" @change="recalcItem(item)" class="rounded text-amber-600" />
                          Bottle returned
                        </label>
                      </div>
                    </div>

                    <!-- Qty control - larger touch targets -->
                    <div class="flex items-center gap-1.5 shrink-0">
                      <button
                        @click="decrementItem(item, i)"
                        :disabled="!!item.open_bottle_id"
                        class="w-9 h-9 rounded-xl bg-red-50 hover:bg-red-100 text-red-600 flex items-center justify-center font-bold text-xl leading-none transition-colors disabled:opacity-30 disabled:cursor-not-allowed border border-red-100"
                      >−</button>
                      <input
                        v-model="item.quantity"
                        type="number"
                        min="0.001"
                        step="0.001"
                        :disabled="!!item.open_bottle_id"
                        class="w-20 h-10 rounded-lg border text-center text-base font-bold focus:outline-none focus:border-amber-400"
                        :class="isDark ? 'bg-slate-700 border-slate-600 text-slate-100 disabled:bg-slate-800 disabled:text-slate-500' : 'border-gray-200 text-gray-900 disabled:bg-gray-50 disabled:text-gray-400'"
                        @input="recalcItem(item)"
                        @blur="updateItemQuantity(item)"
                        @click="$event.target.select()"
                        @keydown.enter.prevent="focusProductSearch"
                        @wheel.prevent
                      />
                      <button
                        @click="incrementItem(item)"
                        :disabled="!!item.open_bottle_id || maxShotsFromOpenBottle(item) !== null && item.quantity >= maxShotsFromOpenBottle(item)"
                        class="w-9 h-9 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-700 flex items-center justify-center font-bold text-xl leading-none transition-colors disabled:opacity-30 disabled:cursor-not-allowed border border-amber-200"
                      >+</button>
                    </div>

                    <!-- Line total -->
                    <div class="shrink-0 w-20 text-right">
                      <p class="text-sm font-bold text-gray-900">{{ lkr(item._lineTotal) }}</p>
                    </div>

                    <button @click="removeItem(i)" class="shrink-0 w-7 h-7 flex items-center justify-center text-red-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors">
                      <TrashIcon class="w-4 h-4" />
                    </button>
                  </div>

                  <!-- Extras row -->
                  <div class="mt-2 space-y-1.5">
                    <div class="flex flex-wrap gap-x-4 gap-y-1.5 items-center">

                      <!-- Opened bottle badge -->
                      <span v-if="item.open_bottle_id" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-blue-100 text-blue-700 text-xs font-semibold">
                        🍾 Opened · {{ item.open_bottle_ref?.remaining_volume_ml?.toFixed(0) }}ml
                      </span>

                      <!-- Shot variants -->
                      <template v-if="item.product_ref?.shot_variants?.length > 0">
                        <template v-if="item.open_bottle_id">
                          <div class="flex items-center gap-1">
                            <span class="text-xs text-gray-400">Price:</span>
                            <input v-model.number="item.unit_price" type="number" min="0" class="w-20 px-2 py-1 rounded-lg border border-gray-200 text-xs text-center focus:outline-none focus:border-amber-400" @input="recalcItem(item)" @wheel.prevent />
                          </div>
                          <button @click="clearOpenBottle(item)" type="button" class="text-xs text-red-400 hover:text-red-600">✕ Clear</button>
                        </template>
                        <template v-else>
                          <button v-for="v in item.product_ref.shot_variants" :key="v.name"
                            @click="selectShotVariant(item, v)"
                            type="button"
                            class="px-2 py-1 rounded-full text-xs font-semibold border transition-colors"
                            :class="item.selected_shot_variant?.name === v.name
                              ? 'bg-purple-600 text-white border-purple-600'
                              : 'bg-purple-50 text-purple-600 border-purple-200 hover:bg-purple-100'"
                          >{{ v.name }} · LKR {{ lkr(v.price) }}</button>
                          <span v-if="maxShotsFromOpenBottle(item) !== null"
                            class="px-1.5 py-0.5 rounded-full text-xs font-semibold bg-blue-50 text-blue-600 border border-blue-200">
                            {{ maxShotsFromOpenBottle(item) }} shots left
                          </span>
                          <button v-if="item.selected_shot_variant"
                            @click="item.selected_shot_variant = null; recalcItem(item)"
                            type="button"
                            class="text-xs text-gray-400 hover:text-gray-600">✕ Bottle</button>
                        </template>
                      </template>

                      <!-- Open bottle (liquor types only) -->
                      <template v-if="(['Liquor','Whisky','Vodka'].includes(item.product_ref?.product_type) || ['Hard Liquor','Foreign Liquor'].includes(item.product_ref?.category?.name)) && !item.open_bottle_id">
                        <button @click="showOpenBottlePicker(item)" type="button"
                          class="px-2 py-1 rounded-full text-xs font-semibold bg-blue-50 text-blue-600 border border-blue-200 hover:bg-blue-100 transition-colors"
                        >Sell opened bottle</button>
                      </template>

                    </div>

                    <!-- Kitchen notes toggle -->
                    <div v-if="item.product_id" class="mt-1.5">
                      <button
                        type="button"
                        @click="item.showKitchenNote = !item.showKitchenNote"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-semibold border transition-colors"
                        :class="item.showKitchenNote || item.item_notes || item.item_notes_custom
                          ? 'bg-orange-500 text-white border-orange-500'
                          : isDark ? 'border-amber-500 text-amber-400 hover:bg-amber-500/10' : 'border-amber-500 text-amber-600 hover:bg-amber-50'"
                      >🍳 Extra Kitchen Note</button>

                      <div v-if="item.showKitchenNote" class="mt-1.5 flex flex-wrap gap-1">
                        <button
                          v-for="note in kitchenNotes" :key="note"
                          type="button"
                          @click="toggleKitchenNote(item, note)"
                          class="px-2 py-0.5 rounded-full text-[11px] font-semibold border transition-colors"
                          :class="item.item_notes?.includes(note)
                            ? 'bg-orange-500 text-white border-orange-500'
                            : isDark ? 'bg-slate-700 text-slate-400 border-slate-600 hover:border-orange-400 hover:text-orange-300' : 'bg-gray-50 text-gray-500 border-gray-200 hover:border-orange-300 hover:text-orange-500'"
                        >{{ note }}</button>
                        <input
                          v-model="item.item_notes_custom"
                          type="text"
                          placeholder="+ custom…"
                          class="px-2 py-0.5 rounded-full text-[11px] border focus:outline-none focus:border-orange-400 w-24"
                          :class="isDark ? 'bg-slate-700 border-slate-600 text-slate-200 placeholder-slate-500' : 'bg-white border-gray-200 text-gray-700 placeholder-gray-400'"
                        />
                      </div>
                    </div>

                  </div>
                </template>
              </div>
            </div>
          </div>

        </div>

        <!-- ── Totals + Payment (pinned) ── -->
        <div class="shrink-0 bg-white dark:bg-slate-800 border-t-2 border-amber-400">

            <!-- Order summary / Total -->
            <div class="px-4 py-3 border-t border-gray-800" style="background:#111827">
              <button
                @click="showPricingDetails = !showPricingDetails"
                class="w-full flex items-center justify-between"
              >
                <div class="flex flex-col items-start">
                  <span class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Total Amount</span>
                  <div class="flex items-center gap-2 mt-0.5">
                    <span v-if="form.discount > 0" class="text-xs text-red-600 bg-red-100 px-2 py-0.5 rounded-full">−{{ lkr(form.discount) }} off</span>
                    <span v-if="form.tax > 0" class="text-xs text-blue-600 bg-blue-100 px-2 py-0.5 rounded-full">+{{ form.tax_rate }}% tax</span>
                  </div>
                </div>
                <div class="flex items-center gap-2">
                  <span class="text-3xl font-black" style="color:#16a34a">LKR {{ lkr(total) }}</span>
                  <span class="text-gray-400 text-sm">{{ showPricingDetails ? '▲' : '▼' }}</span>
                </div>
              </button>

              <!-- Collapsible: subtotal / discount / tax -->
              <div v-if="showPricingDetails" class="mt-3 pt-3 border-t border-amber-200 space-y-2">
                <div class="flex justify-between text-sm text-white">
                  <span>Subtotal</span><span class="text-white font-semibold">LKR {{ lkr(subtotal) }}</span>
                </div>
                <div class="flex items-center justify-between gap-2">
                  <div class="flex items-center gap-2">
                    <span class="text-sm text-white">Discount</span>
                    <button
                      type="button" @click="toggleDiscountType"
                      class="px-2 py-1 text-xs font-bold rounded-lg border transition-colors shrink-0"
                      :class="discountType === 'percent'
                        ? 'bg-red-500 text-white border-red-500'
                        : 'bg-gray-100 text-gray-600 border-gray-200 hover:bg-gray-200'"
                    >{{ discountType === 'percent' ? '%' : 'LKR' }}</button>
                    <input
                      v-model.number="discountInput"
                      type="number" min="0" :max="discountType === 'percent' ? 100 : undefined"
                      class="w-24 px-2 py-1 rounded-lg bg-white border border-gray-200 text-gray-800 text-sm text-center focus:outline-none focus:border-amber-500"
                      @input="applyDiscount" @wheel.prevent placeholder="0"
                    />
                  </div>
                  <span v-if="form.discount > 0" class="text-sm text-red-500 font-semibold">
                    −LKR {{ lkr(form.discount) }}
                    <span v-if="discountType === 'percent'" class="text-gray-400 text-xs font-normal">({{ discountInput }}%)</span>
                  </span>
                </div>
                <div class="flex items-center justify-between gap-2">
                  <div class="flex items-center gap-2">
                    <span class="text-sm text-white">Tax</span>
                    <select v-model="selectedTaxId" class="px-2 py-1 rounded-lg bg-white border border-gray-200 text-gray-700 text-sm focus:outline-none focus:border-amber-500 w-36" @change="applyTax">
                      <option value="">None</option>
                      <option v-for="t in taxes" :key="t.id" :value="t.id">{{ t.name }} ({{ t.rate }}%)</option>
                    </select>
                  </div>
                  <span v-if="form.tax > 0" class="text-sm text-blue-500 font-semibold">+LKR {{ lkr(form.tax) }}</span>
                </div>
              </div>
            </div>

            <!-- Payment method buttons (compact) -->
            <div class="px-3 pt-2 pb-1.5">
              <div class="flex gap-1.5">
                <template v-if="!splitPayment">
                  <!-- Cash / Card / other payment options -->
                  <button
                    v-for="opt in paymentOptions"
                    :key="opt.value"
                    @click="selectPaymentMethod(opt.value)"
                    class="relative flex-1 flex flex-col items-center justify-center gap-1 py-5 rounded-lg font-bold text-sm transition-all border-2 text-white shadow-md"
                    :style="opt.value === 'cash'
                      ? form.payment_method === 'cash'
                        ? 'background:#15803d; border-color:#14532d; box-shadow:0 0 0 3px rgba(21,128,61,0.3)'
                        : 'background:#22c55e; border-color:#22c55e'
                      : opt.value === 'card'
                        ? form.payment_method === 'card'
                          ? 'background:#1d4ed8; border-color:#1e3a8a; box-shadow:0 0 0 3px rgba(29,78,216,0.3)'
                          : 'background:#3b82f6; border-color:#3b82f6'
                        : form.payment_method === opt.value
                          ? 'background:#1f2937; border-color:#111827'
                          : 'background:#6b7280; border-color:#6b7280'"
                  >
                    <!-- Selected badge -->
                    <span v-if="form.payment_method === opt.value"
                      class="absolute top-1.5 right-1.5 w-5 h-5 bg-white rounded-full flex items-center justify-center shadow"
                      :style="opt.value === 'cash' ? 'color:#15803d' : opt.value === 'card' ? 'color:#1d4ed8' : 'color:#1f2937'"
                    >
                      <svg class="w-3 h-3" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                    </span>
                    <!-- Cash icon: banknote -->
                    <svg v-if="opt.value === 'cash'" class="w-8 h-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                      <rect x="2" y="7" width="20" height="10" rx="2"/>
                      <circle cx="12" cy="12" r="2.5"/>
                      <path d="M6 10v4M18 10v4"/>
                    </svg>
                    <!-- Card icon: credit card -->
                    <svg v-else-if="opt.value === 'card'" class="w-8 h-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                      <rect x="2" y="5" width="20" height="14" rx="2"/>
                      <path d="M2 10h20"/>
                      <path d="M6 15h3M14 15h4"/>
                    </svg>
                    <span class="text-xs">{{ opt.label }}</span>
                  </button>
                </template>
                <!-- Split -->
                <button
                  @click="toggleSplit"
                  class="relative flex-1 flex flex-col items-center justify-center gap-1 py-5 rounded-lg font-bold text-sm transition-all border-2 shadow-md"
                  :style="splitPayment
                    ? 'background:#b45309; border-color:#92400e; color:#fff; box-shadow:0 0 0 3px rgba(180,83,9,0.3)'
                    : 'background:#f59e0b; border-color:#f59e0b; color:#fff'"
                >
                  <span v-if="splitPayment"
                    class="absolute top-1.5 right-1.5 w-5 h-5 bg-white rounded-full flex items-center justify-center shadow"
                    style="color:#b45309"
                  >
                    <svg class="w-3 h-3" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                  </span>
                  <!-- Split icon: two arrows diverging -->
                  <svg class="w-8 h-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M16 3h5v5"/>
                    <path d="M8 3H3v5"/>
                    <path d="M21 3l-7 7"/>
                    <path d="M3 3l7 7"/>
                    <path d="M10 14l-7 7"/>
                    <path d="M14 14l7 7"/>
                  </svg>
                  <span class="text-xs">Split</span>
                </button>
                <!-- Status -->
                <button
                  @click="form.payment_status = form.payment_status === 'pending' ? 'paid' : form.payment_status === 'paid' ? 'partial' : 'pending'"
                  class="flex-1 flex flex-col items-center justify-center gap-1 py-5 rounded-lg font-bold text-sm transition-all border-2 text-white shadow-md"
                  :style="form.payment_status === 'pending'
                    ? 'background:#eab308; border-color:#eab308'
                    : form.payment_status === 'partial'
                      ? 'background:#f97316; border-color:#f97316'
                      : 'background:#22c55e; border-color:#22c55e'"
                >
                  <!-- Pending: clock; Partial: half-circle; Paid: check circle -->
                  <svg v-if="form.payment_status === 'pending'" class="w-8 h-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="9"/>
                    <path d="M12 7v5l3 3"/>
                  </svg>
                  <svg v-else-if="form.payment_status === 'partial'" class="w-8 h-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 3a9 9 0 100 18"/>
                    <path d="M12 3v18"/>
                    <path d="M12 8v8"/>
                  </svg>
                  <svg v-else class="w-8 h-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="9"/>
                    <path d="M8 12l3 3 5-5"/>
                  </svg>
                  <span class="text-xs">{{ form.payment_status === 'pending' ? 'Pending' : form.payment_status === 'partial' ? 'Partial' : 'Paid' }}</span>
                </button>
              </div>
            </div>

            <!-- Card reference -->
            <div v-if="!splitPayment && form.payment_method === 'card'" class="px-3 pb-2">
              <input ref="cardRefInputRef" v-model="form.card_reference" type="text" placeholder="Card receipt reference… (Enter to complete)"
                class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm focus:outline-none focus:border-amber-500 text-gray-700"
                @keydown.enter.prevent="submit('completed')" />
            </div>

            <!-- Split payment inputs -->
            <div v-if="splitPayment" class="px-3 pb-2 space-y-2">
              <div class="grid grid-cols-2 gap-2">
                <div>
                  <label class="text-xs font-bold text-gray-500 mb-1 block">Cash</label>
                  <input v-model.number="splitCash" type="number" min="0" step="1"
                    class="w-full px-3 py-2.5 rounded-xl border-2 border-gray-200 text-lg font-bold text-center text-gray-900 focus:outline-none focus:border-amber-500"
                    @input="onSplitCashInput" @wheel.prevent />
                </div>
                <div>
                  <label class="text-xs font-bold text-gray-500 mb-1 block">Card</label>
                  <input v-model.number="splitCard" type="number" min="0" step="1"
                    class="w-full px-3 py-2.5 rounded-xl border-2 border-gray-200 text-lg font-bold text-center text-gray-900 focus:outline-none focus:border-amber-500"
                    @input="onSplitCardInput" @wheel.prevent />
                </div>
              </div>
              <div class="flex gap-1.5">
                <button @click="splitCash = total; splitCard = 0"
                  class="flex-1 py-2 rounded-xl text-xs font-bold bg-gray-100 text-gray-600 hover:bg-amber-100 hover:text-amber-700 border border-gray-200 transition-colors">All Cash</button>
                <button @click="splitCard = total; splitCash = 0"
                  class="flex-1 py-2 rounded-xl text-xs font-bold bg-gray-100 text-gray-600 hover:bg-amber-100 hover:text-amber-700 border border-gray-200 transition-colors">All Card</button>
                <button @click="splitCash = Math.ceil(total / 2); splitCard = Math.floor(total / 2)"
                  class="flex-1 py-2 rounded-xl text-xs font-bold bg-gray-100 text-gray-600 hover:bg-amber-100 hover:text-amber-700 border border-gray-200 transition-colors">50/50</button>
              </div>
              <!-- Card reference when card portion > 0 -->
              <div v-if="splitCard > 0">
                <input v-model="splitCardReference" type="text" placeholder="Card receipt / last 4 digits…"
                  class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-sm text-gray-700 focus:outline-none focus:border-amber-500 bg-white" />
              </div>
              <div v-if="totalPaid > 0" class="text-xs text-gray-500 text-center">
                Received: <strong class="text-gray-800">LKR {{ lkr(totalPaid) }}</strong>
              </div>
            </div>

            <!-- Amount + Exact + Change on one line (single payment, cash only) -->
            <div v-if="!splitPayment && form.payment_method !== 'card'" class="px-3 pb-2">
              <div class="flex items-center gap-2">
                <input
                  ref="amountInputRef"
                  v-model.number="form.amount_paid"
                  type="number"
                  min="0"
                  class="flex-1 min-w-0 px-3 py-2.5 rounded-xl border-2 text-lg font-bold text-center text-gray-900 focus:outline-none focus:border-amber-500 transition-colors"
                  :class="amountShake ? 'border-red-500 shake' : 'border-gray-200'"
                  placeholder="0"
                  @input="amountManuallySet = true; recalc()"
                  @keydown.enter.prevent="submit('completed')"
                  @wheel.prevent
                />
                <button
                  @click="amountManuallySet = false; form.amount_paid = total"
                  class="px-3 py-2.5 rounded-xl text-sm font-bold bg-amber-50 text-amber-700 hover:bg-amber-100 border-2 border-amber-300 transition-colors shrink-0"
                >Exact</button>
                <div v-if="changeDue > 0" class="shrink-0 flex flex-col items-center bg-green-50 border-2 border-green-200 rounded-xl px-3 py-1">
                  <span class="text-[10px] font-semibold text-green-600 uppercase tracking-wide leading-none">Change</span>
                  <span class="text-base font-black text-green-600 leading-tight">{{ lkr(changeDue) }}</span>
                </div>
                <div v-else-if="balanceDue > 0.009" class="shrink-0 flex flex-col items-center bg-yellow-50 border-2 border-yellow-200 rounded-xl px-3 py-1">
                  <span class="text-[10px] font-semibold text-yellow-600 uppercase tracking-wide leading-none">Due</span>
                  <span class="text-base font-black text-yellow-600 leading-tight">{{ lkr(balanceDue) }}</span>
                </div>
              </div>
            </div>

            <!-- Error -->
            <p v-if="error" class="mx-3 mb-2 text-sm text-red-700 bg-red-50 border border-red-200 px-3 py-2 rounded-xl flex items-center gap-2">
              <ExclamationTriangleIcon class="w-4 h-4 shrink-0" /> {{ error }}
            </p>

        </div>

        <!-- Draft saved feedback -->
        <Transition name="fade">
          <div v-if="draftSaved" class="shrink-0 mx-3 mb-1 px-3 py-2 bg-green-50 border border-green-200 rounded-xl text-green-700 text-xs font-semibold text-center">
            ✓ Draft saved
          </div>
        </Transition>

        <!-- ── Action buttons (always pinned at bottom) ── -->
        <div class="shrink-0 flex gap-2 px-3 pb-3 pt-2 bg-white border-t border-gray-100">
          <button
            @click="submit('draft')"
            :disabled="saving || !form.items.filter(i => i.product_id).length"
            class="w-[30%] flex flex-col items-center justify-center gap-0.5 py-3 bg-slate-600 hover:bg-slate-700 disabled:cursor-not-allowed text-white rounded-xl font-bold transition-colors"
          >
            <ArrowPathIcon v-if="saving" class="w-4 h-4 animate-spin" />
            <span v-else class="text-lg leading-none">📋</span>
            <span class="text-xs">Draft <span v-if="kbShortcutsEnabled" class="opacity-50 font-normal">F9</span></span>
          </button>
          <button
            @click="submit('completed')"
            :disabled="saving || !form.items.filter(i => i.product_id).length"
            class="w-[70%] flex items-center justify-center gap-2 py-3 disabled:cursor-not-allowed text-white rounded-xl font-black text-base shadow-lg transition-all active:scale-95"
            style="background:linear-gradient(135deg,#f59e0b 0%,#f97316 50%,#c2410c 100%); box-shadow:0 4px 15px rgba(249,115,22,0.4)"
          >
            <ArrowPathIcon v-if="saving" class="w-5 h-5 animate-spin" />
            <span v-else class="text-xl">✓</span>
            {{ saving ? 'Processing…' : 'Complete Sale' }}
            <span v-if="kbShortcutsEnabled" class="opacity-50 text-xs font-normal">F10</span>
          </button>
        </div>
      </div>
    </div>

    <!-- ── Table picker modal ── -->
    <div v-if="showTablePicker" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4" @click.self="showTablePicker = false">
      <div class="w-full max-w-lg bg-white rounded-2xl shadow-2xl overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
          <div>
            <h3 class="text-lg font-bold text-gray-900">Select Table</h3>
            <p class="text-xs text-gray-400 mt-0.5">Tap a table to assign this order</p>
          </div>
          <button @click="showTablePicker = false" class="w-8 h-8 flex items-center justify-center text-gray-400 hover:text-gray-700 hover:bg-gray-100 rounded-lg text-xl leading-none">✕</button>
        </div>
        <div class="p-5">
          <!-- Walk-in option -->
          <button
            @click="form.table_number = ''; showTablePicker = false"
            class="w-full flex items-center gap-3 px-4 py-3 rounded-xl border-2 mb-4 transition-all font-semibold text-sm"
            :class="!form.table_number ? 'border-amber-500 bg-amber-50 text-amber-700' : 'border-gray-200 hover:border-gray-400 text-gray-600'"
          >
            <span class="text-2xl">🚶</span>
            <span>Walk-in / No Table</span>
            <span v-if="!form.table_number" class="ml-auto text-amber-500">✓</span>
          </button>

          <!-- Table grid -->
          <div class="grid grid-cols-4 gap-3 max-h-72 overflow-y-auto">
            <button
              v-for="t in availableTables"
              :key="t.id"
              @click="!occupiedTables.has(String(t.table_number)) && (form.table_number = t.table_number, showTablePicker = false)"
              type="button"
              :disabled="occupiedTables.has(String(t.table_number))"
              class="flex flex-col items-center justify-center gap-1 aspect-square rounded-2xl border-2 font-bold transition-all"
              :class="form.table_number == t.table_number
                ? 'border-amber-500 bg-amber-500 text-white shadow-lg shadow-amber-200'
                : occupiedTables.has(String(t.table_number))
                  ? 'border-red-200 bg-red-50 text-red-400 cursor-not-allowed opacity-70'
                  : 'border-gray-200 bg-gray-50 text-gray-700 hover:border-amber-400 hover:bg-amber-50'"
            >
              <span class="text-2xl leading-none">🪑</span>
              <span class="text-sm">{{ t.table_number }}</span>
              <span v-if="occupiedTables.has(String(t.table_number))" class="text-[10px] font-semibold text-red-400 leading-none">Busy</span>
            </button>
          </div>

          <div v-if="!availableTables.length" class="text-center text-sm text-gray-400 py-6">
            No tables configured. Add tables in Settings.
          </div>
        </div>
      </div>
    </div>

    <!-- Open bottle picker modal -->
    <div v-if="openBottlePicker.show" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4" @click.self="openBottlePicker.show = false">
      <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
          <div>
            <h3 class="text-base font-bold text-gray-900">Select Opened Bottle</h3>
            <p class="text-xs text-gray-400 mt-0.5">{{ openBottlePicker.item?.product_ref?.name }}</p>
          </div>
          <button @click="openBottlePicker.show = false" class="text-gray-400 hover:text-gray-700 text-xl leading-none">✕</button>
        </div>
        <div class="p-4">
          <div v-if="openBottlePicker.loading" class="flex items-center justify-center py-10 text-gray-400">
            <ArrowPathIcon class="w-5 h-5 animate-spin mr-2" /> Loading…
          </div>
          <div v-else-if="!openBottlePicker.bottles.length" class="text-center py-10 text-gray-400 text-sm">
            No open bottles available for this product.
          </div>
          <div v-else class="space-y-2 max-h-72 overflow-y-auto">
            <button
              v-for="bottle in openBottlePicker.bottles"
              :key="bottle.id"
              @click="selectOpenBottle(bottle)"
              type="button"
              class="w-full flex items-center justify-between px-4 py-3 rounded-xl border-2 border-gray-200 hover:border-blue-400 hover:bg-blue-50 transition-colors text-left"
            >
              <div>
                <p class="text-sm font-semibold text-gray-800">Bottle #{{ bottle.id }}</p>
                <p class="text-xs text-gray-400">Opened {{ new Date(bottle.opened_at).toLocaleDateString() }}</p>
              </div>
              <div class="text-right">
                <p class="text-sm font-bold text-blue-600">{{ bottle.remaining_volume_ml?.toFixed(0) }} ml</p>
                <p class="text-xs text-gray-400">remaining</p>
              </div>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Keyboard shortcuts help modal -->
    <div v-if="kbShortcutsEnabled && showKbHelp" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/50 p-4" @click.self="showKbHelp = false">
      <div class="w-full max-w-lg bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
          <div class="flex items-center gap-2">
            <QuestionMarkCircleIcon class="w-5 h-5 text-amber-500" />
            <h3 class="text-base font-bold text-gray-900">Keyboard Shortcuts</h3>
          </div>
          <button @click="showKbHelp = false" class="text-gray-400 hover:text-gray-700 text-xl leading-none">✕</button>
        </div>
        <div class="p-5 grid grid-cols-2 gap-x-6 gap-y-1 text-sm">
          <div class="col-span-2 text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Navigation</div>
          <div class="flex items-center justify-between py-1 border-b border-gray-50">
            <span class="text-gray-700">Focus product search</span>
            <kbd class="px-2 py-0.5 rounded bg-gray-100 border border-gray-300 text-xs font-mono font-bold">F1</kbd>
          </div>
          <div class="flex items-center justify-between py-1 border-b border-gray-50">
            <span class="text-gray-700">Focus barcode input</span>
            <kbd class="px-2 py-0.5 rounded bg-gray-100 border border-gray-300 text-xs font-mono font-bold">F2</kbd>
          </div>
          <div class="flex items-center justify-between py-1 border-b border-gray-50">
            <span class="text-gray-700">Focus amount paid</span>
            <kbd class="px-2 py-0.5 rounded bg-gray-100 border border-gray-300 text-xs font-mono font-bold">F3</kbd>
          </div>
          <div class="flex items-center justify-between py-1 border-b border-gray-50">
            <span class="text-gray-700">Close / blur</span>
            <kbd class="px-2 py-0.5 rounded bg-gray-100 border border-gray-300 text-xs font-mono font-bold">Esc</kbd>
          </div>
          <div class="col-span-2 text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1 mt-3">Actions</div>
          <div class="flex items-center justify-between py-1 border-b border-gray-50">
            <span class="text-gray-700">Save draft</span>
            <kbd class="px-2 py-0.5 rounded bg-gray-100 border border-gray-300 text-xs font-mono font-bold">F9</kbd>
          </div>
          <div class="flex items-center justify-between py-1 border-b border-gray-50">
            <span class="text-gray-700">Complete sale</span>
            <kbd class="px-2 py-0.5 rounded bg-amber-100 border border-amber-300 text-xs font-mono font-bold text-amber-700">F10</kbd>
          </div>
          <div class="flex items-center justify-between py-1 border-b border-gray-50">
            <span class="text-gray-700">Increment last item qty</span>
            <kbd class="px-2 py-0.5 rounded bg-gray-100 border border-gray-300 text-xs font-mono font-bold">+</kbd>
          </div>
          <div class="flex items-center justify-between py-1 border-b border-gray-50">
            <span class="text-gray-700">Decrement last item qty</span>
            <kbd class="px-2 py-0.5 rounded bg-gray-100 border border-gray-300 text-xs font-mono font-bold">−</kbd>
          </div>
        </div>
        <div class="px-5 py-3 bg-gray-50 border-t border-gray-100 text-xs text-gray-400">
          Alt+C/D/S/E/N for payment shortcuts.
        </div>
      </div>
    </div>

    <!-- Camera scanner overlay -->
    <div v-if="scannerOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
      <div class="w-full max-w-lg bg-gray-900 text-white rounded-2xl overflow-hidden shadow-2xl border border-gray-700">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-700">
          <div>
            <h3 class="text-lg font-semibold">Camera Scanner</h3>
            <p class="text-xs text-gray-400 mt-0.5">Point camera at a product barcode</p>
          </div>
          <button type="button" @click="closeScanner" class="text-gray-400 hover:text-white text-2xl leading-none">✕</button>
        </div>
        <div class="p-5 space-y-4">
          <div class="rounded-2xl overflow-hidden bg-black border border-gray-700 relative">
            <video ref="scannerVideo" autoplay playsinline muted class="w-full h-[280px] object-cover"></video>
            <div class="absolute inset-x-0 bottom-0 p-3 bg-gradient-to-t from-black/80 to-transparent">
              <p class="text-xs text-gray-300">Detected: <span class="font-semibold text-amber-300">{{ scannerDetected || 'waiting…' }}</span></p>
            </div>
          </div>
          <div class="flex items-center justify-between">
            <span class="text-sm text-gray-400">{{ scannerStatus }}</span>
            <button @click="closeScanner" class="px-4 py-2 rounded-lg border border-gray-700 text-gray-200 hover:bg-gray-800 text-sm">Close</button>
          </div>
          <div v-if="scannerError" class="text-sm text-red-300 bg-red-950/60 border border-red-800 rounded-lg px-3 py-2">{{ scannerError }}</div>
        </div>
      </div>
    </div>

  </div>


  <!-- Order type toggle — rendered in AppLayout navbar center -->
  <Teleport to="#navbar-center" :disabled="!navbarReady">
    <div class="flex items-center justify-center gap-1 rounded-xl p-1 border"
         :class="isDark ? 'bg-slate-800 border-slate-600' : 'bg-gray-100 border-gray-300'">
      <button @click="form.order_type = 'dine_in'" type="button"
        class="flex items-center gap-1.5 px-7 py-1.5 rounded-lg text-xs font-bold transition-all"
        :class="form.order_type === 'dine_in'
          ? 'bg-amber-500 text-white shadow-sm'
          : isDark ? 'text-slate-400 hover:text-white' : 'text-gray-500 hover:text-gray-700'">
        🍽️ Dine-in
      </button>
      <button @click="form.order_type = 'takeaway'" type="button"
        class="flex items-center gap-1.5 px-7 py-1.5 rounded-lg text-xs font-bold transition-all"
        :class="form.order_type === 'takeaway'
          ? 'bg-blue-500 text-white shadow-sm'
          : isDark ? 'text-slate-400 hover:text-white' : 'text-gray-500 hover:text-gray-700'">
        🛍️ Take Away
      </button>
    </div>
  </Teleport>

</template>

<script setup>
import { ref, reactive, computed, watch, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import axios from 'axios'
import { useUiStore } from '@/stores/ui'
import { useCacheStore } from '@/stores/cache'
import DineInOrder from '@/components/DineInOrder.vue'
import DineInFloor from '@/components/DineInFloor.vue'
import {
  ArrowLeftIcon, PlusIcon, XMarkIcon, TrashIcon,
  ShoppingCartIcon, CheckCircleIcon, ArrowPathIcon,
  ExclamationTriangleIcon, QrCodeIcon, MagnifyingGlassIcon, ShoppingBagIcon,
  QuestionMarkCircleIcon, TableCellsIcon, ChevronDownIcon, PrinterIcon,
  Squares2X2Icon, ListBulletIcon,
} from '@heroicons/vue/24/outline'

const router = useRouter()
const route  = useRoute()
const ui     = useUiStore()
const isDark = computed(() => ui.darkMode)
const navbarReady = ref(false)
const cache  = useCacheStore()

// ── Data ──────────────────────────────────────────────
const products        = ref([])
const customers       = ref([])
const availableTables   = ref([])
const taxes             = ref([])
const draftBills        = ref([])
const loadingProducts   = ref(true)
const loadingDraft      = ref(false)
const refreshingDrafts  = ref(false)
const activeDraftId   = ref(null)
const draftSaved      = ref(false)

const occupiedTables = computed(() =>
  new Set(
    draftBills.value
      .filter(d => d.id !== activeDraftId.value && d.table_number)
      .map(d => String(d.table_number))
  )
)

const activeCategory    = ref('All')
const productGridSearch = ref('')
const gridFocusIndex    = ref(-1)

const form = reactive({
  customer_id: '', payment_method: 'cash', payment_status: 'paid',
  discount: 0, tax: 0, tax_rate: 0, amount_paid: '', notes: '',
  table_number: '', status: 'completed', card_reference: '',
  order_type: 'takeaway',
  items: [],
})
const selectedTaxId  = ref('')
const discountType   = ref('fixed') // 'fixed' | 'percent'
const discountInput  = ref(0)

const splitPayment        = ref(false)
const splitCash           = ref(0)
const splitCard           = ref(0)
const splitCardReference  = ref('')
const amountManuallySet   = ref(false)

const searchInputRef   = ref(null)
const barcodeInputRef  = ref(null)
const cardRefInputRef  = ref(null)

function selectPaymentMethod(method) {
  form.payment_method = method
  if (method === 'card') {
    form.amount_paid = total.value
    amountManuallySet.value = false
    nextTick(() => cardRefInputRef.value?.focus())
  }
}
const amountInputRef   = ref(null)
const amountShake      = ref(false)
const showKbHelp       = ref(false)
const kbShortcutsEnabled = ref(localStorage.getItem('pos_keyboard_shortcuts') !== 'false')
const lastReceiptId = ref(localStorage.getItem('pos_last_receipt_id') || '')

const saving              = ref(false)
const error               = ref('')
const showNewCustomer     = ref(false)
const savingCustomer      = ref(false)
const newCustomerError    = ref('')
const newCustomer         = reactive({ name: '', phone: '', email: '' })
const showPricingDetails  = ref(false)
const showTablePicker     = ref(false)
const showProductPanel    = ref(true)
const showFloor           = computed(() => form.order_type === 'dine_in' && !form.table_number)
const showDineInOrder     = computed(() => form.order_type === 'dine_in' && !!form.table_number)
const isWalkIn            = computed(() => form.order_type !== 'dine_in')
const selectedTableCapacity = computed(() =>
  Number(availableTables.value.find(t => String(t.table_number) === String(form.table_number))?.capacity || 0)
)
const visibleDrafts       = computed(() =>
  isWalkIn.value ? draftBills.value : draftBills.value.filter(d => d.table_number)
)

function onDraftTabClick(draft) {
  if (isWalkIn.value) return loadDraft(draft)
  form.table_number = String(draft.table_number)
}

async function onDineInBack() {
  form.table_number = ''
  await refreshDrafts()
}

async function onDineInSaved() {
  form.table_number = ''
  await refreshDrafts()
}

function onDineInPaid(saleId) {
  lastReceiptId.value = String(saleId)
  localStorage.setItem('pos_last_receipt_id', String(saleId))
  router.push(`/sales/${saleId}`)
}

// The dine-in table belongs to the dine-in screen only; never carry it into the walk-in bill
watch(() => form.order_type, () => { form.table_number = '' })

const barcodeInput = ref('')
const barcodeError = ref('')
let barcodeClearTimer = null

const gridView = ref(localStorage.getItem('pos_grid_view') || 'grid') // 'grid' | 'list'
function toggleGridView() {
  gridView.value = gridView.value === 'grid' ? 'list' : 'grid'
  localStorage.setItem('pos_grid_view', gridView.value)
}

const openBottlePicker = reactive({ show: false, item: null, bottles: [], loading: false })

// Kitchen notes quick buttons
const kitchenNotes = ['No Ice', 'Less Sugar', 'Extra Spicy', 'No Onion', 'Well Done', 'Medium', 'No Garnish']

function toggleKitchenNote(item, note) {
  const current = item.item_notes || ''
  if (current.includes(note)) {
    item.item_notes = current.replace(note, '').replace(/,\s*,/g, ',').replace(/^,\s*|,\s*$/g, '').trim()
  } else {
    item.item_notes = current ? `${current}, ${note}` : note
  }
}

// Category colors and emojis
const categoryColorMap = [
  'bg-red-500', 'bg-blue-500', 'bg-emerald-500', 'bg-violet-500',
  'bg-orange-500', 'bg-teal-500', 'bg-pink-500', 'bg-indigo-500',
  'bg-rose-500', 'bg-cyan-500', 'bg-lime-500', 'bg-fuchsia-500',
]

function getCategoryActiveBg(cat, idx) {
  if (cat === 'All') return 'bg-amber-500'
  return categoryColorMap[idx % categoryColorMap.length] || 'bg-amber-500'
}

function getCategoryIcon(name) {
  const l = (name || '').toLowerCase()
  // All / store
  if (l === 'all')
    return '<path d="M3 9.5L12 3l9 6.5V20a1 1 0 01-1 1H4a1 1 0 01-1-1V9.5z"/><path d="M9 21V12h6v9"/>'
  // Beer / lager / alcohol
  if (l.includes('beer') || l.includes('lager') || l.includes('ale'))
    return '<path d="M5 8h14l-1.5 10a2 2 0 01-2 1.8H8.5a2 2 0 01-2-1.8L5 8z"/><path d="M5 8V6a1 1 0 011-1h12a1 1 0 011 1v2"/><path d="M19 10h2a1 1 0 011 1v3a1 1 0 01-1 1h-2"/>'
  // Whisky / bourbon
  if (l.includes('whisky') || l.includes('whiskey') || l.includes('bourbon') || l.includes('scotch'))
    return '<path d="M8 3h8l1 5H7L8 3z"/><path d="M7 8v10a2 2 0 002 2h6a2 2 0 002-2V8"/><path d="M10 13h4"/>'
  // Wine
  if (l.includes('wine'))
    return '<path d="M8 3h8l1 7a5 5 0 01-10 0L8 3z"/><path d="M12 15v6"/><path d="M9 21h6"/>'
  // Cocktail / vodka / gin / rum / spirits
  if (l.includes('vodka') || l.includes('gin') || l.includes('rum') || l.includes('cocktail') || l.includes('spirit'))
    return '<path d="M7 3h10l-5 8v10"/><path d="M8 21h8"/><path d="M7 3l5 8 5-8"/>'
  // Liquor / bar (generic)
  if (l.includes('liquor') || l.includes('bar') || l.includes('alcohol') || l.includes('drink'))
    return '<path d="M9 3h6l1 7a4 4 0 01-8 0L9 3z"/><path d="M12 14v7"/><path d="M9 21h6"/>'
  // Coffee / espresso / cappuccino
  if (l.includes('coffee') || l.includes('espresso') || l.includes('cappuccino') || l.includes('latte'))
    return '<path d="M17 8h1a4 4 0 010 8h-1"/><path d="M3 8h14v9a4 4 0 01-4 4H7a4 4 0 01-4-4V8z"/><path d="M6 2v3"/><path d="M10 2v3"/><path d="M14 2v3"/>'
  // Tea
  if (l.includes('tea'))
    return '<path d="M17 8h1a4 4 0 010 8h-1"/><path d="M3 8h14v9a4 4 0 01-4 4H7a4 4 0 01-4-4V8z"/>'
  // Juice / soft / soda / beverage
  if (l.includes('juice') || l.includes('soft') || l.includes('soda') || l.includes('beverage'))
    return '<rect x="6" y="3" width="12" height="18" rx="2"/><path d="M9 3v4"/><path d="M15 3v4"/><path d="M9 13h6"/>'
  // Water
  if (l.includes('water'))
    return '<path d="M12 2C6.48 2 2 9 2 13a10 10 0 0020 0c0-4-4.48-11-10-11z"/>'
  // Rice / pasta / noodle / kottu
  if (l.includes('rice') || l.includes('pasta') || l.includes('noodle') || l.includes('kottu'))
    return '<path d="M3 5h18"/><path d="M5 5v5a7 7 0 0014 0V5"/><path d="M8 19h8"/><path d="M12 15v4"/>'
  // Bread / bakery / bun
  if (l.includes('bread') || l.includes('bakery') || l.includes('bun') || l.includes('baked'))
    return '<path d="M5 12a7 7 0 0114 0v8H5v-8z"/><path d="M5 12H2"/><path d="M22 12h-3"/>'
  // Cake / dessert / sweet / pastry
  if (l.includes('cake') || l.includes('dessert') || l.includes('sweet') || l.includes('pastry'))
    return '<rect x="3" y="11" width="18" height="10" rx="2"/><path d="M3 11a3 3 0 016 0 3 3 0 006 0 3 3 0 016 0"/><path d="M12 3v4"/><path d="M9 7h6"/>'
  // Snack / starter / appetizer / fried
  if (l.includes('snack') || l.includes('starter') || l.includes('appetizer') || l.includes('fries') || l.includes('savoury'))
    return '<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M9 10V7a3 3 0 016 0v3"/><path d="M8 21h8"/>'
  // Fish / seafood / shrimp
  if (l.includes('fish') || l.includes('seafood') || l.includes('shrimp') || l.includes('prawn'))
    return '<path d="M21 12c-2.4 4-6 6-9 6s-6-2-9-6c3-4 6-6 9-6s6.6 2 9 6z"/><circle cx="12" cy="12" r="2"/>'
  // Veg / salad / green
  if (l.includes('veg') || l.includes('salad') || l.includes('green') || l.includes('plant'))
    return '<path d="M12 22V12"/><path d="M17 7a5 5 0 00-10 0c0 4 5 5 5 10"/><path d="M12 12a5 5 0 005-5"/>'
  // Chicken / beef / meat / pork / grill
  if (l.includes('chicken') || l.includes('beef') || l.includes('pork') || l.includes('meat') || l.includes('grill') || l.includes('bbq'))
    return '<path d="M14.5 2.5c1 1 .9 3-.3 4.2L6 15h3l-3 7 7-3v3l8.2-8.2c1.2-1.2 3.2-1.3 4.2-.3"/><path d="M3.5 20.5l2-2"/>'
  // Yogurt / dairy
  if (l.includes('yogurt') || l.includes('dairy') || l.includes('milk'))
    return '<rect x="7" y="4" width="10" height="16" rx="3"/><path d="M10 4V2"/><path d="M14 4V2"/><path d="M9 10h6"/><path d="M9 14h4"/>'
  // Dry / grocery / pantry
  if (l.includes('dry') || l.includes('grocery') || l.includes('pantry') || l.includes('store'))
    return '<path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 01-8 0"/>'
  // Butter / spread
  if (l.includes('butter') || l.includes('spread'))
    return '<rect x="3" y="8" width="18" height="10" rx="2"/><path d="M7 8V6a2 2 0 012-2h6a2 2 0 012 2v2"/><path d="M3 13h18"/>'
  // Food / meal / main / other — default plate/fork
  return '<circle cx="12" cy="12" r="9"/><path d="M12 3v9"/><path d="M9 12h6"/>'
}

// Payment options with icons
const paymentOptions = [
  { value: 'cash', label: 'Cash', icon: '💵' },
  { value: 'card', label: 'Card', icon: '💳' },
]

// ── Open bottle picker ─────────────────────────────────
async function showOpenBottlePicker(item) {
  openBottlePicker.item = item
  openBottlePicker.bottles = []
  openBottlePicker.show = true
  openBottlePicker.loading = true
  try {
    const { data } = await axios.get('/api/open-bottles/available', { params: { product_id: item.product_id } })
    openBottlePicker.bottles = data
  } finally {
    openBottlePicker.loading = false
  }
}

function selectOpenBottle(bottle) {
  const item = openBottlePicker.item
  item.open_bottle_id = bottle.id
  item.open_bottle_ref = bottle
  item.serving_ml = 0
  item.quantity = 1
  const openingVol = bottle.opening_volume_ml || 1
  const remainingVol = bottle.remaining_volume_ml || 0
  const basePrice = Number(item.product_ref?.selling_price || item.unit_price || 0)
  item.unit_price = Math.round((remainingVol / openingVol) * basePrice * 100) / 100
  recalcItem(item)
  openBottlePicker.show = false
}

function clearOpenBottle(item) {
  item.open_bottle_id = null
  item.open_bottle_ref = null
  recalcItem(item)
}

// ── Scanner ────────────────────────────────────────────
const scannerOpen     = ref(false)
const scannerVideo    = ref(null)
const scannerDetected = ref('')
const scannerError    = ref('')
const scannerStatus   = ref('Idle')
const scannerSupported = computed(() => typeof window !== 'undefined' && 'BarcodeDetector' in window)
let scannerStream   = null
let scannerDetector = null
let scannerFrame    = null
let scannerBusy     = false

function toggleSplit() {
  splitPayment.value = !splitPayment.value
  if (splitPayment.value) {
    splitCash.value = total.value
    splitCard.value = 0
  } else {
    form.amount_paid = total.value
  }
}

function onSplitCashInput() {
  const cash = Number(splitCash.value || 0)
  splitCard.value = Math.max(0, Math.round((total.value - cash) * 100) / 100)
}

function onSplitCardInput() {
  const card = Number(splitCard.value || 0)
  splitCash.value = Math.max(0, Math.round((total.value - card) * 100) / 100)
}

// ── Computed ──────────────────────────────────────────
const categoryTabs = computed(() => {
  const cats = new Set()
  for (const p of products.value) {
    if (p.category?.name) cats.add(p.category.name)
  }
  return ['All', ...cats]
})

const gridProducts = computed(() => {
  let list = products.value
  if (activeCategory.value !== 'All') {
    list = list.filter(p => p.category?.name === activeCategory.value)
  }
  const q = productGridSearch.value.trim().toLowerCase()
  if (q) {
    list = list.filter(p =>
      `${p.name || ''} ${p.sku || ''} ${p.barcode || ''} ${p.brand || ''}`.toLowerCase().includes(q)
    )
    list = [...list].sort((a, b) => {
      const aStarts = (a.name || '').toLowerCase().startsWith(q)
      const bStarts = (b.name || '').toLowerCase().startsWith(q)
      if (aStarts && !bStarts) return -1
      if (!aStarts && bStarts) return 1
      return 0
    })
  }
  return list
})

watch(gridProducts, () => { gridFocusIndex.value = -1 })

const subtotal   = computed(() => form.items.reduce((s, i) => s + (i._lineTotal || 0), 0))
const total      = computed(() => Math.max(0, subtotal.value - (form.discount || 0) + (form.tax || 0)))
const totalPaid  = computed(() => splitPayment.value
  ? (Number(splitCash.value || 0) + Number(splitCard.value || 0))
  : Number(form.amount_paid || 0))
const balanceDue = computed(() => Math.max(0, total.value - totalPaid.value))
const changeDue  = computed(() => Math.max(0, totalPaid.value - total.value))

const quickDenominations = computed(() => {
  const t = total.value
  if (t <= 0) return [100, 500, 1000, 2000]
  const roundedUp = Math.ceil(t / 100) * 100
  const standard = [100, 500, 1000, 2000, 5000, 10000]
  const above = standard.filter(d => d > roundedUp).slice(0, 3)
  return [...new Set([roundedUp, ...above])].sort((a, b) => a - b).slice(0, 4)
})

// ── Bill helpers ───────────────────────────────────────
function isInBill(productId) {
  return form.items.some(i => i.product_id == productId)
}

function getBillQty(productId) {
  return form.items.filter(i => i.product_id == productId).reduce((sum, i) => sum + (i.quantity || 0), 0)
}

const LIQUOR_TYPES = ['liquor', 'whisky', 'vodka']

function isStockTracked(product) {
  return String(product?.product_type ?? '').toLowerCase() !== 'food'
}

function addProductFromGrid(product) {
  if (isStockTracked(product) && product.stock_quantity < 1 && !(product.open_bottles_remaining_ml > 0)) return
  const isLiquor = LIQUOR_TYPES.includes(String(product?.product_type ?? '').toLowerCase())
    || ['Hard Liquor', 'Foreign Liquor'].includes(product?.category?.name)
  if (!isLiquor) {
    const existing = form.items.find(i => i.product_id == product.id)
    if (existing) {
      existing.quantity++
      recalcItem(existing)
      productGridSearch.value = ''
      return
    }
  }
  const item = newItem()
  item.product_id            = product.id
  item.product_ref           = product
  item.product_search        = product.name || ''
  item.unit_price            = product.selling_price
  item.bottle_deposit_amount = Number(product.bottle_deposit_amount || 0)
  form.items.push(item)
  recalcItem(item)
  productGridSearch.value = ''
}

function decrementItem(item, index) {
  const next = Math.round((Number(item.quantity) - 1) * 1000) / 1000
  if (next > 0) {
    item.quantity = next
    recalcItem(item)
  } else {
    removeItem(index)
  }
}

function newItem() {
  return {
    product_id: '', product_search: '', quantity: 1, unit_price: 0, discount: 0,
    empty_bottle_returned: false, bottle_deposit_amount: 0, serving_ml: 0,
    open_bottle_id: null, open_bottle_ref: null,
    product_ref: null, _lineTotal: 0,
    item_notes: '', item_notes_custom: '', selected_shot_variant: null, showKitchenNote: false,
  }
}

function addItem()      { form.items.push(newItem()) }
function removeItem(i)  { form.items.splice(i, 1); recalc() }

function recalcItem(item) {
  const effectiveUnitPrice = getEffectiveUnitPrice(item)
  const depositAdd = item.product_ref?.bottle_deposit_required && !item.empty_bottle_returned
    ? Number(item.bottle_deposit_amount || 0) * Number(item.quantity || 0)
    : 0
  item._lineTotal = (effectiveUnitPrice * item.quantity) - (item.discount || 0) + depositAdd
  recalc()
}

function updateItemQuantity(item) {
  const max = maxShotsFromOpenBottle(item)
  const quantity = Math.max(0.001, Math.round((Number(item.quantity) || 0.001) * 1000) / 1000)
  item.quantity = max !== null ? Math.min(quantity, max) : quantity
  recalcItem(item)
}

function incrementItem(item) {
  const max = maxShotsFromOpenBottle(item)
  if (max !== null && item.quantity >= max) return
  item.quantity = Math.round((Number(item.quantity) + 1) * 1000) / 1000
  recalcItem(item)
}

function getEffectiveUnitPrice(item) {
  if (item.open_bottle_id) return Number(item.unit_price || 0)
  if (item.selected_shot_variant) return Number(item.selected_shot_variant.price || 0)
  const baseUnitPrice = Number(item.unit_price || 0)
  const servingMl = Number(item.serving_ml || 0)
  const isLiquor = String(item.product_ref?.product_type || '').toLowerCase() === 'liquor'
    || ['Hard Liquor', 'Foreign Liquor'].includes(item.product_ref?.category?.name)
  if (!isLiquor || servingMl <= 0) return baseUnitPrice
  const baseMl = parseBaseUnitMl(item.product_ref?.base_unit)
  if (baseMl <= 0) return baseUnitPrice
  return Math.round(((baseUnitPrice / baseMl) * servingMl) * 100) / 100
}

function parseBaseUnitMl(baseUnit) {
  const text = String(baseUnit || '').toLowerCase()
  const mlMatch = text.match(/([0-9]+(?:\.[0-9]+)?)\s*ml/)
  if (mlMatch) return Number(mlMatch[1]) || 0
  const lMatch = text.match(/([0-9]+(?:\.[0-9]+)?)\s*l\b/)
  if (lMatch) return (Number(lMatch[1]) || 0) * 1000
  return 0
}

function applyDiscount() {
  const v = Number(discountInput.value || 0)
  form.discount = discountType.value === 'percent'
    ? Math.round(subtotal.value * (v / 100) * 100) / 100
    : v
  recalc()
}

function toggleDiscountType() {
  discountType.value = discountType.value === 'fixed' ? 'percent' : 'fixed'
  discountInput.value = 0
  form.discount = 0
  recalc()
}

function recalc() {
  if (discountType.value === 'percent') {
    form.discount = Math.round(subtotal.value * (Number(discountInput.value || 0) / 100) * 100) / 100
  }
  if (form.tax_rate > 0) {
    form.tax = Math.round(subtotal.value * (form.tax_rate / 100) * 100) / 100
  }
}

function applyTax() {
  const t = taxes.value.find(x => x.id == selectedTaxId.value)
  if (t) { form.tax_rate = t.rate; recalc() }
  else   { form.tax_rate = 0; form.tax = 0 }
}

function fillProduct(item) {
  const p = products.value.find(x => x.id == item.product_id)
  if (!p) { item.product_ref = null; return }
  item.product_ref    = p
  item.product_search = p.name || ''
  item.unit_price     = p.selling_price
  item.serving_ml            = 0
  item.selected_shot_variant = null
  item.empty_bottle_returned = false
  item.bottle_deposit_amount = Number(p.bottle_deposit_amount || 0)
  recalcItem(item)
}

function resetForm() {
  activeDraftId.value    = null
  form.customer_id       = ''
  form.payment_method    = 'cash'
  form.payment_status    = 'paid'
  form.discount          = 0
  form.tax               = 0
  form.tax_rate          = 0
  form.amount_paid       = ''
  form.notes             = ''
  form.table_number      = ''
  form.status            = 'completed'
  form.card_reference    = ''
  form.items             = []
  splitPayment.value        = false
  splitCash.value           = 0
  splitCard.value           = 0
  splitCardReference.value  = ''
  amountManuallySet.value   = false
  selectedTaxId.value       = ''
  discountType.value        = 'fixed'
  discountInput.value       = 0
  error.value               = ''
  showPricingDetails.value  = false
  nextTick(() => barcodeInputRef.value?.focus())
}

// ── Draft loading ──────────────────────────────────────
async function refreshDrafts() {
  refreshingDrafts.value = true
  try {
    const { data } = await axios.get('/api/sales', { params: { status: 'draft', per_page: 50 } })
    draftBills.value = data.data
  } finally {
    refreshingDrafts.value = false
  }
}

async function loadDraft(draft) {
  loadingDraft.value = true
  try {
    const { data } = await axios.get(`/api/sales/${draft.id}`)
    activeDraftId.value   = data.id
    form.customer_id      = data.customer_id || ''
    form.payment_method   = data.payment_method || 'cash'
    form.payment_status   = 'paid'
    form.discount         = data.discount || 0
    discountType.value    = 'fixed'
    discountInput.value   = data.discount || 0
    form.tax              = data.tax || 0
    form.tax_rate         = data.tax_rate || 0
    form.amount_paid      = ''
    form.notes            = data.notes || ''
    form.table_number     = data.table_number || ''
    form.items = (data.items || []).map(si => {
      const product      = si.product
      const savedPrice   = Number(si.unit_price || 0)
      let   variants     = product?.shot_variants
      if (typeof variants === 'string') { try { variants = JSON.parse(variants) } catch { variants = [] } }
      if (!Array.isArray(variants)) variants = []
      // Match saved unit_price against variant prices (within 0.01 tolerance for float safety)
      const shotVariant  = variants.find(v => Math.abs(Number(v.price) - savedPrice) < 0.01) ?? null
      return {
        product_id:             si.product_id,
        product_search:         product?.name || '',
        quantity:               Number(si.quantity || 0),
        // unit_price is always the bottle price; getEffectiveUnitPrice uses selected_shot_variant.price
        unit_price:             Number(product?.selling_price ?? savedPrice),
        discount:               Number(si.discount || 0),
        serving_ml:             shotVariant ? 0 : Number(si.serving_ml || 0),
        empty_bottle_returned:  false,
        bottle_deposit_amount:  Number(si.product?.bottle_deposit_amount || 0),
        open_bottle_id:         null,
        open_bottle_ref:        null,
        selected_shot_variant:  shotVariant,
        product_ref:            product,
        _lineTotal:             0,
        item_notes:             si.item_notes || '',
        item_notes_custom:      '',
        showKitchenNote:        !!si.item_notes,
      }
    })
    form.items.forEach(recalcItem)
  } finally {
    loadingDraft.value = false
  }
}

// ── Customer creation ──────────────────────────────────
async function saveNewCustomer() {
  if (!newCustomer.name.trim()) return
  savingCustomer.value = true; newCustomerError.value = ''
  try {
    const { data } = await axios.post('/api/customers', {
      name:  newCustomer.name.trim(),
      phone: newCustomer.phone.trim() || null,
      email: newCustomer.email.trim() || null,
    })
    customers.value.unshift(data)
    form.customer_id = data.id
    showNewCustomer.value = false
    newCustomer.name = ''; newCustomer.phone = ''; newCustomer.email = ''
  } catch (e) {
    newCustomerError.value = e.response?.data?.message
      ?? Object.values(e.response?.data?.errors ?? {}).flat().join(', ')
      ?? 'Could not save customer'
  } finally { savingCustomer.value = false }
}

// ── Barcode scanner ────────────────────────────────────
function processBarcode(code) {
  const normalized = (code ?? '').trim()
  barcodeInput.value = ''
  if (!normalized) return
  const product = products.value.find(p =>
    p.barcode?.toLowerCase() === normalized.toLowerCase() ||
    p.sku?.toLowerCase() === normalized.toLowerCase() ||
    (p.item_number && p.item_number.toLowerCase() === normalized.toLowerCase())
  )
  if (!product) {
    barcodeError.value = `"${normalized}" not found`
    clearTimeout(barcodeClearTimer)
    barcodeClearTimer = setTimeout(() => { barcodeError.value = '' }, 3000)
    nextTick(() => barcodeInputRef.value?.focus())
    return
  }
  if (isStockTracked(product) && product.stock_quantity < 1) {
    barcodeError.value = `"${product.name}" is out of stock`
    clearTimeout(barcodeClearTimer)
    barcodeClearTimer = setTimeout(() => { barcodeError.value = '' }, 3000)
    nextTick(() => barcodeInputRef.value?.focus())
    return
  }
  addProductFromGrid(product)
  barcodeError.value = ''
  nextTick(() => barcodeInputRef.value?.focus())
}

function maxShotsFromOpenBottle(item) {
  const remaining = item.product_ref?.open_bottles_remaining_ml
  const ml = item.serving_ml || (item.selected_shot_variant ? Number(item.selected_shot_variant.name) : 0)
  if (!remaining || !ml || item.product_ref?.stock_quantity > 0) return null
  return Math.floor(remaining / ml)
}

function selectShotVariant(item, variant) {
  const toggled = item.selected_shot_variant?.name === variant.name ? null : variant
  item.selected_shot_variant = toggled
  item.serving_ml = toggled ? (parseFloat(toggled.name) || 0) : 0
  recalcItem(item)
}

function onSearchInput() {
  if (productGridSearch.value) activeCategory.value = 'All'
}

function focusProductSearch() {
  searchInputRef.value?.focus()
  searchInputRef.value?.select()
}

function scanBarcode() { processBarcode(barcodeInput.value) }

async function openScanner() {
  scannerError.value = ''; scannerDetected.value = ''; scannerOpen.value = true
  await nextTick()
  if (!scannerSupported.value) { scannerStatus.value = 'Camera detection not supported in this browser.'; return }
  try {
    scannerStatus.value = 'Starting camera…'
    scannerDetector = new window.BarcodeDetector({ formats: ['code_128', 'ean_13', 'ean_8', 'upc_a', 'upc_e', 'qr_code'] })
    scannerStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false })
    if (scannerVideo.value) { scannerVideo.value.srcObject = scannerStream; await scannerVideo.value.play() }
    scannerStatus.value = 'Scanning…'
    scannerLoop()
  } catch (e) {
    scannerError.value = e?.message ?? 'Could not start camera.'
    scannerStatus.value = 'Scanner unavailable.'
  }
}

async function scannerLoop() {
  if (!scannerOpen.value || !scannerDetector || !scannerVideo.value || scannerBusy) return
  scannerFrame = requestAnimationFrame(scannerLoop)
  try {
    scannerBusy = true
    const codes = await scannerDetector.detect(scannerVideo.value)
    if (codes?.length) {
      const value = codes[0].rawValue || ''
      if (value) { scannerDetected.value = value; processBarcode(value); closeScanner() }
    }
  } catch (e) {
    scannerError.value = e?.message ?? 'Detection failed.'
  } finally { scannerBusy = false }
}

function closeScanner() {
  scannerOpen.value = false; scannerStatus.value = 'Idle'
  if (scannerFrame) cancelAnimationFrame(scannerFrame)
  scannerFrame = null; scannerBusy = false
  scannerDetected.value = ''; scannerError.value = ''
  if (scannerStream) { scannerStream.getTracks().forEach(t => t.stop()); scannerStream = null }
}

// ── Submit ─────────────────────────────────────────────
async function submit(billStatus) {
  if (billStatus === 'completed' && !splitPayment.value && form.payment_method !== 'card' && Number(form.amount_paid || 0) === 0) {
    amountShake.value = true
    amountInputRef.value?.focus()
    setTimeout(() => { amountShake.value = false }, 500)
    return
  }
  if (billStatus === 'completed' && !splitPayment.value && form.payment_method === 'cash' && Number(form.amount_paid || 0) < total.value) {
    error.value = `Cash amount (LKR ${Number(form.amount_paid).toLocaleString()}) is less than total (LKR ${total.value.toLocaleString()}). Collect full amount or use Split payment.`
    amountShake.value = true
    amountInputRef.value?.focus()
    setTimeout(() => { amountShake.value = false }, 500)
    return
  }
  if (billStatus === 'completed' && form.payment_method === 'card') {
    form.amount_paid = total.value
  }
  saving.value = true; error.value = ''
  try {
    const isSplit = splitPayment.value && billStatus !== 'draft'
    const splitPayments = isSplit ? [
      { payment_method: 'cash', amount: Number(splitCash.value || 0) },
      { payment_method: 'card', amount: Number(splitCard.value || 0), card_reference: splitCardReference.value || null },
    ].filter(p => p.amount > 0) : null

    form.items.forEach(item => {
      if (item.product_id) updateItemQuantity(item)
    })

    const payload = {
      customer_id:    form.customer_id || null,
      order_type:     form.order_type || 'takeaway',
      payment_method: isSplit ? 'other' : form.payment_method,
      payment_status: billStatus === 'draft' ? 'pending' : form.payment_status,
      discount:       form.discount,
      tax:            form.tax,
      tax_rate:       form.tax_rate,
      amount_paid:    billStatus === 'draft' ? 0 : (isSplit ? totalPaid.value : Number(form.amount_paid || 0)),
      status:         billStatus,
      table_number:   form.table_number || null,
      notes:          form.notes,
      card_reference: form.payment_method === 'card' && !isSplit ? (form.card_reference || null) : null,
      ...(splitPayments ? { payments: splitPayments } : {}),
      items: form.items.filter(i => i.product_id).map(i => ({
        product_id:            i.product_id,
        quantity:              Number(i.quantity),
        unit_price:            getEffectiveUnitPrice(i),
        discount:              i.discount,
        empty_bottle_returned: i.empty_bottle_returned,
        bottle_deposit_amount: i.bottle_deposit_amount,
        serving_ml:            i.selected_shot_variant ? (parseFloat(i.selected_shot_variant.name) || i.serving_ml) : i.serving_ml,
        open_bottle_id:        i.open_bottle_id || null,
        item_notes:            [i.item_notes, i.item_notes_custom].filter(Boolean).join(', ') || null,
      })),
    }

    let saleId
    if (activeDraftId.value) {
      const { data } = await axios.put(`/api/sales/${activeDraftId.value}`, payload)
      saleId = data.id ?? activeDraftId.value
    } else {
      const { data } = await axios.post('/api/sales', payload)
      saleId = data.id
    }

    if (billStatus === 'completed') {
      lastReceiptId.value = String(saleId)
      localStorage.setItem('pos_last_receipt_id', String(saleId))
      router.push(`/sales/${saleId}`)
    } else {
      // Stay on POS — update draft state so further saves update the same draft
      activeDraftId.value = saleId
      const { data: draftsData } = await axios.get('/api/sales', { params: { status: 'draft', per_page: 50 } })
      draftBills.value = draftsData.data
      draftSaved.value = true
      setTimeout(() => { draftSaved.value = false }, 2000)
    }
  } catch (e) {
    error.value = e.response?.data?.message
      ?? Object.values(e.response?.data?.errors ?? {}).flat().join(', ')
      ?? 'An error occurred. Please try again.'
  } finally { saving.value = false }
}

// ── Keyboard shortcuts ──────────────────────────────────
function isTypingInInput() {
  const tag = document.activeElement?.tagName?.toLowerCase()
  return ['input', 'textarea', 'select'].includes(tag)
}

function handleKeydown(e) {
  if (!kbShortcutsEnabled.value || !isWalkIn.value) return
  if (e.key === 'F1') { e.preventDefault(); searchInputRef.value?.focus(); searchInputRef.value?.select(); return }
  if (e.key === 'F2') { e.preventDefault(); barcodeInputRef.value?.focus(); barcodeInputRef.value?.select(); return }
  if (e.key === 'F3') { e.preventDefault(); amountInputRef.value?.focus(); amountInputRef.value?.select(); return }
  if (e.key === 'F9') { e.preventDefault(); if (!saving.value && form.items.some(i => i.product_id)) submit('draft'); return }
  if (e.key === 'F10') { e.preventDefault(); if (!saving.value && form.items.some(i => i.product_id)) submit('completed'); return }
  if (e.key === 'Escape') {
    if (showTablePicker.value)      { showTablePicker.value = false; return }
    if (openBottlePicker.show) { openBottlePicker.show = false; return }
    if (scannerOpen.value)     { closeScanner(); return }
    if (showKbHelp.value)      { showKbHelp.value = false; return }
    document.activeElement?.blur()
    return
  }
  if (e.altKey) {
    switch (e.key.toLowerCase()) {
      case 'c': e.preventDefault(); form.payment_method = 'cash'; splitPayment.value = false; break
      case 'd': e.preventDefault(); form.payment_method = 'card'; splitPayment.value = false; break
      case 's': e.preventDefault(); toggleSplit(); break
      case 'e': e.preventDefault()
        if (splitPayment.value) { splitCash.value = total.value; splitCard.value = 0 }
        else { form.amount_paid = total.value }
        break
      case 'n': e.preventDefault(); resetForm(); break
    }
    return
  }
  // Allow arrow keys from the product search input to enter grid navigation
  const fromSearch = document.activeElement === searchInputRef.value
  if (fromSearch && ['ArrowDown', 'ArrowUp', 'ArrowLeft', 'ArrowRight', 'Enter'].includes(e.key)) {
    // fall through to grid nav below
  } else if (isTypingInInput()) return

  // ── Product grid arrow key navigation ──
  const gridLen = gridProducts.value.length
  if (gridLen > 0 && ['ArrowRight', 'ArrowLeft', 'ArrowDown', 'ArrowUp', 'Enter'].includes(e.key)) {
    const cols = window.innerWidth >= 1536 ? 4 : window.innerWidth >= 1280 ? 3 : 2
    if (e.key === 'ArrowRight') {
      e.preventDefault()
      gridFocusIndex.value = gridFocusIndex.value < gridLen - 1 ? gridFocusIndex.value + 1 : 0
    } else if (e.key === 'ArrowLeft') {
      e.preventDefault()
      gridFocusIndex.value = gridFocusIndex.value > 0 ? gridFocusIndex.value - 1 : gridLen - 1
    } else if (e.key === 'ArrowDown') {
      e.preventDefault()
      if (gridFocusIndex.value < 0) {
        gridFocusIndex.value = 0
      } else {
        const next = gridFocusIndex.value + cols
        gridFocusIndex.value = next < gridLen ? next : gridFocusIndex.value
      }
    } else if (e.key === 'ArrowUp') {
      e.preventDefault()
      if (gridFocusIndex.value < 0) {
        gridFocusIndex.value = 0
      } else {
        const prev = gridFocusIndex.value - cols
        gridFocusIndex.value = prev >= 0 ? prev : gridFocusIndex.value
      }
    } else if (e.key === 'Enter' && gridFocusIndex.value >= 0) {
      e.preventDefault()
      addProductFromGrid(gridProducts.value[gridFocusIndex.value])
    }
    if (e.key !== 'Enter') {
      nextTick(() => {
        document.querySelector(`[data-grid-idx="${gridFocusIndex.value}"]`)?.scrollIntoView({ block: 'nearest' })
      })
    }
    return
  }

  if (e.key === '?') { e.preventDefault(); showKbHelp.value = !showKbHelp.value; return }
  if (e.key === '+' || e.key === '=' || e.key === 'Add') {
    e.preventDefault()
    const last = [...form.items].reverse().find(i => i.product_id)
    if (last && !last.open_bottle_id) { last.quantity++; recalcItem(last) }
    return
  }
  if (e.key === '-' || e.key === 'Subtract') {
    e.preventDefault()
    const last = [...form.items].reverse().find(i => i.product_id)
    if (last && !last.open_bottle_id) decrementItem(last, form.items.lastIndexOf(last))
    return
  }
}

// ── Utilities ──────────────────────────────────────────
function lkr(val) {
  return Number(val || 0).toLocaleString('en-LK', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

onMounted(async () => {
  navbarReady.value = true
  loadingProducts.value = true
  const [p, c, t, tb, drafts] = await Promise.all([
    cache.products({ per_page: 1000 }),
    cache.customersAll(),
    cache.taxSettings(),
    cache.tablesAll(),
    axios.get('/api/sales', { params: { status: 'draft', per_page: 50 } }),
  ])
  products.value        = [...(p.data ?? p)].sort((a, b) =>
    String(a.name || '').localeCompare(String(b.name || ''), undefined, { sensitivity: 'base' })
  )
  customers.value       = c.data ?? c
  taxes.value           = (t.data ?? t).filter(x => x.is_active)
  availableTables.value = tb.data ?? tb
  draftBills.value      = drafts.data.data
  loadingProducts.value = false

  const hasLiquor = products.value.some(p => p.category?.name === 'Liquor')
  if (hasLiquor) activeCategory.value = 'Liquor'

  const draftId = route.query.draft
  if (draftId) {
    let draft = draftBills.value.find(d => d.id == draftId)
    if (!draft) {
      try { draft = (await axios.get(`/api/sales/${draftId}`)).data } catch { draft = null }
    }
    if (draft?.order_type === 'dine_in' && draft.table_number) {
      // Dine-in bills open on their table screen, which resumes the held order itself
      form.order_type = 'dine_in'
      await nextTick()   // let the order-type watcher clear the table first
      form.table_number = String(draft.table_number)
    } else {
      await loadDraft(draft ?? { id: draftId })
    }
  }

  kbShortcutsEnabled.value = localStorage.getItem('pos_keyboard_shortcuts') !== 'false'
  document.addEventListener('keydown', handleKeydown)

  await nextTick()
  barcodeInputRef.value?.focus()
})

onBeforeUnmount(() => {
  navbarReady.value = false  // disable Teleport before DOM teardown
  closeScanner()
  clearTimeout(barcodeClearTimer)
  document.removeEventListener('keydown', handleKeydown)
})
</script>

<style scoped>
.fade-enter-active, .fade-leave-active { transition: opacity 0.3s; }
.fade-enter-from, .fade-leave-to { opacity: 0; }

@keyframes shake {
  0%, 100% { transform: translateX(0); }
  20%       { transform: translateX(-7px); }
  40%       { transform: translateX(7px); }
  60%       { transform: translateX(-4px); }
  80%       { transform: translateX(4px); }
}
.shake { animation: shake 0.5s ease-in-out; }
</style>
