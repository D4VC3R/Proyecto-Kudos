import { test, expect, content, expectAccessible, login, registerUser, storeMode } from '../support/fixtures.js';

const SECTIONS = [
  'Votar y descubrir', 'Kudos y niveles', 'Tu ADN cultural', 'Almas gemelas', 'Conexiones y mensajes', 'Importar tus notas',
  'Listas y wishlist', 'Qué ven los demás de ti',
];
const sectionTitles = (page) => content(page).getByRole('heading', { level: 2 });

test('se llega desde el pie sin cuenta, y una función privada lleva a entrar', async ({ page }) => {
  await page.goto('/ranking');
  await page.getByRole('contentinfo').getByRole('link', { name: 'Cómo funciona' }).click();
  await expect(page).toHaveTitle('Cómo funciona Kudos');
  await expect(page.locator('meta[name="description"]')).toHaveAttribute('content', /^Cómo se vota en Kudos/);
  await expect(sectionTitles(page)).toHaveText([...SECTIONS, 'Empieza a votar']);

  await page.getByRole('region', { name: 'Listas y wishlist' }).getByRole('link', { name: 'Tu wishlist' }).click();
  await expect(page).toHaveURL(/\/login$/);
});

test('con sesión, cada apartado enlaza a una página que existe', async ({ page }) => {
  await login(page, await registerUser());
  await page.goto('/como-funciona');
  await expect(sectionTitles(page)).toHaveText(SECTIONS);
  for (const name of SECTIONS) {
    await expect(page.getByRole('region', { name, exact: true }).getByRole('link')).not.toHaveCount(0);
  }

  const paths = await content(page).getByRole('link').evaluateAll((links) => links.map((link) => link.getAttribute('href')));
  for (const path of paths) {
    await page.goto(path);
    await expect(content(page).getByRole('heading', { level: 1 })).toBeVisible();
    expect(page.url()).toContain(path);
  }
});

for (const mode of ['light', 'dark']) {
  test(`en modo ${mode === 'light' ? 'claro' : 'oscuro'} cabe en 320 px y no tiene fallos de axe`, async ({ page }) => {
    await storeMode(page, mode);
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto('/como-funciona');
    await expect(sectionTitles(page)).toHaveCount(SECTIONS.length + 1);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    await expectAccessible(page, '#contenido');
  });
}
