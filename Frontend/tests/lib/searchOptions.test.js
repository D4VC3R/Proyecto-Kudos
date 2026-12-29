import { test } from 'node:test';
import assert from 'node:assert/strict';
import { buildSearchOptions } from '../../src/components/layout/search/searchOptions.js';

const ANA = { id: 'p1', name: 'Ana', slug: 'ana', photo: null, roles: ['cast', 'director'] };
const FILMS = { slug: 'peliculas', name: 'Películas' };
const TITLES = [
  { id: 'i1', name: 'Una', category: FILMS, searched_person: { name: 'Ana', role: 'cast' } },
  { id: 'i2', name: 'Anatomía', category: FILMS },
];

test('people_go_before_titles_and_both_count_towards_the_limit', () => {
  const options = buildSearchOptions({ data: TITLES, meta: { people: [ANA] } }, 2);

  assert.deepEqual(options.map(({ url, name, detail }) => [url, name, detail]), [
    ['/persona/ana', 'Ana', 'Interpretación · Dirección'],
    ['/peliculas/item/i1', 'Una', 'Películas · Con Ana'],
  ]);
});

test('works_with_the_previous_api_which_sends_no_people', () => {
  const options = buildSearchOptions({ data: TITLES, meta: {} }, 6);

  assert.deepEqual(options.map(({ name }) => name), ['Una', 'Anatomía']);
  assert.equal(options[1].detail, 'Películas');
});
