import { useCallback, useEffect, useState } from 'react';
import { useLocation } from 'react-router-dom';
import { useAddToListStore } from '../../store/useAddToListStore.js';
import { useMyLists } from './useListQueries';
import { useAddMyListItem, useCreateMyList, useRemoveMyListItem } from './useListMutations';
import { DEFAULT_MAX_LISTS } from './lists.js';

// Modal "Añadir a una lista": las listas propias, marcando cuáles contienen el ítem; añade o quita con un clic y crea
// una lista nueva con el ítem dentro.
export const useAddToListModal = () => {
  const { pathname } = useLocation();
  const openItem = useAddToListStore((state) => state.item);
  const openedAt = useAddToListStore((state) => state.pathname);
  const closeAddToList = useAddToListStore((state) => state.closeAddToList);
  // Al cambiar de página (atrás, adelante) se cierra: el ítem era de la anterior y el diálogo dejaría inerte la
  // nueva. Deja de pintarse en el mismo render que la página nueva, antes de que el foco pase a ella.
  const item = openedAt === pathname ? openItem : null;

  const { data: response, isLoading, isError } = useMyLists({ itemId: item?.id, enabled: Boolean(item) });
  const lists = response?.data ?? [];
  const { total = 0, max_lists: maxLists = DEFAULT_MAX_LISTS } = response?.meta ?? {};

  const [title, setTitle] = useState('');
  const [visibility, setVisibility] = useState('private');
  const [actionError, setActionError] = useState(null);

  const { mutate: addItem, isPending: isAdding } = useAddMyListItem();
  const { mutate: removeItem, isPending: isRemoving } = useRemoveMyListItem();
  const { mutate: createList, isPending: isCreating } = useCreateMyList();

  const isBusy = isAdding || isRemoving || isCreating;

  const resetForm = useCallback(() => {
    setTitle('');
    setVisibility('private');
    setActionError(null);
  }, []);

  const handleClose = useCallback(() => {
    resetForm();
    closeAddToList();
  }, [resetForm, closeAddToList]);

  // Y se vacía, para que no se vuelva a abrir al regresar a la página.
  useEffect(() => {
    if (openItem && !item) handleClose();
  }, [openItem, item, handleClose]);

  const handleToggle = (list) => {
    if (!item) return;
    setActionError(null);
    const options = { onError: (e) => setActionError(e.message) };
    if (list.contains_item) removeItem({ listId: list.id, itemId: item.id }, options);
    else addItem({ listId: list.id, itemId: item.id }, options);
  };

  const handleCreateAndAdd = () => {
    if (!item || !title.trim()) return;
    setActionError(null);
    createList(
      { title: title.trim(), visibility },
      {
        onSuccess: (created) => {
          resetForm();
          addItem({ listId: created.data.id, itemId: item.id }, { onError: (e) => setActionError(e.message) });
        },
        onError: (e) => setActionError(e.message),
      },
    );
  };

  return {
    state: { item, lists, maxLists, canCreate: total < maxLists, title, visibility, isLoading, isError, isBusy, actionError },
    actions: { setTitle, setVisibility, handleToggle, handleCreateAndAdd, handleClose },
  };
};
