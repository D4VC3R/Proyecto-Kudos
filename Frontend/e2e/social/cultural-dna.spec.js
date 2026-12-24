import { test, expect, createVoter, login, openPage, rateItems } from '../support/fixtures.js';
import { FIXED_ITEMS } from '../support/env.js';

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
  await expect(panel.getByRole('listitem').filter({ hasText: 'Películas' })).toContainText('60 % · 6 títulos');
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
