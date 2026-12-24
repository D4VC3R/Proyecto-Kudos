import { test, expect, recordWrites, registerUser, sendLoginForm } from '../support/fixtures.js';

test('valorar con el dial en el onboarding: confirmar envía la nota y pasa al siguiente, y «No lo conozco» no envía nada', async ({ page }) => {
  const user = await registerUser();
  const votes = recordWrites(page, '/votes');
  await page.goto('/login');
  await sendLoginForm(page, user);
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
