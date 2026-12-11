import { test, expect, login, registerUser } from './support/fixtures.js';
import { VOTE_ITEM } from './support/env.js';

// La ficha todavía no tiene botones de voto: se vota en la pantalla de votar de la categoría (el único ítem de
// series sembrado es VOTE_ITEM) y se comprueba en la ficha que el voto ha quedado guardado.
test('votar un ítem y ver la nota en su ficha', async ({ page, request }) => {
  await login(page, await registerUser(request));

  await page.goto(`/${VOTE_ITEM.category}/vote`);
  await expect(page.getByRole('heading', { level: 1, name: VOTE_ITEM.name })).toBeVisible();

  await page.getByRole('button', { name: /^Sí/ }).click();
  await page.getByRole('button', { name: /Me encantó/ }).click();

  // Era el único ítem de la cola: después del voto no queda nada por votar.
  await expect(page.getByRole('heading', { name: '¡Todo al día!' })).toBeVisible();

  await page.goto(`/${VOTE_ITEM.category}/item/${VOTE_ITEM.id}`);
  await expect(page.getByRole('heading', { level: 1, name: VOTE_ITEM.name })).toBeVisible();
  await expect(page.getByText('Tu nota: 10', { exact: true })).toBeVisible();
});
