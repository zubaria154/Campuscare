import { computed, ref } from 'vue'
import { api } from '../api/client'
import { readError } from '../api/errors'
import { buildThreads } from '../utils/comments'

/** Loads and posts the comments of one issue, split into public comments and internal notes. */
export function useComments(issueId) {
  const items = ref([])
  const loaded = ref(false)
  const loadError = ref('')
  const url = `/issues/${issueId}/comments`

  /** Adds comments, replacing any that are already listed. */
  function merge(comments) {
    const byId = new Map(items.value.map((item) => [item.id, item]))
    for (const comment of comments) byId.set(comment.id, comment)
    items.value = [...byId.values()]
  }

  /** With quiet, a failed background refresh leaves the comments and any typed reply in place. */
  async function load({ quiet = false } = {}) {
    if (!quiet) loadError.value = ''
    try {
      // The oldest comments come first, so read every page to include the latest ones.
      let page = 1
      let last
      do {
        const { data } = await api.get(url, { params: { page } })
        merge(data.data)
        last = data.meta.last_page
      } while (page++ < last)
      loaded.value = true
    } catch (error) {
      if (!quiet) loadError.value = readError(error).message
    }
  }

  async function post({ body, internal = false, parentId = null }) {
    const payload = { body, is_internal: internal }
    if (parentId) payload.parent_id = parentId
    const { data } = await api.post(url, payload)
    merge([data])
    return data
  }

  const threads = (internal) =>
    computed(() => buildThreads(items.value.filter((item) => item.is_internal === internal)))

  return {
    loaded,
    loadError,
    publicThreads: threads(false),
    internalThreads: threads(true),
    load,
    post,
  }
}
