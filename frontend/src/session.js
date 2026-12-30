import axios from 'axios'
import { defineStore } from 'pinia'

export const api = axios.create({ headers: { Accept: 'application/json' }, timeout: 15000 })
export const useSession = defineStore('session', {
  state: () => ({ user: null }),
  actions: {
    async load() {
      this.user = (await api.get('/api/v1/me')).data
    },
    async login(form) {
      await api.get('/sanctum/csrf-cookie')
      await api.post('/api/v1/login', form)
      await this.load()
    },
    async logout() {
      await api.post('/api/v1/logout')
      this.user = null
    },
  },
})
