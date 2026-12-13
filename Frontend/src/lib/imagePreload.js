// URL completas de las imágenes que ya se han descargado y decodificado fuera de la página, y las que están en camino.
const ready = new Set();
const pending = new Set();

/**
 * Descarga y decodifica una imagen sin pintarla, para que el `<img>` que la use después la encuentre en la caché.
 * Si ese `<img>` lleva `srcset` y `sizes`, se pasan los mismos: así el navegador elige aquí la misma variante. La
 * imagen se identifica siempre por `url` (su `src`).
 */
export const preloadImage = (url, { srcSet, sizes } = {}) => {
  if (!url || ready.has(url) || pending.has(url) || typeof Image === 'undefined') return;
  pending.add(url);
  const img = new Image();
  img.decoding = 'async';
  if (srcSet) {
    if (sizes) img.sizes = sizes;
    img.srcset = srcSet;
  }
  img.src = url;
  img.decode()
    .then(() => { ready.add(url); }, () => {}) // una imagen rota se pide otra vez cuando haga falta
    .finally(() => { pending.delete(url); });
};

/** La imagen ya se ha precargado entera: un `<img>` con esa URL la pinta sin esperar a la red. */
export const isImagePreloaded = (url) => !!url && ready.has(url);
