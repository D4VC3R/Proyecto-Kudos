import { test } from 'node:test';
import assert from 'node:assert/strict';
import { arrangeCuriosities } from '../../src/features/ranking/curiosities.js';

const FILMS = { id: 'c1', name: 'Películas', slug: 'peliculas' };
const BOOKS = { id: 'c9', name: 'Libros', slug: 'libros' };
const curiosity = (key, value, unit, category = null) => ({ key, value, unit, category });

test('arrangeCuriosities destaca la primera y deja al final a quien más vota en cada categoría', () => {
  const { lead, others, specialists } = arrangeCuriosities([
    curiosity('most_ratings_in_category', 1, 'ratings', BOOKS),
    curiosity('most_ratings_in_category', 1214, 'ratings', FILMS),
    curiosity('lowest_average', 38.4, 'average'),
    curiosity('most_divisive', 34.6, 'deviation', FILMS),
  ]);

  assert.deepEqual([lead.title, lead.figure], ['Paladar exigente', 38]);
  assert.deepEqual(others.map(({ title, figure }) => [title, figure]), [['Amor u odio', '±35']]);
  assert.deepEqual(specialists.map(({ title, caption }) => [title, caption]), [
    ['Especialista en libros', 'nota en libros'],
    ['Vive en el cine', 'notas en películas'],
  ]);
});

test('arrangeCuriosities no deja un hueco por las que no conoce ni por las que faltan', () => {
  assert.deepEqual(
    arrangeCuriosities([curiosity('una_que_aun_no_existe', 5, 'ratings')]),
    { lead: null, others: [], specialists: [] },
  );
  assert.equal(arrangeCuriosities([curiosity('most_ratings_in_category', 3, 'ratings', FILMS)]).lead.title, 'Vive en el cine');
});
