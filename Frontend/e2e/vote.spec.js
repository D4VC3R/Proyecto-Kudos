import { test, expect, login, registerUser } from './support/fixtures.js';
import { API_URL, APP_URL, LIST_ITEM, VOTE_ITEM } from './support/env.js';

const ITEM_PATH = `/${LIST_ITEM.category}/item/${LIST_ITEM.id}`;

const actionBar = (page) => page.getByRole('group', { name: 'Acciones' });
// El texto de estos dos botones cambia al marcarlos: cada localizador vale para los dos estados.
const wantButton = (page) => actionBar(page).getByRole('button', { name: /^(La quiero|En tu wishlist)$/ });
const notInterestedButton = (page) => actionBar(page).getByRole('button', { name: /^No (me|te) interesa$/ });
const ratingDialog = (page) => page.getByRole('dialog', { name: LIST_ITEM.name });

// Abre la ficha con una cuenta nueva y guarda las escrituras de votos («POST», «PUT» o «DELETE») que envía la página.
const openItemAsNewUser = async (page, request) => {
  await login(page, await registerUser(request));
  const voteWrites = [];
  page.on('request', (sent) => {
    if (sent.url().startsWith(`${API_URL}/api/votes`) && ['POST', 'PUT', 'DELETE'].includes(sent.method())) {
      voteWrites.push(sent.method());
    }
  });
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
  for (const { score, count } of data.vote_count > 0 ? data.vote_distribution : []) {
    await expect(article.locator(`[data-score="${score}"] [data-count]`)).toHaveText(String(count));
  }
  return data;
};

test('descubrir un ítem en la cola y ver la nota en su ficha', async ({ page, request }) => {
  await login(page, await registerUser(request));

  await page.goto(`/${VOTE_ITEM.category}/descubrir`);
  await expect(page.getByRole('heading', { level: 1, name: VOTE_ITEM.name })).toBeVisible();

  await page.getByRole('button', { name: /^Sí/ }).click();
  await page.getByRole('button', { name: /Me encantó/ }).click();

  // Era el único ítem de la cola: después del voto no queda nada por votar.
  await expect(page.getByRole('heading', { name: '¡Todo al día!' })).toBeVisible();

  await page.goto(`/${VOTE_ITEM.category}/item/${VOTE_ITEM.id}`);
  await expect(page.getByRole('heading', { level: 1, name: VOTE_ITEM.name })).toBeVisible();
  await expect(page.getByText('Tu nota: 10', { exact: true })).toBeVisible();
});

test('«/descubrir» lista las categorías y cada una lleva a su cola', async ({ page, request }) => {
  await login(page, await registerUser(request));

  await page.goto('/descubrir');
  await expect(page.getByRole('heading', { level: 1, name: 'Descubrir' })).toBeVisible();
  await page.getByRole('navigation', { name: 'Categorías' }).getByRole('link', { name: /^Series/ }).click();

  await expect(page).toHaveURL(`/${VOTE_ITEM.category}/descubrir`);
  await expect(page.getByRole('heading', { level: 1, name: VOTE_ITEM.name })).toBeVisible();
  await expect(page.getByText(/^Descubrir · /)).toBeVisible();
});

test('«/:categorySlug/vote» redirige a la cola nueva sin dejar la ruta vieja en el historial', async ({ page, request }) => {
  await login(page, await registerUser(request));
  await page.goto('/');

  await page.goto(`/${VOTE_ITEM.category}/vote`);
  await expect(page).toHaveURL(`/${VOTE_ITEM.category}/descubrir`);
  await expect(page.getByRole('heading', { level: 1, name: VOTE_ITEM.name })).toBeVisible();

  await page.goBack();
  await expect(page).toHaveURL('/');
});

test('valorar desde la ficha, cambiar la nota y quitarla', async ({ page, request }) => {
  const voteWrites = await openItemAsNewUser(page, request);
  const bar = actionBar(page);
  await page.evaluate(() => { window.__sameDocument = true; });

  await bar.getByRole('button', { name: 'Valorar' }).click();
  await expect(ratingDialog(page).getByRole('button', { pressed: true })).toHaveCount(0);
  const voted = await expectCommunityScoreRefreshed(page, () => ratingDialog(page).getByRole('button', { name: 'Me encantó' }).click());
  expect(voted.user_vote.score).toBe(10);
  await expect(ratingDialog(page)).toBeHidden();

  const rateButton = bar.getByRole('button', { name: /^Tu nota: 10/ });
  await expect(rateButton).toBeFocused();
  await expect(page.getByText(/Tu voto suma \+\d+/)).toBeVisible();
  // La API no convierte una nota en «La quiero» ni en «No me interesa».
  await expect(bar.getByRole('button', { name: 'La quiero' })).toBeDisabled();
  await expect(bar.getByRole('button', { name: 'No me interesa' })).toBeDisabled();
  // La caja de comentarios ya ofrece la reseña con esa nota.
  await expect(page.getByLabel('Publicar como reseña (tu nota: 10)')).toBeVisible();

  await rateButton.click();
  await expect(ratingDialog(page).getByRole('button', { name: 'Me encantó' })).toHaveAttribute('aria-pressed', 'true');
  await expectCommunityScoreRefreshed(page, () => ratingDialog(page).getByRole('button', { name: 'Flojo' }).click());
  await expect(page.getByLabel('Publicar como reseña (tu nota: 4)')).toBeVisible();

  await bar.getByRole('button', { name: /^Tu nota: 4/ }).click();
  const removed = await expectCommunityScoreRefreshed(page, () => ratingDialog(page).getByRole('button', { name: 'Quitar nota' }).click());
  expect(removed.user_vote).toBeUndefined();
  await expect(bar.getByRole('button', { name: 'Valorar' })).toBeVisible();
  await expect(bar.getByRole('button', { name: 'La quiero' })).toBeEnabled();
  await expect(page.getByLabel(/Publicar como reseña/)).toHaveCount(0);

  expect(voteWrites).toEqual(['POST', 'PUT', 'DELETE']);
  expect(await page.evaluate(() => window.__sameDocument)).toBe(true);
});

test('marcar y desmarcar «La quiero», y pasar a «No me interesa» y a una nota con el mismo voto', async ({ page, request }) => {
  const voteWrites = await openItemAsNewUser(page, request);
  const bar = actionBar(page);
  const want = wantButton(page);
  const notInterested = notInterestedButton(page);

  await want.click();
  await expect(want).toHaveAttribute('aria-pressed', 'true');
  await want.click();
  await expect(want).toHaveAttribute('aria-pressed', 'false');
  expect(voteWrites).toEqual(['POST', 'DELETE']);

  await want.click();
  await expect(want).toHaveAttribute('aria-pressed', 'true');
  await notInterested.click();
  await expect(notInterested).toHaveAttribute('aria-pressed', 'true');
  await expect(want).toHaveAttribute('aria-pressed', 'false');

  await bar.getByRole('button', { name: 'Valorar' }).click();
  await ratingDialog(page).getByRole('button', { name: 'Muy bien' }).click();
  await expect(bar.getByRole('button', { name: /^Tu nota: 8/ })).toBeVisible();
  // También suma kudos la primera nota que llega desde otro tipo de voto.
  await expect(page.getByText(/Tu voto suma \+\d+/)).toBeVisible();
  expect(voteWrites).toEqual(['POST', 'DELETE', 'POST', 'PUT', 'PUT']);

  await page.reload();
  await expect(bar.getByRole('button', { name: /^Tu nota: 8/ })).toBeVisible();
});

test('«La quiero» y «No me interesa» confirman con un aviso y cambian de texto e icono, sin perder el foco', async ({ page, request }) => {
  await openItemAsNewUser(page, request);
  const want = wantButton(page);
  const notInterested = notInterestedButton(page);
  const toast = (text) => page.getByRole('status').filter({ hasText: text });
  const icon = (button) => button.locator('svg').filter({ visible: true }).innerHTML();
  const wantIcon = await icon(want);
  const notInterestedIcon = await icon(notInterested);

  // Primer voto (`POST`).
  await notInterested.click();
  await expect(toast('Ítem marcado como "no me interesa".')).toBeVisible();
  await expect(notInterested).toHaveAccessibleName('No te interesa');
  await expect(notInterested).toHaveAttribute('aria-pressed', 'true');
  await expect(notInterested).toBeFocused();
  expect(await icon(notInterested)).not.toBe(notInterestedIcon);

  await notInterested.click();
  await expect(toast('Voto eliminado')).toBeVisible();
  await expect(notInterested).toHaveAccessibleName('No me interesa');
  await expect(notInterested).toHaveAttribute('aria-pressed', 'false');
  await expect(notInterested).toBeFocused();
  expect(await icon(notInterested)).toBe(notInterestedIcon);

  await want.click();
  await expect(toast('Ítem añadido a tu wishlist.')).toBeVisible();
  await expect(want).toHaveAccessibleName('En tu wishlist');
  await expect(want).toHaveAttribute('aria-pressed', 'true');
  await expect(want).toBeFocused();
  expect(await icon(want)).not.toBe(wantIcon);

  // Cambio de un voto que ya existe (`PUT`). El aviso del primer voto ya no puede estar en pantalla.
  await expect(toast('Ítem marcado como "no me interesa".')).toHaveCount(0);
  await notInterested.click();
  await expect(toast('Ítem marcado como "no me interesa".')).toBeVisible();
  await expect(notInterested).toHaveAccessibleName('No te interesa');
  await expect(want).toHaveAccessibleName('La quiero');
});

test('en la cola de «Descubrir», «No me interesa» no muestra ningún aviso', async ({ page, request }) => {
  await login(page, await registerUser(request));
  await page.goto(`/${VOTE_ITEM.category}/descubrir`);
  await page.getByRole('button', { name: /^No(?!tif)/ }).click();
  await page.getByRole('button', { name: /^No me interesa/ }).click();

  // Era el único ítem de la cola: al vaciarse, el voto ya se ha guardado.
  await expect(page.getByRole('heading', { name: '¡Todo al día!' })).toBeVisible();
  await expect(page.getByText(/no me interesa/i)).toHaveCount(0);
});

// 1032 y 1048 px son los anchos en los que la fila de escritorio se partiría si el botón cambiase de ancho con el texto.
for (const width of [320, 360, 1032, 1048]) {
  test(`a ${width} px, la barra de acciones no cambia de alto al marcar o desmarcar`, async ({ page, request }) => {
    await page.setViewportSize({ width, height: 900 });
    await openItemAsNewUser(page, request);
    const height = async () => (await actionBar(page).boundingBox()).height;
    const initial = await height();

    for (const button of [wantButton(page), notInterestedButton(page)]) {
      await button.click();
      await expect(button).toHaveAttribute('aria-pressed', 'true');
      expect(await height()).toBe(initial);
      await button.click();
      await expect(button).toHaveAttribute('aria-pressed', 'false');
      expect(await height()).toBe(initial);
    }
  });
}

test('sin sesión, las acciones de la ficha llevan al login y después se vuelve a ella', async ({ page, request }) => {
  const user = await registerUser(request);
  await page.goto(ITEM_PATH);
  const bar = actionBar(page);
  for (const name of ['Valorar', 'La quiero', 'No me interesa', 'Añadir a lista']) {
    await expect(bar.getByRole('link', { name })).toHaveAttribute('href', '/login');
  }

  await bar.getByRole('link', { name: 'Valorar' }).click();
  await expect(page).toHaveURL(`${APP_URL}/login`);
  await page.getByLabel('Email').fill(user.email);
  await page.getByLabel('Contraseña', { exact: true }).fill(user.password);
  await page.getByRole('button', { name: 'Iniciar sesión' }).click();
  // Una cuenta nueva pasa antes por el onboarding.
  await page.getByRole('button', { name: 'Saltar' }).click();

  await expect(page).toHaveURL(ITEM_PATH);
  await expect(bar.getByRole('button', { name: 'Valorar' })).toBeVisible();
});

test('con la cuenta sin verificar, las acciones salen desactivadas con el motivo', async ({ page, request }) => {
  await login(page, await registerUser(request));
  // En los E2E las cuentas nacen verificadas: se simulan la sesión guardada sin verificar y el 403 de la API.
  await page.route(`${API_URL}/api/profile/minimal`, (route) => route.fulfill({
    status: 403,
    headers: { 'Access-Control-Allow-Origin': APP_URL, 'Access-Control-Allow-Credentials': 'true' },
    json: { error: { code: 'forbidden', message: 'Tu email no está verificado.' } },
  }));
  await page.evaluate(() => {
    const session = JSON.parse(localStorage.getItem('kudos_session'));
    session.state.user = { ...session.state.user, email_verified_at: null, is_verified: false };
    localStorage.setItem('kudos_session', JSON.stringify(session));
  });

  await page.goto(ITEM_PATH);
  for (const name of ['Valorar', 'La quiero', 'No me interesa', 'Añadir a lista']) {
    await expect(actionBar(page).getByRole('button', { name })).toBeDisabled();
  }
  await expect(page.getByText('Verifica tu correo para votar y añadir a tus listas.')).toBeVisible();
});
