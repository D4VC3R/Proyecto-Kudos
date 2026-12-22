import {
  Clock,
  CheckCircle,
  XCircle,
  AlertCircle,
  Building2,
  Landmark,
  Disc,
  Mic2,
  Clapperboard, Tv, Gamepad2, Book, Plane, Users, FileText, LayoutGrid, Target, User as UserIcon, List, ThumbsUp,
  BarChart3, MapPin, BookmarkPlus, EyeOff, ListOrdered, Flag, ShieldCheck
} from 'lucide-react';

export const PROPOSAL_STATUS_CONFIG = {
  pending: {
    icon: Clock,
    label: 'Pendiente'
  },
  accepted: {
    icon: CheckCircle,
    label: 'Aceptada'
  },
  rejected: {
    icon: XCircle,
    label: 'Rechazada'
  },
  changes_requested: {
    icon: AlertCircle,
    label: 'Cambios solicitados'
  }
};

// Iconos por slug de categoría para el placeholder de los ítems sin imagen.
export const CATEGORY_SLUG_ICONS = {
  'videojuegos': Gamepad2,
  'albumes-musicales': Disc,
  'artistas-musicales': Mic2,
  'libros': Book,
  'peliculas': Clapperboard,
  'series': Tv,
  'ciudades': Building2,
  'politicos': Landmark,
  'paises': Plane,
  'destinos': MapPin,
};

// Iconos lucide admitidos en `category.icon` (llega en la F1, en kebab-case).
export const CATEGORY_ICONS_BY_NAME = {
  'gamepad-2': Gamepad2,
  'disc': Disc,
  'mic-2': Mic2,
  'book': Book,
  'clapperboard': Clapperboard,
  'tv': Tv,
  'building-2': Building2,
  'landmark': Landmark,
  'plane': Plane,
  'map-pin': MapPin,
  'layout-grid': LayoutGrid,
};

// Icono por defecto cuando la categoría no tiene uno asociado.
export const DEFAULT_CATEGORY_ICON = LayoutGrid;

// Objeto con la configuración de las pestañas para el panel de administración.
export const adminTabs = [
  { name: 'Usuarios', to: '/admin/users', icon: Users },
  { name: 'Propuestas', to: '/admin/proposals', icon: FileText },
  { name: 'Categorías', to: '/admin/categories', icon: LayoutGrid },
  { name: 'Ítems', to: '/admin/items', icon: Target },
  { name: 'Listas', to: '/admin/lists', icon: ListOrdered },
  { name: 'Reportes', to: '/admin/reports', icon: Flag },
];

// Objeto con la configuración de las pestañas para el panel de perfil.
export const profileTabs = [
  { id: 'info', name: 'Información', icon: UserIcon },
  { id: 'proposals', name: 'Mis propuestas', icon: List },
  { id: 'votes', name: 'Historial de votos', icon: ThumbsUp },
  { id: 'stats', name: 'Estadísticas', icon: BarChart3 },
  { id: 'privacy', name: 'Privacidad', icon: ShieldCheck },
];

// Pasos de la votación en dos pasos: "¿Lo conoces?", valorar o interés.
export const VOTE_STEPS = {
  KNOW: 'know',
  RATE: 'rate',
  INTEREST: 'interest',
};

// Niveles de valoración: texto, nota que se envía y tecla. De peor a mejor, para que 1–5 sigan la fila de números.
export const VOTE_LEVELS = [
  { key: '1', score: 2, label: 'No me gustó' },
  { key: '2', score: 4, label: 'Flojo' },
  { key: '3', score: 6, label: 'Bien' },
  { key: '4', score: 8, label: 'Muy bien' },
  { key: '5', score: 10, label: 'Me encantó' },
];

// Palabra de cada nota de 0 a 100: vale la última cuyo `from` no la supera.
export const RATING_WORDS = [
  { from: 0, label: 'No me gustó' },
  { from: 30, label: 'Flojo' },
  { from: 50, label: 'Bien' },
  { from: 70, label: 'Muy bien' },
  { from: 90, label: 'Me encantó' },
];

// Zonas de color del dial de votación.
export const RATING_ZONES = [
  { from: 0, to: 50, color: 'text-rating-low' },
  { from: 50, to: 80, color: 'text-rating-mid' },
  { from: 80, to: 100, color: 'text-rating-high' },
];

// Etiqueta e icono de cada tipo de voto del usuario. `skip` es el nombre heredado de `not_interested`.
export const VOTE_TYPE_BADGES = {
  vote: { label: 'Votado', icon: CheckCircle },
  want: { label: 'En tu wishlist', icon: BookmarkPlus },
  not_interested: { label: 'No te interesa', icon: EyeOff },
  skip: { label: 'No te interesa', icon: EyeOff },
};

// Título y descripción de la portada. Deben coincidir con `HOME_TITLE` y `DEFAULT_DESCRIPTION` de `api/_lib/seo.js`
// y con el `<title>` y la `description` de `index.html`: esa función no puede importar nada de `src/`.
export const SITE_TITLE = 'Kudos · Vota y descubre las mejores películas, series, videojuegos y destinos';
export const SITE_DESCRIPTION = 'Puntúa pelis, series, videojuegos y destinos, crea listas y descubre qué opina la comunidad en Kudos.';
