import { test } from 'node:test';
import assert from 'node:assert/strict';
import { groupByDay, joinRewardLabels } from '../../src/features/rewards/kudos.js';

test('joinRewardLabels junta los motivos en una frase', () => {
  const labels = (...values) => joinRewardLabels(values.map((label) => ({ label })));

  assert.equal(labels('Primera valoración en Series'), 'Primera valoración en Series');
  assert.equal(
    labels('Título valorado', 'Título de tu wishlist', 'Primera valoración en Series'),
    'Título valorado, título de tu wishlist y primera valoración en Series',
  );
});

test('groupByDay reparte los movimientos por día, y nombra hoy y ayer', () => {
  const movement = (id, createdAt) => ({ id, created_at: createdAt });
  const days = groupByDay([
    movement(1, '2027-01-01T10:00:00'),
    movement(2, '2027-01-01T00:05:00'),
    movement(3, '2026-12-31T23:55:00'),
    movement(4, '2026-12-24T12:00:00'),
  ], new Date('2027-01-01T18:00:00'));

  assert.deepEqual(days.map(({ title, movements }) => [title, movements.map(({ id }) => id)]), [
    ['Hoy', [1, 2]],
    ['Ayer', [3]],
    ['24 de diciembre de 2026', [4]],
  ]);
});
