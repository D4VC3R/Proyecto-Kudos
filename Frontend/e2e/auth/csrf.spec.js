import { test, expect, login, newUserData, registerUser, userMenuButton } from '../support/fixtures.js';
import { API_URL, APP_URL } from '../support/env.js';

const CSRF_COOKIE_URL = `${API_URL}/sanctum/csrf-cookie`;
const LOGIN_URL = `${API_URL}/api/login`;

// La API de los E2E y la SPA están en el mismo host con distinto puerto: orígenes distintos del mismo *site*, como
// kudos.dcerdan.es y api.kudos.dcerdan.es en producción. Las cookies no distinguen puertos, así que la SPA lee la
// XSRF-TOKEN que pone la API, igual que con SESSION_DOMAIN=.kudos.dcerdan.es.

// Un 419 simulado necesita las cabeceras CORS con credenciales, o el navegador no deja a la SPA leerlo.
const fulfillCsrfMismatch = (route) => route.fulfill({
  status: 419,
  contentType: 'application/json',
  headers: { 'Access-Control-Allow-Origin': APP_URL, 'Access-Control-Allow-Credentials': 'true' },
  body: JSON.stringify({ error: { code: 'csrf_token_mismatch', message: 'CSRF token mismatch.' } }),
});

// Apunta, en orden, las peticiones a la cookie CSRF y los POST del login.
const trackAuthRequests = (page) => {
  const sequence = [];
  page.on('request', (request) => {
    if (request.url() === CSRF_COOKIE_URL) sequence.push('csrf');
    if (request.url() === LOGIN_URL && request.method() === 'POST') sequence.push('login');
  });
  return sequence;
};

// Un solo test para el arranque, el 419 y las cabeceras: el alta y el login cuentan para el limitador "auth" de la
// API, que comparten todos los tests de la ejecución.
test('pide la cookie XSRF-TOKEN al arrancar y tras un 419, y la envía sin bearer', async ({ page, request }) => {
  const user = await registerUser(request);
  const sequence = trackAuthRequests(page);

  let mismatches = 1;
  await page.route(LOGIN_URL, (route) => {
    if (route.request().method() !== 'POST' || mismatches === 0) return route.fallback();
    mismatches -= 1;
    return fulfillCsrfMismatch(route);
  });

  const csrfResponse = page.waitForResponse(CSRF_COOKIE_URL);
  await page.goto('/');
  expect((await csrfResponse).status()).toBe(204);

  const xsrfCookie = (await page.context().cookies(API_URL)).find((cookie) => cookie.name === 'XSRF-TOKEN');
  expect(xsrfCookie).toBeDefined();
  // La SPA la puede leer: no es httpOnly y vale para su origen.
  expect(await page.evaluate(() => document.cookie)).toContain('XSRF-TOKEN=');

  // Las lecturas no llevan X-XSRF-TOKEN: sin sesión, esa cabecera forzaría un preflight CORS en cada URL.
  const readRequest = page.waitForRequest((req) => req.url().startsWith(`${API_URL}/api/`) && req.method() === 'GET');
  await page.reload();
  const readHeaders = await (await readRequest).allHeaders();
  expect(readHeaders['x-xsrf-token']).toBeUndefined();
  expect(readHeaders.cookie).toContain('XSRF-TOKEN=');

  // Cada carga de la SPA (`/`, la recarga y `/login`) y el envío del login piden la cookie; el 419 la vuelve a pedir
  // antes de repetir el login, que ya entra.
  await login(page, user);
  expect(sequence.slice(0, sequence.indexOf('login'))).toEqual(['csrf', 'csrf', 'csrf', 'csrf']);
  expect(sequence.slice(sequence.indexOf('login'))).toEqual(['login', 'csrf', 'login']);

  const logoutRequest = page.waitForRequest((req) => req.url() === `${API_URL}/api/logout` && req.method() === 'POST');
  await userMenuButton(page).click();
  await page.getByRole('menuitem', { name: 'Cerrar sesión' }).click();
  const headers = await (await logoutRequest).allHeaders();

  // La credencial es la cookie de sesión: ya no viaja ningún token.
  expect(headers.authorization).toBeUndefined();
  const currentXsrf = (await page.context().cookies(API_URL)).find((cookie) => cookie.name === 'XSRF-TOKEN');
  expect(headers['x-xsrf-token']).toBe(decodeURIComponent(currentXsrf.value));
  // withCredentials: la petición entre orígenes lleva las cookies de la API.
  expect(headers.cookie).toContain('XSRF-TOKEN=');

  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible();
});

test('un segundo 419 seguido no se repite: llega como error', async ({ page }) => {
  // El login nunca llega a la API: no hace falta una cuenta de verdad.
  const user = newUserData();
  const sequence = trackAuthRequests(page);

  await page.route(LOGIN_URL, (route) => (
    route.request().method() === 'POST' ? fulfillCsrfMismatch(route) : route.fallback()
  ));

  await page.goto('/login');
  await page.getByLabel('Nombre de usuario').fill(user.username);
  await page.getByLabel('Contraseña', { exact: true }).fill(user.password);
  await page.getByRole('button', { name: 'Iniciar sesión' }).click();

  await expect(page.getByText('CSRF token mismatch.')).toBeVisible();
  await expect(page).toHaveURL(/\/login$/);
  expect(sequence.filter((label) => label === 'login')).toHaveLength(2);
});
