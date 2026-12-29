import { useMemo, useState } from 'react';
import { useLocation, useNavigate, useSearchParams } from 'react-router-dom';
import { useInfiniteItems } from '../items/useItemQueries.js';
import { useInfiniteScroll } from '../../hooks/useInfiniteScroll.js';
import { useCategories } from '../categories/useCategoryQueries.js';
import { useCatalogSearch, useImportCatalogItem } from './useCatalog.js';
import { selectIsAuthenticated, useSessionStore } from '../../store/useSessionStore.js';
import { buildAuthLinkState } from '../../lib/authRedirect.js';
import { getImportedItemId, normalizeSearchTerm } from '../../lib/search.js';

// Resultados de `/buscar?q=…`: las personas y debajo los títulos, en el orden de exactitud de la API y sin agrupar por
// categoría para no romperlo. Tras el último va la importación desde la fuente externa (`state.catalog`), haya los que
// haya: pueden ser solo parecidos. `term` es `undefined` si no llega al mínimo de letras.
export const useSearchPage = () => {
  const [searchParams] = useSearchParams();
  const navigate = useNavigate();
  const location = useLocation();

  const term = normalizeSearchTerm(searchParams.get('q') ?? '');

  const {
    data,
    isLoading,
    isError,
    fetchNextPage,
    hasNextPage,
    isFetchingNextPage,
    isPlaceholderData
  } = useInfiniteItems(
    { search: term, per_page: 24 },
    { enabled: !!term }
  );

  const observerRef = useInfiniteScroll({ isFetchingNextPage, hasNextPage, fetchNextPage });

  const items = useMemo(() => data?.pages.flatMap((page) => page.data) || [], [data]);
  // La versión anterior de la API no envía `people`.
  const people = data?.pages[0].meta?.people ?? [];

  const isAuthenticated = useSessionStore(selectIsAuthenticated);
  const { data: categories = [] } = useCategories();
  const catalogCategories = categories.filter((category) => category.has_catalog_provider);

  const [selectedCategory, setSelectedCategory] = useState('');
  const catalogCategory = selectedCategory || catalogCategories[0]?.slug || '';

  // Búsqueda externa lanzada a mano. Si cambia el término, se olvida (sin useEffect).
  const [submittedSearch, setSubmittedSearch] = useState(null);
  const activeSearch = submittedSearch?.q === term ? submittedSearch : null;

  const catalogQuery = useCatalogSearch(activeSearch ?? {}, { enabled: isAuthenticated && !!activeSearch });
  const importMutation = useImportCatalogItem();

  const isCatalogVisible = !!term && !isLoading && !isPlaceholderData && !isError && !hasNextPage
    && catalogCategories.length > 0;

  const handleCatalogCategoryChange = (event) => {
    setSelectedCategory(event.target.value);
    setSubmittedSearch(null);
  };

  const handleCatalogSearch = () => {
    setSubmittedSearch({ category: catalogCategory, q: term });
  };

  const handleCatalogImport = (result) => {
    importMutation.mutate(
      { category: activeSearch.category, externalId: result.external_id },
      {
        onSuccess: (response) => {
          const id = getImportedItemId(response);
          if (id) navigate(`/${activeSearch.category}/item/${id}`);
        }
      }
    );
  };

  const handleCatalogOpen = (result) => {
    navigate(`/${activeSearch.category}/item/${result.item_id}`);
  };

  return {
    state: {
      term,
      isLoading: !!term && isLoading && !data,
      isError,
      people,
      items,
      isFetchingNextPage,
      catalog: {
        isVisible: isCatalogVisible,
        isAuthenticated,
        loginLinkState: buildAuthLinkState(location),
        categories: catalogCategories,
        category: catalogCategory,
        hasSearched: !!activeSearch,
        results: catalogQuery.data ?? [],
        isSearching: catalogQuery.isFetching,
        errorMessage: catalogQuery.error?.message ?? null,
        importingExternalId: importMutation.isPending ? importMutation.variables?.externalId : null,
        isImporting: importMutation.isPending,
      },
    },
    actions: {
      handleCatalogCategoryChange,
      handleCatalogSearch,
      handleCatalogImport,
      handleCatalogOpen,
    },
    refs: {
      observerRef,
    }
  };
};
