import { test, expect, connectPeople, createVoter, login, registerUser, skipDailyReward } from '../support/fixtures.js';
import { API_URL, DRAMA_ITEM_IDS } from '../support/env.js';

// Un drama: todas las cuentas de `createVoter` lo valoran con un 90 y son afines entre sí, también las de otros tests.
const [ITEM_ID] = DRAMA_ITEM_IDS;
const ITEM_PATH = `/peliculas/item/${ITEM_ID}`;
const RATINGS_URL = `${API_URL}/api/items/${ITEM_ID}/circle-ratings`;

const affinityRating = (page) => page.getByText('Nota media de tus personas afines: 90 de 100');
const connectionsButton = (page) => page.getByRole('button', { name: /tus conexiones/i });
const actions = (page) => page.getByRole('group', { name: 'Acciones' });

test.beforeEach(({ page }) => skipDailyReward(page));

test('la ficha enseña la nota de tus afines y la de una conexión mientras lo permite, sin mover nada', async ({ page, browser, request }) => {
  for (let i = 0; i < 5; i += 1) {
    const { api } = await createVoter(request);
    expect((await api.post('/logout')).ok()).toBe(true);
  }
  const { ana, berto, bertoPage } = await connectPeople({ page, browser, request });

  // Las notas llegan con la ficha ya pintada.
  let release;
  const released = new Promise((resolve) => { release = resolve; });
  await page.route(RATINGS_URL, async (route) => {
    await released;
    await route.continue();
  });
  await page.goto(ITEM_PATH);
  await expect(actions(page)).toBeVisible();
  await expect(affinityRating(page)).toHaveCount(0);
  const before = await actions(page).boundingBox();
  release();
  await expect(affinityRating(page)).toBeAttached();
  await expect(connectionsButton(page)).toHaveCount(0);
  expect(await actions(page).boundingBox()).toEqual(before);

  // Berto lo activa en su perfil.
  await bertoPage.goto('/profile/settings');
  const setting = bertoPage.getByRole('checkbox', { name: 'Mis conexiones pueden ver mis notas' });
  await expect(setting).not.toBeChecked();
  await setting.check();
  await bertoPage.getByRole('button', { name: 'Guardar cambios' }).click();
  await expect(bertoPage.getByText('Perfil actualizado correctamente')).toBeVisible();

  await page.reload();
  const rating = page.getByRole('listitem').filter({ hasText: berto.username });
  await expect(connectionsButton(page)).toHaveText('Tus conexiones (1): ver sus notas');
  await expect(rating).toBeHidden();
  expect(await actions(page).boundingBox()).toEqual(before);
  await connectionsButton(page).press('Enter');
  await expect(rating).toHaveText(`${berto.username}90 de 100`);
  await page.keyboard.press('Escape');
  await expect(rating).toBeHidden();
  await expect(connectionsButton(page)).toBeFocused();

  // Romper la conexión la oculta.
  await bertoPage.goto('/conexiones');
  await bertoPage.getByRole('button', { name: `Romper conexión: ${ana.username}` }).click();
  await bertoPage.getByRole('dialog').getByRole('button', { name: 'Romper conexión' }).click();
  await expect(bertoPage.getByRole('heading', { level: 2, name: 'Aún no tienes conexiones' })).toBeVisible();
  await page.reload();
  await expect(affinityRating(page)).toBeAttached();
  await expect(connectionsButton(page)).toHaveCount(0);
});

test('sin datos, o sin sesión, la ficha no enseña nada', async ({ page, request }) => {
  // Con un voto: si no, ni siquiera se piden.
  const { api } = await createVoter(request);
  expect((await api.post('/logout')).ok()).toBe(true);
  let requests = 0;
  page.on('request', (sent) => { if (sent.url() === RATINGS_URL) requests += 1; });

  await page.goto(ITEM_PATH);
  await expect(page.getByRole('img', { name: /^Nota media/ })).toBeVisible();
  await page.waitForLoadState('networkidle');
  expect(requests).toBe(0);

  await login(page, await registerUser(request));
  const response = page.waitForResponse(RATINGS_URL);
  await page.goto(ITEM_PATH);
  expect((await (await response).json()).data).toEqual({ affinity_rating: null, connections: [] });
  await expect(page.getByText(/tus personas afines|tus conexiones/i)).toHaveCount(0);
});
