import { useFilters } from '../../../hooks/useFilters';
import { useAdminUsers } from '../useAdminQueries';
import { useAdminUserActions } from '../useAdminActions';

/**
 * Hook para la página de administración de usuarios, que maneja la lógica de filtros, búsqueda y acciones sobre los usuarios.
 *
 * @returns {object} Objeto con el estado y acciones necesarias para la página de administración de usuarios.
 * - `state`: Contiene el estado actual de la página, incluyendo filtros, resultados de usuarios, y estados de carga/error.
 * - `actions`: Contiene las funciones para actualizar los filtros, manejar la búsqueda y realizar acciones sobre los usuarios.
 * */
export const useAdminUsersPage = () => {
  const { page, setPage, searchInput, debouncedSearch, handleSearchChange, filters, handleFilterChange } =
    useFilters({ initialFilters: { is_banned: '', role: '' } });

  const { data: usersResponse, isLoading, isError } = useAdminUsers({ page, search: debouncedSearch, per_page: 24, ...filters });
  const modalActions = useAdminUserActions();

  return {
    state: {
      page,
      searchInput,
      filters,
      usersResponse,
      isLoading,
      isError,
      ...modalActions,
    },
    actions: {
      setPage,
      handleSearchChange,
      handleFilterChange,
      ...modalActions,
    }
  };
};
