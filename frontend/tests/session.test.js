import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../src/api/client'
import { guard, safeRedirect } from '../src/router'
import { useSessionStore } from '../src/stores/session'

const KEY = 'campuscare.session'
const student = { id: 1, name: 'Demo', role: 'student' }
const later = new Date(Date.now() + 3600000).toISOString()
const save = (expiresAt = later) =>
  sessionStorage.setItem(KEY, JSON.stringify({ token: 'abc', expiresAt }))

beforeEach(() => {
  sessionStorage.clear()
  localStorage.clear()
  setActivePinia(createPinia())
})

describe('session store', () => {
  it('keeps the token in the tab unless Remember me is chosen', async () => {
    vi.spyOn(api, 'post').mockResolvedValue({
      data: { user: student, token: 'abc', expires_at: later },
    })
    const session = useSessionStore()
    await session.signIn({ email: 'a@b.c', password: 'x', remember: false })
    expect(sessionStorage.getItem(KEY)).toContain('abc')
    expect(localStorage.getItem(KEY)).toBeNull()

    await session.signIn({ email: 'a@b.c', password: 'x', remember: true })
    expect(localStorage.getItem(KEY)).toContain('abc')
    expect(sessionStorage.getItem(KEY)).toBeNull()
  })

  it('restores a saved token once and drops an expired one', async () => {
    const get = vi.spyOn(api, 'get').mockResolvedValue({ data: student })
    save()
    const session = useSessionStore()
    await Promise.all([session.restore(), session.restore()])
    expect(get).toHaveBeenCalledTimes(1)
    expect(session.user).toEqual(student)

    setActivePinia(createPinia())
    save(new Date(Date.now() - 1000).toISOString())
    await useSessionStore().restore()
    expect(get).toHaveBeenCalledTimes(1)
    expect(sessionStorage.getItem(KEY)).toBeNull()
  })

  it('clears a refused token but keeps it when the server is unavailable', async () => {
    const get = vi.spyOn(api, 'get').mockRejectedValue({ response: { status: 401 } })
    save()
    await useSessionStore().restore()
    expect(sessionStorage.getItem(KEY)).toBeNull()

    setActivePinia(createPinia())
    get.mockRejectedValue(new Error('Network Error'))
    save()
    const session = useSessionStore()
    await session.restore()
    expect(session.unreachable).toBe(true)
    expect(sessionStorage.getItem(KEY)).toContain('abc')
  })

  it('signs out on this device even if the request fails', async () => {
    vi.spyOn(api, 'post').mockRejectedValue(new Error('Network Error'))
    save()
    const session = useSessionStore()
    session.user = student
    await session.signOut()
    expect(session.signedIn).toBe(false)
    expect(sessionStorage.getItem(KEY)).toBeNull()
  })
})

describe('route guard', () => {
  const to = (meta, fullPath = '/reports/4', query = {}) => ({ meta, fullPath, query })

  it('asks for sign-in and remembers the requested page', async () => {
    expect(await guard(to({}))).toEqual({ name: 'sign-in', query: { redirect: '/reports/4' } })
    expect(await guard(to({ guest: true }))).toBe(true)
    expect(await guard(to({ open: true }))).toBe(true)
  })

  it('limits a page to its roles', async () => {
    useSessionStore().user = student
    expect(await guard(to({ roles: ['student'] }))).toBe(true)
    expect(await guard(to({ roles: ['admin'] }))).toMatchObject({ name: 'no-access' })
    expect(await guard(to({ guest: true }, '/sign-in', { redirect: '/reports/4' }))).toBe(
      '/reports/4',
    )
  })

  it.each(['//evil.example', '/\\evil.example', 'https://evil.example', undefined, ['/a']])(
    'refuses to redirect to %s',
    (target) => expect(safeRedirect(target)).toBe('/'),
  )
})
