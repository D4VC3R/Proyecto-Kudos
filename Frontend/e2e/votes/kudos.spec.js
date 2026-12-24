import { test, expect, actionBar, expectAccessible, login, registerUser, storeMode, userPill } from '../support/fixtures.js';
import { LIST_ITEM, MOBILE, itemPath } from '../support/env.js';

const toast = (page, text) => page.getByRole('status').filter({ hasText: text });
const section = (page, name) => page.getByRole('region', { name });

test('ganar kudos: el aviso dice cuántos y por qué, la cabecera sube y quedan en «Tus kudos»', async ({ page }) => {
  await login(page, await registerUser());

  await test.step('valorar da dos recompensas en un solo aviso', async () => {
    await page.goto(itemPath(LIST_ITEM));
    await actionBar(page).getByRole('button', { name: 'Valorar' }).click();
    const dialog = page.getByRole('dialog', { name: LIST_ITEM.name });
    await dialog.getByRole('slider', { name: 'Tu nota' }).fill('80');
    await dialog.getByRole('button', { name: 'Confirmar 80' }).click();
    await expect(toast(page, 'Voto registrado correctamente.')).toContainText('+52 kudosTítulo valorado y primera valoración en Películas');
    await expect(userPill(page)).toHaveAccessibleName(/: 52 kudos/);
  });

  await test.step('publicar una reseña también sube la cabecera', async () => {
    const comments = page.getByRole('region', { name: /^Comentarios/ });
    await comments.getByLabel(/reseña/i).check();
    await comments.getByRole('textbox').fill('Una reseña E2E');
    await comments.getByRole('button', { name: 'Publicar' }).click();
    await expect(toast(page, 'Reseña publicada')).toContainText('+20 kudosReseña publicada');
    await expect(userPill(page)).toHaveAccessibleName(/: 72 kudos/);
  });

  await test.step('los movimientos de hoy enlazan al título y lo que ya no se repite sale marcado', async () => {
    await page.goto('/tus-kudos');
    await expect(page.getByRole('main').getByText('72 kudos', { exact: true })).toBeVisible();
    await expect(page.getByRole('progressbar', { name: /Próximo hito: 10 valoraciones/ })).toHaveAttribute('value', '1');
    await expect(page.getByRole('progressbar', { name: 'Siguiente nivel: Aficionado' })).toHaveAttribute('value', '72');

    const today = section(page, 'Hoy');
    await expect(today.getByRole('listitem')).toHaveCount(3);
    await expect(section(page, 'Cómo ganar más').getByRole('listitem').filter({ hasText: 'Llevas 1 de 4' })).toBeVisible();

    await today.getByRole('listitem').filter({ hasText: 'Título valorado' }).getByRole('link', { name: LIST_ITEM.name }).click();
    await expect(page).toHaveURL(new RegExp(`${itemPath(LIST_ITEM)}$`));
  });
});

for (const mode of ['light', 'dark']) {
  test(`«Tus kudos» sin movimientos y en modo ${mode}: se llega desde la píldora del móvil y es accesible`, async ({ page }) => {
    await page.setViewportSize(MOBILE);
    await storeMode(page, mode);
    await login(page, await registerUser());

    await userPill(page).click();
    await expect(page).toHaveURL(/\/tus-kudos$/);
    await expect(page.getByRole('heading', { name: 'Todavía no hay movimientos' })).toBeVisible();
    await expectAccessible(page, 'main');
  });
}
