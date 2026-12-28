/**
 * Meta tags, Open Graph y JSON-LD de la portada, «Cómo funciona», las categorías, las fichas, las personas, las listas,
 * los perfiles públicos y los enlaces de comparación para los rastreadores.
 * La usan `api/meta.js` y `api/share-image.js`; la carpeta `_lib` no se publica como función en Vercel.
 */
import { createHash } from 'node:crypto';
import { LANDSCAPE } from '../../src/lib/share/shareImage.js';
import { buildDnaContent, buildInvitationContent } from '../../src/lib/share/shareImageContent.js';
import { GUIDE_DESCRIPTION, GUIDE_TITLE, SITE_DESCRIPTION, SITE_NAME, SITE_TITLE } from '../../src/lib/site.js';
import { formatTitles } from '../../src/lib/text.js';

/** Longitud máxima de la descripción (meta description y og:description). */
const DESCRIPTION_MAX_LENGTH = 160;

/** Imagen del sitio (`public/og.png`) para las páginas sin imagen propia. */
const SITE_IMAGE = {
  path: '/og.png',
  width: 1200,
  height: 630,
  alt: 'Kudos: puntúa pelis, series, videojuegos y destinos',
};

/**
 * Votos de la comunidad que necesita una ficha para ser indexable; por debajo lleva `noindex`. Sin votos, la
 * ficha solo repite la descripción de Wikipedia, TMDB o IGDB y Google prefiere la fuente. Tiene que coincidir
 * con `seo.index.min_votes` de `Backend/config/seo.php`, que deja fuera del sitemap las mismas fichas (un
 * test lo comprueba): una URL con `noindex` dentro del sitemap sale como error en Search Console.
 */
export const INDEX_MIN_VOTES = 3;

/** Fichas que se enlazan por categoría en el cuerpo de la portada para los rastreadores. */
const HOME_LINKS_PER_CATEGORY = 5;

/** Fichas que se enlazan y se listan en el JSON-LD de una categoría. */
const CATEGORY_LINKS = 20;

/** Tiempo máximo de espera de la API (ms). */
const API_TIMEOUT_MS = 3000;

/** Tiempo máximo de espera de la plantilla `index.html` (ms). */
const TEMPLATE_TIMEOUT_MS = 2000;

/** Cabecera de caché de las respuestas correctas: el CDN de Vercel las guarda 10 min; el navegador, nada. */
export const CACHE_CONTROL_OK = 'public, max-age=0, s-maxage=600, stale-while-revalidate=3600';

/** Cabecera de caché de las respuestas que no deben guardarse. */
export const CACHE_CONTROL_NONE = 'no-store';

/** Tipo de schema.org según el slug de la categoría; cualquier otra categoría es CreativeWork. */
const SCHEMA_TYPES = { peliculas: 'Movie', series: 'TVSeries', videojuegos: 'VideoGame', destinos: 'Place' };

/** og:type según el tipo de schema.org; el resto, website. */
const OG_TYPES = { Movie: 'video.movie', TVSeries: 'video.tv_show' };

/** Plantilla mínima para cuando no se puede leer el `index.html` compilado. */
const FALLBACK_TEMPLATE = `<!doctype html>
<html lang="es">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>${SITE_NAME}</title>
  </head>
  <body>
    <div id="root"></div>
  </body>
</html>
`;

/** Valor de `<meta name="robots">` y `X-Robots-Tag` para las páginas que no deben indexarse. */
export const ROBOTS_NOINDEX = 'noindex';

/** Escapa un valor para usarlo en HTML o en un atributo entre comillas. */
export function escapeHtml(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

const matches = (pattern) => (value) => typeof value === 'string' && pattern.test(value);

/** Los IDs de los ítems son UUID. */
export const isUuid = matches(/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i);

/** Slug de una lista (`UserList::generateUniqueSlug`) o de una persona. */
export const isSlug = matches(/^[a-z0-9-]{1,255}$/);

/** Slug de una categoría. */
export const isCategorySlug = matches(/^[a-z0-9-]{1,100}$/);

/** Nombre de usuario que admite `GET /api/users/{username}`. */
export const isUsername = matches(/^[A-Za-z0-9_]{1,30}$/);

/** Código de un enlace de comparación (`User::issueComparisonCode`). */
export const isComparisonCode = matches(/^[A-Za-z0-9]{20}$/);

/** Colapsa los espacios y recorta el texto sin partir palabras, añadiendo «…» si hace falta. */
export function truncateText(text, maxLength = DESCRIPTION_MAX_LENGTH) {
  const clean = String(text ?? '').replace(/\s+/g, ' ').trim();
  if (clean.length <= maxLength) return clean;

  const limit = maxLength - 1;
  const lastSpace = clean.lastIndexOf(' ', limit);
  const cut = lastSpace > 0 ? lastSpace : limit;
  const truncated = clean.slice(0, cut).trimEnd().replace(/[,.;:]+$/, '');
  return `${truncated}…`;
}

/** Primer valor de una cabecera (puede ser un array o una lista separada por comas). */
function firstHeader(value) {
  const raw = Array.isArray(value) ? value[0] : value;
  if (raw === undefined || raw === null) return null;
  const first = String(raw).split(',')[0].trim();
  return first || null;
}

/** Origen público de la petición (se usa el de la petición, no VERCEL_URL, que puede estar protegido). */
function getSiteOrigin(headers = {}) {
  const host = firstHeader(headers['x-forwarded-host']) ?? firstHeader(headers.host) ?? 'localhost';
  const isLocal = /^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/.test(host);
  const proto = firstHeader(headers['x-forwarded-proto']) ?? (isLocal ? 'http' : 'https');
  return `${proto}://${host}`;
}

/** URL absoluta de un fichero del storage (como `getStorageUrl` del frontend). */
export function resolveStorageUrl(path, env = {}) {
  if (!path) return null;
  if (/^https?:\/\//i.test(path)) return path;

  let base = env.VITE_STORAGE_URL;
  if (!base && env.VITE_API_URL && /\/api\/?$/.test(env.VITE_API_URL)) {
    base = env.VITE_API_URL.replace(/\/api\/?$/, '/storage/');
  }
  if (!base || !/^https?:\/\//i.test(base)) return null;

  return `${base.replace(/\/+$/, '')}/${path.replace(/^\/+/, '')}`;
}

/** Campos de meta de la imagen del sitio: apaisada, así que va con la tarjeta grande. */
function siteImageMeta(origin) {
  return {
    image: `${origin}${SITE_IMAGE.path}`,
    imageAlt: SITE_IMAGE.alt,
    imageWidth: SITE_IMAGE.width,
    imageHeight: SITE_IMAGE.height,
    twitterCard: 'summary_large_image',
  };
}

/** Imagen para OG: la variante `banner` de la primera imagen apaisada o, si no hay, de la primera con variantes. */
export function getItemImage(item, env = {}) {
  const images = Array.isArray(item?.images) ? item.images : [];
  const image = images.find((img) => img?.meta?.orientation === 'landscape' && img?.variants?.banner)
    ?? images.find((img) => img?.variants?.banner || img?.variants?.thumb);
  if (!image) return null;

  const url = resolveStorageUrl(image.variants.banner || image.variants.thumb, env);
  return url ? { url, alt: image.alt || null } : null;
}

/** Tipo de schema.org de una categoría. */
function getSchemaType(categorySlug) {
  return SCHEMA_TYPES[categorySlug] ?? 'CreativeWork';
}

/** Serializa JSON-LD de forma que el texto nunca pueda cerrar el `<script>`. */
function serializeJsonLd(data) {
  return JSON.stringify(data)
    .replace(/</g, '\\u003c')
    .replace(/>/g, '\\u003e')
    .replace(/&/g, '\\u0026')
    .replace(/\u2028/g, '\\u2028')
    .replace(/\u2029/g, '\\u2029');
}

/** Enlace relativo a una ficha, con los segmentos codificados. */
function itemPath(categorySlug, itemId) {
  return `/${encodeURIComponent(categorySlug)}/item/${encodeURIComponent(itemId)}`;
}

/** Los `<li>` con los enlaces a las fichas de una categoría, para el cuerpo que leen los rastreadores. */
function itemLinks(categorySlug, items) {
  return items
    .map((item) => `<li><a href="${escapeHtml(itemPath(categorySlug, item.id))}">${escapeHtml(item.name)}</a></li>`)
    .join('');
}

/** Metadatos de una ficha de ítem. */
export function buildItemMeta(item, { origin, env = {} }) {
  const categorySlug = item.category?.slug ?? null;
  const schemaType = getSchemaType(categorySlug);
  const year = /^\d{4}/.test(item.released_at ?? '') && schemaType !== 'Place'
    ? item.released_at.slice(0, 4)
    : null;
  const ogTitle = year ? `${item.name} (${year})` : item.name;
  const description = truncateText(item.description);
  // URL canónica: si el slug de la petición no coincide, manda el de la categoría real.
  const url = `${origin}${categorySlug ? itemPath(categorySlug, item.id) : '/'}`;
  const image = getItemImage(item, env);

  const jsonLd = {
    '@context': 'https://schema.org',
    '@type': schemaType,
    name: item.name,
    url,
    ...(description ? { description } : {}),
    ...(image ? { image: image.url } : {}),
    ...(item.original_title && item.original_title !== item.name ? { alternateName: item.original_title } : {}),
    ...(item.released_at && schemaType !== 'Place' ? { datePublished: item.released_at } : {}),
    ...(Number(item.vote_count) > 0 ? {
      aggregateRating: {
        '@type': 'AggregateRating',
        ratingValue: Math.round(Number(item.rating_avg)),
        ratingCount: Number(item.vote_count),
        bestRating: 100,
        worstRating: 0,
      },
    } : {}),
  };

  return {
    title: `${ogTitle} · ${SITE_NAME}`,
    ogTitle,
    description: description || `${item.name} en Kudos: mira su nota media y deja tu valoración.`,
    url,
    // Sin imagen propia, la del sitio.
    ...(image ? { image: image.url, imageAlt: image.alt ?? item.name, twitterCard: 'summary_large_image' } : siteImageMeta(origin)),
    ogType: OG_TYPES[schemaType] ?? 'website',
    jsonLd,
    robots: Number(item.vote_count) >= INDEX_MIN_VOTES ? null : ROBOTS_NOINDEX,
  };
}

/**
 * Metadatos de la página de una persona. Sin biografía lleva `noindex`: solo repetiría su nombre y unas fichas que ya
 * se indexan. El sitemap (`SitemapService`) deja fuera las mismas.
 */
export function buildPersonMeta(person, { origin }) {
  const { name } = person;
  const biography = truncateText(person.biography);
  const url = `${origin}/persona/${encodeURIComponent(person.slug)}`;
  const image = person.photo?.large;

  const jsonLd = {
    '@context': 'https://schema.org',
    '@type': 'Person',
    name,
    url,
    ...(biography ? { description: biography } : {}),
    ...(image ? { image } : {}),
    ...(person.birthday ? { birthDate: person.birthday } : {}),
    ...(person.deathday ? { deathDate: person.deathday } : {}),
    ...(person.place_of_birth ? { birthPlace: { '@type': 'Place', name: person.place_of_birth } } : {}),
  };

  return {
    title: `${name} · ${SITE_NAME}`,
    ogTitle: name,
    description: biography || `Películas y series de ${name} en ${SITE_NAME}, con la nota de la comunidad.`,
    url,
    // La foto es vertical: va con la tarjeta pequeña.
    ...(image ? { image, imageAlt: `Foto de ${name}`, twitterCard: 'summary' } : siteImageMeta(origin)),
    ogType: 'profile',
    jsonLd,
    robots: biography ? null : ROBOTS_NOINDEX,
  };
}

/** Número de títulos de una lista: cuenta solo los ítems visibles que devuelve la API. */
function getListCount(list) {
  return Array.isArray(list?.items) ? list.items.length : (Number(list?.items_count) || 0);
}

/** Imagen de reserva de una lista con los datos de la propia lista: la miniatura de la portada o del primer ítem con imagen. */
function getListThumbImage(list, env = {}) {
  const entries = Array.isArray(list?.items) ? list.items.filter((entry) => entry?.item) : [];
  const thumbOf = (entry) => entry?.item?.images?.[0]?.variants?.thumb;
  const entry = [
    entries.find((candidate) => candidate.item.id === list.cover_item_id) ?? entries[0],
    ...entries,
  ].find((candidate) => thumbOf(candidate) && resolveStorageUrl(thumbOf(candidate), env));
  if (!entry) return null;

  const image = entry.item.images[0];
  return { url: resolveStorageUrl(image.variants.thumb, env), alt: image.alt || entry.item.name };
}

/** Metadatos de una lista. */
export function buildListMeta(list, { origin, image = null }) {
  const count = getListCount(list);
  const countText = formatTitles(count);
  const fallback = list.author?.name
    ? `Lista de ${list.author.name} en Kudos con ${countText}.`
    : list.is_editorial ? `Lista de Kudos con ${countText}.` : `Lista en Kudos con ${countText}.`;
  const description = truncateText(list.description);
  const url = `${origin}/listas/${encodeURIComponent(list.slug)}`;
  const entries = (Array.isArray(list.items) ? list.items : []).filter((entry) => entry?.item);

  const jsonLd = {
    '@context': 'https://schema.org',
    '@type': 'ItemList',
    name: list.title,
    url,
    ...(description ? { description } : {}),
    numberOfItems: count,
    itemListOrder: list.is_ranked ? 'https://schema.org/ItemListOrderAscending' : 'https://schema.org/ItemListUnordered',
    ...(image ? { image: image.url } : {}),
    ...(list.author?.username ? {
      author: {
        '@type': 'Person',
        name: list.author.name,
        url: `${origin}/u/${encodeURIComponent(list.author.username)}`,
      },
    } : {}),
    itemListElement: entries.map((entry, index) => ({
      '@type': 'ListItem',
      position: index + 1,
      name: entry.item.name,
      ...(entry.item.category?.slug ? { url: `${origin}${itemPath(entry.item.category.slug, entry.item.id)}` } : {}),
    })),
  };

  return {
    title: `${list.title} · ${SITE_NAME}`,
    ogTitle: list.title,
    description: description || fallback,
    url,
    // Sin portada ni ítems con imagen, la del sitio.
    ...(image ? { image: image.url, imageAlt: image.alt ?? list.title, twitterCard: 'summary_large_image' } : siteImageMeta(origin)),
    ogType: 'website',
    jsonLd,
    robots: list.visibility === 'unlisted' ? ROBOTS_NOINDEX : null,
  };
}

/** Campos de meta de una imagen de `api/share-image.js`. `v` cambia con el contenido, para que las redes pidan la nueva. */
function shareImageMeta(origin, params, content, imageAlt) {
  const v = createHash('sha256').update(JSON.stringify(content)).digest('hex').slice(0, 12);

  return {
    image: `${origin}/api/share-image?${new URLSearchParams({ ...params, v })}`,
    imageAlt,
    imageWidth: LANDSCAPE.width,
    imageHeight: LANDSCAPE.height,
    twitterCard: 'summary_large_image',
  };
}

/** Metadatos de un perfil público. Lista blanca: solo `username`, `name`, `avatar`, `biography`, `member_since` y `dna`. */
export function buildProfileMeta(profile, { origin, env = {} }) {
  const ogTitle = `${profile.name} (@${profile.username})`;
  const biography = truncateText(profile.biography);
  const description = biography || `Perfil de ${profile.name} en Kudos: sus valoraciones, listas y reseñas.`;
  const url = `${origin}/u/${encodeURIComponent(profile.username)}`;
  const imageUrl = resolveStorageUrl(profile.avatar, env);

  const jsonLd = {
    '@context': 'https://schema.org',
    '@type': 'ProfilePage',
    url,
    ...(profile.member_since ? { dateCreated: profile.member_since } : {}),
    mainEntity: {
      '@type': 'Person',
      name: profile.name,
      alternateName: `@${profile.username}`,
      url,
      ...(biography ? { description: biography } : {}),
      ...(imageUrl ? { image: imageUrl } : {}),
    },
  };

  return {
    title: `${ogTitle} · ${SITE_NAME}`,
    ogTitle,
    description,
    url,
    // La API solo manda `dna` si su dueño lo enseña. Sin él, el avatar, que es cuadrado.
    ...(profile.dna
      ? shareImageMeta(
        origin,
        { type: 'profile', username: profile.username },
        buildDnaContent(profile.name, profile.dna),
        `ADN cultural de ${profile.name} en Kudos`,
      )
      : { image: imageUrl, imageAlt: imageUrl ? `Avatar de ${profile.name}` : null, twitterCard: 'summary' }),
    ogType: 'profile',
    jsonLd,
    robots: null,
  };
}

/** Metadatos de un enlace de comparación. De quien invita solo salen el nombre y cuántos títulos ha valorado. No se indexa: es para quien lo recibe. */
export function buildComparisonMeta(inviter, { origin, code }) {
  const ogTitle = `Compara tus gustos con ${inviter.name}`;

  return {
    title: `${ogTitle} · ${SITE_NAME}`,
    ogTitle,
    description: `Entra en Kudos y descubre cuánto coinciden tus gustos con los de ${inviter.name} en películas, series, videojuegos y destinos.`,
    url: `${origin}/comparar/${code}`,
    ...shareImageMeta(
      origin,
      { type: 'comparison', code },
      buildInvitationContent(inviter),
      `¿Cuánto nos parecemos? ${inviter.name} te invita a comparar gustos en Kudos`,
    ),
    ogType: 'website',
    jsonLd: null,
    robots: ROBOTS_NOINDEX,
  };
}

/** Metadatos genéricos del sitio. */
function buildDefaultMeta({ origin }) {
  return {
    title: SITE_NAME,
    ogTitle: SITE_NAME,
    description: SITE_DESCRIPTION,
    url: `${origin}/`,
    ...siteImageMeta(origin),
    ogType: 'website',
    jsonLd: null,
  };
}

/** Metadatos de la portada. `sections` = `[{ category, items }]`: las categorías con sus mejores fichas, que se enlazan en el cuerpo. */
function buildHomeMeta({ origin, sections = [] }) {
  const siteId = `${origin}/#website`;
  const organizationId = `${origin}/#organization`;

  const jsonLd = {
    '@context': 'https://schema.org',
    '@graph': [
      {
        '@type': 'WebSite',
        '@id': siteId,
        name: SITE_NAME,
        url: `${origin}/`,
        inLanguage: 'es',
        publisher: { '@id': organizationId },
      },
      {
        '@type': 'Organization',
        '@id': organizationId,
        name: SITE_NAME,
        url: `${origin}/`,
        logo: `${origin}/logo.svg`,
      },
    ],
  };

  const sectionsHtml = sections.map(({ category, items }) => (
    `<section><h2><a href="/${escapeHtml(encodeURIComponent(category.slug))}">${escapeHtml(category.name)}</a></h2>`
    + `<ul>${itemLinks(category.slug, items)}</ul></section>`
  )).join('');

  return {
    title: SITE_TITLE,
    ogTitle: SITE_NAME,
    description: SITE_DESCRIPTION,
    url: `${origin}/`,
    ...siteImageMeta(origin),
    ogType: 'website',
    jsonLd,
    robots: null,
    bodyHtml: `<main><h1>${SITE_NAME}</h1><p>${escapeHtml(SITE_DESCRIPTION)}</p>${sectionsHtml}</main>`,
  };
}

/** Metadatos de «Cómo funciona». */
function buildGuideMeta({ origin }) {
  return {
    ...buildDefaultMeta({ origin }),
    title: GUIDE_TITLE,
    ogTitle: GUIDE_TITLE,
    description: GUIDE_DESCRIPTION,
    url: `${origin}/como-funciona`,
  };
}

/** Metadatos de una categoría con su ranking (`ranking` = `[{ id, name, … }]`, ya ordenado). */
function buildCategoryMeta(category, ranking, { origin }) {
  const name = category.name;
  const description = truncateText(category.description)
    || `Las mejores ${String(name).toLowerCase()} según la comunidad de Kudos: ranking, fichas y valoraciones.`;
  const url = `${origin}/${encodeURIComponent(category.slug)}`;
  const items = (Array.isArray(ranking) ? ranking : []).filter((item) => item?.id && item?.name);

  const jsonLd = {
    '@context': 'https://schema.org',
    '@type': 'ItemList',
    name,
    url,
    numberOfItems: items.length,
    itemListOrder: 'https://schema.org/ItemListOrderDescending',
    itemListElement: items.map((item, index) => ({
      '@type': 'ListItem',
      position: index + 1,
      name: item.name,
      url: `${origin}${itemPath(category.slug, item.id)}`,
    })),
  };

  return {
    title: `${name} · ${SITE_NAME}`,
    ogTitle: name,
    description,
    url,
    ...siteImageMeta(origin),
    ogType: 'website',
    jsonLd,
    robots: null,
    bodyHtml: `<main><h1>${escapeHtml(name)}</h1><p>${escapeHtml(description)}</p><ol>${itemLinks(category.slug, items)}</ol><p><a href="/">${SITE_NAME}</a></p></main>`,
  };
}

/** Genera las etiquetas HTML (una cadena cada una) que se insertan en el `<head>`. */
export function renderMetaTags(meta) {
  const name = (key, content) => `<meta name="${key}" content="${escapeHtml(content)}">`;
  const property = (key, content) => `<meta property="${key}" content="${escapeHtml(content)}">`;

  const tags = [
    name('description', meta.description),
    ...(meta.robots ? [name('robots', meta.robots)] : []),
    `<link rel="canonical" href="${escapeHtml(meta.url)}">`,
    property('og:site_name', SITE_NAME),
    property('og:locale', 'es_ES'),
    property('og:type', meta.ogType),
    property('og:title', meta.ogTitle),
    property('og:description', meta.description),
    property('og:url', meta.url),
  ];

  if (meta.image) {
    tags.push(property('og:image', meta.image));
    // Solo cuando se conocen (la imagen del sitio): así el rastreador puede pintar la tarjeta sin descargarla antes.
    if (meta.imageWidth && meta.imageHeight) {
      tags.push(property('og:image:width', meta.imageWidth), property('og:image:height', meta.imageHeight));
    }
    tags.push(property('og:image:alt', meta.imageAlt));
  }

  tags.push(
    name('twitter:card', meta.twitterCard),
    name('twitter:title', meta.ogTitle),
    name('twitter:description', meta.description),
  );

  if (meta.image) {
    tags.push(name('twitter:image', meta.image), name('twitter:image:alt', meta.imageAlt));
  }

  if (meta.jsonLd) {
    tags.push(`<script type="application/ld+json">${serializeJsonLd(meta.jsonLd)}</script>`);
  }

  return tags;
}

/** Inserta título y meta tags en la plantilla HTML, conservando el resto del `<head>`. */
export function injectMeta(template, meta) {
  const source = /<\/head>/i.test(template) ? template : FALLBACK_TEMPLATE;
  const titleTag = `<title>${escapeHtml(meta.title)}</title>`;
  const titlePattern = /<title>[\s\S]*?<\/title>/i;

  const tags = renderMetaTags(meta);
  // La plantilla ya puede traer su propia `description` (la de `index.html`): se quita para que no salga dos veces.
  let html = source.replace(/\s*<meta\s+name="description"[^>]*>/i, '');
  if (titlePattern.test(html)) {
    // Función de reemplazo: un `$` en los datos no debe interpretarse.
    html = html.replace(titlePattern, () => titleTag);
  } else {
    tags.unshift(titleTag);
  }

  html = html.replace(
    /(\s*)<\/head>/i,
    (_, ws) => `\n${tags.map((tag) => `    ${tag}`).join('\n')}${ws}</head>`,
  );

  if (meta.bodyHtml) {
    // Contenido para los rastreadores que no ejecutan JavaScript; React vacía el contenedor al montar.
    html = html.replace('<div id="root"></div>', () => `<div id="root">${meta.bodyHtml}</div>`);
  }

  return html;
}

/** Parámetro de cada tipo de página y la ruta de la que sale si la petición llega sin la query de `vercel.json`. */
const ROUTES = {
  home: {},
  guide: {},
  category: { param: 'categorySlug' },
  list: { param: 'slug', path: /^\/listas\/([^/]+)\/?$/ },
  profile: { param: 'username', path: /^\/u\/([^/]+)\/?$/ },
  person: { param: 'slug', path: /^\/persona\/([^/]+)\/?$/ },
  comparison: { param: 'code', path: /^\/comparar\/([^/]+)\/?$/ },
  item: { param: 'itemId', path: /^\/[^/]+\/item\/([^/]+)\/?$/ },
};

const decodeSegment = (segment) => {
  try {
    return segment ? decodeURIComponent(segment) : null;
  } catch {
    return null; // ruta con codificación inválida
  }
};

/** Decide qué se pide: el tipo de página y su parámetro (`null` si falta). Un tipo desconocido se trata como una ficha. */
export function parseRoute(req) {
  const url = new URL(req.url ?? '/', 'http://localhost');
  const query = (key) => [req.query?.[key]].flat()[0] || url.searchParams.get(key) || null;

  const requested = query('type') ?? Object.keys(ROUTES).find((type) => ROUTES[type].path?.test(url.pathname));
  const type = Object.hasOwn(ROUTES, requested) ? requested : 'item';
  const { param, path } = ROUTES[type];
  if (!param) return { type };

  return { type, [param]: query(param) ?? decodeSegment(url.pathname.match(path)?.[1]) };
}

/** Crea la función que consulta la API: `{ status: 'ok' | 'not_found' | 'error', data }`. Unos datos que no cumplen `isValid` son un error. */
export function createApiFetcher({ fetchImpl = (...args) => globalThis.fetch(...args), env = process.env } = {}) {
  return async function fetchApi(path, isValid = () => true) {
    const apiUrl = env.VITE_API_URL;
    if (!apiUrl) return { status: 'error' };

    try {
      // Sin cabeceras de la petición: la API siempre se consulta como visitante anónimo.
      const response = await fetchImpl(`${apiUrl.replace(/\/+$/, '')}${path}`, {
        headers: { Accept: 'application/json' },
        signal: AbortSignal.timeout(API_TIMEOUT_MS),
      });
      if (response.status === 404 || response.status === 403) return { status: 'not_found' };
      if (!response.ok) return { status: 'error' };

      const data = (await response.json())?.data;
      return data && typeof data === 'object' && isValid(data) ? { status: 'ok', data } : { status: 'error' };
    } catch {
      return { status: 'error' };
    }
  };
}

/** Crea el manejador de la función; la plantilla se cachea en memoria mientras viva la instancia. */
export function createMetaHandler({ fetchImpl = (...args) => globalThis.fetch(...args), env = process.env } = {}) {
  const fetchApi = createApiFetcher({ fetchImpl, env });
  let cachedTemplate = null;

  async function loadTemplate(origin, requestHeaders) {
    if (cachedTemplate) return { html: cachedTemplate, fromOrigin: true };

    try {
      // Para atravesar la protección de los despliegues de Vercel se reenvían el bypass y la cookie.
      const headers = { Accept: 'text/html' };
      const bypass = firstHeader(requestHeaders['x-vercel-protection-bypass']);
      if (bypass) headers['x-vercel-protection-bypass'] = bypass;
      const cookie = requestHeaders.cookie;
      if (cookie) headers.cookie = Array.isArray(cookie) ? cookie.join('; ') : cookie;

      // La SPA se publica como `app.html` y la regla `/(.*)` de vercel.json responde con ella a `/index.html`:
      // así `/` puede reescribirse a esta función aunque no exista un `index.html` estático.
      const response = await fetchImpl(`${origin}/index.html`, {
        headers,
        signal: AbortSignal.timeout(TEMPLATE_TIMEOUT_MS),
      });
      if (response.ok) {
        const html = await response.text();
        if (/<\/head>/i.test(html) && html.includes('id="root"')) {
          cachedTemplate = html;
          return { html, fromOrigin: true };
        }
      }
    } catch {
      // Se usa la plantilla de reserva.
    }
    return { html: FALLBACK_TEMPLATE, fromOrigin: false };
  }

  const fetchItem = (itemId) => fetchApi(`/items/${itemId}`, (item) => item.id);
  const fetchRanking = (slug, perPage) => fetchApi(
    `/categories/${slug}/ranking?per_page=${perPage}`,
    (data) => data.category?.slug && Array.isArray(data.ranking),
  );

  /** Banner de la portada o, si no hay o no está disponible, del primer ítem; reserva: la miniatura de la propia lista. */
  async function resolveListImage(list) {
    const firstId = (Array.isArray(list.items) ? list.items : []).find((entry) => entry?.item)?.item.id;
    const candidates = [...new Set([list.cover_item_id, firstId].filter(isUuid))];
    let failed = false;

    for (const id of candidates) {
      const result = await fetchItem(id);
      if (result.status === 'error') failed = true;
      if (result.status !== 'ok') continue;

      const image = getItemImage(result.data, env);
      if (image) return { image, failed };
    }

    return { image: getListThumbImage(list, env), failed };
  }

  const genericPage = (statusCode) => ({ statusCode, meta: null, cacheable: false });

  /** Página con datos de la API. `build` da `{ meta, cacheable }`, o `null` si la página no puede verse. */
  async function resolvePage(isValidParam, fetchData, build) {
    if (!isValidParam) return genericPage(404); // sin llamar a la API: un id que no es UUID provoca un 500 en PostgreSQL

    const { status, data } = await fetchData();
    if (status === 'error') return genericPage(200); // con un 404, los rastreadores darían la página por borrada
    const page = status === 'ok' ? await build(data) : null;
    return page ? { statusCode: 200, cacheable: true, ...page } : genericPage(404);
  }

  async function resolveHomePage(_route, origin) {
    const categories = await fetchApi('/categories');
    const list = categories.status === 'ok' && Array.isArray(categories.data) ? categories.data : null;
    if (!list) return { statusCode: 200, meta: buildHomeMeta({ origin }), cacheable: false };

    const rankings = await Promise.all(
      list.slice(0, 10)
        .filter((category) => isCategorySlug(category?.slug))
        .map(async (category) => ({ category, result: await fetchRanking(category.slug, HOME_LINKS_PER_CATEGORY) })),
    );

    const sections = rankings
      .filter(({ result }) => result.status === 'ok')
      .map(({ category, result }) => ({ category, items: result.data.ranking.slice(0, HOME_LINKS_PER_CATEGORY) }));

    return {
      statusCode: 200,
      meta: buildHomeMeta({ origin, sections }),
      cacheable: sections.length === rankings.length,
    };
  }

  const resolvers = {
    home: resolveHomePage,
    guide: (_, origin) => ({ statusCode: 200, meta: buildGuideMeta({ origin }), cacheable: true }),
    category: ({ categorySlug }, origin) => resolvePage(
      isCategorySlug(categorySlug),
      () => fetchRanking(categorySlug, CATEGORY_LINKS),
      ({ category, ranking }) => ({ meta: buildCategoryMeta(category, ranking.slice(0, CATEGORY_LINKS), { origin }) }),
    ),
    item: ({ itemId }, origin) => resolvePage(
      isUuid(itemId),
      () => fetchItem(itemId),
      (item) => ({ meta: buildItemMeta(item, { origin, env }) }),
    ),
    list: ({ slug }, origin) => resolvePage(
      isSlug(slug),
      () => fetchApi(`/lists/${slug}`, (list) => list.slug),
      async (list) => {
        // Defensa en profundidad: sin sesión la API no devuelve listas privadas ni ocultadas, pero no se usa nada de ellas.
        if (list.visibility === 'private' || list.is_hidden_by_moderation === true) return null;
        const { image, failed } = await resolveListImage(list);
        return { meta: buildListMeta(list, { origin, image }), cacheable: !failed };
      },
    ),
    profile: ({ username }, origin) => resolvePage(
      isUsername(username),
      () => fetchApi(`/users/${username}`, (profile) => profile.username),
      // Defensa en profundidad: la API devuelve 404 para los perfiles privados.
      (profile) => (profile.is_public === true ? { meta: buildProfileMeta(profile, { origin, env }) } : null),
    ),
    person: ({ slug }, origin) => resolvePage(
      isSlug(slug),
      () => fetchApi(`/people/${slug}`, (person) => person.slug),
      (person) => ({ meta: buildPersonMeta(person, { origin }) }),
    ),
    // Sin caché: al anular el enlace, el nombre de quien invita no puede seguir saliendo desde el CDN.
    comparison: ({ code }, origin) => resolvePage(
      isComparisonCode(code),
      () => fetchApi(`/comparisons/${code}`),
      ({ inviter }) => ({ meta: buildComparisonMeta(inviter, { origin, code }), cacheable: false }),
    ),
  };

  return async function handler(req, res) {
    const headers = req.headers ?? {};
    const origin = getSiteOrigin(headers);
    const route = parseRoute(req);
    const template = await loadTemplate(origin, headers);

    const page = await resolvers[route.type](route, origin);
    const meta = page.meta ?? buildDefaultMeta({ origin });
    // Solo se cachea con la plantilla real: así, aunque el CDN sirviera la respuesta a un navegador, este recibiría la SPA completa.
    const cacheable = template.fromOrigin && page.cacheable;

    res.statusCode = page.statusCode;
    res.setHeader('Content-Type', 'text/html; charset=utf-8');
    res.setHeader('Cache-Control', cacheable ? CACHE_CONTROL_OK : CACHE_CONTROL_NONE);
    if (meta.robots) res.setHeader('X-Robots-Tag', meta.robots);
    res.end(injectMeta(template.html, meta));
  };
}
