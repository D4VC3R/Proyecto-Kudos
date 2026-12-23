import { test } from 'node:test';
import assert from 'node:assert/strict';
import { buildComparisonPath, getComparisonCode } from '../../src/features/comparison/comparison.js';

const CODE = 'Ab3dEf6hIj9kLm2nOp5q';

test('getComparisonCode saca el código de la página de origen', () => {
  assert.equal(getComparisonCode({ pathname: buildComparisonPath(CODE) }), CODE);
  assert.equal(getComparisonCode({ pathname: `/comparar/${CODE}/` }), CODE);
});

test('getComparisonCode devuelve null si no se viene de un enlace de comparación', () => {
  assert.equal(getComparisonCode(undefined), null);
  assert.equal(getComparisonCode({ pathname: '/ranking' }), null);
});

test('getComparisonCode descarta un código que la API rechazaría', () => {
  assert.equal(getComparisonCode({ pathname: '/comparar/no-vale' }), null);
});
