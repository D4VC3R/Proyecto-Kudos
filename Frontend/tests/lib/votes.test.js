import { test } from 'node:test';
import assert from 'node:assert/strict';
import { VOTE_LEVELS } from '../../src/lib/constants.js';
import { getScoreLevel, getVoteType } from '../../src/lib/votes.js';

test('getScoreLevel devuelve el nivel de cada nota de los botones', () => {
  for (const level of VOTE_LEVELS) assert.equal(getScoreLevel(level.score), level);
});

test('getScoreLevel redondea las notas antiguas como el reparto de la API', () => {
  assert.equal(getScoreLevel(0).score, 2);
  assert.equal(getScoreLevel(6.5).score, 6);
  assert.equal(getScoreLevel(7).score, 8);
  assert.equal(getScoreLevel(9.5).score, 10);
});

test('getScoreLevel sin nota no marca ningún nivel', () => {
  assert.equal(getScoreLevel(null), null);
  assert.equal(getScoreLevel(undefined), null);
});

test('getVoteType trata el skip heredado como «No me interesa»', () => {
  assert.equal(getVoteType({ type: 'skip' }), 'not_interested');
  assert.equal(getVoteType({ type: 'want' }), 'want');
  assert.equal(getVoteType(undefined), null);
});
