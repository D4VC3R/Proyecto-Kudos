import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { compileSource, localizeDestination, resolveRewrite } from '../../scripts/vercel-local.mjs';

const ITEM_ID = '01a18c59-f943-7066-a3eb-c6abc586883b';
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

test('vercel_json_keeps_ignore_command_and_spa_fallback', () => {
  // El script decide si se construye: siempre en producción y, en las vistas previas, si la rama cambia el frontend.
  assert.equal(config.ignoreCommand, 'bash scripts/vercel-ignore-build.sh');
  // Un push a main no publica producción: la publica el workflow de despliegue con el deploy hook.
  assert.deepEqual(config.git, { deploymentEnabled: { main: false } });
  assert.deepEqual(config.rewrites.at(-1), { source: '/(.*)', destination: '/app.html' });
});

// La imagen de desarrollo (Alpine) no trae bash; el CI sí. El comportamiento con git de verdad y clones
// superficiales lo prueba scripts/tests/run-vercel-ignore-test.bash.
const hasBash = spawnSync('bash', ['-c', 'exit 0']).status === 0;

test('vercel_ignore_command_always_builds_in_production_and_diffs_previews_against_main', { skip: !hasBash && 'sin bash' }, () => {
  // git falso: anota cada llamada; fetch y diff salen con FAKE_FETCH_EXIT y FAKE_DIFF_EXIT, y merge-base da un SHA fijo.
  const dir = mkdtempSync(join(tmpdir(), 'vercel-ignore-'));
  const log = join(dir, 'calls');
  writeFileSync(
    join(dir, 'git'),
    `#!/bin/sh
echo "$*" >> "${log}"
case "$1" in
  fetch) exit "$FAKE_FETCH_EXIT" ;;
  diff) exit "$FAKE_DIFF_EXIT" ;;
  rev-parse|merge-base) echo 0123456789abcdef ;;
esac
exit 0
`,
    { mode: 0o755 },
  );
  const run = (vercelEnv, { fetchExit = 0, diffExit = 0 } = {}) => {
    rmSync(log, { force: true });
    const { status } = spawnSync('sh', ['-c', config.ignoreCommand], {
      cwd: new URL('../..', import.meta.url),
      env: {
        PATH: `${dir}:${process.env.PATH}`,
        VERCEL_ENV: vercelEnv,
        FAKE_FETCH_EXIT: String(fetchExit),
        FAKE_DIFF_EXIT: String(diffExit),
      },
    });
    return { status, calls: existsSync(log) ? readFileSync(log, 'utf8').trim().split('\n') : [] };
  };
  try {
    // Producción: construye (salida distinta de 0) aunque el frontend no haya cambiado, y sin mirar git.
    assert.deepEqual(run('production'), { status: 1, calls: [] });
    // Vista previa: trae main y compara el frontend desde el punto de partida de la rama, no desde HEAD^.
    const unchanged = run('preview');
    assert.equal(unchanged.status, 0);
    assert.ok(unchanged.calls.some((call) => call.startsWith('fetch ') && call.endsWith(' origin main')), unchanged.calls.join('; '));
    assert.ok(unchanged.calls.includes('diff --quiet 0123456789abcdef HEAD -- .'), unchanged.calls.join('; '));
    assert.equal(run('preview', { diffExit: 1 }).status, 1);
    // Si no puede traer main, construye en vez de arriesgarse a dejar el PR sin vista previa.
    const noMain = run('preview', { fetchExit: 128 });
    assert.equal(noMain.status, 1);
    assert.ok(!noMain.calls.some((call) => call.startsWith('diff')), noMain.calls.join('; '));
  } finally {
    rmSync(dir, { recursive: true, force: true });
  }
});

test('crawler_user_agents_are_rewritten_to_meta_function', () => {
  for (const ua of CRAWLER_AGENTS) {
    assert.equal(
      resolve(`/peliculas/item/${ITEM_ID}`, { 'user-agent': ua }),
      `/api/meta?categorySlug=peliculas&itemId=${ITEM_ID}`,
      ua,
    );
  }
});

test('browser_user_agents_get_the_spa', () => {
  const agents = [
    'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36',
    'Mozilla/5.0 (X11; Linux x86_64; rv:131.0) Gecko/20100101 Firefox/131.0',
    'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
  ];

  for (const ua of agents) {
    assert.equal(resolve(`/peliculas/item/${ITEM_ID}`, { 'user-agent': ua }), '/app.html', ua);
  }
  assert.equal(resolve(`/peliculas/item/${ITEM_ID}`, {}), '/app.html');
});

test('other_routes_get_the_spa_for_crawlers_too', () => {
  const headers = { 'user-agent': 'facebookexternalhit/1.1' };
  const pathnames = [
    '/peliculas/explore', '/listas', '/u', '/mis-listas/abc', '/listas/mi-lista/extra', '/u/ana/extra', '/peliculas/item/x/extra',
    '/esto-no-existe-xyz', '/login',
  ];
  for (const pathname of pathnames) {
    assert.equal(resolve(pathname, headers), '/app.html', pathname);
  }
});

test('crawler_user_agents_are_rewritten_for_lists_profiles_and_comparisons', () => {
  for (const ua of CRAWLER_AGENTS) {
    assert.equal(resolve('/listas/mi-lista', { 'user-agent': ua }), '/api/meta?type=list&slug=mi-lista', ua);
    assert.equal(resolve('/u/ana_f309', { 'user-agent': ua }), '/api/meta?type=profile&username=ana_f309', ua);
    assert.equal(resolve('/comparar/Ab3dEf6hIj9kLm2nOp5q', { 'user-agent': ua }), '/api/meta?type=comparison&code=Ab3dEf6hIj9kLm2nOp5q', ua);
  }
});

test('browser_user_agents_get_the_spa_on_lists_profiles_and_comparisons', () => {
  const agents = [
    'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36',
    'Mozilla/5.0 (X11; Linux x86_64; rv:131.0) Gecko/20100101 Firefox/131.0',
    'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
  ];

  for (const pathname of ['/listas/mi-lista', '/u/ana_f309', '/comparar/Ab3dEf6hIj9kLm2nOp5q']) {
    for (const ua of agents) {
      assert.equal(resolve(pathname, { 'user-agent': ua }), '/app.html', `${pathname} ${ua}`);
    }
    assert.equal(resolve(pathname, {}), '/app.html', pathname);
  }
});

test('crawler_rules_share_the_same_user_agent_pattern', () => {
  const crawlerRules = config.rewrites.filter((rule) => rule.has);
  assert.deepEqual(
    crawlerRules.map((rule) => rule.source),
    [
      '/',
      '/:categorySlug(peliculas|series|videojuegos|destinos)',
      '/:categorySlug/item/:itemId',
      '/listas/:slug',
      '/u/:username',
      '/comparar/:code',
    ],
  );
  for (const rule of crawlerRules) {
    assert.deepEqual(rule.has, crawlerRules[0].has);
  }

  const catchAll = config.rewrites.findIndex((rule) => rule.source === '/(.*)');
  assert.equal(catchAll, config.rewrites.length - 1);
  for (const rule of crawlerRules) {
    assert.ok(config.rewrites.indexOf(rule) < catchAll);
  }
});

test('compile_source_extracts_named_params', () => {
  const { groups } = compileSource('/:categorySlug/item/:itemId').exec('/series/item/abc');
  assert.deepEqual({ ...groups }, { categorySlug: 'series', itemId: 'abc' });
});

const BROWSER_AGENTS = [
  'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36',
  'Mozilla/5.0 (X11; Linux x86_64; rv:131.0) Gecko/20100101 Firefox/131.0',
];
const CATEGORY_SLUGS = ['peliculas', 'series', 'videojuegos', 'destinos'];

test('crawler_user_agents_are_rewritten_for_home_and_categories', () => {
  for (const ua of CRAWLER_AGENTS) {
    assert.equal(resolve('/', { 'user-agent': ua }), '/api/meta?type=home', ua);
    for (const slug of CATEGORY_SLUGS) {
      assert.equal(resolve(`/${slug}`, { 'user-agent': ua }), `/api/meta?type=category&categorySlug=${slug}`, `${slug} ${ua}`);
    }
  }
});

test('browser_user_agents_get_the_spa_on_home_and_categories', () => {
  for (const pathname of ['/', ...CATEGORY_SLUGS.map((slug) => `/${slug}`)]) {
    for (const ua of BROWSER_AGENTS) {
      assert.equal(resolve(pathname, { 'user-agent': ua }), '/app.html', `${pathname} ${ua}`);
    }
    assert.equal(resolve(pathname, {}), '/app.html', pathname);
  }
});

test('unknown_category_is_not_rewritten', () => {
  const headers = { 'user-agent': 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' };
  assert.equal(resolve('/esto-no-existe-xyz', headers), '/app.html');
});

test('sitemap_is_proxied_to_the_api_before_the_catch_all', () => {
  assert.equal(resolve('/sitemap.xml', {}), 'https://api.kudos.dcerdan.es/api/sitemap.xml');
  assert.equal(resolve('/sitemap.xml', { 'user-agent': BROWSER_AGENTS[0] }), 'https://api.kudos.dcerdan.es/api/sitemap.xml');

  const sitemap = config.rewrites.findIndex((rule) => rule.source === '/sitemap.xml');
  const catchAll = config.rewrites.findIndex((rule) => rule.source === '/(.*)');
  assert.ok(sitemap >= 0 && sitemap < catchAll);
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
