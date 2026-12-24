import { test, expect, login, registerUser, userMenuButton } from '../support/fixtures.js';
import { API_URL } from '../support/env.js';

// La región aria-live de cada formulario (FormErrorAnnouncer).
const errorRegion = (form) => form.locator('[aria-live="polite"]');

test('el login valida solo con Zod, lleva el foco al primer error y anuncia los que cambian', async ({ page }) => {
  await page.goto('/login');
  const form = page.locator('form').filter({ has: page.getByRole('button', { name: 'Iniciar sesión' }) });
  const username = form.getByLabel('Nombre de usuario');
  const password = form.getByLabel('Contraseña', { exact: true });

  await expect(form).toHaveAttribute('novalidate', '');
  await expect(username).toHaveAttribute('autocomplete', 'username');
  await expect(username).toHaveAttribute('spellcheck', 'false');
  await expect(username).toHaveAttribute('enterkeyhint', 'next');
  await expect(password).toHaveAttribute('autocomplete', 'current-password');
  await expect(password).toHaveAttribute('enterkeyhint', 'done');

  // Los dos campos vacíos, enviando con Enter desde la contraseña.
  await password.focus();
  await page.keyboard.press('Enter');

  await expect(username).toBeFocused();
  await expect(username).toHaveAttribute('aria-invalid', 'true');
  await expect(username).toHaveAccessibleDescription('El nombre de usuario es obligatorio');
  await expect(password).toHaveAccessibleDescription('La contraseña es obligatoria');

  // Los errores del envío los lee el lector al llegar el foco al campo: la región no los repite.
  await page.waitForTimeout(800);
  await expect(errorRegion(form)).toHaveText('');

  // Un error que cambia al corregir el campo sí se anuncia, y se retira cuando el campo es válido.
  await username.fill('alguien');
  await expect(username).not.toHaveAttribute('aria-invalid', 'true');
  await username.fill('');
  await expect(username).toHaveAccessibleDescription('El nombre de usuario es obligatorio');
  await expect(errorRegion(form)).toHaveText('Nombre de usuario: El nombre de usuario es obligatorio');

  await username.fill('alguien@kudos.test');
  await expect(username).not.toHaveAttribute('aria-invalid', 'true');
  await expect(errorRegion(form)).toHaveText('');
});

test('los campos del login siguen activos mientras se envía', async ({ page, request }) => {
  const user = await registerUser(request);

  // Se retiene el inicio de sesión para ver el formulario durante el envío.
  let release;
  const held = new Promise((resolve) => { release = resolve; });
  await page.route(`${API_URL}/api/login`, async (route) => {
    await held;
    await route.continue();
  });

  await page.goto('/login');
  const username = page.getByLabel('Nombre de usuario');
  const password = page.getByLabel('Contraseña', { exact: true });
  await username.fill(user.username);
  await password.fill(user.password);
  await password.press('Enter');

  await expect(page.getByRole('button', { name: 'Iniciar sesión' })).toBeDisabled();
  await expect(username).toBeEnabled();
  await expect(password).toBeEnabled();
  await expect(password).toBeFocused();

  release();
  await expect(page).not.toHaveURL(/\/login$/);
});

test('el registro autocompleta bien y anuncia el error del backend', async ({ page, request }) => {
  const user = await registerUser(request);

  await page.goto('/register');
  const form = page.locator('form').filter({ has: page.getByRole('button', { name: 'Registrarse' }) });
  const username = form.getByLabel('Nombre de usuario');
  const password = form.getByLabel('Contraseña', { exact: true });
  const confirmation = form.getByLabel('Confirmar contraseña');

  await expect(form).toHaveAttribute('novalidate', '');
  await expect(username).toHaveAttribute('autocomplete', 'username');
  await expect(username).toHaveAttribute('autocorrect', 'off');
  await expect(username).toHaveAttribute('autocapitalize', 'none');
  await expect(password).toHaveAttribute('autocomplete', 'new-password');
  await expect(confirmation).toHaveAttribute('autocomplete', 'new-password');
  await expect(confirmation).toHaveAttribute('enterkeyhint', 'done');
  await expect(username).toHaveAccessibleDescription(/^Entre 3 y 30 caracteres/);

  await username.fill(user.username);
  await password.fill(user.password);
  await confirmation.fill(user.password);
  await form.getByLabel(/acepto la política de privacidad/).check();
  await form.getByLabel('Tengo 14 años o más').check();
  await form.getByRole('button', { name: 'Registrarse' }).press('Enter');

  // El 422 marca el campo sin llevarle el foco: la región lo anuncia.
  await expect(username).toHaveAttribute('aria-invalid', 'true');
  await expect(errorRegion(form)).toHaveText(/^Nombre de usuario: .*ya está en uso/);
  await expect(password).toHaveValue(user.password);
  await expect(form.getByLabel('Tengo 14 años o más')).toBeChecked();
  await expect(page).toHaveURL(/\/register$/);
});

test('recuperar la cuenta autocompleta bien y valida solo con Zod', async ({ page }) => {
  await page.goto('/forgot-password');
  const username = page.getByLabel('Nombre de usuario');
  const code = page.getByLabel('Código de recuperación');
  await expect(page.locator('form').filter({ has: code })).toHaveAttribute('novalidate', '');
  await expect(username).toHaveAttribute('autocomplete', 'username');
  await expect(code).toHaveAttribute('autocomplete', 'off');
  await expect(page.getByLabel('Nueva contraseña')).toHaveAttribute('autocomplete', 'new-password');
  await username.fill('alguien');
  await username.press('Enter');
  await expect(code).toBeFocused();
  await expect(code).toHaveAccessibleDescription('El código de recuperación es obligatorio');
});

test('los enlaces de los correos antiguos llevan al inicio de sesión', async ({ page }) => {
  for (const path of ['/verify-email?verify_url=x', '/password-reset/token-de-prueba?email=alguien%40kudos.test']) {
    await page.goto(path);
    await expect(page).toHaveURL('/login');
  }
});

test('el nombre de usuario se cambia en el perfil, pero no se vacía', async ({ page, request }) => {
  const user = await registerUser(request);
  await login(page, user);
  await page.goto('/profile');
  const username = page.getByLabel('Nombre de usuario');
  const save = page.getByRole('button', { name: 'Guardar cambios' });

  await username.fill('');
  await save.click();
  await expect(username).toHaveAttribute('aria-invalid', 'true');

  await username.fill(`${user.username}_2`);
  await page.getByLabel('Contraseña actual').fill(user.password);
  await save.click();
  // La cabecera y la tarjeta del perfil se actualizan sin recargar.
  await expect(userMenuButton(page)).toContainText(`${user.username}_2`);
  await expect(page.getByRole('heading', { name: `${user.username}_2` })).toBeVisible();
});

test('el correo se añade y se borra en el perfil con la contraseña actual', async ({ page, request }) => {
  const user = await registerUser(request);
  const address = `${user.username}@kudos.test`;
  await login(page, user);
  await page.goto('/profile');
  const email = page.getByLabel('Correo electrónico (opcional)');
  const password = page.getByLabel('Contraseña actual');
  const save = page.getByRole('button', { name: 'Guardar cambios' });
  const card = page.locator('[data-identity-card]');

  await expect(email).toHaveAttribute('autocomplete', 'email');
  await expect(password).toHaveCount(0);

  await email.fill(address);
  await expect(password).toHaveAttribute('autocomplete', 'current-password');
  await save.click();
  await expect(password).toHaveAttribute('aria-invalid', 'true');
  await password.fill('no-es-la-contrasena');
  await save.click();
  await expect(password).toHaveAccessibleDescription('La contraseña no es correcta.');

  await password.fill(user.password);
  await save.click();
  await expect(card).toContainText(address);
  // Guardado, el correo vuelve a coincidir con el de la cuenta: ya no hace falta la contraseña.
  await expect(password).toHaveCount(0);

  await email.fill('');
  await password.fill(user.password);
  await save.click();
  await expect(card).not.toContainText(address);
});

test('el perfil no se guarda con la fecha de nacimiento a medio borrar', async ({ page, request }) => {
  const user = await registerUser(request);
  await login(page, user);
  await page.goto('/profile');

  const form = page.locator('form').filter({ has: page.getByRole('button', { name: 'Guardar cambios' }) });
  const birthdate = form.locator('input[type="date"]');
  await expect(birthdate).toHaveAccessibleName('Fecha de nacimiento');
  await birthdate.fill('2000-01-02');
  // Borrar un trozo deja el valor vacío con `validity.badInput`: Zod lo aceptaría como «sin fecha».
  await birthdate.click();
  await page.keyboard.press('Backspace');
  expect(await birthdate.evaluate((input) => input.validity.badInput)).toBe(true);

  const updates = [];
  page.on('request', (sent) => {
    if (sent.method() === 'PUT' && sent.url() === `${API_URL}/api/profile`) updates.push(sent);
  });
  await form.getByRole('button', { name: 'Guardar cambios' }).click();

  // La validación nativa para el envío y deja el foco en la fecha.
  await expect(birthdate).toBeFocused();
  await page.waitForTimeout(500);
  expect(updates).toHaveLength(0);
});
