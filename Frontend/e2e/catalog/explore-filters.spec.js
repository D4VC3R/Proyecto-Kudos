import { test, expect } from '../support/fixtures.js';
import { FILTER_ITEM, OTHER_FILTER_ITEM } from '../support/env.js';

const EXPLORE_PATH = `/${FILTER_ITEM.category}/explore`;

const card = (page, item) => page.locator(`[data-explore-grid] a[href="/${item.category}/item/${item.id}"]`);
const filterBar = (page) => page.getByRole('search', { name: 'Filtros' });

const expectOnly = async (page, shown, hidden) => {
  await expect(card(page, shown)).toBeVisible();
  await expect(card(page, hidden)).toHaveCount(0);
};

test('el chip de género de la ficha lleva a Explorar con ese filtro, que se cambia con el selector y sobrevive a la recarga', async ({ page }) => {
  await page.goto(`/${FILTER_ITEM.category}/item/${FILTER_ITEM.id}`);
  await page.getByRole('link', { name: `Ver más de ${FILTER_ITEM.genre}` }).click();

  await expect(page).toHaveURL(`${EXPLORE_PATH}?genres=${FILTER_ITEM.genre}`);
  const genres = page.getByLabel('Géneros');
  await expect(genres).toHaveValue(FILTER_ITEM.genre);
  await expectOnly(page, FILTER_ITEM, OTHER_FILTER_ITEM);

  await genres.selectOption({ label: `${OTHER_FILTER_ITEM.genre} (1)` });
  await expect(page).toHaveURL(`${EXPLORE_PATH}?genres=${OTHER_FILTER_ITEM.genre}`);
  await expectOnly(page, OTHER_FILTER_ITEM, FILTER_ITEM);

  await page.reload();
  await expect(genres).toHaveValue(OTHER_FILTER_ITEM.genre);
  await expectOnly(page, OTHER_FILTER_ITEM, FILTER_ITEM);

  // Cambiar de filtro no añade entradas al historial: atrás vuelve a la ficha.
  await page.goBack();
  await expect(page).toHaveURL(`/${FILTER_ITEM.category}/item/${FILTER_ITEM.id}`);
});

test('«Quitar filtros» los quita todos, conserva el resto de la URL y deja el foco en los selectores', async ({ page }) => {
  await page.goto(`${EXPLORE_PATH}?genres=${FILTER_ITEM.genre}&platforms=${FILTER_ITEM.platform}&utm_source=x`);
  await expectOnly(page, FILTER_ITEM, OTHER_FILTER_ITEM);
  await expect(page.getByLabel('Plataformas')).toHaveValue(FILTER_ITEM.platform);

  await filterBar(page).getByRole('button', { name: 'Quitar filtros' }).click();

  await expect(page).toHaveURL(`${EXPLORE_PATH}?utm_source=x`);
  await expect(card(page, FILTER_ITEM)).toBeVisible();
  await expect(card(page, OTHER_FILTER_ITEM)).toBeVisible();
  await expect(page.getByLabel('Géneros')).toBeFocused();
  await expect(page.getByRole('button', { name: 'Quitar filtros' })).toHaveCount(0);
});

test('sin resultados con los filtros, el estado vacío lo dice y ofrece quitarlos', async ({ page }) => {
  await page.goto(`${EXPLORE_PATH}?genres=${FILTER_ITEM.genre}&platforms=${OTHER_FILTER_ITEM.platform}`);
  await expect(page.getByRole('heading', { name: 'No hay resultados con estos filtros' })).toBeVisible();

  await page.getByRole('main').getByRole('button', { name: 'Quitar filtros' }).last().click();

  await expect(page).toHaveURL(EXPLORE_PATH);
  await expect(card(page, FILTER_ITEM)).toBeVisible();
  await expect(card(page, OTHER_FILTER_ITEM)).toBeVisible();
});
