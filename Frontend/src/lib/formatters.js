import {CATEGORY_ICONS_BY_NAME, CATEGORY_SLUG_ICONS, DEFAULT_CATEGORY_ICON} from "./constants.js";

export const formatDate = (dateString) => {
  if (!dateString) return '';
  return new Date(dateString).toLocaleDateString('es-ES', {
    day: 'numeric',
    month: 'short',
    year: 'numeric'
  });
};

/**
 * Convierte una ruta relativa de la base de datos en una URL absoluta del Storage.
 * @param {string} path - La ruta de la imagen (ej: 'avatars/1.jpg')
 * @returns {string|null} - La URL completa o null si no hay ruta.
 */
export const getStorageUrl = (path) => {
  if (!path) return null;

  // Si por algún motivo la ruta ya es una URL completa (ej: una imagen externa), la respetamos
  if (path.startsWith('http://') || path.startsWith('https://')) {
    return path;
  }

  const baseUrl = import.meta.env.VITE_STORAGE_URL;

  // Limpiamos barras extra por si el baseUrl termina en '/' y el path empieza por '/'
  const cleanBaseUrl = baseUrl.endsWith('/') ? baseUrl.slice(0, -1) : baseUrl;
  const cleanPath = path.startsWith('/') ? path : `/${path}`;

  return `${cleanBaseUrl}${cleanPath}`;
};

export const formatStatus = (status) => {
  switch (status.toLowerCase()) {
    case 'active':
      return 'ACTIVO';
    case 'inactive':
      return 'INACTIVO';
    case 'pending':
      return 'PENDIENTE';
    case 'rejected':
      return 'RECHAZADA';
    case 'accepted':
      return 'ACEPTADA';
    case 'changes_requested':
      return 'CAMBIOS SOLICITADOS';
    case 'resolved':
      return 'RESUELTO';
    case 'dismissed':
      return 'DESCARTADO';
    default: return status;
  }
}

// Icono de una categoría: primero `category.icon` (nombre lucide en kebab-case), después el slug y, si no, uno genérico.
export const resolveCategoryIcon = (category) =>
  CATEGORY_ICONS_BY_NAME[category?.icon] || CATEGORY_SLUG_ICONS[category?.slug] || DEFAULT_CATEGORY_ICON;



// "1 voto", "N votos"; sin recuento o con 0, "Sin votos".
export const formatVotes = (count) => {
  const n = Number(count) || 0;
  if (n <= 0) return 'Sin votos';
  return n === 1 ? '1 voto' : `${n} votos`;
};

// Recuentos con separador de miles en español («12.345»); como en es-ES, los de 4 cifras no se agrupan («1234»).
const COUNT_FORMATTER = new Intl.NumberFormat('es-ES', { maximumFractionDigits: 0 });
export const formatCount = (value) => COUNT_FORMATTER.format(Number(value) || 0);

// Nota media como entero sobre 100, o null si no hay votos. El 0 es una nota: compárala con `null`.
export const formatScore = (average) => (average == null ? null : Math.round(average));
