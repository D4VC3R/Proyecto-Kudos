import { test, expect, actionBar, expectAccessible, login, registerUser, storeMode } from '../support/fixtures.js';
import { FILTER_ITEM, MOBILE, OTHER_FILTER_ITEM, PLACE_ITEM, itemPath } from '../support/env.js';

const EXPLORE_PATH = `/${FILTER_ITEM.category}/explore`;

const card = (page, item) => page.locator(`[data-explore-grid] a[href="${itemPath(item)}"]`);
const filterBar = (page) => page.getByRole('search', { name: 'Filtros' });
const menu = (page, label) => filterBar(page).getByRole('button', { name: label });
const activeFilters = (page) => page.getByRole('list', { name: 'Filtros activos' });
const sortSelect = (page) => page.getByRole('main').getByLabel('Ordenar por');

const expectOnly = async (page, shown, hidden) => {
  await expect(card(page, shown)).toBeVisible();
  await expect(card(page, hidden)).toHaveCount(0);
};

// Los dos videojuegos del catálogo de prueba, en este orden. No mira los demás: los tests que crean ítems van a la vez.
const expectOrder = async (page, items) => {
  const paths = items.map(itemPath);
  await expect.poll(() => page.locator('[data-explore-grid] a').evaluateAll(
    (links, known) => links.map((link) => link.getAttribute('href')).filter((href) => known.includes(href)),
    paths,
  )).toEqual(paths);
};

test('el chip de género de la ficha lleva a Explorar con ese filtro, que se cambia en su menú y sobrevive a la recarga', async ({ page }) => {
  await page.goto(itemPath(FILTER_ITEM));
  await page.getByRole('link', { name: `Ver más de ${FILTER_ITEM.genre}` }).click();

  await expect(page).toHaveURL(`${EXPLORE_PATH}?genres=${FILTER_ITEM.genre}`);
  await expectOnly(page, FILTER_ITEM, OTHER_FILTER_ITEM);

  // Las casillas cambian con la URL: `check()` exige el cambio en el mismo instante.
  const genre = (item) => filterBar(page).getByRole('checkbox', { name: `${item.genre} (1)` });
  await menu(page, 'Géneros').click();
  await expect(genre(FILTER_ITEM)).toBeChecked();
  await genre(OTHER_FILTER_ITEM).click();
  await expect(card(page, OTHER_FILTER_ITEM)).toBeVisible();
  await expect(card(page, FILTER_ITEM)).toBeVisible();
  await genre(FILTER_ITEM).click();
  await expect(page).toHaveURL(`${EXPLORE_PATH}?genres=${OTHER_FILTER_ITEM.genre}`);
  await expectOnly(page, OTHER_FILTER_ITEM, FILTER_ITEM);

  await page.reload();
  await expect(activeFilters(page).getByRole('button', { name: `Quitar Géneros: ${OTHER_FILTER_ITEM.genre}` })).toBeVisible();
  await expectOnly(page, OTHER_FILTER_ITEM, FILTER_ITEM);

  // Cambiar de filtro no añade entradas al historial: atrás vuelve a la ficha.
  await page.goBack();
  await expect(page).toHaveURL(itemPath(FILTER_ITEM));
});

for (const mode of ['light', 'dark']) {
  test(`en modo ${mode === 'light' ? 'claro' : 'oscuro'}, orden, géneros, años y «Sin valorar» se combinan, y al valorar un título la lista no salta, sin fallos de axe`, async ({ page }) => {
    await storeMode(page, mode);
    await login(page, await registerUser());
    await page.goto(EXPLORE_PATH);

    await sortSelect(page).selectOption('Estreno más antiguo');
    await menu(page, 'Géneros').click();
    for (const { genre } of [FILTER_ITEM, OTHER_FILTER_ITEM]) {
      const option = filterBar(page).getByRole('checkbox', { name: `${genre} (1)` });
      await option.click();
      await expect(option).toBeChecked();
    }
    await expectAccessible(page, '#contenido');

    await menu(page, 'Año').click();
    await filterBar(page).getByLabel('Desde').fill('20');
    await filterBar(page).getByLabel('Desde').press('Enter');
    await expect(filterBar(page).getByLabel('Desde')).toHaveAccessibleDescription('Entre 1000 y 9999');
    await filterBar(page).getByLabel('Desde').fill('2020');
    await filterBar(page).getByLabel('Hasta').fill('2022');
    await filterBar(page).getByLabel('Hasta').press('Enter');
    // Abierto, el desplegable tapa «Sin valorar».
    await page.keyboard.press('Escape');
    await expect(filterBar(page).getByLabel('Hasta')).toBeHidden();
    await filterBar(page).getByRole('checkbox', { name: 'Sin valorar' }).click();

    await expect(page).toHaveURL(
      `${EXPLORE_PATH}?sort=oldest&genres=${FILTER_ITEM.genre}&genres=${encodeURIComponent(OTHER_FILTER_ITEM.genre)}&year_from=2020&year_to=2022&unrated=1`,
    );
    await expectOrder(page, [FILTER_ITEM, OTHER_FILTER_ITEM]);
    await sortSelect(page).selectOption('Estreno más reciente');
    await expectOrder(page, [OTHER_FILTER_ITEM, FILTER_ITEM]);
    await expectAccessible(page, '#contenido');

    // Valorarlo en su ficha y volver: sigue en su sitio.
    await card(page, FILTER_ITEM).click();
    await actionBar(page).getByRole('button', { name: 'Valorar' }).click();
    const ratingDialog = page.getByRole('dialog', { name: FILTER_ITEM.name });
    await ratingDialog.getByRole('slider', { name: 'Tu nota' }).fill('80');
    await ratingDialog.getByRole('button', { name: 'Confirmar 80' }).click();
    await expect(actionBar(page).getByRole('button', { name: /^Tu nota: 80 de 100/ })).toBeVisible();
    await page.goBack();
    await expectOrder(page, [OTHER_FILTER_ITEM, FILTER_ITEM]);

    // La siguiente visita ya no lo trae, y conserva el orden y los filtros.
    await page.reload();
    await expectOnly(page, OTHER_FILTER_ITEM, FILTER_ITEM);
    await expect(sortSelect(page)).toHaveValue('newest');
    await expect(activeFilters(page).getByRole('button', { name: /^Quitar / })).toHaveCount(4);
  });
}

test('las fichas quitan los filtros de uno en uno y «Limpiar todo» los demás, sin perder el foco ni el resto de la URL', async ({ page }) => {
  await page.goto(`${EXPLORE_PATH}?genres=${FILTER_ITEM.genre}&platforms=${FILTER_ITEM.platform}&year_to=2021&utm_source=x`);
  await expectOnly(page, FILTER_ITEM, OTHER_FILTER_ITEM);

  await activeFilters(page).getByRole('button', { name: 'Quitar Año: hasta 2021' }).press('Enter');
  await expect(page).toHaveURL(`${EXPLORE_PATH}?genres=${FILTER_ITEM.genre}&platforms=${FILTER_ITEM.platform}&utm_source=x`);
  await expect(activeFilters(page).getByRole('button', { name: `Quitar Géneros: ${FILTER_ITEM.genre}` })).toBeFocused();

  await activeFilters(page).getByRole('button', { name: 'Limpiar todo' }).press('Enter');
  await expect(page).toHaveURL(`${EXPLORE_PATH}?utm_source=x`);
  await expect(card(page, FILTER_ITEM)).toBeVisible();
  await expect(card(page, OTHER_FILTER_ITEM)).toBeVisible();
  await expect(activeFilters(page)).toHaveCount(0);
  await expect(menu(page, 'Año')).toBeFocused();
});

test('con un año a medio aplicar, la primera pulsación del ratón llega a donde se pulsa, dure lo que dure', async ({ page }) => {
  const options = [FILTER_ITEM, OTHER_FILTER_ITEM].map(({ genre }) => `genres=${genre}`)
    .concat([FILTER_ITEM, OTHER_FILTER_ITEM].map(({ platform }) => `platforms=${platform}`))
    .join('&');

  const typeYearAndPress = async (name) => {
    await page.goto(`${EXPLORE_PATH}?${options}&min_score=0`);
    await menu(page, 'Año').click();
    await filterBar(page).getByLabel('Desde').fill('2001');
    // A mano y no con `click()`, que si el elemento se mueve lo vuelve a intentar.
    const box = await activeFilters(page).getByRole('button', { name }).boundingBox();
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await page.mouse.down();
    await page.waitForTimeout(100);
    await page.mouse.up();
  };

  await typeYearAndPress('Quitar Nota mínima: 0');
  await expect.poll(() => new URL(page.url()).search).toBe(`?${options}&year_from=2001`);

  await typeYearAndPress('Limpiar todo');
  await expect(page).toHaveURL(EXPLORE_PATH);
});

test('sin resultados con los filtros, el estado vacío lo dice y ofrece limpiarlos', async ({ page }) => {
  await page.goto(`${EXPLORE_PATH}?genres=${FILTER_ITEM.genre}&platforms=${OTHER_FILTER_ITEM.platform}`);
  await expect(page.getByRole('heading', { name: 'No hay resultados con estos filtros' })).toBeVisible();

  await page.getByRole('main').getByRole('button', { name: 'Limpiar filtros' }).click();

  await expect(page).toHaveURL(EXPLORE_PATH);
  await expect(card(page, FILTER_ITEM)).toBeVisible();
  await expect(card(page, OTHER_FILTER_ITEM)).toBeVisible();
});

test('la búsqueda va en la URL y sobrevive a la recarga, junto con los filtros', async ({ page }) => {
  await page.goto(`${EXPLORE_PATH}?year_from=2000`);
  const search = page.getByRole('main').getByLabel('Buscar ítem');
  await search.fill(FILTER_ITEM.name);
  await expect(page).toHaveURL(`${EXPLORE_PATH}?year_from=2000&search=Juego+de+rol+E2E`);
  await expectOnly(page, FILTER_ITEM, OTHER_FILTER_ITEM);

  await page.reload();
  await expect(search).toHaveValue(FILTER_ITEM.name);
  await expect(sortSelect(page).locator('option:checked')).toHaveText('Más parecidos');
  await expectOnly(page, FILTER_ITEM, OTHER_FILTER_ITEM);
});

test('un valor desconocido en la URL se ignora, y sin sesión no hay «Sin valorar»', async ({ page }) => {
  await page.goto(`${EXPLORE_PATH}?sort=xxx&year_from=dos&min_score=500&unrated=1`);

  await expect(card(page, FILTER_ITEM)).toBeVisible();
  await expect(card(page, OTHER_FILTER_ITEM)).toBeVisible();
  await expect(sortSelect(page).locator('option:checked')).toHaveText('Mejor valorados');
  await expect(activeFilters(page)).toHaveCount(0);
  await expect(page.getByRole('checkbox', { name: 'Sin valorar' })).toHaveCount(0);
});

test('en Destinos no hay años ni órdenes de estreno', async ({ page }) => {
  await page.goto(`/${PLACE_ITEM.category}/explore`);

  await expect(menu(page, 'Región')).toBeVisible();
  await expect(menu(page, 'Año')).toHaveCount(0);
  await expect(sortSelect(page).locator('option')).toHaveText(['Mejor valorados', 'Más populares', 'Más votados', 'Recién añadidos', 'A–Z']);
});

test.describe('en móvil', () => {
  test.use({ viewport: MOBILE, isMobile: true, hasTouch: true });

  test('los filtros se abren en un panel y su botón dice cuántos hay, sin fallos de axe', async ({ page }) => {
    await login(page, await registerUser());
    await page.goto(EXPLORE_PATH);
    const open = page.getByRole('main').getByRole('button', { name: 'Filtros' });
    const panel = page.getByRole('dialog', { name: 'Filtros' });
    await open.click();

    await panel.getByRole('checkbox', { name: 'Sin valorar' }).click();
    await panel.locator('summary', { hasText: 'Géneros' }).click();
    await panel.getByRole('checkbox', { name: `${FILTER_ITEM.genre} (1)` }).click();
    await panel.locator('summary', { hasText: 'Año' }).click();
    await panel.getByLabel('Desde').fill('2019');
    await expectAccessible(page, 'dialog[open]');
    await panel.getByRole('button', { name: 'Ver resultados' }).click();

    await expect(panel).toHaveCount(0);
    await expect(open).toHaveAccessibleName(/activos: 3$/);
    await expect(open).toBeFocused();
    await expectOnly(page, FILTER_ITEM, OTHER_FILTER_ITEM);
    await expectAccessible(page, '#contenido');

    await open.click();
    await panel.getByRole('button', { name: 'Limpiar todo' }).click();
    await expect(page).toHaveURL(EXPLORE_PATH);
    await expect(panel.getByRole('button', { name: 'Limpiar todo' })).toBeFocused();
  });

  test('un año recién escrito y los toques seguidos en otros filtros se aplican todos', async ({ page }) => {
    await page.goto(EXPLORE_PATH);
    await page.getByRole('main').getByRole('button', { name: 'Filtros' }).tap();
    const panel = page.getByRole('dialog', { name: 'Filtros' });
    await panel.locator('summary', { hasText: 'Géneros' }).tap();
    await panel.locator('summary', { hasText: 'Año' }).tap();

    // El toque saca el foco del año, que es cuando se aplica, y marca el género acto seguido.
    await panel.getByLabel('Desde').fill('2001');
    await panel.getByRole('checkbox', { name: `${FILTER_ITEM.genre} (1)` }).tap();
    await expect(page).toHaveURL(`${EXPLORE_PATH}?year_from=2001&genres=${FILTER_ITEM.genre}`);

    await panel.getByRole('group', { name: 'Géneros' }).getByRole('checkbox').evaluateAll((boxes) => boxes.forEach((box) => box.click()));
    await expect(page).toHaveURL(`${EXPLORE_PATH}?year_from=2001&genres=${OTHER_FILTER_ITEM.genre}`);
  });
});
