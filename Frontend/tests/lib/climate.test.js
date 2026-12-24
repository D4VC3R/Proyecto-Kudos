import { test } from 'node:test';
import assert from 'node:assert/strict';
import { getClimateChart } from '../../src/features/items/climate.js';

const YEAR = Array(12).fill(10);
const withJanuary = (value) => [value, ...YEAR.slice(1)];
const january = (climate) => getClimateChart({ temperatures: YEAR, precipitation: YEAR, ...climate }).months[0];

test('getClimateChart pinta un mes bajo cero por debajo de la línea de los 0 °C, sin salirse de su franja', () => {
  const { zeroY, months } = getClimateChart({ temperatures: withJanuary(-30), precipitation: YEAR });

  assert.equal(zeroY, 84);
  assert.equal(months[0].temperatureY, 124);
  assert.ok(months[1].temperatureY < zeroY);
});

test('getClimateChart apoya la franja en los 0 °C si ningún mes baja de ahí', () => {
  assert.equal(getClimateChart({ temperatures: YEAR, precipitation: YEAR }).zeroY, 124);
});

test('getClimateChart deja sin barra un mes sin lluvia, también si no llueve en todo el año', () => {
  assert.equal(january({ precipitation: withJanuary(0) }).rainHeight, 0);
  assert.equal(january({ precipitation: Array(12).fill(0) }).rainHeight, 0);
});

test('getClimateChart no llena la franja con la poca lluvia de un desierto', () => {
  assert.equal(january({ precipitation: Array(12).fill(1) }).rainHeight, 0.8);
});

test('getClimateChart ajusta la escala al mes más lluvioso', () => {
  assert.equal(january({ precipitation: withJanuary(400) }).rainHeight, 80);
});
