import { useMemo } from 'react';
import { useParams } from 'react-router-dom';
import { useFilters } from '../common/useFilters.js';
import { useCategories } from '../categories/useCategoryQueries.js';
import { useInfiniteItems } from '../items/useItemQueries.js';
import { useInfiniteScroll } from '../common/useInfiniteScroll.js';
import { MIN_SEARCH_LENGTH } from '../../lib/search.js';

/**
 * Hook personalizado para manejar la lógica de la página de exploración.
 *
 * @return {object} Objeto con el estado, acciones y refs necesarios para la página de exploración.
 * - `state`: Contiene el estado actual de la página, incluyendo el slug de la categoría, input de búsqueda, ordenamiento, estado de carga y error, items a mostrar, nombre de la categoría para mostrar, si se están cargando más items y `showNotFound` (la categoría no existe).
 * - `actions`: Funciones para manejar cambios en el input de búsqueda y ordenamiento.
 * - `refs`: Referencias necesarias para implementar el scroll infinito.
 * */
export const useExplorePage = () => {
  const { categorySlug } = useParams();

  // La existencia sale de la lista cacheada para no pedir ítems de un slug que no existe.
  const { data: categories, isLoading: isLoadingCategory } = useCategories();
  const category = useMemo(
    () => categories?.find((c) => c.slug === categorySlug) ?? null,
    [categories, categorySlug]
  );

  const {
    searchInput,
    debouncedSearch,
    handleSearchChange,
    sortValue,
    handleSortChange,
    sortBy,
    sortOrder,
  } = useFilters({ initialSort: 'vote_avg|desc', minSearchLength: MIN_SEARCH_LENGTH });

  const {
    data,
    isLoading,
    isError,
    fetchNextPage,
    hasNextPage,
    isFetchingNextPage
  } = useInfiniteItems(
    {
      category_slug: categorySlug,
      search: debouncedSearch,
      sort_by: sortBy,
      sort_order: sortOrder,
      per_page: 20
    },
    { enabled: !!category }
  );

  const observerRef = useInfiniteScroll({ isFetchingNextPage, hasNextPage, fetchNextPage });

  const flattenedItems = useMemo(() => {
    return data?.pages.flatMap((page) => page.data) || [];
  }, [data]);

  const displayCategoryName = useMemo(() => {
    if (flattenedItems.length > 0 && flattenedItems[0].category) {
      return flattenedItems[0].category.name;
    }
    return categorySlug ? categorySlug.charAt(0).toUpperCase() + categorySlug.slice(1).replace(/-/g, ' ') : '';
  }, [flattenedItems, categorySlug]);

  return {
    state: {
      categorySlug,
      searchInput,
      sortValue,
      isLoading: isLoadingCategory || (isLoading && !data),
      isError,
      flattenedItems,
      displayCategoryName,
      isFetchingNextPage,
      showNotFound: !isLoadingCategory && !category,
    },
    actions: {
      handleSearchChange,
      handleSortChange,
    },
    refs: {
      observerRef,
    }
  };
};