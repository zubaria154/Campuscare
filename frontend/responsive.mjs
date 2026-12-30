import { chromium, firefox } from 'playwright-core'
import assert from 'node:assert/strict'

const sizes = [
  [360, 800],
  [768, 1024],
  [1440, 900],
]
for (const channel of ['chrome', 'firefox', 'msedge']) {
  const browser =
    channel === 'firefox' ? await firefox.launch() : await chromium.launch({ channel })
  try {
    const page = await browser.newPage()
    page.setDefaultTimeout(15000)
    await page.goto('http://127.0.0.1:8080')
    await page.addScriptTag({ path: 'node_modules/axe-core/axe.min.js' })
    async function check(screen) {
      for (const [width, height] of sizes) {
        await page.setViewportSize({ width, height })
        const overflow = await page.evaluate(
          () => document.documentElement.scrollWidth - innerWidth,
        )
        assert.ok(overflow <= 0, screen + ' overflow ' + overflow + ' at ' + width)
        if (channel === 'chrome') {
          const issues = await page.evaluate(async () =>
            (
              await window.axe.run(document, {
                runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] },
              })
            ).violations.map((v) => [v.id, v.nodes.map((n) => n.target)]),
          )
          assert.deepEqual(issues, [])
        }
        console.log('PASS:', channel, browser.version(), screen, width, height)
      }
    }
    await page.locator('.signin button:first-of-type:enabled').waitFor()
    await check('Login')
    await page.keyboard.press('Tab')
    await page.locator('.skip:focus').waitFor()
    await page.keyboard.press('Enter')
    await page.locator('main:focus').waitFor()
    await page.keyboard.press('Tab')
    await page.locator('input[type=email]:focus').fill('demo@example.org')
    await page.keyboard.press('Tab')
    await page.locator('input[type=password]:focus').fill(process.env.CYPRESS_STUDENT_PASSWORD)
    await page.keyboard.press('Enter')
    await page.locator('.report-form button:enabled').first().waitFor()
    await check('Report')
    await page.locator('a[href="/issues"]').click()
    await page.locator('section[aria-label="Search results"]').waitFor()
    await check('History')
  } finally {
    await browser.close()
  }
}
