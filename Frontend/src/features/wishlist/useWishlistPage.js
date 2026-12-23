import { createElement, useEffect, useMemo, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import UndoToast from './UndoToast.jsx';
import { useInfiniteScroll } from '../../hooks/useInfiniteScroll.js';
import { useCategoryFilter } from '../categories/useCategoryFilter.js';
import { useInfiniteMyVotes, VOTE_KEYS } from '../votes/useVoteQueries.js';
import { useWishlistPick } from './useWishlistPick.js';
import { useCreateVote, useDeleteVote, useUpdateVote } from '../votes/useVoteMutations.js';
import { getNeighborVoteId, removeVoteFromPages, splitWishlistByRelease } from './wishlist.js';

const WISHLIST_PAGE_SIZE = 50;
const UNDO_DURATION = 10000;

/**
 * Hook personalizado para manejar la lógica de la página "Wishlist".
 *
 * @return {object} Objeto con el estado, acciones y refs necesarios para la página.
 * - `state`: ítems agrupados en `available` ("Ya disponible") y `upcoming` ("Próximamente"), total, filtro de categoría (`useCategoryFilter`), estados de carga y de actualización, el voto que se está valorando y `picker`, la propuesta de «Elige por mí» (`useWishlistPick`, con sus acciones).
 * - `actions`: abrir y cerrar el modal de valorar, valorar ("Ya lo conozco") y quitar (borra el voto y ofrece deshacerlo).
 * - `refs`: referencia para el scroll infinito y el contenedor de la lista.
 * */
export const useWishlistPage = () => {
  const queryClient = useQueryClient();
  const listRef = useRef(null);
  const undoToastRef = useRef(null);
  const restoredVoteRef = useRef(null);

  const categoryFilter = useCategoryFilter();
  const activeSlug = categoryFilter.category?.slug;

  // La wishlist son los votos de tipo `want`. La clave de caché cuelga de VOTE_KEYS.myVotesList(),
  // que se invalida al crear, cambiar o borrar un voto.
  const filters = useMemo(
    () => (activeSlug ? { type: 'want', category_slug: activeSlug } : { type: 'want' }),
    [activeSlug]
  );

  const {
    data: response,
    isPending,
    isPlaceholderData,
    isFetchingNextPage,
    hasNextPage,
    fetchNextPage
  } = useInfiniteMyVotes(filters, WISHLIST_PAGE_SIZE, { enabled: categoryFilter.isReady });

  const picker = useWishlistPick(filters, { enabled: categoryFilter.isReady });

  const { mutate: updateVote, isPending: isUpdating } = useUpdateVote();
  const { mutate: deleteVote, isPending: isDeleting, variables: deletingId } = useDeleteVote({ showSuccessToast: false });
  const { mutate: createVote } = useCreateVote();
  const isBusy = isUpdating || isDeleting;

  const lastElementRef = useInfiniteScroll({
    isFetchingNextPage,
    hasNextPage,
    fetchNextPage
  });

  const [voteToRate, setVoteToRate] = useState(null);
  const [rateError, setRateError] = useState(null);

  // Los ítems en la papelera llegan con `item.id === null`: no se pintan.
  const wishlist = useMemo(() => {
    if (!response?.pages) return [];
    return response.pages.flatMap((page) => page.data).filter((vote) => vote?.item?.id);
  }, [response]);

  const { available, upcoming } = useMemo(() => splitWishlistByRelease(wishlist), [wishlist]);

  // Al pasar de un filtro sin resultados a otro, lo anterior no son tarjetas que mantener: se ve la carga.
  const showSkeletons = isPending || (isPlaceholderData && wishlist.length === 0);

  const focusVote = (voteId, options) => {
    listRef.current?.querySelector(`[data-vote-id="${voteId}"]`)?.focus(options);
  };

  const dismissUndoToast = () => {
    // Sin id, `toast.dismiss` cerraría todos los avisos.
    if (undoToastRef.current) toast.dismiss(undoToastRef.current);
    undoToastRef.current = null;
  };

  useEffect(() => dismissUndoToast, []);

  // El ítem recuperado vuelve con un voto nuevo, cuando se refresca la lista: entonces recibe el foco que «Deshacer»
  // dejó en el contenedor, salvo que el usuario ya lo haya llevado a otro sitio.
  useEffect(() => {
    const voteId = restoredVoteRef.current;
    if (!voteId || !wishlist.some(({ id }) => id === voteId)) return;
    restoredVoteRef.current = null;
    if (document.activeElement === listRef.current) focusVote(voteId);
  }, [wishlist]);

  const handleOpenRate = (vote) => {
    if (isBusy) return;
    setRateError(null);
    setVoteToRate(vote);
  };
  const handleCloseRate = () => {
    setRateError(null);
    setVoteToRate(null);
  };

  const handleRate = (rating) => {
    if (!voteToRate) return;
    setRateError(null);
    updateVote(
      { id: voteToRate.id, data: { type: 'vote', rating } },
      {
        onSuccess: () => setVoteToRate(null),
        onError: (error) => setRateError(error.message),
      }
    );
  };

  const showUndoToast = (item, duration) => {
    dismissUndoToast();
    const handleUndo = () => {
      dismissUndoToast();
      listRef.current?.focus({ preventScroll: true });
      createVote({ item_id: item.id, type: 'want' }, {
        onSuccess: ({ data }) => { restoredVoteRef.current = data.id; },
        onError: () => showUndoToast(item, duration),
      });
    };
    undoToastRef.current = toast.success(
      createElement(UndoToast, { message: `Has quitado «${item.name}» de tu wishlist.`, onUndo: handleUndo }),
      { duration }
    );
  };

  // La tarjeta desaparece con el voto: el foco pasa a la que ocupa su sitio o, si no quedan, al contenedor.
  const moveFocusFrom = (voteId) => {
    const card = listRef.current?.querySelector(`[data-vote-id="${voteId}"]`);
    const focused = document.activeElement;
    if (focused !== document.body && !card?.contains(focused)) return;
    const neighborId = getNeighborVoteId([...available, ...upcoming], voteId);
    if (neighborId) focusVote(neighborId, { preventScroll: true });
    else listRef.current?.focus({ preventScroll: true });
  };

  // Sin modal: se puede deshacer desde el aviso. Con el teclado o un lector de pantalla (`detail` es 0) el aviso no
  // caduca, porque está al final de la página y llegar a él lleva su tiempo.
  const handleRemove = (vote, event) => {
    if (isBusy) return;
    const duration = event.detail === 0 ? Infinity : UNDO_DURATION;
    deleteVote(vote.id, {
      onSuccess: () => {
        moveFocusFrom(vote.id);
        queryClient.setQueryData(VOTE_KEYS.infiniteMyVotes(filters), (old) => removeVoteFromPages(old, vote.id));
        showUndoToast(vote.item, duration);
      },
    });
  };

  return {
    state: {
      available,
      upcoming,
      total: response?.pages[0]?.meta?.total ?? 0,
      categoryFilter,
      isEmpty: !showSkeletons && wishlist.length === 0,
      showSkeletons,
      isFetchingNextPage,
      hasNextPage,
      voteToRate,
      isUpdating,
      isBusy,
      rateError,
      picker,
      removingId: isDeleting ? deletingId : null,
    },
    actions: {
      handleOpenRate,
      handleCloseRate,
      handleRate,
      handleRemove,
    },
    refs: {
      lastElementRef,
      listRef,
    }
  };
};
