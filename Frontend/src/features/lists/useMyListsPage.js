import { useState } from 'react';
import { useMyLists } from './useListQueries';
import { useCreateMyList, useDeleteMyList } from './useListMutations';
import { DEFAULT_MAX_LISTS } from './lists.js';

const EMPTY_FORM = { title: '', description: '', visibility: 'private', is_ranked: false };

// Página "Mis listas" (/mis-listas). Cada modal se abre al dar valor a lo que recibe su mutación: `newList` (el
// formulario) o `listToDelete`.
export const useMyListsPage = () => {
  const { data: response, isLoading, isError } = useMyLists();
  const lists = response?.data ?? [];
  const { total = 0, max_lists: maxLists = DEFAULT_MAX_LISTS } = response?.meta ?? {};

  const [newList, setNewList] = useState(null);
  const [listToDelete, setListToDelete] = useState(null);
  const createList = useCreateMyList();
  const deleteList = useDeleteMyList();

  return {
    state: {
      lists,
      total,
      maxLists,
      canCreate: total < maxLists,
      isLoading,
      isError,
      newList,
      createList,
      listToDelete,
      deleteList,
    },
    actions: { setNewList, handleOpenCreate: () => setNewList(EMPTY_FORM), setListToDelete },
  };
};
