import { createPinia } from 'pinia'
import { createApp } from 'vue'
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
