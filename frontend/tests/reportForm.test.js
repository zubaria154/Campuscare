import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { api } from '../src/api/client'
import { useReportDraftStore } from '../src/stores/reportDraft'
import { useSessionStore } from '../src/stores/session'
import { fitWithin, preparePhoto } from '../src/utils/photo'
import { emptyReport, validateReport } from '../src/utils/reportForm'
import ReportFormView from '../src/views/ReportFormView.vue'

const categories = [
  { id: 1, name: 'Electrical', default_priority: 'low' },
  { id: 2, name: 'Safety', default_priority: 'high' },
]
const page = { template: '<p />' }
let wrapper, router, draft

async function open() {
  wrapper?.unmount()
  router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/reports', name: 'reports', component: page },
      { path: '/reports/new', name: 'report-new', component: page },
      { path: '/reports/:id', name: 'report', component: page },
    ],
  })
  await router.push('/reports/new')
  wrapper = mount(ReportFormView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
}
const field = (label) => {
  const id = wrapper
    .findAll('label')
    .find((item) => item.text() === label)
    .attributes('for')
  return wrapper.get(`[id="${id}"]`)
}
async function fill() {
  await field('Issue title').setValue(' Tap leaks ')
  await field('Description').setValue('Since Monday.')
  await field('Category').setValue(1)
  await field('Building').setValue('Library')
  await field('Floor').setValue('2')
  await field('Room or area').setValue('Study area')
}
const submit = async () => {
  await wrapper.get('form').trigger('submit')
  await flushPromises()
}

beforeEach(async () => {
  setActivePinia(createPinia())
  useSessionStore().user = { id: 7, role: 'student' }
  draft = useReportDraftStore()
  vi.spyOn(api, 'get').mockResolvedValue({ data: categories })
  URL.createObjectURL = vi.fn(() => 'blob:test')
  URL.revokeObjectURL = vi.fn()
  await open()
})

describe('report form', () => {
  it('marks each missing field, focuses the first and sends nothing', async () => {
    const post = vi.spyOn(api, 'post')
    await field('Issue title').setValue('   ')
    await submit()
    expect(post).not.toHaveBeenCalled()
    expect(wrapper.findAll('[aria-invalid=true]')).toHaveLength(6)
    const title = field('Issue title')
    expect(document.activeElement).toBe(title.element)
    expect(wrapper.get(`[id="${title.attributes('aria-describedby')}"]`).text()).toMatch(/title/)
  })

  it('sends trimmed values and the photo, then opens the new report', async () => {
    const post = vi.spyOn(api, 'post').mockResolvedValue({ data: { id: 42 } })
    await fill()
    draft.setPhoto(new Blob(['x'], { type: 'image/jpeg' }), 'tap.jpg')
    await submit()
    const [url, body] = post.mock.calls[0]
    expect(url).toBe('/issues')
    expect(Object.fromEntries(body)).toMatchObject({ title: 'Tap leaks', category_id: '1' })
    expect(body.get('photo').name).toBe('photo.jpg')
    expect(router.currentRoute.value.path).toBe('/reports/42')
    expect(draft.form.title).toBe('')
  })

  it('shows a server error beside its field and keeps the text', async () => {
    vi.spyOn(api, 'post').mockRejectedValue({
      response: { status: 422, data: { errors: { location_floor: ['Unknown floor.'] } } },
    })
    await fill()
    await submit()
    expect(wrapper.text()).toContain('Unknown floor.')
    expect(document.activeElement).toBe(field('Floor').element)
    expect(field('Issue title').element.value).toBe(' Tap leaks ')
  })

  it('warns about a possible duplicate when the connection drops', async () => {
    vi.spyOn(api, 'post').mockRejectedValue(new Error('Network Error'))
    await fill()
    await submit()
    const alert = wrapper.get('[role=alert]')
    expect(alert.text()).toContain('Check My reports')
    expect(document.activeElement).toBe(alert.element)
  })

  it('uses the category priority only until the student chooses one', async () => {
    await field('Category').setValue(2)
    expect(field('Priority').element.value).toBe('high')
    await field('Priority').setValue('medium')
    await field('Category').setValue(1)
    expect(field('Priority').element.value).toBe('medium')
  })

  it('keeps a draft for its owner and clears it for another account', async () => {
    await fill()
    await open()
    expect(field('Building').element.value).toBe('Library')
    useSessionStore().user = { id: 8, role: 'student' }
    await open()
    expect(field('Building').element.value).toBe('')
  })
})

describe('report rules', () => {
  it('limits the title length', () => {
    const form = { ...emptyReport(), title: 'x'.repeat(101) }
    expect(validateReport(form).title).toBe('Use 100 characters or fewer.')
  })
})

describe('photo', () => {
  it('scales the longest edge down and never up', () => {
    expect(fitWithin(4000, 3000, 1600)).toEqual([1600, 1200])
    expect(fitWithin(300, 200, 1600)).toEqual([300, 200])
    expect(fitWithin(9000, 1, 900)).toEqual([900, 1])
  })

  it('refuses other file types', async () => {
    const file = new File(['%PDF'], 'form.pdf', { type: 'application/pdf' })
    await expect(preparePhoto(file)).rejects.toThrow(/JPEG, PNG or WebP/)
  })
})
