import { test, expect, countViewTransitions, holdResponse, login, patchJson, registerUser, submitLogin } from '../support/fixtures.js';
import { API_URL, LIST_ITEM, PLACE_ITEM, itemPath } from '../support/env.js';

const ITEM_PATH = itemPath(LIST_ITEM);

const openItemFromExplore = async (page) => {
  await page.goto(`/${LIST_ITEM.category}/explore`);
  await page.locator(`a[href="${ITEM_PATH}"]`).click();
  await expect(page).toHaveURL(ITEM_PATH);
};

test('la ficha abierta desde una tarjeta pinta el nombre antes de que responda la API', async ({ page }) => {
  await countViewTransitions(page);
  // La ficha completa tarda: lo que se ve mientras tanto sale del ítem de la tarjeta.
  const release = await holdResponse(page, `${API_URL}/api/items/${LIST_ITEM.id}`);

  await openItemFromExplore(page);

  const column = page.getByRole('article').filter({ has: page.getByRole('heading', { level: 1, name: LIST_ITEM.name }) });
  await expect(column).toHaveAttribute('aria-busy', 'true');
  // Se llega con la transición del póster: la página no suma su propio fundido.
  expect(await page.evaluate(() => window.__viewTransitions)).toBe(1);
  await expect(page.getByRole('navigation', { name: 'Migas de pan' }).locator('..')).not.toHaveClass(/animate-fade-in/);

  release();
  await expect(column).not.toHaveAttribute('aria-busy');
  await expect(page.getByText('Nota de la comunidad')).toBeVisible();
});

test.describe('con prefers-reduced-motion', () => {
  test.use({ reducedMotion: 'reduce' });

  test('la tarjeta abre la ficha sin transición', async ({ page }) => {
    await countViewTransitions(page);

    await openItemFromExplore(page);

    await expect(page.getByRole('heading', { level: 1, name: LIST_ITEM.name })).toBeVisible();
    await expect(page.getByText('Nota de la comunidad')).toBeVisible();
    expect(await page.evaluate(() => window.__viewTransitions)).toBe(0);
  });
});

test('con el ratón posado en la tarjeta, la ficha se precarga y el clic ya no la espera', async ({ page }) => {
  const itemRequests = [];
  page.on('request', (request) => {
    if (request.url() === `${API_URL}/api/items/${LIST_ITEM.id}`) itemRequests.push(request);
  });
  await page.goto(`/${LIST_ITEM.category}/explore`);
  const card = page.locator(`a[href="${ITEM_PATH}"]`);

  const prefetched = page.waitForResponse(`${API_URL}/api/items/${LIST_ITEM.id}`);
  await card.hover();
  await prefetched;
  expect(itemRequests).toHaveLength(1);

  await card.click();
  await expect(page).toHaveURL(ITEM_PATH);
  // La ficha sale completa de la caché: ni esqueleto ni una segunda petición.
  await expect(page.getByText('Nota de la comunidad')).toBeVisible();
  await expect(page.locator('[aria-busy="true"]')).toHaveCount(0);
  expect(itemRequests).toHaveLength(1);
});

test.describe('en un móvil', () => {
  test.use({ viewport: { width: 412, height: 823 }, isMobile: true, hasTouch: true });

  test('desplazarse con el dedo sobre una tarjeta no la precarga', async ({ page }) => {
    let itemRequests = 0;
    page.on('request', (request) => {
      if (request.url() === `${API_URL}/api/items/${LIST_ITEM.id}`) itemRequests += 1;
    });
    await page.goto(`/${LIST_ITEM.category}/explore`);
    const card = page.locator(`a[href="${ITEM_PATH}"]`);
    await card.scrollIntoViewIfNeeded();
    const box = await card.boundingBox();

    // Un dedo que arrastra la página hacia arriba empezando sobre la tarjeta: el navegador manda pointerdown y, al
    // empezar a desplazar, pointercancel.
    const cdp = await page.context().newCDPSession(page);
    const x = Math.round(box.x + box.width / 2);
    let y = Math.round(box.y + box.height / 2);
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x, y }] });
    for (let step = 0; step < 10; step += 1) {
      y -= 20;
      await cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x, y }] });
    }
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(0);
    // Más que el retraso de intención, por si la precarga se hubiera programado.
    await page.waitForTimeout(500);
    expect(itemRequests).toBe(0);

    await card.tap();
    await expect(page).toHaveURL(ITEM_PATH);
    await expect(page.getByText('Nota de la comunidad')).toBeVisible();
  });
});

test('sin sesión, los comentarios invitan a entrar y se vuelve a la ficha para escribir', async ({ page }) => {
  const user = await registerUser();
  await page.goto(ITEM_PATH);

  const comments = page.getByRole('region', { name: /^Comentarios/ });
  const invitation = comments.getByRole('link', { name: 'Entra para comentar' });
  await expect(invitation).toBeVisible();
  await expect(comments.getByRole('textbox')).toHaveCount(0);

  await invitation.click();
  await submitLogin(page, user);
  await expect(page).toHaveURL(ITEM_PATH);
  await expect(comments.getByLabel('Escribe un comentario')).toBeVisible();
});

test('un doble clic publica un solo comentario y una sola respuesta', async ({ page }) => {
  const user = await registerUser();
  await login(page, user);
  await page.goto(ITEM_PATH);
  let posts = 0;
  page.on('request', (sent) => {
    if (sent.method() === 'POST' && sent.url().includes('/comments')) posts += 1;
  });

  const comments = page.getByRole('region', { name: /^Comentarios/ });
  const comment = comments.getByRole('listitem').filter({ hasText: `Comentario de ${user.username}` });
  await comments.getByLabel('Escribe un comentario').fill(`Comentario de ${user.username}`);
  await comments.getByRole('button', { name: 'Publicar' }).dblclick();
  await expect(comment).toBeVisible();
  expect(posts).toBe(1);

  await comment.getByRole('button', { name: 'Responder' }).click();
  await comment.getByRole('textbox').fill('Una respuesta E2E');
  await comment.getByRole('button', { name: 'Enviar respuesta' }).dblclick();
  await expect(comment.getByText('Una respuesta E2E')).toBeVisible();
  expect(posts).toBe(2);
});

test('en «Países» solo lleva enlace el que tiene destino, y abre su ficha', async ({ page }) => {
  await patchJson(page, `${API_URL}/api/items/${LIST_ITEM.id}`, (item) => {
    item.attributes = { ...item.attributes, countries: ['Estados Unidos', 'Italia'] };
    item.production_places = [{ country: 'Estados Unidos', id: PLACE_ITEM.id, category: { slug: PLACE_ITEM.category } }];
  });
  await page.goto(ITEM_PATH);

  const countries = page.getByRole('definition').filter({ hasText: 'Estados Unidos' });
  await expect(countries).toHaveText('Estados Unidos, Italia');
  await expect(countries.getByRole('link')).toHaveText(['Estados Unidos']);
  await countries.getByRole('link').click();

  await expect(page).toHaveURL(itemPath(PLACE_ITEM));
  await expect(page.getByRole('heading', { level: 1, name: PLACE_ITEM.name })).toBeVisible();
});
