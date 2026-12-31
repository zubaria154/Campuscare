// Exercise Swagger UI through the browser, with all network requests confined to this demo.
const assert = require('node:assert/strict');
const {chromium} = require('playwright-core');

async function smoke() {
  const base = 'http://127.0.0.1:8184';
  const browser = await chromium.launch({channel: 'chrome', headless: true});
  try {
    const page = await browser.newPage();
    page.setDefaultTimeout(15000);
    await page.route('**/*', route => route.request().url().startsWith(base + '/')
      ? route.continue() : route.abort());
    await page.goto(base);
    const operations = page.locator('div.opblock');
    await operations.first().waitFor();
    assert.equal(await operations.count(), 22);
    console.log('Swagger UI rendered 22 operations in Chrome ' + browser.version());
    const checks = [
      ['health', 200, body => body.status === 'ok'],
      ['departments', 200, body => body.length === 2 && body[0].name === 'Campus IT (Demo)'],
      ['issues', 401, body => Boolean(body.message)]
    ];
    for (const [route, status, valid] of checks) {
      const op = page.locator('.opblock-get').filter({
        has: page.locator('.opblock-summary-path[data-path="/' + route + '"]')
      });
      await op.locator('.opblock-summary-control').click();
      await op.getByRole('button', {name: 'Try it out', exact: true}).click();
      const [response] = await Promise.all([
        page.waitForResponse(r => r.url().split('?')[0] === base + '/api/v1/' + route),
        op.getByRole('button', {name: 'Execute', exact: true}).click()
      ]);
      const accept = response.request().headers().accept;
      console.log('Swagger UI GET /' + route + ' returned ' + response.status() + ' for ' + accept);
      assert.equal(accept, 'application/json');
      assert.equal(response.status(), status);
      assert.ok(valid(await response.json()), route + ' returned unexpected data');
    }
  } finally {
    await browser.close();
  }
}

smoke().catch(error => { console.error(error.message); process.exitCode = 1; });
