import { test, expect, createVoter, login, registerUser } from '../support/fixtures.js';
import { API_URL, FILTER_ITEM, OTHER_FILTER_ITEM, PLACE_ITEM } from '../support/env.js';

const forYou = (page) => page.getByRole('region', { name: 'Para ti' });
const wishlistRow = (page) => forYou(page).getByRole('list', { name: `Porque quieres ver ${FILTER_ITEM.name}` });
const itemLink = (scope, item) => scope.locator(`a[href="/${item.category}/item/${item.id}"]`);
const wantButton = (page) => page.getByRole('group', { name: 'Acciones' }).getByRole('button', { name: /^(La quiero|En tu wishlist)$/ });
const goHome = (page) => page.getByRole('link', { name: 'Kudos, ir a la portada' }).click();

test('marcar y desmarcar «La quiero» cambia «Para ti» al volver a la portada, sin recargar', async ({ page, request }) => {
  await login(page, await registerUser(request));
  await page.evaluate(() => { window.__sameDocument = true; });
  // Sin votos solo hay una fila, la de populares, sin título propio.
  await expect(itemLink(forYou(page), FILTER_ITEM)).toBeVisible();
  await expect(forYou(page).getByRole('heading', { level: 3 })).toHaveCount(0);

  await itemLink(forYou(page), FILTER_ITEM).click();
  await wantButton(page).click();
  await expect(wantButton(page)).toHaveAttribute('aria-pressed', 'true');
  await goHome(page);

  await expect(itemLink(wishlistRow(page), OTHER_FILTER_ITEM)).toBeVisible();
  await expect(forYou(page).getByRole('heading', { level: 3 })).toHaveText([`Porque quieres ver ${FILTER_ITEM.name}`, 'Populares']);
  // Ni el ítem guardado ni el que ya sale en su fila se repiten en los populares.
  await expect(itemLink(forYou(page), FILTER_ITEM)).toHaveCount(0);
  await expect(itemLink(forYou(page), OTHER_FILTER_ITEM)).toHaveCount(1);

  await page.goBack();
  await wantButton(page).click();
  await expect(wantButton(page)).toHaveAttribute('aria-pressed', 'false');
  await goHome(page);

  await expect(itemLink(forYou(page), FILTER_ITEM)).toBeVisible();
  await expect(wishlistRow(page)).toHaveCount(0);
  expect(await page.evaluate(() => window.__sameDocument)).toBe(true);
});

test('lo que encanta a tres personas afines sale en su fila, y se pide otra vez al bloquear a una', async ({ page, request }) => {
  let person;
  for (let i = 0; i < 3; i += 1) {
    person = await createVoter(request, { is_public: true });
    expect((await person.api.post('/votes', { item_id: PLACE_ITEM.id, type: 'vote', rating: 90 })).status()).toBe(201);
    expect((await person.api.post('/logout')).ok()).toBe(true);
  }
  await login(page, await createVoter(request));

  const row = forYou(page).getByRole('list', { name: 'A tus almas gemelas les encanta…' });
  await expect(itemLink(row, PLACE_ITEM)).toBeVisible();
  await expect(itemLink(forYou(page), PLACE_ITEM)).toHaveCount(1);

  // Con los votos de otros tests puede seguir saliendo: basta con que la portada se pida otra vez.
  await page.goto(`/u/${person.username}`);
  await goHome(page);
  await expect(itemLink(row, PLACE_ITEM)).toBeVisible();
  await page.goBack();
  await page.getByRole('button', { name: 'Más opciones del perfil' }).click();
  await page.getByRole('menuitem', { name: 'Bloquear' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Bloquear', exact: true }).click();
  await expect(page.getByRole('heading', { level: 1, name: `Has bloqueado a ${person.username}` })).toBeVisible();
  const feed = page.waitForResponse(`${API_URL}/api/home`);
  await goHome(page);
  await feed;
});
