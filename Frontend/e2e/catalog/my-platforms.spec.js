import { test, expect, apiSession, expectAccessible, login, registerUser, storeMode } from '../support/fixtures.js';
import { DRAMA_ITEMS, itemPath } from '../support/env.js';

const EXPLORE_PATH = '/peliculas/explore';
// La primera está en Netflix, por suscripción; la segunda, en RTVE Play, gratis.
const [ON_NETFLIX, ON_RTVE] = DRAMA_ITEMS;

const card = (page, item) => page.locator(`[data-explore-grid] a[href="${itemPath(item)}"]`);
const toggle = (page) => page.getByRole('checkbox', { name: 'En mis plataformas' });
const chooseLink = (page) => page.getByRole('link', { name: 'Elige tus plataformas' });

for (const mode of ['light', 'dark']) {
  test(`en modo ${mode === 'light' ? 'claro' : 'oscuro'}, se eligen las plataformas, se filtra por ellas y se quita el filtro, sin fallos de axe`, async ({ page }) => {
    await storeMode(page, mode);
    await login(page, await registerUser());
    await page.goto(EXPLORE_PATH);
    await expect(toggle(page)).toHaveCount(0);
    await expect(chooseLink(page)).toBeVisible();
    await expectAccessible(page, '#contenido');

    await chooseLink(page).click();
    await expect(page).toHaveURL('/profile/settings#platforms');
    await page.getByRole('group', { name: 'Plataformas que usas' }).getByLabel('Netflix').check();
    await page.getByRole('button', { name: 'Guardar cambios' }).click();
    await expect(page.getByText('Perfil actualizado correctamente')).toBeVisible();
    await page.reload();
    await expect(page.getByLabel('Netflix')).toBeChecked();
    await expect(page.getByLabel('RTVE Play')).not.toBeChecked();
    await expectAccessible(page, '#contenido');

    await page.goto(EXPLORE_PATH);
    await expect(card(page, ON_RTVE)).toBeVisible();
    // `check()` exige el cambio en el mismo instante, y esta casilla cambia con la URL.
    await toggle(page).click();
    await expect(toggle(page)).toBeChecked();
    await expect(page).toHaveURL(`${EXPLORE_PATH}?my_platforms=1`);
    await expect(card(page, ON_RTVE)).toHaveCount(0);
    await expect(card(page, ON_NETFLIX)).toBeVisible();
    await expectAccessible(page, '#contenido');

    await page.reload();
    await expect(toggle(page)).toBeChecked();
    await expect(card(page, ON_NETFLIX)).toBeVisible();
    await expect(card(page, ON_RTVE)).toHaveCount(0);

    await page.getByRole('button', { name: 'Quitar En mis plataformas' }).click();
    await expect(page).toHaveURL(EXPLORE_PATH);
    await expect(toggle(page)).not.toBeChecked();
    await expect(card(page, ON_RTVE)).toBeVisible();
  });
}

test('con el filtro en la URL, el listado no se pide sin filtrar mientras llega el perfil', async ({ page }) => {
  const user = await registerUser();
  await (await apiSession(user)).put('/profile', { watch_provider_ids: [8] });
  await login(page, user);
  const requests = [];
  page.on('request', (request) => {
    if (request.url().includes('/api/items?')) requests.push(decodeURIComponent(request.url()));
  });

  await page.goto(`${EXPLORE_PATH}?my_platforms=1`);
  await expect(card(page, ON_NETFLIX)).toBeVisible();

  expect(requests.filter((url) => !url.includes('watch_providers[]=8'))).toEqual([]);
});

test('sin sesión no hay filtro, y un enlace que lo lleva enseña todo el catálogo', async ({ page }) => {
  await page.goto(`${EXPLORE_PATH}?my_platforms=1`);

  await expect(card(page, ON_NETFLIX)).toBeVisible();
  await expect(card(page, ON_RTVE)).toBeVisible();
  await expect(toggle(page)).toHaveCount(0);
  await expect(chooseLink(page)).toHaveCount(0);
});

test('en videojuegos y destinos no hay filtro', async ({ page }) => {
  await login(page, await registerUser());

  for (const category of ['videojuegos', 'destinos']) {
    await page.goto(`/${category}/explore`);
    await expect(page.locator('[data-explore-grid] a').first()).toBeVisible();
    await expect(toggle(page)).toHaveCount(0);
    await expect(chooseLink(page)).toHaveCount(0);
  }
});
