import { test, expect, expectAccessible, patchJson, storeMode } from '../support/fixtures.js';
import { API_URL, MOBILE, PLACE_ITEM, itemPath } from '../support/env.js';

const CDN = 'https://upload.wikimedia.org/wikipedia/commons';
const SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="960" height="640"><rect width="100%" height="100%" fill="#456"/></svg>';

const landmark = (name, data) => ({
  name,
  is_world_heritage: false,
  wikipedia_url: null,
  image_url: `${CDN}/${encodeURIComponent(name)}.jpg`,
  license: 'Public domain',
  license_url: null,
  author: null,
  source_url: `https://commons.wikimedia.org/wiki/File:${encodeURIComponent(name)}.jpg`,
  ...data,
});

const CASTLE = landmark('Castillo de prueba', {
  is_world_heritage: true,
  wikipedia_url: 'https://es.wikipedia.org/wiki/Castillo',
  license: 'CC BY-SA 4.0',
  license_url: 'https://creativecommons.org/licenses/by-sa/4.0/',
  author: 'Ana Autora',
});
const LANDMARKS = [CASTLE, ...['Mercado', 'Puente', 'Parque', 'Teatro'].map((name) => landmark(`${name} de prueba`))];

// La ficha de un destino con esos lugares y una CDN simulada que falla con la foto de `broken`.
const mockLandmarks = async (page, { kind = 'ciudad', landmarks = LANDMARKS, broken } = {}) => {
  await page.route(`${CDN}/**`, (route) => (
    route.request().url() === broken?.image_url
      ? route.fulfill({ status: 404 })
      : route.fulfill({ contentType: 'image/svg+xml', body: SVG })
  ));
  await patchJson(page, `${API_URL}/api/items/${PLACE_ITEM.id}`, (item) => Object.assign(item, { attributes: { kind }, landmarks }));
};

const section = (page, title = 'Lugares de interés') => page.getByRole('region', { name: title });
const viewerOf = (page) => page.getByRole('dialog', { name: `Lugares de interés de ${PLACE_ITEM.name}` });

for (const mode of ['light', 'dark']) {
  test(`en modo ${mode === 'light' ? 'claro' : 'oscuro'}, una ciudad enseña sus lugares y el visor los acredita, sin fallos de axe`, async ({ page }) => {
    await storeMode(page, mode);
    await mockLandmarks(page);
    await page.goto(itemPath(PLACE_ITEM));

    await expect(section(page).getByRole('listitem')).toHaveText([
      'Castillo de pruebaPatrimonio de la Humanidad', 'Mercado de prueba', 'Puente de prueba', 'Parque de prueba', 'Teatro de prueba',
    ]);
    await expectAccessible(page, 'article');

    await section(page).getByRole('button', { name: 'Castillo de prueba' }).click();
    const viewer = viewerOf(page);
    await expect(viewer.getByRole('img', { name: 'Castillo de prueba' })).toBeVisible();
    await expect(viewer.getByText('Foto: Ana Autora, CC BY-SA 4.0, vía Wikimedia Commons')).toBeVisible();
    await expect(viewer.getByRole('link', { name: 'CC BY-SA 4.0' })).toHaveAttribute('href', CASTLE.license_url);
    await expect(viewer.getByRole('link', { name: 'Wikimedia Commons' })).toHaveAttribute('href', CASTLE.source_url);
    await expect(viewer.getByRole('link', { name: 'Leer más en Wikipedia' })).toHaveAttribute('href', CASTLE.wikipedia_url);
    await expectAccessible(page, 'dialog[open]');

    await viewer.getByRole('button', { name: 'Siguiente' }).click();
    await expect(viewer.getByRole('status')).toHaveText('2 de 5');
    await expect(viewer.getByText('Foto: Public domain, vía Wikimedia Commons')).toBeVisible();
    await expect(viewer.getByRole('link', { name: /Wikipedia/ })).toHaveCount(0);
  });
}

test('un país los titula «Patrimonio de la Humanidad» y no lo repite en cada uno', async ({ page }) => {
  await mockLandmarks(page, { kind: 'país', landmarks: [CASTLE] });
  await page.goto(itemPath(PLACE_ITEM));

  await expect(section(page, 'Patrimonio de la Humanidad').getByRole('listitem')).toHaveText(['Castillo de prueba']);
});

test('si una foto no carga, el lugar sigue con el respaldo en la fila y en el visor', async ({ page }) => {
  await mockLandmarks(page, { broken: CASTLE });
  await page.goto(itemPath(PLACE_ITEM));

  const castle = section(page).getByRole('button', { name: 'Castillo de prueba' });
  const market = section(page).getByRole('button', { name: 'Mercado de prueba' });
  await castle.scrollIntoViewIfNeeded();
  await expect(market.locator('img')).toBeVisible();
  await expect(castle.locator('img')).toHaveCount(0);
  await expect(castle.locator('svg')).toBeVisible();

  await castle.click();
  await expect(viewerOf(page).locator('figure svg')).toBeVisible();
  await expect(viewerOf(page).getByRole('link', { name: 'Wikimedia Commons' })).toBeVisible();
});

test('sin lugares no hay sección', async ({ page }) => {
  await mockLandmarks(page, { landmarks: [] });
  await page.goto(itemPath(PLACE_ITEM));

  await expect(page.getByText('Nota de la comunidad')).toBeVisible();
  await expect(section(page)).toHaveCount(0);
});

test.describe('en un móvil', () => {
  test.use({ viewport: MOBILE, isMobile: true, hasTouch: true });

  test('las fotos se cargan en diferido, con su sitio reservado, y la fila no mueve la página', async ({ page }) => {
    await mockLandmarks(page);
    await page.goto(itemPath(PLACE_ITEM));

    const last = section(page).locator('img').last();
    await expect(last).toHaveAttribute('loading', 'lazy');
    const { width, height } = await last.boundingBox();
    expect(width / height).toBeCloseTo(16 / 9, 1);

    await last.scrollIntoViewIfNeeded();
    await expect(last).toBeInViewport();
    expect(await page.evaluate(() => [window.scrollX, document.documentElement.scrollWidth - document.documentElement.clientWidth])).toEqual([0, 0]);
  });
});
