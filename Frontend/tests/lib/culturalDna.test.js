import { test } from 'node:test';
import assert from 'node:assert/strict';
import { formatDecade, getVerdictText } from '../../src/lib/share/culturalDna.js';
import { formatTitles } from '../../src/lib/text.js';

test('la década se abrevia solo cuando no es ambigua', () => {
  assert.equal(formatDecade(1990), 'Años 90');
  assert.equal(formatDecade(1920), 'Años 20');
  assert.equal(formatDecade(1910), 'Años 1910');
  assert.equal(formatDecade(2020), 'Años 2020');
});

test('los títulos van en singular o en plural', () => {
  assert.equal(formatTitles(1), '1 título');
  assert.equal(formatTitles(8), '8 títulos');
});

test('la comparación con la comunidad habla de ti o del dueño del perfil', () => {
  assert.equal(getVerdictText('stricter', true), 'Eres más exigente que la comunidad');
  assert.equal(getVerdictText('stricter', false), 'Es más exigente que la comunidad');
});
