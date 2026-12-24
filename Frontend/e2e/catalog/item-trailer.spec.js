import { test, expect, expectAccessible, patchJson, storeMode } from '../support/fixtures.js';
import { API_URL, APP_URL, LIST_ITEM, itemPath } from '../support/env.js';

const EMBED_URL = 'https://www.youtube-nocookie.com/embed/Zd8Jw1Z_j4w';
const PLAYER = '<!doctype html><html lang="es"><title>Reproductor</title><main><h1>Reproductor simulado</h1></main></html>';

const mockTrailer = (page, trailer) => patchJson(page, `${API_URL}/api/items/${LIST_ITEM.id}`, (item) => Object.assign(item, { trailer }));

// Simula YouTube y devuelve todo lo que la página pide fuera de la SPA y de la API.
const recordExternalRequests = async (page) => {
  const requested = [];
  await page.route((url) => url.protocol.startsWith('http') && ![API_URL, APP_URL].includes(url.origin), (route) => {
    requested.push(route.request().url());
    return route.fulfill({ contentType: 'text/html', body: PLAYER });
  });
  return requested;
};

const trailerButton = (page) => page.getByRole('button', { name: 'Ver tráiler' });

for (const mode of ['light', 'dark']) {
  test(`en modo ${mode === 'light' ? 'claro' : 'oscuro'}, el tráiler se pide a YouTube solo al pulsar y se quita al cerrar, sin fallos de axe`, async ({ page }) => {
    await storeMode(page, mode);
    const requested = await recordExternalRequests(page);
    await mockTrailer(page, { youtube_id: 'Zd8Jw1Z_j4w', name: 'Official Trailer', language: 'en' });
    await page.goto(itemPath(LIST_ITEM));

    await expect(trailerButton(page)).toHaveAccessibleDescription('El vídeo está en YouTube, en inglés.');
    await expectAccessible(page, 'article');
    await page.waitForLoadState('networkidle');
    expect(requested).toEqual([]);

    await trailerButton(page).click();
    const dialog = page.getByRole('dialog', { name: `Tráiler de ${LIST_ITEM.name}` });
    const player = dialog.getByTitle(`Tráiler de ${LIST_ITEM.name}`);
    await expect(player.contentFrame().getByRole('heading', { name: 'Reproductor simulado' })).toBeVisible();
    await expect(player).toHaveAttribute('allowfullscreen');
    expect(requested).toEqual([EMBED_URL]);
    await expectAccessible(page, 'dialog[open]');

    await dialog.getByRole('button', { name: 'Cerrar modal' }).click();
    await expect(page.locator('iframe')).toHaveCount(0);
    await expect(trailerButton(page)).toBeFocused();
  });
}

test('sin tráiler no aparece el botón ni el aviso', async ({ page }) => {
  await mockTrailer(page, null);
  await page.goto(itemPath(LIST_ITEM));

  await expect(page.getByText('Nota de la comunidad')).toBeVisible();
  await expect(trailerButton(page)).toHaveCount(0);
  await expect(page.getByText(/YouTube/)).toHaveCount(0);
});
