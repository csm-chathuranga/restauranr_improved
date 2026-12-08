import { defineStore } from 'pinia'
import { ref } from 'vue'
import axios from 'axios'

const DEFAULT_TTL = 5 * 60 * 1000 // 5 minutes

export const useCacheStore = defineStore('cache', () => {
  // { [key]: { data, fetchedAt, promise } }
  const _cache = ref({})

  /**
   * Fetch with cache. Returns cached data if still fresh, else re-fetches.
   * Concurrent callers share the same in-flight promise (no duplicate requests).
   *
   * @param {string} key       - unique cache key
   * @param {string} url       - axios GET url
   * @param {object} params    - query params
   * @param {number} ttl       - ms before stale (default 5 min)
   */
  async function get(key, url, params = {}, ttl = DEFAULT_TTL) {
    const entry = _cache.value[key]
    if (entry?.data && (Date.now() - entry.fetchedAt) < ttl) {
      return entry.data
    }
    // If a request is already in flight, await it instead of firing another
    if (entry?.promise) {
      return entry.promise
    }
    const promise = axios.get(url, { params }).then(({ data }) => {
      _cache.value[key] = { data, fetchedAt: Date.now(), promise: null }
      return data
    }).catch(err => {
      // On error, clear the promise so the next call retries
      if (_cache.value[key]) _cache.value[key].promise = null
      throw err
    })
    _cache.value[key] = { ...(entry || {}), promise }
    return promise
  }

  function invalidate(key) {
    delete _cache.value[key]
  }

  function invalidateAll() {
    _cache.value = {}
  }

  // ── Named helpers for common lookups ───────────────
  const products    = (params = { per_page: 1000 }) =>
    get('products', '/api/products', params)

  const customersAll = () =>
    get('customers_all', '/api/customers/all')

  const taxSettings = () =>
    get('tax_settings', '/api/tax-settings')

  const tablesAll = () =>
    get('tables_all', '/api/tables/all')

  const waiters = () =>
    get('waiters', '/api/users', { role: 'waiter', per_page: 100 })

  const restaurantSettings = () =>
    get('restaurant_settings', '/api/settings/restaurant', {}, 10 * 60 * 1000)

  const categoriesAll = () =>
    get('categories_all', '/api/categories/all')

  // Ephemeral KOT data for the print page
  const pendingKot = ref(null)
  function setPendingKot(data) { pendingKot.value = data }
  function takePendingKot() { const d = pendingKot.value; pendingKot.value = null; return d }

  return {
    get, invalidate, invalidateAll,
    products, customersAll, taxSettings, tablesAll, waiters,
    restaurantSettings, categoriesAll,
    pendingKot, setPendingKot, takePendingKot,
  }
})
