import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { SITE_DESCRIPTION, SITE_NAME } from '../../src/lib/site.js';

const read = (path, encoding) => readFileSync(new URL(`../../${path}`, import.meta.url), encoding);
const manifest = JSON.parse(read('public/manifest.webmanifest', 'utf8'));
const html = read('index.html', 'utf8');

// El ancho y el alto van en la cabecera de todo PNG.
const pngSize = (path) => {
  const png = read(`public${path}`);
  return `${png.readUInt32BE(16)}x${png.readUInt32BE(20)}`;
};

test('el manifiesto abre la portada en su propia ventana, con el nombre y los colores de Kudos', () => {
  const { icons, ...rest } = manifest;
  const canvas = html.match(/<meta name="theme-color" content="([^"]+)"/)[1];
  assert.deepEqual(rest, {
    id: '/',
    name: SITE_NAME,
    short_name: SITE_NAME,
    description: SITE_DESCRIPTION,
    lang: 'es',
    start_url: '/',
    scope: '/',
    display: 'standalone',
    background_color: canvas,
    theme_color: canvas,
  });
  assert.ok(html.includes('<link rel="manifest" href="/manifest.webmanifest" />'));
});

test('los iconos existen con la medida que declaran, normales y maskable, y también el de Apple', () => {
  assert.deepEqual(
    manifest.icons.map(({ sizes, purpose }) => `${sizes} ${purpose}`),
    ['192x192 any', '512x512 any', '192x192 maskable', '512x512 maskable'],
  );
  for (const { src, sizes } of manifest.icons) assert.equal(pngSize(src), sizes, src);

  const [, appleIcon] = html.match(/<link rel="apple-touch-icon" href="([^"]+)"/);
  assert.equal(pngSize(appleIcon), '180x180');
});

test('el service worker se sirve sin caché larga', () => {
  const { headers } = JSON.parse(read('vercel.json', 'utf8'));
  assert.deepEqual(headers, [{ source: '/sw.js', headers: [{ key: 'Cache-Control', value: 'no-cache' }] }]);
});

// Ejecuta `sw.js` con una red simulada y devuelve la respuesta que da a una petición, o `undefined` si la deja pasar.
// No tiene `caches`: si intentara guardar algo, fallaría.
const respond = (request, fetch) => {
  const listeners = {};
  const self = { addEventListener: (type, listener) => { listeners[type] = listener; } };
  vm.runInNewContext(read('public/sw.js', 'utf8'), { self, fetch, Response });
  let response;
  listeners.fetch({ request, respondWith: (value) => { response = value; } });
  return response;
};

test('el service worker solo responde a las navegaciones, con lo que diga la red', async () => {
  const online = async () => new Response('de la red', { status: 404 });
  for (const mode of ['cors', 'no-cors', 'same-origin']) assert.equal(respond({ mode }, online), undefined, mode);

  const response = await respond({ mode: 'navigate' }, online);
  assert.equal(response.status, 404);
  assert.equal(await response.text(), 'de la red');
});

test('sin conexión, una navegación enseña una página que no pide nada a la red', async () => {
  const response = await respond({ mode: 'navigate' }, async () => { throw new TypeError('Failed to fetch'); });
  const body = await response.text();
  assert.equal(response.status, 503);
  assert.match(body, /<h1>Sin conexión<\/h1>/);
  assert.doesNotMatch(body, /<script|<link|<img|src=|url\(|@import/);
});
