import { Book, Building2, Clapperboard, Disc, Gamepad2, Landmark, LayoutGrid, MapPin, Mic2, Plane, Tv } from 'lucide-react';

const CATEGORY_SLUG_ICONS = {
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

// Iconos lucide admitidos en `category.icon` (en kebab-case).
const CATEGORY_ICONS_BY_NAME = {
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

// Icono de una categoría: el suyo (`category.icon`) o, si no tiene, el de su slug.
export const resolveCategoryIcon = (category) =>
  CATEGORY_ICONS_BY_NAME[category?.icon] || CATEGORY_SLUG_ICONS[category?.slug] || LayoutGrid;
