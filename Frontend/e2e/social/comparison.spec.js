import { readFile } from 'node:fs/promises';
import { test, expect, apiSession, login, newUserData, registerUser, userMenuButton } from '../support/fixtures.js';
import { APP_URL, FILTER_ITEM, LIST_ITEM, OTHER_FILTER_ITEM, PLACE_ITEM, VOTE_ITEM } from '../support/env.js';

// Los que hacen falta en común para calcular una afinidad.
const ITEMS = [VOTE_ITEM, LIST_ITEM, FILTER_ITEM, OTHER_FILTER_ITEM, PLACE_ITEM];

test('crear el enlace desde Mi Kudos, copiarlo y anularlo', async ({ page, context, request }) => {
  await context.grantPermissions(['clipboard-read', 'clipboard-write']);
  await login(page, await registerUser(request));
  await userMenuButton(page).click();
  await page.getByRole('menuitem', { name: 'Compara tus gustos' }).click();
  await expect(page).toHaveURL(/\/profile\/compare$/);

  const heading = page.getByRole('heading', { level: 2, name: 'Compara tus gustos' });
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

test('quien recibe el enlace se registra, valora los títulos de quien invita y ve la afinidad', async ({ page, request }) => {
  const inviter = await registerUser(request);
  const { post } = await apiSession(request, inviter);
  for (const item of ITEMS) {
    const vote = await post('/votes', { item_id: item.id, type: 'vote', rating: 80 });
    expect(vote.ok(), await vote.text()).toBe(true);
  }
  const { data: { code } } = await (await post('/profile/comparison-link')).json();

  // Sin sesión: quién invita y cuántos títulos ha valorado, nada más.
  await page.goto(`/comparar/${code}`);
  await expect(page.getByRole('heading', { level: 1, name: inviter.username })).toBeVisible();
  await expect(page.getByText('Ha valorado 5 títulos.')).toBeVisible();
  for (const { name } of ITEMS) await expect(page.getByText(name)).toHaveCount(0);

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
  await page.getByLabel('Nombre de usuario').fill(guest.username);
  await page.getByLabel('Contraseña', { exact: true }).fill(guest.password);
  await page.getByRole('button', { name: 'Iniciar sesión' }).click();
  await expect(page).toHaveURL(/\/onboarding$/);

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
