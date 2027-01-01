import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { api } from '../api/client'

const newestFirst = (a, b) => b.created_at.localeCompare(a.created_at) || b.id.localeCompare(a.id)

export const useNotificationStore = defineStore('notifications', () => {
  const items = ref([])
  const unread = ref(0)
  const loaded = ref(false)
  const hasMore = ref(false)
  const newestId = computed(() => items.value[0]?.id ?? null)
  let page = 1
  // Counts accounts, so a late reply never fills the inbox of the next person to sign in.
  let account = 0
  let refreshing = null
  let again = false

  function merge(list) {
    const byId = new Map(items.value.map((item) => [item.id, item]))
    for (const item of list) byId.set(item.id, item)
    items.value = [...byId.values()].sort(newestFirst)
  }

  async function fetchPage(number) {
    const current = account
    const { data } = await api.get('/notifications', { params: { page: number } })
    if (current !== account) return
    merge(data.data)
    unread.value = data.unread_count
    // A refresh of the first page says nothing about the older pages already loaded.
    if (number >= page) {
      page = number
      hasMore.value = data.has_more
    }
    loaded.value = true
  }

  /** Gets the newest notifications. Calls made during a request share one follow-up request. */
  function refresh() {
    if (refreshing) {
      again = true
      return refreshing
    }
    refreshing = (async () => {
      try {
        do {
          again = false
          await fetchPage(1)
        } while (again)
      } finally {
        refreshing = null
        again = false
      }
    })()
    return refreshing
  }

  const loadMore = () => fetchPage(page + 1)

  async function markRead(item) {
    if (item.read_at) return
    const current = account
    await api.patch(`/notifications/${item.id}/read`)
    if (current !== account || item.read_at) return
    item.read_at = new Date().toISOString()
    unread.value = Math.max(0, unread.value - 1)
  }

  const newestFor = (issueId) =>
    items.value.find((item) => item.data.issue_id === issueId)?.id ?? null

  function reset() {
    account++
    items.value = []
    unread.value = 0
    loaded.value = false
    hasMore.value = false
    page = 1
    refreshing = null
  }

  return {
    items,
    unread,
    loaded,
    hasMore,
    newestId,
    refresh,
    loadMore,
    markRead,
    newestFor,
    reset,
  }
})
