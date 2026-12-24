/**
 * Verificación visual automática de la SPA con Playwright: para cada ruta, ancho y tema abre la página, hace una
 * captura a página completa y comprueba errores de JS y de consola, desbordamiento horizontal, número de `h1`,
 * contraste del texto (WCAG: 4,5:1 y 3:1 en texto grande) y el anillo de foco de los 15 primeros Tab (≥ 3:1).
 * No se lanza a mano: `scripts/visual-check.sh` lo ejecuta en la imagen de Playwright para no instalar nada en el host.
 *
 * Argumentos (`--k v` o `--k=v`):
 *   --routes   obligatorio. Lista separada por comas, o un `.json` con un array de rutas (`"/x"` o
 *              `{ "path": "/x", "auth": true, "name": "opcional", "click": "selector", "mocks": [...], "clock": "…",
 *              "expectConsole": ["…"], "expectText": ["…"] }`).
 *              `click`: selector (o array de selectores, que se pulsan en orden) que se pulsa tras cargar
 *              (p. ej. una pestaña o un modal); el Tab empieza ahí.
 *              `mocks`: array de `{ "url": "**\/api/x", "method": "POST", "status": 200, "expectCalls": 1, "json": {…} }`; responde la
 *              petición sin llegar al backend (`method` y `status` son opcionales; sin `method` vale cualquiera).
 *              `delay` (opcional, entero ≥ 0, en ms): la respuesta simulada espera ese tiempo; sirve para fotografiar el
 *              estado de carga (p. ej. `"delay": 30000`). Si una ruta tiene algún mock con `delay`, la carga espera a
 *              `load` (no a `networkidle`, que esperaría a la respuesta) y después 1,5 s.
 *              `expectCalls` (opcional, entero ≥ 0) es el número exacto de peticiones que debe responder ese mock;
 *              si responde otro número, la fila falla y la diferencia va a `callMismatches` de `report.json`.
 *              `clock`: fecha ISO que fija `Date` (los temporizadores siguen corriendo).
 *              `expectConsole`: array de cadenas; un `console.error` que contenga alguna no cuenta como fallo (p. ej.
 *              el «Failed to load resource» de un 404 intencionado) y va a `expectedConsole` en `report.json`.
 *              `expectText`: cadena o array de cadenas que deben verse en la página (sin distinguir mayúsculas, porque
 *              `innerText` aplica `text-transform`); si falta alguna, la fila falla.
 *              `dialog`: `true` si tras los `click` queda abierto un diálogo modal. Además comprueba que el foco entra
 *              en él, que se nombra con `aria-labelledby`, que cabe en la ventana, que el Tab no sale, que el fondo no se
 *              desplaza con la rueda, que Escape lo cierra y que el foco vuelve al último elemento pulsado fuera del
 *              diálogo (o, si ya no existe, no queda en `body`). `aria-describedby` solo se anota. Si el diálogo se abre
 *              solo, sin disparador, no se comprueba la vuelta del foco.
 *   --base     URL del frontend (por defecto http://localhost:5174).
 *   --widths   anchos en px (por defecto 360,768,1440). --height: alto del viewport (por defecto 900).
 *   --themes   `current` (por defecto, no toca nada), `all` (4 paletas × claro/oscuro) o una lista `azulejo-dark,…`.
 *   --out      carpeta de salida: capturas, report.json y storageState.json, que lleva la sesión y no se sube al repo. Por
 *              defecto, .claude/ciclo/visual-check/ (la pone visual-check.sh), que git ignora.
 *   --auth     (bandera) las rutas de la lista van con sesión.
 *
 * `report.json` incluye, por fila, `focus.order` (los elementos que recorre el Tab, en orden), `dialog.failures` y
 * `contrast.skipped`: los textos sobre una imagen o un degradado, que no se pueden medir y se miran en la captura.
 *
 * La sesión usa KUDOS_VISUAL_EMAIL (por defecto admin@kudos.com) y KUDOS_VISUAL_PASSWORD.
 *
 * Códigos de salida: 0 = todo bien, 1 = alguna comprobación falla, 2 = error de la herramienta (argumentos, login
 * o servidor caído).
 */
import { mkdir, readFile, stat, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { parseArgs } from 'node:util';
import { chromium } from '@playwright/test';

const PALETTES = ['azulejo', 'original', 'taquilla', 'videoclub'];
const MODES = ['light', 'dark'];
const ALL_THEMES = PALETTES.flatMap((palette) => MODES.map((mode) => `${palette}-${mode}`));

class ToolError extends Error {}

const OPTIONS = {
  routes: { type: 'string' },
  base: { type: 'string', default: 'http://localhost:5174' },
  widths: { type: 'string', default: '360,768,1440' },
  height: { type: 'string', default: '900' },
  themes: { type: 'string', default: 'current' },
  out: { type: 'string' },
  auth: { type: 'boolean', default: false },
};

const readArgs = () => {
  try {
    return parseArgs({ options: OPTIONS }).values;
  } catch (e) {
    throw new ToolError(e.message);
  }
};

const parseNumberList = (value, name) => {
  const list = value.split(',').map((n) => Number(n.trim()));
  if (list.some((n) => !Number.isFinite(n) || n <= 0)) {
    throw new ToolError(`--${name} no es válido: «${value}» (lista de números separados por comas)`);
  }
  return list;
};

const parseThemes = (value) => {
  if (value === 'current') return ['current'];
  if (value === 'all') return ALL_THEMES;
  const list = value.split(',').map((t) => t.trim()).filter(Boolean);
  const invalid = list.filter((t) => !ALL_THEMES.includes(t));
  if (!list.length || invalid.length) {
    throw new ToolError(
      `--themes no es válido: «${invalid.join(', ') || value}». Usa current, all o una lista de ${ALL_THEMES.join(', ')}`,
    );
  }
  return list;
};

const loadRoutes = async (value, authDefault) => {
  if (!value) throw new ToolError('Falta --routes (lista separada por comas o archivo .json)');
  let items;
  const isJsonFile = value.endsWith('.json') && (await stat(value).then((s) => s.isFile()).catch(() => false));
  if (isJsonFile) {
    let parsed;
    try {
      parsed = JSON.parse(await readFile(value, 'utf8'));
    } catch (e) {
      throw new ToolError(`No se pudo leer ${value}: ${e.message}`);
    }
    if (!Array.isArray(parsed)) throw new ToolError(`${value} debe ser un array de rutas`);
    items = parsed;
  } else {
    items = value.split(',').map((r) => r.trim()).filter(Boolean);
  }
  const routes = items.map((item) => {
    const route = typeof item === 'string' ? { path: item } : item;
    if (!route || typeof route.path !== 'string' || !route.path) throw new ToolError('Ruta no válida en --routes');
    const path = route.path.startsWith('/') ? route.path : `/${route.path}`;
    const click = route.click ? [].concat(route.click) : [];
    if (click.some((selector) => typeof selector !== 'string' || !selector)) {
      throw new ToolError(`«click» de ${path} debe ser un selector o un array de selectores (cadenas)`);
    }
    const mocks = route.mocks ?? [];
    if (!Array.isArray(mocks) || mocks.some((mock) => !mock || typeof mock.url !== 'string' || !mock.url)) {
      throw new ToolError(`«mocks» de ${path} debe ser un array de objetos con «url»`);
    }
    if (mocks.some((mock) => mock.expectCalls !== undefined && !(Number.isInteger(mock.expectCalls) && mock.expectCalls >= 0))) {
      throw new ToolError(`«expectCalls» de un mock de ${path} debe ser un entero mayor o igual que 0`);
    }
    if (mocks.some((mock) => mock.delay !== undefined && !(Number.isInteger(mock.delay) && mock.delay >= 0))) {
      throw new ToolError(`«delay» de un mock de ${path} debe ser un entero mayor o igual que 0`);
    }
    if (route.clock !== undefined && Number.isNaN(new Date(route.clock).getTime())) {
      throw new ToolError(`«clock» de ${path} no es una fecha válida: «${route.clock}»`);
    }
    const expectConsole = route.expectConsole ?? [];
    if (!Array.isArray(expectConsole) || expectConsole.some((text) => typeof text !== 'string' || !text)) {
      throw new ToolError(`«expectConsole» de ${path} debe ser un array de cadenas`);
    }
    const expectText = route.expectText ? [].concat(route.expectText) : [];
    if (expectText.some((text) => typeof text !== 'string' || !text)) {
      throw new ToolError(`«expectText» de ${path} debe ser una cadena o un array de cadenas`);
    }
    if (route.dialog !== undefined && typeof route.dialog !== 'boolean') {
      throw new ToolError(`«dialog» de ${path} debe ser true o false`);
    }
    return {
      path, auth: route.auth ?? authDefault, name: route.name || slugify(path), click, mocks, clock: route.clock ?? null,
      expectConsole, expectText, dialog: route.dialog === true,
    };
  });
  if (!routes.length) throw new ToolError('--routes no tiene ninguna ruta');
  return routes;
};

const slugify = (path) => {
  if (path === '/') return 'home';
  const slug = path.replace(/^\//, '').toLowerCase().replace(/[^a-z0-9]/g, '-').replace(/-+/g, '-');
  return slug || 'home';
};

// Lo que recibe `page.evaluate` se ejecuta en el navegador: no puede usar nada del ámbito de Node. Lo que comparten esas
// funciones se instala antes en cada página, en `window.__visual`.
const installHelpers = () => {
  const canvas = document.createElement('canvas');
  canvas.width = 1;
  canvas.height = 1;
  const ctx = canvas.getContext('2d', { willReadFrequently: true });
  const colorCache = new Map();
  // Cualquier sintaxis de CSS (rgb, oklch, color()) se normaliza pasándola por un canvas.
  const parse = (color) => {
    if (colorCache.has(color)) return colorCache.get(color);
    ctx.clearRect(0, 0, 1, 1);
    ctx.fillStyle = '#000';
    ctx.fillStyle = color;
    ctx.fillRect(0, 0, 1, 1);
    const [r, g, b, a] = ctx.getImageData(0, 0, 1, 1).data;
    const parsed = { r, g, b, a: a / 255 };
    colorCache.set(color, parsed);
    return parsed;
  };
  const over = (top, base) => ({
    r: top.r * top.a + base.r * (1 - top.a),
    g: top.g * top.a + base.g * (1 - top.a),
    b: top.b * top.a + base.b * (1 - top.a),
    a: 1,
  });
  const luminance = ({ r, g, b }) => {
    const [R, G, B] = [r, g, b].map((v) => {
      const c = v / 255;
      return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * R + 0.7152 * G + 0.0722 * B;
  };
  const ratio = (a, b) => {
    const [l1, l2] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return Math.round(((l1 + 0.05) / (l2 + 0.05)) * 100) / 100;
  };
  const describe = (el) => {
    const classes = (el.getAttribute('class') || '').split(/\s+/).filter(Boolean).slice(0, 3);
    return `${el.tagName.toLowerCase()}${el.id ? `#${el.id}` : ''}${classes.map((c) => `.${c}`).join('')}`;
  };
  // Sube por los ancestros acumulando fondos hasta el primero opaco. `image`: alguno lleva un degradado o una imagen.
  const background = (el) => {
    const layers = [];
    let base = { r: 255, g: 255, b: 255, a: 1 };
    let image = false;
    for (let node = el; node; node = node.parentElement) {
      const cs = getComputedStyle(node);
      if (cs.backgroundImage !== 'none') image = true;
      const bg = parse(cs.backgroundColor);
      if (bg.a > 0) layers.push(bg);
      if (bg.a >= 1) break;
    }
    if (layers.length && layers[layers.length - 1].a >= 1) base = layers.pop();
    return { color: layers.reduceRight((acc, layer) => over(layer, acc), base), image };
  };
  window.__visual = { parse, over, ratio, describe, background };
};

const checkImages = async () => {
  const imgs = [...document.querySelectorAll('img')];
  imgs.forEach((img) => {
    if (img.loading === 'lazy') img.loading = 'eager';
  });
  const decoded = Promise.all(imgs.map((img) => img.decode().catch(() => {})));
  await Promise.race([decoded, new Promise((resolve) => setTimeout(resolve, 5000))]);
};

const checkLayout = () => {
  const root = document.documentElement;
  const overflow = root.scrollWidth > root.clientWidth + 1;
  const offenders = [];
  if (overflow) {
    for (const el of document.body.querySelectorAll('*')) {
      const rect = el.getBoundingClientRect();
      if (rect.width > 0 && rect.right > root.clientWidth + 1) {
        offenders.push(window.__visual.describe(el));
        if (offenders.length >= 5) break;
      }
    }
  }
  // Con un diálogo modal abierto la página de detrás está inerte: el `h1` que cuenta es el del diálogo.
  const scope = document.querySelector('dialog:modal') ?? document;
  const h1Count = [...scope.querySelectorAll('h1')].filter((h) => h.checkVisibility()).length;
  return { overflow, offenders, h1Count, scrollWidth: root.scrollWidth, clientWidth: root.clientWidth };
};

const checkContrast = () => {
  const { parse, over, ratio, describe, background } = window.__visual;
  const fmt = ({ r, g, b }) => `rgb(${Math.round(r)}, ${Math.round(g)}, ${Math.round(b)})`;

  // Una imagen, un degradado o un fondo que no es de un ancestro (p. ej. una capa absoluta detrás del texto) hace
  // que el fondo real no sea el de la cadena de ancestros: ese texto no se puede medir.
  const hasLayerBehind = (el, rect) => {
    const stack = document.elementsFromPoint(rect.left + rect.width / 2, rect.top + rect.height / 2);
    const own = stack.findIndex((n) => n === el || el.contains(n));
    // Fuera del viewport no hay nada que mirar: no se puede medir.
    if (!stack.length) return true;
    // Si el propio elemento no aparece, el texto está recortado o tapado (o es pointer-events: none): no se puede medir.
    if (own === -1) return true;
    return stack.slice(own + 1).some((n) => {
      if (n.contains(el)) return false;
      if (['IMG', 'VIDEO', 'CANVAS', 'PICTURE'].includes(n.tagName)) return true;
      const cs = getComputedStyle(n);
      return cs.backgroundImage !== 'none' || parse(cs.backgroundColor).a > 0;
    });
  };

  const failures = new Map();
  let checked = 0;
  let skipped = 0;
  const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  const range = document.createRange();
  for (let node = walker.nextNode(); node; node = walker.nextNode()) {
    const text = node.textContent.replace(/\s+/g, ' ').trim();
    const el = node.parentElement;
    if (!text || !el) continue;
    if (!el.checkVisibility({ opacityProperty: true, visibilityProperty: true })) continue;
    if (el.closest(':disabled, [aria-disabled="true"], script, style, noscript')) continue;
    // Los textos `sr-only` miden 1 px pero su contenido desborda: se descartan por el tamaño del elemento.
    const box = el.getBoundingClientRect();
    if (box.width <= 1 || box.height <= 1) continue;
    range.selectNodeContents(node);
    let rect = [...range.getClientRects()].find((r) => r.width > 1 && r.height > 1);
    if (!rect) continue;
    // `elementsFromPoint` solo ve lo que está en el viewport (también el de los contenedores con scroll horizontal).
    if (rect.top < 0 || rect.bottom > window.innerHeight || rect.left < 0 || rect.right > window.innerWidth) {
      el.scrollIntoView({ block: 'center', inline: 'center', behavior: 'instant' });
      rect = [...range.getClientRects()].find((r) => r.width > 1 && r.height > 1) || rect;
    }

    const { color: bg, image } = background(el);
    if (image || hasLayerBehind(el, rect)) {
      skipped += 1;
      continue;
    }
    const cs = getComputedStyle(el);
    const fg = over(parse(cs.color), bg);
    const fontSize = parseFloat(cs.fontSize);
    const fontWeight = parseInt(cs.fontWeight, 10) || 400;
    const large = fontSize >= 24 || (fontSize >= 18.66 && fontWeight >= 700);
    const required = large ? 3 : 4.5;
    const value = ratio(fg, bg);
    checked += 1;
    if (value >= required) continue;
    const key = `${fmt(fg)}|${fmt(bg)}|${text}`;
    if (!failures.has(key)) {
      failures.set(key, {
        text: text.slice(0, 40),
        element: describe(el),
        fg: fmt(fg),
        bg: fmt(bg),
        ratio: value,
        required,
        fontSize,
        fontWeight,
      });
    }
  }
  window.scrollTo({ top: 0, behavior: 'instant' });
  return { checked, skipped, failedCount: failures.size, failures: [...failures.values()].slice(0, 50) };
};

// Un Tab: lee el estado de foco del elemento activo y lo deja enfocado para que el siguiente Tab siga desde ahí.
const inspectFocus = (isFirst) => {
  const el = document.activeElement;
  if (!el || el === document.body || el === document.documentElement) return { stop: true };
  if (!isFirst && el === window.__firstFocused) return { stop: true };
  if (isFirst) window.__firstFocused = el;

  const read = () => {
    const cs = getComputedStyle(el);
    return {
      outlineStyle: cs.outlineStyle,
      outlineWidth: cs.outlineWidth,
      outlineColor: cs.outlineColor,
      boxShadow: cs.boxShadow,
    };
  };
  const withFocus = read();
  el.blur();
  const without = read();
  el.focus();

  const { parse, over, ratio, describe, background } = window.__visual;
  const desc = describe(el);
  const label = (el.getAttribute('aria-label') || el.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 40);
  const outlineVisible =
    withFocus.outlineStyle !== 'none' &&
    parseFloat(withFocus.outlineWidth) > 0 &&
    (withFocus.outlineStyle !== without.outlineStyle ||
      withFocus.outlineWidth !== without.outlineWidth ||
      withFocus.outlineColor !== without.outlineColor);
  const shadowChanged = withFocus.boxShadow !== 'none' && withFocus.boxShadow !== without.boxShadow;
  if (!outlineVisible && !shadowChanged) return { stop: false, desc, label, indicator: false };

  const bg = background(el.parentElement || el).color;
  const colors = [];
  if (outlineVisible) colors.push(withFocus.outlineColor);
  if (shadowChanged) colors.push(...(withFocus.boxShadow.match(/(rgba?|hsla?|oklch|oklab|lab|lch|color)\([^)]*\)/g) || []));
  const ratios = colors.map((c) => ratio(over(parse(c), bg), bg));
  return { stop: false, desc, label, indicator: true, ratio: ratios.length ? Math.max(...ratios) : 0 };
};

// Estado de un diálogo recién abierto: foco dentro, nombre accesible y que cabe en la ventana.
const inspectDialogOpen = () => {
  const dialog = document.querySelector('dialog:modal');
  if (!dialog) return { found: false };
  const textOf = (ids) =>
    ids.split(/\s+/).filter(Boolean).map((id) => document.getElementById(id)?.textContent.trim() ?? '').join('').trim();
  const labelledBy = dialog.getAttribute('aria-labelledby');
  const describedBy = dialog.getAttribute('aria-describedby');
  const rect = dialog.getBoundingClientRect();
  return {
    found: true,
    focusInside: dialog.contains(document.activeElement),
    labelled: Boolean(labelledBy && textOf(labelledBy)),
    described: describedBy ? Boolean(textOf(describedBy)) : null,
    fits: rect.top >= 0 && rect.bottom <= window.innerHeight + 1,
  };
};

const isRefused = (e) => String(e.message).includes('ERR_CONNECTION_REFUSED');
const notRunning = (base) => new ToolError(`No responde ${base}: levanta el frontend (docker compose up en Frontend/)`);

// Inicia sesión en el formulario y guarda las cookies y el almacenamiento en `storagePath`.
const saveSession = async (browser, { base, height, storagePath, email, password }) => {
  const context = await browser.newContext({ viewport: { width: 1440, height }, reducedMotion: 'reduce' });
  try {
    const page = await context.newPage();
    try {
      await page.goto(`${base}/login`, { waitUntil: 'networkidle', timeout: 30000 });
    } catch (e) {
      if (isRefused(e)) throw notRunning(base);
      throw new ToolError(`No se pudo iniciar sesión con ${email}`);
    }
    try {
      await page.fill('input[name="username"]', email);
      await page.fill('input[name="password"]', password);
      await page.click('button[type="submit"]');
      await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 20000 });
    } catch {
      throw new ToolError(`No se pudo iniciar sesión con ${email}`);
    }
    await context.storageState({ path: storagePath });
  } finally {
    await context.close();
  }
};

// Una fila del informe: una ruta en un ancho y un tema, en un contexto nuevo.
const checkRoute = async (browser, route, { base, width, height, theme, out, storagePath }) => {
  const colorScheme = theme === 'current' ? undefined : theme.split('-')[1];
  const context = await browser.newContext({
    viewport: { width, height },
    reducedMotion: 'reduce',
    colorScheme,
    deviceScaleFactor: 1,
    storageState: route.auth ? storagePath : undefined,
  });
  await context.addInitScript(installHelpers);
  if (theme !== 'current') {
    const [palette, mode] = theme.split('-');
    // Es la clave que lee el script anti-parpadeo de index.html, que se ejecuta antes del primer pintado.
    await context.addInitScript(
      ({ palette, mode }) => {
        try {
          localStorage.setItem('kudos.theme', JSON.stringify({ palette, mode }));
        } catch {}
      },
      { palette, mode },
    );
  }
  const row = {
    route: route.path,
    name: route.name,
    width,
    theme,
    auth: Boolean(route.auth),
    click: route.click,
    error: null,
    jsErrors: [],
    consoleErrors: [],
    expectedConsole: [],
    missingText: [],
    callMismatches: [],
    overflow: false,
    overflowElements: [],
    h1Count: 0,
    contrast: { checked: 0, skipped: 0, failedCount: 0, failures: [] },
    focus: { steps: 0, order: [], failures: [] },
    dialog: null,
    screenshot: null,
    ok: false,
  };
  const timers = [];
  try {
    const page = await context.newPage();
    page.on('pageerror', (e) => row.jsErrors.push(e.message));
    page.on('console', (m) => {
      if (m.type() !== 'error') return;
      const text = m.text();
      (route.expectConsole.some((expected) => text.includes(expected)) ? row.expectedConsole : row.consoleErrors).push(text);
    });

    const calls = route.mocks.map(() => 0);
    for (const [index, mock] of route.mocks.entries()) {
      await page.route(mock.url, async (request) => {
        if (mock.method && mock.method.toUpperCase() !== request.request().method()) return request.fallback();
        calls[index] += 1;
        if (mock.delay) await new Promise((resolve) => timers.push(setTimeout(resolve, mock.delay)));
        // La API está en otro origen: sin estas cabeceras el navegador rechazaría la respuesta simulada.
        return request.fulfill({
          status: mock.status ?? 200,
          json: mock.json ?? {},
          headers: {
            'access-control-allow-origin': request.request().headers().origin || '*',
            'access-control-allow-credentials': 'true',
          },
        }).catch(() => {}); // La página puede haberse cerrado mientras esperaba la respuesta.
      });
    }
    if (route.clock) await page.clock.setFixedTime(new Date(route.clock));

    try {
      const delayed = route.mocks.some((mock) => mock.delay);
      await page.goto(base + route.path, { waitUntil: delayed ? 'load' : 'networkidle', timeout: 30000 });
      // Con respuestas retrasadas no hay `networkidle`: se deja un margen para que acabe el resto de peticiones.
      if (delayed) await page.waitForTimeout(1500);
    } catch (e) {
      if (isRefused(e)) throw notRunning(base);
      row.error = String(e.message).split('\n')[0];
    }

    for (const selector of row.error ? [] : route.click) {
      try {
        // El disparador de un diálogo es el último elemento pulsado fuera de él.
        if (route.dialog) {
          await page.locator(selector).first().evaluate((el) => {
            if (!el.closest('dialog:modal')) window.__dialogTrigger = el;
          }, undefined, { timeout: 10000 });
        }
        await page.locator(selector).first().click({ timeout: 10000 });
        await page.waitForLoadState('networkidle');
      } catch (e) {
        row.error = `No se pudo pulsar «${selector}»: ${String(e.message).split('\n')[0]}`;
        break;
      }
    }

    if (!row.error) {
      await page.evaluate(checkImages);
      await page.waitForTimeout(300);

      if (route.dialog) {
        const open = await page.evaluate(inspectDialogOpen);
        row.dialog = { ...open, failures: [] };
        if (!open.found) row.dialog.failures.push('no hay ningún diálogo abierto');
        else {
          if (!open.focusInside) row.dialog.failures.push('el foco no entra en el diálogo al abrirlo');
          if (!open.labelled) row.dialog.failures.push('el título no da nombre al diálogo (aria-labelledby)');
          if (!open.fits) row.dialog.failures.push('el diálogo no cabe en la ventana');
        }
      }

      if (route.expectText.length) {
        const visibleText = (await page.evaluate(() => document.body.innerText)).toLowerCase();
        row.missingText = route.expectText.filter((text) => !visibleText.includes(text.toLowerCase()));
      }

      const layout = await page.evaluate(checkLayout);
      row.overflow = layout.overflow;
      row.overflowElements = layout.offenders;
      row.h1Count = layout.h1Count;
      const file = `${route.name}-${width}-${theme}${route.auth ? '-sesion' : ''}.png`;
      await page.screenshot({ path: join(out, file), fullPage: true, animations: 'disabled' });
      row.screenshot = file;
      // El contraste desplaza el scroll para medir lo que hay detrás del texto, así que va después de la captura.
      row.contrast = await page.evaluate(checkContrast);

      // Sin transiciones, el estilo con foco se lee ya terminado y no a mitad de la animación.
      await page.addStyleTag({
        content: '*, *::before, *::after { transition: none !important; animation: none !important; }',
      });
      for (let step = 0; step < 15; step += 1) {
        await page.keyboard.press('Tab');
        const info = await page.evaluate(inspectFocus, step === 0);
        if (info.stop) break;
        row.focus.steps += 1;
        row.focus.order.push(info.label ? `${info.desc} «${info.label}»` : info.desc);
        if (!info.indicator) row.focus.failures.push(`sin indicador de foco en ${info.desc}`);
        else if (info.ratio < 3) row.focus.failures.push(`foco con contraste ${info.ratio}:1 (mín 3) en ${info.desc}`);
      }

      if (row.dialog?.found) {
        // `body` también vale: tras el último control, el Tab pasa a la interfaz del navegador y vuelve al diálogo.
        row.dialog.trapped = await page.evaluate(() => {
          const dialog = document.querySelector('dialog:modal');
          const active = document.activeElement;
          return Boolean(dialog && (dialog.contains(active) || active === document.body));
        });
        if (!row.dialog.trapped) row.dialog.failures.push('el Tab sale del diálogo');

        // La rueda sobre el fondo no debe desplazar la página que hay detrás.
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.mouse.move(2, height - 2);
        await page.mouse.wheel(0, 600);
        await page.waitForTimeout(200);
        const scroll = await page.evaluate(() => ({
          y: window.scrollY,
          pageScrollable: document.documentElement.scrollHeight > window.innerHeight,
        }));
        row.dialog.scrollLocked = scroll.y === 0;
        row.dialog.pageScrollable = scroll.pageScrollable;
        if (!row.dialog.scrollLocked) row.dialog.failures.push('el fondo se desplaza con el diálogo abierto');

        await page.keyboard.press('Escape');
        await page.waitForTimeout(500);
        const after = await page.evaluate(() => {
          const trigger = window.__dialogTrigger;
          let focusReturned = null;
          if (trigger?.isConnected) focusReturned = document.activeElement === trigger;
          else if (trigger) focusReturned = document.activeElement !== document.body;
          return { closed: !document.querySelector('dialog:modal'), focusReturned };
        });
        row.dialog.closed = after.closed;
        row.dialog.focusReturned = after.focusReturned;
        if (!after.closed) row.dialog.failures.push('Escape no cierra el diálogo');
        else if (after.focusReturned === false) row.dialog.failures.push('el foco no vuelve al disparador al cerrar');
      }
    }

    route.mocks.forEach((mock, index) => {
      if (mock.expectCalls !== undefined && calls[index] !== mock.expectCalls) {
        row.callMismatches.push(
          `${mock.method ? `${mock.method.toUpperCase()} ` : ''}${mock.url}: ${calls[index]} peticiones (se esperaba${mock.expectCalls === 1 ? '' : 'n'} ${mock.expectCalls})`,
        );
      }
    });
  } finally {
    timers.forEach(clearTimeout);
    await context.close();
  }
  row.ok =
    !row.error &&
    !row.jsErrors.length &&
    !row.consoleErrors.length &&
    !row.missingText.length &&
    !row.callMismatches.length &&
    !row.overflow &&
    row.h1Count === 1 &&
    !row.contrast.failedCount &&
    !row.focus.failures.length &&
    !row.dialog?.failures.length;
  return row;
};

const printReport = (results, summary, out) => {
  console.table(
    results.map((r) => ({
      ruta: r.route,
      ancho: r.width,
      tema: r.theme,
      sesion: r.auth ? 'sí' : 'no',
      js: r.jsErrors.length,
      consola: r.consoleErrors.length,
      texto: r.missingText.length,
      peticiones: r.callMismatches.length,
      desborda: r.overflow ? 'sí' : 'no',
      h1: r.h1Count,
      contraste: r.contrast.failedCount,
      foco: r.focus.failures.length,
      dialogo: r.dialog ? r.dialog.failures.length : '-',
      estado: r.ok ? 'OK' : 'FALLA',
    })),
  );

  for (const r of results.filter((x) => !x.ok)) {
    console.log(`\n${r.route} · ${r.width}px · ${r.theme}${r.auth ? ' · con sesión' : ''}`);
    if (r.error) console.log(`  error de carga: ${r.error}`);
    for (const f of r.contrast.failures.slice(0, 10)) {
      console.log(`  contraste ${f.ratio}:1 (mín ${f.required}) «${f.text}» ${f.fg} sobre ${f.bg} [${f.element}]`);
    }
    if (r.contrast.failedCount > 10) console.log(`  … y ${r.contrast.failedCount - 10} fallos de contraste más (ver report.json)`);
    r.jsErrors.forEach((m) => console.log(`  error de JS: ${m}`));
    r.consoleErrors.forEach((m) => console.log(`  error de consola: ${m}`));
    r.missingText.forEach((t) => console.log(`  texto esperado que no aparece: «${t}»`));
    r.callMismatches.forEach((m) => console.log(`  peticiones simuladas: ${m}`));
    if (r.overflow) console.log(`  desbordamiento horizontal: ${r.overflowElements.join(', ') || 'sin elemento identificado'}`);
    if (r.h1Count !== 1 && !r.error) console.log(`  h1 visibles: ${r.h1Count} (debe haber 1)`);
    r.focus.failures.forEach((m) => console.log(`  ${m}`));
    r.dialog?.failures.forEach((m) => console.log(`  diálogo: ${m}`));
  }
  console.log(`\n${summary.total} comprobaciones, ${summary.failed} con fallos. Salida en ${out}`);
};

const run = async () => {
  const args = readArgs();
  const base = args.base.replace(/\/+$/, '');
  const widths = parseNumberList(args.widths, 'widths');
  const height = parseNumberList(args.height, 'height')[0];
  const themes = parseThemes(args.themes);
  const { out } = args;
  const routes = await loadRoutes(args.routes, args.auth);
  await mkdir(out, { recursive: true });

  const needsAuth = routes.some((r) => r.auth);
  const email = process.env.KUDOS_VISUAL_EMAIL || 'admin@kudos.com';
  const password = process.env.KUDOS_VISUAL_PASSWORD;
  if (needsAuth && !password) {
    throw new ToolError('Falta KUDOS_VISUAL_PASSWORD (visual-check.sh la lee de SEED_ADMIN_PASSWORD en Backend/.env)');
  }

  const storagePath = join(out, 'storageState.json');
  const startedAt = new Date().toISOString();
  const results = [];
  const browser = await chromium.launch({ channel: 'chromium' });
  try {
    if (needsAuth) await saveSession(browser, { base, height, storagePath, email, password });
    for (const route of routes) {
      for (const width of widths) {
        for (const theme of themes) {
          results.push(await checkRoute(browser, route, { base, width, height, theme, out, storagePath }));
        }
      }
    }
  } finally {
    await browser.close();
  }

  const summary = { total: results.length, failed: results.filter((r) => !r.ok).length };
  await writeFile(join(out, 'report.json'), JSON.stringify({ base, startedAt, widths, themes, results, summary }, null, 2));
  printReport(results, summary, out);
  return summary.failed ? 1 : 0;
};

let code = 2;
try {
  code = await run();
} catch (e) {
  console.error(e instanceof ToolError ? e.message : `Error inesperado: ${e.stack || e.message}`);
}
process.exit(code);
