import { createElement, useEffect, useMemo, useRef, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import UndoToast from '../../components/ui/UndoToast.jsx';
import { useInfiniteScroll } from '../common/useInfiniteScroll.js';
import { useCategories } from '../categories/useCategoryQueries.js';
import { useInfiniteMyVotes, VOTE_KEYS } from '../votes/useVoteQueries.js';
import { useWishlistPick } from '../votes/useWishlistPick.js';
import { useCreateVote, useDeleteVote, useUpdateVote } from '../votes/useVoteMutations.js';
import { getNeighborVoteId, removeVoteFromPages, splitWishlistByRelease } from '../../lib/wishlist.js';

const WISHLIST_PAGE_SIZE = 50;
const CATEGORY_PARAM = 'category';
const UNDO_DURATION = 10000;

/**
 * Hook personalizado para manejar la lógica de la página "Wishlist".
 *
 * @return {object} Objeto con el estado, acciones y refs necesarios para la página.
 * - `state`: ítems agrupados en `available` ("Ya disponible") y `upcoming` ("Próximamente"), total, categoría del filtro (`category`, que vive en la URL: `?category=series`) y sus opciones, estados de carga y de actualización, el voto que se está valorando y `picker`, la propuesta de «Elige por mí» (`useWishlistPick`, con sus acciones).
 * - `actions`: abrir y cerrar el modal de valorar, valorar ("Ya lo conozco"), quitar (borra el voto y ofrece deshacerlo) y cambiar o quitar el filtro.
 * - `refs`: referencia para el scroll infinito, el contenedor de la lista y el del filtro.
 * */
export const useWishlistPage = () => {
  const queryClient = useQueryClient();
  const [searchParams, setSearchParams] = useSearchParams();
  const listRef = useRef(null);
  const filterRef = useRef(null);
  const undoToastRef = useRef(null);
  const restoredVoteRef = useRef(null);

  // La API responde 422 a una categoría que no existe: el slug de la URL se comprueba antes con la lista cacheada.
  const { data: categories, isLoading: isLoadingCategories } = useCategories();
  const categorySlug = searchParams.get(CATEGORY_PARAM);
  const category = categories?.find(({ slug }) => slug === categorySlug) ?? null;
  const activeSlug = category?.slug;

  // La wishlist son los votos de tipo `want`. La clave de caché cuelga de VOTE_KEYS.myVotesList(),
  // que se invalida al crear, cambiar o borrar un voto.
  const filters = useMemo(
    () => (activeSlug ? { type: 'want', category_slug: activeSlug } : { type: 'want' }),
    [activeSlug]
  );

  const areFiltersReady = !categorySlug || !isLoadingCategories;

  const {
    data: response,
    isPending,
    isPlaceholderData,
    isFetchingNextPage,
    hasNextPage,
    fetchNextPage
  } = useInfiniteMyVotes(filters, WISHLIST_PAGE_SIZE, { enabled: areFiltersReady });

  const picker = useWishlistPick(filters, { enabled: areFiltersReady });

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

  // `replace`: cambiar de filtro no llena el historial.
  const handleCategoryChange = (slug) => setSearchParams((previous) => {
    const next = new URLSearchParams(previous);
    if (slug) next.set(CATEGORY_PARAM, slug);
    else next.delete(CATEGORY_PARAM);
    return next;
  }, { replace: true, preventScrollReset: true });

  const handleClearCategory = () => {
    handleCategoryChange(null);
    // El botón pulsado desaparece con el filtro: sin esto, el foco se perdería.
    filterRef.current?.querySelector('select')?.focus();
  };

  return {
    state: {
      available,
      upcoming,
      total: response?.pages[0]?.meta?.total ?? 0,
      category,
      categoryOptions: (categories ?? []).map(({ slug, name }) => ({ value: slug, label: name })),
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
      handleCategoryChange,
      handleClearCategory,
    },
    refs: {
      lastElementRef,
      listRef,
      filterRef,
    }
  };
};
