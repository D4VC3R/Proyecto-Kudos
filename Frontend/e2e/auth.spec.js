import { test, expect, login, newUserData, registerUser, userMenuButton } from './support/fixtures.js';
import { API_URL, EMAIL_USER } from './support/env.js';

const isRememberCookie = (cookie) => cookie.name.startsWith('remember_web_');

test('registro, inicio y cierre de sesión', async ({ page }) => {
  const user = newUserData();

  await page.goto('/register');
  await page.getByLabel('Nombre de usuario').fill(user.username);
  await page.getByLabel('Contraseña', { exact: true }).fill(user.password);
  await page.getByLabel('Confirmar contraseña').fill(user.password);
  await page.getByLabel(/acepto la política de privacidad/).check();
  await page.getByLabel('Tengo 14 años o más').check();
  await page.getByRole('button', { name: 'Registrarse' }).click();

  // Sin verificación de email (AUTH_EMAIL_VERIFICATION=false), el alta lleva directamente al login.
  await expect(page).toHaveURL(/\/login$/);

  await login(page, user);
  await expect(userMenuButton(page)).toContainText(user.username);

  await userMenuButton(page).click();
  await page.getByRole('menuitem', { name: 'Cerrar sesión' }).click();

  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible();
  await expect(userMenuButton(page)).toHaveCount(0);

  // La sesión no vuelve al recargar: la API la ha cerrado y la SPA ha olvidado el usuario.
  await page.reload();
  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible();
});

test('una cuenta anterior entra con su correo y su aviso le dice su nombre de usuario', async ({ page }) => {
  await login(page, { username: EMAIL_USER.email, password: EMAIL_USER.password });
  await expect(userMenuButton(page)).toContainText(EMAIL_USER.username);

  await page.getByRole('button', { name: /^Notificaciones/ }).click();
  await page.getByRole('button', { name: `Tu nombre de usuario es ${EMAIL_USER.username}` }).click();
  await expect(page).toHaveURL(/\/profile$/);
  await expect(page.getByLabel('Nombre de usuario')).toHaveValue(EMAIL_USER.username);
});

test('«Recordarme» deja una cookie httpOnly de 30 días; sin marcarlo, no', async ({ page, request }) => {
  const user = await registerUser(request);

  await login(page, user);
  expect((await page.context().cookies(API_URL)).filter(isRememberCookie)).toHaveLength(0);
  // La SPA no guarda ninguna credencial: solo el usuario.
  const stored = JSON.parse(await page.evaluate(() => localStorage.getItem('kudos_session')));
  expect(Object.keys(stored.state).sort()).toEqual(['onboardingPending', 'user']);

  await userMenuButton(page).click();
  await page.getByRole('menuitem', { name: 'Cerrar sesión' }).click();
  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible();

  await login(page, user, { remember: true });
  const [remember] = (await page.context().cookies(API_URL)).filter(isRememberCookie);
  expect(remember?.httpOnly).toBe(true);
  const days = (remember.expires - Date.now() / 1000) / 86400;
  expect(days).toBeGreaterThan(29);
  expect(days).toBeLessThanOrEqual(30);
});

test('si la API tiene una sesión que la SPA no conoce, el login la cierra y entra', async ({ page, request }) => {
  const user = await registerUser(request);
  await login(page, user);

  // La SPA olvida el usuario (otro navegador, localStorage borrado), pero la cookie de sesión sigue valiendo.
  await page.evaluate(() => localStorage.removeItem('kudos_session'));
  await page.reload();
  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible();

  const statuses = [];
  page.on('response', (response) => {
    const url = response.url();
    if (response.request().method() === 'POST' && (url === `${API_URL}/api/login` || url === `${API_URL}/api/logout`)) {
      statuses.push(`${url.slice(url.lastIndexOf('/') + 1)} ${response.status()}`);
    }
  });

  // La API responde 409 (no el 302 del middleware `guest`): la SPA cierra esa sesión y repite el login.
  await login(page, user);
  expect(statuses).toEqual(['login 409', 'logout 200', 'login 200']);
});
