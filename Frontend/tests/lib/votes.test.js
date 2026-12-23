import { test } from 'node:test';
import assert from 'node:assert/strict';
import { getVoteType } from '../../src/features/votes/votes.js';

test('getVoteType trata el skip heredado como «No me interesa»', () => {
  assert.equal(getVoteType({ type: 'skip' }), 'not_interested');
  assert.equal(getVoteType({ type: 'want' }), 'want');
  assert.equal(getVoteType(undefined), null);
});
