import { test, expect, login, registerUser, userMenuButton } from '../support/fixtures.js';
import { API_URL, LIST_ITEM, VOTE_ITEM } from '../support/env.js';

const ITEM_PATH = `/${LIST_ITEM.category}/item/${LIST_ITEM.id}`;

// Una ventana baja, para que todas las páginas tengan scroll aunque los datos de los E2E sean pocos.
test.use({ viewport: { width: 1280, height: 480 } });

const scrollY = (page) => page.evaluate(() => Math.round(window.scrollY));
const main = (page) => page.locator('main#contenido');
const openDialog = (page) => page.locator('dialog:modal');

// Cuenta las transiciones de vista que se abren, sin cambiar lo que hacen, y guarda cómo empieza cada una: `ready`
// se rechaza (`InvalidStateError`) si, por ejemplo, dos elementos llevan el mismo `view-transition-name`.
const countViewTransitions = () => {
  window.__viewTransitions = 0;
  window.__viewTransitionsReady = [];
  window.__viewTransitionsDone = 0;
  const start = document.startViewTransition?.bind(document);
  if (!start) return;
  document.startViewTransition = (...args) => {
    window.__viewTransitions += 1;
    const transition = start(...args);
    transition.ready.then(
      () => { window.__viewTransitionsReady.push('ready'); },
      (error) => { window.__viewTransitionsReady.push(error.name); },
    );
    transition.finished.finally(() => { window.__viewTransitionsDone += 1; });
    return transition;
  };
};
const viewTransitionsReady = (page) => page.evaluate(() => window.__viewTransitionsReady);

// La recompensa diaria se abre sola tras el primer inicio de sesión: se da por recogida para que no se abra
// encima del modal que se prueba ni deje inerte la página.
const loginWithoutDailyReward = async (page, request) => {
  await page.route(`${API_URL}/api/profile/daily-claim`, (route) => route.fulfill({
    json: { data: { status: 'already_claimed', kudos: 0, streak: 1 }, meta: { server_date: '2000-01-01' } },
  }));
  await login(page, await registerUser(request));
};

test('otra página empieza arriba con el foco en el contenido, y al volver atrás recupera la posición', async ({ page }) => {
  await page.goto('/');
  await page.waitForLoadState('networkidle');
  const privacy = page.getByRole('contentinfo').getByRole('link', { name: 'Privacidad' });
  await privacy.scrollIntoViewIfNeeded();
  const before = await scrollY(page);
  expect(before).toBeGreaterThan(0);

  await privacy.click();
  await expect(page).toHaveURL(/\/privacidad$/);
  await expect(main(page)).toBeFocused();
  expect(await scrollY(page)).toBe(0);

  // Con el teclado, el Tab sigue desde el contenido y no desde el enlace del pie.
  await page.keyboard.press('Tab');
  expect(await page.evaluate(() => document.querySelector('main').contains(document.activeElement))).toBe(true);
  const privacyScroll = await scrollY(page);

  await page.goBack();
  await expect(page).toHaveURL(/\/$/);
  await expect.poll(() => scrollY(page)).toBe(before);
  await expect(main(page)).toBeFocused();

  // Adelante también recupera la suya (el Tab la ha desplazado hasta el enlace).
  await page.goForward();
  await expect(page).toHaveURL(/\/privacidad$/);
  await expect.poll(() => scrollY(page)).toBe(privacyScroll);
});

test('«Saltar al contenido» lleva al contenido sin recuperar la posición de otra página', async ({ page }) => {
  await page.goto('/');
  await page.waitForLoadState('networkidle');
  const privacy = page.getByRole('contentinfo').getByRole('link', { name: 'Privacidad' });
  await privacy.scrollIntoViewIfNeeded();
  const homeScroll = await scrollY(page);
  expect(homeScroll).toBeGreaterThan(0);
  await privacy.click();
  await expect(page).toHaveURL(/\/privacidad$/);
  expect(await scrollY(page)).toBe(0);

  // El ancla crea una entrada del historial sin la clave del router, como la primera de la pestaña (la portada).
  await page.getByRole('link', { name: 'Saltar al contenido' }).focus();
  await page.keyboard.press('Enter');
  await expect(page).toHaveURL(/\/privacidad#contenido$/);
  await expect(main(page)).toBeFocused();
  // `main` queda bajo la cabecera fija (su `scroll-margin`), no donde estaba la portada.
  await page.evaluate(() => new Promise((resolve) => { requestAnimationFrame(() => requestAnimationFrame(resolve)); }));
  const mainTop = await main(page).evaluate((element) => element.getBoundingClientRect().top);
  expect(mainTop).toBeGreaterThanOrEqual(0);
  expect(mainTop).toBeLessThanOrEqual(80);
});

test('desde una tarjeta, la ficha se abre arriba con la transición del póster y atrás vuelve a la tarjeta', async ({ page }) => {
  await page.addInitScript(countViewTransitions);
  await page.goto(`/${LIST_ITEM.category}/explore`);
  const card = page.locator(`a[href="${ITEM_PATH}"]`).first();
  // La tarjeta, pegada al borde de abajo de la ventana: la página queda desplazada.
  await card.evaluate((element) => element.scrollIntoView({ block: 'end' }));
  expect(await scrollY(page)).toBeGreaterThan(0);
  // La posición al pulsar: al recibir el foco, el enlace puede desplazar un poco la página para no quedar bajo la
  // cabecera fija.
  await page.evaluate(() => document.addEventListener('click', () => { window.__clickScrollY = Math.round(window.scrollY); }, { capture: true, once: true }));

  await card.click();
  const before = await page.evaluate(() => window.__clickScrollY);
  expect(before).toBeGreaterThan(0);
  await expect(page).toHaveURL(ITEM_PATH);
  await expect(page.getByRole('heading', { level: 1, name: LIST_ITEM.name })).toBeVisible();
  expect(await page.evaluate(() => window.__viewTransitions)).toBe(1);
  await expect.poll(() => viewTransitionsReady(page)).toEqual(['ready']);
  await expect(main(page)).toBeFocused();
  expect(await scrollY(page)).toBe(0);

  await page.goBack();
  await expect(page).toHaveURL(`/${LIST_ITEM.category}/explore`);
  await expect.poll(() => scrollY(page)).toBe(before);
  await expect(main(page)).toBeFocused();
  await expect(card).toBeInViewport();
});

test('desde una tarjeta de Similares, la ficha siguiente también se abre con la transición del póster', async ({ page, request }) => {
  // Los datos de los E2E no tienen similares: la ficha de la película recibe la serie como tal.
  const { data: similar } = await (await request.get(`${API_URL}/api/items/${VOTE_ITEM.id}`)).json();
  await page.route(`${API_URL}/api/items/${LIST_ITEM.id}/similar`, (route) => route.fulfill({ json: { data: [similar] } }));
  await page.addInitScript(countViewTransitions);
  const similarPath = `/${VOTE_ITEM.category}/item/${VOTE_ITEM.id}`;

  await page.goto(`/${LIST_ITEM.category}/explore`);
  await page.locator(`a[href="${ITEM_PATH}"]`).first().click();
  await expect(page).toHaveURL(ITEM_PATH);
  await expect.poll(() => viewTransitionsReady(page)).toEqual(['ready']);
  await expect.poll(() => page.evaluate(() => window.__viewTransitionsDone)).toBe(1);

  // El póster de la ficha que se deja no puede llamarse igual que la tarjeta pulsada.
  await page.locator(`#similar-items-row a[href="${similarPath}"]`).click();
  await expect(page).toHaveURL(similarPath);
  await expect(page.getByRole('heading', { level: 1, name: VOTE_ITEM.name })).toBeVisible();
  await expect.poll(() => viewTransitionsReady(page)).toEqual(['ready', 'ready']);
});

test('las pestañas del perfil cambian la URL sin mover el scroll ni sacar el foco de la pestaña', async ({ page, request }) => {
  await loginWithoutDailyReward(page, request);
  await page.goto('/profile');
  const tabs = page.getByRole('tablist', { name: 'Secciones del perfil' });
  await tabs.getByRole('tab', { name: 'Información' }).focus();
  await page.evaluate(() => window.scrollBy(0, 40));
  const before = await scrollY(page);
  expect(before).toBeGreaterThan(0);

  await page.keyboard.press('ArrowRight');
  await expect(page).toHaveURL(/\/profile\/proposals$/);
  await expect(tabs.getByRole('tab', { name: 'Mis propuestas' })).toBeFocused();
  expect(await scrollY(page)).toBe(before);
});

test('volver atrás con un modal de la página abierto lo cierra y el foco pasa a la página anterior', async ({ page, request }) => {
  await loginWithoutDailyReward(page, request);
  await userMenuButton(page).click();
  await page.getByRole('menuitem', { name: 'Mis listas' }).click();
  await expect(page).toHaveURL(/\/mis-listas$/);

  await page.getByRole('button', { name: 'Nueva lista' }).click();
  await expect(page.getByRole('dialog', { name: 'Nueva lista' })).toBeVisible();

  await page.goBack();
  await expect(page).toHaveURL(/\/$/);
  await expect(openDialog(page)).toHaveCount(0);
  await expect(main(page)).toBeFocused();
});

test('el modal global «Añadir a una lista» se cierra al volver atrás y no reaparece al ir adelante', async ({ page, request }) => {
  await loginWithoutDailyReward(page, request);
  await page.goto(`/${LIST_ITEM.category}/explore`);
  await page.locator(`a[href="${ITEM_PATH}"]`).first().click();
  await expect(page).toHaveURL(ITEM_PATH);

  await page.getByRole('button', { name: 'Añadir a lista' }).click();
  await expect(page.getByRole('dialog', { name: 'Añadir a una lista' })).toBeVisible();

  await page.goBack();
  await expect(page).toHaveURL(`/${LIST_ITEM.category}/explore`);
  await expect(openDialog(page)).toHaveCount(0);
  await expect(main(page)).toBeFocused();

  await page.goForward();
  await expect(page).toHaveURL(ITEM_PATH);
  await expect(page.getByRole('heading', { level: 1, name: LIST_ITEM.name })).toBeVisible();
  await expect(openDialog(page)).toHaveCount(0);
  await expect(main(page)).toBeFocused();
});
