import { test } from 'node:test';
import assert from 'node:assert/strict';
import { missingKudosText } from '../../src/features/ranking/ranking.js';

test('missingKudosText cuenta un kudos de más, porque en un empate va antes la cuenta más antigua', () => {
  assert.equal(missingKudosText({ rank: 47, total_kudos: 60, previous_kudos: 94 }), 'te faltan 35 para el 46');
  assert.equal(missingKudosText({ rank: 3, total_kudos: 50, previous_kudos: 50 }), 'te falta 1 para el 2');
});

test('missingKudosText no dice nada a quien va primero', () => {
  assert.equal(missingKudosText({ rank: 1, total_kudos: 50, previous_kudos: null }), null);
});
