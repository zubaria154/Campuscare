import { chromium } from 'playwright-core'
import assert from 'node:assert/strict'
const pin = process.env.CAMPUS_PIN
assert.match(pin, /^[A-Za-z0-9+/]{43}=$/)
const browser = await chromium.launch({
  channel: 'chrome',
  args: ['--ignore-certificate-errors-spki-list=' + pin],
})
const url = process.env.FRESH_DEMO ? 'https://127.0.0.1:8444' : 'https://127.0.0.1:8443'
const title = 'Reading light by the library entrance'
const action = (page, name) => page.getByRole('button', { name, exact: true }).click()
const see = (page, text) => page.getByText(text, { exact: true }).first().waitFor()
const start = (page) => page.evaluate(() => performance.timeOrigin)
// Only record approved UI regions with fictional data in the fresh installation.
const figures = []
async function capture(locator) {
  if (!process.env.FRESH_DEMO) return
  const png = await locator.screenshot({ animations: 'disabled' })
  figures.push('data:image/png;base64,' + png.toString('base64'))
}
async function login(role, width) {
  const page = await browser.newPage({ viewport: { width, height: 900 } })
  page.setDefaultTimeout(18000)
  page.on('pageerror', (error) => console.error(role, error.message))
  await page.goto(url)
  await page
    .locator('input[type=email]')
    .fill(
      role === 'student' && !process.env.FRESH_DEMO
        ? 'demo@example.org'
        : role + '@example.invalid',
    )
  await page
    .locator('input[type=password]')
    .fill(process.env['CYPRESS_' + role.toUpperCase() + '_PASSWORD'])
  await action(page, 'Sign in')
  await see(page, 'Live updates on')
  const link = (name) => page.getByRole('link', { name, exact: true })
  await link(role === 'student' ? 'My reports' : 'Work orders').waitFor()
  assert.equal(await link('Dashboard').count(), role === 'student' ? 0 : 1)
  for (const name of ['Administration', 'Student accounts', 'Service directory']) {
    assert.equal(await link(name).count(), role === 'admin' ? 1 : 0)
  }
  console.log('PASS: signed in, live connection and role navigation', role, width)
  return page
}
async function step(page, n) {
  await page
    .locator('.journey')
    .getByText('Step ' + n + ' of 6', { exact: true })
    .waitFor()
  const timeline = page.locator('ol li strong')
  await timeline.nth(n - 1).waitFor()
  assert.equal(await timeline.count(), n)
  assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true)
}
try {
  const admin = await login('admin', 1440)
  const tech = await login('staff', 768)
  const student = await login('student', 360)
  const pages = [admin, tech, student]
  const origins = await Promise.all(pages.map(start))
  for (const [name, value] of Object.entries({
    Title: title,
    Building: 'Library',
    Floor: '1',
    'Room or area': 'East entrance',
  })) {
    await student.getByLabel(name, { exact: true }).fill(value)
  }
  await student.getByLabel('Category').selectOption({ label: 'Electrical' })
  await student.getByLabel('Description').fill('The reading light switches off after a minute.')
  await capture(student.locator('.report-form'))
  await action(student, 'Submit report')
  await step(student, 1)
  await admin.getByRole('link', { name: title, exact: true }).click()
  await step(admin, 1)
  assert.equal(await tech.getByRole('link', { name: title }).count(), 0)
  await action(admin, 'Acknowledge report')
  await step(student, 2)
  await admin.getByLabel('Department').selectOption({ label: 'Electrical Services' })
  await admin.getByLabel('Technician').selectOption({ label: 'Demo Staff' })
  await capture(
    admin
      .locator('form')
      .filter({ has: admin.getByRole('button', { name: 'Assign technician', exact: true }) }),
  )
  await action(admin, 'Assign technician')
  await step(student, 3)
  await tech.getByRole('link', { name: title, exact: true }).click()
  await step(tech, 3)
  assert.equal(new Set(pages.map((p) => p.url())).size, 1)
  console.log('DEMO: same report submitted, acknowledged and delivered to assigned technician')
  const note = 'Store key in locker B'
  const draft = 'The library is open until six.'
  await student.getByLabel('Public comment').fill(draft)
  await tech.getByLabel('Internal status note (optional)').fill(note)
  await capture(
    tech
      .locator('form')
      .filter({ has: tech.getByRole('button', { name: 'Start repair', exact: true }) }),
  )
  await action(tech, 'Start repair')
  await step(student, 4)
  await step(admin, 4)
  await admin.getByText(note, { exact: false }).first().waitFor()
  await tech.getByLabel('Public comment').fill('The fitting has been replaced.')
  await action(tech, 'Post comment')
  await see(student, 'The fitting has been replaced.')
  assert.equal(await student.getByLabel('Public comment').inputValue(), draft)
  await action(student, 'Post comment')
  await see(tech, draft)
  console.log('DEMO: two-way comments and unsent draft preserved')
  await action(tech, 'Mark resolved')
  await step(student, 5)
  await step(admin, 5)
  await see(student, 'Your feedback')
  await action(admin, 'Close report')
  await Promise.all(pages.map((p) => step(p, 6)))
  assert.equal(await student.getByText(note, { exact: false }).count(), 0)
  await student.locator('label').filter({ hasText: '5 ★' }).click()
  const review = 'The entrance light is working again.'
  await student.getByLabel('Comment (optional)').fill(review)
  await capture(
    student
      .locator('form')
      .filter({ has: student.getByRole('button', { name: 'Submit feedback', exact: true }) }),
  )
  await action(student, 'Submit feedback')
  for (const p of pages) {
    await see(p, review)
    assert.deepEqual(
      (await p.locator('ol li strong').allTextContents()).map((s) => s.trim().toLowerCase()),
      ['submitted', 'acknowledged', 'assigned', 'in progress', 'resolved', 'closed'],
    )
  }
  assert.deepEqual(await Promise.all(pages.map(start)), origins)
  console.log('DEMO: six stages, private status note hidden and rating delivered without reload')
  await student.reload()
  await see(student, review)
  assert.equal(await student.getByRole('button', { name: 'Submit feedback' }).count(), 0)
  assert.equal(await student.getByText(note, { exact: false }).count(), 0)
  console.log('PASS: trio HTTPS and live assignment-to-feedback demonstration, rating persisted')
  const reportUrl = student.url()
  for (const page of pages) {
    await action(page, 'Sign out')
    await see(page, 'CampusCare sign in')
    await page.goto(reportUrl)
    await see(page, 'CampusCare sign in')
    await page
      .getByRole('button', { name: 'Sign in', exact: true })
      .and(page.locator(':enabled'))
      .waitFor()
    assert.equal(await page.getByText(review, { exact: true }).count(), 0)
    assert.equal(await page.locator('.journey').count(), 0)
    assert.equal(await page.getByText('Live updates on', { exact: true }).count(), 0)
  }
  if (process.env.FRESH_DEMO) {
    assert.equal(figures.length, 4)
    const guide = await browser.newPage()
    const steps = [
      [
        'Student',
        'Report a fault',
        'Select Report an issue. Enter the building, floor and room so the technician can find the fault. Choose a category and check the priority.',
        'Add a photo if needed. Select Submit report once, then use My reports to follow the status.',
      ],
      [
        'Administrator',
        'Assign the repair',
        'Open Work orders and select the report. Select Acknowledge report to unlock assignment. Choose a department before selecting a technician.',
        'Select Assign technician. The technician should see the job in Work orders. Check that the status changes to Assigned.',
      ],
      [
        'Maintenance staff',
        'Start and resolve the repair',
        'Open the assigned job in Work orders. The internal status note is visible to staff and administrators. Put information intended for students in a public comment.',
        'Select Start repair. When the work is complete, choose Mark resolved. The administrator can then select Close report.',
      ],
      [
        'Student',
        'Rate the result',
        'Open the resolved or closed issue under My reports. Choose one to five stars and optionally explain what worked or what still needs attention.',
        'Select Submit feedback once. Reopen the issue to check your saved rating. Only one review can be submitted for each report.',
      ],
    ]
    await guide.setContent(`<html lang="en"><title>CampusCare | A repair in four steps</title><style>
    @page{size:A4;margin:0}*{box-sizing:border-box}body{margin:0;color:#143441;font:16px/1.55 Arial,sans-serif}
    article{height:296mm;padding:16mm;break-after:page;display:flex;flex-direction:column}
    article:last-child{break-after:auto}header,footer{display:flex;justify-content:space-between;color:#126455;font:bold 13px Arial;letter-spacing:1px}
    header{border-top:5px solid #137667;padding-top:15px}h1{font-size:32px;margin:22px 0 0}p{margin:10px 0 18px}
    figure{margin:0;background:#eef5f4;border:1px solid #d3e3df;display:grid;place-items:center;flex:1;padding:12px;border-radius:12px}
    img{max-width:144mm;max-height:151mm;object-fit:contain}aside{border-left:4px solid #13826a;padding:4px 16px;margin:22px 0}
    footer{border-top:1px solid #d3e3df;padding-top:12px;font-size:11px;letter-spacing:.3px}</style>
    ${steps
      .map(
        (
          [role, title, intro, next],
          i,
        ) => `<article><header><span>CAMPUSCARE / USER GUIDE</span><span>${role.toUpperCase()}</span></header>
    <h1>${i + 1}. ${title}</h1><p>${intro}</p><figure><img src="${figures[i]}" alt="${title} form"></figure>
    <aside>${next}</aside><footer><span>Automated browser capture · Fictional test data</span><span>0${i + 1} / 04</span></footer></article>`,
      )
      .join('')}</html>`)
    await guide.evaluate(() => Promise.all([...document.images].map((image) => image.decode())))
    await guide.pdf({
      path: 'CampusCare-Illustrated-Guide.pdf',
      printBackground: true,
      preferCSSPageSize: true,
    })
    await guide.close()
    console.log('PASS: illustrated guide with four authenticated form captures')
  }
  console.log('PASS: all three signed out and reopening the report requires sign-in')
} finally {
  await browser.close()
}
