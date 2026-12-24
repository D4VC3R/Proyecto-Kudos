import { useMemo, useRef } from 'react';
import { useParams, useSearchParams } from 'react-router-dom';
import { useFilters } from '../../hooks/useFilters.js';
import { useCategory, useCategoryFilters } from './useCategoryQueries.js';
import { useProfile } from '../profile/useUserQueries.js';
import { useInfiniteItems } from '../items/useItemQueries.js';
import { useInfiniteScroll } from '../../hooks/useInfiniteScroll.js';
import { MIN_SEARCH_LENGTH } from '../../lib/search.js';
import { getActiveFilters, getFilterableAttributes, getFilterOptions } from '../items/attributes.js';
import { selectIsAuthenticated, useSessionStore } from '../../store/useSessionStore.js';

// Categorías con el filtro «En mis plataformas», y su parámetro en la URL. No lleva las plataformas: son privadas, y el
// enlace se puede compartir.
const VIDEO_CATEGORIES = ['peliculas', 'series'];
const MY_PLATFORMS_PARAM = 'my_platforms';

export const useExplorePage = () => {
  const { categorySlug } = useParams();
  const [searchParams, setSearchParams] = useSearchParams();
  const filtersRef = useRef(null);

  const { category, isLoading: isLoadingCategory } = useCategory(categorySlug);

  const {
    searchInput,
    debouncedSearch,
    handleSearchChange,
    sortValue,
    handleSortChange,
    sortBy,
    sortOrder,
  } = useFilters({ initialSort: 'vote_avg|desc', minSearchLength: MIN_SEARCH_LENGTH });

  const schema = category?.attribute_schema;
  const activeFilters = useMemo(() => getActiveFilters(schema, searchParams), [schema, searchParams]);

  const hasPlatformsFilter = useSessionStore(selectIsAuthenticated) && VIDEO_CATEGORIES.includes(categorySlug);
  const { data: profile, isLoading: isLoadingProfile } = useProfile({ enabled: hasPlatformsFilter });
  const platformIds = profile?.watch_provider_ids ?? [];
  const isOnMyPlatforms = hasPlatformsFilter && searchParams.has(MY_PLATFORMS_PARAM) && (isLoadingProfile || platformIds.length > 0);
  const isLoadingPlatforms = isOnMyPlatforms && isLoadingProfile;

  const activeKeys = [...Object.keys(activeFilters), ...(isOnMyPlatforms ? [MY_PLATFORMS_PARAM] : [])];
  // Hasta que llegan las categorías no se sabe qué parámetros son filtros: se supone que lo son para reservar su sitio.
  const hasActiveFilters = category ? activeKeys.length > 0 : searchParams.toString() !== '';

  const { data: categoryFilters } = useCategoryFilters(categorySlug, { enabled: !!category });

  // Los selectores salen ya del esquema, que llega con las categorías, para que la rejilla no baje cuando llegan sus valores.
  const filters = useMemo(
    () => (categoryFilters ?? getFilterableAttributes(schema)).map(({ key, label, values }) => ({
      key,
      label,
      value: activeFilters[key] ?? '',
      options: getFilterOptions(values, activeFilters[key]),
      isDisabled: !values,
    })),
    [categoryFilters, schema, activeFilters]
  );

  // `replace`: cambiar de filtro no llena el historial, y «atrás» vuelve a la ficha de la que se venía.
  const updateSearchParams = (update) => setSearchParams((previous) => {
    const next = new URLSearchParams(previous);
    update(next);
    return next;
  }, { replace: true, preventScrollReset: true });

  const handleFilterChange = (key, value) => updateSearchParams((params) => {
    if (value) params.set(key, value);
    else params.delete(key);
  });

  const handlePlatformsChange = (isChecked) => handleFilterChange(MY_PLATFORMS_PARAM, isChecked ? '1' : '');

  const handleClearFilters = () => {
    updateSearchParams((params) => activeKeys.forEach((key) => params.delete(key)));
    // El botón pulsado desaparece con los filtros: sin esto, el foco se perdería.
    filtersRef.current?.querySelector('select')?.focus();
  };

  const {
    data,
    isLoading,
    isError,
    isPlaceholderData,
    fetchNextPage,
    hasNextPage,
    isFetchingNextPage
  } = useInfiniteItems(
    {
      category_slug: categorySlug,
      search: debouncedSearch,
      filters: Object.keys(activeFilters).length > 0 ? activeFilters : undefined,
      watch_providers: isOnMyPlatforms ? platformIds : undefined,
      sort_by: sortBy,
      sort_order: sortOrder,
      per_page: 20
    },
    // Sin las plataformas todavía, pediría el listado sin filtrar.
    { enabled: !!category && !isLoadingPlatforms }
  );

  const observerRef = useInfiniteScroll({ isFetchingNextPage, hasNextPage, fetchNextPage });

  const flattenedItems = useMemo(() => {
    return data?.pages.flatMap((page) => page.data) || [];
  }, [data]);

  const displayCategoryName = useMemo(() => {
    if (category) return category.name;
    return categorySlug ? categorySlug.charAt(0).toUpperCase() + categorySlug.slice(1).replace(/-/g, ' ') : '';
  }, [category, categorySlug]);

  return {
    state: {
      searchInput,
      sortValue,
      // Al quitar los filtros de un resultado vacío, lo anterior no son tarjetas que mantener: se ve la carga.
      isLoading: isLoadingCategory || isLoadingPlatforms || (isLoading && !data) || (isPlaceholderData && flattenedItems.length === 0),
      isError,
      flattenedItems,
      displayCategoryName,
      isFetchingNextPage,
      showNotFound: !isLoadingCategory && !category,
      filters,
      platforms: hasPlatformsFilter ? { isLoading: isLoadingProfile, hasChosen: platformIds.length > 0, isActive: isOnMyPlatforms } : null,
      isLoadingFilters: isLoadingCategory,
      hasActiveFilters,
    },
    actions: {
      handleSearchChange,
      handleSortChange,
      handleFilterChange,
      handlePlatformsChange,
      handleClearFilters,
    },
    refs: {
      observerRef,
      filtersRef,
    }
  };
};
