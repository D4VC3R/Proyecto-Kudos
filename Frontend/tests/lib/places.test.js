import { test } from 'node:test';
import assert from 'node:assert/strict';
import { findCountryPlace, getPlaceCoordinates, getPlaceMapZoom } from '../../src/features/items/places.js';

test('getPlaceCoordinates convierte las coordenadas a número', () => {
  assert.deepEqual(getPlaceCoordinates({ coordinates: { lat: 40.4, lng: '-3.7' } }), { lat: 40.4, lng: -3.7 });
});

test('getPlaceCoordinates rechaza una latitud fuera de rango', () => {
  assert.equal(getPlaceCoordinates({ coordinates: { lat: 91, lng: 0 } }), null);
});

test('getPlaceCoordinates devuelve null sin coordenadas', () => {
  assert.equal(getPlaceCoordinates({}), null);
});

test('getPlaceCoordinates rechaza un array', () => {
  assert.equal(getPlaceCoordinates({ coordinates: [40.4, -3.7] }), null);
});

test('getPlaceCoordinates rechaza una latitud vacía', () => {
  assert.equal(getPlaceCoordinates({ coordinates: { lat: '', lng: 0 } }), null);
});

test('getPlaceMapZoom enseña un país entero', () => {
  assert.equal(getPlaceMapZoom({ kind: 'país' }), 5);
});

test('getPlaceMapZoom se acerca en una ciudad o sin kind', () => {
  assert.equal(getPlaceMapZoom({ kind: 'ciudad' }), 11);
  assert.equal(getPlaceMapZoom({}), 11);
});

test('findCountryPlace solo encuentra los países de producción que tienen destino', () => {
  const places = [{ country: 'Japón', id: '1', category: { slug: 'destinos' } }];
  assert.equal(findCountryPlace(places, 'countries', 'Japón')?.id, '1');
  assert.ok(!findCountryPlace(places, 'countries', 'Italia'));
  assert.ok(!findCountryPlace(places, 'place_of_birth', 'Japón'));
  assert.ok(!findCountryPlace(undefined, 'countries', 'Japón'));
});
