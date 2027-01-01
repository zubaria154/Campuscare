import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { api } from './client'

export function subscribeInbox(userId, refresh, key, cluster) {
  const echo = new Echo({
    broadcaster: 'pusher',
    Pusher,
    key,
    cluster,
    forceTLS: true,
    authorizer: (channel) => ({
      authorize(socketId, callback) {
        api.post('/broadcasting/auth', { socket_id: socketId, channel_name: channel.name }).then(
          ({ data }) => callback(null, data),
          (error) => callback(error, null),
        )
      },
    }),
  })
  echo
    .private('users.' + userId)
    .subscribed(refresh)
    .listen('.inbox.changed', refresh)
  return () => echo.disconnect()
}
