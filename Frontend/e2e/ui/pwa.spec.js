import { devices } from '@playwright/test';
import { test, expect, content, expectAccessible, login, registerUser, userPill } from '../support/fixtures.js';

// Kudos como aplicación: el manifiesto, el service worker con su página «Sin conexión» e «Instalar Kudos» en «Ajustes».

const SETTINGS_PATH = '/profile/settings';
const installSection = (page) => page.getByRole('region', { name: 'Instalar Kudos', exact: true });

// Espera a que el service worker esté activo: desde entonces responde a las navegaciones.
const waitForServiceWorker = (page) => page.evaluate(async () => {
  const { active, scope } = await navigator.serviceWorker.ready;
  return { script: new URL(active.scriptURL).pathname, scope: new URL(scope).pathname };
});

test('Chromium la puede instalar: el manifiesto y sus iconos no tienen fallos', async ({ page }) => {
  await page.goto('/');
  const cdp = await page.context().newCDPSession(page);
  const { url, errors } = await cdp.send('Page.getAppManifest');
  expect(new URL(url).pathname).toBe('/manifest.webmanifest');
  expect(errors).toEqual([]);
  expect((await cdp.send('Page.getInstallabilityErrors')).installabilityErrors).toEqual([]);
});

test('sin conexión, una navegación enseña su página y al volver se recupera la sesión, sin guardar nada', async ({ page }) => {
  await login(page, await registerUser());
  expect(await waitForServiceWorker(page)).toEqual({ script: '/sw.js', scope: '/' });
  await page.goto(`${SETTINGS_PATH}?a=1`);
  await expect(page.getByRole('region', { name: 'Qué comparto' })).toBeVisible();

  await page.context().setOffline(true);
  await page.reload();
  await expect(page.getByRole('heading', { level: 1, name: 'Sin conexión' })).toBeVisible();
  for (const colorScheme of ['light', 'dark']) {
    await page.emulateMedia({ colorScheme });
    await expectAccessible(page, 'body');
  }

  await page.context().setOffline(false);
  await page.getByRole('link', { name: 'Reintentar' }).click();
  await expect(page.getByRole('region', { name: 'Qué comparto' })).toBeVisible();
  await expect(page).toHaveURL(`${SETTINGS_PATH}?a=1`);
  await expect(userPill(page)).toBeVisible();
  expect(await page.evaluate(() => caches.keys())).toEqual([]);
});

test('«Instalar Kudos» sale en «Ajustes» solo si el navegador lo ofrece, y no abre nada hasta pulsarlo', async ({ page }) => {
  await login(page, await registerUser());
  await page.goto(SETTINGS_PATH);
  await expect(page.getByRole('region', { name: 'Privacidad y datos' })).toBeVisible();
  await expect(installSection(page)).toHaveCount(0);

  // El aviso de Chromium, que no llega en los tests. `preventDefault` es lo que evita su propia ventana.
  const isPrevented = await page.evaluate(() => {
    const event = new Event('beforeinstallprompt', { cancelable: true });
    window.promptCalls = 0;
    event.prompt = () => { window.promptCalls += 1; };
    event.userChoice = Promise.resolve({ outcome: 'dismissed' });
    window.dispatchEvent(event);
    return event.defaultPrevented;
  });
  expect(isPrevented).toBe(true);
  await expect(installSection(page)).toBeVisible();
  expect(await page.evaluate(() => window.promptCalls)).toBe(0);

  await installSection(page).getByRole('button', { name: 'Instalar Kudos' }).press('Enter');
  await expect(installSection(page)).toHaveCount(0);
  await expect(content(page)).toBeFocused();
  expect(await page.evaluate(() => window.promptCalls)).toBe(1);
});

test.describe('en un iPhone', () => {
  const { userAgent, viewport } = devices['iPhone 15'];
  test.use({ userAgent, viewport });

  test('«Ajustes» explica cómo instalarla, y deja de hacerlo cuando ya se ha abierto como aplicación', async ({ page }) => {
    await login(page, await registerUser());
    await page.goto(SETTINGS_PATH);
    await expect(installSection(page)).toContainText('elige «Añadir a pantalla de inicio»');
    await expect(installSection(page).getByRole('button')).toHaveCount(0);
    await expectAccessible(page, '#contenido');

    await page.addInitScript(() => {
      const matchMedia = window.matchMedia.bind(window);
      window.matchMedia = (query) => matchMedia(query === '(display-mode: standalone)' ? 'all' : query);
    });
    await page.reload();
    await expect(page.getByRole('region', { name: 'Privacidad y datos' })).toBeVisible();
    await expect(installSection(page)).toHaveCount(0);
  });
});
