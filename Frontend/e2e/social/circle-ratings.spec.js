import { test, expect, actionBar, connectPeople, createVoter, holdResponse, login, registerUser } from '../support/fixtures.js';
import { API_URL, DRAMA_ITEMS, itemPath } from '../support/env.js';

// Un drama: todas las cuentas de `createVoter` lo valoran con un 90 y son afines entre sí, también las de otros tests.
const [ITEM] = DRAMA_ITEMS;
const ITEM_PATH = itemPath(ITEM);
const RATINGS_URL = `${API_URL}/api/items/${ITEM.id}/circle-ratings`;

const affinityRating = (page) => page.getByText('Nota media de tus personas afines: 90 de 100');
const connectionsButton = (page) => page.getByRole('button', { name: /tus conexiones/i });

test('la ficha enseña la nota de tus afines y la de una conexión mientras lo permite, sin mover nada', async ({ page, browser }) => {
  await Promise.all(Array.from({ length: 5 }, () => createVoter()));
  const { ana, berto, bertoPage } = await connectPeople({ page, browser });

  // Las notas llegan con la ficha ya pintada.
  const release = await holdResponse(page, RATINGS_URL);
  await page.goto(ITEM_PATH);
  await expect(actionBar(page)).toBeVisible();
  await expect(affinityRating(page)).toHaveCount(0);
  const before = await actionBar(page).boundingBox();
  release();
  await expect(affinityRating(page)).toBeAttached();
  await expect(connectionsButton(page)).toHaveCount(0);
  expect(await actionBar(page).boundingBox()).toEqual(before);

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
  expect(await actionBar(page).boundingBox()).toEqual(before);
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

test('sin datos, o sin sesión, la ficha no enseña nada', async ({ page }) => {
  // Con un voto: si no, ni siquiera se piden.
  await createVoter();
  let requests = 0;
  page.on('request', (sent) => { if (sent.url() === RATINGS_URL) requests += 1; });

  await page.goto(ITEM_PATH);
  await expect(page.getByRole('img', { name: /^Nota media/ })).toBeVisible();
  await page.waitForLoadState('networkidle');
  expect(requests).toBe(0);

  await login(page, await registerUser());
  const response = page.waitForResponse(RATINGS_URL);
  await page.goto(ITEM_PATH);
  expect((await (await response).json()).data).toEqual({ affinity_rating: null, connections: [] });
  await expect(page.getByText(/tus personas afines|tus conexiones/i)).toHaveCount(0);
});
