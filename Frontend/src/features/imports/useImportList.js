import { useFilters } from '../../hooks/useFilters.js';
import { useCategories } from '../categories/useCategoryQueries.js';
import { getImportGroups } from './imports.js';
import { useSelectRows } from './useImportMutations.js';
import { useImportRows } from './useImportQueries.js';

// Lista de lo que ha salido de la búsqueda, por grupos. Lo marcado se guarda en el servidor.
export const useImportList = ({ id, counts }) => {
  const { data: categories = [] } = useCategories();
  const { page, setPage, searchInput, debouncedSearch, handleSearchChange, filters, handleFilterChange } = useFilters({
    initialFilters: { group: 'found', category: '' },
  });
  const { mutate: selectRows } = useSelectRows();

  const groups = getImportGroups(counts);
  // El grupo elegido puede quedarse vacío al resolver una dudosa.
  const group = groups.find((option) => option.id === filters.group) ?? groups[0];
  const rowFilters = { category: filters.category || undefined, search: debouncedSearch };
  const { data, isLoading, isError, isPlaceholderData } = useImportRows(id, {
    status: group.statuses.join(','),
    page,
    ...rowFilters,
  });

  return {
    state: {
      groups,
      group,
      rows: data?.data ?? [],
      meta: data?.meta,
      isLoading,
      isError,
      isChangingRows: isPlaceholderData,
      isFiltered: Boolean(rowFilters.category || rowFilters.search),
      searchInput,
      category: filters.category,
      categoryNames: Object.fromEntries(categories.map(({ slug, name }) => [slug, name])),
      // Solo se importa de las que tienen una fuente externa.
      categoryOptions: categories
        .filter((category) => category.has_catalog_provider)
        .map(({ slug, name }) => ({ value: slug, label: name })),
    },
    actions: {
      setPage,
      changeGroup: (value) => handleFilterChange('group', value),
      changeSearch: handleSearchChange,
      changeCategory: (event) => handleFilterChange('category', event.target.value),
      toggleRow: (row, selected) => selectRows({ id, selected, rows: [row] }),
      selectAll: (selected) => selectRows({ id, selected, ...rowFilters }),
    },
  };
};
