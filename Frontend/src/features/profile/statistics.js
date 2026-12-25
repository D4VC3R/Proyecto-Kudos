// "2026-01" → fecha en hora local, para que la zona horaria no cambie el mes.
const toDate = (month) => {
  const [year, number] = month.split('-').map(Number);
  return new Date(year, number - 1);
};

/** "2026-01" → "enero de 2026". */
export const formatMonth = (month) => toDate(month).toLocaleDateString('es-ES', { month: 'long', year: 'numeric' });

const formatShortMonth = (month) => toDate(month).toLocaleDateString('es-ES', { month: 'short', year: '2-digit' });

/**
 * Los meses de `monthly_activity` con lo que mide cada barra, en porcentaje del mes con más títulos.
 *
 * @param {{ month: string, rated: number, imported: number }[]} months `imported` va aparte: no está en `rated`.
 */
export const getActivityBars = (months) => {
  const max = Math.max(1, ...months.map(({ rated, imported }) => rated + imported));

  return months.map(({ month, rated, imported }) => ({
    month,
    name: formatMonth(month),
    shortName: formatShortMonth(month),
    rated,
    imported,
    ratedWidth: (rated / max) * 100,
    importedWidth: (imported / max) * 100,
  }));
};

/** Categoría con más títulos valorados, o `null` si no hay ninguno. `favorite_category` cuenta también los retirados. */
export const getFavoriteCategory = (byCategory) => byCategory.reduce(
  (favorite, { category, ratings: { titles } }) => (titles > (favorite?.titles ?? 0) ? { name: category.name, titles } : favorite),
  null,
)?.name ?? null;
