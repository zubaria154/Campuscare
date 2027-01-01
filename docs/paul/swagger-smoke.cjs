// Exercise Swagger UI through the browser, with all network requests confined to this demo.
const assert = require('node:assert/strict');
const fs = require('node:fs');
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
    // Exercise the new write independently of the baseline and optional inbox reads.
    const feedback = page.locator('.opblock-post[id$="-submitIssueFeedback"]');
    await feedback.waitFor();
    await feedback.locator('.opblock-summary-control').click();
    await feedback.getByRole('button', {name: 'Try it out', exact: true}).click();
    await feedback.locator('tr[data-param-name="issue"] input').fill('1');
    const [guest] = await Promise.all([
      page.waitForResponse(r => r.url() === base + '/api/v1/issues/1/feedback' && r.request().method() === 'POST'),
      feedback.getByRole('button', {name: 'Execute', exact: true}).click()
    ]);
    assert.equal(guest.status(), 401);
    assert.equal(guest.request().headers().accept, 'application/json');
    assert.equal(guest.request().postDataJSON().rating, 5);
    assert.ok((await guest.json()).message);
    console.log('Swagger UI POST /issues/1/feedback returned 401 as a guest');
    const operations = page.locator('div.opblock');
    const realtime = process.env.CHECK_REALTIME === '1';
    const routes = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
    const count = routes.flatMap(route => route.method.split('|')).filter(method => method !== 'HEAD').length;
    await operations.nth(count - 1).waitFor();
    assert.equal(await operations.count(), count);
    assert.equal(await page.locator('.errors-wrapper').count(), 0, 'Swagger UI reported errors');
    console.log('Swagger UI rendered ' + count + ' operations in Chrome ' + browser.version());
    const checks = [
      ['health', 200, body => body.status === 'ok'],
      ['departments', 200, body => body.length === 2 && body[0].name === 'Campus IT (Demo)'],
      ['directory', 401, body => body.message === 'Unauthenticated.' && !('staff' in body)],
      ['issues', 401, body => Boolean(body.message)]
    ];
    if (realtime) {
      checks.push(['notifications', 401, body => Boolean(body.message)]);
      for (const name of ['markNotificationRead', 'authorizePrivateChannel']) {
        await page.locator('.opblock[id$="-' + name + '"]').waitFor();
      }
    }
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
