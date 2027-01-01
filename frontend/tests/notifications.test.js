import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { api } from '../src/api/client'
import { useInboxChange } from '../src/composables/useInboxChange'
import { useInboxUpdates } from '../src/composables/useInboxUpdates'
import { useNotificationStore } from '../src/stores/notifications'
import { useSessionStore } from '../src/stores/session'
import { notificationTitle } from '../src/utils/notifications'
import NotificationsView from '../src/views/NotificationsView.vue'

const note = (id, more = {}) => ({
  id: `n${id}`,
  type: 'issue.status',
  data: { issue_id: 7, status: 'resolved' },
  created_at: `2027-01-01T09:0${id}:00Z`,
  read_at: null,
  ...more,
})
const reply = (items, unread = items.length, more = false) => ({
  data: { data: items, unread_count: unread, has_more: more },
})
// Runs a composable inside a component, as the app does.
const host = (use) => mount(defineComponent({ setup: () => (use(), () => h('p')) }))
let inbox

beforeEach(() => {
  setActivePinia(createPinia())
  useSessionStore().user = { id: 1, role: 'student' }
  inbox = useNotificationStore()
})
afterEach(() => vi.useRealTimers())

describe('notification store', () => {
  it('adds new items on top and keeps older pages that are already loaded', async () => {
    const get = vi.spyOn(api, 'get').mockResolvedValueOnce(reply([note(3)], 2, true))
    await inbox.refresh()
    get.mockResolvedValueOnce(reply([note(3), note(2)], 2, false))
    await inbox.loadMore()
    get.mockResolvedValueOnce(reply([note(4)], 3, true))
    await inbox.refresh()
    expect(inbox.items.map(({ id }) => id)).toEqual(['n4', 'n3', 'n2'])
    expect(inbox.unread).toBe(3)
    expect(inbox.hasMore).toBe(false)
  })

  it('joins calls made during a request into one follow-up', async () => {
    const get = vi.spyOn(api, 'get').mockResolvedValue(reply([note(1)]))
    await Promise.all([inbox.refresh(), inbox.refresh(), inbox.refresh()])
    expect(get).toHaveBeenCalledTimes(2)
  })

  it('ignores a late reply after the account changes', async () => {
    let finish
    vi.spyOn(api, 'get').mockReturnValue(new Promise((resolve) => (finish = resolve)))
    const pending = inbox.refresh()
    inbox.reset()
    finish(reply([note(1)]))
    await pending
    expect(inbox.items).toEqual([])
    expect(inbox.unread).toBe(0)
  })

  it('marks an item as read once', async () => {
    vi.spyOn(api, 'get').mockResolvedValue(reply([note(1)]))
    const patch = vi.spyOn(api, 'patch').mockResolvedValue({})
    await inbox.refresh()
    await inbox.markRead(inbox.items[0])
    await inbox.markRead(inbox.items[0])
    expect(patch).toHaveBeenCalledExactlyOnceWith('/notifications/n1/read')
    expect(inbox.unread).toBe(0)
  })
})

describe('inbox updates', () => {
  it('refreshes on sign-in, after a burst of hints and every minute, then stops', async () => {
    vi.useFakeTimers()
    const get = vi.spyOn(api, 'get').mockResolvedValue(reply([]))
    const wrapper = host(useInboxUpdates)
    await flushPromises()
    expect(get).toHaveBeenCalledTimes(1)
    for (let i = 0; i < 3; i++) window.dispatchEvent(new Event('campuscare:inbox-changed'))
    await vi.advanceTimersByTimeAsync(400)
    expect(get).toHaveBeenCalledTimes(2)
    await vi.advanceTimersByTimeAsync(60_000)
    expect(get).toHaveBeenCalledTimes(3)
    useSessionStore().user = null
    await vi.advanceTimersByTimeAsync(120_000)
    expect(get).toHaveBeenCalledTimes(3)
    wrapper.unmount()
  })
})

it('reports the first notification of an empty inbox, but not the first load', async () => {
  const any = vi.fn()
  const other = vi.fn()
  const wrapper = host(() => {
    useInboxChange(any)
    useInboxChange(other, 99)
  })
  const get = vi.spyOn(api, 'get').mockResolvedValueOnce(reply([]))
  await inbox.refresh()
  await flushPromises()
  expect(any).not.toHaveBeenCalled()
  get.mockResolvedValueOnce(reply([note(1)]))
  await inbox.refresh()
  await flushPromises()
  expect(any).toHaveBeenCalledTimes(1)
  expect(other).not.toHaveBeenCalled()
  wrapper.unmount()
})

describe('notifications page', () => {
  const open = async () => {
    const wrapper = mount(NotificationsView, {
      attachTo: document.body,
      global: { stubs: { RouterLink: RouterLinkStub } },
    })
    await flushPromises()
    return wrapper
  }

  it('lists items and marks one as read', async () => {
    vi.spyOn(api, 'get').mockResolvedValue(reply([note(2), note(1, { read_at: 'x' })], 1))
    vi.spyOn(api, 'patch').mockResolvedValue({})
    const wrapper = await open()
    expect(wrapper.text()).toContain('Report resolved')
    expect(wrapper.get('[role=status]').text()).toBe('1 unread')
    await wrapper.get('li button').trigger('click')
    await flushPromises()
    expect(wrapper.get('[role=status]').text()).toBe('0 unread')
    wrapper.unmount()
  })

  it('offers a retry when the inbox cannot load', async () => {
    const get = vi.spyOn(api, 'get').mockRejectedValueOnce(new Error('Network Error'))
    const wrapper = await open()
    expect(wrapper.get('[role=alert]').text()).toContain('connection')
    get.mockResolvedValue(reply([]))
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('No notifications yet')
    wrapper.unmount()
  })
})

it('names each kind of notification, including unknown ones', () => {
  expect(notificationTitle(note(1))).toBe('Report resolved')
  expect(notificationTitle(note(1, { type: 'issue.comment' }))).toBe('New comment')
  expect(notificationTitle(note(1, { type: 'something.new' }))).toBe('Report updated')
})
