import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { isImagePreloaded, preloadImage } from '../../src/features/items/imagePreload.js';

// `Image` de mentira: cada `decode()` queda pendiente hasta que el test lo resuelve o lo rechaza.
let created;
beforeEach(() => {
  created = [];
  globalThis.Image = class {
    constructor() {
      this.decoded = new Promise((resolve, reject) => {
        this.resolve = resolve;
        this.reject = reject;
      });
      created.push(this);
    }

    decode() {
      return this.decoded;
    }
  };
});

const flush = () => new Promise((resolve) => { setImmediate(resolve); });

test('la imagen cuenta como precargada cuando termina de decodificarse', async () => {
  preloadImage('https://cdn.test/a.webp');
  assert.equal(created.length, 1);
  assert.equal(created[0].src, 'https://cdn.test/a.webp');
  assert.equal(isImagePreloaded('https://cdn.test/a.webp'), false);

  created[0].resolve();
  await flush();
  assert.equal(isImagePreloaded('https://cdn.test/a.webp'), true);
});

test('no se pide dos veces la misma imagen, ni en camino ni ya precargada', async () => {
  preloadImage('https://cdn.test/b.webp');
  preloadImage('https://cdn.test/b.webp');
  assert.equal(created.length, 1);

  created[0].resolve();
  await flush();
  preloadImage('https://cdn.test/b.webp');
  assert.equal(created.length, 1);
});

test('una imagen rota no cuenta como precargada y se puede volver a pedir', async () => {
  preloadImage('https://cdn.test/c.webp');
  created[0].reject(new Error('rota'));
  await flush();
  assert.equal(isImagePreloaded('https://cdn.test/c.webp'), false);

  preloadImage('https://cdn.test/c.webp');
  assert.equal(created.length, 2);
});

test('sin URL no hace nada', () => {
  preloadImage(null);
  preloadImage('');
  assert.equal(created.length, 0);
  assert.equal(isImagePreloaded(null), false);
});

test('con srcset y sizes, la precarga elige la variante como lo hará el <img>', async () => {
  const srcSet = 'https://cdn.test/d-thumb.webp 400w, https://cdn.test/d-banner.webp 1280w';
  preloadImage('https://cdn.test/d-banner.webp', { srcSet, sizes: '256px' });
  assert.equal(created.length, 1);
  assert.equal(created[0].srcset, srcSet);
  assert.equal(created[0].sizes, '256px');
  assert.equal(created[0].src, 'https://cdn.test/d-banner.webp');

  created[0].resolve();
  await flush();
  assert.equal(isImagePreloaded('https://cdn.test/d-banner.webp'), true);
});
