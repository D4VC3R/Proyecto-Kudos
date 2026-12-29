import { test, expect, expectAccessible, holdResponse, login, mockImages, nextFrames, patchJson, storeMode } from '../support/fixtures.js';
import { ADMIN_USER, API_URL, LIST_ITEM, MOBILE, itemPath } from '../support/env.js';

const ITEM_PATH = itemPath(LIST_ITEM);
const ITEM_URL = `${API_URL}/api/items/${LIST_ITEM.id}`;
const CDN = 'https://image.tmdb.org/t/p';

const COMMONS_CREDIT = {
  title: 'Escena del rodaje',
  author: 'Ana Autora',
  license: 'CC BY-SA 4.0',
  license_url: 'https://creativecommons.org/licenses/by-sa/4.0/',
  source_url: 'https://commons.wikimedia.org/wiki/File:Escena.jpg',
};
const GALLERY = Array.from({ length: 8 }, (_, index) => ({
  thumb: `${CDN}/w780/${index + 1}.jpg`,
  large: `${CDN}/w1280/${index + 1}.jpg`,
  ...(index === 1 && COMMONS_CREDIT),
}));

// La ficha con galería y un CDN simulado que falla con las rutas de `broken`. Devuelve las rutas que se le han pedido.
const mockGallery = async (page, { broken = [] } = {}) => {
  const requested = await mockImages(page, CDN, { width: 1280, height: 720, isBroken: (path) => broken.includes(path) });
  await patchJson(page, ITEM_URL, (item) => Object.assign(item, { gallery: GALLERY, has_gallery: true }));
  return requested;
};

const galleryOf = (page) => page.getByRole('region', { name: 'Imágenes' });
const thumbOf = (page, position, total = GALLERY.length) =>
  galleryOf(page).getByRole('button', { name: `${LIST_ITEM.name}, imagen ${position} de ${total}` });
const viewerOf = (page) => page.getByRole('dialog', { name: `Imágenes de ${LIST_ITEM.name}` });

for (const mode of ['light', 'dark']) {
  test(`en modo ${mode === 'light' ? 'claro' : 'oscuro'}, el visor se abre, cambia de imagen y se cierra, sin fallos de axe`, async ({ page }) => {
    await storeMode(page, mode);
    const requested = await mockGallery(page);
    await page.goto(ITEM_PATH);

    await expect(thumbOf(page, 1)).toBeVisible();
    await expectAccessible(page, 'section[aria-labelledby="item-gallery"]');
    expect(requested.filter((path) => path.startsWith('w1280/'))).toEqual([]);

    await thumbOf(page, 1).click();
    const viewer = viewerOf(page);
    await viewer.getByRole('button', { name: 'Siguiente' }).click();
    await expect(viewer.getByRole('status')).toHaveText('2 de 8');
    await expect(viewer.getByRole('img', { name: `${LIST_ITEM.name}, imagen 2 de 8` })).toBeVisible();
    await expect(viewer.getByText('Escena del rodaje')).toBeVisible();
    await expect(viewer.getByText('Foto: Ana Autora, CC BY-SA 4.0, vía Wikimedia Commons')).toBeVisible();
    await expect(viewer.getByRole('button', { name: 'Descartar foto' })).toHaveCount(0);
    await expectAccessible(page, 'dialog[open]');

    await viewer.getByRole('button', { name: 'Anterior' }).click();
    await expect(viewer.getByRole('status')).toHaveText('1 de 8');
    await viewer.getByRole('button', { name: 'Cerrar modal' }).click();
    await expect(viewer).toBeHidden();
  });
}

test('con el teclado, las flechas cambian de imagen, Escape cierra y el foco vuelve a la miniatura', async ({ page }) => {
  await mockGallery(page);
  await page.goto(ITEM_PATH);

  await thumbOf(page, 2).press('Enter');
  const position = viewerOf(page).getByRole('status');
  await expect(position).toHaveText('2 de 8');
  await page.keyboard.press('ArrowRight');
  await expect(position).toHaveText('3 de 8');
  for (let step = 0; step < 3; step += 1) await page.keyboard.press('ArrowLeft');
  await expect(position).toHaveText('8 de 8');

  await page.keyboard.press('Escape');
  await expect(viewerOf(page)).toBeHidden();
  await expect(thumbOf(page, 2)).toBeFocused();
});

test('a pantalla completa se cambia de imagen, y se sale con su botón o con Escape sin cerrar el visor', async ({ page }) => {
  await mockGallery(page);
  await page.goto(ITEM_PATH);
  await thumbOf(page, 1).click();
  const viewer = viewerOf(page);
  const position = viewer.getByRole('status');
  const enter = viewer.getByRole('button', { name: 'Ver a pantalla completa' });
  const exit = viewer.getByRole('button', { name: 'Salir de pantalla completa' });
  const fullscreenTag = () => page.evaluate(() => document.fullscreenElement?.tagName);

  await enter.click();
  await expect(exit).toBeFocused();
  expect(await fullscreenTag()).toBe('FIGURE');
  await expectAccessible(page, 'figure');
  await viewer.getByRole('button', { name: 'Siguiente' }).click();
  await expect(position).toHaveText('2 de 8');
  await page.keyboard.press('ArrowLeft');
  await expect(position).toHaveText('1 de 8');
  // La imagen no saca los botones de la ventana.
  await expect(viewer.getByRole('button', { name: 'Anterior' })).toBeInViewport({ ratio: 1 });
  await exit.click();
  await expect(enter).toBeFocused();
  expect(await fullscreenTag()).toBeUndefined();

  await enter.click();
  await expect(exit).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(enter).toBeVisible();
  await expect(viewer).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(viewer).toBeHidden();
});

test('sin pantalla completa en el navegador no sale su botón', async ({ page }) => {
  await page.addInitScript(() => Object.defineProperty(Document.prototype, 'fullscreenEnabled', { value: undefined }));
  await mockGallery(page);
  await page.goto(ITEM_PATH);
  await thumbOf(page, 1).click();

  await expect(viewerOf(page).getByRole('button', { name: 'Siguiente' })).toBeVisible();
  await expect(viewerOf(page).getByRole('button', { name: /pantalla completa/ })).toHaveCount(0);
});

test('una imagen que no carga desaparece de la galería y del visor', async ({ page }) => {
  await mockGallery(page, { broken: ['w780/1.jpg', 'w1280/3.jpg'] });
  await page.goto(ITEM_PATH);
  await expect(galleryOf(page).getByRole('button')).toHaveCount(7);

  await thumbOf(page, 1, 7).click();
  await page.keyboard.press('ArrowRight');
  // La tercera falla en grande: se pasa a la siguiente y ya solo quedan seis.
  await expect(viewerOf(page).getByRole('status')).toHaveText('2 de 6');
  await expect(viewerOf(page).getByRole('img')).toHaveAttribute('src', GALLERY[3].large);
});

test('un admin descarta una foto de Commons desde el visor, que sigue en la siguiente sin perder el foco', async ({ page }) => {
  const photos = [1, 2, 3].map((id) => ({
    ...COMMONS_CREDIT,
    title: undefined,
    thumb: `${CDN}/w780/${id}.jpg`,
    large: `${CDN}/w1280/${id}.jpg`,
    source_url: `https://commons.wikimedia.org/wiki/File:Foto_${id}.jpg`,
  }));
  await mockImages(page, CDN, { width: 1280, height: 720 });
  await patchJson(page, ITEM_URL, (item) => Object.assign(item, { gallery: photos, has_gallery: true }));
  const discarded = [];
  await page.route(`${API_URL}/api/admin/items/${LIST_ITEM.id}/photos`, async (route) => {
    if (route.request().method() !== 'DELETE') return route.fallback();
    discarded.push(route.request().postDataJSON());
    photos.splice(1, 1);
    return route.fulfill({
      headers: { 'Access-Control-Allow-Origin': new URL(page.url()).origin, 'Access-Control-Allow-Credentials': 'true' },
      json: { message: 'Foto descartada. Se buscará otra para su sitio.', data: {} },
    });
  });
  await login(page, ADMIN_USER);
  await page.goto(ITEM_PATH);
  await thumbOf(page, 2, 3).click();
  const viewer = viewerOf(page);

  await expectAccessible(page, 'dialog[open]');
  await viewer.getByRole('button', { name: 'Descartar foto' }).click();

  await expect(viewer.getByRole('img')).toHaveAttribute('src', `${CDN}/w1280/3.jpg`);
  await expect(viewer.getByRole('status')).toHaveText('2 de 2');
  await expect(viewer.getByRole('button', { name: 'Descartar foto' })).toBeFocused();
  expect(discarded).toEqual([{ source_url: 'https://commons.wikimedia.org/wiki/File:Foto_2.jpg' }]);
});

test('sin imágenes no hay galería', async ({ page }) => {
  await page.goto(ITEM_PATH);

  await expect(page.getByText('Nota de la comunidad')).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Imágenes' })).toHaveCount(0);
});

test.describe('en un móvil', () => {
  test.use({ viewport: MOBILE, isMobile: true, hasTouch: true });

  test('la fila se desplaza sin mover la página y guarda su sitio mientras llega la ficha', async ({ page }) => {
    await patchJson(page, (url) => url.href.startsWith(`${API_URL}/api/items?`), (items) => {
      items.find(({ id }) => id === LIST_ITEM.id).has_gallery = true;
    });
    await mockGallery(page);
    const release = await holdResponse(page, ITEM_URL);
    await page.goto(`/${LIST_ITEM.category}/explore`);
    await page.locator(`a[href="${ITEM_PATH}"]`).tap();

    const title = page.getByRole('heading', { level: 1, name: LIST_ITEM.name });
    await expect(title).toBeVisible();
    await expect(galleryOf(page)).toBeVisible();
    const before = await title.boundingBox();
    release();
    await expect(thumbOf(page, 1)).toBeVisible();
    await nextFrames(page);
    expect((await title.boundingBox()).y).toBe(before.y);

    await thumbOf(page, 8).scrollIntoViewIfNeeded();
    await expect(thumbOf(page, 8)).toBeInViewport();
    expect(await page.evaluate(() => [window.scrollX, document.documentElement.scrollWidth - document.documentElement.clientWidth])).toEqual([0, 0]);
  });
});
