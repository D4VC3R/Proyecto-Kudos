import {useQuery, keepPreviousData} from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
/*
* Hook personalizado para consumir los datos relativos a las categorías.
* Utiliza una instancia del cliente axios ya configurada para las peticiones y react-query para el manejo de datos y caché.
* */

// Claves de caché, react-query guarda los datos en caché bajo la clave correspondiente, evitando recargas innecesarias y permitiendo compartir datos entre componentes que usen la misma clave.
// Por eso no se necesitan Proveedores específicos para cada hook, basta con usar las mismas claves.
const CATEGORIES_KEYS = {
  all: ['categories'],
  detail: (slug) => ['categories', slug],
  ranking: (slug, page, limit) => ['categories', slug, 'ranking', page, limit],
  nextItem: (slug) => ['categories', slug, 'next-item'],
  filters: (slug) => ['categories', slug, 'filters'],
};

// Hook para obtener la lista de categorías. Devuelve un array de categorías con su información básica (id, name, description, slug).
export const useCategories = () => {
  return useQuery({
    queryKey: CATEGORIES_KEYS.all,
    queryFn: () => axiosClient.get('/categories'),
    select: (response) => response.data, // De la respuesta nos quedamos con data, que es el array de categorías.
    placeholderData: keepPreviousData,
    staleTime: 1000 * 60 * 60 * 24
  });
};

// Ranking de una categoría por páginas. Mientras llega la página nueva se ve la anterior, pero solo si
// es de la misma categoría: así no aparece un momento el ranking de otra.
export const useCategoryRanking = (categorySlug, page = 1, perPage = 10) => {
  return useQuery({
    queryKey: CATEGORIES_KEYS.ranking(categorySlug, page, perPage),
    queryFn: () => axiosClient.get(`/categories/${categorySlug}/ranking`, {params: {page, per_page: perPage}}),
    enabled: !!categorySlug,
    placeholderData: (previousData, previousQuery) =>
      previousQuery?.queryKey[1] === categorySlug ? keepPreviousData(previousData) : undefined,
    staleTime: 1000 * 60 * 5,
  });
};

// Llama al siguiente item mientras el backend no devuelva un null.
export const useNextCategoryItem = (categorySlug) => {
  return useQuery({
    queryKey: CATEGORIES_KEYS.nextItem(categorySlug),
    queryFn: () => axiosClient.get(`/categories/${categorySlug}/next-item`),
    select: (response) => response ? {data: response.data, meta: response.meta} : null,
    enabled: !!categorySlug,
    // Una categoría inexistente no aparece al reintentar; el resto conserva el reintento global.
    retry: (failureCount, error) => error?.status !== 404 && failureCount < 1,
  });
};

// Atributos por los que se puede filtrar una categoría, con sus valores y su número de fichas. El backend los cachea 1 h.
export const useCategoryFilters = (categorySlug, options = {}) => {
  return useQuery({
    queryKey: CATEGORIES_KEYS.filters(categorySlug),
    queryFn: () => axiosClient.get(`/categories/${categorySlug}/filters`),
    select: (response) => response.data,
    staleTime: 1000 * 60 * 60,
    ...options,
  });
};

// Información detallada de la categoría. Mismo funcionamiento que el resto de hooks.
export const useCategoryDetail = (categorySlug) => {
  return useQuery({
    queryKey: CATEGORIES_KEYS.detail(categorySlug),
    queryFn: () => axiosClient.get(`/categories/${categorySlug}`),
    select: (response) => response.data,
    enabled: !!categorySlug,
    placeholderData: keepPreviousData,
    // Una categoría inexistente no aparece al reintentar; el resto conserva el reintento global.
    retry: (failureCount, error) => error?.status !== 404 && failureCount < 1,
  });
};