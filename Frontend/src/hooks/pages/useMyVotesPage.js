import { useState, useMemo } from 'react';
import { useFilters } from '../common/useFilters.js';
import { useInfiniteScroll } from '../common/useInfiniteScroll.js';
import { useInfiniteMyVotes } from '../votes/useVoteQueries.js';
import { useDeleteVote, useUpdateVote } from '../votes/useVoteMutations.js';

/**
 * Hook personalizado para manejar la lógica de la página "Mis Votos".
 *
 * @return {object} Objeto con el estado, acciones y refs necesarios para la página de "Mis Votos".
 * - `state`: Contiene el estado actual de la página, incluyendo el tipo de vista, categoría seleccionada, lista de votos, meta información, estados de carga y eliminación/actualización, y los votos abiertos en los modales de eliminar y de cambiar la nota.
 * - `actions`: Funciones para actualizar los filtros, abrir y cerrar cada modal, confirmar la eliminación de un voto y cambiar su nota.
 * - `refs`: Referencias necesarias para implementar el scroll infinito.
 * */
export const useMyVotesPage = () => {
  const { filters, setFilters } = useFilters({
    initialFilters: { type: 'all', category_slug: '' }
  });

  const [voteToDelete, setVoteToDelete] = useState(null);
  const [deleteError, setDeleteError] = useState(null);
  const [voteToRate, setVoteToRate] = useState(null);
  const [rateError, setRateError] = useState(null);
  const currentView = filters.type || 'all';
  const currentCategory = filters.category_slug;

  const finalFilters = useMemo(() => ({
    type: currentView === 'all' ? undefined : currentView,
    category_slug: currentCategory || undefined
  }), [currentView, currentCategory]);

  const {
    data: response,
    isLoading,
    isFetching,
    isFetchingNextPage,
    hasNextPage,
    fetchNextPage
  } = useInfiniteMyVotes(finalFilters, 15);

  const { mutate: deleteVote, isPending: isDeleting } = useDeleteVote();
  const { mutate: updateVote, isPending: isUpdating } = useUpdateVote();

  const lastElementRef = useInfiniteScroll({
    isFetchingNextPage,
    hasNextPage,
    fetchNextPage
  });

  const allVotes = useMemo(() => {
    if (!response?.pages) return [];

    return response.pages
      .flatMap(page => page.data)
      .filter(vote => vote && vote.item !== null);
  }, [response]);

  const meta = useMemo(() => {
    return response?.pages[0]?.meta || {};
  }, [response]);

  const showSkeletons = isLoading;
  const isBackgroundUpdating = isFetching && !isFetchingNextPage && !showSkeletons;

  const updateParams = (updates) => {
    setFilters((prev) => ({ ...prev, ...updates }));
  };

  const handleOpenDeleteModal = (vote) => {
    setDeleteError(null);
    setVoteToDelete(vote);
  };
  const handleCloseDeleteModal = () => {
    setDeleteError(null);
    setVoteToDelete(null);
  };

  const handleConfirmDelete = () => {
    if (voteToDelete) {
      setDeleteError(null);
      deleteVote(voteToDelete.id, {
        onSuccess: () => handleCloseDeleteModal(),
        onError: (error) => setDeleteError(error.message)
      });
    }
  };

  const handleOpenRate = (vote) => {
    setRateError(null);
    setVoteToRate(vote);
  };
  const handleCloseRate = () => {
    setRateError(null);
    setVoteToRate(null);
  };

  const handleRate = (rating) => {
    if (rating === voteToRate.rating) {
      handleCloseRate();
      return;
    }
    setRateError(null);
    updateVote({ id: voteToRate.id, data: { type: 'vote', rating } }, {
      onSuccess: () => handleCloseRate(),
      onError: (error) => setRateError(error.message)
    });
  };

  return {
    state: {
      currentView,
      currentCategory,
      allVotes,
      meta,
      showSkeletons,
      isBackgroundUpdating,
      isFetchingNextPage,
      hasNextPage,
      voteToDelete,
      isDeleting,
      deleteError,
      voteToRate,
      isUpdating,
      rateError,
    },
    actions: {
      updateParams,
      handleOpenDeleteModal,
      handleCloseDeleteModal,
      handleConfirmDelete,
      handleOpenRate,
      handleCloseRate,
      handleRate,
    },
    refs: {
      lastElementRef,
    }
  };
};