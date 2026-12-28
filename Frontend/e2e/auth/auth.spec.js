import { readFile } from 'node:fs/promises';
import {
  test, expect, apiSession, login, newUserData, recordWrites, registerUser, sendLoginForm, sendRegisterForm, skipOnboarding,
  submitLogin, userMenuButton, userPill,
} from '../support/fixtures.js';
import { API_URL, EMAIL_USER } from '../support/env.js';

// El código de recuperación recién creado, en el registro, la recuperación o el perfil.
const recoveryCode = (page) => page.getByRole('group', { name: 'Código de recuperación' });
const CODE = /[A-Z2-9]{4}(?:-[A-Z2-9]{4}){4}/;
const readCode = async (page) => (await recoveryCode(page).getByText(CODE).textContent()).trim();

const isRememberCookie = (cookie) => cookie.name.startsWith('remember_web_');

const loginWithForm = async (page, user, options) => {
  await page.goto('/login');
  await submitLogin(page, user, options);
  await expect(page).toHaveURL('/');
  await expect(userPill(page)).toBeVisible();
};

test('el registro deja la sesión abierta y, con el código guardado, lleva al onboarding', async ({ page, context }) => {
  await context.grantPermissions(['clipboard-read', 'clipboard-write']);
  const user = newUserData();

  await page.goto('/register');
  const claims = recordWrites(page, '/profile/daily-claim');
  const notifications = page.waitForResponse((response) => response.url().startsWith(`${API_URL}/api/notifications`));
  await sendRegisterForm(page, user);

  // El código se enseña una sola vez: no se sigue sin decir que se ha guardado.
  await expect(recoveryCode(page)).toBeFocused();
  const code = await readCode(page);
  await page.getByRole('button', { name: 'Copiar' }).click();
  await expect(page.getByText('Código copiado.')).toBeVisible();
  expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(code);

  const download = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Descargar' }).click();
  const file = await readFile(await (await download).path(), 'utf8');
  expect(file).toContain(user.username);
  expect(file).toContain(code);

  const next = page.getByRole('button', { name: 'Continuar' });
  await expect(next).toBeDisabled();
  await page.getByLabel('Lo he guardado').check();
  // La recompensa diaria, que se cobra al llegar los avisos, no se abre encima del código.
  await notifications;
  expect(claims).toEqual([]);
  await next.click();

  await skipOnboarding(page);
  await expect(page).toHaveURL('/');
  await expect.poll(() => claims.length).toBe(1);
  await expect(userMenuButton(page)).toContainText(user.username);
  expect((await context.cookies(API_URL)).filter(isRememberCookie)).toHaveLength(0);

  await userMenuButton(page).click();
  await page.getByRole('menuitem', { name: 'Cerrar sesión' }).click();

  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible();
  await expect(userMenuButton(page)).toHaveCount(0);

  // La sesión no vuelve al recargar: la API la ha cerrado y la SPA ha olvidado el usuario.
  await page.reload();
  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible();
});

test('con el código sin guardar solo se ven los textos legales, y al recargar la sesión sigue abierta y se conserva el destino', async ({ page }) => {
  await page.goto('/profile/settings');
  await page.getByRole('link', { name: 'No tengo cuenta' }).click();
  await sendRegisterForm(page, newUserData());
  const code = await readCode(page);

  // La casilla vuelve sin marcar: se ha salido de la página del código y se ha vuelto a ella.
  const saved = page.getByLabel('Lo he guardado');
  await saved.check();
  await page.getByRole('link', { name: 'Kudos, ir a la portada' }).click();
  await expect(saved).not.toBeChecked();
  await saved.check();
  await userPill(page).click();
  await page.getByRole('menuitem', { name: 'Wishlist' }).click();
  await expect(saved).not.toBeChecked();
  await page.getByRole('link', { name: 'Privacidad', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Política de privacidad', level: 1 })).toBeVisible();
  await page.goBack();
  await expect(page).toHaveURL(/\/register$/);
  expect(await readCode(page)).toBe(code);

  await page.reload();
  await skipOnboarding(page);
  await expect(page).toHaveURL('/profile/settings');
  await expect(userPill(page)).toBeVisible();
});

test('si la sesión caduca con el código en pantalla, no se pierde y al continuar se pide entrar', async ({ page }) => {
  const user = newUserData();
  await page.route(`${API_URL}/api/profile/minimal`, (route) => route.fulfill({ status: 401, json: {} }), { times: 1 });
  await page.goto('/register');
  await sendRegisterForm(page, user);
  await expect(page.getByText('Tu sesión ha expirado.')).toBeVisible();
  await expect(recoveryCode(page)).toBeVisible();

  await page.getByLabel('Lo he guardado').check();
  await page.getByRole('button', { name: 'Continuar' }).click();
  await expect(page).toHaveURL(/\/login$/);
  await submitLogin(page, user);
  await expect(userPill(page)).toBeVisible();
});

test('recuperar la cuenta con el código cambia la contraseña y da otro código', async ({ page }) => {
  const user = await registerUser();
  const password = 'otra-contrasena-1234';

  await page.goto('/login');
  await page.getByRole('link', { name: '¿Olvidaste tu contraseña?' }).click();
  // La página se carga bajo demanda y, mientras, sigue la del login, que también tiene «Nombre de usuario».
  await expect(page.getByRole('heading', { name: 'Recuperar contraseña' })).toBeVisible();
  await page.getByLabel('Nombre de usuario').fill(user.username);
  await page.getByLabel('Nueva contraseña').fill(password);
  await page.getByLabel('Confirmar contraseña').fill(password);
  const codeField = page.getByLabel('Código de recuperación');
  const submit = page.getByRole('button', { name: 'Cambiar contraseña' });

  await codeField.fill('AAAA-AAAA-AAAA-AAAA-AAAA');
  await submit.click();
  await expect(codeField).toHaveAccessibleDescription('El nombre de usuario o el código de recuperación no son correctos.');

  await codeField.fill(user.recoveryCode);
  await submit.click();
  await expect(page.getByRole('heading', { name: 'Contraseña cambiada' })).toBeVisible();
  expect(await readCode(page)).not.toBe(user.recoveryCode);
  await page.getByLabel('Lo he guardado').check();
  await page.getByRole('button', { name: 'Ir a iniciar sesión' }).click();
  await expect(page).toHaveURL(/\/login$/);

  await loginWithForm(page, { username: user.username, password });
});

test('desde «Ajustes» se genera otro código con la contraseña', async ({ page }) => {
  const user = await registerUser();
  await login(page, user);
  await page.goto('/profile');
  await expect(page.getByLabel('Nombre de usuario')).toHaveValue(user.username);
  await expect(page.getByText('No tienes código de recuperación.')).toHaveCount(0);

  await page.goto('/profile/settings');
  await page.getByRole('button', { name: 'Generar código' }).click();
  const dialog = page.getByRole('dialog', { name: 'Generar código' });
  const password = dialog.getByLabel('Contraseña', { exact: true });
  await password.fill('no-es-la-mia');
  await password.press('Enter');
  await expect(password).toHaveAccessibleDescription('La contraseña no es correcta.');

  await password.fill(user.password);
  await password.press('Enter');
  await expect(dialog).toHaveCount(0);
  await expect(recoveryCode(page)).toBeFocused();
  expect(await readCode(page)).not.toBe(user.recoveryCode);

  await page.getByLabel('Lo he guardado').check();
  await page.getByRole('button', { name: 'Hecho' }).click();
  await expect(recoveryCode(page)).toHaveCount(0);
  await expect(page.getByRole('heading', { name: 'Código de recuperación' })).toBeFocused();
});

test('una cuenta anterior entra con su correo, ve su nombre de usuario y se le pide generar un código', async ({ page }) => {
  await loginWithForm(page, { username: EMAIL_USER.email, password: EMAIL_USER.password });
  await expect(userMenuButton(page)).toContainText(EMAIL_USER.username);

  await page.getByRole('button', { name: /^Notificaciones/ }).click();
  await page.getByRole('button', { name: `Tu nombre de usuario es ${EMAIL_USER.username}` }).click();
  await expect(page).toHaveURL(/\/profile$/);
  await expect(page.getByLabel('Nombre de usuario')).toHaveValue(EMAIL_USER.username);

  // Tampoco tiene código de recuperación: el perfil se lo recuerda.
  await expect(page.getByText('No tienes código de recuperación.')).toBeVisible();
  await page.getByRole('link', { name: 'Generar código' }).click();
  await expect(page).toHaveURL('/profile/settings#privacy');
});

test('«Recordarme» deja una cookie httpOnly de 30 días; sin marcarlo, no', async ({ page }) => {
  const user = await registerUser();

  await loginWithForm(page, user);
  expect((await page.context().cookies(API_URL)).filter(isRememberCookie)).toHaveLength(0);
  // La SPA no guarda ninguna credencial: solo el usuario.
  const stored = JSON.parse(await page.evaluate(() => localStorage.getItem('kudos_session')));
  expect(Object.keys(stored.state).sort()).toEqual(['onboardingPending', 'user']);

  await userMenuButton(page).click();
  await page.getByRole('menuitem', { name: 'Cerrar sesión' }).click();
  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible();

  // La segunda vez entra directamente: el onboarding ya se terminó.
  await page.goto('/login');
  await sendLoginForm(page, user, { remember: true });
  await expect(page).toHaveURL('/');
  await expect(userPill(page)).toBeVisible();
  const [remember] = (await page.context().cookies(API_URL)).filter(isRememberCookie);
  expect(remember?.httpOnly).toBe(true);
  const days = (remember.expires - Date.now() / 1000) / 86400;
  expect(days).toBeGreaterThan(29);
  expect(days).toBeLessThanOrEqual(30);
});

test('si la API tiene una sesión que la SPA no conoce, el login la cierra y entra', async ({ page }) => {
  const user = await registerUser();
  // Solo las cookies, sin el usuario en localStorage: la SPA no sabe que hay sesión.
  const { cookies } = await apiSession(user);
  await page.context().addCookies(await cookies());
  await page.goto('/');
  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible();

  const statuses = [];
  page.on('response', (response) => {
    const url = response.url();
    if (response.request().method() === 'POST' && (url === `${API_URL}/api/login` || url === `${API_URL}/api/logout`)) {
      statuses.push(`${url.slice(url.lastIndexOf('/') + 1)} ${response.status()}`);
    }
  });

  // La API responde 409 (no el 302 del middleware `guest`): la SPA cierra esa sesión y repite el login.
  await loginWithForm(page, user);
  expect(statuses).toEqual(['login 409', 'logout 200', 'login 200']);
});
