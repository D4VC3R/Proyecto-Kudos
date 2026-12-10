import { test } from 'node:test';
import assert from 'node:assert/strict';
import { needsOnboarding } from '../../src/lib/onboarding.js';

test('se muestra a una cuenta verificada sin intereses', () => {
  assert.equal(needsOnboarding({ email_verified_at: '2026-01-01T00:00:00Z', interests: [] }), true);
});

test('is_verified también cuenta como verificada', () => {
  assert.equal(needsOnboarding({ is_verified: true, interests: [] }), true);
});

test('no se muestra si ya tiene intereses', () => {
  assert.equal(needsOnboarding({ email_verified_at: '2026-01-01T00:00:00Z', interests: [{ id: 1 }] }), false);
});

test('no se muestra a una cuenta sin verificar', () => {
  assert.equal(needsOnboarding({ interests: [] }), false);
});

test('no se muestra sin el campo interests', () => {
  assert.equal(needsOnboarding({ email_verified_at: '2026-01-01T00:00:00Z' }), false);
});

test('no se muestra con interests nulo', () => {
  assert.equal(needsOnboarding({ email_verified_at: '2026-01-01T00:00:00Z', interests: null }), false);
});
