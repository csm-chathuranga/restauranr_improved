<template>
  <div class="space-y-5">
    <div class="flex items-center gap-2 border-b border-gray-200">
      <button v-for="t in tabs" :key="t.key" type="button" @click="tab = t.key"
        class="inline-flex items-center gap-2.5 px-6 py-3.5 text-base font-semibold transition-all border-b-2 -mb-px"
        :class="tab === t.key
          ? 'border-amber-500 text-amber-600 bg-amber-50'
          : 'border-transparent text-gray-500 hover:text-gray-800 hover:border-gray-300'">
        <component :is="t.icon" class="w-5 h-5" /> {{ t.label }}
      </button>
    </div>

    <IngredientsTab v-if="tab === 'ingredients'" />
    <RecipesTab v-else-if="tab === 'recipes'" />
    <UsageTab v-else-if="tab === 'usage'" />
    <PurchasesTab v-else-if="tab === 'purchases'" />
    <WastageTab v-else-if="tab === 'wastage'" />
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { BeakerIcon, ChartBarIcon, ClipboardDocumentListIcon, ArchiveBoxIcon, ExclamationTriangleIcon } from '@heroicons/vue/24/outline'
import IngredientsTab from '@/components/kitchen/IngredientsTab.vue'
import RecipesTab from '@/components/kitchen/RecipesTab.vue'
import UsageTab from '@/components/kitchen/UsageTab.vue'
import PurchasesTab from '@/components/kitchen/PurchasesTab.vue'
import WastageTab from '@/components/kitchen/WastageTab.vue'

const tabs = [
  { key: 'ingredients', label: 'Ingredients',  icon: BeakerIcon },
  { key: 'recipes',     label: 'Recipes',       icon: ClipboardDocumentListIcon },
  { key: 'usage',       label: 'Usage report',  icon: ChartBarIcon },
  { key: 'purchases',   label: 'Purchases',     icon: ArchiveBoxIcon },
  { key: 'wastage',     label: 'Damage / Wastage', icon: ExclamationTriangleIcon },
]
const tab = ref('ingredients')
</script>
