import { afterEach, test } from 'node:test';
import assert from 'node:assert/strict';
import { getPushEndpoint, getPushStatus } from '../../src/lib/push.js';

const ENDPOINT = 'https://push.test/1';
const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X)';
const original = Object.getOwnPropertyDescriptor(globalThis, 'navigator');

// Un navegador con avisos push. `getSubscription` da su suscripción.
const setBrowser = ({ userAgent = '', permission = 'default', isSupported = true, isInstalled = false, getSubscription = async () => null } = {}) => {
  const serviceWorker = { getRegistration: async () => ({ pushManager: { getSubscription } }) };
  Object.defineProperty(globalThis, 'navigator', { configurable: true, value: { userAgent, ...(isSupported && { serviceWorker }) } });
  globalThis.Notification = { permission };
  globalThis.window = { matchMedia: () => ({ matches: isInstalled }), ...(isSupported && { PushManager: {}, Notification: {} }) };
};

afterEach(() => {
  Object.defineProperty(globalThis, 'navigator', original);
  delete globalThis.Notification;
  delete globalThis.window;
});

test('el estado de los avisos dice qué se puede hacer en este navegador', async () => {
  const getSubscription = async () => ({ endpoint: ENDPOINT });
  const cases = [
    ['inactive', {}],
    // Con el permiso de antes, pero sin suscripción: tras cerrar sesión.
    ['inactive', { permission: 'granted' }],
    ['active', { permission: 'granted', getSubscription }],
    ['denied', { permission: 'denied', getSubscription }],
    ['unsupported', { isSupported: false }],
    ['install', { isSupported: false, userAgent: IPHONE }],
    // Ya instalada, el iOS es anterior al que los admite.
    ['unsupported', { isSupported: false, userAgent: IPHONE, isInstalled: true }],
  ];
  for (const [status, browser] of cases) {
    setBrowser(browser);
    assert.equal(await getPushStatus(), status, JSON.stringify(browser));
  }
});

test('la dirección para cerrar sesión no falla ni se hace esperar', async () => {
  setBrowser({ getSubscription: async () => ({ endpoint: ENDPOINT }) });
  assert.equal(await getPushEndpoint(), ENDPOINT);
  setBrowser({ isSupported: false });
  assert.equal(await getPushEndpoint(), null);
  setBrowser({ getSubscription: async () => { throw new Error('AbortError'); } });
  assert.equal(await getPushEndpoint(), null);
  setBrowser({ getSubscription: () => new Promise(() => {}) });
  assert.equal(await getPushEndpoint(), null);
});
