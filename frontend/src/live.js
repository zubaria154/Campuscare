import { ref } from 'vue'
import { io } from 'socket.io-client'
import { api } from './session'

export const connected = ref(false),
  revision = ref(0),
  unread = ref(0)
export function startLive(account) {
  let stopped = false,
    socket,
    timer,
    flush,
    attempt = 0,
    sequence = 0
  async function count() {
    const turn = ++sequence
    try {
      const r = await api.get('/api/v1/notifications')
      if (!stopped && turn === sequence) unread.value = r.data.unread
    } catch {
      /* Opening the inbox retries the request. */
    }
  }
  function change() {
    if (stopped) return
    clearTimeout(flush)
    flush = setTimeout(() => {
      revision.value++
      count()
    }, 150)
  }
  function retry() {
    if (stopped) return
    connected.value = false
    clearTimeout(timer)
    timer = setTimeout(connect, Math.min(30000, 1000 * 2 ** Math.min(5, attempt++)))
  }
  async function connect() {
    if (stopped) return
    try {
      const { data } = await api.post('/api/v1/live-ticket')
      if (stopped) return
      if (data.user_id !== account) return
      socket = io({
        auth: { ticket: data.ticket },
        transports: ['websocket'],
        forceNew: true,
        reconnection: false,
        timeout: 8000,
      })
      socket.on('connect', () => {
        connected.value = true
        attempt = 0
        change()
      })
      socket.on('changed', change)
      socket.on('disconnect', retry)
      socket.on('connect_error', () => {
        socket.disconnect()
        retry()
      })
    } catch (e) {
      if (![401, 403].includes(e.response?.status)) retry()
    }
  }
  count()
  connect()
  return () => {
    stopped = true
    clearTimeout(timer)
    clearTimeout(flush)
    socket?.removeAllListeners()
    socket?.disconnect()
    connected.value = false
    unread.value = 0
  }
}
