import { test, expect, registerUser } from '../support/fixtures.js';
import { API_URL } from '../support/env.js';

test('valorar con el dial en el onboarding: confirmar envía la nota y pasa al siguiente, y «No lo conozco» no envía nada', async ({ page, request }) => {
  const { username, password } = await registerUser(request);
  const votes = [];
  page.on('request', (sent) => {
    if (sent.url().startsWith(`${API_URL}/api/votes`) && sent.method() !== 'GET') votes.push([sent.method(), sent.postDataJSON()]);
  });
  await page.goto('/login');
  await page.getByLabel('Nombre de usuario').fill(username);
  await page.getByLabel('Contraseña', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Iniciar sesión' }).click();
  await expect(page).toHaveURL(/\/onboarding$/);

  // Los dos únicos videojuegos.
  await page.getByRole('button', { name: 'Videojuegos' }).click();
  await page.getByRole('button', { name: 'Continuar' }).click();
  await expect(page.getByText('1 de 2', { exact: true })).toBeVisible();

  const dial = page.getByRole('slider', { name: 'Tu nota' });
  await dial.fill('91');
  expect(votes).toEqual([]);
  await page.getByRole('button', { name: 'Confirmar 91' }).click();

  await expect(page.getByText('2 de 2', { exact: true })).toBeVisible();
  await expect(dial).toBeFocused();
  await expect(dial).toHaveAttribute('aria-valuetext', 'Sin nota');
  await expect(page.getByRole('button', { name: /^Confirmar/ })).toBeDisabled();
  await page.getByRole('button', { name: 'No lo conozco' }).click();

  await expect(dial).toHaveCount(0);
  expect(votes).toEqual([['POST', expect.objectContaining({ type: 'vote', rating: 91 })]]);
});
