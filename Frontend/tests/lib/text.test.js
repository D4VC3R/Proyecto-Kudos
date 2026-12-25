import { test } from 'node:test';
import assert from 'node:assert/strict';
import { formatDays, formatMissingTitles } from '../../src/lib/text.js';

test('los días van en singular solo con 1', () => {
  assert.equal(formatDays(0), '0 días');
  assert.equal(formatDays(1), '1 día');
  assert.equal(formatDays(2), '2 días');
});

test('los títulos que faltan concuerdan con el verbo', () => {
  assert.equal(formatMissingTitles(1), 'Te falta 1 título');
  assert.equal(formatMissingTitles(10), 'Te faltan 10 títulos');
});
