import { useState } from 'react';
import { useFilters } from '../../../hooks/useFilters';
import { useAdminItems } from '../useAdminQueries';
import { useAdminDeleteItem, useAdminModerateItem } from '../useAdminMutations';

export const useAdminItemsPage = () => {
  const { page, setPage, searchInput, debouncedSearch, handleSearchChange, filters, handleFilterChange } =
    useFilters({ initialFilters: { status: '', category_id: '' } });
  const query = useAdminItems({ page, search: debouncedSearch, per_page: 9, ...filters });

  const [moderation, setModeration] = useState(null);
  const [itemToDelete, setItemToDelete] = useState(null);
  const moderateItem = useAdminModerateItem();
  const deleteItem = useAdminDeleteItem();

  return {
    state: {
      searchInput, filters, query,
      moderation, moderateItem,
      itemToDelete, deleteItem,
    },
    actions: {
      setPage, handleSearchChange, handleFilterChange,
      setModeration,
      openModeration: ({ id, name, status }) => setModeration({ id, name, status, reason: '' }),
      setItemToDelete,
    },
  };
};
