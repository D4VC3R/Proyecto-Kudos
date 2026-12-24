import { test, expect, expectAccessible, patchJson, storeMode } from '../support/fixtures.js';
import { API_URL, PLACE_ITEM, itemPath } from '../support/env.js';

const CLIMATE = {
  temperatures: [-5.2, -1.8, 5.1, 13.2, 20.5, 24.8, 26.6, 25, 19.8, 11.9, 2.9, -0.4],
  precipitation: [0, 5.7, 9, 24, 38.4, 84, 151.3, 108.5, 63.9, 30.1, 14.1, 0],
  period: '2001-2025',
  version: 'v2.10.2',
  accessed_on: '2026-12-24',
};

const mockClimate = (page, { kind = 'ciudad', climate = CLIMATE } = {}) => (
  patchJson(page, `${API_URL}/api/items/${PLACE_ITEM.id}`, (item) => Object.assign(item, { attributes: { kind }, climate }))
);

const section = (page) => page.getByRole('region', { name: 'Clima' });
const CAPITAL_NOTE = 'Los datos son de la capital del país.';

for (const mode of ['light', 'dark']) {
  test(`en modo ${mode === 'light' ? 'claro' : 'oscuro'}, una ciudad enseña su clima y cita a NASA POWER, sin fallos de axe`, async ({ page }) => {
    await storeMode(page, mode);
    await mockClimate(page);
    await page.goto(itemPath(PLACE_ITEM));

    const rows = section(page).getByRole('table', { name: `Clima de ${PLACE_ITEM.name}, mes a mes` }).getByRole('row');
    await expect(rows).toHaveCount(13);
    await expect(rows.nth(0)).toHaveText('MesTemperatura media (°C)Precipitación (mm al mes)');
    await expect(rows.nth(1)).toHaveText('Enero-5,20');
    await expect(rows.nth(7)).toHaveText('Julio26,6151,3');

    await expect(section(page).getByText('Medias de 2001-2025.')).toBeVisible();
    await expect(section(page).getByText('servicio de climatología v2.10.2, consultado el 24 de diciembre de 2026')).toBeVisible();
    await expect(section(page).getByRole('link', { name: 'proyecto POWER' })).toHaveAttribute('href', 'https://power.larc.nasa.gov');
    await expect(section(page).getByText(CAPITAL_NOTE)).toHaveCount(0);
    await expectAccessible(page, 'article');
  });
}

test('un país dice que los datos son de la capital', async ({ page }) => {
  await mockClimate(page, { kind: 'país' });
  await page.goto(itemPath(PLACE_ITEM));

  await expect(section(page).getByText(CAPITAL_NOTE)).toBeVisible();
});

test('sin clima no hay sección', async ({ page }) => {
  await mockClimate(page, { climate: null });
  await page.goto(itemPath(PLACE_ITEM));

  await expect(page.getByText('Nota de la comunidad')).toBeVisible();
  await expect(section(page)).toHaveCount(0);
});

test.describe('en un móvil de 320 px', () => {
  test.use({ viewport: { width: 320, height: 640 }, isMobile: true, hasTouch: true });

  test('las cifras del gráfico no se pisan y la página no se ensancha', async ({ page }) => {
    await mockClimate(page);
    await page.goto(itemPath(PLACE_ITEM));

    const chart = section(page).locator('svg');
    await expect(chart.getByText('151', { exact: true })).toBeVisible();
    await expect(chart.getByText('-5', { exact: true })).toBeVisible();
    const overlaps = await chart.locator('text').evaluateAll((texts) => {
      const boxes = texts.map((text) => [text.textContent, text.getBoundingClientRect()]);
      return boxes.flatMap(([a, p], index) => boxes.slice(index + 1)
        .filter(([, q]) => p.left < q.right && q.left < p.right && p.top < q.bottom && q.top < p.bottom)
        .map(([b]) => `${a} y ${b}`));
    });
    expect(overlaps).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBe(0);
  });
});
