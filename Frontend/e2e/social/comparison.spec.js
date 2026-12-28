import { readFile } from 'node:fs/promises';
import {
  test, expect, apiSession, content, holdResponse, login, newUserData, nextFrames, rateItems, registerUser, sendLoginForm,
  userMenuButton,
} from '../support/fixtures.js';
import { API_URL, APP_URL, FIXED_ITEMS } from '../support/env.js';

test('crear el enlace desde Mi Kudos, copiarlo y anularlo', async ({ page, context }) => {
  await context.grantPermissions(['clipboard-read', 'clipboard-write']);
  await login(page, await registerUser());
  await userMenuButton(page).click();
  await page.getByRole('menuitem', { name: 'Comparar' }).click();
  await expect(page).toHaveURL(/\/profile\/compare$/);

  const heading = page.getByRole('heading', { level: 2, name: 'Tu enlace' });
  await expect(page.getByText(/^Cualquiera que abra este enlace verá/)).toBeVisible();
  await page.getByRole('button', { name: 'Crear enlace' }).click();
  await expect(heading).toBeFocused();
  await page.getByRole('button', { name: 'Copiar' }).click();
  await expect(page.getByText('Enlace copiado.')).toBeVisible();
  const url = await page.evaluate(() => navigator.clipboard.readText());
  expect(url).toMatch(new RegExp(`^${APP_URL}/comparar/[A-Za-z0-9]{20}$`));

  await page.getByRole('button', { name: 'Anular' }).click();
  await page.getByRole('dialog', { name: 'Anular el enlace' }).getByRole('button', { name: 'Anular enlace' }).click();
  await expect(page.getByRole('button', { name: 'Crear enlace' })).toBeVisible();
  await expect(heading).toBeFocused();

  await page.goto(url);
  await expect(page.getByRole('heading', { name: 'Este enlace no es válido' })).toBeVisible();
});

test('quien recibe el enlace se registra, valora los títulos de quien invita y ve la afinidad', async ({ page }) => {
  const inviter = await registerUser();
  const api = await apiSession(inviter);
  // Cinco en común: los que hacen falta para calcular una afinidad.
  await rateItems(api, FIXED_ITEMS, 80);
  const { code } = await api.post('/profile/comparison-link');

  // Sin sesión: quién invita y cuántos títulos ha valorado, nada más.
  await page.goto(`/comparar/${code}`);
  await expect(page.getByRole('heading', { level: 1, name: inviter.username })).toBeVisible();
  await expect(page.getByText('Ha valorado 5 títulos.')).toBeVisible();
  for (const { name } of FIXED_ITEMS) await expect(page.getByText(name)).toHaveCount(0);

  const guest = newUserData();
  await page.getByRole('link', { name: 'Crear cuenta' }).click();
  await page.getByLabel('Nombre de usuario').fill(guest.username);
  await page.getByLabel('Contraseña', { exact: true }).fill(guest.password);
  await page.getByLabel('Confirmar contraseña').fill(guest.password);
  await page.getByLabel(/acepto la política de privacidad/).check();
  await page.getByLabel('Tengo 14 años o más').check();
  await page.getByRole('button', { name: 'Registrarse' }).click();
  await page.getByLabel('Lo he guardado').check();
  await page.getByRole('button', { name: 'Continuar' }).click();
  await expect(page).toHaveURL(/\/login$/);
  await sendLoginForm(page, guest);
  await expect(page.getByText('Paso 1 de 2', { exact: true })).toBeVisible();

  // Con una sola categoría elegida salen los cinco: son los de quien invita.
  await page.getByRole('button', { name: 'Series' }).click();
  await page.getByRole('button', { name: 'Continuar' }).click();
  for (const step of [1, 2, 3, 4]) {
    await expect(page.getByText(`${step} de 5`, { exact: true })).toBeVisible();
    await page.getByRole('slider', { name: 'Tu nota' }).fill('80');
    await page.getByRole('button', { name: 'Confirmar 80' }).click();
  }
  await page.getByRole('button', { name: 'No lo conozco' }).click();

  // De vuelta en la comparación falta uno, y se valora allí mismo.
  await expect(page).toHaveURL(`${APP_URL}/comparar/${code}`);
  await expect(content(page).getByRole('status').filter({ hasText: 'Hay más en Kudos' }).getByRole('link')).toHaveCount(3);
  const missing = page.getByRole('region', { name: 'Os falta 1 título en común' });
  await expect(missing.getByRole('listitem')).toHaveCount(1);
  await missing.getByRole('button', { name: /^Valorar/ }).click();
  await page.getByRole('dialog').getByRole('slider', { name: 'Tu nota' }).fill('80');
  await page.getByRole('dialog').getByRole('button', { name: 'Confirmar 80' }).click();

  const affinity = page.getByRole('region', { name: 'Vuestra afinidad' });
  await expect(affinity).toContainText('Con 5 títulos que habéis valorado los dos.');
  await expect(affinity.getByText(/^\d+ %$/).first()).toBeVisible();
  await expect(affinity).toBeFocused();
  await expect(page.getByRole('region', { name: 'En qué coincidís' }).getByRole('listitem')).toHaveCount(5);

  const downloading = page.waitForEvent('download');
  await affinity.getByRole('button', { name: 'Descargar imagen' }).click();
  const download = await downloading;
  expect(download.suggestedFilename()).toBe('kudos-afinidad.png');
  const png = await readFile(await download.path());
  expect([png.readUInt32BE(16), png.readUInt32BE(20)]).toEqual([1080, 1920]);
});

test('el último voto del onboarding cuenta en la comparación aunque se guarde mientras carga', async ({ page }) => {
  const api = await apiSession(await registerUser());
  await rateItems(api, FIXED_ITEMS.slice(0, 1), 80);
  const { code } = await api.post('/profile/comparison-link');
  await page.goto(`/comparar/${code}`);
  await page.getByRole('main').getByRole('link', { name: 'Iniciar sesión' }).click();
  await sendLoginForm(page, await registerUser());
  await page.getByRole('button', { name: 'Series' }).click();
  await page.getByRole('button', { name: 'Continuar' }).click();

  // La primera respuesta de la comparación sale antes de guardar el voto y llega después.
  const votesUrl = `${API_URL}/api/votes`;
  const sendVote = await holdResponse(page, votesUrl);
  await page.route(`${API_URL}/api/comparisons/${code}`, async (route) => {
    const response = await route.fetch();
    const voted = page.waitForResponse(votesUrl);
    sendVote();
    await voted;
    await nextFrames(page);
    await route.fulfill({ response });
  }, { times: 1 });
  await page.getByRole('slider', { name: 'Tu nota' }).fill('80');
  await page.getByRole('button', { name: 'Confirmar 80' }).click();

  await expect(page.getByRole('region', { name: 'Os faltan 4 títulos en común' })).toBeVisible();
});
