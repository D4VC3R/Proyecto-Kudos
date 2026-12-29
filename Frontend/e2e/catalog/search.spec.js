import { test, expect, expectAccessible } from '../support/fixtures.js';
import { LIST_ITEM, MOBILE, PERSON, itemPath } from '../support/env.js';

const main = (page) => page.getByRole('main');
const people = (page) => main(page).getByRole('list', { name: 'Personas' });
const cards = (page) => main(page).getByRole('article');
const searchField = (page) => page.getByRole('combobox', { name: 'Buscar en Kudos' });
const options = (page) => page.getByRole('listbox', { name: 'Resultados de la búsqueda' }).getByRole('option');

test('/buscar encuentra un título sin tilde y con una errata, y no se llena de personas', async ({ page }) => {
  await page.goto(`/buscar?q=${encodeURIComponent('pelicla de prueba')}`);

  await expect(cards(page).first()).toContainText(LIST_ITEM.name);
  await expect(people(page)).toHaveCount(0);

  await cards(page).first().getByRole('link', { name: LIST_ITEM.name }).click();
  await expect(page).toHaveURL(itemPath(LIST_ITEM));
});

for (const [device, viewport] of [['escritorio', undefined], ['móvil', MOBILE]]) {
  test.describe(`en ${device}`, () => {
    if (viewport) test.use({ viewport });

    test('/buscar enseña la página de la persona y sus títulos, y por qué sale cada uno', async ({ page }) => {
      await page.goto(`/buscar?q=${encodeURIComponent('sofia interprete')}`);

      await expect(people(page).getByRole('listitem')).toHaveText([`${PERSON.name}Interpretación · Dirección`]);
      await expect(cards(page)).toHaveCount(2);
      await expect(cards(page).filter({ hasText: 'Drama E2E 3' })).toContainText(`Con ${PERSON.name}`);
      await expect(cards(page).filter({ hasText: 'Drama E2E 4' })).toContainText(`De ${PERSON.name}`);
      await expectAccessible(page, 'main');

      await people(page).getByRole('link', { name: PERSON.name }).click();
      await expect(page).toHaveURL(`/persona/${PERSON.slug}`);
      await expect(page.getByRole('heading', { level: 1, name: PERSON.name })).toBeVisible();
    });

    test('las sugerencias enseñan a la persona antes que sus títulos y se recorren con el teclado', async ({ page }) => {
      await page.goto('/ranking');
      if (viewport) await page.getByRole('button', { name: 'Buscar' }).click();
      await searchField(page).fill('sofia interprete');

      await expect(options(page)).toHaveCount(3);
      await expect(options(page).first()).toHaveText(`${PERSON.name}Interpretación · Dirección`);
      await expect(options(page).filter({ hasText: 'Drama E2E 3' })).toContainText(`Películas · Con ${PERSON.name}`);
      await expect(page.getByRole('search').getByRole('status')).toHaveText('3 resultados');
      await expectAccessible(page, '[role="search"]');

      await searchField(page).press('ArrowDown');
      await expect(options(page).first()).toHaveAttribute('aria-selected', 'true');
      await expect(searchField(page)).toHaveAttribute('aria-activedescendant', await options(page).first().getAttribute('id'));
      await searchField(page).press('Enter');
      await expect(page).toHaveURL(`/persona/${PERSON.slug}`);
    });
  });
}
