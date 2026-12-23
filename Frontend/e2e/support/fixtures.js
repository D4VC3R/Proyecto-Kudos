import { test as base, expect } from '@playwright/test';
import { API_URL, APP_URL, DRAMA_ITEM_IDS } from './env.js';

const ALLOWED_ORIGINS = new Set([new URL(API_URL).origin, new URL(APP_URL).origin]);

// El navegador solo habla con la SPA y con la API de los E2E: cualquier otra petición (TMDB, IGDB, mapas,
// imágenes remotas) se corta, para que ningún test dependa de un servicio externo ni lo llame.
export const test = base.extend({
  context: async ({ context }, use) => {
    await context.route(
      (url) => url.protocol.startsWith('http') && !ALLOWED_ORIGINS.has(url.origin),
      (route) => route.abort('blockedbyclient'),
    );
    await use(context);
  },
  // La recompensa diaria se abre sola tras el primer inicio de sesión del día, en cuanto llega su consulta:
  // no es parte de estos flujos, así que se cierra cuando tape lo que el test quiere pulsar.
  page: async ({ page }, use) => {
    await page.addLocatorHandler(page.getByRole('dialog', { name: 'Recompensa diaria' }), async (dialog) => {
      await dialog.getByRole('button', { name: 'Cerrar modal' }).click();
    });
    await use(page);
  },
});

export { expect };

// Datos únicos por llamada: cada test usa su propia cuenta, así no comparten votos ni listas y un reintento
// empieza de cero.
export const newUserData = () => {
  const suffix = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 7)}`;
  return {
    username: `e2e_${suffix}`,
    password: 'contrasena-e2e-1234',
  };
};

// Da de alta una cuenta por la API (sin pasar por el formulario) y devuelve sus credenciales y su código de
// recuperación.
export const registerUser = async (request) => {
  const user = newUserData();
  const response = await request.post(`${API_URL}/api/register`, {
    headers: { Accept: 'application/json' },
    data: {
      ...user,
      password_confirmation: user.password,
      accept_privacy: true,
      age_confirmation: true,
    },
  });
  expect(response.status(), await response.text()).toBe(201);
  const { data } = await response.json();
  return { ...user, recoveryCode: data.recovery_code };
};

// Abre una sesión en la API como la SPA (desde su origen, con la cookie de sesión y XSRF-TOKEN) en el `request` del
// test, sin pasar por el navegador. Devuelve `post` y `put`, que escriben con esa sesión.
export const apiSession = async (request, { username, password }) => {
  const headers = { Accept: 'application/json', Origin: APP_URL, Referer: `${APP_URL}/` };
  // El login cambia el token CSRF: se lee de la cookie en cada escritura.
  const write = async (method, path, data) => {
    const { cookies } = await request.storageState();
    const xsrf = cookies.find((cookie) => cookie.name === 'XSRF-TOKEN');
    return request.fetch(`${API_URL}/api${path}`, {
      method,
      headers: { ...headers, 'X-XSRF-TOKEN': decodeURIComponent(xsrf?.value ?? '') },
      data,
    });
  };

  const post = (path, data) => write('POST', path, data);
  const put = (path, data) => write('PUT', path, data);

  await request.get(`${API_URL}/sanctum/csrf-cookie`, { headers });
  const session = await post('/login', { username, password });
  expect(session.status(), await session.text()).toBe(200);
  return { post, put };
};

// Cuenta que ha valorado los mismos cinco títulos con un 90: con otra igual, tiene afinidad. `request` guarda una sola
// sesión: hay que cerrarla antes de crear la siguiente.
export const createVoter = async (request, settings = {}) => {
  const user = await registerUser(request);
  const api = await apiSession(request, user);
  for (const id of DRAMA_ITEM_IDS) {
    expect((await api.post('/votes', { item_id: id, type: 'vote', rating: 90 })).status()).toBe(201);
  }
  expect((await api.put('/profile', settings)).status()).toBe(200);
  return { ...user, api };
};

// La recompensa diaria se da por recogida, para los tests que usan el teclado: con él no salta el cierre de arriba.
export const skipDailyReward = (page) => page.route(`${API_URL}/api/profile/daily-claim`, (route) => route.fulfill({
  json: { data: { status: 'already_claimed', kudos: 0, streak: 1 }, meta: { server_date: '2000-01-01' } },
}));

// Rellena y envía el formulario de /login. Una cuenta nueva no tiene intereses y pasa por el onboarding: se salta, y eso
// devuelve a la página desde la que se fue a entrar.
export const submitLogin = async (page, { username, password }, { remember = false } = {}) => {
  await page.getByLabel('Nombre de usuario').fill(username);
  await page.getByLabel('Contraseña', { exact: true }).fill(password);
  if (remember) await page.getByLabel('Recordarme').check();
  await page.getByRole('button', { name: 'Iniciar sesión' }).click();

  await expect(page).toHaveURL(/\/onboarding$/);
  await page.getByRole('button', { name: 'Saltar' }).click();
};

export const login = async (page, user, options) => {
  await page.goto('/login');
  await submitLogin(page, user, options);
  await expect(page).toHaveURL(`${APP_URL}/`);
  await expect(userPill(page)).toBeVisible();
};

// La píldora de la cabecera: en escritorio es el botón de «Mi Kudos» y en el móvil, un enlace al perfil.
export const userPill = (page) => page.getByLabel(/kudos, posición/);

export const userMenuButton = (page) => page.getByRole('button', { name: /Abrir Mi Kudos/ });

// Con 15 o 16 años, para no llenar la primera página de «Almas gemelas» de los tests que la miran, que son de adultos.
const CONNECTED = { soulmates_enabled: true, birthdate: `${new Date().getFullYear() - 16}-06-15` };

const userId = (page) => page.evaluate(() => JSON.parse(localStorage.getItem('kudos_session')).state.user.id);

// Página de otra persona, con su propia sesión.
export const openPage = async (browser) => {
  const page = await (await browser.newContext()).newPage();
  await skipDailyReward(page);
  return page;
};

// Dos personas conectadas, cada una con su sesión en su página. `ana` es la de `request`.
export const connectPeople = async ({ page, browser, request }) => {
  const berto = await createVoter(request, CONNECTED);
  expect((await berto.api.post('/logout')).ok()).toBe(true);
  const ana = await createVoter(request, CONNECTED);
  const bertoPage = await openPage(browser);
  await login(page, ana);
  await login(bertoPage, berto);
  ana.id = await userId(page);
  berto.id = await userId(bertoPage);

  expect((await ana.api.post(`/connections/${berto.id}`)).status()).toBe(200);
  expect((await ana.api.post('/logout')).ok()).toBe(true);
  const bertoApi = await apiSession(request, berto);
  expect((await (await bertoApi.post(`/connections/${ana.id}`)).json()).data.status).toBe('connected');
  expect((await bertoApi.post('/logout')).ok()).toBe(true);
  ana.api = await apiSession(request, ana);
  return { ana, berto, bertoPage };
};
