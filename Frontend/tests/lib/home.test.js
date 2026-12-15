import { test } from 'node:test';
import assert from 'node:assert/strict';
import { getForYouRows } from '../../src/lib/home.js';

const items = [{ id: 'i1' }];

test('getForYouRows titula cada fila según su motivo', () => {
  const rows = getForYouRows([
    { reason: 'rating', because: { id: 'a', name: 'Alien' }, items },
    { reason: 'wishlist', because: { id: 'b', name: 'Kioto' }, items },
    { reason: 'popular', because: null, items },
  ]);

  assert.deepEqual(rows, [
    { key: 'a', title: 'Porque te gustó', because: 'Alien', items },
    { key: 'b', title: 'Porque quieres ver', because: 'Kioto', items },
    { key: 'popular', title: 'Populares', because: null, items },
  ]);
});

test('getForYouRows omite las filas sin ítems y acepta una portada sin grupos', () => {
  assert.deepEqual(getForYouRows([{ reason: 'wishlist', because: { id: 'b', name: 'Kioto' }, items: [] }]), []);
  assert.deepEqual(getForYouRows(undefined), []);
});

test('getForYouRows titula también los grupos de una API anterior, sin motivo', () => {
  const rows = getForYouRows([{ because: { id: 'a', name: 'Alien' }, items }, { because: null, items }]);
  assert.deepEqual(rows.map((row) => row.title), ['Porque te gustó', 'Populares']);
});
