import { test } from 'node:test';
import assert from 'node:assert/strict';
import { getProfileRedirect, getProfileTabPath, resolveProfileTab } from '../../src/features/profile/profileTabs.js';

test('sin segmento abre la pestaña por defecto', () => {
  assert.equal(resolveProfileTab(undefined), 'info');
});

test('acepta una pestaña conocida', () => {
  assert.equal(resolveProfileTab('votes'), 'votes');
});

test('rechaza una pestaña desconocida', () => {
  assert.equal(resolveProfileTab('nope'), null);
});

test('la pestaña por defecto vive en /profile', () => {
  assert.equal(getProfileTabPath('info'), '/profile');
});

test('el resto de pestañas llevan su segmento', () => {
  assert.equal(getProfileTabPath('proposals'), '/profile/proposals');
});

test('las pestañas que ahora son secciones llevan a la suya en «Ajustes»', () => {
  assert.equal(getProfileRedirect('platforms'), '/profile/settings#platforms');
  assert.equal(getProfileRedirect('privacy'), '/profile/settings#privacy');
});

test('una pestaña que no existe lleva al perfil', () => {
  assert.equal(getProfileRedirect('nope'), '/profile');
});
