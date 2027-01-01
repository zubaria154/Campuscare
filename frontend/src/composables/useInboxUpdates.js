import { onBeforeUnmount, watch } from 'vue'
import { useNotificationStore } from '../stores/notifications'
import { useSessionStore } from '../stores/session'

const POLL = 60_000
const SETTLE = 300

/**
 * Keeps the inbox current while someone is signed in. main.js raises
 * `campuscare:inbox-changed` when a push message arrives. Push is optional and can miss
 * messages, so the inbox also refreshes every minute and when the tab is shown again.
 */
export function useInboxUpdates() {
  const session = useSessionStore()
  const inbox = useNotificationStore()
  let settle

  function refresh() {
    clearTimeout(settle)
    // The next refresh tries again, so a failure here needs no message.
    if (session.signedIn && !document.hidden) inbox.refresh().catch(() => {})
  }
  // One change can send several hints at once.
  function refreshSoon() {
    clearTimeout(settle)
    settle = setTimeout(refresh, SETTLE)
  }

  watch(
    () => session.user?.id,
    () => {
      inbox.reset()
      refresh()
    },
    { immediate: true },
  )
  const timer = setInterval(refresh, POLL)
  window.addEventListener('campuscare:inbox-changed', refreshSoon)
  document.addEventListener('visibilitychange', refresh)
  onBeforeUnmount(() => {
    clearInterval(timer)
    clearTimeout(settle)
    window.removeEventListener('campuscare:inbox-changed', refreshSoon)
    document.removeEventListener('visibilitychange', refresh)
  })
}
