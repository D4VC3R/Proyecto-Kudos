import { test } from 'node:test';
import assert from 'node:assert/strict';
import { ROBOTS_NOINDEX, buildPersonMeta, parseRoute } from '../../api/_lib/seo.js';
import { SITE_DESCRIPTION } from '../../src/lib/site.js';
import { ORIGIN, mockFetch, runMeta } from './support.js';

const PHOTO = 'https://image.tmdb.org/t/p/h632/ana.jpg';
const personUrl = '/api/meta?type=person&slug=ana-actriz';

const makePerson = (overrides = {}) => ({
  slug: 'ana-actriz',
  name: 'Ana Actriz',
  photo: { thumb: 'https://image.tmdb.org/t/p/w185/ana.jpg', large: PHOTO },
  birthday: '1980-05-02',
  deathday: null,
  place_of_birth: 'Madrid, España',
  biography: 'Actriz de cine y teatro.',
  ...overrides,
});

test('parse_route_detects_people_from_the_path', () => {
  assert.deepEqual(parseRoute({ url: '/persona/ana-actriz' }), { type: 'person', slug: 'ana-actriz' });
});

test('build_person_meta_describes_the_person', () => {
  const meta = buildPersonMeta(makePerson(), { origin: ORIGIN });

  assert.equal(meta.title, 'Ana Actriz · Kudos');
  assert.equal(meta.description, 'Actriz de cine y teatro.');
  assert.equal(meta.image, PHOTO);
  assert.equal(meta.robots, null);
  assert.deepEqual(meta.jsonLd, {
    '@context': 'https://schema.org',
    '@type': 'Person',
    name: 'Ana Actriz',
    url: `${ORIGIN}/persona/ana-actriz`,
    description: 'Actriz de cine y teatro.',
    image: PHOTO,
    birthDate: '1980-05-02',
    birthPlace: { '@type': 'Place', name: 'Madrid, España' },
  });
});

test('build_person_meta_without_biography_or_photo_is_noindex_with_the_site_image', () => {
  const person = makePerson({ biography: null, photo: null, birthday: null, place_of_birth: null });
  const meta = buildPersonMeta(person, { origin: ORIGIN });

  assert.equal(meta.robots, ROBOTS_NOINDEX);
  assert.match(meta.description, /Ana Actriz/);
  assert.equal(meta.image, `${ORIGIN}/og.png`);
  assert.deepEqual(Object.keys(meta.jsonLd), ['@context', '@type', 'name', 'url']);
});

test('handler_returns_person_meta', async () => {
  const fetchImpl = mockFetch({ '/people/ana-actriz': { data: makePerson() } });
  const res = await runMeta(fetchImpl, personUrl);

  assert.equal(res.statusCode, 200);
  assert.ok(res.body.includes('<title>Ana Actriz · Kudos</title>'));
  assert.ok(res.body.includes(`<link rel="canonical" href="${ORIGIN}/persona/ana-actriz">`));
});

test('handler_returns_404_for_a_missing_person_and_generic_meta_when_the_api_fails', async () => {
  const missing = await runMeta(mockFetch(), personUrl);
  assert.equal(missing.statusCode, 404);

  const invalidFetch = mockFetch();
  assert.equal((await runMeta(invalidFetch, '/api/meta?type=person&slug=..%2Fx')).statusCode, 404);
  assert.equal(invalidFetch.apiCalls().length, 0);

  const failed = await runMeta(mockFetch({ '/people/ana-actriz': { status: 500 } }), personUrl);
  assert.equal(failed.statusCode, 200);
  assert.ok(failed.body.includes(SITE_DESCRIPTION));
});
