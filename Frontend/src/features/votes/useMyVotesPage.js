import { useState, useMemo } from 'react';
import { useInfiniteScroll } from '../../hooks/useInfiniteScroll.js';
import { useInfiniteMyVotes } from './useVoteQueries.js';
import { useDeleteVote, useUpdateVote } from './useVoteMutations.js';

/**
 * Hook personalizado para manejar la lógica de la página "Mis Votos".
 *
 * @return {object} Objeto con el estado, acciones y refs necesarios para la página de "Mis Votos".
 * - `state`: Contiene el estado actual de la página, incluyendo el tipo de vista, categoría seleccionada, lista de votos, meta información, estados de carga, la mutación de eliminar, y los votos abiertos en los modales de eliminar y de cambiar la nota.
 * - `actions`: Funciones para actualizar los filtros, abrir y cerrar cada modal y cambiar la nota de un voto.
 * - `refs`: Referencias necesarias para implementar el scroll infinito.
 * */
export const useMyVotesPage = () => {
  const [filters, setFilters] = useState({ type: 'all', category_slug: '' });

  const [voteToDelete, setVoteToDelete] = useState(null);
  const [voteToRate, setVoteToRate] = useState(null);
  const [rateError, setRateError] = useState(null);
  const currentView = filters.type;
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

  const deleteVote = useDeleteVote();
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
      deleteVote,
      voteToRate,
      isUpdating,
      rateError,
    },
    actions: {
      updateParams,
      setVoteToDelete,
      handleOpenRate,
      handleCloseRate,
      handleRate,
    },
    refs: {
      lastElementRef,
    }
  };
};