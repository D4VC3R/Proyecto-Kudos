import AxeBuilder from '@axe-core/playwright';
import { test as base, expect, request as playwrightRequest } from '@playwright/test';
import { API_URL, APP_URL, DRAMA_ITEMS } from './env.js';

const ALLOWED_ORIGINS = new Set([new URL(API_URL).origin, new URL(APP_URL).origin]);

// El navegador solo habla con la SPA y con la API de los E2E: cualquier otra petición (TMDB, IGDB, mapas,
// imágenes remotas) se corta, para que ningún test dependa de un servicio externo ni lo llame.
const blockExternalRequests = (context) => context.route(
  (url) => url.protocol.startsWith('http') && !ALLOWED_ORIGINS.has(url.origin),
  (route) => route.abort('blockedbyclient'),
);

// La recompensa diaria se abre sola tras el primer inicio de sesión del día y no es parte de estos flujos: se da por
// recogida. El test que la prueba registra después su propia ruta, que es la que vale; el que abre otra pestaña la llama
// también en ella.
export const skipDailyReward = (page) => page.route(`${API_URL}/api/profile/daily-claim`, (route) => route.fulfill({
  json: { data: { status: 'already_claimed', kudos: 0, streak: 1 }, meta: { server_date: '2000-01-01' } },
}));

const apiContexts = [];
const openedPages = [];

// Sin esto, una petición que siga en una ruta simulada al cerrar la página hace fallar el test ya terminado.
const stopRoutes = (page) => page.unrouteAll({ behavior: 'ignoreErrors' });

const newApiContext = async (extraHTTPHeaders) => {
  const context = await playwrightRequest.newContext({ extraHTTPHeaders: { Accept: 'application/json', ...extraHTTPHeaders } });
  apiContexts.push(context);
  return context;
};

export const test = base.extend({
  context: async ({ context }, use) => {
    await blockExternalRequests(context);
    await use(context);
    await Promise.all(openedPages.splice(0).map(async (page) => {
      await stopRoutes(page);
      await page.context().close();
    }));
    await Promise.all(apiContexts.splice(0).map((apiContext) => apiContext.dispose()));
  },
  page: async ({ page }, use) => {
    await skipDailyReward(page);
    await use(page);
    await stopRoutes(page);
  },
});

export { expect };

// Página de otra persona, con sus propias cookies.
export const openPage = async (browser, options) => {
  const context = await browser.newContext(options);
  await blockExternalRequests(context);
  const page = await context.newPage();
  openedPages.push(page);
  await skipDailyReward(page);
  return page;
};

// Datos únicos por llamada: cada test usa su propia cuenta, así no comparten votos ni listas y un reintento
// empieza de cero.
export const newUserData = () => {
  const suffix = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 7)}`;
  return {
    username: `e2e_${suffix}`,
    password: 'contrasena-e2e-1234',
  };
};

// Cuerpo de una respuesta que tiene que ser correcta.
const dataOf = async (response) => {
  const body = await response.text();
  expect(response.ok(), `${response.status()} ${response.url()}: ${body}`).toBe(true);
  return body ? JSON.parse(body).data : null;
};

// Da de alta una cuenta por la API (sin pasar por el formulario) y devuelve sus credenciales, su id y su código de
// recuperación.
export const registerUser = async () => {
  const user = newUserData();
  const context = await newApiContext();
  const { user: { id }, recovery_code: recoveryCode } = await dataOf(await context.post(`${API_URL}/api/register`, {
    data: { ...user, password_confirmation: user.password, accept_privacy: true, age_confirmation: true },
  }));
  return { ...user, id, recoveryCode };
};

// Abre una sesión en la API como la SPA (desde su origen, con la cookie de sesión y XSRF-TOKEN), sin pasar por el
// navegador. `get`, `post` y `put` exigen una respuesta correcta y devuelven su `data`.
export const apiSession = async ({ username, password, remember = false }) => {
  const context = await newApiContext({ Origin: APP_URL, Referer: `${APP_URL}/` });
  const cookies = async () => (await context.storageState()).cookies;
  // El login cambia el token CSRF: se lee de la cookie en cada petición.
  const send = async (method, path, data) => {
    const xsrf = (await cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    return dataOf(await context.fetch(`${API_URL}/api${path}`, {
      method,
      headers: { 'X-XSRF-TOKEN': decodeURIComponent(xsrf.value) },
      data,
    }));
  };
  const get = (path) => send('GET', path);
  const post = (path, data) => send('POST', path, data);
  const put = (path, data) => send('PUT', path, data);

  await context.get(`${API_URL}/sanctum/csrf-cookie`);
  const { user } = await post('/login', { username, password, remember });
  return { user, cookies, get, post, put };
};

export const rateItems = async (api, items, rating) => {
  for (const { id } of items) await api.post('/votes', { item_id: id, type: 'vote', rating });
};

// Cuenta que ha valorado los mismos cinco títulos con un 90: con otra igual, tiene afinidad.
export const createVoter = async (settings = {}) => {
  const user = await registerUser();
  const api = await apiSession(user);
  await rateItems(api, DRAMA_ITEMS, 90);
  await api.put('/profile', settings);
  return { ...user, api };
};

// Entra sin el formulario, que prueban los specs de `auth/`: deja en el navegador las cookies de una sesión nueva y el
// usuario como lo guarda `useSessionStore`. Acaba en la portada.
export const login = async (page, credentials) => {
  const { user, cookies } = await apiSession(credentials);
  const session = JSON.stringify({ state: { user, onboardingPending: false }, version: 1 });
  await page.context().setStorageState({
    cookies: await cookies(),
    origins: [{ origin: APP_URL, localStorage: [{ name: 'kudos_session', value: session }] }],
  });
  await page.goto('/');
  await expect(userPill(page)).toBeVisible();
};

export const sendLoginForm = async (page, { username, password }, { remember = false } = {}) => {
  await page.getByLabel('Nombre de usuario').fill(username);
  await page.getByLabel('Contraseña', { exact: true }).fill(password);
  if (remember) await page.getByLabel('Recordarme').check();
  await page.getByRole('button', { name: 'Iniciar sesión' }).click();
};

export const sendRegisterForm = async (page, { username, password }) => {
  // El login tiene los mismos campos: al llegar desde él, se rellenarían los suyos antes de cambiar de formulario.
  await expect(page.getByRole('heading', { name: 'Crear cuenta', level: 1 })).toBeVisible();
  await page.getByLabel('Nombre de usuario').fill(username);
  await page.getByLabel('Contraseña', { exact: true }).fill(password);
  await page.getByLabel('Confirmar contraseña').fill(password);
  await page.getByLabel(/acepto la política de privacidad/).check();
  await page.getByLabel('Tengo 14 años o más').check();
  await page.getByRole('button', { name: 'Registrarse' }).click();
};

// Pasa del paso `step` del onboarding sin hacer nada. En el de las funciones sociales, eso es dejarlas desactivadas.
export const skipOnboardingStep = async (page, step) => {
  await expect(page.getByText(`Paso ${step} de 5`, { exact: true })).toBeVisible();
  const name = { 3: 'Saltar este paso', 4: 'Dejarlo todo desactivado' }[step] ?? 'Saltar';
  await page.getByRole('button', { name, exact: true }).click();
};

// Salta los pasos del onboarding y lo termina.
export const skipOnboarding = async (page) => {
  for (const step of [1, 2, 3, 4]) await skipOnboardingStep(page, step);
  await expect(page.getByText('Paso 5 de 5', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Terminar' }).click();
};

// Entra por el formulario de /login. Una cuenta nueva no tiene intereses y pasa por el onboarding: se salta, y al
// terminar se vuelve a la página desde la que se fue a entrar.
export const submitLogin = async (page, user, options) => {
  await sendLoginForm(page, user, options);
  await skipOnboarding(page);
};

// Guarda el método y el cuerpo de las escrituras que envía la página a las rutas de la API que empiezan por `path`.
export const recordWrites = (page, path) => {
  const writes = [];
  page.on('request', (sent) => {
    if (sent.method() !== 'GET' && sent.url().startsWith(`${API_URL}/api${path}`)) writes.push([sent.method(), sent.postDataJSON()]);
  });
  return writes;
};

// Retiene las peticiones a `url`, para ver la página mientras se espera la respuesta, hasta llamar a lo que devuelve.
export const holdResponse = async (page, url) => {
  const { promise, resolve } = Promise.withResolvers();
  await page.route(url, async (route) => {
    await promise;
    // Sigue por la ruta que el test tenga ya para esa URL, si la hay.
    await route.fallback();
  });
  return resolve;
};

// Cambia el `data` de una respuesta de la API antes de que llegue a la página.
export const patchJson = (page, url, patch) => page.route(url, async (route) => {
  const response = await route.fetch();
  const json = await response.json();
  patch(json.data);
  await route.fulfill({ response, json });
});

// Responde con un rectángulo de esas medidas a las imágenes de `baseUrl`, o con un 404 si `isBroken` lo dice de su ruta.
// Devuelve las rutas que se van pidiendo.
export const mockImages = async (page, baseUrl, { width, height, isBroken = () => false }) => {
  const body = `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}"><rect width="100%" height="100%" fill="#456"/></svg>`;
  const requested = [];
  await page.route(`${baseUrl}/**`, (route) => {
    const path = route.request().url().slice(baseUrl.length + 1);
    requested.push(path);
    return route.fulfill(isBroken(path) ? { status: 404 } : { contentType: 'image/svg+xml', body });
  });
  return requested;
};

// Deja guardado el modo claro u oscuro antes de que cargue la página.
export const storeMode = (page, mode) =>
  page.addInitScript((value) => localStorage.setItem('kudos.theme', JSON.stringify({ palette: 'azulejo', mode: value })), mode);

// Sin fallos de axe. Espera a las animaciones de entrada: a medio fundido, los textos no tienen aún su contraste.
export const expectAccessible = async (page, selector) => {
  await page.evaluate(() => Promise.allSettled(
    document.getAnimations().filter((animation) => animation.effect.getComputedTiming().endTime !== Infinity).map(({ finished }) => finished),
  ));
  const { violations } = await new AxeBuilder({ page }).include(selector).analyze();
  expect(violations).toEqual([]);
};

// Dos fotogramas: da tiempo a que se aplique lo que la página deja para el siguiente.
export const nextFrames = (page) => page.evaluate(() => new Promise((resolve) => {
  requestAnimationFrame(() => requestAnimationFrame(resolve));
}));

// Cuenta las transiciones de vista que se abren, sin cambiar lo que hacen, y guarda cómo empieza cada una: `ready`
// se rechaza (`InvalidStateError`) si, por ejemplo, dos elementos llevan el mismo `view-transition-name`. En
// `__viewTransitionsShared`, si una imagen ha viajado de una página a la otra.
export const countViewTransitions = (page) => page.addInitScript(() => {
  window.__viewTransitions = 0;
  window.__viewTransitionsReady = [];
  window.__viewTransitionsShared = [];
  window.__viewTransitionsDone = 0;
  const start = document.startViewTransition?.bind(document);
  if (!start) return;
  document.startViewTransition = (...args) => {
    window.__viewTransitions += 1;
    const transition = start(...args);
    transition.ready.then(
      () => {
        window.__viewTransitionsReady.push('ready');
        const animated = document.getAnimations().map(({ effect }) => effect.pseudoElement);
        window.__viewTransitionsShared.push(['old', 'new'].every((side) => animated.includes(`::view-transition-${side}(poster)`)));
      },
      (error) => { window.__viewTransitionsReady.push(error.name); },
    );
    transition.finished.finally(() => { window.__viewTransitionsDone += 1; });
    return transition;
  };
});

export const content = (page) => page.locator('#contenido');

export const toast = (page, text) => page.getByRole('status').filter({ hasText: text });

// Los botones de la ficha: valorar, «La quiero», listas.
export const actionBar = (page) => page.getByRole('group', { name: 'Acciones' });
// Su texto cambia al marcarlo: el localizador vale para los dos estados.
export const wantButton = (page) => actionBar(page).getByRole('button', { name: /^(La quiero|En tu wishlist)$/ });

// La tarjeta de una persona en «Almas gemelas» y en «Conexiones».
export const personCard = (page, name) => page.getByRole('listitem')
  .filter({ has: page.getByRole('heading', { level: 2, name, exact: true }) });

// Abre la página de una lista no listada de otra cuenta: tiene el menú «⋯ → Reportar».
export const openForeignList = async (page) => {
  const api = await apiSession(await registerUser());
  const { slug } = await api.post('/profile/lists', { title: 'Lista ajena E2E', visibility: 'unlisted' });
  await page.goto(`/listas/${slug}`);
};

// Los mensajes de la conversación abierta. Uno nuevo llega con la siguiente consulta, cada 5 segundos.
export const messages = (page) => page.getByRole('group', { name: 'Mensajes' });
export const ARRIVES = { timeout: 12_000 };

// La píldora de la cabecera: en escritorio es el botón de «Mi Kudos» y en el móvil, un enlace a «Tus kudos».
export const userPill = (page) => page.getByLabel(/kudos, posición/);

export const userMenuButton = (page) => page.getByRole('button', { name: /Abrir Mi Kudos/ });

// Con 15 o 16 años, para no llenar la primera página de «Almas gemelas» de los tests que la miran, que son de adultos.
export const CONNECTED = { soulmates_enabled: true, birthdate: `${new Date().getFullYear() - 16}-06-15` };

// Dos personas conectadas, cada una con su sesión en su página.
export const connectPeople = async ({ page, browser }) => {
  const [ana, berto] = await Promise.all([createVoter(CONNECTED), createVoter(CONNECTED)]);
  await ana.api.post(`/connections/${berto.id}`);
  expect((await berto.api.post(`/connections/${ana.id}`)).status).toBe('connected');

  const bertoPage = await openPage(browser);
  await Promise.all([login(page, ana), login(bertoPage, berto)]);
  return { ana, berto, bertoPage };
};
