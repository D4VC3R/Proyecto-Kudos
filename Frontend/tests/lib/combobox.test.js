import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  areOptionsCurrent,
  getActiveOption,
  getNextActiveIndex,
  getOptionId,
  getSearchStatusMessage,
} from '../../src/components/layout/search/combobox.js';

test('↓ desde ninguna opción va a la primera', () => {
  assert.equal(getNextActiveIndex('ArrowDown', -1, 3), 0);
});

test('↑ desde ninguna opción va a la última', () => {
  assert.equal(getNextActiveIndex('ArrowUp', -1, 3), 2);
});

test('↓ en la última da la vuelta a la primera', () => {
  assert.equal(getNextActiveIndex('ArrowDown', 2, 3), 0);
});

test('↑ en la primera da la vuelta a la última', () => {
  assert.equal(getNextActiveIndex('ArrowUp', 0, 3), 2);
});

test('otra tecla conserva el índice actual', () => {
  assert.equal(getNextActiveIndex('Enter', 1, 3), 1);
});

test('un índice fuera de rango cuenta como ninguna opción', () => {
  assert.equal(getNextActiveIndex('Enter', 5, 3), -1);
});

test('sin opciones no hay ninguna activa', () => {
  assert.equal(getNextActiveIndex('ArrowDown', 0, 0), -1);
});

test('getActiveOption devuelve la opción del índice', () => {
  assert.equal(getActiveOption(['a', 'b'], 1), 'b');
});

test('getActiveOption devuelve null con índice -1, fuera de rango o sin array', () => {
  assert.equal(getActiveOption(['a', 'b'], -1), null);
  assert.equal(getActiveOption(['a', 'b'], 2), null);
  assert.equal(getActiveOption(undefined, 0), null);
});

test('getOptionId compone el id de la opción', () => {
  assert.equal(getOptionId('lb', 2), 'lb-option-2');
});

test('areOptionsCurrent es true si no carga y los términos coinciden', () => {
  assert.equal(areOptionsCurrent({ isFetching: false, inputTerm: 'ab', resultsTerm: 'ab' }), true);
});

test('areOptionsCurrent es false mientras carga', () => {
  assert.equal(areOptionsCurrent({ isFetching: true, inputTerm: 'ab', resultsTerm: 'ab' }), false);
});

test('areOptionsCurrent es false sin término de resultados', () => {
  assert.equal(areOptionsCurrent({ isFetching: false, inputTerm: 'ab', resultsTerm: undefined }), false);
});

test('areOptionsCurrent es false con términos distintos', () => {
  assert.equal(areOptionsCurrent({ isFetching: false, inputTerm: 'abc', resultsTerm: 'ab' }), false);
});

test('el mensaje de estado está vacío con el desplegable cerrado', () => {
  assert.equal(getSearchStatusMessage({ isOpen: false, isFetching: true, isError: false, resultCount: 3 }), '');
});

test('el mensaje de estado avisa de que busca', () => {
  assert.equal(getSearchStatusMessage({ isOpen: true, isFetching: true, isError: false, resultCount: 0 }), 'Buscando…');
});

test('el mensaje de estado avisa del error', () => {
  assert.equal(
    getSearchStatusMessage({ isOpen: true, isFetching: false, isError: true, resultCount: 0 }),
    'No se ha podido buscar. Inténtalo de nuevo.',
  );
});

test('el mensaje de estado avisa de que no hay resultados', () => {
  assert.equal(getSearchStatusMessage({ isOpen: true, isFetching: false, isError: false, resultCount: 0 }), 'Sin resultados');
});

test('el mensaje de estado usa el singular con un resultado', () => {
  assert.equal(getSearchStatusMessage({ isOpen: true, isFetching: false, isError: false, resultCount: 1 }), '1 resultado');
});

test('el mensaje de estado usa el plural con varios resultados', () => {
  assert.equal(getSearchStatusMessage({ isOpen: true, isFetching: false, isError: false, resultCount: 3 }), '3 resultados');
});
