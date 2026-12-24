import { test, expect, apiSession, connectPeople, skipDailyReward } from '../support/fixtures.js';
import { FILTER_ITEM, LIST_ITEM, OTHER_FILTER_ITEM, PLACE_ITEM, VOTE_ITEM } from '../support/env.js';

const SETTING = 'Mostrar coincidencias de mi wishlist a mis conexiones';
const NOTICE = 'Tus conexiones verán los títulos de tu wishlist que también estén en la suya. El resto sigue siendo privado.';

const content = (page) => page.locator('#contenido');
const heading = (page, name) => page.getByRole('heading', { level: 2, name });
const titles = (page, name) => page.locator('section').filter({ has: heading(page, name) }).locator('[data-item-card] a');
const pickButton = (page) => page.getByRole('button', { name: 'Elige por los dos' });
const pickDialog = (page) => page.getByRole('dialog', { name: 'Elige por los dos' });

test.beforeEach(({ page }) => skipDailyReward(page));

const prepare = async (api, wishlist, settings) => {
  for (const { id } of wishlist) expect((await api.post('/votes', { item_id: id, type: 'want' })).status()).toBe(201);
  expect((await api.put('/profile', settings)).status()).toBe(200);
};

// Los dos quieren una serie y un videojuego. El destino solo lo quiere Ana y la película, solo Berto.
const connectWithWishlists = async (fixtures, settings = {}) => {
  const people = await connectPeople(fixtures);
  await prepare(people.ana.api, [VOTE_ITEM, FILTER_ITEM, PLACE_ITEM], settings);
  expect((await people.ana.api.post('/logout')).ok()).toBe(true);
  await prepare(await apiSession(fixtures.request, people.berto), [VOTE_ITEM, FILTER_ITEM, LIST_ITEM], settings);
  return people;
};

test('se activa entre los dos, enseña solo lo que está en las dos wishlist y se cierra al romper la conexión', async ({ page, browser, request }) => {
  const { ana, berto, bertoPage } = await connectWithWishlists({ page, browser, request });

  await page.goto('/conexiones');
  await page.getByRole('link', { name: `Qué vemos juntos: ${berto.username}` }).click();
  await expect(page).toHaveURL(new RegExp(`/conexiones/${berto.id}/que-vemos-juntos$`));
  await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', 'noindex');
  await expect(heading(page, 'Tenéis que activarlo las dos personas')).toBeVisible();
  await expect(content(page).getByText(NOTICE)).toBeVisible();

  // Al activar solo el suyo ve el mismo texto, sin el botón, y el foco pasa al contenido.
  const activate = page.getByRole('button', { name: 'Activar en mi perfil' });
  await activate.press('Enter');
  await expect(activate).toHaveCount(0);
  await expect(heading(page, 'Tenéis que activarlo las dos personas')).toBeVisible();
  await expect(content(page).locator('[tabindex="-1"]').first()).toBeFocused();

  // Berto lo activa en su perfil.
  await bertoPage.goto('/profile/settings');
  const setting = bertoPage.getByRole('checkbox', { name: SETTING });
  await expect(setting).not.toBeChecked();
  await setting.check();
  await bertoPage.getByRole('button', { name: 'Guardar cambios' }).click();
  await expect(bertoPage.getByText('Perfil actualizado correctamente')).toBeVisible();

  for (const [current, partner] of [[page, berto], [bertoPage, ana]]) {
    await current.goto(`/conexiones/${partner.id}/que-vemos-juntos`);
    await expect(titles(current, 'En las dos wishlist')).toHaveCount(2);
    await expect(titles(current, 'También os puede gustar')).toHaveText([new RegExp(OTHER_FILTER_ITEM.name)]);
    await expect(content(current).getByText(PLACE_ITEM.name)).toHaveCount(0);
    await expect(content(current).getByText(LIST_ITEM.name)).toHaveCount(0);
  }

  // Con la página abierta, romper la conexión la cierra en cuanto vuelve a pedir los títulos.
  await bertoPage.goto('/conexiones');
  await bertoPage.getByRole('button', { name: `Romper conexión: ${ana.username}` }).click();
  await bertoPage.getByRole('dialog').getByRole('button', { name: 'Romper conexión' }).click();
  await expect(heading(bertoPage, 'Aún no tienes conexiones')).toBeVisible();
  await page.getByRole('combobox', { name: 'Categoría' }).selectOption('series');
  await expect(heading(page, 'No está disponible')).toBeVisible();
  await expect(page.locator('[data-item-card]')).toHaveCount(0);
});

for (const [reducedMotion, animation] of [['no-preference', 'rise'], ['reduce', 'none']]) {
  test.describe(`con prefers-reduced-motion: ${reducedMotion}`, () => {
    test.use({ reducedMotion });

    test('«Elige por los dos» propone, y repite, entre lo que se ve con el filtro', async ({ page, browser, request }) => {
      const { berto } = await connectWithWishlists({ page, browser, request }, { wishlist_matches_enabled: true });
      await page.goto(`/conexiones/${berto.id}/que-vemos-juntos?category=videojuegos`);
      await expect(titles(page, 'En las dos wishlist')).toHaveText([new RegExp(FILTER_ITEM.name)]);

      await pickButton(page).press('Enter');
      const proposal = pickDialog(page).getByRole('heading', { name: /^Juego de/ });
      const first = await proposal.textContent();
      const second = first === FILTER_ITEM.name ? OTHER_FILTER_ITEM.name : FILTER_ITEM.name;
      expect(await page.locator('[data-wishlist-pick]').evaluate((element) => getComputedStyle(element).animationName)).toBe(animation);
      await pickDialog(page).getByRole('button', { name: 'Otra' }).press('Enter');
      await expect(proposal).toHaveText(second);
      await page.keyboard.press('Escape');
      await expect(pickDialog(page)).toHaveCount(0);
      await expect(pickButton(page)).toBeFocused();

      // Sin nada en la categoría no hay qué elegir.
      await page.getByRole('combobox', { name: 'Categoría' }).selectOption('destinos');
      await expect(heading(page, 'No tenemos nada de Destinos para proponeros')).toBeVisible();
      await expect(pickButton(page)).toHaveCount(0);
      await page.getByRole('button', { name: 'Quitar filtro' }).click();
      await expect(titles(page, 'En las dos wishlist')).toHaveCount(2);
    });
  });
}
