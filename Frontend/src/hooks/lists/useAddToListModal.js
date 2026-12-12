import { useEffect, useState } from 'react';
import { useLocation } from 'react-router-dom';
import { useAddToListStore } from '../../store/useAddToListStore.js';
import { useMyLists } from './useListQueries';
import { useAddMyListItem, useCreateMyList, useRemoveMyListItem } from './useListMutations';

/**
 * Lógica del modal "Añadir a una lista": lista las listas propias marcando cuáles contienen el ítem,
 * añade o quita con un clic y permite crear una lista nueva y añadir el ítem a la vez.
 *
 * @returns {object} `state` y `actions`.
 */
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
  const meta = response?.meta ?? {};

  const [title, setTitle] = useState('');
  const [visibility, setVisibility] = useState('private');
  const [actionError, setActionError] = useState(null);

  const { mutate: addItem, isPending: isAdding } = useAddMyListItem();
  const { mutate: removeItem, isPending: isRemoving } = useRemoveMyListItem();
  const { mutate: createList, isPending: isCreating } = useCreateMyList();

  const isBusy = isAdding || isRemoving || isCreating;
  const canCreate = (meta.total ?? lists.length) < (meta.max_lists ?? 50);

  const resetForm = () => {
    setTitle('');
    setVisibility('private');
  };

  const handleClose = () => {
    setActionError(null);
    resetForm();
    closeAddToList();
  };

  // Y se vacía, para que no se vuelva a abrir al regresar a la página.
  useEffect(() => {
    if (!openItem || item) return;
    setActionError(null);
    setTitle('');
    setVisibility('private');
    closeAddToList();
  }, [openItem, item, closeAddToList]);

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
    state: { item, lists, meta, title, visibility, isLoading, isError, isBusy, isCreating, canCreate, actionError },
    actions: { setTitle, setVisibility, handleToggle, handleCreateAndAdd, handleClose },
  };
};
