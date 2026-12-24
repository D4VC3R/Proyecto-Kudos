import { test, expect, actionBar, expectAccessible, login, patchJson, registerUser, storeMode } from '../support/fixtures.js';
import { API_URL, LIST_ITEM, VOTE_ITEM, itemPath } from '../support/env.js';

const CDN = 'https://image.tmdb.org/t/p';
const SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="632" height="948"><rect width="100%" height="100%" fill="#456"/></svg>';
const photo = (name) => ({ thumb: `${CDN}/w185/${name}.jpg`, large: `${CDN}/h632/${name}.jpg` });

const PEOPLE = [
  { id: 1, name: 'Ana Directora', slug: 'ana-directora', role: 'director', character: null, photo: photo('ana') },
  { id: 1, name: 'Ana Directora', slug: 'ana-directora', role: 'cast', character: 'La vecina', photo: photo('ana') },
  { id: 2, name: 'Luis Sin Página', slug: null, role: 'cast', character: 'El portero', photo: photo('rota') },
  { id: 3, name: 'Eva Sin Foto', slug: null, role: 'cast', character: null, photo: null },
];

const TMDB_SOURCE = { name: 'TMDB', url: 'https://www.themoviedb.org/person/1' };
const PERSON = {
  slug: 'ana-directora',
  name: 'Ana Directora',
  photo: photo('ana'),
  birthday: '1970-03-04',
  deathday: null,
  place_of_birth: 'Madrid, España',
  biography: 'Dirige y actúa desde los noventa.',
  attribution: { data_source: TMDB_SOURCE, biography_source: { ...TMDB_SOURCE, license: null, license_url: null } },
};

// La ficha con personas, la página de una de ellas y un CDN simulado en el que falla la foto `rota`.
const mockPeople = async (page, person = PERSON) => {
  await page.route(`${CDN}/**`, (route) => (
    route.request().url().endsWith('/rota.jpg') ? route.fulfill({ status: 404 }) : route.fulfill({ contentType: 'image/svg+xml', body: SVG })
  ));
  await patchJson(page, `${API_URL}/api/items/${LIST_ITEM.id}`, (item) => {
    item.people = PEOPLE;
    item.attributes = { ...item.attributes, directors: ['Ana Directora', 'Otro Director'] };
  });
  await page.route(`${API_URL}/api/people/${PERSON.slug}`, async (route) => {
    const fetchItem = ({ id }) => route.fetch({ url: `${API_URL}/api/items/${id}` });
    const response = await fetchItem(LIST_ITEM);
    const { data: directed } = await response.json();
    const { data: acted } = await (await fetchItem(VOTE_ITEM)).json();
    await route.fulfill({ response, json: { data: { ...person, filmography: { director: [directed], creator: [], cast: [directed, acted] } } } });
  });
};

for (const mode of ['light', 'dark']) {
  test(`en modo ${mode === 'light' ? 'claro' : 'oscuro'}, se va de la ficha a la persona y de ahí a otro título, sin fallos de axe`, async ({ page }) => {
    await storeMode(page, mode);
    await mockPeople(page);
    await page.goto(itemPath(LIST_ITEM));

    const cast = page.getByRole('region', { name: 'Reparto' });
    await expect(cast.getByRole('listitem')).toHaveText([/Ana Directora.*La vecina/, /Luis Sin Página.*El portero/, 'Eva Sin Foto']);
    await expect(cast.getByRole('link')).toHaveText(['Ana Directora']);
    // La foto que no carga y la que falta dejan el icono de respaldo.
    await cast.scrollIntoViewIfNeeded();
    await expect(cast.locator('img')).toHaveCount(1);
    await expect(cast.locator('svg')).toHaveCount(2);
    await expectAccessible(page, 'article');

    await page.getByRole('definition').getByRole('link', { name: 'Ana Directora' }).click();
    await expect(page).toHaveURL('/persona/ana-directora');
    await expect(page).toHaveTitle('Ana Directora · Kudos');
    await expect(page.getByRole('heading', { level: 1, name: 'Ana Directora' })).toBeVisible();
    await expect(page.getByRole('definition')).toHaveText(['4 de marzo de 1970', 'Madrid, España']);
    await expect(page.getByRole('region', { name: 'Biografía' })).toContainText(PERSON.biography);
    await expect(page.getByRole('main')).toContainText('Datos: TMDB · Biografía: TMDB');
    await expect(page.getByRole('main').getByRole('heading', { level: 2 })).toHaveText(['Biografía', 'Dirección', 'Interpretación']);
    await expectAccessible(page, 'main');

    await page.getByRole('region', { name: 'Interpretación' }).getByRole('link', { name: VOTE_ITEM.name }).click();
    await expect(page).toHaveURL(itemPath(VOTE_ITEM));
    await expect(page.getByRole('heading', { level: 1, name: VOTE_ITEM.name })).toBeVisible();
  });
}

test('al votar un título y volver, su tarjeta enseña la nota nueva', async ({ page }) => {
  await mockPeople(page);
  await login(page, await registerUser());
  await page.goto('/persona/ana-directora');
  const card = page.getByRole('region', { name: 'Dirección' }).getByRole('listitem');
  await card.getByRole('link', { name: LIST_ITEM.name }).click();

  await actionBar(page).getByRole('button', { name: 'Valorar' }).click();
  const dialog = page.getByRole('dialog', { name: LIST_ITEM.name });
  await dialog.getByRole('slider', { name: 'Tu nota' }).fill('84');
  await dialog.getByRole('button', { name: 'Confirmar 84' }).click();
  await expect(dialog).toBeHidden();

  // Otros tests pueden votar a la vez: se compara con la respuesta y no con un número fijo.
  const refreshed = page.waitForResponse(`${API_URL}/api/people/${PERSON.slug}`);
  await page.goBack();
  const { data } = await (await refreshed).json();
  await expect(card.getByText(`Nota ${Math.round(data.filmography.director[0].rating_avg)} de 100`)).toBeVisible();
});

test('la página de una persona no deja huecos con los datos que faltan', async ({ page }) => {
  await mockPeople(page, {
    ...PERSON,
    photo: null,
    birthday: null,
    place_of_birth: null,
    biography: null,
    attribution: { data_source: TMDB_SOURCE, biography_source: null },
  });
  await page.goto('/persona/ana-directora');

  await expect(page.getByRole('main').getByRole('heading')).toContainText(['Ana Directora', 'Dirección']);
  await expect(page.getByRole('definition')).toHaveCount(0);
  await expect(page.getByRole('region', { name: 'Biografía' })).toHaveCount(0);
  await expect(page.getByRole('main')).not.toContainText('Biografía');
});

test('una persona que no existe muestra la página 404', async ({ page }) => {
  await page.goto('/persona/no-existe');

  await expect(page.getByRole('heading', { level: 1, name: 'No encontramos esta página' })).toBeVisible();
  await expect(page).toHaveTitle('Página no encontrada · Kudos');
});
