import { test } from 'node:test';
import assert from 'node:assert/strict';
import { buildItemSrcSet } from '../../src/features/items/imageSources.js';

const image = (meta) => ({
  variants: { thumb: 'items/1/a-thumb.webp', banner: 'items/1/a-banner.webp' },
  meta,
});

test('sin el ancho original, cada variante va con su ancho máximo', () => {
  assert.equal(buildItemSrcSet(image()), 'items/1/a-thumb.webp 400w, items/1/a-banner.webp 1280w');
});

test('una original más estrecha que el banner limita su ancho', () => {
  assert.equal(buildItemSrcSet(image({ width: 600 })), 'items/1/a-thumb.webp 400w, items/1/a-banner.webp 600w');
  assert.equal(buildItemSrcSet(image({ width: 3000 })), 'items/1/a-thumb.webp 400w, items/1/a-banner.webp 1280w');
});

test('si las dos variantes miden lo mismo no hay nada que elegir', () => {
  assert.equal(buildItemSrcSet(image({ width: 400 })), undefined);
  assert.equal(buildItemSrcSet(image({ width: 300 })), undefined);
});

test('con una sola variante, o sin imagen, no hay srcset', () => {
  assert.equal(buildItemSrcSet({ variants: { thumb: 'items/1/a-thumb.webp' } }), undefined);
  assert.equal(buildItemSrcSet({ variants: { thumb: 'items/1/a-thumb.webp', banner: null } }), undefined);
  assert.equal(buildItemSrcSet(undefined), undefined);
});

test('cada ruta pasa por resolveUrl', () => {
  const resolve = (path) => `https://cdn.test/storage/${path}`;
  assert.equal(
    buildItemSrcSet(image({ width: 'raro' }), resolve),
    'https://cdn.test/storage/items/1/a-thumb.webp 400w, https://cdn.test/storage/items/1/a-banner.webp 1280w',
  );
});
