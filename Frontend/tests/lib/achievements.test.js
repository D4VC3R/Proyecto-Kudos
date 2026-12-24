import { test } from 'node:test';
import assert from 'node:assert/strict';
import { getLatestDate, getNewAchievements } from '../../src/features/rewards/achievements.js';

const notification = (id, kind, time, isRead = false) => ({
  id, kind, is_read: isRead, created_at: `2026-12-24T${time}:00+00:00`,
});

test('getNewAchievements se queda con los niveles y las insignias nuevos y sin leer', () => {
  const notifications = [
    notification('nivel', 'level_reached', '10:05'),
    notification('insignia', 'badge_earned', '10:05'),
    notification('seguidor', 'new_follower', '10:05'),
    // Sale al leer otro aviso, pero no es nuevo.
    notification('antigua', 'badge_earned', '09:00'),
    notification('leida', 'badge_earned', '10:06', true),
  ];

  const achievements = getNewAchievements(notifications, '2026-12-24T10:00:00+00:00');
  assert.deepEqual(achievements.map(({ id }) => id), ['nivel', 'insignia']);
});

test('getLatestDate no depende del orden del listado, ni retrocede', () => {
  const notifications = [notification('sin leer', 'badge_earned', '09:00'), notification('leida', 'new_follower', '10:00', true)];

  assert.equal(getLatestDate(notifications, ''), '2026-12-24T10:00:00+00:00');
  assert.equal(getLatestDate(notifications, '2026-12-24T11:00:00+00:00'), '2026-12-24T11:00:00+00:00');
  assert.equal(getLatestDate([], ''), '');
});
