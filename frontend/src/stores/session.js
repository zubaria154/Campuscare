import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { api } from '../api/client'

const KEY = 'campuscare.session'

function readSaved() {
  for (const storage of [sessionStorage, localStorage]) {
    try {
      const saved = JSON.parse(storage.getItem(KEY))
      if (saved?.token && new Date(saved.expiresAt) > new Date()) return saved
    } catch {
      // Treat unreadable data as signed out.
    }
    storage.removeItem(KEY)
  }
  return null
}

export const useSessionStore = defineStore('session', () => {
  const user = ref(null)
  const token = ref(null)
  const unreachable = ref(false)
  const signedIn = computed(() => Boolean(user.value))
  let restoring = null

  function clear() {
    user.value = null
    token.value = null
    sessionStorage.removeItem(KEY)
    localStorage.removeItem(KEY)
  }

  /** Checks a saved token with the API. Runs once per page load. */
  function restore() {
    restoring ??= (async () => {
      const saved = readSaved()
      if (!saved) return
      token.value = saved.token
      try {
        user.value = (await api.get('/auth/me')).data
      } catch (error) {
        // Only a refusal ends the session. Keep the token if the server is just unavailable.
        if ([401, 403].includes(error.response?.status)) clear()
        else unreachable.value = true
      }
    })()
    return restoring
  }

  async function signIn({ email, password, remember }) {
    const { data } = await api.post('/auth/login', { email, password, remember })
    clear()
    token.value = data.token
    user.value = data.user
    // Without "Remember me", the token goes away with the browser tab.
    const storage = remember ? localStorage : sessionStorage
    storage.setItem(KEY, JSON.stringify({ token: data.token, expiresAt: data.expires_at }))
  }

  /** New accounts wait for approval, so registering does not sign the student in. */
  async function register(form) {
    await api.post('/auth/register', form)
  }

  async function signOut() {
    try {
      await api.post('/auth/logout')
    } catch {
      // Sign out on this device even if the server cannot be reached.
    }
    clear()
  }

  return { user, token, unreachable, signedIn, restore, signIn, register, signOut, clear }
})
