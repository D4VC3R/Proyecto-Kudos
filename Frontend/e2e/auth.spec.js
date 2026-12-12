import { test, expect, login, newUserData, userMenuButton } from './support/fixtures.js';

test('registro, inicio y cierre de sesión', async ({ page }) => {
  const user = newUserData();

  await page.goto('/register');
  await page.getByLabel('Nombre de usuario').fill(user.name);
  await page.getByLabel('Email').fill(user.email);
  await page.getByLabel('Contraseña', { exact: true }).fill(user.password);
  await page.getByLabel('Confirmar contraseña').fill(user.password);
  await page.getByLabel(/acepto la política de privacidad/).check();
  await page.getByLabel('Tengo 14 años o más').check();
  await page.getByRole('button', { name: 'Registrarse' }).click();

  // Sin verificación de email (AUTH_EMAIL_VERIFICATION=false), el alta lleva directamente al login.
  await expect(page).toHaveURL(/\/login$/);

  await login(page, user);
  await expect(userMenuButton(page)).toContainText(user.name);

  await userMenuButton(page).click();
  await page.getByRole('menuitem', { name: 'Cerrar sesión' }).click();

  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible();
  await expect(userMenuButton(page)).toHaveCount(0);

  // La sesión no vuelve al recargar: el token se ha borrado del navegador.
  await page.reload();
  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible();
});
