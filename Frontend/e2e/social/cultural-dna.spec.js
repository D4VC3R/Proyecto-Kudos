import {
  test, expect, createVoter, expectAccessible, login, openPage, patchJson, rateItems, storeMode, toast,
} from '../support/fixtures.js';
import { API_URL, APP_URL, FIXED_ITEMS } from '../support/env.js';

test('la pestaña "Mi ADN" dice cuántos títulos faltan y, con diez valorados, enseña el ADN', async ({ page }) => {
  const user = await createVoter();
  await login(page, user);
  await page.goto('/profile');
  await page.getByRole('tab', { name: 'Mi ADN' }).click();
  await expect(page).toHaveURL('/profile/dna');

  const panel = page.getByRole('tabpanel');
  await expect(panel.getByRole('heading', { name: 'Te faltan 5 títulos para tener tu ADN' })).toBeVisible();
  await expect(panel.getByRole('link', { name: 'Descubrir títulos' })).toHaveAttribute('href', '/descubrir');
  await expect(panel.getByRole('link', { name: 'Importar mis notas' })).toHaveAttribute('href', '/importar');

  await rateItems(user.api, FIXED_ITEMS, 60);
  // El navegador de las pruebas no tiene menú para compartir: se anota lo que recibiría.
  await page.addInitScript(() => {
    navigator.canShare = () => true;
    navigator.share = async ({ files: [file] }) => {
      const { width, height } = await createImageBitmap(file);
      window.sharedImage = { name: file.name, width, height };
    };
  });
  await page.reload();

  await expect(panel.getByRole('heading', { name: 'Tu ADN cultural' })).toBeVisible();
  await expect(panel.getByRole('listitem').filter({ hasText: 'Películas' }).first()).toContainText('60 % · 6 títulos');
  await expect(panel.getByRole('listitem').filter({ hasText: 'Drama' }).first()).toContainText('Media 90 de 100 · 5 títulos');
  await expect(panel.getByText('Años 90')).toBeVisible();

  await expect(panel.getByRole('button', { name: 'Descargar imagen' })).toBeVisible();
  await panel.getByRole('button', { name: 'Compartir imagen' }).click();
  await expect.poll(() => page.evaluate(() => window.sharedImage)).toEqual({ name: 'kudos-adn.png', width: 1080, height: 1920 });
});

test('el perfil público enseña el ADN solo cuando su dueño lo activa', async ({ page, browser }) => {
  const user = await createVoter({ is_public: true });
  await rateItems(user.api, FIXED_ITEMS, 90);

  const visitor = await openPage(browser, { viewport: { width: 360, height: 800 } });
  const dnaHeading = visitor.getByRole('heading', { name: 'Su ADN cultural' });
  await visitor.goto(`/u/${user.username}`);
  await expect(visitor.getByRole('heading', { name: 'Sus favoritos' })).toBeVisible();
  await expect(dnaHeading).toHaveCount(0);

  await login(page, user);
  await page.goto('/profile/settings');
  const showDna = page.getByRole('switch', { name: 'Mostrar mi ADN' });
  await expect(showDna).not.toBeChecked();
  await showDna.check();
  await expect(page.getByText('Has activado «Mostrar mi ADN».')).toBeVisible();

  await visitor.reload();
  await expect(dnaHeading).toBeVisible();
  await expect(visitor.getByRole('heading', { name: 'Géneros favoritos' })).toBeVisible();
  expect(await visitor.evaluate(() => document.documentElement.scrollWidth)).toBe(360);
});

test('cada categoría tiene su vista en la URL y, si le faltan títulos, lleva a Descubrir en ella', async ({ page }) => {
  await login(page, await createVoter());
  await page.goto('/profile/dna');

  const panel = page.getByRole('tabpanel');
  const views = panel.getByRole('group', { name: 'Vista de tu ADN' });
  await expect(views.getByRole('button', { name: 'General' })).toHaveAttribute('aria-pressed', 'true');

  await views.getByRole('button', { name: 'Series' }).click();
  await expect(page).toHaveURL('/profile/dna?category=series');
  await expect(panel.getByRole('heading', { name: 'Te faltan 5 títulos para tu ADN de Series' })).toBeVisible();
  await expect(panel.getByRole('link', { name: 'Descubrir en Series' })).toHaveAttribute('href', '/series/descubrir');

  await views.getByRole('button', { name: 'Películas' }).click();
  await page.reload();
  await expect(views.getByRole('button', { name: 'Películas' })).toHaveAttribute('aria-pressed', 'true');
  await expect(panel.getByRole('heading', { name: 'Tu ADN de Películas' })).toBeVisible();
  await expect(panel.getByRole('listitem').filter({ hasText: 'Drama' })).toContainText('Media 90 de 100 · 5 títulos');
  await expect(panel.getByText('Solo lo ves tú.')).toBeVisible();
});

test('el arquetipo se comparte como texto, sin el resto del ADN', async ({ page }) => {
  const user = await createVoter();
  await rateItems(user.api, FIXED_ITEMS, 60);
  await login(page, user);
  await page.addInitScript(() => {
    navigator.share = async (data) => { window.sharedData = data; };
  });
  await page.goto('/profile/dna');

  const card = page.getByRole('region').filter({ hasText: 'Tu arquetipo' });
  const archetype = await card.getByRole('heading').textContent();
  await card.getByRole('button', { name: 'Compartir arquetipo' }).click();
  await expect.poll(() => page.evaluate(() => window.sharedData)).toEqual({
    title: 'Mi arquetipo en Kudos',
    text: `Mi arquetipo en Kudos es «${archetype}». ¿Cuál es el tuyo?`,
    url: APP_URL,
  });

  await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
  await card.getByRole('button', { name: 'Copiar texto' }).click();
  await expect(toast(page, 'Texto copiado.')).toBeVisible();
  expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(`Mi arquetipo en Kudos es «${archetype}». ¿Cuál es el tuyo? ${APP_URL}`);
});

test.describe('a 320 px', () => {
  test.use({ viewport: { width: 320, height: 720 } });

  for (const mode of ['light', 'dark']) {
    test(`"Mi ADN" enseña lo privado, cabe y no tiene fallos de axe (${mode})`, async ({ page }) => {
      const user = await createVoter();
      await rateItems(user.api, FIXED_ITEMS, 60);
      const { records: { oldest: { item } } } = await user.api.get('/profile/statistics');
      await patchJson(page, `${API_URL}/api/profile/dna`, (dna) => {
        dna.least_liked_genres = [{ name: 'Terror', titles: 3, average: 25 }];
        dna.popularity = { niche_percentage: 40, titles: 10, verdict: 'niche' };
        // Con otro nombre: ese mismo título puede ser también el que va a contracorriente.
        dna.hidden_gem = { item: { ...item, name: 'Joya de prueba' }, rating: 95 };
      });
      await storeMode(page, mode);
      await login(page, user);
      await page.goto('/profile/dna');

      const panel = page.getByRole('tabpanel');
      await expect(panel.getByText('Esto no sale en tu perfil público, aunque enseñes tu ADN.')).toBeVisible();
      await expect(panel.getByRole('listitem').filter({ hasText: 'Terror' })).toContainText('Media 25 de 100 · 3 títulos');
      await expect(panel.getByRole('heading', { name: 'Lo tuyo es lo minoritario' })).toBeVisible();
      await expect(panel.getByRole('heading', { name: 'Tu joya oculta' })).toBeVisible();
      await expect(panel.getByRole('heading', { name: 'Joya de prueba' })).toBeVisible();
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
      await expectAccessible(page, '#contenido');

      await panel.getByRole('button', { name: 'Películas' }).click();
      await expect(panel.getByRole('heading', { name: 'Tu ADN de Películas' })).toBeVisible();
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
      await expectAccessible(page, '#contenido');
    });
  }
});
