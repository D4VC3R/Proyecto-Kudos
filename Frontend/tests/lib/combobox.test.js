import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  areOptionsCurrent,
  getActiveOption,
  getNextActiveIndex,
  getOptionId,
  getSearchStatusMessage,
} from '../../src/components/layout/search/combobox.js';

for (const [name, key, index, length, expected] of [
  ['↓ desde ninguna opción va a la primera', 'ArrowDown', -1, 3, 0],
  ['↑ desde ninguna opción va a la última', 'ArrowUp', -1, 3, 2],
  ['↓ en la última da la vuelta a la primera', 'ArrowDown', 2, 3, 0],
  ['↑ en la primera da la vuelta a la última', 'ArrowUp', 0, 3, 2],
  ['otra tecla conserva el índice actual', 'Enter', 1, 3, 1],
  ['un índice fuera de rango cuenta como ninguna opción', 'Enter', 5, 3, -1],
  ['sin opciones no hay ninguna activa', 'ArrowDown', 0, 0, -1],
]) {
  test(name, () => assert.equal(getNextActiveIndex(key, index, length), expected));
}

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

for (const [name, state, expected] of [
  ['está vacío con el desplegable cerrado', { isOpen: false, isFetching: true, resultCount: 3 }, ''],
  ['avisa de que busca', { isFetching: true }, 'Buscando…'],
  ['avisa del error', { isError: true }, 'No se ha podido buscar. Inténtalo de nuevo.'],
  ['avisa de que no hay resultados', {}, 'Sin resultados'],
  ['usa el singular con un resultado', { resultCount: 1 }, '1 resultado'],
  ['usa el plural con varios resultados', { resultCount: 3 }, '3 resultados'],
]) {
  test(`el mensaje de estado ${name}`, () => {
    assert.equal(getSearchStatusMessage({ isOpen: true, isFetching: false, isError: false, resultCount: 0, ...state }), expected);
  });
}
