import { test, expect } from './support/fixtures.js';
import { API_URL, LIST_ITEM } from './support/env.js';

const ITEM_PATH = `/${LIST_ITEM.category}/item/${LIST_ITEM.id}`;

// Cuenta las transiciones de vista que se abren, sin cambiar lo que hacen.
const countViewTransitions = () => {
  window.__viewTransitions = 0;
  const start = document.startViewTransition?.bind(document);
  if (!start) return;
  document.startViewTransition = (...args) => {
    window.__viewTransitions += 1;
    return start(...args);
  };
};

const openItemFromExplore = async (page) => {
  await page.goto(`/${LIST_ITEM.category}/explore`);
  await page.locator(`a[href="${ITEM_PATH}"]`).click();
  await expect(page).toHaveURL(ITEM_PATH);
};

test('la ficha abierta desde una tarjeta pinta el nombre antes de que responda la API', async ({ page }) => {
  await page.addInitScript(countViewTransitions);
  // La ficha completa tarda: lo que se ve mientras tanto sale del ítem de la tarjeta.
  let releaseItem;
  const itemReleased = new Promise((resolve) => { releaseItem = resolve; });
  await page.route(`${API_URL}/api/items/${LIST_ITEM.id}`, async (route) => {
    await itemReleased;
    await route.continue();
  });

  await openItemFromExplore(page);

  const column = page.getByRole('article').filter({ has: page.getByRole('heading', { level: 1, name: LIST_ITEM.name }) });
  await expect(column).toHaveAttribute('aria-busy', 'true');
  // Se llega con la transición del póster: la página no suma su propio fundido.
  expect(await page.evaluate(() => window.__viewTransitions)).toBe(1);
  await expect(page.getByRole('navigation', { name: 'Migas de pan' }).locator('..')).not.toHaveClass(/animate-fade-in/);

  releaseItem();
  await expect(column).not.toHaveAttribute('aria-busy');
  await expect(page.getByText('Nota de la comunidad')).toBeVisible();
});

test.describe('con prefers-reduced-motion', () => {
  test.use({ reducedMotion: 'reduce' });

  test('la tarjeta abre la ficha sin transición', async ({ page }) => {
    await page.addInitScript(countViewTransitions);

    await openItemFromExplore(page);

    await expect(page.getByRole('heading', { level: 1, name: LIST_ITEM.name })).toBeVisible();
    await expect(page.getByText('Nota de la comunidad')).toBeVisible();
    expect(await page.evaluate(() => window.__viewTransitions)).toBe(0);
  });
});
