import { test, expect, expectAccessible, mockImages, patchJson, storeMode } from '../support/fixtures.js';
import { API_URL, LIST_ITEM, itemPath } from '../support/env.js';

const LINK = 'https://www.themoviedb.org/movie/603-matrix/watch?locale=ES';
const LOGOS = 'https://image.tmdb.org/t/p/w92';

const platform = (id, name) => ({ id, name, logo_url: `${LOGOS}/${id}.jpg` });

const mockProviders = async (page, providers) => {
  await mockImages(page, LOGOS, { width: 92, height: 92 });
  await patchJson(page, `${API_URL}/api/items/${LIST_ITEM.id}`, (item) => Object.assign(item, {
    watch_providers: providers && { link: LINK, subscription: [], free: [], rent: [], buy: [], ...providers },
  }));
};

const section = (page) => page.getByRole('region', { name: 'Dónde verla' });

for (const mode of ['light', 'dark']) {
  test(`en modo ${mode === 'light' ? 'claro' : 'oscuro'}, la ficha enseña las plataformas por grupos y cita a JustWatch, sin fallos de axe`, async ({ page }) => {
    await storeMode(page, mode);
    await mockProviders(page, {
      subscription: [platform(1, 'Plataforma Uno'), platform(2, 'Plataforma Dos')],
      free: [platform(3, 'Plataforma Tres')],
      rent: [platform(4, 'Plataforma Cuatro')],
      buy: [platform(4, 'Plataforma Cuatro')],
    });
    await page.goto(itemPath(LIST_ITEM));

    await expect(section(page).getByRole('heading', { level: 3 })).toHaveText(['Suscripción', 'Gratis', 'Alquiler', 'Compra']);
    await expect(section(page).getByRole('list').first().getByRole('listitem')).toHaveText(['Plataforma Uno', 'Plataforma Dos']);
    await expect(section(page).getByRole('link', { name: 'Ver las opciones en TMDB' })).toHaveAttribute('href', LINK);
    await expect(section(page).getByText('Datos de JustWatch')).toBeVisible();
    await expect(section(page).getByRole('link', { name: 'JustWatch' })).toHaveAttribute('href', 'https://www.justwatch.com/es');
    await expectAccessible(page, 'article');
  });
}

test('si solo se puede alquilar, no salen los demás grupos', async ({ page }) => {
  await mockProviders(page, { rent: [platform(4, 'Plataforma Cuatro')] });
  await page.goto(itemPath(LIST_ITEM));

  await expect(section(page).getByRole('heading', { level: 3 })).toHaveText(['Alquiler']);
});

test('sin plataformas no aparece la sección', async ({ page }) => {
  await mockProviders(page, null);
  await page.goto(itemPath(LIST_ITEM));

  await expect(page.getByText('Nota de la comunidad')).toBeVisible();
  await expect(section(page)).toHaveCount(0);
  await expect(page.getByText(/JustWatch/)).toHaveCount(0);
});
