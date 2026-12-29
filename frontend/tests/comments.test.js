import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../src/api/client'
import CommentThread from '../src/components/CommentThread.vue'
import { useComments } from '../src/composables/useComments'
import { useSessionStore } from '../src/stores/session'
import { buildThreads } from '../src/utils/comments'

const comment = (id, more = {}) => ({
  id,
  user_id: 2,
  body: `Comment ${id}`,
  created_at: '2026-12-29T09:00:00Z',
  author: { id: 2, name: 'Jamie Chen', role: 'staff' },
  is_internal: false,
  parent_id: null,
  ...more,
})
const page = (data, last = 1) => ({ data: { data, meta: { last_page: last } } })

beforeEach(() => {
  setActivePinia(createPinia())
  useSessionStore().user = { id: 1, name: 'Alex', role: 'student' }
})

describe('buildThreads', () => {
  it('keeps replies to replies in the thread, and shows a reply whose parent is hidden', () => {
    const threads = buildThreads([
      comment(3, { parent_id: 2 }),
      comment(1),
      comment(2, { parent_id: 1 }),
      comment(4, { parent_id: 99 }),
    ])
    expect(threads.map(({ root, replies }) => [root.id, replies.map(({ id }) => id)])).toEqual([
      [1, [2, 3]],
      [4, []],
    ])
  })
})

describe('useComments', () => {
  it('reads every page and separates internal notes', async () => {
    const get = vi
      .spyOn(api, 'get')
      .mockResolvedValueOnce(page([comment(1)], 2))
      .mockResolvedValueOnce(page([comment(2, { is_internal: true })], 2))
    const comments = useComments(7)
    await comments.load()
    expect(get).toHaveBeenCalledTimes(2)
    expect(get).toHaveBeenLastCalledWith('/issues/7/comments', { params: { page: 2 } })
    expect(comments.publicThreads.value.map(({ root }) => root.id)).toEqual([1])
    expect(comments.internalThreads.value.map(({ root }) => root.id)).toEqual([2])
    expect(comments.loaded.value).toBe(true)
  })

  it('reports a failed load and recovers without duplicates', async () => {
    vi.spyOn(api, 'get')
      .mockResolvedValueOnce(page([comment(1)], 2))
      .mockRejectedValueOnce(new Error('Network Error'))
      .mockResolvedValueOnce(page([comment(1)]))
    const comments = useComments(7)
    await comments.load()
    expect(comments.loaded.value).toBe(false)
    expect(comments.loadError.value).toMatch(/connection/)
    await comments.load()
    expect(comments.loadError.value).toBe('')
    expect(comments.publicThreads.value).toHaveLength(1)
  })

  it('sends the visibility and the parent of a reply', async () => {
    const send = vi.spyOn(api, 'post').mockResolvedValue({ data: comment(5) })
    const comments = useComments(7)
    await comments.post({ body: 'Hi', internal: true, parentId: 4 })
    expect(send).toHaveBeenCalledWith('/issues/7/comments', {
      body: 'Hi',
      is_internal: true,
      parent_id: 4,
    })
    expect(comments.publicThreads.value).toHaveLength(1)
  })
})

describe('CommentThread', () => {
  const open = (props) =>
    mount(CommentThread, {
      attachTo: document.body,
      props: { threads: buildThreads([comment(1)]), post: vi.fn(), ...props },
    })

  it('replies to a thread, then closes the form', async () => {
    const post = vi.fn().mockResolvedValue(comment(2, { parent_id: 1 }))
    const view = open({ post })
    await view.get('[data-reply="1"]').trigger('click')
    const form = view.get('li form')
    expect(form.get('label').text()).toBe('Reply to Jamie Chen')
    expect(document.activeElement).toBe(form.get('textarea').element)
    await form.get('textarea').setValue('  Thanks  ')
    await form.trigger('submit')
    await flushPromises()
    expect(post).toHaveBeenCalledWith({ body: 'Thanks', internal: false, parentId: 1 })
    expect(view.find('li form').exists()).toBe(false)
    view.unmount()
  })

  it('does not send an empty comment', async () => {
    const post = vi.fn()
    const view = open({ post })
    await view.get('form').trigger('submit')
    expect(post).not.toHaveBeenCalled()
    expect(view.get('textarea').attributes('aria-invalid')).toBe('true')
    view.unmount()
  })

  it('keeps the text when sending fails', async () => {
    const view = open({ post: vi.fn().mockRejectedValue({ response: { status: 429 } }) })
    await view.get('textarea').setValue('Still broken')
    await view.get('form').trigger('submit')
    await flushPromises()
    expect(view.get('textarea').element.value).toBe('Still broken')
    expect(view.get('[role=alert]').text()).toMatch(/Wait a minute/)
    view.unmount()
  })

  it('shows markup in a comment as plain text', () => {
    const view = open({ threads: buildThreads([comment(1, { body: '<img src=x>' })]) })
    expect(view.find('img').exists()).toBe(false)
    expect(view.text()).toContain('<img src=x>')
    view.unmount()
  })
})
