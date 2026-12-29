// Longitud mínima de una búsqueda: el backend valida `search` con min:2.
export const MIN_SEARCH_LENGTH = 2;

// Devuelve el término recortado si tiene al menos `minLength` caracteres; si no, undefined (no se envía).
// Cuenta puntos de código ([...term]) para coincidir con mb_strlen del backend.
export const normalizeSearchTerm = (value, minLength = MIN_SEARCH_LENGTH) => {
  if (typeof value !== 'string') return undefined;
  const term = value.trim();
  const length = [...term].length;
  return length > 0 && length >= minLength ? term : undefined;
};

// URL de la página de resultados.
export const buildSearchUrl = (term) => `/buscar?q=${encodeURIComponent(term)}`;

// URL de la ficha de un ítem; null si no trae categoría.
export const buildItemUrl = (item) => (item?.category?.slug ? `/${item.category.slug}/item/${item.id}` : null);

// Id del ítem tras POST /catalog/import: 201 devuelve la ficha (data.id); 200, { item_id }.
export const getImportedItemId = (response) => response?.data?.id ?? response?.data?.item_id ?? null;
