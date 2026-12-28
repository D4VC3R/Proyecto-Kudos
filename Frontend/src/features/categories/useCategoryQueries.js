import {useQuery, keepPreviousData} from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';

export const CATEGORIES_KEYS = {
  all: ['categories'],
  ranking: (slug, page, limit) => ['categories', slug, 'ranking', page, limit],
  curiosities: (slug) => ['categories', slug, 'ranking', 'curiosities'],
  nextItem: (slug) => ['categories', slug, 'next-item'],
  filters: (slug) => ['categories', slug, 'filters'],
};

// Las categorías activas.
export const useCategories = () => {
  return useQuery({
    queryKey: CATEGORIES_KEYS.all,
    queryFn: () => axiosClient.get('/categories'),
    select: (response) => response.data,
    placeholderData: keepPreviousData,
    staleTime: 1000 * 60 * 60 * 24
  });
};

// Una categoría por su slug. Sale de la lista, que está en caché, para no pedir nada de un slug que no existe.
export const useCategory = (slug) => {
  const { data: categories, isLoading, isError } = useCategories();
  return { category: categories?.find((category) => category.slug === slug), isLoading, isError };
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

// Qué título de la categoría destaca en cada cosa.
export const useCategoryCuriosities = (categorySlug) => {
  return useQuery({
    queryKey: CATEGORIES_KEYS.curiosities(categorySlug),
    queryFn: () => axiosClient.get(`/categories/${categorySlug}/ranking/curiosities`),
    select: (response) => response.data,
    enabled: !!categorySlug,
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
