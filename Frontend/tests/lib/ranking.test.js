import { test } from 'node:test';
import assert from 'node:assert/strict';
import { missingKudosText } from '../../src/features/ranking/ranking.js';

test('missingKudosText dice cuánto falta para el puesto anterior', () => {
  assert.equal(missingKudosText({ rank: 47, kudos_to_next: 35 }), 'te faltan 35 para el 46');
  assert.equal(missingKudosText({ rank: 3, kudos_to_next: 1 }), 'te falta 1 para el 2');
});

test('missingKudosText no dice nada a quien va primero', () => {
  assert.equal(missingKudosText({ rank: 1, kudos_to_next: null }), null);
});
