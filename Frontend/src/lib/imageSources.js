// Ancho máximo de cada variante de la imagen de un ítem (`MediaManager::processItemVariants`, en el backend). La
// original nunca se amplía, así que cada variante mide lo menos entre ese máximo y el ancho original (`meta.width`).
const VARIANT_MAX_WIDTHS = { thumb: 400, banner: 1280 };

// Ancho con el que se pinta la tarjeta en la rejilla (2, 3, 4 y 6 columnas) y en las filas de la portada, que son algo
// más estrechas; por encima de 1200 px el contenido deja de crecer. Mejor pasarse un poco que quedarse corto.
export const CARD_IMAGE_SIZES = '(min-width: 1200px) 180px, (min-width: 1024px) 16vw, (min-width: 768px) 25vw, (min-width: 640px) 33vw, 50vw';

// El póster de la ficha (y el de votar y el del onboarding): hasta 256 px y, en escritorio, la columna de 360 px.
export const POSTER_IMAGE_SIZES = '(min-width: 1024px) 360px, 256px';

/**
 * `srcset` de la imagen de un ítem con sus variantes `thumb` y `banner`, cada una con su ancho real. `resolveUrl`
 * convierte la ruta de cada variante en su URL. Sin dos anchos distintos no hay nada que elegir y devuelve
 * `undefined`: basta con `src`.
 */
export const buildItemSrcSet = (image, resolveUrl = (path) => path) => {
  const variants = image?.variants ?? {};
  const original = image?.meta?.width;
  const limit = typeof original === 'number' && original > 0 ? original : Infinity;

  const candidates = [];
  for (const [name, maxWidth] of Object.entries(VARIANT_MAX_WIDTHS)) {
    const url = variants[name] ? resolveUrl(variants[name]) : null;
    const width = Math.min(maxWidth, limit);
    // Si la original no llega a 400 px, las dos miden lo mismo: se queda la miniatura, que es la que ya se ha bajado.
    if (url && !candidates.some((candidate) => candidate.width === width)) candidates.push({ url, width });
  }

  return candidates.length > 1 ? candidates.map(({ url, width }) => `${url} ${width}w`).join(', ') : undefined;
};
