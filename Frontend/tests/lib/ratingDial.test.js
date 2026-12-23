import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  angleToRating, dragToRating, getRatingWord, getRatingZone, pointToAngle, ratingToAngle, typeDigit,
} from '../../src/features/votes/ratingDial.js';

test('pointToAngle mide desde arriba y en el sentido de las agujas del reloj', () => {
  assert.equal(pointToAngle(0, -10), 0);
  assert.equal(pointToAngle(10, 0), 90);
  assert.equal(pointToAngle(0, 10), 180);
  assert.equal(pointToAngle(-10, 0), 270);
});

test('cada nota vuelve a salir de su ángulo, y el 50 queda abajo', () => {
  for (let rating = 0; rating <= 100; rating += 1) assert.equal(angleToRating(ratingToAngle(rating)), rating);
  assert.equal(ratingToAngle(50), 180);
});

test('en el hueco de arriba, la nota es la del extremo más cercano', () => {
  assert.equal(angleToRating(0), 0);
  assert.equal(angleToRating(5), 0);
  assert.equal(angleToRating(355), 100);
  assert.equal(angleToRating(359.9), 100);
});

test('al arrastrar, la nota no salta entre el 100 y el 0', () => {
  assert.equal(dragToRating(ratingToAngle(3), 98), 100);
  assert.equal(dragToRating(ratingToAngle(20), 100), 100);
  assert.equal(dragToRating(ratingToAngle(97), 2), 0);
  assert.equal(dragToRating(ratingToAngle(80), 0), 0);
});

test('al arrastrar sin cruzar el hueco, la nota sigue al dedo', () => {
  assert.equal(dragToRating(ratingToAngle(60), 40), 60);
  assert.equal(dragToRating(ratingToAngle(95), 100), 95);
  assert.equal(dragToRating(ratingToAngle(0), 50), 0);
  assert.equal(dragToRating(ratingToAngle(100), 50), 100);
});

test('typeDigit junta las cifras y empieza otra nota al pasar de 100', () => {
  assert.equal(typeDigit(null, 8), 8);
  assert.equal(typeDigit(8, 4), 84);
  assert.equal(typeDigit(10, 0), 100);
  assert.equal(typeDigit(84, 7), 7);
  assert.equal(typeDigit(null, 0), 0);
});

test('la palabra y la zona cambian justo en sus límites', () => {
  const words = { 0: 'No me gustó', 29: 'No me gustó', 30: 'Flojo', 49: 'Flojo', 50: 'Bien', 69: 'Bien', 70: 'Muy bien', 89: 'Muy bien', 90: 'Me encantó', 100: 'Me encantó' };
  for (const [rating, word] of Object.entries(words)) assert.equal(getRatingWord(Number(rating)), word);

  const zones = { 0: 0, 49: 0, 50: 50, 79: 50, 80: 80, 100: 80 };
  for (const [rating, from] of Object.entries(zones)) assert.equal(getRatingZone(Number(rating)).from, from);
});
