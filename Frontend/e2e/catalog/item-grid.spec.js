import { test, expect } from '../support/fixtures.js';
import { API_URL, LIST_ITEM } from '../support/env.js';

const PAGES = 3;
const PER_PAGE = 20;
const TARGET = 40;

// Con una ventana de móvil la rejilla va a dos columnas: la tarjeta 41 queda a unas veinte filas de la cabecera, así
// que cualquier diferencia entre el alto que se reserva a una tarjeta y el real se acumula y se nota al volver.
test.use({ viewport: { width: 412, height: 823 } });

test('volver a Explorar desde una ficha deja la tarjeta donde estaba', async ({ page, request }) => {
  // Los datos de los E2E tienen un ítem por categoría: cada página se llena con copias suyas, con títulos de una y de
  // dos líneas para que las tarjetas no midan todas lo mismo.
  const listing = await (await request.get(`${API_URL}/api/items?category_slug=${LIST_ITEM.category}&per_page=${PER_PAGE}`)).json();
  const [item] = listing.data;
  await page.route(
    (url) => url.href.startsWith(`${API_URL}/api/items?`),
    (route) => {
      const current = Number(new URL(route.request().url()).searchParams.get('page') ?? 1);
      const data = Array.from({ length: PER_PAGE }, (_, i) => {
        const n = (current - 1) * PER_PAGE + i;
        return { ...item, id: `${item.id.slice(0, -3)}${String(n).padStart(3, '0')}`, name: n % 3 ? `${item.name} ${n}` : `${item.name} con un subtítulo bastante largo ${n}` };
      });
      return route.fulfill({ json: { ...listing, data, meta: { ...listing.meta, current_page: current, per_page: PER_PAGE, has_more: current < PAGES } } });
    },
  );

  await page.goto(`/${LIST_ITEM.category}/explore`);
  const cards = page.locator('[data-explore-grid] > li');
  await expect(cards).toHaveCount(PER_PAGE);
  // Baja como un usuario, para que el scroll infinito cargue las páginas que hacen falta.
  while ((await cards.count()) <= TARGET) {
    await page.mouse.wheel(0, 600);
    await page.waitForTimeout(100);
  }

  const target = cards.nth(TARGET);
  await target.evaluate((li) => li.scrollIntoView({ block: 'center' }));
  await page.waitForTimeout(300);
  const topBefore = await target.evaluate((li) => li.getBoundingClientRect().top);

  await target.locator('a').first().click();
  await expect(page).toHaveURL(/\/item\//);
  await page.goBack();
  await expect(page).toHaveURL(`/${LIST_ITEM.category}/explore`);
  await expect(cards.nth(TARGET)).toBeInViewport();
  await page.waitForTimeout(500);

  const topAfter = await cards.nth(TARGET).evaluate((li) => li.getBoundingClientRect().top);
  expect(Math.abs(topAfter - topBefore)).toBeLessThanOrEqual(2);
});
