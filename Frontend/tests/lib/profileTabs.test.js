import { test } from 'node:test';
import assert from 'node:assert/strict';
import { getProfileTabPath, resolveProfileTab } from '../../src/features/profile/profileTabs.js';

const IDS = ['info', 'proposals', 'votes', 'stats', 'privacy'];

test('sin segmento abre la pestaña por defecto', () => {
  assert.equal(resolveProfileTab(undefined, IDS), 'info');
});

test('acepta una pestaña conocida', () => {
  assert.equal(resolveProfileTab('votes', IDS), 'votes');
});

test('rechaza una pestaña desconocida', () => {
  assert.equal(resolveProfileTab('nope', IDS), null);
});

test('la pestaña por defecto vive en /profile', () => {
  assert.equal(getProfileTabPath('info'), '/profile');
});

test('el resto de pestañas llevan su segmento', () => {
  assert.equal(getProfileTabPath('proposals'), '/profile/proposals');
});
