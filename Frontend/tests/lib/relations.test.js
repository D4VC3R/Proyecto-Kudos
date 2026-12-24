import { test } from 'node:test';
import assert from 'node:assert/strict';
import { getRelatedRows } from '../../src/features/items/relations.js';

const item = { id: '1' };
const relations = { set_in: [item], based_on: [item], inspired_by: [item], adaptations: [item], saga: [item], set_here: [item] };
const titles = (data) => getRelatedRows(data).map(({ title }) => title);

test('getRelatedRows deja los similares al final y concierta los títulos con una película', () => {
  assert.deepEqual(titles({ categorySlug: 'peliculas', relations, similarItems: [item] }), [
    'Ambientada en', 'Basada en', 'Inspirada en', 'Adaptaciones', 'De la misma saga', 'Ambientadas aquí', 'Similares',
  ]);
});

test('getRelatedRows concierta los títulos con un videojuego', () => {
  assert.deepEqual(titles({ categorySlug: 'videojuegos', relations }).slice(0, 3), ['Ambientado en', 'Basado en', 'Inspirado en']);
});

test('getRelatedRows quita los grupos vacíos', () => {
  assert.deepEqual(titles({ categorySlug: 'series', relations: { ...relations, set_in: [], based_on: [], inspired_by: [], adaptations: [], set_here: [] } }), ['De la misma saga']);
});

test('getRelatedRows sin relaciones, porque no han llegado, deja los similares', () => {
  assert.deepEqual(titles({ categorySlug: 'peliculas', similarItems: [item] }), ['Similares']);
});
