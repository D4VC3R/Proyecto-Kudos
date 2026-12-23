import { test } from 'node:test';
import assert from 'node:assert/strict';
import { needsOnboarding } from '../../src/features/onboarding/onboarding.js';

test('se muestra a una cuenta sin intereses', () => {
  assert.equal(needsOnboarding({ interests: [] }), true);
});

test('no se muestra si ya tiene intereses', () => {
  assert.equal(needsOnboarding({ interests: [{ id: 1 }] }), false);
});

test('no se muestra sin el campo interests', () => {
  assert.equal(needsOnboarding({}), false);
});

test('no se muestra con interests nulo', () => {
  assert.equal(needsOnboarding({ interests: null }), false);
});
