// Compare the live API, the Laravel route registry and the OpenAPI document in the same run.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const SwaggerParser = require('@apidevtools/swagger-parser');
const newman = require('newman');
const Ajv = require('ajv');
const addFormats = require('ajv-formats');

const dir = process.argv[2];
const collection = require('./campuscare.postman_collection.json');
const fixture = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64');
const ajv = addFormats(new Ajv({strictSchema: false, strictTypes: false, allErrors: true}));

async function run() {
  const spec = await SwaggerParser.validate(path.join(__dirname, '../openapi.yaml'), {resolve: {external: false}});
  const routes = JSON.parse(fs.readFileSync(path.join(dir, 'routes.json'), 'utf8'));
  const normal = s => s.replace(/\{\w+\}/g, '{}');
  const actual = routes.flatMap(({method, uri}) => {
    const paths = uri.includes('{kind}') ? ['departments', 'categories'].map(k => uri.replace('{kind}', k)) : [uri];
    return method.split('|').filter(m => m !== 'HEAD').flatMap(m =>
      paths.map(p => normal(m + ' ' + p.replace(/^api\/v1/, ''))));
  });
  const ops = [];
  for (const [uri, item] of Object.entries(spec.paths)) {
    for (const [method, op] of Object.entries(item)) {
      if (!op.responses) continue;
      const key = method.toUpperCase() + ' ' + uri;
      ops.push({key, pattern: new RegExp('^' + normal(key).replaceAll('{}', '[^/]+') + '$'), op});
    }
  }
  assert.deepEqual(ops.map(o => normal(o.key)).sort(), actual.sort(), 'Route definitions diverge');
  console.log('Swagger Parser validated OpenAPI ' + spec.openapi + ' and matched ' + ops.length + ' Laravel operations.');
  // The lightweight SQLite mode has no Redis broker. The MySQL run covers every operation.
  const lite = process.env.DB_CONNECTION === 'sqlite';
  if (lite) {
    collection.item = collection.item.filter(i => !i.request.url.endsWith('/live-ticket'));
    console.log('SQLite mode excludes only the Redis live-ticket request.');
  }
  fs.writeFileSync(path.join(dir, 'probe.png'), fixture, {flag:'wx'});
  const summary = await new Promise((resolve, reject) => {
    newman.run({
      collection, bail: true,
      envVar: [{key: 'demoPassword', value: process.env.CAMPUSCARE_DEMO_PASSWORD}],
      workingDir: dir, insecureFileRead: false, ignoreRedirects: true,
      timeoutRequest: 10000, timeout: 120000
    }, (error, result) => error ? reject(error) : resolve(result));
  });
  const {stats, executions, failures} = summary.run;
  for (const failure of failures) {
    // Keep credentials, signed links, response bodies and request headers out of output.
    console.error('Failed:', failure.source?.name, failure.error.name, failure.error.test);
  }
  if (failures.length) {
    const last = executions.at(-1);
    console.error('Last request:', last?.item?.name, last?.response?.code);
  }
  assert.equal(failures.length, 0, 'Collection failed');
  assert.equal(executions.length, collection.item.length, 'Incomplete run');
  assert.ok(stats.assertions.total >= executions.length);
  console.log('Newman ' + require('newman/package.json').version + ': ' +
    stats.requests.total + ' requests and ' + stats.assertions.total + ' assertions passed.');

  const mismatches = [];
  const successes = new Set();
  let json = 0, binary = 0, empty = 0;
  for (const {request, response, item} of executions) {
    const url = new URL(request.url.toString());
    assert.equal(url.origin, 'http://127.0.0.1:8184');
    if (url.pathname === '/sanctum/csrf-cookie') {
      assert.equal(response.code, 204);
      empty++;
      continue;
    }
    assert.ok(url.pathname.startsWith('/api/v1/'));
    const action = request.method + ' ' + url.pathname.slice('/api/v1'.length);
    const match = ops.find(o => o.pattern.test(action));
    assert.ok(match, item.name + ': undocumented operation');
    const expected = match.op.responses[response.code];
    if (!expected) { mismatches.push(item.name + ': undocumented status ' + response.code); continue; }
    if (response.code >= 200 && response.code < 300) successes.add(normal(match.key));
    if (response.code === 204) {
      assert.ok(!expected.content && !response.stream?.length, item.name + ': expected an empty body');
      empty++;
      continue;
    }
    const mime = response.headers.get('Content-Type').split(';')[0].trim();
    const schema = expected.content?.[mime]?.schema ??
      (response.code >= 400 && mime === 'application/json' ? spec.components.schemas.Error : null);
    assert.ok(schema, item.name + ': no matching schema for ' + mime);
    if (mime === 'image/png') {
      assert.ok(schema.format === 'binary' && fixture.equals(response.stream), 'Photo bytes differ');
      binary++;
      continue;
    }
    assert.equal(mime, 'application/json');
    const validate = ajv.compile(schema);
    if (!validate(response.json())) {
      mismatches.push(item.name + ': ' + ajv.errorsText(validate.errors));
    }
    json++;
  }
  if (mismatches.length) throw new Error(mismatches.join('\n'));
  assert.deepEqual([...successes].sort(), actual.filter(key => !lite || key !== 'POST /live-ticket').sort(), 'Missing successful operations');
  console.log('All ' + successes.size + ' operations succeeded at least once. Checked ' +
    json + ' JSON responses, ' + binary + ' PNG and ' + empty + ' empty responses.');
}
run().catch(error => { console.error(error.message); process.exitCode = 1; });
