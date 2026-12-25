import { test } from 'node:test';
import assert from 'node:assert/strict';
import { getArchetypeText, getFavoriteSections } from '../../src/features/profile/ownDna.js';

test('getFavoriteSections ordena los favoritos de una categoría y quita los vacíos', () => {
  const group = { name: 'Drama', titles: 3, average: 90 };
  const sections = getFavoriteSections({ cast: [group], directors: [], genres: [group] });

  assert.deepEqual(sections.map(({ title }) => title), ['Géneros favoritos', 'Reparto favorito']);
  assert.deepEqual(sections[0].groups, [group]);
});

test('getArchetypeText solo cuenta el nombre del arquetipo', () => {
  assert.equal(getArchetypeText({ name: 'Alma de drama', phrase: 'Drama a drama.' }), 'Mi arquetipo en Kudos es «Alma de drama». ¿Cuál es el tuyo?');
});
