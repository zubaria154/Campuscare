import { expect, it, vi } from 'vitest'
import { subscribeInbox } from './realtime'
import { api } from './client'

const client = vi.hoisted(() => ({
  private: vi.fn().mockReturnThis(),
  subscribed: vi.fn().mockReturnThis(),
  listen: vi.fn().mockReturnThis(),
  disconnect: vi.fn(),
}))
vi.mock('laravel-echo', () => ({
  default: class {
    constructor(options) {
      client.options = options
      return client
    }
  },
}))
it('authorizes the personal channel and cleans up on logout', async () => {
  const refresh = vi.fn()
  const stop = subscribeInbox(12, refresh, 'public-key', 'mt1')
  expect(client.private).toHaveBeenCalledWith('users.12')
  expect(client.subscribed).toHaveBeenCalledWith(refresh)
  expect(client.listen).toHaveBeenCalledWith('.inbox.changed', refresh)
  const post = vi.spyOn(api, 'post').mockResolvedValue({ data: { auth: 'signed' } })
  const callback = vi.fn()
  client.options.authorizer({ name: 'private-users.12' }).authorize('1.2', callback)
  await Promise.resolve()
  expect(post).toHaveBeenCalledWith('/broadcasting/auth', {
    socket_id: '1.2',
    channel_name: 'private-users.12',
  })
  expect(callback).toHaveBeenCalledWith(null, { auth: 'signed' })
  stop()
  expect(client.disconnect).toHaveBeenCalledOnce()
})
