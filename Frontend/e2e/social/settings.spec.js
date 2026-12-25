import { test, expect, apiSession, expectAccessible, login, registerUser, storeMode } from '../support/fixtures.js';
import { API_URL } from '../support/env.js';

const SETTINGS_PATH = '/profile/settings';

// Con el nombre y la descripción de cada uno: son lo que se acepta al activarlo.
const SWITCHES = [
  ['Hacer público mi perfil', /^Cualquiera podrá ver en \/u\/tu_nombre .* nunca se muestran\.$/],
  ['Mostrar mi ADN', /^Si tu perfil es público, enseñará también /],
  ['Mostrar coincidencias de mi wishlist a mis conexiones', 'Tus conexiones verán los títulos de tu wishlist que también estén en la suya. El resto sigue siendo privado.'],
  ['Mis conexiones pueden ver mis notas', /^En la ficha de cada título que hayas valorado, tus conexiones verán /],
];

const section = (page, name) => page.getByRole('region', { name, exact: true });

for (const mode of ['light', 'dark']) {
  test(`en modo ${mode === 'light' ? 'claro' : 'oscuro'}, todo empieza desactivado, dice qué verán los demás y cabe en 320 px, sin fallos de axe`, async ({ page }) => {
    await storeMode(page, mode);
    await page.setViewportSize({ width: 320, height: 640 });
    await login(page, await registerUser());
    await page.goto(SETTINGS_PATH);

    const switches = section(page, 'Qué comparto').getByRole('switch');
    await expect(switches).toHaveCount(SWITCHES.length);
    for (const [name, description] of SWITCHES) {
      await expect(page.getByRole('switch', { name })).not.toBeChecked();
      await expect(page.getByRole('switch', { name })).toHaveAccessibleDescription(description);
    }
    await expect(section(page, 'Almas gemelas').getByRole('button', { name: 'Activar «Almas gemelas»' })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    await switches.first().click();
    await expect(page.getByText('Has activado «Hacer público mi perfil».')).toBeVisible();
    await expectAccessible(page, '#contenido');
  });
}

test('un interruptor se guarda al cambiarlo, también con el teclado, y vuelve atrás si falla', async ({ page }) => {
  await login(page, await registerUser());
  await page.goto(SETTINGS_PATH);
  const isPublic = page.getByRole('switch', { name: 'Hacer público mi perfil' });

  await isPublic.press('Space');
  await expect(isPublic).toBeChecked();
  await expect(page.getByText('Has activado «Hacer público mi perfil».')).toBeVisible();
  await expect(isPublic).toBeFocused();
  await page.reload();
  await expect(isPublic).toBeChecked();

  await page.route(`${API_URL}/api/profile`, (route) => (route.request().method() === 'PUT' ? route.abort() : route.fallback()));
  await isPublic.click();
  await expect(page.getByRole('status').filter({ hasText: 'No se ha podido' })).toBeVisible();
  await expect(isPublic).toBeChecked();
  await page.unroute(`${API_URL}/api/profile`);

  await isPublic.click();
  await expect(page.getByText('Has desactivado «Hacer público mi perfil».')).toBeVisible();
  await page.reload();
  await expect(isPublic).not.toBeChecked();
});

test('«Almas gemelas» se activa con la fecha de nacimiento y se desactiva tras avisar', async ({ page }) => {
  const user = await registerUser();
  await login(page, user);
  await page.goto(SETTINGS_PATH);
  const soulmates = section(page, 'Almas gemelas');
  const activate = soulmates.getByRole('button', { name: 'Activar «Almas gemelas»' });
  const deactivate = soulmates.getByRole('button', { name: 'Desactivar «Almas gemelas»' });
  const content = soulmates.locator('[tabindex="-1"]').first();

  await soulmates.getByLabel('Fecha de nacimiento').fill('1992-03-04');
  await activate.press('Enter');
  await expect(deactivate).toBeVisible();
  await expect(content).toBeFocused();
  await expect(soulmates.getByRole('heading', { name: 'Qué verán los demás' })).toBeVisible();

  await deactivate.press('Enter');
  const dialog = page.getByRole('dialog', { name: '¿Desactivar «Almas gemelas»?' });
  await expect(dialog).toContainText('se romperán tus conexiones');
  await dialog.getByRole('button', { name: 'Desactivar' }).press('Enter');
  await expect(activate).toBeVisible();
  await expect(content).toBeFocused();
  expect((await (await apiSession(user)).get('/profile')).soulmates_enabled).toBe(false);
});

test('las direcciones antiguas llevan a su sección, con el foco en ella', async ({ page }) => {
  await login(page, await registerUser());

  for (const [path, name] of [['privacy', 'Privacidad y datos'], ['platforms', 'Mis plataformas']]) {
    await page.goto(`/profile/${path}`);
    await expect(page).toHaveURL(`${SETTINGS_PATH}#${path}`);
    await expect(section(page, name)).toBeFocused();
    await expect(section(page, name).getByRole('heading', { level: 2 })).toBeInViewport();
  }
});
