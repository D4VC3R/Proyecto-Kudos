import { Handshake, HeartHandshake, MessageCircle, Rss, UsersRound } from 'lucide-react';

/** Pestañas de «Social», en orden. La primera es la que abre la sección. */
export const socialTabs = [
  { id: 'soulmates', label: 'Almas gemelas', to: '/almas-gemelas', icon: UsersRound },
  { id: 'connections', label: 'Conexiones', to: '/conexiones', icon: Handshake },
  { id: 'messages', label: 'Mensajes', to: '/mensajes', icon: MessageCircle },
  { id: 'following', label: 'Siguiendo', to: '/siguiendo', icon: Rss },
  { id: 'compare', label: 'Comparar', to: '/profile/compare', icon: HeartHandshake },
];

/** Pestaña de «Social» a la que pertenece una ruta, también en sus páginas de dentro (`/mensajes/7`). */
export const getActiveSocialTab = (pathname) => (
  socialTabs.find(({ to }) => pathname === to || pathname.startsWith(`${to}/`))
);

// Primer segmento de las páginas que agrupa «Mi Kudos», sin las de «Social», que son otra sección.
const MY_KUDOS_SEGMENTS = new Set(['profile', 'wishlist', 'mis-listas', 'importar', 'tus-kudos', 'admin']);

/**
 * Sección de la navegación principal a la que pertenece una ruta: `home`, `discover`, `search`, `ranking`, `social` o
 * `my-kudos`, o null si no es de ninguna (una categoría, una ficha, los textos legales…).
 */
export const getActiveSection = (pathname) => {
  const [first, second] = pathname.split('/').filter(Boolean);
  if (!first) return 'home';
  // La cola de cada categoría (`/series/descubrir`) también es Descubrir.
  if (first === 'descubrir' || second === 'descubrir') return 'discover';
  if (first === 'buscar') return 'search';
  if (first === 'ranking') return 'ranking';
  // Antes que «Mi Kudos»: `/profile/compare` cuelga del perfil, pero es de «Social».
  if (getActiveSocialTab(pathname)) return 'social';
  return MY_KUDOS_SEGMENTS.has(first) ? 'my-kudos' : null;
};

/** `aria-current` del enlace a una sección: `page` si es la página abierta y `true` en las demás de la sección. */
export const getSectionCurrent = (pathname, { section, to }) => {
  if (getActiveSection(pathname) !== section) return undefined;
  return pathname === to ? 'page' : 'true';
};
