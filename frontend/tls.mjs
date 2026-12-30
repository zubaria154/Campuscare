import { chromium } from 'playwright-core'
import assert from 'node:assert/strict'
const pin = process.env.CAMPUS_PIN
assert.match(pin, /^[A-Za-z0-9+/]{43}=$/)
const browser = await chromium.launch({
  channel: 'chrome',
  args: ['--ignore-certificate-errors-spki-list=' + pin],
})
try {
  const page = await browser.newPage()
  page.setDefaultTimeout(15000)
  let encrypted = false
  page.on('websocket', (ws) => {
    if (ws.url().startsWith('wss://127.0.0.1:8443/socket.io/')) encrypted = true
  })
  await page.goto('https://127.0.0.1:8443')
  await page.locator('input[type=email]').fill('demo@example.org')
  await page.locator('input[type=password]').fill(process.env.CYPRESS_STUDENT_PASSWORD)
  await page.getByRole('button', { name: 'Sign in', exact: true }).click()
  await page.getByText('Live updates on', { exact: true }).waitFor()
  assert.ok(encrypted)
  const cookies = await page.context().cookies()
  assert.ok(
    cookies.some(
      (c) => c.name.endsWith('_session') && c.secure && c.httpOnly && c.sameSite === 'Lax',
    ),
  )
  assert.ok(cookies.some((c) => c.name === 'XSRF-TOKEN' && c.secure))
  await page.getByRole('button', { name: 'Sign out' }).click()
  await page.locator('input[type=email]').waitFor()
  const afterLogout = await page.evaluate(async () => {
    const res = await fetch('/api/v1/me', { headers: { Accept: 'application/json' } })
    return res.status
  })
  assert.equal(afterLogout, 401)
  console.log('PASS: signed-out browser can no longer fetch its account')
  console.log('PASS: staging HTTPS login, secure cookies, WSS and logout')
  const address = 'https://127.0.0.1:8443'
  async function signIn(email, secret) {
    const tab = await browser.newPage()
    tab.setDefaultTimeout(15000)
    const response = await tab.goto(address)
    assert.match(response.headers()['content-security-policy'], /frame-ancestors 'none'/)
    assert.equal(response.headers()['x-content-type-options'], 'nosniff')
    await tab.locator('input[type=email]').fill(email)
    await tab.locator('input[type=password]').fill(secret)
    await tab.getByRole('button', { name: 'Sign in', exact: true }).click()
    await tab.getByText('Live updates on', { exact: true }).waitFor()
    return tab
  }
  const admin = await signIn('admin@example.invalid', process.env.CYPRESS_ADMIN_PASSWORD)
  const student = await signIn('demo@example.org', process.env.CYPRESS_STUDENT_PASSWORD)
  const id = await student.evaluate(async () => {
    const res = await fetch('/api/v1/me', { headers: { Accept: 'application/json' } })
    if (!res.ok || !res.headers.get('cache-control')?.includes('no-store'))
      throw Error('Private cache policy missing')
    return (await res.json()).id
  })
  const missingToken = await student.evaluate(
    async () =>
      (await fetch('/api/v1/logout', { method: 'POST', headers: { Accept: 'application/json' } }))
        .status,
  )
  assert.equal(missingToken, 419)
  const samples = await admin.evaluate(async () => {
    const times = []
    for (let i = 0; i < 20; i++) {
      const start = performance.now()
      const res = await fetch('/api/v1/dashboard', { headers: { Accept: 'application/json' } })
      if (!res.ok || !(await res.json()).total) throw Error('Dashboard missing')
      times.push(performance.now() - start)
    }
    return times.sort((a, b) => a - b)
  })
  console.log(
    'METRIC: TLS dashboard n=20 median ms',
    ((samples[9] + samples[10]) / 2).toFixed(1),
    'p95 ms',
    samples[18].toFixed(1),
  )
  for (const action of ['disable', 'restore']) {
    const result = await admin.evaluate(
      async ({ id, action }) => {
        const token = document.cookie
          .split('; ')
          .find((c) => c.startsWith('XSRF-TOKEN='))
          .slice(11)
        return (
          await fetch('/api/v1/students/' + id, {
            method: 'PATCH',
            headers: {
              Accept: 'application/json',
              'Content-Type': 'application/json',
              'X-XSRF-TOKEN': decodeURIComponent(token),
            },
            body: JSON.stringify({ action }),
          })
        ).status
      },
      { id, action },
    )
    assert.equal(result, 204)
  }
  const me = () =>
    student.evaluate(
      async () => (await fetch('/api/v1/me', { headers: { Accept: 'application/json' } })).status,
    )
  assert.equal(await me(), 403)
  assert.equal(await me(), 401)
  await signIn('demo@example.org', process.env.CYPRESS_STUDENT_PASSWORD)
  console.log('PASS: CSRF, private cache policy, old session revoked after restore, fresh sign-in')
} finally {
  await browser.close()
}
