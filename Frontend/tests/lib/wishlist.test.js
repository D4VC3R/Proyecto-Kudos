import { test } from 'node:test';
import assert from 'node:assert/strict';
import { getTodayDateString, isReleased, splitWishlistByRelease } from '../../src/lib/wishlist.js';

const TODAY = '2026-01-05';
const vote = (id, releasedAt) => ({ id, item: { released_at: releasedAt } });

test('getTodayDateString da la fecha local con ceros a la izquierda', () => {
  assert.equal(getTodayDateString(new Date(2026, 0, 5)), '2026-01-05');
});

test('isReleased considera disponible lo que no tiene fecha', () => {
  assert.equal(isReleased(null, TODAY), true);
});

test('isReleased considera disponible lo que sale hoy', () => {
  assert.equal(isReleased('2026-01-05', TODAY), true);
});

test('isReleased no considera disponible lo que sale mañana', () => {
  assert.equal(isReleased('2026-01-06', TODAY), false);
});

test('splitWishlistByRelease mantiene el orden de la API en los disponibles', () => {
  const votes = [vote(1, '2025-12-01'), vote(2, null), vote(3, '2026-01-05'), vote(4, '2020-01-01')];
  const { available, upcoming } = splitWishlistByRelease(votes, TODAY);
  assert.deepEqual(available.map((v) => v.id), [1, 2, 3, 4]);
  assert.deepEqual(upcoming, []);
});

test('splitWishlistByRelease ordena los próximos del más cercano al más lejano', () => {
  const votes = [vote(1, '2026-09-01'), vote(2, '2026-02-01'), vote(3, '2027-01-01'), vote(4, '2025-01-01')];
  const { available, upcoming } = splitWishlistByRelease(votes, TODAY);
  assert.deepEqual(available.map((v) => v.id), [4]);
  assert.deepEqual(upcoming.map((v) => v.id), [2, 1, 3]);
});

test('splitWishlistByRelease sin votos devuelve las dos listas vacías', () => {
  assert.deepEqual(splitWishlistByRelease(undefined, TODAY), { available: [], upcoming: [] });
});
