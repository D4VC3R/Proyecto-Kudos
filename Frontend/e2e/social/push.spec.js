import { devices } from '@playwright/test';
import {
  test, expect, apiSession, connectPeople, content, expectAccessible, holdResponse, login, recordWrites, registerUser, sendLoginForm,
  storeMode, toast, userMenuButton,
} from '../support/fixtures.js';
import { API_URL, VOTE_ITEM } from '../support/env.js';

// Avisos push. El permiso y la suscripción del navegador se simulan, y las rutas de la API que piden claves también: en
// los E2E no las tiene.

const SETTINGS_PATH = '/profile/settings';
const ENDPOINT = 'https://push.test/dispositivo';
const SUBSCRIPTION = { endpoint: ENDPOINT, keys: { p256dh: 'clave', auth: 'secreto' } };

const pushSection = (page) => page.getByRole('region', { name: 'Notificaciones', exact: true });
// Exacto: si no, también encuentra «Desactivar en este dispositivo».
const activateButton = (page) => pushSection(page).getByRole('button', { name: 'Activar en este dispositivo', exact: true });
const deactivateButton = (page) => pushSection(page).getByRole('button', { name: 'Desactivar en este dispositivo' });
const typeSwitches = (page) => pushSection(page).getByRole('group', { name: 'De qué te avisamos en todos tus dispositivos' })
  .getByRole('switch');
const pushOffer = (page) => page.getByRole('region', { name: /^¿Te avisamos cuando/ });

// Un servidor con claves. Al dar de alta el dispositivo guarda en el perfil lo mismo que la API.
const simulateServer = async (page, user) => {
  const api = await apiSession(user);
  await page.route(`${API_URL}/api/push`, (route) => route.fulfill({ json: { data: { public_key: 'clave-publica' } } }));
  await page.route(`${API_URL}/api/push/subscriptions`, async (route) => {
    const isActivated = route.request().method() === 'POST';
    if (isActivated) {
      await api.put('/profile', { push_connections: true, push_messages: true, push_releases: true, push_offer_dismissed: true });
    }
    await route.fulfill({ json: { data: null, message: `Avisos ${isActivated ? 'activados' : 'desactivados'} en este dispositivo.` } });
  });
};

// El permiso y la suscripción, que duran lo que la pestaña. `answer` es lo que se contesta al navegador.
const simulateBrowser = (page, { answer = 'granted', isActive = false } = {}) => page.addInitScript(({ initial, granted, subscription }) => {
  const read = () => JSON.parse(sessionStorage.getItem('e2e.push')) ?? initial;
  const write = (patch) => sessionStorage.setItem('e2e.push', JSON.stringify({ ...read(), ...patch }));
  const current = () => (read().isSubscribed ? {
    endpoint: subscription.endpoint,
    toJSON: () => subscription,
    unsubscribe: async () => { write({ isSubscribed: false }); return true; },
  } : null);

  Object.defineProperty(Notification, 'permission', { get: () => read().permission });
  Notification.requestPermission = async () => {
    write({ permission: granted, requests: read().requests + 1 });
    return granted;
  };
  PushManager.prototype.getSubscription = async () => current();
  PushManager.prototype.subscribe = async () => { write({ isSubscribed: true }); return current(); };
  window.readPush = read;
}, {
  initial: { permission: isActive ? 'granted' : 'default', isSubscribed: isActive, requests: 0 },
  granted: answer,
  subscription: SUBSCRIPTION,
});

const permissionRequests = (page) => page.evaluate(() => window.readPush().requests);
const isSubscribed = (page) => page.evaluate(() => window.readPush().isSubscribed);

// Una cuenta nueva con la sesión abierta, en un servidor con claves.
const enter = async (page, browserOptions) => {
  const user = await registerUser();
  await simulateServer(page, user);
  await simulateBrowser(page, browserOptions);
  await login(page, user);
  return user;
};

test('en «Ajustes» se activan en este dispositivo, se elige de qué y se desactivan', async ({ page }) => {
  await enter(page);
  const writes = recordWrites(page, '/push');
  await page.goto(`${SETTINGS_PATH}#notifications`);
  await expect(pushSection(page)).toBeFocused();
  await expect(typeSwitches(page)).toHaveCount(0);
  expect(await permissionRequests(page)).toBe(0);

  await activateButton(page).press('Enter');
  await expect(toast(page, 'Avisos activados en este dispositivo.')).toBeVisible();
  await expect(typeSwitches(page)).toHaveCount(3);
  for (const typeSwitch of await typeSwitches(page).all()) await expect(typeSwitch).toBeChecked();
  expect(await permissionRequests(page)).toBe(1);

  await pushSection(page).getByRole('switch', { name: 'Mensajes' }).click();
  await expect(toast(page, 'Has desactivado «Mensajes».')).toBeVisible();
  await page.reload();
  await expect(pushSection(page).getByRole('switch', { name: 'Mensajes' })).not.toBeChecked();
  await expect(pushSection(page).getByRole('switch', { name: 'Conexiones nuevas' })).toBeChecked();

  await deactivateButton(page).click();
  await expect(activateButton(page)).toBeVisible();
  expect(await isSubscribed(page)).toBe(false);
  expect(writes).toEqual([['POST', SUBSCRIPTION], ['DELETE', { endpoint: ENDPOINT }]]);
});

test('si el servidor no guarda el dispositivo, no queda como activado', async ({ page }) => {
  await enter(page);
  await page.route(`${API_URL}/api/push/subscriptions`, (route) => route.abort());
  await page.goto(SETTINGS_PATH);
  await activateButton(page).click();
  await expect(toast(page, 'No se ha podido')).toBeVisible();
  await expect(activateButton(page)).toBeEnabled();
  expect(await isSubscribed(page)).toBe(false);
});

for (const mode of ['light', 'dark']) {
  test(`en modo ${mode === 'light' ? 'claro' : 'oscuro'}, el apartado y la oferta caben en 320 px y no tienen fallos de axe`, async ({ page }) => {
    await storeMode(page, mode);
    await page.setViewportSize({ width: 320, height: 640 });
    const user = await enter(page);
    await (await apiSession(user)).post('/votes', { item_id: VOTE_ITEM.id, type: 'want' });

    await page.goto('/wishlist');
    await expect(pushOffer(page)).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    await expectAccessible(page, '#contenido');

    await page.goto(SETTINGS_PATH);
    await activateButton(page).click();
    await expect(typeSwitches(page)).toHaveCount(3);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    await expectAccessible(page, '#contenido');
  });
}

test('con el permiso denegado explica cómo cambiarlo, y no se pierde el foco', async ({ page }) => {
  await enter(page, { answer: 'denied' });
  await page.goto(SETTINGS_PATH);
  await activateButton(page).press('Enter');
  await expect(pushSection(page)).toContainText('Has bloqueado las notificaciones de Kudos en este navegador.');
  await expect(pushSection(page).getByRole('button')).toHaveCount(0);
  await expect(pushSection(page).locator(':focus')).toHaveCount(1);
  await expectAccessible(page, '#contenido');
});

const removePush = (page) => page.addInitScript(() => { delete window.PushManager; });

test('un navegador sin soporte lo dice, y la wishlist no lo ofrece', async ({ page }) => {
  const user = await enter(page);
  await (await apiSession(user)).post('/votes', { item_id: VOTE_ITEM.id, type: 'want' });
  await removePush(page);
  await page.goto(SETTINGS_PATH);
  await expect(pushSection(page)).toContainText('Este navegador no admite notificaciones.');
  await page.goto('/wishlist');
  await expect(page.getByRole('article', { name: VOTE_ITEM.name })).toBeVisible();
  await expect(pushOffer(page)).toHaveCount(0);
});

test.describe('en un iPhone', () => {
  const { userAgent, viewport } = devices['iPhone 15'];
  test.use({ userAgent, viewport });

  test('sin instalar Kudos, lleva a cómo instalarlo', async ({ page }) => {
    await enter(page);
    await removePush(page);
    await page.goto(SETTINGS_PATH);
    await expect(pushSection(page)).toContainText('solo funcionan con Kudos instalado');
    await expectAccessible(page, '#contenido');
    await pushSection(page).getByRole('link', { name: 'Cómo instalar Kudos' }).click();
    await expect(page.getByRole('region', { name: 'Instalar Kudos', exact: true })).toBeFocused();
  });
});

test('si el servidor no tiene claves, no aparece nada', async ({ page }) => {
  const user = await registerUser();
  await (await apiSession(user)).post('/votes', { item_id: VOTE_ITEM.id, type: 'want' });
  await simulateBrowser(page);
  await login(page, user);
  await page.goto('/wishlist');
  await expect(page.getByRole('article', { name: VOTE_ITEM.name })).toBeVisible();
  await expect(pushOffer(page)).toHaveCount(0);
  await page.goto(SETTINGS_PATH);
  await expect(page.getByRole('region', { name: 'Privacidad y datos' })).toBeVisible();
  await expect(pushSection(page)).toHaveCount(0);
});

test('«Mensajes» lo ofrece una vez: al cerrarlo no vuelve a salir, tampoco en la wishlist', async ({ page, browser }) => {
  const { ana, berto } = await connectPeople({ page, browser });
  await berto.api.post(`/conversations/${ana.id}/messages`, { client_id: crypto.randomUUID(), body: 'Hola' });
  await ana.api.post('/votes', { item_id: VOTE_ITEM.id, type: 'want' });
  await simulateServer(page, ana);
  await simulateBrowser(page);
  await page.goto('/mensajes');
  await expect(page.getByRole('list', { name: 'Conversaciones' }).getByRole('link', { name: berto.username })).toBeVisible();
  await expectAccessible(page, '#contenido');

  await pushOffer(page).getByRole('button', { name: 'No volver a mostrar' }).press('Enter');
  await expect(pushOffer(page)).toHaveCount(0);
  await expect(content(page)).toBeFocused();
  expect(await permissionRequests(page)).toBe(0);

  await page.goto('/wishlist');
  await expect(page.getByRole('article', { name: VOTE_ITEM.name })).toBeVisible();
  await expect(pushOffer(page)).toHaveCount(0);
});

test('la wishlist lo ofrece a la vez que sus títulos, y al activarlo desaparece', async ({ page }) => {
  const user = await enter(page);
  await (await apiSession(user)).post('/votes', { item_id: VOTE_ITEM.id, type: 'want' });
  const release = await holdResponse(page, `${API_URL}/api/push`);
  const votes = page.waitForResponse((response) => response.url().includes('/api/votes/my-votes'));
  await page.goto('/wishlist');
  await votes;
  await expect(page.getByRole('article', { name: VOTE_ITEM.name })).toHaveCount(0);
  release();
  await expect(page.getByRole('article', { name: VOTE_ITEM.name })).toBeVisible();
  await expect(pushOffer(page)).toBeVisible();

  await pushOffer(page).getByRole('button', { name: 'Activar avisos' }).press('Enter');
  await expect(toast(page, 'Avisos activados en este dispositivo.')).toBeVisible();
  await expect(pushOffer(page)).toHaveCount(0);
  await expect(content(page)).toBeFocused();
  expect(await permissionRequests(page)).toBe(1);
});

test('si se deniega el permiso desde la oferta, remite a «Ajustes»', async ({ page }) => {
  const user = await enter(page, { answer: 'denied' });
  await (await apiSession(user)).post('/votes', { item_id: VOTE_ITEM.id, type: 'want' });
  await page.goto('/wishlist');
  await pushOffer(page).getByRole('button', { name: 'Activar avisos' }).press('Enter');
  await expect(toast(page, 'Has bloqueado las notificaciones. En «Ajustes» te explicamos cómo permitirlas.')).toBeVisible();
  await expect(pushOffer(page)).toHaveCount(0);
  await expect(content(page)).toBeFocused();
});

test('al cerrar sesión se da de baja el dispositivo, en la API y en el navegador', async ({ page }) => {
  await enter(page, { isActive: true });
  const writes = recordWrites(page, '/logout');
  await userMenuButton(page).click();
  await page.getByRole('menuitem', { name: 'Cerrar sesión' }).click();
  await expect(toast(page, 'Sesión cerrada')).toBeVisible();
  expect(writes).toEqual([['POST', { push_endpoint: ENDPOINT }]]);
  await expect.poll(() => isSubscribed(page)).toBe(false);
});

// Una cuenta con los avisos activados a la que le caduca la sesión, ya en el login.
const enterAndExpire = async (page) => {
  const user = await enter(page, { isActive: true });
  expect(await isSubscribed(page)).toBe(true);
  // Con la página cerrada: la respuesta de una petición a medias volvería a dejar la cookie.
  await page.goto('about:blank');
  await page.context().clearCookies();
  await page.goto(SETTINGS_PATH);
  await expect(page).toHaveURL(/\/login$/);
  await expect.poll(() => isSubscribed(page)).toBe(false);
  return user;
};

test('si la sesión ha caducado se anula la suscripción, y vuelve al entrar con la misma cuenta', async ({ page }) => {
  const user = await enterAndExpire(page);
  const writes = recordWrites(page, '/push');
  // Equivocarse de contraseña también es un 401, y no debe hacer que se olvide.
  await sendLoginForm(page, { ...user, password: 'Equivocada-1' });
  await expect(toast(page, 'Credenciales inválidas.')).toBeVisible();
  await sendLoginForm(page, user);
  await expect(page).not.toHaveURL(/\/login$/);
  await expect.poll(() => isSubscribed(page)).toBe(true);
  await expect.poll(() => writes).toEqual([['POST', SUBSCRIPTION]]);
  expect(await permissionRequests(page)).toBe(0);
});

test('si la sesión ha caducado y entra otra cuenta, no recibe los avisos', async ({ page }) => {
  await enterAndExpire(page);
  const writes = recordWrites(page, '/push');
  await sendLoginForm(page, await registerUser());
  await expect(page.getByText('Paso 1 de 5', { exact: true })).toBeVisible();
  expect(await isSubscribed(page)).toBe(false);
  expect(writes).toEqual([]);
});

test('«Cómo funciona» lo cuenta y lleva al apartado de «Ajustes»', async ({ page }) => {
  await enter(page);
  await page.goto('/como-funciona');
  await pushSection(page).getByRole('link', { name: 'Activar las notificaciones' }).click();
  await expect(pushSection(page)).toBeFocused();
  await expect(activateButton(page)).toBeVisible();
});

// El navegador de los tests no enseña notificaciones: aquí se llama a lo que hace el service worker al tocar una, y el
// resto se comprueba en tests/config/pwa.test.js.
test('al tocar un aviso, la pestaña abierta cambia de página sin recargarse', async ({ page, context }) => {
  await login(page, await registerUser());
  await page.evaluate(async () => { await navigator.serviceWorker.ready; window.isSameDocument = true; });
  const [serviceWorker] = context.serviceWorkers();
  // `focus()` falla porque nadie ha tocado un aviso de verdad.
  await serviceWorker.evaluate("openPage('/como-funciona').catch(() => undefined)");
  await expect(page).toHaveURL(/\/como-funciona$/);
  await expect(content(page).getByRole('heading', { level: 1 })).toContainText('Cómo funciona');
  expect(await page.evaluate(() => window.isSameDocument)).toBe(true);
});
