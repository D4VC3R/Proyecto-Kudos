import { useState, useEffect } from 'react';
import { normalizeSearchTerm } from '../lib/search.js';

/**
 * Estado de los filtros de un listado: página, búsqueda y filtros propios de cada uno. Todo cambio vuelve a la página 1.
 *
 * @param {object} [options]
 * @param {object} [options.initialFilters]
 * @param {number} [options.debounceDelay] Espera en ms antes de dar por escrita la búsqueda.
 * @param {number} [options.minSearchLength] Letras mínimas de la búsqueda; por debajo, `debouncedSearch` es `undefined`.
 */
export const useFilters = ({ initialFilters = {}, debounceDelay = 400, minSearchLength = 1 } = {}) => {
  const [page, setPage] = useState(1);
  const [searchInput, setSearchInput] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [filters, setFilters] = useState(initialFilters);

  useEffect(() => {
    // Sin nada nuevo que buscar, volvería a la página 1 a quien acaba de cambiarla.
    if (searchInput === debouncedSearch) return undefined;

    const timer = setTimeout(() => {
      setDebouncedSearch(searchInput);
      setPage(1);
    }, debounceDelay);

    return () => clearTimeout(timer);
  }, [searchInput, debouncedSearch, debounceDelay]);

  const handleSearchChange = (e) => setSearchInput(e.target.value);

  const handleFilterChange = (filterKey, value) => {
    setFilters((prev) => ({ ...prev, [filterKey]: value }));
    setPage(1);
  };

  return {
    debouncedSearch: normalizeSearchTerm(debouncedSearch, minSearchLength),
    page,
    setPage,
    searchInput,
    setSearchInput,
    handleSearchChange,
    filters,
    handleFilterChange,
  };
};
