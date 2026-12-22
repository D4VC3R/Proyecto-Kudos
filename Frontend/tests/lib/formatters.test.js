import assert from 'node:assert/strict';
import { test } from 'node:test';
import { formatScore } from '../../src/lib/formatters.js';

test('formatScore redondea la media a un entero sobre 100', () => {
  assert.equal(formatScore(72.4), 72);
  assert.equal(formatScore(72.5), 73);
  assert.equal(formatScore(100), 100);
});

test('formatScore distingue el 0 de no tener nota', () => {
  assert.equal(formatScore(0), 0);
  assert.equal(formatScore(null), null);
  assert.equal(formatScore(undefined), null);
});
