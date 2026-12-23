import { test } from 'node:test';
import assert from 'node:assert/strict';
import { formatDays } from '../../src/lib/text.js';

test('los días van en singular solo con 1', () => {
  assert.equal(formatDays(0), '0 días');
  assert.equal(formatDays(1), '1 día');
  assert.equal(formatDays(2), '2 días');
});
