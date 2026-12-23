import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fitText } from '../../src/lib/share/shareImage.js';
import { buildComparisonContent, buildDnaContent, buildInvitationContent } from '../../src/lib/share/shareImageContent.js';

const MOVIES = { id: 'c1', name: 'Películas', slug: 'peliculas' };
const PLACES = { id: 'c2', name: 'Destinos', slug: 'destinos' };

// Contexto falso: cada letra mide la mitad del tamaño de la fuente.
const makeContext = () => ({
  font: '',
  measureText(text) { return { width: [...text].length * Number(this.font.match(/(\d+)px/)[1]) * 0.5 }; },
});

test('la imagen del ADN no lleva notas y omite los apartados sin datos', () => {
  const dna = {
    categories: [{ category: MOVIES, titles: 12, percentage: 100 }],
    genres: [{ name: 'Drama', titles: 5, average: 91 }, { name: 'Animación', titles: 3, average: 87 }],
    decade: { year: 1990, titles: 4, average: 93 },
    community: { average: 71, community_average: 65, titles: 9, verdict: 'more_generous' },
  };
  const content = buildDnaContent('ana', dna);

  assert.equal(content.title, 'ana');
  assert.deepEqual(content.bars.items, [{ label: 'Películas', percentage: 100 }]);
  assert.deepEqual(content.facts.map(({ value }) => value), ['Drama, Animación', 'Años 90', 'Puntúa más alto que la comunidad']);
  assert.doesNotMatch(JSON.stringify(content), /91|87|93|71|65/);

  assert.deepEqual(buildDnaContent('ana', { ...dna, genres: [], decade: null, community: null }).facts, []);
});

test('la invitación dice quién invita, pero no la afinidad', () => {
  const content = buildInvitationContent({ name: 'ana', avatar: 'a.webp', rated_count: 12, percentage: 84 });

  assert.equal(content.title, '¿Cuánto nos parecemos?');
  assert.deepEqual(content.facts.map(({ value }) => value), ['ana', '12 títulos']);
  assert.doesNotMatch(JSON.stringify(content), /84|%|a\.webp/);
});

test('la comparación lleva la afinidad y solo las categorías que la tienen', () => {
  const comparison = {
    percentage: 84,
    common: 9,
    categories: [
      { category: MOVIES, percentage: 90, common: 8, missing: 0 },
      { category: PLACES, percentage: null, common: 1, missing: 4 },
    ],
  };
  const content = buildComparisonContent(['luis', 'ana'], comparison);

  assert.equal(content.title, 'luis y ana');
  assert.equal(buildComparisonContent(['luis', 'irene'], comparison).title, 'luis e irene');
  assert.equal(content.stamp, '84 %');
  assert.deepEqual(content.bars.items, [{ label: 'Películas', percentage: 90 }]);
  assert.equal(buildComparisonContent(['luis', 'ana'], { ...comparison, categories: [] }).bars, null);
});

test('un texto largo se reduce, se parte en líneas y, si no cabe, se recorta', () => {
  const fit = { font: 'serif', size: 40, minSize: 20, maxWidth: 200 };

  assert.deepEqual(fitText(makeContext(), 'Drama', fit), { fontSize: 40, lines: ['Drama'] });
  assert.deepEqual(fitText(makeContext(), 'Años noventa y ocho', { ...fit, maxLines: 2 }), { fontSize: 33, lines: ['Años noventa', 'y ocho'] });
  assert.deepEqual(fitText(makeContext(), 'n'.repeat(30), { ...fit, maxLines: 2 }), { fontSize: 20, lines: [`${'n'.repeat(19)}…`] });
  assert.deepEqual(fitText(makeContext(), 'Ciencia ficción, Documental, Animación', { ...fit, maxLines: 1 }).lines, ['Ciencia ficción, Do…']);
});
