import { useState } from 'react';
import { useFilters } from '../../../hooks/useFilters';
import { useAdminLists } from '../useAdminQueries';
import { useAdminCreateList, useAdminDeleteList, useAdminUpdateList } from '../useAdminMutations';

export const useAdminListsPage = () => {
  const { searchInput, debouncedSearch = '', handleSearchChange } = useFilters();
  const query = useAdminLists();
  const lists = query.data?.filter(({ title }) => title.toLowerCase().includes(debouncedSearch.toLowerCase()));

  // Con `id`, el formulario edita esa lista; sin él, crea una.
  const [form, setForm] = useState(null);
  const [listToDelete, setListToDelete] = useState(null);
  const createList = useAdminCreateList();
  const updateList = useAdminUpdateList();
  const deleteList = useAdminDeleteList();

  return {
    state: {
      searchInput, query, lists,
      form, saveList: form?.id ? updateList : createList,
      listToDelete, deleteList,
    },
    actions: {
      handleSearchChange,
      setForm,
      openCreate: () => setForm({ title: '', description: '', is_ranked: false }),
      openEdit: ({ id, title, description, is_ranked }) => setForm({ id, title, description: description ?? '', is_ranked: Boolean(is_ranked) }),
      setListToDelete,
    },
  };
};
