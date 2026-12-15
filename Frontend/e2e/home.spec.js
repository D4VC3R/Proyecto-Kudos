import { test, expect, login, registerUser } from './support/fixtures.js';
import { FILTER_ITEM, OTHER_FILTER_ITEM } from './support/env.js';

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
