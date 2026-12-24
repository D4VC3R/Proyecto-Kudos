import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  buildExplorePath,
  formatAttributeDate,
  formatMinutes,
  formatPopulation,
  getActiveFilters,
  getAttributeEntries,
  getFilterableAttributes,
  getFilterOptions,
  joinRegionWithCountry,
} from '../../src/features/items/attributes.js';

test('formatMinutes separa horas y minutos', () => {
  assert.equal(formatMinutes(136), '2 h 16 min');
});

test('formatMinutes muestra solo minutos por debajo de una hora', () => {
  assert.equal(formatMinutes(45), '45 min');
});

test('formatMinutes muestra solo horas si no sobran minutos', () => {
  assert.equal(formatMinutes(120), '2 h');
});

test('formatMinutes acepta un número en texto', () => {
  assert.equal(formatMinutes('90'), '1 h 30 min');
});

test('formatMinutes devuelve null con valores no válidos', () => {
  assert.equal(formatMinutes(0), null);
  assert.equal(formatMinutes(-5), null);
  assert.equal(formatMinutes('abc'), null);
  assert.equal(formatMinutes(null), null);
});

test('formatAttributeDate escribe la fecha en español', () => {
  assert.equal(formatAttributeDate('2024-03-14'), '14 de marzo de 2024');
});

test('formatAttributeDate devuelve null con fechas no válidas', () => {
  assert.equal(formatAttributeDate('x'), null);
  assert.equal(formatAttributeDate(''), null);
});

test('formatPopulation añade el separador de miles', () => {
  assert.equal(formatPopulation(3305408), '3.305.408');
});

test('formatPopulation no agrupa los números de cuatro cifras', () => {
  assert.equal(formatPopulation(1234), '1234');
});

test('formatPopulation devuelve null con un número negativo', () => {
  assert.equal(formatPopulation(-1), null);
});

const SCHEMA = [
  { key: 'director', label: 'Director', type: 'string', show_in_card: true },
  { key: 'duration', label: 'Duración', type: 'minutes', show_in_card: false },
  { key: 'site', label: 'Web', type: 'url', show_in_card: true },
  { key: 'location', label: 'Ubicación', type: 'coordinates', show_in_card: true },
];

test('getAttributeEntries respeta el orden del esquema', () => {
  const entries = getAttributeEntries(SCHEMA, { duration: 90, director: 'Ana' });
  assert.deepEqual(entries.map((entry) => entry.key), ['director', 'duration']);
  assert.deepEqual(entries[1], { key: 'duration', label: 'Duración', type: 'minutes', values: ['1 h 30 min'] });
});

test('getAttributeEntries se salta las claves ausentes', () => {
  assert.deepEqual(getAttributeEntries(SCHEMA, { director: 'Ana' }).map((entry) => entry.key), ['director']);
});

test('getAttributeEntries se salta los tipos url y coordinates', () => {
  const attributes = { site: 'https://x.test', location: { lat: 1, lng: 2 } };
  assert.deepEqual(getAttributeEntries(SCHEMA, attributes), []);
});

test('getAttributeEntries se salta los valores vacíos', () => {
  assert.deepEqual(getAttributeEntries(SCHEMA, { director: '   ', duration: 0 }), []);
});

test('getAttributeEntries usa la clave si la etiqueta está vacía', () => {
  const entries = getAttributeEntries([{ key: 'director', label: '  ', type: 'string' }], { director: 'Ana' });
  assert.equal(entries[0].label, 'director');
});

test('getAttributeEntries con cardOnly filtra por show_in_card', () => {
  const entries = getAttributeEntries(SCHEMA, { director: 'Ana', duration: 90 }, { cardOnly: true });
  assert.deepEqual(entries.map((entry) => entry.key), ['director']);
});

test('getAttributeEntries da separador de miles a population', () => {
  const entries = getAttributeEntries([{ key: 'population', label: 'Población', type: 'integer' }], { population: 3305408 });
  assert.deepEqual(entries[0].values, ['3.305.408']);
});

test('getAttributeEntries pone la unidad a la superficie y a la altitud, también si es 0 o negativa', () => {
  const schema = [{ key: 'area', label: 'Superficie', type: 'number' }, { key: 'elevation', label: 'Altitud', type: 'integer' }];
  const valuesOf = (attributes) => getAttributeEntries(schema, attributes).map((entry) => entry.values[0]);
  assert.deepEqual(valuesOf({ area: 357587.77, elevation: 0 }), ['357.587,77\u00a0km²', '0\u00a0m']);
  assert.deepEqual(valuesOf({ elevation: -28 }), ['-28\u00a0m']);
});

test('getAttributeEntries quita las cadenas vacías de las etiquetas', () => {
  const entries = getAttributeEntries([{ key: 'genres', label: 'Géneros', type: 'tags' }], { genres: ['drama', '', '  ', 'cine'] });
  assert.deepEqual(entries[0].values, ['drama', 'cine']);
});

test('getAttributeEntries devuelve una lista vacía con un esquema o atributos no válidos', () => {
  assert.deepEqual(getAttributeEntries(null, { director: 'Ana' }), []);
  assert.deepEqual(getAttributeEntries(SCHEMA, ['Ana']), []);
});

test('joinRegionWithCountry une la región con el país y quita la región', () => {
  const entries = [
    { key: 'region', label: 'Fujian', type: 'string', values: ['Fujian'] },
    { key: 'country', label: 'China', type: 'string', values: ['China'] },
  ];
  assert.deepEqual(joinRegionWithCountry(entries), [
    { key: 'country', label: 'Fujian, China', type: 'string', values: ['Fujian, China'] },
  ]);
});

test('joinRegionWithCountry devuelve las mismas entradas sin país', () => {
  const entries = [{ key: 'region', label: 'Fujian', type: 'string', values: ['Fujian'] }];
  assert.equal(joinRegionWithCountry(entries), entries);
});

const FILTER_SCHEMA = [
  { key: 'year', label: 'Año', type: 'integer', filterable: true },
  { key: 'genres', label: 'Géneros', type: 'tags', filterable: true },
  { key: 'country', label: 'País', type: 'string', filterable: true },
  { key: 'region', label: 'Región', type: 'string', filterable: false },
];

test('getFilterableAttributes solo deja los filtrables de tipo tags o string', () => {
  assert.deepEqual(getFilterableAttributes(FILTER_SCHEMA).map((field) => field.key), ['genres', 'country']);
  assert.deepEqual(getFilterableAttributes([null, { label: 'Sin clave', type: 'tags', filterable: true }]), []);
  assert.deepEqual(getFilterableAttributes(undefined), []);
});

test('getActiveFilters lee de la URL solo los atributos filtrables con valor', () => {
  const params = new URLSearchParams('genres=Ciencia+ficci%C3%B3n&country=%20&year=1999&region=Fujian&utm_source=x');
  assert.deepEqual(getActiveFilters(FILTER_SCHEMA, params), { genres: 'Ciencia ficción' });
  assert.deepEqual(getActiveFilters(undefined, params), {});
});

test('getFilterOptions pone el número de fichas de cada valor', () => {
  const values = [{ value: 'Drama', items_count: 12345 }, { value: 'Terror', items_count: 3 }];
  assert.deepEqual(getFilterOptions(values, 'Terror'), [
    { value: 'Drama', label: 'Drama (12.345)' },
    { value: 'Terror', label: 'Terror (3)' },
  ]);
});

test('getFilterOptions añade el valor activo si la API no lo devuelve', () => {
  const active = { value: 'Wéstern', label: 'Wéstern' };
  assert.deepEqual(getFilterOptions([{ value: 'Drama', items_count: 2 }], 'Wéstern'), [active, { value: 'Drama', label: 'Drama (2)' }]);
  assert.deepEqual(getFilterOptions(undefined, 'Wéstern'), [active]);
  assert.deepEqual(getFilterOptions(undefined, undefined), []);
});

test('buildExplorePath codifica el valor y getActiveFilters lo recupera', () => {
  const path = buildExplorePath('videojuegos', 'genres', 'Rol & acción');
  assert.equal(path, '/videojuegos/explore?genres=Rol+%26+acci%C3%B3n');
  assert.deepEqual(getActiveFilters(FILTER_SCHEMA, new URLSearchParams(path.split('?')[1])), { genres: 'Rol & acción' });
});
