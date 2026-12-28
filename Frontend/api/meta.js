import { createMetaHandler } from './_lib/seo.js';

/**
 * Vercel Function: devuelve la SPA compilada con <title>, description, og:*, twitter:* y JSON-LD
 * de la portada /, de /como-funciona, de las categorías /:categorySlug, de la ficha /:categorySlug/item/:itemId, de las listas /listas/:slug,
 * de las personas /persona/:slug, de los perfiles públicos /u/:username y de los enlaces de comparación /comparar/:code.
 * La portada y las categorías añaden además enlaces a las fichas dentro de #root.
 * vercel.json solo reescribe aquí las peticiones de rastreadores; los navegadores siguen recibiendo la SPA. Lee VITE_API_URL y VITE_STORAGE_URL del entorno de Vercel.
 */
export default createMetaHandler();
