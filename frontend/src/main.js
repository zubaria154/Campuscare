import { createPinia } from 'pinia'
import { createApp, watch } from 'vue'
import './assets/app.css'
import './campus.css'
import App from './App.vue'
import { connectSession } from './api/client'
import { buildRouter } from './router'
import { useSessionStore } from './stores/session'

const app = createApp(App).use(createPinia())
const session = useSessionStore()
const router = buildRouter()

connectSession({
  getToken: () => session.token,
  onExpired() {
    session.clear()
    const { fullPath, meta } = router.currentRoute.value
    if (!meta.guest && !meta.open) {
      // Replace the page, so Back does not return to sign-in afterwards.
      router.replace({ name: 'sign-in', query: { redirect: fullPath, expired: 1 } })
    }
  },
})

app.use(router).mount('#app')

// Optional transport. Page owners can refresh their current views on this event.
if (import.meta.env.VITE_PUSHER_APP_KEY && import.meta.env.VITE_PUSHER_APP_CLUSTER) {
  watch(
    () => session.token,
    async (token, _, cleanup) => {
      if (!token) return
      let disposed = false
      let disconnect
      cleanup(() => {
        disposed = true
        disconnect?.()
      })
      const { subscribeInbox } = await import('./api/realtime')
      await session.restore()
      if (disposed || !session.user || session.user.status !== 'active') return
      disconnect = subscribeInbox(
        session.user.id,
        () => {
          if (!disposed) window.dispatchEvent(new Event('campuscare:inbox-changed'))
        },
        import.meta.env.VITE_PUSHER_APP_KEY,
        import.meta.env.VITE_PUSHER_APP_CLUSTER,
      )
    },
    { immediate: true },
  )
}
