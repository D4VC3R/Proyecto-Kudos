import {
  test, expect, content, createVoter, expectAccessible, login, openPage, patchJson, rateItems, registerUser, skipOnboardingStep, storeMode,
  toast,
} from '../support/fixtures.js';
import { API_URL, FIXED_ITEMS } from '../support/env.js';

const list = (page) => page.getByRole('region', { name: 'Completa tu Kudos' });
const pending = (page) => list(page).getByRole('link');
const yours = (page) => page.getByRole('region', { name: 'Lo tuyo' });

test('una cuenta que ya existía ve lo que le falta, y dejar desactivadas las funciones sociales lo marca como hecho', async ({ page }) => {
  await login(page, await registerUser());
  await expect(pending(page)).toHaveText([
    'Elige tus intereses', 'Valora títulos y consigue tu ADN', 'Importa tus notas de otra web', 'Decide qué compartes',
  ]);
  await expect(list(page).getByText('0 de 4', { exact: true })).toBeVisible();

  await pending(page).filter({ hasText: 'Decide qué compartes' }).click();
  await skipOnboardingStep(page, 4);
  await page.getByRole('button', { name: 'Terminar' }).click();

  await expect(list(page).getByText('1 de 4', { exact: true })).toBeVisible();
  await expect(list(page).getByRole('listitem').filter({ hasText: 'Decide qué compartes' })).toContainText('Hecho');
  await expect(pending(page)).toHaveCount(3);
});

test('desaparece al completarla', async ({ page }) => {
  const voter = await createVoter({ interests: ['videojuegos'], social_settings_decided: true });
  await rateItems(voter.api, FIXED_ITEMS, 80);
  await login(page, voter);
  await expect(pending(page)).toHaveText(['Importa tus notas de otra web']);
  await expect(list(page).getByText('3 de 4', { exact: true })).toBeVisible();

  await patchJson(page, `${API_URL}/api/imports`, (data) => data.push({ id: 'i1', status: 'completed', counts: { imported: 12 } }));
  const imports = page.waitForResponse(`${API_URL}/api/imports`);
  await page.reload();
  await imports;
  await expect(yours(page)).toBeVisible();
  await expect(list(page)).toHaveCount(0);
});

test('cerrarla la quita para siempre, también en otro navegador, y el foco pasa al contenido', async ({ page, browser }) => {
  const user = await registerUser();
  await login(page, user);
  await list(page).getByRole('button', { name: 'No volver a mostrar' }).press('Enter');
  await expect(toast(page, 'Lista cerrada')).toBeVisible();
  await expect(list(page)).toHaveCount(0);
  await expect(content(page)).toBeFocused();

  const otherPage = await openPage(browser);
  const profile = otherPage.waitForResponse(`${API_URL}/api/profile`);
  await login(otherPage, user);
  await profile;
  await expect(yours(otherPage)).toBeVisible();
  await expect(list(otherPage)).toHaveCount(0);
});

for (const mode of ['light', 'dark']) {
  test(`en modo ${mode === 'light' ? 'claro' : 'oscuro'} cabe en 320 px y no tiene fallos de axe`, async ({ page }) => {
    await storeMode(page, mode);
    await page.setViewportSize({ width: 320, height: 640 });
    await login(page, await createVoter({ interests: ['peliculas'], social_settings_decided: true }));
    await expect(pending(page).filter({ hasText: 'Elige tus plataformas' })).toHaveAttribute('href', '/profile/settings#platforms');
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    await expectAccessible(page, '[aria-labelledby="home-getting-started"]');
  });
}
