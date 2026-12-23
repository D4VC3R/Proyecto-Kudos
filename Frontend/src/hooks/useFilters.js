import { useState, useEffect } from 'react';
import { normalizeSearchTerm } from '../lib/search.js';

/**
 * Estado de los filtros de un listado: página, búsqueda, orden y filtros propios de cada uno. Todo cambio vuelve a la
 * página 1.
 *
 * @param {object} [options]
 * @param {string} [options.initialSort] Campo y sentido del orden («name|asc»).
 * @param {object} [options.initialFilters]
 * @param {number} [options.debounceDelay] Espera en ms antes de dar por escrita la búsqueda.
 * @param {number} [options.minSearchLength] Letras mínimas de la búsqueda; por debajo, `debouncedSearch` es `undefined`.
 */
export const useFilters = ({ initialSort = '', initialFilters = {}, debounceDelay = 400, minSearchLength = 1 } = {}) => {
  const [page, setPage] = useState(1);
  const [searchInput, setSearchInput] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [sortValue, setSortValue] = useState(initialSort);
  const [filters, setFilters] = useState(initialFilters);

  useEffect(() => {
    const timer = setTimeout(() => {
      setDebouncedSearch(searchInput);
      setPage(1);
    }, debounceDelay);

    return () => clearTimeout(timer);
  }, [searchInput, debounceDelay]);

  const handleSearchChange = (e) => setSearchInput(e.target.value);

  const handleSortChange = (e) => {
    setSortValue(e.target.value);
    setPage(1);
  };

  const handleFilterChange = (filterKey, value) => {
    setFilters((prev) => ({ ...prev, [filterKey]: value }));
    setPage(1);
  };

  const [sortBy, sortOrder] = sortValue ? sortValue.split('|') : [undefined, undefined];

  return {
    debouncedSearch: normalizeSearchTerm(debouncedSearch, minSearchLength),
    page,
    setPage,
    searchInput,
    setSearchInput,
    handleSearchChange,
    sortValue,
    handleSortChange,
    sortBy,
    sortOrder,
    filters,
    handleFilterChange,
  };
};
