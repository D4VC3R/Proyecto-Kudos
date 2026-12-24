import { test, expect, apiSession, holdResponse, login, recordWrites, registerUser } from '../support/fixtures.js';
import { FILTER_ITEM, LIST_ITEM, VOTE_ITEM, itemPath } from '../support/env.js';

const card = (page, item) => page.getByRole('article', { name: item.name });
const removeButton = (page, item) => page.getByRole('button', { name: `Quitar «${item.name}» de la wishlist` });
const undoToast = (page, item) => page.getByRole('status').filter({ hasText: `Has quitado «${item.name}» de tu wishlist.` });
const undoButton = (page, item) => undoToast(page, item).getByRole('button', { name: 'Deshacer' });
const categoryFilter = (page) => page.getByLabel('Categoría', { exact: true });

// Abre la wishlist de una cuenta nueva con esos ítems guardados. Con `ordered`, el último es el primero de la lista.
const openWishlist = async (page, items, { path = '/wishlist', ordered = false } = {}) => {
  const user = await registerUser();
  const api = await apiSession(user);
  for (const [index, { id }] of items.entries()) {
    // El orden va por segundos.
    if (ordered && index > 0) await page.waitForTimeout(1100);
    await api.post('/votes', { item_id: id, type: 'want' });
  }
  await login(page, user);
  await page.goto(path);
};

test('quitar con el teclado borra el voto y pasa el foco a la tarjeta de al lado; «Deshacer» lo devuelve', async ({ page }) => {
  await openWishlist(page, [VOTE_ITEM, FILTER_ITEM, LIST_ITEM], { ordered: true });
  await expect(page.getByRole('article')).toHaveCount(3);
  const writes = recordWrites(page, '/votes');
  await page.evaluate(() => { window.__sameDocument = true; });

  await removeButton(page, FILTER_ITEM).press('Enter');
  await expect(undoToast(page, FILTER_ITEM)).toBeVisible();
  await expect(card(page, FILTER_ITEM)).toHaveCount(0);
  await expect(page.getByText('2 en tu lista')).toBeVisible();
  await expect(card(page, VOTE_ITEM)).toBeFocused();
  expect(writes).toEqual([['DELETE', null]]);

  // Se llega al aviso con el tabulador: está al final de la página.
  await expect(async () => {
    await page.keyboard.press('Tab');
    await expect(undoButton(page, FILTER_ITEM)).toBeFocused({ timeout: 50 });
  }).toPass({ intervals: [0] });
  await page.keyboard.press('Enter');

  await expect(card(page, FILTER_ITEM)).toBeFocused();
  await expect(page.getByText('3 en tu lista')).toBeVisible();
  await expect(undoToast(page, FILTER_ITEM)).toHaveCount(0);
  expect(writes.at(-1)).toEqual(['POST', { item_id: FILTER_ITEM.id, type: 'want' }]);
  expect(await page.evaluate(() => window.__sameDocument)).toBe(true);
});

test('el aviso caduca si se quita con el ratón, pero no con el teclado', async ({ page }) => {
  await openWishlist(page, [VOTE_ITEM, LIST_ITEM]);
  await expect(page.getByRole('article')).toHaveCount(2);
  await page.clock.install();

  await removeButton(page, LIST_ITEM).click();
  await expect(undoToast(page, LIST_ITEM)).toBeVisible();
  await page.mouse.move(0, 0);
  await page.clock.runFor(15_000);
  await expect(undoToast(page, LIST_ITEM)).toHaveCount(0);

  await removeButton(page, VOTE_ITEM).press('Enter');
  await expect(undoToast(page, VOTE_ITEM)).toBeVisible();
  await page.clock.runFor(60_000);
  await expect(undoToast(page, VOTE_ITEM)).toBeVisible();
});

test('al quitar el último, la wishlist queda vacía con el foco en ella, y el ítem vuelve a «Descubrir»', async ({ page }) => {
  await openWishlist(page, [VOTE_ITEM]);

  await removeButton(page, VOTE_ITEM).press('Enter');
  await expect(page.getByRole('heading', { name: 'Tu wishlist está vacía' })).toBeVisible();
  await page.keyboard.press('Tab');
  await expect(page.getByRole('main').getByRole('link', { name: 'Descubrir' })).toBeFocused();

  await page.goto(`/${VOTE_ITEM.category}/descubrir`);
  await expect(page.getByRole('heading', { level: 1, name: VOTE_ITEM.name })).toBeVisible();
});

test('el filtro por categoría va en la URL, lo aplica la API y sobrevive a la recarga', async ({ page }) => {
  await openWishlist(page, [VOTE_ITEM, LIST_ITEM]);
  await expect(page.getByRole('article')).toHaveCount(2);

  const filtered = page.waitForRequest((sent) => {
    const { pathname, searchParams } = new URL(sent.url());
    return pathname === '/api/votes/my-votes' && searchParams.get('type') === 'want'
      && searchParams.get('category_slug') === VOTE_ITEM.category;
  });
  await categoryFilter(page).selectOption(VOTE_ITEM.category);
  await filtered;
  await expect(page).toHaveURL(`/wishlist?category=${VOTE_ITEM.category}`);
  await expect(card(page, VOTE_ITEM)).toBeVisible();
  await expect(card(page, LIST_ITEM)).toHaveCount(0);
  await expect(page.getByText('1 en Series')).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Ya disponible' })).toBeVisible();

  await page.reload();
  await expect(categoryFilter(page)).toHaveValue(VOTE_ITEM.category);
  await expect(card(page, VOTE_ITEM)).toBeVisible();
  await expect(card(page, LIST_ITEM)).toHaveCount(0);
});

test('sin nada en la categoría, el estado vacío lo dice y permite quitar el filtro', async ({ page }) => {
  await openWishlist(page, [LIST_ITEM], { path: `/wishlist?category=${VOTE_ITEM.category}` });
  await expect(page.getByRole('heading', { name: 'No tienes nada de Series en tu wishlist' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Tu wishlist está vacía' })).toHaveCount(0);

  await page.getByRole('button', { name: 'Quitar filtro' }).press('Enter');
  await expect(page).toHaveURL('/wishlist');
  await expect(card(page, LIST_ITEM)).toBeVisible();
  await expect(categoryFilter(page)).toBeFocused();
});

test('una categoría que no existe en la URL no filtra ni da error', async ({ page }) => {
  await openWishlist(page, [LIST_ITEM], { path: '/wishlist?category=no-existe' });
  await expect(card(page, LIST_ITEM)).toBeVisible();
  await expect(categoryFilter(page)).toHaveValue('');
});

test('valorar un ítem con el dial lo saca de la wishlist con el mismo voto', async ({ page }) => {
  await openWishlist(page, [LIST_ITEM]);
  const writes = recordWrites(page, '/votes');

  await page.getByRole('button', { name: `Ya lo conozco: valorar «${LIST_ITEM.name}»` }).click();
  const dialog = page.getByRole('dialog', { name: LIST_ITEM.name });
  await dialog.getByRole('slider', { name: 'Tu nota' }).fill('73');
  expect(writes).toEqual([]);
  await dialog.getByRole('button', { name: 'Confirmar 73' }).click();

  await expect(page.getByRole('heading', { name: 'Tu wishlist está vacía' })).toBeVisible();
  expect(writes).toEqual([['PUT', { type: 'vote', rating: 73 }]]);
});

const pickButton = (page) => page.getByRole('button', { name: 'Elige por mí' });
const pickDialog = (page) => page.getByRole('dialog', { name: 'Elige por mí' });

test('«Elige por mí» propone un ítem, «Otra» da el otro sin repetir y «Ver ficha» lo abre, todo con el teclado', async ({ page }) => {
  await openWishlist(page, [VOTE_ITEM, LIST_ITEM]);
  const dialog = pickDialog(page);
  const proposal = dialog.getByRole('heading', { level: 2 });
  const itemLink = dialog.getByRole('link', { name: 'Ver ficha' });

  await pickButton(page).press('Enter');
  await expect(itemLink).toBeFocused();
  const [first, second] = (await proposal.textContent()) === VOTE_ITEM.name ? [VOTE_ITEM, LIST_ITEM] : [LIST_ITEM, VOTE_ITEM];
  await expect(proposal).toHaveText(first.name);
  // La primera propuesta se lee con el diálogo; las siguientes las anuncia la misma región, que no se vuelve a montar.
  await expect(dialog).toHaveAccessibleDescription(new RegExp(first.name));
  const liveRegion = await dialog.locator('[aria-live="polite"]').elementHandle();

  await page.keyboard.press('Shift+Tab');
  const another = dialog.getByRole('button', { name: 'Otra' });
  await expect(another).toBeFocused();
  for (const expected of [second, first, second]) {
    await page.keyboard.press('Enter');
    await expect(proposal).toHaveText(expected.name);
    await expect(another).toBeFocused();
    await expect(another).toBeEnabled();
  }
  expect(await liveRegion.evaluate((region) => region.isConnected && region.textContent)).toContain(second.name);

  await page.keyboard.press('Escape');
  await expect(dialog).toHaveCount(0);
  await expect(pickButton(page)).toBeFocused();

  await page.keyboard.press('Enter');
  await expect(itemLink).toBeFocused();
  const opened = (await proposal.textContent()) === VOTE_ITEM.name ? VOTE_ITEM : LIST_ITEM;
  await page.keyboard.press('Enter');
  await expect(page).toHaveURL(itemPath(opened));
  await expect(page.getByRole('heading', { level: 1, name: opened.name })).toBeVisible();
});

test('«Elige por mí» respeta el filtro: con un solo ítem no hay «Otra» y, sin ninguno, no hay botón', async ({ page }) => {
  await openWishlist(page, [VOTE_ITEM, LIST_ITEM], { path: `/wishlist?category=${VOTE_ITEM.category}` });

  await pickButton(page).click();
  await expect(pickDialog(page).getByRole('heading', { level: 2, name: VOTE_ITEM.name })).toBeVisible();
  await expect(pickDialog(page).getByText('Series')).toBeVisible();
  await expect(pickDialog(page).getByRole('button', { name: 'Otra' })).toHaveCount(0);
  await pickDialog(page).getByRole('button', { name: 'Cerrar modal' }).click();
  await expect(pickDialog(page)).toHaveCount(0);

  await categoryFilter(page).selectOption(FILTER_ITEM.category);
  await expect(page.getByRole('heading', { name: 'No tienes nada de Videojuegos en tu wishlist' })).toBeVisible();
  await expect(pickButton(page)).toHaveCount(0);

  await page.getByRole('button', { name: 'Quitar filtro' }).click();
  await expect(pickButton(page)).toBeVisible();
});

test('cambiar el filtro descarta la propuesta de «Elige por mí» que aún no ha llegado', async ({ page }) => {
  await openWishlist(page, [VOTE_ITEM]);
  const release = await holdResponse(page, (url) => url.searchParams.get('random') === '1');

  const sent = page.waitForRequest((pick) => pick.url().includes('random=1'));
  await pickButton(page).click();
  await sent;
  await categoryFilter(page).selectOption(FILTER_ITEM.category);
  await expect(page.getByRole('heading', { name: 'No tienes nada de Videojuegos en tu wishlist' })).toBeVisible();

  const received = page.waitForResponse((response) => response.url().includes('random=1'));
  release();
  await (await received).finished();
  // Margen para que la página procese la respuesta: sin descartarla, el modal se abriría aquí.
  await page.waitForTimeout(500);
  await expect(pickDialog(page)).toHaveCount(0);
});

test('si «Otra» ya no encuentra nada, desaparece, lo dice y el foco pasa a «Ver ficha»', async ({ page }) => {
  await openWishlist(page, [VOTE_ITEM, LIST_ITEM]);
  // Como si la wishlist hubiera cambiado en otra pestaña.
  await page.route((url) => url.searchParams.has('exclude_item_id'), async (route) => {
    const response = await route.fetch();
    const body = await response.json();
    await route.fulfill({ response, json: { ...body, data: [], meta: { ...body.meta, total: 0 } } });
  });

  await pickButton(page).press('Enter');
  const another = pickDialog(page).getByRole('button', { name: 'Otra' });
  await another.press('Enter');
  await expect(pickDialog(page).getByRole('alert')).toHaveText('Ya no queda nada más disponible en tu wishlist.');
  await expect(another).toHaveCount(0);
  await expect(pickDialog(page).getByRole('link', { name: 'Ver ficha' })).toBeFocused();
});

test('la propuesta de «Elige por mí» entra con una animación, salvo con el movimiento reducido', async ({ page }) => {
  await openWishlist(page, [VOTE_ITEM]);
  await pickButton(page).click();
  const proposal = page.locator('[data-wishlist-pick]');
  await expect(proposal).toBeVisible();
  for (const [reducedMotion, animation] of [['no-preference', 'rise'], ['reduce', 'none']]) {
    await page.emulateMedia({ reducedMotion });
    await expect(proposal).toHaveCSS('animation-name', animation);
  }
});
