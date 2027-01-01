import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../src/api/client'
import ResolutionRating from '../src/components/ResolutionRating.vue'

let wrapper
const submit = async () => {
  await wrapper.get('form').trigger('submit')
  await flushPromises()
}

beforeEach(() => {
  wrapper?.unmount()
  wrapper = mount(ResolutionRating, { props: { issueId: 7 }, attachTo: document.body })
})

describe('resolution rating', () => {
  it('needs a rating before sending', async () => {
    const post = vi.spyOn(api, 'post')
    await submit()
    expect(post).not.toHaveBeenCalled()
    expect(wrapper.get('[role=alert]').text()).toContain('Choose a rating')
    expect(document.activeElement.type).toBe('radio')
  })

  it('sends a whole number and an optional comment', async () => {
    const saved = { rating: 4, comment: null }
    const post = vi.spyOn(api, 'post').mockResolvedValue({ data: { data: saved } })
    await wrapper.findAll('input')[3].setValue()
    await submit()
    expect(post).toHaveBeenCalledWith('/issues/7/feedback', saved)
    expect(wrapper.emitted('rated')).toEqual([[saved]])
  })

  it('asks for the latest report when it was already rated', async () => {
    vi.spyOn(api, 'post').mockRejectedValue({
      response: { status: 409, data: { message: 'You have already rated this issue.' } },
    })
    await wrapper.findAll('input')[0].setValue()
    await submit()
    expect(wrapper.text()).toContain('already rated')
    expect(wrapper.emitted('stale')).toHaveLength(1)
  })

  it('shows a saved rating instead of the form', async () => {
    await wrapper.setProps({ review: { rating: 5, comment: 'Works again.' } })
    expect(wrapper.find('form').exists()).toBe(false)
    expect(wrapper.text()).toContain('5 out of 5')
  })
})
