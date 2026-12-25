import { test } from 'node:test';
import assert from 'node:assert/strict';
import { formatMonth, getActivityBars, getFavoriteCategory } from '../../src/features/profile/statistics.js';

test('formatMonth dice el mes y el año, sin que la zona horaria lo cambie', () => {
  assert.equal(formatMonth('2026-01'), 'enero de 2026');
  assert.equal(formatMonth('2025-12'), 'diciembre de 2025');
});

test('getActivityBars mide cada barra sobre el mes con más títulos, contando los importados', () => {
  const [november, december] = getActivityBars([
    { month: '2026-11', rated: 5, imported: 0 },
    { month: '2026-12', rated: 5, imported: 15 },
  ]);

  assert.deepEqual([november.ratedWidth, november.importedWidth], [25, 0]);
  assert.deepEqual([december.ratedWidth, december.importedWidth], [25, 75]);
  assert.equal(december.name, 'diciembre de 2026');
  assert.equal(december.shortName, 'dic 26');
});

test('getActivityBars deja las barras a cero si no hay nada', () => {
  const [bar] = getActivityBars([{ month: '2026-12', rated: 0, imported: 0 }]);
  assert.deepEqual([bar.ratedWidth, bar.importedWidth], [0, 0]);
});

test('getFavoriteCategory es la que tiene más títulos valorados', () => {
  const entry = (name, titles) => ({ category: { name }, ratings: { titles } });
  assert.equal(getFavoriteCategory([entry('Películas', 2), entry('Series', 3), entry('Videojuegos', 3)]), 'Series');
  assert.equal(getFavoriteCategory([entry('Películas', 0)]), null);
});
