// Filas de "Para ti" de la portada.

// Inicio del título según el motivo de la fila; detrás va el nombre del ítem de origen, si lo tiene.
const REASON_TITLES = {
  rating: 'Porque te gustó',
  wishlist: 'Porque quieres ver',
  affinity: 'A tus almas gemelas les encanta…',
  popular: 'Populares',
};

// Una fila por grupo con ítems: `title`, `because` (nombre del ítem de origen o null) e `items`.
export const getForYouRows = (groups = []) => groups
  .filter((group) => group.items?.length)
  .map((group) => ({
    key: group.because?.id ?? group.reason ?? 'popular',
    title: REASON_TITLES[group.reason] ?? REASON_TITLES[group.because ? 'rating' : 'popular'],
    because: group.because?.name ?? null,
    items: group.items,
  }));
