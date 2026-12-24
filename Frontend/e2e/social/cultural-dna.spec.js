import { test, expect, apiSession, login, registerUser } from '../support/fixtures.js';
import { DRAMA_ITEM_IDS, FILTER_ITEM, LIST_ITEM, OTHER_FILTER_ITEM, PLACE_ITEM, VOTE_ITEM } from '../support/env.js';

const OTHER_ITEM_IDS = [VOTE_ITEM, LIST_ITEM, FILTER_ITEM, OTHER_FILTER_ITEM, PLACE_ITEM].map(({ id }) => id);

const rate = async (api, itemIds, rating) => {
  for (const itemId of itemIds) {
    const response = await api.post('/votes', { item_id: itemId, type: 'vote', rating });
    expect(response.status(), await response.text()).toBe(201);
  }
};

test('la pestaña "Mi ADN" dice cuántos títulos faltan y, con diez valorados, enseña el ADN', async ({ page, request }) => {
  const user = await registerUser(request);
  const api = await apiSession(request, user);
  await rate(api, DRAMA_ITEM_IDS, 90);

  await login(page, user);
  await page.goto('/profile');
  await page.getByRole('tab', { name: 'Mi ADN' }).click();
  await expect(page).toHaveURL('/profile/dna');

  const panel = page.getByRole('tabpanel');
  await expect(panel.getByRole('heading', { name: 'Te faltan 5 títulos para tener tu ADN' })).toBeVisible();
  await expect(panel.getByRole('link', { name: 'Descubrir títulos' })).toHaveAttribute('href', '/descubrir');
  await expect(panel.getByRole('link', { name: 'Importar mis notas' })).toHaveAttribute('href', '/importar');

  await rate(api, OTHER_ITEM_IDS, 60);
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
  await expect(panel.getByRole('listitem').filter({ hasText: 'Películas' })).toContainText('60 % · 6 títulos');
  await expect(panel.getByRole('listitem').filter({ hasText: 'Drama' }).first()).toContainText('Media 90 de 100 · 5 títulos');
  await expect(panel.getByText('Años 90')).toBeVisible();

  await expect(panel.getByRole('button', { name: 'Descargar imagen' })).toBeVisible();
  await panel.getByRole('button', { name: 'Compartir imagen' }).click();
  await expect.poll(() => page.evaluate(() => window.sharedImage)).toEqual({ name: 'kudos-adn.png', width: 1080, height: 1920 });
});

test('el perfil público enseña el ADN solo cuando su dueño lo activa', async ({ page, browser, request }) => {
  const user = await registerUser(request);
  const api = await apiSession(request, user);
  await rate(api, [...DRAMA_ITEM_IDS, ...OTHER_ITEM_IDS], 90);
  const published = await api.put('/profile', { is_public: true });
  expect(published.status(), await published.text()).toBe(200);

  const visitor = await (await browser.newContext({ viewport: { width: 360, height: 800 } })).newPage();
  const dnaHeading = visitor.getByRole('heading', { name: 'Su ADN cultural' });
  await visitor.goto(`/u/${user.username}`);
  await expect(visitor.getByRole('heading', { name: 'Sus favoritos' })).toBeVisible();
  await expect(dnaHeading).toHaveCount(0);

  await login(page, user);
  await page.goto('/profile');
  const showDna = page.getByRole('checkbox', { name: /Mostrar mi ADN/ });
  await expect(showDna).not.toBeChecked();
  await showDna.check();
  const saved = page.waitForResponse((response) => response.url().endsWith('/api/profile') && response.request().method() === 'PUT');
  await page.getByRole('button', { name: 'Guardar cambios' }).click();
  expect((await saved).status()).toBe(200);

  await visitor.reload();
  await expect(dnaHeading).toBeVisible();
  await expect(visitor.getByRole('heading', { name: 'Géneros favoritos' })).toBeVisible();
  expect(await visitor.evaluate(() => document.documentElement.scrollWidth)).toBe(360);
  await visitor.context().close();
});
