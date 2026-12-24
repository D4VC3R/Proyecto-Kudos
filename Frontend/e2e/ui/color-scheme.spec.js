import { test, expect } from '../support/fixtures.js';

const colorSchemeMeta = (page) => page.locator('meta[name="color-scheme"]');
const rootColorScheme = (page) => page.evaluate(() => getComputedStyle(document.documentElement).colorScheme);
const storeMode = (page, mode) =>
  page.addInitScript((value) => localStorage.setItem('kudos.theme', JSON.stringify({ palette: 'azulejo', mode: value })), mode);

// La meta `color-scheme` decide el lienzo y las barras de desplazamiento hasta que carga el CSS, así que el script en
// línea de `index.html` tiene que dejarla en el modo efectivo antes que el JavaScript de la aplicación.
test.describe('color-scheme', () => {
  test.use({ colorScheme: 'dark' });

  const CASES = [
    { stored: null, expected: 'dark', title: 'con el modo del sistema, el del sistema operativo' },
    { stored: 'light', expected: 'light', title: 'con el modo claro guardado, aunque el sistema esté en oscuro' },
  ];

  for (const { stored, expected, title } of CASES) {
    test(`${title}, antes del JavaScript de la aplicación`, async ({ page }) => {
      if (stored) await storeMode(page, stored);
      // Sin el bundle solo corre el script en línea.
      await page.route('**/assets/*.js', (route) => route.abort('blockedbyclient'));
      await page.goto('/');

      await expect(colorSchemeMeta(page)).toHaveAttribute('content', expected);
      expect(await page.evaluate(() => document.documentElement.classList.contains('dark'))).toBe(expected === 'dark');
    });
  }

  test('sigue al interruptor de la cabecera y coincide con el CSS', async ({ page }) => {
    await page.goto('/');
    await expect(colorSchemeMeta(page)).toHaveAttribute('content', 'dark');
    expect(await rootColorScheme(page)).toBe('dark');

    await page.getByRole('button', { name: 'Cambiar a modo claro' }).click();
    await expect(colorSchemeMeta(page)).toHaveAttribute('content', 'light');
    expect(await rootColorScheme(page)).toBe('light');

    await page.getByRole('button', { name: 'Cambiar a modo oscuro' }).click();
    await expect(colorSchemeMeta(page)).toHaveAttribute('content', 'dark');
    expect(await rootColorScheme(page)).toBe('dark');
  });
});
