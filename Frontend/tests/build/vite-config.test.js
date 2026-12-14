import { test } from 'node:test';
import assert from 'node:assert/strict';
import viteConfig from '../../vite.config.js';

const groups = viteConfig({ command: 'build', mode: 'production' }).build.rolldownOptions.output.codeSplitting.groups;

function chunkOf(id) {
  return groups.find((group) => group.test.test(id))?.name ?? null;
}

test('los chunks vendor-* se llevan también las dependencias que Kudos no importa', () => {
  const store = '/app/node_modules/.pnpm/pkg@1.0.0/node_modules';
  assert.equal(chunkOf(`${store}/react-dom/client.js`), 'vendor-react');
  assert.equal(chunkOf(`${store}/react-router/dist/production/index.mjs`), 'vendor-react');
  assert.equal(chunkOf(`${store}/scheduler/index.js`), 'vendor-react');
  assert.equal(chunkOf(`${store}/@tanstack/query-core/build/modern/index.js`), 'vendor-utils');
  assert.equal(chunkOf(`${store}/react-hot-toast/dist/index.mjs`), 'vendor-ui');
});

test('los chunks vendor-* no capturan paquetes cuyo nombre solo empieza igual', () => {
  const store = '/app/node_modules/.pnpm/pkg@1.0.0/node_modules';
  assert.equal(chunkOf(`${store}/react-hook-form/dist/index.esm.mjs`), null);
  assert.equal(chunkOf(`${store}/react-leaflet/lib/index.js`), null);
  assert.equal(chunkOf('/app/src/lib/react/index.js'), null);
});
