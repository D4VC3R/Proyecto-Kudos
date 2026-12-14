import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, readdir, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { build } from 'vite';
import viteConfig, { spaAsAppHtml } from '../../vite.config.js';

const frontendRoot = fileURLToPath(new URL('../..', import.meta.url));

async function withTempDir(files, run) {
  const dir = await mkdtemp(path.join(tmpdir(), 'kudos-vite-'));
  try {
    await Promise.all(files.map((file) => writeFile(path.join(dir, file), '')));
    await run(dir);
  } finally {
    await rm(dir, { recursive: true, force: true });
  }
}

test('spaAsAppHtml publica index.html como app.html al escribir el build', () =>
  withTempDir(['index.html'], async (dir) => {
    await spaAsAppHtml().writeBundle({ dir });
    assert.deepEqual(await readdir(dir), ['app.html']);
  }));

test('un build fallido muestra su error y no el ENOENT del renombrado a app.html', () =>
  withTempDir([], async (dir) => {
    const failing = {
      name: 'failing',
      buildStart() {
        throw new Error('error real del build');
      },
    };

    await assert.rejects(
      build({
        root: frontendRoot,
        configFile: path.join(frontendRoot, 'vite.config.js'),
        logLevel: 'silent',
        plugins: [failing],
        build: { outDir: dir, emptyOutDir: true },
      }),
      /error real del build/,
    );
  }));

const groups = viteConfig({ command: 'build', mode: 'production' }).build.rolldownOptions.output.codeSplitting.groups;

function chunkOf(id) {
  // El grupo `app` no lleva `test`: captura por etiqueta (`$initial`), no por ruta.
  return groups.find((group) => group.test?.test(id))?.name ?? null;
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

test('la carga inicial pide solo index, el runtime de Rolldown y los tres vendor-*', async () => {
  const result = await build({
    root: frontendRoot,
    configFile: path.join(frontendRoot, 'vite.config.js'),
    logLevel: 'silent',
    build: { write: false },
  });
  const chunks = (Array.isArray(result) ? result[0] : result).output.filter((file) => file.type === 'chunk');
  const entry = chunks.find((chunk) => chunk.isEntry);

  assert.match(entry.fileName, /^assets\/index-/);
  const imports = entry.imports.map((file) => file.replace(/^assets\/(.+)-[\w-]{8}\.js$/, '$1')).sort();
  assert.deepEqual(imports, ['rolldown-runtime', 'vendor-react', 'vendor-ui', 'vendor-utils']);
});
