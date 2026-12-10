import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  buildItemUrl,
  buildSearchUrl,
  getImportedItemId,
  groupItemsByCategory,
  normalizeSearchTerm,
} from '../../src/lib/search.js';

test('normalizeSearchTerm recorta y acepta el término', () => {
  assert.equal(normalizeSearchTerm('  ab '), 'ab');
});

test('normalizeSearchTerm rechaza lo demasiado corto o no textual', () => {
  assert.equal(normalizeSearchTerm('a'), undefined);
  assert.equal(normalizeSearchTerm('   '), undefined);
  assert.equal(normalizeSearchTerm(42), undefined);
});

test('normalizeSearchTerm cuenta puntos de código, no unidades UTF-16', () => {
  assert.equal(normalizeSearchTerm('😀'), undefined);
  assert.equal(normalizeSearchTerm('😀😀'), '😀😀');
});

test('normalizeSearchTerm admite una longitud mínima propia', () => {
  assert.equal(normalizeSearchTerm('a', 1), 'a');
});

test('buildSearchUrl codifica el término', () => {
  assert.equal(buildSearchUrl('café & té'), '/buscar?q=caf%C3%A9%20%26%20t%C3%A9');
});

test('buildItemUrl construye la ficha con la categoría', () => {
  assert.equal(buildItemUrl({ id: 5, category: { slug: 'peliculas' } }), '/peliculas/item/5');
});

test('buildItemUrl devuelve null sin categoría', () => {
  assert.equal(buildItemUrl({ id: 5 }), null);
});

test('groupItemsByCategory respeta el orden de primera aparición', () => {
  const peli = { slug: 'peliculas' };
  const libro = { slug: 'libros' };
  const items = [
    { id: 1, category: peli },
    { id: 2, category: libro },
    { id: 3, category: peli },
  ];
  assert.deepEqual(groupItemsByCategory(items), [
    { key: 'peliculas', category: peli, items: [items[0], items[2]] },
    { key: 'libros', category: libro, items: [items[1]] },
  ]);
});

test('groupItemsByCategory agrupa los ítems sin categoría bajo la clave vacía', () => {
  const item = { id: 1 };
  assert.deepEqual(groupItemsByCategory([item]), [{ key: '', category: null, items: [item] }]);
});

test('groupItemsByCategory sin argumentos devuelve una lista vacía', () => {
  assert.deepEqual(groupItemsByCategory(), []);
});

test('getImportedItemId lee data.id (201)', () => {
  assert.equal(getImportedItemId({ data: { id: 'a' } }), 'a');
});

test('getImportedItemId lee data.item_id (200)', () => {
  assert.equal(getImportedItemId({ data: { item_id: 'b' } }), 'b');
});

test('getImportedItemId devuelve null sin respuesta', () => {
  assert.equal(getImportedItemId(undefined), null);
});
