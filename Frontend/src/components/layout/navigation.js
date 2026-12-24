// Primer segmento de las páginas que agrupa «Mi Kudos».
const MY_KUDOS_SEGMENTS = new Set(['profile', 'wishlist', 'mis-listas', 'importar', 'almas-gemelas', 'conexiones', 'mensajes', 'siguiendo', 'tus-kudos', 'admin']);

/**
 * Sección de la barra inferior a la que pertenece una ruta: `home`, `discover`, `search`, `ranking` o `my-kudos`, o
 * null si no es de ninguna (una categoría, una ficha, los textos legales…).
 */
export const getActiveSection = (pathname) => {
  const [first, second] = pathname.split('/').filter(Boolean);
  if (!first) return 'home';
  // La cola de cada categoría (`/series/descubrir`) también es Descubrir.
  if (first === 'descubrir' || second === 'descubrir') return 'discover';
  if (first === 'buscar') return 'search';
  if (first === 'ranking') return 'ranking';
  return MY_KUDOS_SEGMENTS.has(first) ? 'my-kudos' : null;
};
