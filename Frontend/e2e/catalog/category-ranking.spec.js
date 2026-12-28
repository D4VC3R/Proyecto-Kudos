import { test, expect, expectAccessible, mockImages, storeMode } from '../support/fixtures.js';
import { API_URL } from '../support/env.js';

const PER_PAGE = 12;
const CDN = 'https://imagenes.test';
const LONG_NAME = 'Ley y orden: Unidad de Víctimas Especiales y otros sucesos extraordinarios de la gran ciudad';
// El segundo no tiene carátula y el cuarto, tampoco votos.
const TITLES = [
  [LONG_NAME, 95.3, true], ['Sin carátula', 91, false], ['Tercera', 90, true], ['Cuarta', null, false],
  ...Array.from({ length: 16 }, (_, i) => [`Película ${i + 5}`, 60 - i, true]),
];

const CATEGORY = { id: 'c1', name: 'Películas', slug: 'peliculas' };
const CURIOSITIES = [
  ['most_votes', 412, 'votes', LONG_NAME], ['worst_rated_this_month', 32, 'average', 'Crepúsculo'], ['most_divisive', 34.6, 'deviation', 'Mother!'],
].map(([key, value, unit, name], i) => (
  { key, value, unit, category: CATEGORY, item: { id: `c${i + 1}`, name, images: [], rating_avg: 50, vote_count: 5 } }
));

// El ranking depende de los votos de los demás tests: aquí se responde uno fijo.
const mockRanking = async (page, titles, curiosities = []) => {
  const items = titles.map(([name, rating, hasCover], i) => ({
    id: `i${i + 1}`,
    name,
    images: hasCover ? [{ variants: { thumb: `${CDN}/${i + 1}.jpg`, banner: null }, meta: null, alt: null }] : [],
    rating_avg: rating,
    vote_count: rating === null ? 0 : 5,
  }));

  await mockImages(page, CDN, { width: 400, height: 300 });
  await page.route(`${API_URL}/api/categories/peliculas/ranking/curiosities`, (route) => route.fulfill({ json: { data: curiosities } }));
  await page.route(`${API_URL}/api/categories/peliculas/ranking*`, (route) => {
    const current = Number(new URL(route.request().url()).searchParams.get('page') ?? 1);
    return route.fulfill({
      json: {
        data: { category: CATEGORY, ranking: items.slice((current - 1) * PER_PAGE, current * PER_PAGE) },
        meta: { current_page: current, last_page: Math.ceil(items.length / PER_PAGE), per_page: PER_PAGE, total: items.length },
      },
    });
  });
};

const band = (page) => page.getByRole('region', { name: 'Top Películas' });
const places = (page) => band(page).getByRole('listitem').filter({ hasText: /Puesto \d+:/ });
const place = (page, rank) => places(page).filter({ hasText: new RegExp(`Puesto ${rank}:`) });

test('el podio lleva las carátulas, con el primero en el centro, y la lista sigue en el cuarto', async ({ page }) => {
  await mockRanking(page, TITLES);
  await page.goto('/peliculas');

  await expect(places(page)).toContainText(TITLES.slice(0, PER_PAGE).map(([name], i) => `Puesto ${i + 1}: ${name}`));
  const [first, second, third] = await Promise.all([1, 2, 3].map((rank) => place(page, rank).boundingBox()));
  expect(second.x).toBeLessThan(first.x);
  expect(first.x).toBeLessThan(third.x);
  expect(first.height).toBeGreaterThan(second.height);
  expect(second.height).toBeGreaterThan(third.height);

  await expect(place(page, 1)).toContainText('Nota 95 de 100');
  await expect(place(page, 1).locator('img')).toHaveAttribute('src', `${CDN}/1.jpg`);
  // Sin carátula, las iniciales; sin votos, el sello lo dice.
  await expect(place(page, 2).locator('img')).toHaveCount(0);
  await expect(place(page, 2)).toContainText('SC');
  await expect(place(page, 4)).toContainText('Sin nota');
  for (const rank of [1, 4]) {
    await expect(place(page, rank).getByRole('link')).toHaveAttribute('href', `/peliculas/item/i${rank}`);
  }

  await page.getByRole('button', { name: 'Siguiente', exact: true }).click();
  await expect(places(page).first()).toContainText('Puesto 13: ');
  await expect(places(page)).toHaveCount(TITLES.length - PER_PAGE);
});

test('con dos títulos empatados, solo salen sus dos puestos', async ({ page }) => {
  await mockRanking(page, [['Ana', 80, true], ['Berta', 80, true]]);
  await page.goto('/peliculas');

  await expect(places(page)).toContainText(['Puesto 1: Ana', 'Puesto 2: Berta']);
});

test('las curiosidades de la categoría llevan a su ficha', async ({ page }) => {
  await mockRanking(page, TITLES, CURIOSITIES);
  await page.goto('/peliculas');

  await expect(band(page)).toContainText('Aquí opina todo el mundo');
  await expect(band(page)).toContainText('±35');
  await expect(band(page).getByRole('link', { name: 'Crepúsculo' })).toHaveAttribute('href', '/peliculas/item/c2');
});

test('a 320 px nada se sale y un título largo no hace crecer su peldaño', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 800 });
  await mockRanking(page, TITLES, CURIOSITIES);
  await page.goto('/peliculas');

  await expect(place(page, 1)).toBeVisible();
  await expect(band(page)).toContainText('Amor u odio');
  expect(await place(page, 1).evaluate((step) => step.offsetHeight === parseFloat(getComputedStyle(step).minHeight))).toBe(true);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
});

for (const mode of ['light', 'dark']) {
  test(`el ranking de una categoría pasa axe (${mode})`, async ({ page }) => {
    await storeMode(page, mode);
    await mockRanking(page, TITLES, CURIOSITIES);
    await page.goto('/peliculas');
    await expect(place(page, 1)).toBeVisible();
    await expect(band(page)).toContainText('Amor u odio');
    await expectAccessible(page, '#contenido');
  });
}
