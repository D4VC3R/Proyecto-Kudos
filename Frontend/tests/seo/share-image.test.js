import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadImage } from '@napi-rs/canvas';
import { IMAGE_CACHE_CONTROL, createShareImageHandler } from '../../api/_lib/shareImage.js';
import { CACHE_CONTROL_NONE, buildComparisonMeta, buildProfileMeta, renderMetaTags } from '../../api/_lib/seo.js';

const ORIGIN = 'https://kudos.example.test';
const ENV = { VITE_API_URL: 'https://api.example.test/api', VITE_STORAGE_URL: 'https://api.example.test/storage' };
const CODE = 'Abcdefghij0123456789';
const COMPARISON_URL = `/api/share-image?type=comparison&code=${CODE}`;
const PROFILE_URL = '/api/share-image?type=profile&username=ana';
const INVITER = { name: 'ana', avatar: null, rated_count: 12 };
const DNA = {
  categories: [{ category: { id: 'c1', name: 'Películas', slug: 'peliculas' }, titles: 12, percentage: 100 }],
  genres: [{ name: 'Animación', titles: 5, average: 91 }],
  decade: null,
  community: null,
};
const PROFILE = { username: 'ana', name: 'ana', avatar: 'avatars/ana.webp', biography: null, is_public: true, dna: DNA };

/** Pide la imagen con una API falsa que siempre responde lo mismo. */
async function run(url, { status = 200, data = null } = {}) {
  const calls = [];
  const fetchImpl = async (apiUrl) => {
    calls.push(apiUrl);
    return new Response(JSON.stringify({ data }), { status });
  };
  const res = {
    headers: {},
    setHeader(key, value) { this.headers[key.toLowerCase()] = value; },
    end(body) { this.body = body; },
  };
  await createShareImageHandler({ fetchImpl, env: ENV })({ url, headers: {} }, res);
  return { res, calls };
}

test('handler_draws_a_cached_1200x630_png_for_public_dna_and_comparison_links', async () => {
  const cases = [
    { url: PROFILE_URL, data: PROFILE, apiUrl: 'https://api.example.test/api/users/ana' },
    { url: COMPARISON_URL, data: { inviter: INVITER, comparison: null }, apiUrl: `https://api.example.test/api/comparisons/${CODE}` },
  ];

  for (const { url, data, apiUrl } of cases) {
    const { res, calls } = await run(url, { data });

    assert.deepEqual(calls, [apiUrl]);
    assert.equal(res.statusCode, 200, url);
    assert.equal(res.headers['content-type'], 'image/png');
    assert.equal(res.headers['cache-control'], IMAGE_CACHE_CONTROL);
    const { width, height } = await loadImage(res.body);
    assert.deepEqual({ width, height }, { width: 1200, height: 630 });
  }
});

test('handler_returns_404_without_image_for_private_profiles_hidden_dna_and_revoked_links', async () => {
  const cases = [
    [PROFILE_URL, { status: 404 }],
    [PROFILE_URL, { data: { ...PROFILE, is_public: false } }],
    [PROFILE_URL, { data: { ...PROFILE, dna: null } }],
    [COMPARISON_URL, { status: 404 }],
  ];

  for (const [url, response] of cases) {
    const { res } = await run(url, response);

    assert.equal(res.statusCode, 404, url);
    assert.equal(res.headers['cache-control'], CACHE_CONTROL_NONE);
    assert.equal(res.body, undefined);
  }
});

test('handler_returns_404_without_calling_the_api_for_invalid_routes', async () => {
  for (const query of ['', '?type=home', '?type=profile&username=ana-x', '?type=profile', '?type=comparison&code=corto']) {
    const { res, calls } = await run(`/api/share-image${query}`);

    assert.equal(res.statusCode, 404, query);
    assert.equal(calls.length, 0, query);
  }
});

test('handler_returns_an_uncached_503_when_the_api_fails', async () => {
  const { res } = await run(PROFILE_URL, { status: 500 });

  assert.equal(res.statusCode, 503);
  assert.equal(res.headers['cache-control'], CACHE_CONTROL_NONE);
});

test('meta_point_to_the_share_image_and_its_url_changes_with_the_data', () => {
  const profileMeta = (overrides) => buildProfileMeta({ ...PROFILE, ...overrides }, { origin: ORIGIN, env: ENV });
  const comparisonMeta = (overrides) => buildComparisonMeta({ ...INVITER, ...overrides }, { origin: ORIGIN, code: CODE });

  assert.match(profileMeta().image, /^https:\/\/kudos\.example\.test\/api\/share-image\?type=profile&username=ana&v=[0-9a-f]{12}$/);
  assert.match(comparisonMeta().image, new RegExp(`^https://kudos\\.example\\.test/api/share-image\\?type=comparison&code=${CODE}&v=[0-9a-f]{12}$`));
  for (const meta of [profileMeta(), comparisonMeta()]) {
    const tags = renderMetaTags(meta).join('\n');
    assert.match(tags, /property="og:image:width" content="1200"/);
    assert.match(tags, /property="og:image:height" content="630"/);
    assert.match(tags, /name="twitter:card" content="summary_large_image"/);
  }

  assert.equal(profileMeta().image, profileMeta({ biography: 'Otra' }).image);
  assert.notEqual(profileMeta().image, profileMeta({ dna: { ...DNA, genres: [] } }).image);
  assert.notEqual(comparisonMeta().image, comparisonMeta({ rated_count: 13 }).image);
  // Sin el ADN a la vista sigue el avatar.
  assert.equal(profileMeta({ dna: null }).image, 'https://api.example.test/storage/avatars/ana.webp');
});
