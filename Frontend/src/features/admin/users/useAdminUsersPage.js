import { useFilters } from '../../../hooks/useFilters';
import { useAdminUsers } from '../useAdminQueries';

export const useAdminUsersPage = () => {
  const { page, setPage, searchInput, debouncedSearch, handleSearchChange, filters, handleFilterChange } =
    useFilters({ initialFilters: { is_banned: '', role: '' } });
  const query = useAdminUsers({ page, search: debouncedSearch, per_page: 24, ...filters });

  return {
    state: { searchInput, filters, query },
    actions: { setPage, handleSearchChange, handleFilterChange },
  };
};
