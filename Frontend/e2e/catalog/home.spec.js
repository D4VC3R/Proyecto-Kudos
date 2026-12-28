import {
  test, expect, CONNECTED, content, createVoter, expectAccessible, holdResponse, login, rateItems, registerUser, wantButton,
} from '../support/fixtures.js';
import { API_URL, FILTER_ITEM, MOBILE, OTHER_FILTER_ITEM, PLACE_ITEM, itemPath } from '../support/env.js';

const forYou = (page) => page.getByRole('region', { name: 'Para ti' });
const wishlistRow = (page) => forYou(page).getByRole('list', { name: `Porque quieres ver ${FILTER_ITEM.name}` });
const itemLink = (scope, item) => scope.locator(`a[href="${itemPath(item)}"]`);
const yours = (page) => page.getByRole('region', { name: 'Lo tuyo' });
const goHome = (page) => page.getByRole('link', { name: 'Kudos, ir a la portada' }).click();

test('marcar y desmarcar «La quiero» cambia «Para ti» al volver a la portada, sin recargar', async ({ page }) => {
  await login(page, await registerUser());
  await page.evaluate(() => { window.__sameDocument = true; });
  // Sin votos solo hay una fila, la de populares, sin título propio.
  await expect(itemLink(forYou(page), FILTER_ITEM)).toBeVisible();
  await expect(forYou(page).getByRole('heading', { level: 3 })).toHaveCount(0);

  await itemLink(forYou(page), FILTER_ITEM).click();
  await wantButton(page).click();
  await expect(wantButton(page)).toHaveAttribute('aria-pressed', 'true');
  await goHome(page);

  await expect(itemLink(wishlistRow(page), OTHER_FILTER_ITEM)).toBeVisible();
  await expect(forYou(page).getByRole('heading', { level: 3 })).toHaveText([`Porque quieres ver ${FILTER_ITEM.name}`, 'Populares']);
  // Ni el ítem guardado ni el que ya sale en su fila se repiten en los populares.
  await expect(itemLink(forYou(page), FILTER_ITEM)).toHaveCount(0);
  await expect(itemLink(forYou(page), OTHER_FILTER_ITEM)).toHaveCount(1);

  await page.goBack();
  await wantButton(page).click();
  await expect(wantButton(page)).toHaveAttribute('aria-pressed', 'false');
  await goHome(page);

  await expect(itemLink(forYou(page), FILTER_ITEM)).toBeVisible();
  await expect(wishlistRow(page)).toHaveCount(0);
  expect(await page.evaluate(() => window.__sameDocument)).toBe(true);
});

test('lo que encanta a tres personas afines sale en su fila, y se pide otra vez al bloquear a una', async ({ page }) => {
  const createFan = async () => {
    const fan = await createVoter({ is_public: true });
    await rateItems(fan.api, [PLACE_ITEM], 90);
    return fan;
  };
  const [viewer, person] = await Promise.all([createVoter(), createFan(), createFan(), createFan()]);
  await login(page, viewer);

  const row = forYou(page).getByRole('list', { name: 'A tus almas gemelas les encanta…' });
  await expect(itemLink(row, PLACE_ITEM)).toBeVisible();
  await expect(itemLink(forYou(page), PLACE_ITEM)).toHaveCount(1);

  // Con los votos de otros tests puede seguir saliendo: basta con que la portada se pida otra vez.
  await page.goto(`/u/${person.username}`);
  await goHome(page);
  await expect(itemLink(row, PLACE_ITEM)).toBeVisible();
  await page.goBack();
  await page.getByRole('button', { name: 'Más opciones del perfil' }).click();
  await page.getByRole('menuitem', { name: 'Bloquear' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Bloquear', exact: true }).click();
  await expect(page.getByRole('heading', { level: 1, name: `Has bloqueado a ${person.username}` })).toBeVisible();
  const feed = page.waitForResponse(`${API_URL}/api/home`);
  await goHome(page);
  await feed;
});

test.describe('a 320 px', () => {
  test.use({ viewport: { width: 320, height: 640 } });

  test('«Lo tuyo» dice qué falta para el ADN e invita a activar «Almas gemelas», sin saltos al cargar', async ({ page }) => {
    const user = await registerUser();
    const release = await holdResponse(page, `${API_URL}/api/profile{,/dna}`);
    await login(page, user);
    // El resto de la portada no espera.
    await expect(itemLink(forYou(page), FILTER_ITEM)).toBeVisible();
    await expect(yours(page).getByRole('link')).toHaveText(['Tu ADN', 'Almas gemelas']);
    const { height } = await yours(page).boundingBox();

    release();
    const dna = yours(page).getByRole('link', { name: 'Tu ADN Te faltan 10 títulos para tener tu ADN' });
    const soulmates = yours(page).getByRole('link', { name: 'Almas gemelas Actívalo y verás gente con tus gustos' });
    await expect(dna).toBeVisible();
    await expect(soulmates).toBeVisible();
    await expect(yours(page).getByRole('link')).toHaveCount(2);
    expect((await yours(page).boundingBox()).height).toBe(height);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    await expectAccessible(page, '[aria-labelledby="home-yours"]');

    await dna.click();
    await expect(page).toHaveURL(/\/profile\/dna$/);
    await page.goBack();
    await soulmates.click();
    await expect(page).toHaveURL(/\/almas-gemelas$/);
  });

  test('«Lo tuyo» avisa de los mensajes sin leer sin mover nada, y si falla el ADN el resto se ve igual', async ({ page }) => {
    // La tercera es la que cuenta como alma gemela: una conexión ya no lo es.
    const [ana, berto] = await Promise.all([createVoter(CONNECTED), createVoter(CONNECTED), createVoter(CONNECTED)]);
    await ana.api.post(`/connections/${berto.id}`);
    await berto.api.post(`/connections/${ana.id}`);
    await berto.api.post(`/conversations/${ana.id}/messages`, { client_id: crypto.randomUUID(), body: 'Hola' });
    await page.route(`${API_URL}/api/profile/dna`, (route) => route.fulfill({ status: 500, json: { message: 'Error' } }));
    const release = await holdResponse(page, `${API_URL}/api/conversations/unread-count`);
    await login(page, ana);

    await expect(yours(page).getByRole('link', { name: /^Almas gemelas \d+ personas? con tus gustos$/ })).toBeVisible();
    await expect(yours(page).getByRole('link', { name: 'Tu ADN Lo que dicen tus notas de ti' })).toBeVisible({ timeout: 15_000 });
    await expect(forYou(page)).toBeVisible();
    const { height } = await yours(page).boundingBox();

    release();
    const unread = yours(page).getByRole('link', { name: '1 mensaje sin leer' });
    await expect(unread).toBeVisible();
    expect((await yours(page).boundingBox()).height).toBe(height);
    await expectAccessible(page, '[aria-labelledby="home-yours"]');
    await unread.click();
    await expect(page).toHaveURL(/\/mensajes$/);
  });

  test('sin sesión, la portada cuenta que sirve para encontrar gente y lleva al registro, sin pedir datos privados', async ({ page }) => {
    const privateRequests = [];
    page.on('request', (sent) => {
      if (/\/api\/(profile|soulmates|conversations|imports)/.test(sent.url())) privateRequests.push(sent.url());
    });
    await page.goto('/');

    const signUp = page.getByRole('region', { name: 'Encuentra gente con tus gustos' });
    await expect(signUp).toContainText('te dice con quién coincides');
    await expect(page.getByRole('region', { name: 'Populares' })).toBeVisible();
    await expect(yours(page)).toHaveCount(0);
    expect(privateRequests).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    await expectAccessible(page, '[aria-labelledby="home-sign-up"]');

    await expect(signUp.getByRole('link', { name: 'Cómo funciona' })).toHaveAttribute('href', '/como-funciona');
    await signUp.getByRole('link', { name: 'Crear cuenta' }).click();
    await expect(page).toHaveURL(/\/register$/);
  });
});

test.describe('en el móvil', () => {
  test.use({ viewport: MOBILE });

  test('el enlace al ranking se ve sin desplazarse', async ({ page }) => {
    await page.goto('/');
    const ranking = content(page).getByRole('link', { name: 'Ver ranking', exact: true });
    await expect(ranking).toBeInViewport({ ratio: 1 });
    await ranking.click();
    await expect(page).toHaveURL(/\/ranking$/);
  });
});
