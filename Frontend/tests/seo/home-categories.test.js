import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  CACHE_CONTROL_NONE,
  CACHE_CONTROL_OK,
  createMetaHandler,
  injectMeta,
  isCategorySlug,
  parseRoute,
} from '../../api/_lib/seo.js';
import { SITE_DESCRIPTION, SITE_TITLE } from '../../src/lib/site.js';

const ORIGIN = 'https://kudos.example.test';
const ENV = { VITE_API_URL: 'https://api.example.test/api' };
const MOVIE_ID = '01a18c59-f943-7066-a3eb-c6abc586883b';
const SERIES_ID = '01a18c59-f943-7066-a3eb-c6abc586883c';
// La plantilla de producción ya trae su propia description.
const TEMPLATE = `<!doctype html>
<html lang="es">
  <head>
    <meta charset="UTF-8" />
    <meta name="description" content="Descripción de la plantilla" />
    <title>Kudos</title>
    <script type="module" crossorigin src="/assets/index-test.js"></script>
  </head>
  <body>
    <div id="root"></div>
  </body>
</html>
`;

const CATEGORIES = [
  { id: 'c1', slug: 'peliculas', name: 'Películas', description: null },
  { id: 'c2', slug: 'series', name: 'Series', description: 'Series que merecen una maratón.' },
];

function makeRanking(category, items) {
  return { status: 200, data: { category, ranking: items } };
}

const RANKINGS = {
  peliculas: makeRanking(CATEGORIES[0], [{ id: MOVIE_ID, name: 'Alien' }]),
  series: makeRanking(CATEGORIES[1], [{ id: SERIES_ID, name: 'Dark' }]),
};

function makeRes() {
  return {
    statusCode: 200,
    headers: {},
    body: null,
    setHeader(key, value) { this.headers[key.toLowerCase()] = value; },
    end(body) { this.body = body; },
  };
}

function makeJsonResponse(entry) {
  return new Response(JSON.stringify({ data: entry.data }), {
    status: entry.status,
    headers: { 'Content-Type': 'application/json' },
  });
}

/** fetch simulado: la plantilla, `/categories` (`categories`) y `/categories/{slug}/ranking` (`rankings`). */
function makeRoutedFetch({ categories = { status: 200, data: CATEGORIES }, rankings = RANKINGS } = {}) {
  const calls = [];
  const fetchImpl = async (url) => {
    calls.push(url);
    if (url.endsWith('/index.html')) return new Response(TEMPLATE, { status: 200 });
    if (url.endsWith('/categories')) return makeJsonResponse(categories);

    const match = url.match(/\/categories\/([^/]+)\/ranking\?per_page=\d+$/);
    if (match) {
      const entry = rankings[decodeURIComponent(match[1])];
      return entry ? makeJsonResponse(entry) : new Response('{}', { status: 404 });
    }
    throw new Error(`Unexpected request: ${url}`);
  };
  fetchImpl.calls = calls;
  return fetchImpl;
}

const apiCalls = (fetchImpl) => fetchImpl.calls.filter((url) => !url.endsWith('/index.html'));

async function run(url, options = {}) {
  const fetchImpl = makeRoutedFetch(options);
  const handler = createMetaHandler({ fetchImpl, env: ENV });
  const res = makeRes();
  await handler({ url, headers: { host: 'kudos.example.test', 'x-forwarded-proto': 'https' } }, res);
  return { res, fetchImpl };
}

function jsonLdOf(html) {
  const match = html.match(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/);
  assert.ok(match, 'falta el JSON-LD');
  return JSON.parse(match[1]);
}

test('home_returns_meta_jsonld_and_links_for_crawlers', async () => {
  const { res } = await run('/api/meta?type=home');

  assert.equal(res.statusCode, 200);
  assert.equal(res.headers['cache-control'], CACHE_CONTROL_OK);
  assert.match(res.body, new RegExp(`<title>${SITE_TITLE}</title>`));
  assert.match(res.body, new RegExp(`<link rel="canonical" href="${ORIGIN}/">`));
  assert.match(res.body, /<meta property="og:title" content="Kudos">/);
  assert.match(res.body, /<meta name="twitter:card" content="summary_large_image">/);
  assert.ok(res.body.includes(`<meta property="og:image" content="${ORIGIN}/og.png">`));
  assert.ok(res.body.includes(`<meta name="twitter:image" content="${ORIGIN}/og.png">`));
  assert.ok(res.body.includes('<meta property="og:image:width" content="1200">'));
  assert.ok(res.body.includes('<meta property="og:image:height" content="630">'));
  assert.match(res.body, /<div id="root"><main><h1>Kudos<\/h1>/);
  assert.ok(res.body.includes(`<a href="/peliculas/item/${MOVIE_ID}">Alien</a>`));
  assert.ok(res.body.includes(`<a href="/series/item/${SERIES_ID}">Dark</a>`));
  assert.ok(res.body.includes('<h2><a href="/peliculas">Películas</a></h2>'));
});

test('home_jsonld_has_website_and_organization', async () => {
  const { res } = await run('/api/meta?type=home');
  const graph = jsonLdOf(res.body)['@graph'];

  const website = graph.find((node) => node['@type'] === 'WebSite');
  const organization = graph.find((node) => node['@type'] === 'Organization');
  assert.equal(website.name, 'Kudos');
  assert.equal(website.url, `${ORIGIN}/`);
  assert.deepEqual(website.publisher, { '@id': organization['@id'] });
  assert.equal(organization.name, 'Kudos');
  assert.equal(organization.logo, `${ORIGIN}/logo.svg`);
});

test('home_keeps_meta_when_the_api_fails_and_is_not_cached', async () => {
  const { res } = await run('/api/meta?type=home', { categories: { status: 500, data: {} } });

  assert.equal(res.statusCode, 200);
  assert.equal(res.headers['cache-control'], CACHE_CONTROL_NONE);
  assert.match(res.body, new RegExp(`<title>${SITE_TITLE}</title>`));
  assert.ok(!res.body.includes('/item/'), 'sin la API no hay enlaces a fichas');
});

test('category_returns_meta_itemlist_and_links', async () => {
  const { res } = await run('/api/meta?type=category&categorySlug=series');

  assert.equal(res.statusCode, 200);
  assert.equal(res.headers['cache-control'], CACHE_CONTROL_OK);
  assert.match(res.body, /<title>Series · Kudos<\/title>/);
  assert.match(res.body, /<meta name="description" content="Series que merecen una maratón\.">/);
  assert.match(res.body, new RegExp(`<link rel="canonical" href="${ORIGIN}/series">`));

  const jsonLd = jsonLdOf(res.body);
  assert.equal(jsonLd['@type'], 'ItemList');
  assert.equal(jsonLd.itemListOrder, 'https://schema.org/ItemListOrderDescending');
  assert.equal(jsonLd.itemListElement[0].url, `${ORIGIN}/series/item/${SERIES_ID}`);
  assert.ok(res.body.includes('<h1>Series</h1>'));
  assert.ok(res.body.includes(`<meta property="og:image" content="${ORIGIN}/og.png">`));
  assert.match(res.body, /<meta name="twitter:card" content="summary_large_image">/);
  assert.ok(res.body.includes(`<a href="/series/item/${SERIES_ID}">Dark</a>`));
});

test('category_without_description_uses_a_fallback', async () => {
  const { res } = await run('/api/meta?type=category&categorySlug=peliculas');
  assert.match(res.body, /<meta name="description" content="Las mejores películas según la comunidad de Kudos/);
});

test('category_not_found_in_api_returns_404', async () => {
  const { res } = await run('/api/meta?type=category&categorySlug=nada');

  assert.equal(res.statusCode, 404);
  assert.equal(res.headers['cache-control'], CACHE_CONTROL_NONE);
  assert.match(res.body, /<title>Kudos<\/title>/);
  assert.ok(res.body.includes(SITE_DESCRIPTION));
  // Las metas genéricas también llevan la imagen del sitio.
  assert.ok(res.body.includes(`<meta property="og:image" content="${ORIGIN}/og.png">`));
});

test('category_with_invalid_slug_does_not_call_the_api', async () => {
  const { res, fetchImpl } = await run('/api/meta?type=category&categorySlug=..%2Fx');

  assert.equal(res.statusCode, 404);
  assert.equal(apiCalls(fetchImpl).length, 0);
  assert.equal(isCategorySlug('series'), true);
  assert.equal(isCategorySlug('../x'), false);
});

test('body_and_jsonld_escape_item_names', async () => {
  const evil = '<script>alert(1)</script>';
  const rankings = { peliculas: makeRanking(CATEGORIES[0], [{ id: MOVIE_ID, name: evil }]) };
  const { res } = await run('/api/meta?type=category&categorySlug=peliculas', { rankings });

  assert.ok(!res.body.includes(evil));
  assert.ok(res.body.includes('&lt;script&gt;alert(1)&lt;/script&gt;'));
  assert.ok(!/<script>alert/.test(res.body));
  assert.equal(jsonLdOf(res.body).itemListElement[0].name, evil);
});

test('inject_meta_keeps_a_single_description', async () => {
  const { res } = await run('/api/meta?type=home');
  assert.equal((res.body.match(/<meta name="description"/g) ?? []).length, 1);
  assert.ok(!res.body.includes('Descripción de la plantilla'));

  const html = injectMeta(TEMPLATE, { title: 'T', description: 'D', url: ORIGIN, ogType: 'website', twitterCard: 'summary', ogTitle: 'T' });
  assert.equal((html.match(/<meta name="description"/g) ?? []).length, 1);
});

test('parse_route_detects_home_and_category', () => {
  assert.deepEqual(parseRoute({ url: '/api/meta?type=home' }), { type: 'home' });
  assert.deepEqual(
    parseRoute({ url: '/api/meta?type=category&categorySlug=series' }),
    { type: 'category', categorySlug: 'series' },
  );
});

test('index_html_has_the_site_title_and_description', () => {
  const html = readFileSync(new URL('../../index.html', import.meta.url), 'utf8');
  assert.ok(html.includes(`<title>${SITE_TITLE}</title>`));
  assert.ok(html.includes(`<meta name="description" content="${SITE_DESCRIPTION}" />`));
});
