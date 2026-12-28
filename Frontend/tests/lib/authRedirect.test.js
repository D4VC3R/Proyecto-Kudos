import { test } from 'node:test';
import assert from 'node:assert/strict';
import { buildAuthLinkState, getReturnPath, isAuthPath } from '../../src/lib/authRedirect.js';

test('isAuthPath reconoce las rutas de autenticación', () => {
  assert.equal(isAuthPath('/login'), true);
  assert.equal(isAuthPath('/forgot-password'), true);
});

test('isAuthPath ignora la barra final', () => {
  assert.equal(isAuthPath('/login/'), true);
});

test('isAuthPath rechaza otras rutas y valores que no son texto', () => {
  assert.equal(isAuthPath('/'), false);
  assert.equal(isAuthPath('/profile'), false);
  assert.equal(isAuthPath(42), false);
});

test('getReturnPath une pathname, search y hash', () => {
  assert.equal(getReturnPath({ pathname: '/profile', search: '?a=1', hash: '#x' }), '/profile?a=1#x');
});

test('getReturnPath vuelve a / sin origen', () => {
  assert.equal(getReturnPath(undefined), '/');
});

test('getReturnPath no admite rutas externas', () => {
  assert.equal(getReturnPath({ pathname: '//evil.com' }), '/');
  assert.equal(getReturnPath({ pathname: 'https://x' }), '/');
});

test('getReturnPath no vuelve a una ruta de autenticación', () => {
  assert.equal(getReturnPath({ pathname: '/login' }), '/');
});

test('getReturnPath no vuelve al onboarding, donde pudo cerrar sesión otra cuenta', () => {
  assert.equal(getReturnPath({ pathname: '/onboarding', search: '?step=import' }), '/');
});

test('buildAuthLinkState usa la página actual fuera de la autenticación', () => {
  const location = { pathname: '/profile', search: '', hash: '' };
  assert.deepEqual(buildAuthLinkState(location), { from: location });
});

test('buildAuthLinkState conserva el origen anterior en /login', () => {
  const from = { pathname: '/ranking', search: '', hash: '' };
  const location = { pathname: '/login', state: { from } };
  assert.equal(buildAuthLinkState(location).from, from);
});

test('buildAuthLinkState usa la página actual en /login sin state', () => {
  const location = { pathname: '/login' };
  assert.equal(buildAuthLinkState(location).from, location);
});
