import { test } from 'node:test';
import assert from 'node:assert/strict';
import { FIRST_ROW_SIZE, getCardImagePriority } from '../../src/features/items/imagePriority.js';

test('la primera tarjeta de la primera fila va con prioridad alta', () => {
  assert.equal(getCardImagePriority(0, true), 'high');
});

test('el resto de la primera fila se descarga sin esperar', () => {
  for (let index = 1; index < FIRST_ROW_SIZE; index += 1) {
    assert.equal(getCardImagePriority(index, true), 'eager');
  }
});

test('lo que queda fuera de la primera fila sigue siendo diferido', () => {
  assert.equal(getCardImagePriority(FIRST_ROW_SIZE, true), 'lazy');
  assert.equal(getCardImagePriority(20, true), 'lazy');
});

test('en las filas que no son la primera, todas son diferidas', () => {
  assert.equal(getCardImagePriority(0, false), 'lazy');
  assert.equal(getCardImagePriority(3, false), 'lazy');
  assert.equal(getCardImagePriority(0), 'lazy');
});
