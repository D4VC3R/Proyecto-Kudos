import { test } from 'node:test';
import assert from 'node:assert/strict';
import { findLinkedPerson, formatSearchedPerson, getPersonFacts } from '../../src/features/people/people.js';

const PEOPLE = [
  { name: 'Ana', role: 'director', slug: 'ana' },
  { name: 'Luis', role: 'director', slug: null },
  { name: 'Eva', role: 'cast', slug: 'eva' },
];

test('find_linked_person_only_finds_people_with_a_page_in_that_role', () => {
  assert.equal(findLinkedPerson(PEOPLE, 'directors', 'Ana')?.slug, 'ana');
  assert.ok(!findLinkedPerson(PEOPLE, 'directors', 'Luis'));
  assert.ok(!findLinkedPerson(PEOPLE, 'directors', 'Eva'));
  assert.ok(!findLinkedPerson(PEOPLE, 'creators', 'Ana'));
  assert.ok(!findLinkedPerson(PEOPLE, 'genres', 'Ana'));
  assert.ok(!findLinkedPerson(undefined, 'directors', 'Ana'));
});

test('get_person_facts_skips_missing_data', () => {
  assert.deepEqual(
    getPersonFacts({ birthday: '1980-05-02', place_of_birth: 'Madrid, España', deathday: null }).map(({ key, values }) => [key, ...values]),
    [['birthday', '2 de mayo de 1980'], ['place_of_birth', 'Madrid, España']],
  );
  assert.deepEqual(getPersonFacts({ birthday: null, place_of_birth: null, deathday: null }), []);
});

test('format_searched_person_tells_acting_from_making', () => {
  assert.equal(formatSearchedPerson({ name: 'Ana', role: 'cast' }), 'Con Ana');
  assert.equal(formatSearchedPerson({ name: 'Ana', role: 'director' }), 'De Ana');
  assert.equal(formatSearchedPerson({ name: 'Ana', role: 'creator' }), 'De Ana');
});
