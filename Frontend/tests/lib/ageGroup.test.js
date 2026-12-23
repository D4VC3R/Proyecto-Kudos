import { test } from 'node:test';
import assert from 'node:assert/strict';
import { getAgeGroup } from '../../src/features/profile/ageGroup.js';

test('getAgeGroup cambia el día en que se cumplen 14 y 18 años', () => {
  const today = '2026-12-22';
  assert.equal(getAgeGroup('2012-12-23', today), null);
  assert.equal(getAgeGroup('2012-12-22', today), 'minor');
  assert.equal(getAgeGroup('2008-12-23', today), 'minor');
  assert.equal(getAgeGroup('2008-12-22', today), 'adult');
  assert.equal(getAgeGroup('', today), null);
  assert.equal(getAgeGroup(null, today), null);
});

test('getAgeGroup un 29 de febrero sin ese día en el año de nacimiento', () => {
  assert.equal(getAgeGroup('2010-02-28', '2028-02-29'), 'adult');
  assert.equal(getAgeGroup('2010-03-01', '2028-02-29'), 'minor');
});
