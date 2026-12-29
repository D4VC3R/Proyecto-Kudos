import { test, expect, actionBar, apiSession, login, rateItems, recordWrites, registerUser, submitLogin, toast, wantButton } from '../support/fixtures.js';
import { API_URL, APP_URL, FILTER_ITEM, LIST_ITEM, VOTE_ITEM, itemPath } from '../support/env.js';

const ITEM_PATH = itemPath(LIST_ITEM);

const dismissedLine = (page) => page.getByText('Lo marcaste como «No me interesa».');
const ratingDialog = (page) => page.getByRole('dialog', { name: LIST_ITEM.name });
const dial = (page) => ratingDialog(page).getByRole('slider', { name: 'Tu nota' });

// Elige la nota en el modal ya abierto y la confirma.
const rate = async (page, rating) => {
  await dial(page).fill(String(rating));
  await ratingDialog(page).getByRole('button', { name: `Confirmar ${rating}` }).click();
};

const methods = (writes) => writes.map(([method]) => method);

// Abre la ficha con una cuenta nueva, con el ítem ya descartado si `dismissed`, y devuelve las escrituras de votos.
const openItemAsNewUser = async (page, { dismissed = false } = {}) => {
  const user = await registerUser();
  if (dismissed) await (await apiSession(user)).post('/votes', { item_id: LIST_ITEM.id, type: 'not_interested' });
  await login(page, user);
  const voteWrites = recordWrites(page, '/votes');
  await page.goto(ITEM_PATH);
  await expect(actionBar(page)).toBeVisible();
  return voteWrites;
};

// El recuento tal como lo pinta la ficha: sin votos no pone «0 votos».
const voteCountText = (count) => ({ 0: 'Sin votos', 1: '1 voto' }[count] ?? `${count} votos`);

// Ejecuta `action` y comprueba que la ficha, sin recargar, pinta la nota de la comunidad que devuelve la API después.
// Otros tests pueden votar a la vez: se compara con esa respuesta y no con un número fijo.
const expectCommunityScoreRefreshed = async (page, action) => {
  const refreshed = page.waitForResponse((response) => (
    response.url() === `${API_URL}/api/items/${LIST_ITEM.id}` && response.request().method() === 'GET'
  ));
  await action();
  const { data } = await (await refreshed).json();
  const article = page.getByRole('article').filter({ has: page.getByRole('heading', { level: 1, name: LIST_ITEM.name }) });
  await expect(article.getByText(voteCountText(data.vote_count), { exact: true }).first()).toBeVisible();
  const stamp = data.rating_avg === null
    ? article.getByText('Sin nota', { exact: true })
    : article.getByRole('img', { name: `Nota media ${Math.round(data.rating_avg)} de 100` });
  await expect(stamp).toBeVisible();
  for (const { min, count } of data.vote_count > 0 ? data.rating_distribution : []) {
    await expect(article.locator(`[data-rating-min="${min}"] [data-count]`)).toHaveText(String(count));
  }
  return data;
};

test('descubrir un ítem en la cola y ver la nota en su ficha', async ({ page }) => {
  await login(page, await registerUser());

  await page.goto(`/${VOTE_ITEM.category}/descubrir`);
  await expect(page.getByRole('heading', { level: 1, name: VOTE_ITEM.name })).toBeVisible();

  await page.getByRole('button', { name: /^Sí/ }).click();
  await page.getByRole('slider', { name: 'Tu nota' }).press('End');
  await page.getByRole('button', { name: 'Confirmar 100' }).click();

  // Era el único ítem de la cola: después del voto no queda nada por votar.
  await expect(page.getByRole('heading', { name: '¡Todo al día!' })).toBeVisible();

  await page.goto(itemPath(VOTE_ITEM));
  await expect(page.getByRole('heading', { level: 1, name: VOTE_ITEM.name })).toBeVisible();
  await expect(page.getByText('Tu nota: 100', { exact: true })).toBeVisible();
});

test('«/descubrir» lista las categorías y cada una lleva a su cola', async ({ page }) => {
  await login(page, await registerUser());

  await page.goto('/descubrir');
  await expect(page.getByRole('heading', { level: 1, name: 'Descubrir' })).toBeVisible();
  const categories = page.getByRole('navigation', { name: 'Categorías' });
  // Los paneles ocupan el ancho de la cabecera y llegan justo al margen inferior de la ventana: su alto descuenta a mano
  // lo demás.
  await page.setViewportSize({ width: 1920, height: 1080 });
  const logo = await page.getByRole('banner').getByRole('link', { name: 'Kudos' }).first().boundingBox();
  await expect.poll(async () => {
    const { x, y, height } = await categories.boundingBox();
    return { left: Math.round(x), bottom: Math.round(y + height) };
  }).toEqual({ left: Math.round(logo.x), bottom: 1080 - 32 });
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(1920);
  await categories.getByRole('link', { name: /^Series/ }).click();

  await expect(page).toHaveURL(`/${VOTE_ITEM.category}/descubrir`);
  await expect(page.getByRole('heading', { level: 1, name: VOTE_ITEM.name })).toBeVisible();
  await expect(page.getByText(/^Descubrir · /)).toBeVisible();
});

test('desde la ficha, «Volver a Descubrir» lleva al mismo título o, si se ha valorado allí, al siguiente', async ({ page }) => {
  await login(page, await registerUser());
  const votePath = `/${FILTER_ITEM.category}/descubrir`;
  await page.goto(votePath);
  const title = page.getByRole('heading', { level: 1 });
  const backLink = page.getByRole('link', { name: 'Volver a Descubrir' });
  const openDetail = async () => {
    await page.getByRole('link', { name: 'Ver ficha completa' }).click();
    await expect(actionBar(page)).toBeVisible();
  };
  await expect(page.getByRole('link', { name: 'Ver ficha completa' })).toBeVisible();
  const name = await title.textContent();

  await openDetail();
  await expect(backLink).toBeInViewport();
  // Recargar vacía la caché del navegador: el título que vuelve es el que guarda la cola.
  await page.reload();
  await backLink.click();
  await expect(page).toHaveURL(votePath);
  await expect(title).toHaveText(name);

  await openDetail();
  await wantButton(page).click();
  await expect(wantButton(page)).toHaveAttribute('aria-pressed', 'true');
  await backLink.click();
  await expect(page).toHaveURL(votePath);
  await expect(page.getByRole('link', { name: 'Ver ficha completa' })).toBeVisible();
  await expect(title).not.toHaveText(name);

  await page.goto(itemPath(FILTER_ITEM));
  await expect(actionBar(page)).toBeVisible();
  await expect(backLink).toHaveCount(0);
});

test('«/:categorySlug/vote» redirige a la cola nueva sin dejar la ruta vieja en el historial', async ({ page }) => {
  await login(page, await registerUser());
  await page.goto('/');

  await page.goto(`/${VOTE_ITEM.category}/vote`);
  await expect(page).toHaveURL(`/${VOTE_ITEM.category}/descubrir`);
  await expect(page.getByRole('heading', { level: 1, name: VOTE_ITEM.name })).toBeVisible();

  await page.goBack();
  await expect(page).toHaveURL('/');
});

test('valorar desde la ficha, cambiar la nota y quitarla', async ({ page }) => {
  const voteWrites = await openItemAsNewUser(page);
  const bar = actionBar(page);
  await page.evaluate(() => { window.__sameDocument = true; });

  await bar.getByRole('button', { name: 'Valorar' }).click();
  await expect(dial(page)).toBeFocused();
  await expect(dial(page)).toHaveAttribute('aria-valuetext', 'Sin nota');
  const voted = await expectCommunityScoreRefreshed(page, () => rate(page, 84));
  expect(voted.user_vote.rating).toBe(84);
  await expect(ratingDialog(page)).toBeHidden();

  const rateButton = bar.getByRole('button', { name: /^Tu nota: 84 de 100/ });
  await expect(rateButton).toBeFocused();
  await expect(page.getByText(/Tu voto suma \+\d+/)).toBeVisible();
  // La API no convierte una nota en «La quiero».
  await expect(bar.getByRole('button', { name: 'La quiero' })).toBeDisabled();
  await expect(page.getByText('Para usar «La quiero», quita antes tu nota.')).toBeVisible();
  // La caja de comentarios ya ofrece la reseña con esa nota.
  await expect(page.getByLabel('Publicar como reseña (tu nota: 84 de 100)')).toBeVisible();

  await rateButton.click();
  await expect(dial(page)).toHaveAttribute('aria-valuetext', '84 de 100, Muy bien');
  // Confirmar la misma nota solo cierra: el voto se quita con «Quitar nota».
  await page.keyboard.press('Enter');
  await expect(ratingDialog(page)).toBeHidden();
  await expect(rateButton).toBeVisible();
  expect(methods(voteWrites)).toEqual(['POST']);

  await rateButton.click();
  await expectCommunityScoreRefreshed(page, () => rate(page, 0));
  await expect(page.getByLabel('Publicar como reseña (tu nota: 0 de 100)')).toBeVisible();

  await bar.getByRole('button', { name: /^Tu nota: 0 de 100/ }).click();
  const removed = await expectCommunityScoreRefreshed(page, () => ratingDialog(page).getByRole('button', { name: 'Quitar nota' }).click());
  expect(removed.user_vote).toBeUndefined();
  await expect(bar.getByRole('button', { name: 'Valorar' })).toBeVisible();
  await expect(bar.getByRole('button', { name: 'La quiero' })).toBeEnabled();
  await expect(page.getByLabel(/Publicar como reseña/)).toHaveCount(0);

  expect(methods(voteWrites)).toEqual(['POST', 'PUT', 'DELETE']);
  expect(await page.evaluate(() => window.__sameDocument)).toBe(true);
});

test('marcar y desmarcar «La quiero», y pasar a una nota con el mismo voto', async ({ page }) => {
  const voteWrites = await openItemAsNewUser(page);
  const bar = actionBar(page);
  const want = wantButton(page);
  const icon = () => want.locator('svg').filter({ visible: true }).innerHTML();
  const initialIcon = await icon();
  await expect(bar.getByRole('button')).toHaveText([/Valorar/, /La quiero/, /Añadir a lista/]);

  await want.click();
  await expect(toast(page, 'Ítem añadido a tu wishlist.')).toBeVisible();
  await expect(want).toHaveAccessibleName('En tu wishlist');
  await expect(want).toHaveAttribute('aria-pressed', 'true');
  await expect(want).toBeFocused();
  expect(await icon()).not.toBe(initialIcon);

  await want.click();
  await expect(toast(page, 'Voto eliminado')).toBeVisible();
  await expect(want).toHaveAccessibleName('La quiero');
  await expect(want).toHaveAttribute('aria-pressed', 'false');
  await expect(want).toBeFocused();
  expect(await icon()).toBe(initialIcon);
  expect(methods(voteWrites)).toEqual(['POST', 'DELETE']);

  await want.click();
  await expect(want).toHaveAttribute('aria-pressed', 'true');
  await bar.getByRole('button', { name: 'Valorar' }).click();
  await rate(page, 80);
  await expect(bar.getByRole('button', { name: /^Tu nota: 80/ })).toBeVisible();
  // También suma kudos la primera nota que llega desde otro tipo de voto.
  await expect(page.getByText(/Tu voto suma \+\d+/)).toBeVisible();
  expect(methods(voteWrites)).toEqual(['POST', 'DELETE', 'POST', 'PUT']);

  await page.reload();
  await expect(bar.getByRole('button', { name: /^Tu nota: 80/ })).toBeVisible();
});

test('un ítem descartado en «Descubrir» lo dice en su ficha, y «Deshacer» borra el voto sin perder el foco', async ({ page }) => {
  await login(page, await registerUser());
  await page.goto(`/${VOTE_ITEM.category}/descubrir`);
  await page.getByRole('button', { name: /^No(?!tif)/ }).click();
  await page.getByRole('button', { name: /^No me interesa/ }).click();
  await expect(page.getByRole('heading', { name: '¡Todo al día!' })).toBeVisible();

  await page.goto(itemPath(VOTE_ITEM));
  await expect(dismissedLine(page)).toBeVisible();
  await expect(page.getByRole('button', { name: /No me interesa/ })).toHaveCount(0);

  const voteWrites = recordWrites(page, '/votes');
  await page.evaluate(() => { window.__sameDocument = true; });
  await page.getByRole('button', { name: 'Deshacer' }).press('Enter');
  await expect(toast(page, 'Voto eliminado')).toBeVisible();
  await expect(dismissedLine(page)).toHaveCount(0);
  await expect(actionBar(page)).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(actionBar(page).getByRole('button', { name: 'Valorar' })).toBeFocused();
  expect(methods(voteWrites)).toEqual(['DELETE']);
  expect(await page.evaluate(() => window.__sameDocument)).toBe(true);

  await page.reload();
  await expect(actionBar(page)).toBeVisible();
  await expect(dismissedLine(page)).toHaveCount(0);
});

test('«La quiero» en un ítem descartado cambia el voto que ya existe', async ({ page }) => {
  const voteWrites = await openItemAsNewUser(page, { dismissed: true });
  await expect(dismissedLine(page)).toBeVisible();

  await wantButton(page).click();
  await expect(wantButton(page)).toHaveAttribute('aria-pressed', 'true');
  await expect(dismissedLine(page)).toHaveCount(0);
  expect(methods(voteWrites)).toEqual(['PUT']);
});

test('valorar un ítem descartado cambia el voto que ya existe', async ({ page }) => {
  const voteWrites = await openItemAsNewUser(page, { dismissed: true });
  await expect(dismissedLine(page)).toBeVisible();

  await actionBar(page).getByRole('button', { name: 'Valorar' }).click();
  await rate(page, 60);
  await expect(actionBar(page).getByRole('button', { name: /^Tu nota: 60/ })).toBeVisible();
  await expect(dismissedLine(page)).toHaveCount(0);
  expect(methods(voteWrites)).toEqual(['PUT']);
});

test('marcar y desmarcar «La quiero» no mueve ni cambia de tamaño los botones, en el móvil y en escritorio', async ({ page }) => {
  await openItemAsNewUser(page);
  // Posiciones dentro de la barra: las de la ventana cambian si llega algo por encima.
  const layout = () => actionBar(page).evaluate((bar) => {
    const { x, y, height } = bar.getBoundingClientRect();
    return [height, ...[...bar.children].map((button) => {
      const box = button.getBoundingClientRect();
      return [box.x - x, box.y - y, box.width, box.height].map(Math.round);
    })];
  });

  for (const width of [320, 1024]) {
    await page.setViewportSize({ width, height: 900 });
    const initial = await layout();
    for (const name of ['En tu wishlist', 'La quiero']) {
      await wantButton(page).click();
      await expect(wantButton(page)).toHaveAccessibleName(name);
      expect(await layout(), `${name}, a ${width} px`).toEqual(initial);
    }
  }
});

test('sin sesión, las acciones de la ficha llevan al login y después se vuelve a ella', async ({ page }) => {
  const user = await registerUser();
  await page.goto(ITEM_PATH);
  const bar = actionBar(page);
  await expect(bar.getByRole('link')).toHaveCount(3);
  for (const name of ['Valorar', 'La quiero', 'Añadir a lista']) {
    await expect(bar.getByRole('link', { name })).toHaveAttribute('href', '/login');
  }

  await bar.getByRole('link', { name: 'Valorar' }).click();
  await expect(page).toHaveURL(`${APP_URL}/login`);
  await submitLogin(page, user);

  await expect(page).toHaveURL(ITEM_PATH);
  await expect(bar.getByRole('button', { name: 'Valorar' })).toBeVisible();
});

// Abre «Mis votos» de una cuenta nueva con una nota de 72 y devuelve las escrituras de votos.
const openRatedInHistory = async (page) => {
  const user = await registerUser();
  await rateItems(await apiSession(user), [LIST_ITEM], 72);
  await login(page, user);
  await page.goto('/profile/votes');
  return recordWrites(page, '/votes');
};

test('cambiar una nota en «Mis votos», también a 0', async ({ page }) => {
  const voteWrites = await openRatedInHistory(page);
  await expect(page.getByText('Tu nota: 72 de 100')).toBeVisible();

  const changeButton = page.getByRole('button', { name: `Cambiar la nota de «${LIST_ITEM.name}»` });
  await changeButton.click();
  await expect(dial(page)).toHaveAttribute('aria-valuetext', '72 de 100, Muy bien');
  await rate(page, 0);

  await expect(page.getByText('Tu nota: 0 de 100')).toBeVisible();
  await expect(ratingDialog(page)).toBeHidden();
  await expect(changeButton).toBeFocused();
  expect(methods(voteWrites)).toEqual(['PUT']);
});

test('un doble clic al confirmar la nota en «Mis votos» la envía una vez', async ({ page }) => {
  const voteWrites = await openRatedInHistory(page);

  await page.getByRole('button', { name: `Cambiar la nota de «${LIST_ITEM.name}»` }).click();
  await dial(page).fill('40');
  await ratingDialog(page).getByRole('button', { name: 'Confirmar 40' }).dblclick();

  await expect(page.getByText('Tu nota: 40 de 100')).toBeVisible();
  await expect(ratingDialog(page)).toBeHidden();
  expect(methods(voteWrites)).toEqual(['PUT']);
});

test('en el historial, volver a «Todos» lo deja marcado', async ({ page }) => {
  await login(page, await registerUser());
  await page.goto('/profile/votes');
  const views = page.getByRole('group', { name: 'Tipo de voto' });

  await views.getByRole('button', { name: 'Votados' }).click();
  await expect(views.getByRole('button', { name: 'Votados' })).toHaveAttribute('aria-pressed', 'true');
  await views.getByRole('button', { name: 'Todos' }).click();
  await expect(views.getByRole('button', { name: 'Todos' })).toHaveAttribute('aria-pressed', 'true');
});

test('reabrir el dial mientras se cierra empieza en la nota guardada de ese voto', async ({ page }) => {
  const user = await registerUser();
  const api = await apiSession(user);
  await rateItems(api, [LIST_ITEM], 84);
  await rateItems(api, [FILTER_ITEM], 10);
  await login(page, user);
  await page.goto('/profile/votes');
  // La animación de salida, más larga: así la reapertura siempre llega antes de que acabe.
  await page.addStyleTag({ content: '.modal { transition-duration: 3s !important; }' });
  const open = async (item) => {
    await page.getByRole('button', { name: `Cambiar la nota de «${item.name}»` }).focus();
    await page.keyboard.press('Enter');
  };
  const dialOf = (item) => page.getByRole('dialog', { name: item.name }).getByRole('slider', { name: 'Tu nota' });

  await open(LIST_ITEM);
  await dialOf(LIST_ITEM).fill('30');
  await page.keyboard.press('Escape');
  await open(LIST_ITEM);
  await expect(dialOf(LIST_ITEM)).toHaveAttribute('aria-valuetext', '84 de 100, Muy bien');
  await expect(dialOf(LIST_ITEM)).toBeFocused();

  await page.keyboard.press('Escape');
  await open(FILTER_ITEM);
  await expect(dialOf(FILTER_ITEM)).toHaveAttribute('aria-valuetext', '10 de 100, No me gustó');
});
