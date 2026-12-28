/**
 * Emula en local el enrutado de Vercel para probar las meta de los rastreadores sin la CLI de Vercel (que exige una cuenta):
 * 1) `/api/meta` y `/api/share-image` → funciones, 2) archivos de `dist/` (un directorio con `index.html` también), 3) `rewrites` de `vercel.json`
 * en orden, con `has` de cabeceras; un destino absoluto se pide por HTTP (con `VITE_API_URL` apunta a la API local).
 * Solo admite los patrones que usa `vercel.json` (`:param`, `:param(a|b)` y `(.*)`). Uso en `docs/frontend/seo.md`.
 */
import http from 'node:http';
import path from 'node:path';
import { readFile, stat } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';

/** Convierte el `source` de una reescritura (`:param`, `:param(a|b)`, `(.*)`) en una expresión regular anclada. */
export function compileSource(source) {
  const pattern = source.replace(
    /:([A-Za-z_]\w*)(?:\(([^)]*)\))?/g,
    (_, name, custom) => `(?<${name}>${custom ?? '[^/]+'})`,
  );
  return new RegExp(`^${pattern}$`);
}

/** Un destino absoluto toma el origen de `apiUrl` (la API local), si lo hay, y conserva su ruta; el resto queda igual. */
export function localizeDestination(destination, apiUrl) {
  if (!/^https?:\/\//i.test(destination) || !apiUrl) return destination;

  const target = new URL(destination);
  return `${new URL(apiUrl).origin}${target.pathname}${target.search}`;
}

/** Comprueba las condiciones `has` de una reescritura contra las cabeceras de la petición. */
function matchesHas(has = [], headers = {}) {
  return has.every((item) => {
    if (item.type !== 'header') return false;
    const raw = headers[item.key.toLowerCase()];
    const value = Array.isArray(raw) ? raw.join(', ') : raw;
    if (value === undefined || value === null) return false;
    if (!item.value) return true;
    return new RegExp(`^${item.value}$`).test(value);
  });
}

/** Devuelve el destino de la primera reescritura que encaja, o `null` si ninguna. */
export function resolveRewrite(pathname, headers, rewrites = []) {
  for (const rule of rewrites) {
    const match = compileSource(rule.source).exec(pathname);
    if (match && matchesHas(rule.has, headers)) {
      return rule.destination.replace(
        /:([A-Za-z_]\w*)/g,
        (_, name) => encodeURIComponent(match.groups?.[name] ?? ''),
      );
    }
  }
  return null;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
  const DIST = path.join(ROOT, 'dist');
  const PORT = Number(process.env.PORT ?? 4175);

  const config = JSON.parse(await readFile(path.join(ROOT, 'vercel.json'), 'utf8'));
  const { default: metaHandler } = await import('../api/meta.js');
  const { default: shareImageHandler } = await import('../api/share-image.js');

  const MIME = {
    '.html': 'text/html; charset=utf-8',
    '.js': 'text/javascript; charset=utf-8',
    '.css': 'text/css; charset=utf-8',
    '.svg': 'image/svg+xml',
    '.ico': 'image/x-icon',
    '.png': 'image/png',
    '.webp': 'image/webp',
    '.json': 'application/json; charset=utf-8',
    '.txt': 'text/plain; charset=utf-8',
    '.webmanifest': 'application/manifest+json',
    '.xml': 'application/xml; charset=utf-8',
  };

  const serveFile = async (res, filePath) => {
    const body = await readFile(filePath);
    res.statusCode = 200;
    res.setHeader('Content-Type', MIME[path.extname(filePath)] ?? 'application/octet-stream');
    res.end(body);
  };

  http.createServer(async (req, res) => {
    try {
      const { pathname: rawPathname, search } = new URL(req.url, 'http://localhost');
      const pathname = decodeURIComponent(rawPathname);

      if (pathname === '/api/meta') {
        await metaHandler(req, res);
        return;
      }
      if (pathname === '/api/share-image') {
        await shareImageHandler(req, res);
        return;
      }

      const filePath = path.join(DIST, pathname);
      if (filePath.startsWith(DIST + path.sep)) {
        let fileToServe = null;
        try {
          const info = await stat(filePath);
          if (info.isFile()) {
            fileToServe = filePath;
          } else if (info.isDirectory()) {
            // Como Vercel: un directorio con `index.html` se sirve; sin él, se prueban las reescrituras.
            const index = path.join(filePath, 'index.html');
            if ((await stat(index).catch(() => null))?.isFile()) fileToServe = index;
          }
        } catch {
          // No existe: se prueban las reescrituras.
        }
        if (fileToServe) {
          await serveFile(res, fileToServe);
          return;
        }
      }

      const destination = resolveRewrite(pathname, req.headers, config.rewrites);
      if (destination === null) {
        res.statusCode = 404;
        res.end('Not found');
      } else if (/^https?:\/\//i.test(destination)) {
        const upstream = await fetch(localizeDestination(destination, process.env.VITE_API_URL) + search);
        res.statusCode = upstream.status;
        res.setHeader('Content-Type', upstream.headers.get('content-type') ?? 'application/octet-stream');
        res.end(Buffer.from(await upstream.arrayBuffer()));
      } else if (destination.startsWith('/api/meta')) {
        req.url = destination;
        await metaHandler(req, res);
      } else {
        await serveFile(res, path.join(DIST, new URL(destination, 'http://localhost').pathname));
      }
    } catch (error) {
      console.error(error);
      res.statusCode = 500;
      res.end('Internal error');
    }
  }).listen(PORT, () => {
    console.log(`Emulación local de Vercel en http://localhost:${PORT}`);
  });
}
