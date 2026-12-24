import { test } from 'node:test';
import assert from 'node:assert/strict';
import { getTrailerLanguage } from '../../src/features/items/trailer.js';

test('getTrailerLanguage da el nombre del idioma, también el del código propio de TMDB para el cantonés', () => {
  assert.equal(getTrailerLanguage({ language: 'en' }), 'inglés');
  assert.equal(getTrailerLanguage({ language: 'cn' }), 'cantonés');
});

test('getTrailerLanguage no dice nada si el tráiler está en español o no se sabe el idioma', () => {
  assert.equal(getTrailerLanguage({ language: 'es' }), null);
  assert.equal(getTrailerLanguage({ language: null }), null);
});
