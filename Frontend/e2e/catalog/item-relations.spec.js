import { test, expect, expectAccessible, holdResponse, login, nextFrames, registerUser, storeMode, wantButton } from '../support/fixtures.js';
import { API_URL, FILTER_ITEM, LIST_ITEM, OTHER_FILTER_ITEM, PLACE_ITEM, itemPath } from '../support/env.js';

const row = (page, title) => page.getByRole('region', { name: title });
// El otro videojuego es el único similar de este.
const GAME_RELATIONS = `${API_URL}/api/items/${FILTER_ITEM.id}/relations`;
const similarCard = (page) => row(page, 'Similares').getByRole('link', { name: OTHER_FILTER_ITEM.name });

for (const mode of ['light', 'dark']) {
  test(`en modo ${mode === 'light' ? 'claro' : 'oscuro'}, de una película se va a su ciudad y se vuelve, sin fallos de axe`, async ({ page }) => {
    await storeMode(page, mode);
    await page.goto(itemPath(LIST_ITEM));

    await expect(row(page, 'Ambientada en').getByRole('listitem')).toHaveCount(1);
    await expectAccessible(page, 'section:has(#set-in-items)');
    await row(page, 'Ambientada en').getByRole('link', { name: PLACE_ITEM.name }).click();

    await expect(page).toHaveURL(itemPath(PLACE_ITEM));
    await expect(row(page, 'Ambientadas aquí').getByRole('listitem')).toHaveCount(1);
    await expect(row(page, 'Ambientada en')).toHaveCount(0);
    await expectAccessible(page, 'section:has(#set-here-items)');
    await row(page, 'Ambientadas aquí').getByRole('link', { name: LIST_ITEM.name }).click();

    await expect(page).toHaveURL(itemPath(LIST_ITEM));
    await expect(page.getByRole('heading', { level: 1, name: LIST_ITEM.name })).toBeVisible();
  });
}

test('los similares esperan a las relaciones, que van antes, para no moverse', async ({ page, request }) => {
  const { data: place } = await (await request.get(`${API_URL}/api/items/${PLACE_ITEM.id}`)).json();
  await page.route(GAME_RELATIONS, (route) => route.fulfill({
    json: { data: { set_in: [place], based_on: [], inspired_by: [], adaptations: [], saga: [], set_here: [] } },
  }));
  const release = await holdResponse(page, GAME_RELATIONS);
  const similar = page.waitForResponse(`${API_URL}/api/items/${FILTER_ITEM.id}/similar`);
  await page.goto(itemPath(FILTER_ITEM));

  await (await similar).finished();
  await expect(page.getByText('Nota de la comunidad')).toBeVisible();
  await nextFrames(page);
  await expect(similarCard(page)).toHaveCount(0);

  release();
  await expect(similarCard(page)).toBeVisible();
  await expect(page.locator('section:has(#set-in-items) + section')).toHaveAccessibleName('Similares');
  await expect(row(page, 'Ambientado en').getByRole('link', { name: PLACE_ITEM.name })).toBeVisible();
});

test('si las relaciones fallan, la ficha sigue igual, con sus similares, también al votar', async ({ page }) => {
  await login(page, await registerUser());
  await page.route(GAME_RELATIONS, (route) => route.fulfill({ status: 500, json: {} }));
  await page.goto(itemPath(FILTER_ITEM));

  await expect(page.getByText('Nota de la comunidad')).toBeVisible();
  await expect(similarCard(page)).toBeVisible();

  // Votar vuelve a pedir las relaciones: se retienen para mirar la ficha mientras se esperan.
  const release = await holdResponse(page, GAME_RELATIONS);
  const retry = page.waitForRequest(GAME_RELATIONS);
  await wantButton(page).click();
  await retry;
  await nextFrames(page);
  await expect(similarCard(page)).toBeVisible();
  release();
});
