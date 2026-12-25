import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useLocation, useParams, useSearchParams } from 'react-router-dom';
import { useCategory, useCategoryFilters } from './useCategoryQueries.js';
import { useProfile } from '../profile/useUserQueries.js';
import { ITEM_KEYS, useInfiniteItems } from '../items/useItemQueries.js';
import { useInfiniteScroll } from '../../hooks/useInfiniteScroll.js';
import { useMediaQuery } from '../../hooks/useMediaQuery.js';
import { normalizeSearchTerm } from '../../lib/search.js';
import { formatTitles } from '../../lib/text.js';
import {
  applyChanges, clearFilters, getChips, getFilters, getSorts, MY_PLATFORMS, readActive, readSort, toApiParams, UNRATED,
} from './exploreFilters.js';
import { selectIsAuthenticated, useSessionStore } from '../../store/useSessionStore.js';

// Categorías con el filtro «En mis plataformas».
const VIDEO_CATEGORIES = ['peliculas', 'series'];

const SEARCH_DELAY = 400;
const MAX_SEARCH_LENGTH = 255;

const toSearchTerm = (value) => normalizeSearchTerm(value?.slice(0, MAX_SEARCH_LENGTH)) ?? '';

export const useExplorePage = () => {
  const { categorySlug } = useParams();
  const { key: visit } = useLocation();
  const [searchParams, setSearchParams] = useSearchParams();
  const filtersRef = useRef(null);
  const isDesktop = useMediaQuery('(min-width: 64rem)');
  const isAuthenticated = useSessionStore(selectIsAuthenticated);

  const { category, isLoading: isLoadingCategory } = useCategory(categorySlug);
  const schema = category?.attribute_schema;

  const hasPlatformsFilter = isAuthenticated && VIDEO_CATEGORIES.includes(categorySlug);
  const { data: profile, isLoading: isLoadingProfile } = useProfile({ enabled: hasPlatformsFilter });
  const platformIds = profile?.watch_provider_ids ?? [];
  const canUsePlatforms = hasPlatformsFilter && (isLoadingProfile || platformIds.length > 0);

  const { fields, filters } = useMemo(() => {
    const categoryFields = getFilters(schema);
    return {
      fields: categoryFields,
      filters: [...(isAuthenticated ? [UNRATED] : []), ...(canUsePlatforms ? [MY_PLATFORMS] : []), ...categoryFields],
    };
  }, [schema, isAuthenticated, canUsePlatforms]);
  const active = useMemo(() => readActive(filters, searchParams), [filters, searchParams]);
  const sorts = getSorts(schema);
  const sort = readSort(sorts, searchParams);

  // `replace`: cambiar de filtro no llena el historial, y «atrás» vuelve a la ficha de la que se venía.
  // `flushSync`: el cambio parte de la URL ya pintada, y sin él otro inmediato (tocar un género saca el foco del año, que
  // se aplica entonces) pisaría al primero.
  const changeParams = useCallback((changes) => {
    setSearchParams((previous) => applyChanges(previous, changes), { replace: true, preventScrollReset: true, flushSync: true });
  }, [setSearchParams]);

  const search = toSearchTerm(searchParams.get('search'));
  const [searchInput, setSearchInput] = useState(search);
  // Lo último que se pasó de una a otro: distingue lo que cambia al escribir de lo que cambia con un enlace o «atrás».
  const syncedSearchRef = useRef(search);

  useEffect(() => {
    if (search === syncedSearchRef.current) return;
    syncedSearchRef.current = search;
    setSearchInput(search);
  }, [search]);

  useEffect(() => {
    const term = toSearchTerm(searchInput);
    if (term === syncedSearchRef.current) return undefined;

    const timer = setTimeout(() => {
      syncedSearchRef.current = term;
      changeParams({ search: term || undefined });
    }, SEARCH_DELAY);
    return () => clearTimeout(timer);
  }, [searchInput, changeParams]);

  const { data: categoryFilters, isError: isValuesError } = useCategoryFilters(categorySlug, { enabled: !!category });

  const isLoadingPlatforms = MY_PLATFORMS.key in active && isLoadingProfile;
  const apiParams = {
    category_slug: categorySlug,
    search: search || undefined,
    ...toApiParams(filters, active),
    watch_providers: MY_PLATFORMS.key in active ? platformIds : undefined,
    sort_by: sort.sort_by,
    sort_order: sort.sort_order,
    per_page: 20,
  };

  const {
    data,
    isLoading,
    isError,
    isPlaceholderData,
    fetchNextPage,
    hasNextPage,
    isFetchingNextPage,
  } = useInfiniteItems(apiParams, {
    // Sin las plataformas todavía, pediría el listado sin filtrar.
    enabled: !!category && !isLoadingPlatforms,
    ...(UNRATED.key in active && { queryKey: ITEM_KEYS.unratedList(visit, apiParams) }),
  });

  const observerRef = useInfiniteScroll({ isFetchingNextPage, hasNextPage, fetchNextPage });

  const flattenedItems = useMemo(() => {
    return data?.pages.flatMap((page) => page.data) || [];
  }, [data]);

  // Lo que se anuncia a un lector de pantalla cuando cambia la lista, que no recibe el foco. La API no da el total.
  const count = flattenedItems.length;
  const resultsSummary = !data || isPlaceholderData ? '' : `${hasNextPage ? 'Más de ' : ''}${formatTitles(count)}`;

  const displayCategoryName = useMemo(() => {
    if (category) return category.name;
    return categorySlug ? categorySlug.charAt(0).toUpperCase() + categorySlug.slice(1).replace(/-/g, ' ') : '';
  }, [category, categorySlug]);

  // El control pulsado desaparece con los filtros: sin esto, el foco se perdería.
  const focusFilters = () => filtersRef.current?.querySelector('button')?.focus();

  const handleClearFilters = () => {
    changeParams(clearFilters(filters));
    focusFilters();
  };

  return {
    state: {
      isDesktop,
      searchInput,
      sorts,
      sortValue: sort.value,
      // Al quitar los filtros de un resultado vacío, lo anterior no son tarjetas que mantener: se ve la carga.
      isLoading: isLoadingCategory || isLoadingPlatforms || (isLoading && !data) || (isPlaceholderData && flattenedItems.length === 0),
      isError,
      flattenedItems,
      displayCategoryName,
      isFetchingNextPage,
      showNotFound: !isLoadingCategory && !category,
      // Hasta que llegan las categorías no se sabe qué parámetros son filtros: se supone que lo son para reservar su sitio.
      mayHaveChips: isLoadingCategory && [...searchParams.keys()].some((param) => !['sort', 'search'].includes(param)),
      filters: {
        fields,
        chips: getChips(filters, active),
        active,
        values: Object.fromEntries((categoryFilters ?? []).map(({ key, values }) => [key, values])),
        isValuesError,
        isLoading: isLoadingCategory,
        toggles: isAuthenticated ? { platforms: hasPlatformsFilter ? { isLoading: isLoadingProfile, canUse: canUsePlatforms } : null } : null,
      },
      resultsSummary,
    },
    actions: {
      handleSearchChange: (event) => setSearchInput(event.target.value),
      handleSortChange: (event) => changeParams({ sort: event.target.value || undefined }),
      changeParams,
      handleClearFilters,
      focusFilters,
    },
    refs: {
      observerRef,
      filtersRef,
    },
  };
};
