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
  const realtime = process.env.CHECK_REALTIME === '1';
  // Check the preview on both builds, even when notification routes are not installed.
  const baseline = await SwaggerParser.validate(path.join(__dirname, 'openapi.yaml'), {resolve: {external: false}});
  const preview = await SwaggerParser.validate(path.join(__dirname, 'openapi-pr27.yaml'), {resolve: {http: false}});
  for (const [uri, item] of Object.entries(baseline.paths)) {
    assert.ok(Object.hasOwn(preview.paths, uri), 'Notification preview is missing ' + uri);
    assert.deepEqual(preview.paths[uri], item, 'Notification preview differs from baseline at ' + uri);
  }
  const spec = realtime ? preview : baseline;
  const routes = JSON.parse(fs.readFileSync(path.join(dir, 'routes.json'), 'utf8'));
  const actual = routes.flatMap(({method, uri}) => method.split('|')
    .filter(m => m !== 'HEAD').map(m => m + ' ' + uri.replace(/^api\/v1/, '')));
  const ops = [];
  for (const [uri, item] of Object.entries(spec.paths)) {
    for (const [method, op] of Object.entries(item)) {
      if (!op.responses) continue;
      const key = method.toUpperCase() + ' ' + uri;
      const pattern = key.replace(/\{(\w+)\}/g, (_, name) => {
        const parameter = op.parameters?.find(p => p.in === 'path' && p.name === name);
        if (parameter?.schema.format === 'uuid') return '[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}';
        assert.equal(parameter?.schema.type, 'integer', 'Unsupported path parameter in ' + key);
        return '[0-9]+';
      });
      ops.push({key, pattern: new RegExp('^' + pattern + '$'), op});
    }
  }
  assert.deepEqual(ops.map(o => o.key).sort(), actual.sort(), 'Route definitions diverge');
  const team = await SwaggerParser.validate(path.resolve(__dirname, '../../campuscare-week1/docs/openapi.yaml'),
    {resolve: {external: false}});
  const shared = Object.entries(team.paths).flatMap(([uri, item]) => Object.keys(item)
    .filter(method => item[method].responses).map(method => method.toUpperCase() + ' ' + uri));
  assert.deepEqual(shared.sort(), actual, 'Team OpenAPI and Laravel routes diverge');
  const lookup = spec.paths['/directory'].get;
  const teamLookup = team.paths['/directory'].get;
  assert.deepEqual(teamLookup.parameters, lookup.parameters, 'Directory filters differ between specifications');
  assert.deepEqual(teamLookup.responses['200'], lookup.responses['200'], 'Directory responses differ between specifications');
  console.log('Swagger Parser validated OpenAPI ' + spec.openapi + ' and matched ' + ops.length + ' Laravel operations.');
  fs.writeFileSync(path.join(dir, 'probe.png'), fixture, {flag:'wx'});
  const summary = await new Promise((resolve, reject) => {
    newman.run({
      collection,
      envVar: [
        {key: 'demoPassword', value: process.env.CAMPUSCARE_DEMO_PASSWORD},
        {key: 'realtime', value: String(realtime)}
      ],
      workingDir: dir, insecureFileRead: false, ignoreRedirects: true,
      timeoutRequest: 10000, timeout: 120000
    }, (error, result) => error ? reject(error) : resolve(result));
  });
  const {stats, executions, failures} = summary.run;
  for (const failure of failures) {
    // Keep credentials, signed links, response bodies and request headers out of output.
    console.error('Failed:', failure.source.name, failure.error.name);
  }
  assert.equal(failures.length, 0, 'Collection failed');
  const expectedItems = collection.item.filter(item => realtime || !item.name.startsWith('[PR 27] '));
  assert.deepEqual(executions.map(e => e.item.name), expectedItems.map(i => i.name), 'Incomplete run');
  assert.ok(stats.assertions.total >= executions.length);
  console.log('Newman ' + require('newman/package.json').version + ': ' +
    stats.requests.total + ' requests and ' + stats.assertions.total + ' assertions passed.');

  const successes = new Set();
  let json = 0, binary = 0, empty = 0;
  for (const {request, response, item} of executions) {
    const url = new URL(request.url.toString());
    assert.equal(url.origin, 'http://127.0.0.1:8184');
    assert.ok(url.pathname.startsWith('/api/v1/'));
    const action = request.method + ' ' + url.pathname.slice('/api/v1'.length);
    const match = ops.find(o => o.pattern.test(action));
    assert.ok(match, item.name + ': undocumented operation');
    const expected = match.op.responses[response.code];
    assert.ok(expected, item.name + ': undocumented status ' + response.code);
    if (response.code >= 200 && response.code < 300) successes.add(match.key);
    if (response.code === 204) {
      assert.ok(!expected.content && !response.stream?.length, 'Unexpected deletion body');
      empty++;
      continue;
    }
    const mime = response.headers.get('Content-Type').split(';')[0].trim();
    const schema = expected.content?.[mime]?.schema;
    assert.ok(schema, item.name + ': no matching schema for ' + mime);
    if (mime === 'image/png') {
      assert.ok(schema.format === 'binary' && fixture.equals(response.stream), 'Photo bytes differ');
      binary++;
      continue;
    }
    assert.equal(mime, 'application/json');
    const validate = ajv.compile(schema);
    if (!validate(response.json())) {
      throw new Error(item.name + ': ' + ajv.errorsText(validate.errors));
    }
    json++;
  }
  assert.deepEqual([...successes].sort(), actual.sort(), 'Missing successful operations');
  console.log('All ' + successes.size + ' operations succeeded at least once. Checked ' +
    json + ' JSON responses, ' + binary + ' PNG and ' + empty + ' empty response(s).');
}
run().catch(error => { console.error(error.message); process.exitCode = 1; });
