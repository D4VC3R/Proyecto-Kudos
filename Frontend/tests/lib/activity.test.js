import { test } from 'node:test';
import assert from 'node:assert/strict';
import { groupActivity } from '../../src/features/follows/activity.js';

const entry = (id, user, type = 'rating', happenedAt = '2026-12-23T12:00:00') => ({
  id, type, user: { id: user }, happened_at: happenedAt,
});

const summary = (entries) => groupActivity(entries).map((group) => group.ratings?.map(({ id }) => id) ?? group.id);

test('groupActivity junta las valoraciones seguidas de la misma persona', () => {
  assert.deepEqual(summary([entry(1, 'ana'), entry(2, 'ana'), entry(3, 'berto'), entry(4, 'ana')]), [[1, 2], [3], [4]]);
});

test('groupActivity no junta reseñas ni listas, que además cortan el grupo', () => {
  assert.deepEqual(
    summary([entry(1, 'ana'), entry(2, 'ana', 'review'), entry(3, 'ana', 'review'), entry(4, 'ana', 'list'), entry(5, 'ana')]),
    [[1], 2, 3, 4, [5]],
  );
});

test('groupActivity separa las valoraciones de días distintos', () => {
  assert.deepEqual(summary([entry(1, 'ana', 'rating', '2026-12-23T00:10:00'), entry(2, 'ana', 'rating', '2026-12-22T23:50:00')]), [[1], [2]]);
});
