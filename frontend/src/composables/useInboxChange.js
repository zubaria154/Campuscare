import { watch } from 'vue'
import { useNotificationStore } from '../stores/notifications'

/**
 * Runs `callback` when the newest notification changes: for one issue, or for any without an id.
 * Filling the inbox for the first time is not a change, because the page has just loaded itself.
 */
export function useInboxChange(callback, issueId = null) {
  const inbox = useNotificationStore()
  watch(
    () => [inbox.loaded, issueId === null ? inbox.newestId : inbox.newestFor(issueId)],
    ([, newest], [wasLoaded, previous]) => {
      if (wasLoaded && newest && newest !== previous) callback()
    },
  )
}
