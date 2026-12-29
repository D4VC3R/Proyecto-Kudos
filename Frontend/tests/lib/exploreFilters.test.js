import { test } from 'node:test';
import assert from 'node:assert/strict';
import { buildExplorePath } from '../../src/features/items/attributes.js';
import {
  applyChanges, clearFilters, getChips, getFilterOptions, getFilters, getSorts, MY_PLATFORMS, readActive, readSort, toApiParams, UNRATED,
} from '../../src/features/categories/exploreFilters.js';

const SCHEMA = [
  { key: 'year', label: 'Año', type: 'integer', filterable: true },
  { key: 'genres', label: 'Géneros', type: 'tags', filterable: true },
  { key: 'runtime', label: 'Duración', type: 'minutes', filterable: true },
  { key: 'population', label: 'Población', type: 'integer', filterable: true },
  { key: 'director', label: 'Director', type: 'string', filterable: false },
];
const PLACE_SCHEMA = [{ key: 'region', label: 'Región', type: 'string', filterable: true }];
const FILTERS = [UNRATED, MY_PLATFORMS, ...getFilters(SCHEMA)];

const read = (query) => readActive(FILTERS, new URLSearchParams(query));

test('los filtros salen del esquema, en su orden, y la nota mínima está siempre', () => {
  assert.deepEqual(getFilters(SCHEMA).map(({ key, type }) => [key, type]), [
    ['year', 'range'], ['genres', 'options'], ['runtime', 'range'], ['min_score', 'score'],
  ]);
  assert.deepEqual(getFilters(undefined).map(({ key }) => key), ['min_score']);
});

test('los órdenes de estreno solo están donde se puede filtrar por año', () => {
  const labels = (schema) => getSorts(schema).map(({ label }) => label);
  assert.deepEqual(labels(SCHEMA), [
    'Mejor valorados', 'Más populares', 'Más votados', 'Estreno más reciente', 'Estreno más antiguo', 'Recién añadidos', 'A–Z',
  ]);
  assert.deepEqual(labels(PLACE_SCHEMA), ['Mejor valorados', 'Más populares', 'Más votados', 'Recién añadidos', 'A–Z']);
});

test('un orden desconocido, o que la categoría no tiene, es el de por defecto', () => {
  const sortOf = (schema, query) => readSort(getSorts(schema), new URLSearchParams(query)).label;
  assert.equal(sortOf(SCHEMA, 'sort=oldest'), 'Estreno más antiguo');
  assert.equal(sortOf(PLACE_SCHEMA, 'sort=oldest'), 'Mejor valorados');
  assert.equal(sortOf(SCHEMA, 'sort=xxx'), 'Mejor valorados');
  assert.equal(sortOf(SCHEMA, ''), 'Mejor valorados');
});

test('con texto, el orden por defecto es la exactitud y no se le pide otro a la API', () => {
  const sortOf = (isSearching, query) => readSort(getSorts(SCHEMA, isSearching), new URLSearchParams(query));
  assert.deepEqual(sortOf(true, ''), { value: '', label: 'Más parecidos' });
  assert.equal(sortOf(true, 'sort=rated').sort_by, 'vote_avg');
  assert.equal(sortOf(true, 'sort=oldest').label, 'Estreno más antiguo');
  assert.equal(sortOf(false, 'sort=rated').label, 'Mejor valorados');
});

test('readActive lee cada filtro de la URL e ignora los demás parámetros', () => {
  assert.deepEqual(
    read('genres=Drama&genres=Terror&year_from=1990&runtime_max=120&min_score=70&unrated=1&my_platforms=1&director=Ana&utm_source=x'),
    { genres: ['Drama', 'Terror'], year_from: 1990, runtime_max: 120, min_score: 70, unrated: 1, my_platforms: 1 },
  );
});

test('readActive ignora los valores que la API rechazaría', () => {
  assert.deepEqual(read('genres=%20&year_from=19&year_to=dos&runtime_min=-5&min_score=101&unrated=si'), {});
  assert.deepEqual(read(`genres=${'a'.repeat(256)}&genres=%00&genres=a%00b&genres=Drama&genres=Drama`), { genres: ['Drama'] });
  assert.equal(read(Array.from({ length: 25 }, (_, i) => `genres=${i}`).join('&')).genres.length, 20);
});

test('readActive da la vuelta a un rango al revés', () => {
  assert.deepEqual(read('year_from=2000&year_to=1990'), { year_from: 1990, year_to: 2000 });
});

test('un enlace de una ficha pone su filtro, con el valor codificado', () => {
  const path = buildExplorePath('videojuegos', 'genres', 'Rol & acción');
  assert.equal(path, '/videojuegos/explore?genres=Rol+%26+acci%C3%B3n');
  assert.deepEqual(read(path.split('?')[1]), { genres: ['Rol & acción'] });
});

test('applyChanges cambia unos parámetros y conserva el resto', () => {
  const params = new URLSearchParams('genres=Drama&year_from=1990&utm_source=x');
  assert.equal(applyChanges(params, { genres: ['Drama', 'Terror'], year_from: undefined }).toString(), 'utm_source=x&genres=Drama&genres=Terror');
});

test('clearFilters quita los filtros y deja el orden, la búsqueda y lo demás', () => {
  const params = new URLSearchParams('sort=name&search=ana&genres=Drama&year_to=1990&min_score=70&unrated=1&utm_source=x');
  assert.equal(applyChanges(params, clearFilters(FILTERS)).toString(), 'sort=name&search=ana&utm_source=x');
});

test('getChips da una ficha por valor, y cada una se quita sola', () => {
  const params = new URLSearchParams('genres=Drama&genres=Terror&year_from=1990&year_to=1999&runtime_max=120&min_score=70&unrated=1');
  const chips = getChips(FILTERS, readActive(FILTERS, params));
  assert.deepEqual(chips.map(({ label }) => label), [
    'Sin valorar', 'Año: 1990 – 1999', 'Drama', 'Terror', 'Duración: hasta 2 h', 'Nota mínima: 70',
  ]);

  const without = (label) => applyChanges(params, chips.find((chip) => chip.label === label).changes);
  assert.deepEqual(without('Drama').getAll('genres'), ['Terror']);
  assert.equal(without('Año: 1990 – 1999').toString(), 'genres=Drama&genres=Terror&runtime_max=120&min_score=70&unrated=1');
});

test('toApiParams agrupa los atributos y no manda «En mis plataformas», que necesita las del perfil', () => {
  assert.deepEqual(toApiParams(FILTERS, read('genres=Drama&year_from=1990&unrated=1&my_platforms=1')), {
    filters: { genres: ['Drama'] }, year_from: 1990, unrated: 1,
  });
  assert.deepEqual(toApiParams(FILTERS, {}), {});
});

test('getFilterOptions añade los valores activos que la API no devuelve', () => {
  const values = [{ value: 'Drama', items_count: 2 }];
  assert.deepEqual(getFilterOptions(values, ['Wéstern', 'Drama']), [{ value: 'Wéstern' }, { value: 'Drama', count: 2 }]);
});
