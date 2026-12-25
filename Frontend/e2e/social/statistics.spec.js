import {
  test, expect, createVoter, expectAccessible, login, patchJson, rateItems, registerUser, storeMode,
} from '../support/fixtures.js';
import { API_URL, FIXED_ITEMS } from '../support/env.js';

const STATISTICS_URL = `${API_URL}/api/profile/statistics`;

test('con notas, enseña el reparto, la actividad, los 100 mejores y los récords', async ({ page }) => {
  const user = await createVoter();
  await rateItems(user.api, FIXED_ITEMS, 60);
  await login(page, user);
  await page.goto('/profile/stats');

  const panel = page.getByRole('tabpanel');
  const card = (title) => panel.getByRole('listitem').filter({ has: page.getByText(title, { exact: true }) });
  await expect(panel.getByText('Esta página solo la ves tú.')).toBeVisible();
  await expect(card('Títulos valorados')).toContainText('10');
  await expect(card('Puntuación media')).toContainText('75 de 100');
  await expect(card('Categoría favorita')).toContainText('Películas');

  const distribution = panel.getByRole('list', { name: 'Distribución de votos' });
  await expect(distribution.getByRole('listitem').filter({ hasText: 'De 60 a' })).toContainText('5 votos');
  await expect(distribution.getByRole('listitem').filter({ hasText: 'De 90 a' })).toContainText('5 votos');

  const months = panel.getByRole('list', { name: 'Títulos valorados cada mes' }).getByRole('listitem');
  await expect(months).toHaveCount(12);
  await expect(months.last()).toContainText('10 títulos a mano');

  // En su sección: el récord a contracorriente depende de los votos de los demás tests y también puede ser un destino.
  const top = panel.getByRole('region', { name: 'Los 100 mejores' });
  await expect(top.getByRole('listitem').filter({ hasText: 'Destinos' })).toContainText('Llevas 1 de');
  await expect(top.getByRole('progressbar', { name: 'Los mejores de Destinos' })).toBeVisible();
  await expect(panel.getByRole('region', { name: 'Tus récords' })).toContainText('10 títulos sin contar lo importado');
});

test('sin notas, lo dice y lleva a Descubrir', async ({ page }) => {
  await login(page, await registerUser());
  await page.goto('/profile/stats');

  const panel = page.getByRole('tabpanel');
  await expect(panel.getByRole('heading', { name: 'Aún no has valorado nada' })).toBeVisible();
  await expect(panel.getByRole('link', { name: 'Descubrir títulos' })).toHaveAttribute('href', '/descubrir');
  await expect(panel.getByRole('heading', { name: 'Tus notas' })).toHaveCount(0);
});

test('si la API falla, enseña el error', async ({ page }) => {
  await login(page, await registerUser());
  await page.route(STATISTICS_URL, (route) => route.fulfill({ status: 500, json: { message: 'Error' } }));
  await page.goto('/profile/stats');

  await expect(page.getByRole('heading', { name: 'No se han podido cargar tus estadísticas' })).toBeVisible({ timeout: 15_000 });
});

test.describe('a 320 px', () => {
  test.use({ viewport: { width: 320, height: 720 } });

  for (const mode of ['light', 'dark']) {
    test(`con todos los datos cabe y no tiene fallos de axe (${mode})`, async ({ page }) => {
      const user = await createVoter();
      await patchJson(page, STATISTICS_URL, (stats) => {
        const { item } = stats.records.oldest;
        stats.monthly_activity[10] = { month: stats.monthly_activity[10].month, rated: 3, imported: 1240 };
        stats.time_spent = {
          movies: { hours: 1234.4, titles: 900, without_data: 12 },
          series: { episodes: 8210, titles: 150, without_data: 0 },
        };
        stats.records = {
          oldest: { item: { ...item, released_at: '1927-01-10' }, rating: 85 },
          longest_movie: { item, rating: 90, minutes: 201 },
          contrarian: { item: { ...item, rating_avg: 40 }, rating: 95 },
          busiest_month: { month: '2026-01', titles: 34 },
        };
      });
      await storeMode(page, mode);
      await login(page, user);
      await page.goto('/profile/stats');

      const panel = page.getByRole('tabpanel');
      await expect(panel.getByText('y 1240 importados')).toBeVisible();
      await expect(panel.getByText('Unas 1234')).toBeVisible();
      await expect(panel.getByText('Sin contar 12 títulos sin duración.')).toBeVisible();
      await expect(panel.getByText('Unos 8210')).toBeVisible();
      await expect(panel.getByText('Es de 1927.')).toBeVisible();
      await expect(panel.getByText('Dura 3 h 21 min.')).toBeVisible();
      await expect(panel.getByRole('region', { name: 'Tus récords' }).getByText('enero de 2026')).toBeVisible();
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
      await expectAccessible(page, '#contenido');
    });
  }
});
