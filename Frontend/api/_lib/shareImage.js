import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { GlobalFonts, createCanvas, loadImage } from '@napi-rs/canvas';
import { LANDSCAPE, drawLandscape } from '../../src/lib/share/shareImage.js';
import { buildDnaContent, buildInvitationContent } from '../../src/lib/share/shareImageContent.js';
import { CACHE_CONTROL_NONE, ROBOTS_NOINDEX, createApiFetcher, isComparisonCode, isUsername, parseRoute } from './seo.js';

/** Corta y sin `stale-while-revalidate`: al anular un enlace o cerrar un perfil, la imagen deja de salir en un minuto. */
export const IMAGE_CACHE_CONTROL = 'public, max-age=0, s-maxage=60';

// Con `new URL(…, import.meta.url)`, Vercel ve qué archivos necesita la función y los empaqueta con ella.
const FRAUNCES = new URL('../../node_modules/@fontsource-variable/fraunces/files/fraunces-latin-opsz-normal.woff2', import.meta.url);
const INTER = new URL('../../node_modules/@fontsource-variable/inter/files/inter-latin-opsz-normal.woff2', import.meta.url);
const LOGO = new URL('../../public/logo.svg', import.meta.url);

GlobalFonts.registerFromPath(fileURLToPath(FRAUNCES), 'Fraunces Variable');
GlobalFonts.registerFromPath(fileURLToPath(INTER), 'Inter Variable');

const renderLandscape = async (content) => {
  const canvas = createCanvas(LANDSCAPE.width, LANDSCAPE.height);
  drawLandscape(canvas.getContext('2d'), content, await loadImage(await readFile(LOGO)));
  return canvas.encode('png');
};

/** Crea el manejador de la función. La imagen solo lleva lo que la API da a un visitante anónimo. */
export function createShareImageHandler(options) {
  const fetchApi = createApiFetcher(options);

  /** Contenido de la imagen, o `null` si no la hay: perfil privado o sin ADN a la vista, enlace anulado o ruta no válida. */
  async function resolveContent({ type, username, code }) {
    let path = null; // sin llamar a la API si el formato no es válido
    if (type === 'profile' && isUsername(username)) path = `/users/${username}`;
    if (type === 'comparison' && isComparisonCode(code)) path = `/comparisons/${code}`;
    if (!path) return { status: 'not_found' };

    const { status, data } = await fetchApi(path);
    if (status !== 'ok') return { status };
    if (type === 'comparison') return { status, content: buildInvitationContent(data.inviter) };
    // Defensa en profundidad: la API devuelve 404 para los perfiles privados.
    if (data.is_public !== true || !data.dna) return { status: 'not_found' };
    return { status, content: buildDnaContent(data.name, data.dna) };
  }

  return async function handler(req, res) {
    const route = parseRoute(req);
    const { status, content } = await resolveContent(route);
    if (route.type === 'comparison') res.setHeader('X-Robots-Tag', ROBOTS_NOINDEX);

    if (!content) {
      res.statusCode = status === 'not_found' ? 404 : 503;
      res.setHeader('Cache-Control', CACHE_CONTROL_NONE);
      res.end();
      return;
    }

    const image = await renderLandscape(content);
    res.statusCode = 200;
    res.setHeader('Content-Type', 'image/png');
    res.setHeader('Cache-Control', IMAGE_CACHE_CONTROL);
    res.end(image);
  };
}
