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

// Ejecuta `sw.js` con un navegador simulado y devuelve lo que hace con cada evento. No tiene `caches`: si intentara
// guardar algo, fallaría.
const runServiceWorker = (scope, globals) => {
  const listeners = {};
  const self = { ...scope, addEventListener: (type, listener) => { listeners[type] = listener; } };
  vm.runInNewContext(read('public/sw.js', 'utf8'), { self, ...globals });
  return listeners;
};

// La respuesta que da a una petición con esa red, o `undefined` si la deja pasar.
const respond = (request, fetch) => {
  let response;
  runServiceWorker({}, { fetch, Response }).fetch({ request, respondWith: (value) => { response = value; } });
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

const ORIGIN = 'https://kudos.test';

test('un aviso push se enseña con su icono, y los de una conversación se sustituyen', async () => {
  const show = async (payload) => {
    let shown;
    const registration = { showNotification: async (title, options) => { shown = { title, ...options }; } };
    let done;
    runServiceWorker({ registration }).push({ data: { json: () => payload }, waitUntil: (promise) => { done = promise; } });
    await done;
    // Viene de otro contexto de `vm`, con sus propios prototipos.
    return structuredClone(shown);
  };

  const url = '/mensajes/7';
  assert.deepEqual(await show({ kind: 'message', title: 'Mensaje nuevo', message: 'ana te ha escrito.', url }), {
    title: 'Mensaje nuevo', body: 'ana te ha escrito.', icon: '/icons/icon-192.png', lang: 'es', data: { url }, tag: url, renotify: true,
  });
  const release = await show({ kind: 'wishlist_released', title: 'Estreno', message: 'Ya está.', url: null });
  assert.equal('tag' in release || 'renotify' in release, false);
});

// Lo que hace al tocar un aviso con esa `url` y esas pestañas abiertas.
const clickNotification = async (url, tabs = []) => {
  const calls = [];
  const clients = {
    matchAll: async () => tabs.map((name) => ({
      postMessage: ({ path }) => calls.push(`${name}: ${path}`),
      focus: async () => calls.push(`${name}: foco`),
    })),
    openWindow: async (path) => calls.push(`nueva: ${path}`),
  };
  const notification = { data: { url }, close: () => calls.push('cerrado') };
  let done;
  runServiceWorker({ clients, location: new URL(`${ORIGIN}/sw.js`) }, { URL })
    .notificationclick({ notification, waitUntil: (promise) => { done = promise; } });
  await done;
  return calls;
};

test('al tocar un aviso se abre su página en la pestaña que ya hay o, si no hay, en una nueva', async () => {
  assert.deepEqual(await clickNotification('/mensajes/7', ['última', 'otra']), ['cerrado', 'última: /mensajes/7', 'última: foco']);
  assert.deepEqual(await clickNotification('/mensajes/7'), ['cerrado', 'nueva: /mensajes/7']);
  assert.deepEqual(await clickNotification(`${ORIGIN}/wishlist?a=1#b`), ['cerrado', 'nueva: /wishlist?a=1#b']);
});

test('un aviso solo abre rutas de Kudos: con cualquier otra dirección, la portada', async () => {
  const urls = [
    null, 'https://otra.test/mensajes/7', '//otra.test', '/\\otra.test', '/\t/otra.test', '/.//otra.test', `${ORIGIN}.otra.test/`,
    'javascript:alert(1)', 'data:text/html,hola', `blob:${ORIGIN}/7`, 'http://',
  ];
  for (const url of urls) assert.deepEqual(await clickNotification(url), ['cerrado', 'nueva: /'], String(url));
});
