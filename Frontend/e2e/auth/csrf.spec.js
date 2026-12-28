import { test, expect, login, newUserData, registerUser, sendLoginForm, submitLogin, toast, userMenuButton, userPill } from '../support/fixtures.js';
import { API_URL, APP_URL } from '../support/env.js';

const CSRF_COOKIE_URL = `${API_URL}/sanctum/csrf-cookie`;
const LOGIN_URL = `${API_URL}/api/login`;
const LOGOUT_URL = `${API_URL}/api/logout`;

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

const logout = async (page) => {
  await userMenuButton(page).click();
  await page.getByRole('menuitem', { name: 'Cerrar sesión' }).click();
};

// Un solo test para el arranque, el 419 y las cabeceras: el alta y el login cuentan para el limitador "auth" de la
// API, que comparten todos los tests de la ejecución.
test('pide la cookie XSRF-TOKEN al arrancar y tras un 419, y la envía sin bearer', async ({ page }) => {
  const user = await registerUser();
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
  await page.goto('/login');
  await submitLogin(page, user);
  await expect(page).toHaveURL('/');
  expect(sequence.slice(0, sequence.indexOf('login'))).toEqual(['csrf', 'csrf', 'csrf', 'csrf']);
  expect(sequence.slice(sequence.indexOf('login'))).toEqual(['login', 'csrf', 'login']);

  // Cada respuesta renueva la cookie: se sale sin ninguna petición de la portada a medias.
  await page.reload({ waitUntil: 'networkidle' });
  const logoutRequest = page.waitForRequest((req) => req.url() === LOGOUT_URL && req.method() === 'POST');
  await logout(page);
  const headers = await (await logoutRequest).allHeaders();

  // La credencial es la cookie de sesión: ya no viaja ningún token.
  expect(headers.authorization).toBeUndefined();
  // Se compara con la cookie de la propia petición: la respuesta también la renueva.
  // withCredentials: la petición entre orígenes lleva las cookies de la API.
  expect(headers.cookie).toContain(`XSRF-TOKEN=${encodeURIComponent(headers['x-xsrf-token'])}`);

  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible();
});

test('un segundo 419 seguido no se repite: llega como error', async ({ page }) => {
  // El login nunca llega a la API: no hace falta una cuenta de verdad.
  const sequence = trackAuthRequests(page);

  await page.route(LOGIN_URL, (route) => (
    route.request().method() === 'POST' ? fulfillCsrfMismatch(route) : route.fallback()
  ));

  await page.goto('/login');
  await sendLoginForm(page, newUserData());

  await expect(page.getByText('CSRF token mismatch.')).toBeVisible();
  await expect(page).toHaveURL(/\/login$/);
  expect(sequence.filter((label) => label === 'login')).toHaveLength(2);
});

test('con la sesión caducada, «Recordarme» y lecturas a medias, cerrar sesión la cierra', async ({ page, context }) => {
  await login(page, { ...await registerUser(), remember: true });
  await page.waitForLoadState('networkidle');

  // Deja al navegador como con la sesión caducada: con sus cookies, pero sin la fila de `sessions`.
  const cookies = await context.cookies();
  const xsrf = cookies.find(({ name }) => name === 'XSRF-TOKEN');
  const closed = await context.request.post(LOGOUT_URL, {
    headers: { Accept: 'application/json', Origin: APP_URL, 'X-XSRF-TOKEN': decodeURIComponent(xsrf.value) },
  });
  expect(closed.status()).toBe(200);
  await context.addCookies(cookies);

  // Las lecturas llegan a la API entre el token nuevo y el segundo intento, que es cuando borran la sesión de ese token.
  // Si la SPA las espera antes de repetir, no hay segundo intento que las suelte: las suelta el tiempo.
  const reads = Promise.withResolvers();
  await page.route(`${API_URL}/api/**`, async (route) => {
    if (route.request().method() === 'GET') await reads.promise;
    await route.fallback();
  });
  let attempts = 0;
  await page.route(LOGOUT_URL, async (route) => {
    if (route.request().method() !== 'POST') return route.fallback();
    attempts += 1;
    if (attempts === 1) {
      setTimeout(reads.resolve, 1000);
      return fulfillCsrfMismatch(route);
    }
    reads.resolve();
    await firstRead;
    return route.fallback();
  });

  const firstRead = page.waitForResponse((res) => res.url().startsWith(`${API_URL}/api/`) && res.request().method() === 'GET');
  await page.goto('/');
  await logout(page);

  await expect(toast(page, 'Sesión cerrada')).toBeVisible();
  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible();
  await page.waitForLoadState('networkidle');
  const profile = await context.request.get(`${API_URL}/api/profile/minimal`, { headers: { Accept: 'application/json', Origin: APP_URL } });
  expect(profile.status()).toBe(401);
});

test('si la API no cierra la sesión, la web no dice que has salido', async ({ page }) => {
  await login(page, await registerUser());
  await page.route(LOGOUT_URL, (route) => (
    route.request().method() === 'POST' ? fulfillCsrfMismatch(route) : route.fallback()
  ));

  await logout(page);

  await expect(toast(page, 'No se ha podido cerrar la sesión. Inténtalo de nuevo.')).toBeVisible();
  await expect(userPill(page)).toBeVisible();
});
