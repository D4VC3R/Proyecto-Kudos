import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { compileSource, localizeDestination, resolveRewrite } from '../../scripts/vercel-local.mjs';

// Cada página con metadatos propios y la función que los da a los rastreadores.
const CRAWLER_ROUTES = {
  '/': '/api/meta?type=home',
  '/como-funciona': '/api/meta?type=guide',
  '/peliculas': '/api/meta?type=category&categorySlug=peliculas',
  '/series': '/api/meta?type=category&categorySlug=series',
  '/videojuegos': '/api/meta?type=category&categorySlug=videojuegos',
  '/destinos': '/api/meta?type=category&categorySlug=destinos',
  '/peliculas/item/01a18c59-f943-7066-a3eb-c6abc586883b': '/api/meta?type=item&itemId=01a18c59-f943-7066-a3eb-c6abc586883b',
  '/listas/mi-lista': '/api/meta?type=list&slug=mi-lista',
  '/u/ana_f309': '/api/meta?type=profile&username=ana_f309',
  '/persona/ana-actriz': '/api/meta?type=person&slug=ana-actriz',
  '/comparar/Ab3dEf6hIj9kLm2nOp5q': '/api/meta?type=comparison&code=Ab3dEf6hIj9kLm2nOp5q',
};
const config = JSON.parse(readFileSync(new URL('../../vercel.json', import.meta.url)));
const resolve = (pathname, headers) => resolveRewrite(pathname, headers, config.rewrites);
const CRAWLER_AGENTS = [
  'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
  'Twitterbot/1.0',
  'WhatsApp/2.23.20.0',
  'LinkedInBot/1.0 (compatible; Mozilla/5.0; Apache-HttpClient +http://www.linkedin.com)',
  'Slackbot-LinkExpanding 1.0 (+https://api.slack.com/robots)',
  'Mozilla/5.0 (compatible; Discordbot/2.0; +https://discordapp.com)',
  'TelegramBot (like TwitterBot)',
  'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
];
const BROWSER_AGENTS = [
  'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36',
  'Mozilla/5.0 (X11; Linux x86_64; rv:131.0) Gecko/20100101 Firefox/131.0',
  'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
];

test('vercel_json_keeps_ignore_command_and_spa_fallback', () => {
  // El script decide si se construye: siempre en producción y, en las vistas previas, si la rama cambia el frontend.
  assert.equal(config.ignoreCommand, 'bash scripts/vercel-ignore-build.sh');
  // Un push a main no publica producción: la publica el workflow de despliegue con el deploy hook.
  assert.deepEqual(config.git, { deploymentEnabled: { main: false } });
  assert.deepEqual(config.rewrites.at(-1), { source: '/(.*)', destination: '/app.html' });
});

test('crawlers_are_rewritten_to_the_meta_function', () => {
  for (const ua of CRAWLER_AGENTS) {
    for (const [pathname, destination] of Object.entries(CRAWLER_ROUTES)) {
      assert.equal(resolve(pathname, { 'user-agent': ua }), destination, `${pathname} ${ua}`);
    }
  }
});

test('browsers_get_the_spa_on_the_same_routes', () => {
  for (const pathname of Object.keys(CRAWLER_ROUTES)) {
    for (const ua of BROWSER_AGENTS) {
      assert.equal(resolve(pathname, { 'user-agent': ua }), '/app.html', `${pathname} ${ua}`);
    }
    assert.equal(resolve(pathname, {}), '/app.html', pathname);
  }
});

test('other_routes_get_the_spa_for_crawlers_too', () => {
  const headers = { 'user-agent': 'facebookexternalhit/1.1' };
  const pathnames = [
    '/peliculas/explore', '/listas', '/u', '/persona', '/mis-listas/abc', '/listas/mi-lista/extra', '/u/ana/extra', '/peliculas/item/x/extra',
    '/esto-no-existe-xyz', '/login',
  ];
  for (const pathname of pathnames) {
    assert.equal(resolve(pathname, headers), '/app.html', pathname);
  }
});

test('crawler_rules_share_the_same_user_agent_pattern', () => {
  const crawlerRules = config.rewrites.filter((rule) => rule.has);
  assert.deepEqual(
    crawlerRules.map((rule) => rule.source),
    [
      '/',
      '/como-funciona',
      '/:categorySlug(peliculas|series|videojuegos|destinos)',
      '/:categorySlug/item/:itemId',
      '/listas/:slug',
      '/u/:username',
      '/persona/:slug',
      '/comparar/:code',
    ],
  );
  for (const rule of crawlerRules) {
    assert.deepEqual(rule.has, crawlerRules[0].has);
  }
});

test('compile_source_extracts_named_params', () => {
  const { groups } = compileSource('/:categorySlug/item/:itemId').exec('/series/item/abc');
  assert.deepEqual({ ...groups }, { categorySlug: 'series', itemId: 'abc' });
});

test('sitemap_is_proxied_to_the_api_before_the_catch_all', () => {
  assert.equal(resolve('/sitemap.xml', {}), 'https://api.kudos.dcerdan.es/api/sitemap.xml');
  assert.equal(resolve('/sitemap.xml', { 'user-agent': BROWSER_AGENTS[0] }), 'https://api.kudos.dcerdan.es/api/sitemap.xml');
});

test('compile_source_supports_param_patterns', () => {
  const regex = compileSource('/:categorySlug(peliculas|series)');
  assert.deepEqual({ ...regex.exec('/series').groups }, { categorySlug: 'series' });
  assert.equal(regex.exec('/otra'), null);
  assert.equal(regex.exec('/series/extra'), null);
  assert.equal(compileSource('/').test('/'), true);
});

test('localize_destination_points_external_rewrites_to_the_local_api', () => {
  const destination = 'https://api.kudos.dcerdan.es/api/sitemap.xml';
  assert.equal(localizeDestination(destination, 'http://localhost:8000/api'), 'http://localhost:8000/api/sitemap.xml');
  assert.equal(localizeDestination(destination, undefined), destination);
  assert.equal(localizeDestination('/api/meta?type=home', 'http://localhost:8000/api'), '/api/meta?type=home');
});

test('robots_txt_blocks_private_routes_and_points_to_the_sitemap', () => {
  const lines = readFileSync(new URL('../../public/robots.txt', import.meta.url), 'utf8').trim().split('\n');
  for (const route of ['/admin', '/mis-listas', '/profile']) {
    assert.ok(lines.includes(`Disallow: ${route}`), route);
  }
  assert.ok(lines.includes('Allow: /api/share-image'), 'las redes tienen que poder pedir la og:image');
  assert.ok(!lines.includes('Disallow: /'), 'no debe bloquear todo el sitio');
  assert.ok(!lines.includes('Disallow: /404'), 'la 404 debe poder verse para leer su noindex');
  assert.equal(lines.at(-1), 'Sitemap: https://kudos.dcerdan.es/sitemap.xml');
});
