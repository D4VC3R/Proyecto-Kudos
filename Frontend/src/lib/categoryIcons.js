import { Clapperboard, Gamepad2, LayoutGrid, MapPin, Tv } from 'lucide-react';

const CATEGORY_SLUG_ICONS = {
  'videojuegos': Gamepad2,
  'peliculas': Clapperboard,
  'series': Tv,
  'destinos': MapPin,
};

// Iconos lucide admitidos en `category.icon` (en kebab-case).
const CATEGORY_ICONS_BY_NAME = {
  'gamepad-2': Gamepad2,
  'clapperboard': Clapperboard,
  'tv': Tv,
  'map-pin': MapPin,
};

// Icono de una categoría: el suyo (`category.icon`) o, si no tiene, el de su slug.
export const resolveCategoryIcon = (category) =>
  CATEGORY_ICONS_BY_NAME[category?.icon] || CATEGORY_SLUG_ICONS[category?.slug] || LayoutGrid;
