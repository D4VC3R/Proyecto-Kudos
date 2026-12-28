/**
 * Medición de rendimiento del frontend con Playwright (docs/frontend/rendimiento.md): CLS, LCP, bytes de imagen y alto
 * de bloques en cargas en frío con perfiles de escritorio, tableta y móvil limitado, contra el build de producción de la SPA.
 * No se lanza a mano: `scripts/perf/measure.sh` lo ejecuta en la imagen de Playwright de compose.e2e.yml, le pasa
 * las direcciones de la API y de la SPA y monta los builds que hay que comparar.
 *
 * Argumentos (`--k v` o `--k=v`; los marcados con * se repiten):
 *   --mode      cls, lcp, bytes, heights, modal o una lista (`cls,lcp,bytes` mide las tres cosas en las mismas cargas).
 *   --routes    rutas separadas por comas. En lcp, `ruta=regex` fija la petición de la API de referencia. En modal,
 *               `ruta=botón` abre el modal con el botón de ese nombre; sin botón, la recompensa diaria (se abre sola).
 *   --profiles  desktop, tablet, mobile o una lista (por defecto `desktop,mobile`).
 *   --runs      cargas en frío por ruta y perfil (por defecto 5); se da la mediana.
 *   --settle    ms de espera tras `networkidle` (o tras cada fase de heights) antes de leer (por defecto 2000).
 *   --selector* heights: selector CSS de los bloques que se miden (todas sus coincidencias, hasta 30).
 *   --hold*     heights: regex de las peticiones que se retienen; se sueltan en orden, midiendo antes de cada una.
 *               Por defecto, todas las de la API.
 *   --auth      con sesión: da de alta una cuenta de usar y tirar e inicia sesión. Solo con la API de los E2E.
 *   --api-url, --api-kind, --app-url, --build* (`etiqueta=carpeta`), --out: los pone measure.sh.
 */
import { spawn } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import { parseArgs } from 'node:util';
import { chromium } from '@playwright/test';

const PROFILES = {
  desktop: { context: { viewport: { width: 1350, height: 940 }, deviceScaleFactor: 1 } },
  mobile: {
    context: { viewport: { width: 412, height: 823 }, deviceScaleFactor: 2.625, isMobile: true, hasTouch: true },
    cpu: 4,
    network: { offline: false, latency: 150, downloadThroughput: 1.6e6 / 8, uploadThroughput: 750e3 / 8 },
  },
  // Sin limitar: sirve para ver qué variante de imagen elige el `srcset` entre el móvil y el escritorio, y cuántos bytes.
  tablet: { context: { viewport: { width: 820, height: 1180 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true } },
};
const MODES = ['cls', 'lcp', 'bytes', 'heights', 'modal'];

const fail = (message) => {
  console.error(`measure: ${message}`);
  process.exit(2);
};

const string = { type: 'string', default: '' };
const repeated = { type: 'string', multiple: true, default: [] };
const readArgs = () => {
  try {
    return parseArgs({
      options: {
        mode: string, routes: string, profiles: { ...string, default: 'desktop,mobile' },
        runs: { ...string, default: '5' }, settle: { ...string, default: '2000' }, selector: repeated, hold: repeated,
        auth: { type: 'boolean' }, 'api-url': string, 'api-kind': string, 'app-url': string, build: repeated, out: string,
      },
    }).values;
  } catch (e) {
    return fail(e.message);
  }
};

const args = readArgs();
const modes = args.mode.split(',').filter(Boolean);
if (!modes.length || modes.some((m) => !MODES.includes(m))) fail(`--mode tiene que ser ${MODES.join(', ')} o una lista`);
if (modes.includes('heights') && modes.length > 1) fail('heights retiene peticiones: no se combina con cls, lcp ni bytes');
if (modes.includes('modal') && modes.length > 1) fail('modal abre y cierra modales: no se combina con otros modos');
if (modes.includes('heights') && !args.selector.length) fail('heights necesita al menos un --selector');
const routes = args.routes.split(',').filter(Boolean).map((r) => {
  const [path, extra] = r.split(/=(.*)/s);
  if (!path.startsWith('/')) fail(`la ruta "${path}" tiene que empezar por /`);
  if (modes.includes('modal')) return { path, apiPattern: null, trigger: extra || null };
  return { path, apiPattern: extra ? new RegExp(extra) : null };
});
if (!routes.length) fail('--routes es obligatorio');
const profiles = args.profiles.split(',').filter(Boolean);
if (profiles.some((p) => !PROFILES[p])) fail('--profiles admite desktop, tablet y mobile');
const runs = Number(args.runs);
const settle = Number(args.settle);
if (!Number.isInteger(runs) || runs < 1 || !Number.isInteger(settle) || settle < 0) fail('--runs y --settle son enteros');
if (!args['api-url'] || !args['app-url'] || !args.build.length || !args.out) fail('faltan argumentos de measure.sh');
// Una sesión escribe un token en la base de datos de la API: solo en la de los E2E, que vive en memoria.
if (args.auth && args['api-kind'] !== 'e2e') fail('--auth solo funciona con la API de los E2E');
if (modes.includes('modal') && !args.auth && routes.some((r) => !r.trigger)) fail('la recompensa diaria (modal sin botón) necesita --auth');

const API = args['api-url'].replace(/\/$/, '');
const APP = new URL(args['app-url']);
const builds = args.build.map((b) => {
  const [label, dir] = b.split(/=(.*)/s);
  return { label, dir };
});
const escapeRegex = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const API_PREFIX = `${API}/api/`;
const holdSources = args.hold.length ? args.hold : [`^${escapeRegex(API_PREFIX)}`];
const holds = holdSources.map((h) => new RegExp(h));
const holdLabel = (i) => (args.hold.length ? args.hold[i] : 'la API');

// ---------- Build y preview ----------

const run = (cmd, cmdArgs, options) => new Promise((resolve, reject) => {
  const child = spawn(cmd, cmdArgs, { ...options, stdio: ['ignore', 'pipe', 'pipe'] });
  let output = '';
  child.stdout.on('data', (d) => { output += d; });
  child.stderr.on('data', (d) => { output += d; });
  child.on('close', (code) => (code === 0 ? resolve(output) : reject(new Error(`${cmd} ${cmdArgs.join(' ')}:\n${output}`))));
});

const viteEnv = { ...process.env, VITE_API_URL: `${API}/api`, VITE_STORAGE_URL: `${API}/storage/` };

async function buildApp(build) {
  // Fuera de la carpeta montada: no deja nada en Frontend/ y desaparece con el contenedor.
  build.dist = `/tmp/kudos-perf/${builds.indexOf(build)}`;
  await run('pnpm', ['exec', 'vite', 'build', '--outDir', build.dist, '--emptyOutDir', '--logLevel', 'error'], { cwd: build.dir, env: viteEnv });
}

async function startPreview(build) {
  const port = APP.port || '80';
  // measure.sh sirve la SPA en una red propia del contenedor, pero si el puerto estuviera ocupado, la espera de abajo
  // daría por arrancado este build y se mediría el otro servidor.
  if (await fetch(new URL('/app.html', APP)).then(() => true, () => false)) {
    fail(`${APP.origin} ya responde antes de arrancar vite preview: algo más escucha en la red del contenedor`);
  }
  // En la red del contenedor, localhost resuelve primero a ::1 y vite preview solo escucharía ahí, pero el fetch de Node
  // va a 127.0.0.1. En 127.0.0.1 lo encuentran los dos: Node y el navegador, que prueba las dos direcciones de localhost.
  const host = APP.hostname === 'localhost' ? '127.0.0.1' : APP.hostname;
  const child = spawn('pnpm', ['exec', 'vite', 'preview', '--outDir', build.dist, '--host', host, '--port', port, '--strictPort'], {
    cwd: build.dir, env: viteEnv, stdio: ['ignore', 'pipe', 'pipe'], detached: true,
  });
  let output = '';
  child.stdout.on('data', (d) => { output += d; });
  child.stderr.on('data', (d) => { output += d; });
  // Se espera a que salga para que el siguiente build pueda usar el mismo puerto (el CORS de la API solo admite uno).
  const stop = () => new Promise((resolve) => {
    if (child.exitCode !== null || child.signalCode !== null) return resolve();
    child.once('exit', resolve);
    try { process.kill(-child.pid, 'SIGTERM'); } catch { resolve(); }
  });
  for (let i = 0; i < 100; i++) {
    if (child.exitCode !== null) fail(`vite preview no arranca en ${APP.origin} (¿el puerto está ocupado?):\n${output}`);
    try {
      if ((await fetch(new URL('/app.html', APP))).ok) return stop;
    } catch { /* todavía no escucha */ }
    await new Promise((r) => setTimeout(r, 200));
  }
  await stop();
  fail(`vite preview no responde en ${APP.origin}:\n${output}`);
}

// ---------- Sesión ----------

async function createSession(browser) {
  const suffix = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
  const user = { username: `perf_${suffix}`, password: 'contrasena-perf-1234' };
  const response = await fetch(`${API}/api/register`, {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify({ ...user, password_confirmation: user.password, accept_privacy: true, age_confirmation: true }),
  });
  if (response.status !== 201) fail(`el alta de la cuenta de medición da ${response.status}: ${await response.text()}`);

  // Por la interfaz, como los E2E: así el estado guardado es el que deja la SPA (token, usuario y onboarding).
  const ctx = await newContext(browser, 'desktop');
  const page = await ctx.newPage();
  // La recompensa diaria se reclama y se abre en el primer inicio de sesión del día y puede tapar «Saltar». Después
  // ya no se abre: el usuario guardado lleva la fecha del último reclamo.
  const reward = page.getByRole('dialog', { name: 'Recompensa diaria' });
  await page.addLocatorHandler(reward, async (dialog) => {
    await dialog.getByRole('button', { name: 'Cerrar modal' }).click();
  });
  await page.goto(new URL('/login', APP).href);
  await page.getByLabel('Nombre de usuario').fill(user.username);
  await page.getByLabel('Contraseña', { exact: true }).fill(user.password);
  await page.getByRole('button', { name: 'Iniciar sesión' }).click();
  await page.waitForURL((url) => url.pathname !== '/login');
  if (new URL(page.url()).pathname === '/onboarding') {
    for (const step of [1, 2, 3, 4]) {
      await page.getByText(`Paso ${step} de 5`, { exact: true }).waitFor();
      await page.getByRole('button', { name: /^(Saltar( este paso)?|Dejarlo todo desactivado)$/ }).click();
    }
    await page.getByRole('button', { name: 'Terminar' }).click();
    await page.waitForURL((url) => url.pathname === '/');
  }
  await page.waitForLoadState('networkidle');
  if (await reward.isVisible()) await reward.getByRole('button', { name: 'Cerrar modal' }).click();
  await page.waitForTimeout(500);
  const state = await ctx.storageState();
  await ctx.close();
  return { user: user.username, state };
}

// ---------- Carga en frío ----------

// Solo se habla con la SPA y con la API: el resto de hosts no se resuelve. Se hace en el resolvedor y no con
// `route()`, que interceptaría todas las peticiones y retrasaría las que se miden.
const allowedHosts = [...new Set([APP.hostname, new URL(API).hostname, 'localhost', '127.0.0.1'])];
const launchArgs = [`--host-resolver-rules=MAP * ~NOTFOUND, ${allowedHosts.map((h) => `EXCLUDE ${h}`).join(', ')}`];

// En la página: el nombre con el que salen los elementos en los informes.
function installDescribe() {
  window.__describe = (node) => {
    if (!node) return null;
    if (node.nodeType !== 1) return '#text';
    const classes = typeof node.className === 'string' ? node.className.trim().split(/\s+/).filter(Boolean).slice(0, 3) : [];
    return `${node.tagName.toLowerCase()}${node.id ? `#${node.id}` : ''}${classes.map((c) => `.${c}`).join('')}`;
  };
}

async function newContext(browser, profile, storageState) {
  const ctx = await browser.newContext({ ...PROFILES[profile].context, locale: 'es-ES', timezoneId: 'Europe/Madrid', storageState });
  await ctx.addInitScript(installDescribe);
  return ctx;
}

async function throttle(ctx, page, profile) {
  const cdp = await ctx.newCDPSession(page);
  await cdp.send('Network.enable');
  await cdp.send('Network.setCacheDisabled', { cacheDisabled: true });
  const { cpu, network } = PROFILES[profile];
  if (cpu) await cdp.send('Emulation.setCPUThrottlingRate', { rate: cpu });
  if (network) await cdp.send('Network.emulateNetworkConditions', network);
  return cdp;
}

function observe() {
  window.__perf = { lcp: null, shifts: [] };
  new PerformanceObserver((list) => {
    for (const e of list.getEntries()) {
      const el = e.element;
      window.__perf.lcp = {
        time: e.startTime,
        url: e.url || null,
        element: window.__describe(el),
        text: el && !e.url ? (el.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 40) : null,
        loading: el?.getAttribute?.('loading') ?? null,
        fetchpriority: el?.getAttribute?.('fetchpriority') ?? null,
      };
    }
  }).observe({ type: 'largest-contentful-paint', buffered: true });
  new PerformanceObserver((list) => {
    for (const e of list.getEntries()) {
      if (e.hadRecentInput) continue;
      window.__perf.shifts.push({
        value: e.value,
        time: e.startTime,
        sources: e.sources.map((s) => ({
          node: window.__describe(s.node),
          y: [Math.round(s.previousRect.y), Math.round(s.currentRect.y)],
          height: [Math.round(s.previousRect.height), Math.round(s.currentRect.height)],
        })),
      });
    }
  }).observe({ type: 'layout-shift', buffered: true });
}

// CLS: la ventana de sesión con más desplazamiento (huecos de menos de 1 s, como mucho 5 s), como Core Web Vitals.
const sessionMax = (shifts) => {
  let max = 0;
  let current = 0;
  let start = -Infinity;
  let previous = -Infinity;
  for (const s of shifts) {
    if (s.time - previous > 1000 || s.time - start > 5000) {
      current = 0;
      start = s.time;
    }
    current += s.value;
    previous = s.time;
    max = Math.max(max, current);
  }
  return max;
};

async function coldLoad(browser, profile, route, storageState) {
  const ctx = await newContext(browser, profile, storageState);
  const page = await ctx.newPage();
  await page.addInitScript(observe);
  const cdp = await throttle(ctx, page, profile);
  const priority = new Map();
  // Bytes transferidos de cada imagen (cabeceras incluidas), por petición: con la caché desactivada, todas van a la red.
  const imageBytes = new Map();
  cdp.on('Network.requestWillBeSent', (e) => {
    if (!priority.has(e.request.url)) priority.set(e.request.url, { initial: e.request.initialPriority, final: e.request.initialPriority, id: e.requestId });
    if (e.type === 'Image') imageBytes.set(e.requestId, 0);
  });
  cdp.on('Network.loadingFinished', (e) => {
    if (imageBytes.has(e.requestId)) imageBytes.set(e.requestId, e.encodedDataLength);
  });
  cdp.on('Network.resourceChangedPriority', (e) => {
    for (const p of priority.values()) if (p.id === e.requestId) p.final = e.newPriority;
  });
  const blocked = new Set();
  page.on('requestfailed', (r) => { if (/NAME_NOT_RESOLVED/.test(r.failure()?.errorText ?? '')) blocked.add(new URL(r.url()).host); });
  let dialogs = 0;

  await page.goto(new URL(route.path, APP).href, { waitUntil: 'networkidle', timeout: 120_000 });
  await page.waitForTimeout(settle);
  const data = await page.evaluate(() => ({
    perf: window.__perf,
    path: location.pathname,
    resources: performance.getEntriesByType('resource').map((e) => ({ name: e.name, start: e.startTime, end: e.responseEnd })),
  }));
  if (args.auth) dialogs = await page.getByRole('dialog', { name: 'Recompensa diaria' }).count();
  await ctx.close();

  const { lcp, shifts } = data.perf;
  const image = lcp?.url ? data.resources.find((r) => r.name === lcp.url) : null;
  // La petición de la API de la que depende el LCP: la indicada en la ruta o, si no, la última que termina antes
  // de que empiece la imagen (o antes del LCP, si es texto).
  const until = image?.start ?? lcp?.time ?? Infinity;
  const apiCandidates = data.resources.filter((r) => (route.apiPattern ? route.apiPattern.test(r.name) : r.name.startsWith(API_PREFIX) && r.end <= until));
  const api = apiCandidates.sort((a, b) => a.end - b.end).at(-1) ?? null;
  const prio = lcp?.url ? priority.get(lcp.url) : null;
  return {
    finalPath: data.path,
    cls: sessionMax(shifts),
    shifts,
    lcp: lcp && {
      ...lcp,
      priority: prio ? (prio.initial === prio.final ? prio.initial : `${prio.initial}→${prio.final}`) : null,
      imageStart: image?.start ?? null,
      imageEnd: image?.end ?? null,
      api: api ? api.name.slice(API.length) : null,
      apiEnd: api?.end ?? null,
    },
    images: { count: imageBytes.size, bytes: [...imageBytes.values()].reduce((sum, b) => sum + b, 0) },
    blockedHosts: [...blocked],
    rewardDialog: dialogs > 0,
  };
}

// ---------- Alturas ----------

async function heightsLoad(browser, profile, route, storageState) {
  const ctx = await newContext(browser, profile, storageState);
  const page = await ctx.newPage();
  await throttle(ctx, page, profile);
  const gates = holds.map(() => {
    let release;
    const promise = new Promise((resolve) => { release = resolve; });
    return { promise, release };
  });
  for (const [i, pattern] of holds.entries()) {
    await page.route((url) => pattern.test(url.href), async (r) => {
      await gates[i].promise;
      await r.fallback();
    });
  }
  const measure = (label) => page.evaluate(({ selectors, label }) => {
    const round = (n) => Math.round(n * 10) / 10;
    const footer = document.querySelector('footer');
    return {
      phase: label,
      blocks: Object.fromEntries(selectors.map((sel) => [sel, [...document.querySelectorAll(sel)].slice(0, 30).map((el) => round(el.getBoundingClientRect().height))])),
      footerTop: footer ? Math.round(footer.getBoundingClientRect().top + window.scrollY) : null,
      documentHeight: document.documentElement.scrollHeight,
      viewportHeight: window.innerHeight,
    };
  }, { selectors: args.selector, label });

  await page.goto(new URL(route.path, APP).href, { waitUntil: 'load', timeout: 120_000 });
  const phases = [];
  for (const i of holds.keys()) {
    await page.waitForTimeout(settle);
    phases.push(await measure(i === 0 ? `retenido: ${holdLabel(0)}` : `suelto: ${holdLabel(i - 1)}`));
    gates[i].release();
  }
  await page.waitForLoadState('networkidle', { timeout: 120_000 });
  await page.waitForTimeout(settle);
  phases.push(await measure('contenido'));
  await ctx.close();
  return { phases };
}

// ---------- Modales ----------

// Fotogramas que se miran tras abrir o cerrar un modal: las transiciones del `Modal` duran 250 ms al abrir y 200 ms
// al cerrar (styles/modal.css), con margen para lo que llega justo después.
const MODAL_WINDOW = 400;
const FRAME = 1000 / 60;

// En la página, antes que la SPA: cada fotograma (rAF), cada `showModal()`/`close()` de un `dialog.modal` (en la
// llamada, no en un MutationObserver, que llegaría después del render que la acompaña), los clics y los
// fotogramas largos (Long Animation Frames, de 50 ms o más) y desplazamientos de layout.
function observeModal() {
  const m = { events: [], frames: [], loafs: [], shifts: [] };
  window.__modal = m;
  const loop = () => {
    m.frames.push(performance.now());
    requestAnimationFrame(loop);
  };
  requestAnimationFrame(loop);
  const proto = HTMLDialogElement.prototype;
  for (const name of ['showModal', 'close']) {
    const original = proto[name];
    proto[name] = function patched(...rest) {
      if (!this.classList.contains('modal') || this.open !== (name === 'close')) return original.apply(this, rest);
      const event = { type: name === 'close' ? 'close' : 'open', t: performance.now(), animated: false };
      m.events.push(event);
      const result = original.apply(this, rest);
      // Si en el fotograma siguiente sigue en el documento y con una transición en curso: un diálogo que se desmonta
      // al cerrarse desaparece de golpe.
      requestAnimationFrame(() => {
        event.animated = this.isConnected && this.getAnimations().some((a) => a.playState === 'running');
      });
      return result;
    };
  }
  addEventListener('click', (e) => m.events.push({ type: 'input', t: e.timeStamp }), true);
  try {
    new PerformanceObserver((list) => {
      for (const e of list.getEntries()) {
        m.loafs.push({
          start: e.startTime,
          duration: e.duration,
          blocking: e.blockingDuration,
          // Desde que empiezan el estilo y el layout hasta que acaba el fotograma: lo que no es JavaScript.
          styleLayout: e.styleAndLayoutStart ? e.startTime + e.duration - e.styleAndLayoutStart : 0,
          scripts: e.scripts.slice().sort((a, b) => b.duration - a.duration).slice(0, 2).map((s) => `${s.sourceFunctionName || s.invoker || '?'} ${Math.round(s.duration)} ms`),
        });
      }
    }).observe({ type: 'long-animation-frame', buffered: true });
  } catch { /* sin LoAF: se miden solo los fotogramas */ }
  new PerformanceObserver((list) => {
    for (const e of list.getEntries()) m.shifts.push({ value: e.value, time: e.startTime, nodes: e.sources.map((s) => window.__describe(s.node)) });
  }).observe({ type: 'layout-shift', buffered: true });
}

// La recompensa diaria se abre sola al cargar si el usuario guardado no la ha recogido hoy: se borra la fecha del
// último reclamo y la respuesta se simula, así no se escribe nada en la base de datos y se abre en cada carga.
async function fakeDailyReward(page) {
  await page.addInitScript(() => {
    const raw = localStorage.getItem('kudos_session');
    const session = raw ? JSON.parse(raw) : null;
    if (!session?.state?.user) return;
    session.state.user.last_login_streak_date = null;
    localStorage.setItem('kudos_session', JSON.stringify(session));
  });
  await page.route((url) => url.pathname === '/api/profile/daily-claim', (r) => r.fulfill({
    json: {
      data: { status: 'claimed', kudos: 120, streak: 3 },
      meta: { server_date: '2000-01-01', is_new_record: false, kudos_awarded: 20, base_kudos: 20, multiplier: 1, is_critical: false },
    },
  }));
}

// Una fase (abrir o cerrar): los fotogramas desde el último antes de `t0` hasta el primero tras la ventana.
function modalPhase(data, event, input) {
  const t0 = event.t;
  const end = t0 + MODAL_WINDOW;
  const start = data.frames.filter((f) => f <= t0).at(-1) ?? t0;
  const after = data.frames.find((f) => f > end);
  const frames = [start, ...data.frames.filter((f) => f > t0 && f <= end), ...(after ? [after] : [])];
  const gaps = frames.slice(1).map((f, i) => f - frames[i]);
  const loafs = data.loafs.filter((l) => l.start < end && l.start + l.duration > start);
  const worst = loafs.reduce((a, b) => (!a || b.duration > a.duration ? b : a), null);
  const shifts = data.shifts.filter((s) => s.time >= start && s.time <= end);
  return {
    animated: event.animated,
    input: input != null ? event.t - input : null,
    firstFrame: frames[1] != null ? frames[1] - t0 : null,
    maxGap: gaps.length ? Math.max(...gaps) : null,
    dropped: gaps.reduce((sum, g) => sum + Math.max(0, Math.round(g / FRAME) - 1), 0),
    loafCount: loafs.length,
    loafMs: loafs.reduce((sum, l) => sum + l.duration, 0),
    worstLoaf: worst && { duration: worst.duration, styleLayout: worst.styleLayout, scripts: worst.scripts },
    shift: shifts.reduce((sum, s) => sum + s.value, 0),
    shiftNodes: [...new Set(shifts.flatMap((s) => s.nodes).filter(Boolean))],
  };
}

async function modalLoad(browser, profile, route, storageState) {
  const ctx = await newContext(browser, profile, storageState);
  const page = await ctx.newPage();
  await page.addInitScript(observeModal);
  await throttle(ctx, page, profile);
  if (!route.trigger) await fakeDailyReward(page);
  const open = page.locator('dialog.modal[open]');

  await page.goto(new URL(route.path, APP).href, { waitUntil: 'networkidle', timeout: 120_000 });
  if (route.trigger) {
    await page.waitForTimeout(settle);
    await page.getByRole('button', { name: route.trigger, exact: true }).first().click();
  }
  await open.waitFor({ timeout: 30_000 });
  await page.waitForTimeout(1000);
  await open.getByRole('button', { name: 'Cerrar modal' }).click();
  await page.waitForFunction(() => !document.querySelector('dialog.modal[open]'), null, { polling: 100 });
  await page.waitForTimeout(1000);
  const data = await page.evaluate(() => window.__modal);
  await ctx.close();

  const openEvent = data.events.find((e) => e.type === 'open');
  const closeEvent = data.events.find((e) => e.type === 'close' && e.t > openEvent.t);
  const inputBefore = (t) => data.events.filter((e) => e.type === 'input' && e.t <= t).at(-1)?.t ?? null;
  return {
    open: modalPhase(data, openEvent, route.trigger ? inputBefore(openEvent.t) : null),
    close: modalPhase(data, closeEvent, inputBefore(closeEvent.t)),
  };
}

// ---------- Medianas ----------

const median = (values) => {
  const v = values.filter((x) => typeof x === 'number' && Number.isFinite(x)).sort((a, b) => a - b);
  if (!v.length) return null;
  const mid = Math.floor(v.length / 2);
  return v.length % 2 ? v[mid] : (v[mid - 1] + v[mid]) / 2;
};

function summarizeLoads(loads) {
  const lcps = loads.map((l) => l.lcp?.time);
  const lcpMedian = median(lcps);
  // Los datos del elemento salen de la carga con el LCP más cercano a la mediana.
  const representative = loads.reduce((best, l) => (best === null || Math.abs((l.lcp?.time ?? Infinity) - lcpMedian) < Math.abs((best.lcp?.time ?? Infinity) - lcpMedian) ? l : best), null);
  const worst = loads.reduce((a, b) => (b.cls > a.cls ? b : a));
  const gap = (l) => (l.lcp?.imageStart != null && l.lcp?.apiEnd != null ? l.lcp.imageStart - l.lcp.apiEnd : null);
  return {
    cls: median(loads.map((l) => l.cls)),
    clsLoads: loads.map((l) => l.cls),
    clsWorstShifts: worst.shifts.filter((s) => s.value >= 0.001),
    lcp: lcpMedian,
    lcpLoads: lcps,
    lcpElement: representative.lcp,
    lcpElementsVary: new Set(loads.map((l) => l.lcp?.url ?? l.lcp?.element)).size > 1,
    apiEnd: median(loads.map((l) => l.lcp?.apiEnd)),
    imageStart: median(loads.map((l) => l.lcp?.imageStart)),
    imageAfterApi: median(loads.map(gap)),
    imageDownload: median(loads.map((l) => (l.lcp?.imageEnd != null && l.lcp?.imageStart != null ? l.lcp.imageEnd - l.lcp.imageStart : null))),
    imageBytes: median(loads.map((l) => l.images.bytes)),
    imageCount: median(loads.map((l) => l.images.count)),
    finalPaths: [...new Set(loads.map((l) => l.finalPath))],
    blockedHosts: [...new Set(loads.flatMap((l) => l.blockedHosts))],
    rewardDialog: loads.some((l) => l.rewardDialog),
  };
}

function summarizeHeights(loads) {
  return loads[0].phases.map((phase, p) => {
    const same = (sel) => loads.every((l) => l.phases[p].blocks[sel].length === phase.blocks[sel].length);
    return {
      phase: phase.phase,
      blocks: Object.fromEntries(Object.keys(phase.blocks).map((sel) => [sel, same(sel)
        ? phase.blocks[sel].map((_, i) => median(loads.map((l) => l.phases[p].blocks[sel][i])))
        : phase.blocks[sel]])),
      inconsistent: Object.keys(phase.blocks).filter((sel) => !same(sel)),
      footerTop: median(loads.map((l) => l.phases[p].footerTop)),
      documentHeight: median(loads.map((l) => l.phases[p].documentHeight)),
      viewportHeight: phase.viewportHeight,
    };
  });
}

function summarizeModal(loads) {
  const phase = (key) => {
    const p = loads.map((l) => l[key]);
    const worst = p.reduce((a, b) => (b.loafMs > a.loafMs ? b : a));
    return {
      animated: p.filter((x) => x.animated).length,
      input: median(p.map((x) => x.input)),
      firstFrame: median(p.map((x) => x.firstFrame)),
      maxGap: median(p.map((x) => x.maxGap)),
      dropped: median(p.map((x) => x.dropped)),
      droppedLoads: p.map((x) => x.dropped),
      loafCount: median(p.map((x) => x.loafCount)),
      loafMs: median(p.map((x) => x.loafMs)),
      shift: median(p.map((x) => x.shift)),
      worstLoaf: worst.worstLoaf,
    };
  };
  return { open: phase('open'), close: phase('close') };
}

// ---------- Markdown ----------

const fmt = (n, digits = 0) => (n == null ? '—' : new Intl.NumberFormat('es-ES', { minimumFractionDigits: digits, maximumFractionDigits: digits, useGrouping: 'always' }).format(n));
const signed = (n, digits = 0) => (n == null ? '—' : `${n > 0 ? '+' : ''}${fmt(n, digits)}`);
const cell = (s) => String(s ?? '—').replace(/\|/g, '\\|');
const shortUrl = (url) => (url ? url.split('/').pop().split('?')[0] : null);
const shortApi = (path) => (path ? path.replace(/\?.*/, '?…') : 'sin API');
const elementLabel = (e) => {
  if (!e) return '—';
  if (e.url) return `\`${e.element}\` ${shortUrl(e.url)}`;
  return `\`${e.element}\`${e.text ? ` «${e.text}»` : ''}`;
};
const imageChain = (s) => (s.lcpElement?.url
  ? `${s.lcpElement.priority ?? '?'} · ${s.lcpElement.loading ?? '-'}/${s.lcpElement.fetchpriority ?? '-'} · ${shortApi(s.lcpElement.api)} ${fmt(s.apiEnd)} → img ${fmt(s.imageStart)} (${signed(s.imageAfterApi)}), descarga ${fmt(s.imageDownload)}`
  : `${shortApi(s.lcpElement?.api)} ${fmt(s.apiEnd)}`);
const shiftLabel = (s) => `${fmt(s.value, 4)} a ${fmt(s.time)} ms: ${s.sources.slice(0, 3).map((src) => `\`${src.node}\` y ${src.y[0]}→${src.y[1]}, h ${src.height[0]}→${src.height[1]}`).join('; ')}`;
const worstShifts = (s) => {
  const top = [...s.clsWorstShifts].sort((a, b) => b.value - a.value).slice(0, 3);
  return top.length ? top.map(shiftLabel).join('<br>') : '—';
};

function markdown(results, meta) {
  const lines = [];
  const buildText = meta.builds.map((b) => `\`${b.label}\``).join(' frente a ');
  lines.push(`Medición: ${meta.modes.join(', ')} · ${buildText} · API ${meta.apiKind} (${meta.apiUrl})${meta.session ? ' con sesión' : ''} · mediana de ${meta.runs} cargas en frío · Chromium ${meta.chromium}`);
  lines.push('');
  const keyed = (r) => `${r.route}|${r.profile}`;
  const [base, head] = meta.builds.map((b) => results.filter((r) => r.build === b.label));
  const pairs = head ? head.map((h) => [base.find((b) => keyed(b) === keyed(h)), h]) : base.map((b) => [null, b]);
  const compare = Boolean(head);

  if (meta.modes.includes('cls')) {
    lines.push('**CLS** (ventana de sesión máxima)', '');
    if (compare) {
      lines.push(`| Ruta | Perfil | ${cell(meta.builds[0].label)} | ${cell(meta.builds[1].label)} | Δ | Desplazamientos de la peor carga (${cell(meta.builds[1].label)}) |`, '|---|---|---|---|---|---|');
      for (const [a, b] of pairs) lines.push(`| ${cell(b.path)} | ${b.profile} | ${fmt(a.summary.cls, 4)} | ${fmt(b.summary.cls, 4)} | ${signed(b.summary.cls - a.summary.cls, 4)} | ${worstShifts(b.summary)} |`);
    } else {
      lines.push('| Ruta | Perfil | CLS | Cargas | Desplazamientos de la peor carga |', '|---|---|---|---|---|');
      for (const [, b] of pairs) lines.push(`| ${cell(b.path)} | ${b.profile} | ${fmt(b.summary.cls, 4)} | ${b.summary.clsLoads.map((v) => fmt(v, 4)).join(' ')} | ${worstShifts(b.summary)} |`);
    }
    lines.push('');
  }

  if (meta.modes.includes('lcp')) {
    lines.push('**LCP** (ms desde el inicio de la navegación; prioridad inicial→final de la imagen, `loading`/`fetchpriority`, fin de la API de referencia → inicio de la imagen)', '');
    if (compare) {
      lines.push(`| Ruta | Perfil | ${cell(meta.builds[0].label)} | ${cell(meta.builds[1].label)} | Δ | Elemento | Imagen y API (${cell(meta.builds[0].label)}) | Imagen y API (${cell(meta.builds[1].label)}) |`, '|---|---|---|---|---|---|---|---|');
      for (const [a, b] of pairs) {
        const ea = elementLabel(a.summary.lcpElement);
        const eb = elementLabel(b.summary.lcpElement);
        lines.push(`| ${cell(b.path)} | ${b.profile} | ${fmt(a.summary.lcp)} | ${fmt(b.summary.lcp)} | ${signed(b.summary.lcp - a.summary.lcp)} | ${cell(ea === eb ? eb : `${ea} → ${eb}`)} | ${cell(imageChain(a.summary))} | ${cell(imageChain(b.summary))} |`);
      }
    } else {
      lines.push('| Ruta | Perfil | LCP | Cargas | Elemento | Imagen y API |', '|---|---|---|---|---|---|');
      for (const [, b] of pairs) lines.push(`| ${cell(b.path)} | ${b.profile} | ${fmt(b.summary.lcp)} | ${b.summary.lcpLoads.map((v) => fmt(v)).join(' ')} | ${cell(elementLabel(b.summary.lcpElement))}${b.summary.lcpElementsVary ? ' (varía)' : ''} | ${cell(imageChain(b.summary))} |`);
    }
    lines.push('');
  }

  if (meta.modes.includes('bytes')) {
    const kb = (s) => `${fmt(s.imageBytes / 1024)} kB (${fmt(s.imageCount)})`;
    lines.push('**Imágenes** (kB transferidos, cabeceras incluidas, y número de imágenes; mediana)', '');
    if (compare) {
      lines.push(`| Ruta | Perfil | ${cell(meta.builds[0].label)} | ${cell(meta.builds[1].label)} | Δ kB |`, '|---|---|---|---|---|');
      for (const [a, b] of pairs) lines.push(`| ${cell(b.path)} | ${b.profile} | ${kb(a.summary)} | ${kb(b.summary)} | ${signed((b.summary.imageBytes - a.summary.imageBytes) / 1024)} |`);
    } else {
      lines.push('| Ruta | Perfil | Imágenes |', '|---|---|---|');
      for (const [, b] of pairs) lines.push(`| ${cell(b.path)} | ${b.profile} | ${kb(b.summary)} |`);
    }
    lines.push('');
  }

  if (meta.modes.includes('heights')) {
    lines.push('**Alturas** (px; mediana de cada bloque, en el orden del documento)', '');
    lines.push(`| Ruta | Perfil |${compare ? ' Build |' : ''} Fase | ${meta.selectors.map(cell).join(' | ')} | Pie (top) | Documento |`);
    lines.push(`|---|---|${compare ? '---|' : ''}---|${meta.selectors.map(() => '---|').join('')}---|---|`);
    for (const [a, b] of pairs) {
      for (const r of [a, b].filter(Boolean)) {
        for (const phase of r.summary) {
          const blocks = meta.selectors.map((sel) => `${phase.blocks[sel].map((h) => fmt(h, 1)).join(' · ') || '—'}${phase.inconsistent.includes(sel) ? ' (varía)' : ''}`);
          lines.push(`| ${cell(r.path)} | ${r.profile} |${compare ? ` ${cell(r.build)} |` : ''} ${cell(phase.phase)} | ${blocks.map(cell).join(' | ')} | ${fmt(phase.footerTop)} | ${fmt(phase.documentHeight)} |`);
        }
      }
    }
    lines.push('');
  }

  if (meta.modes.includes('modal')) {
    lines.push(`**Modales** (mediana; ms salvo los recuentos; fotogramas de los ${MODAL_WINDOW} ms que siguen a \`showModal()\` o \`close()\`. Animada: cargas en las que el diálogo tiene una transición en curso en el fotograma siguiente. Entrada: del clic a esa llamada. Primer fotograma: de la llamada al siguiente fotograma. Perdidos: los fotogramas de 60 Hz que faltan en esa ventana. LoAF: fotogramas de 50 ms o más que la tocan, y el peor de la peor carga con su parte de estilo y layout)`, '');
    lines.push(`| Ruta | Perfil |${compare ? ' Build |' : ''} Fase | Animada | Entrada | Primer fotograma | Hueco máx. | Perdidos (cargas) | LoAF | Desplazamiento | Peor LoAF |`);
    lines.push(`|---|---|${compare ? '---|' : ''}---|---|---|---|---|---|---|---|---|`);
    for (const [a, b] of pairs) {
      for (const r of [a, b].filter(Boolean)) {
        for (const [key, label] of [['open', 'abrir'], ['close', 'cerrar']]) {
          const p = r.summary[key];
          const loaf = p.worstLoaf ? `${fmt(p.worstLoaf.duration)} (estilo y layout ${fmt(p.worstLoaf.styleLayout)}): ${p.worstLoaf.scripts.join('; ') || 'sin scripts'}` : '—';
          lines.push(`| ${cell(r.route)} | ${r.profile} |${compare ? ` ${cell(r.build)} |` : ''} ${label} | ${p.animated}/${p.droppedLoads.length} | ${fmt(p.input)} | ${fmt(p.firstFrame)} | ${fmt(p.maxGap)} | ${fmt(p.dropped)} (${p.droppedLoads.join(' ')}) | ${fmt(p.loafCount)} · ${fmt(p.loafMs)} | ${fmt(p.shift, 4)} | ${cell(loaf)} |`);
        }
      }
    }
    lines.push('');
  }

  const warnings = [];
  for (const r of results) {
    if (r.summary.finalPaths && r.summary.finalPaths.some((p) => p !== r.path.split('?')[0])) warnings.push(`${r.build} ${r.profile} ${r.route} termina en ${r.summary.finalPaths.join(', ')}`);
    if (r.summary.rewardDialog) warnings.push(`${r.build} ${r.profile} ${r.route}: se abrió la recompensa diaria`);
  }
  const blocked = [...new Set(results.flatMap((r) => r.summary.blockedHosts ?? []))];
  if (blocked.length) warnings.push(`peticiones cortadas a otros hosts: ${blocked.join(', ')}`);
  if (warnings.length) lines.push(...warnings.map((w) => `> Aviso: ${w}`), '');
  return lines.join('\n');
}

// ---------- Principal ----------

const browser = await chromium.launch({ args: launchArgs });
const chromiumVersion = browser.version();
const results = [];
let session = null;
try {
  for (const build of builds) {
    console.error(`[${build.label}] compilando contra ${API}…`);
    await buildApp(build);
  }
  for (const build of builds) {
    const stop = await startPreview(build);
    try {
      if (args.auth && !session) {
        session = await createSession(browser);
        console.error(`sesión iniciada con ${session.user} (base de datos de los E2E)`);
      }
      for (const profile of profiles) {
        for (const route of routes) {
          const loads = [];
          for (let i = 0; i < runs; i++) {
            if (modes.includes('heights')) loads.push(await heightsLoad(browser, profile, route, session?.state));
            else if (modes.includes('modal')) loads.push(await modalLoad(browser, profile, route, session?.state));
            else loads.push(await coldLoad(browser, profile, route, session?.state));
          }
          const summary = modes.includes('heights') ? summarizeHeights(loads)
            : modes.includes('modal') ? summarizeModal(loads) : summarizeLoads(loads);
          const extra = route.apiPattern?.source ?? route.trigger;
          const routeLabel = extra ? `${route.path}=${extra}` : (modes.includes('modal') ? `${route.path} (recompensa diaria)` : route.path);
          results.push({ build: build.label, profile, route: routeLabel, path: route.path, summary, loads });
          console.error(`[${build.label}] ${profile} ${route.path}: hecho`);
        }
      }
    } finally {
      await stop();
    }
  }
} finally {
  await browser.close();
}

const meta = {
  date: new Date().toISOString(),
  modes,
  builds,
  apiKind: args['api-kind'],
  apiUrl: API,
  appUrl: APP.origin,
  session: Boolean(session),
  profiles: Object.fromEntries(profiles.map((p) => [p, PROFILES[p]])),
  runs,
  settle,
  selectors: args.selector,
  holds: modes.includes('heights') ? holdSources : undefined,
  chromium: chromiumVersion,
};
const md = markdown(results, meta);
const stamp = meta.date.replace(/[-:]/g, '').replace('T', '-').slice(0, 15);
mkdirSync(args.out, { recursive: true });
writeFileSync(`${args.out}/medicion-${stamp}.json`, `${JSON.stringify({ meta, results }, null, 2)}\n`);
writeFileSync(`${args.out}/medicion-${stamp}.md`, `${md}\n`);
console.log(md);
console.error(`Guardado: medicion-${stamp}.json y medicion-${stamp}.md`);
