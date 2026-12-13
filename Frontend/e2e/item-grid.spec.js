import { test, expect } from './support/fixtures.js';
import { API_URL, LIST_ITEM } from './support/env.js';

const CARDS = 40;

// Las tarjetas que no caben en la primera pantalla llevan `content-visibility: auto`: el navegador se salta su pintado
// mientras están lejos, pero tienen que seguir en el árbol de accesibilidad y alcanzarse con el teclado.
test('Explorar difiere las tarjetas fuera de la primera pantalla sin sacarlas del teclado', async ({ page, request }) => {
  // Los datos de los E2E tienen un ítem por categoría: la página se llena con copias suyas.
  const listing = await (await request.get(`${API_URL}/api/items?category_slug=${LIST_ITEM.category}&per_page=20`)).json();
  const [item] = listing.data;
  const items = Array.from({ length: CARDS }, (_, i) => ({ ...item, id: `${item.id.slice(0, -3)}${String(i).padStart(3, '0')}`, name: `${item.name} ${i + 1}` }));
  await page.route(
    (url) => url.href.startsWith(`${API_URL}/api/items?`),
    (route) => route.fulfill({ json: { ...listing, data: items, meta: { ...listing.meta, has_more: false } } }),
  );

  await page.goto(`/${LIST_ITEM.category}/explore`);
  const cards = page.locator('[data-explore-grid] > li');
  await expect(cards).toHaveCount(CARDS);

  const contentVisibility = (index) => cards.nth(index).evaluate((li) => getComputedStyle(li).contentVisibility);
  expect(await contentVisibility(11)).toBe('visible');
  expect(await contentVisibility(12)).toBe('auto');
  expect(await contentVisibility(CARDS - 1)).toBe('auto');

  // La última tarjeta, lejos de la pantalla, sigue expuesta con su nombre.
  await expect(page.getByRole('link', { name: new RegExp(`${item.name} ${CARDS}\\b`) })).toBeAttached();

  // Tab desde la primera tarjeta recorre todas, en orden, hasta la última.
  await cards.first().locator('a').first().focus();
  const visited = new Set([0]);
  for (let presses = 0; presses < CARDS * 4 && !visited.has(CARDS - 1); presses++) {
    await page.keyboard.press('Tab');
    const index = await page.evaluate(() => {
      const li = document.activeElement?.closest('[data-explore-grid] > li');
      return li ? [...li.parentElement.children].indexOf(li) : -1;
    });
    if (index === -1) break;
    visited.add(index);
  }
  expect(visited.size).toBe(CARDS);
  await expect(cards.last()).toBeInViewport();
});
