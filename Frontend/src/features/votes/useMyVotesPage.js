import { useMemo, useState } from 'react';
import { useInfiniteScroll } from '../../hooks/useInfiniteScroll.js';
import { useInfiniteMyVotes } from './useVoteQueries.js';
import { useDeleteVote } from './useVoteMutations.js';
import { useRateVote } from './useRateVote.js';

// Historial de votos: filtros por tipo y categoría, borrar un voto y cambiar su nota.
export const useMyVotesPage = () => {
  // Sin valor, el filtro no se envía.
  const [filters, setFilters] = useState({ type: undefined, category_slug: undefined });
  const [voteToDelete, setVoteToDelete] = useState(null);
  const deleteVote = useDeleteVote();
  const rate = useRateVote();

  const { data, isLoading, isFetchingNextPage, hasNextPage, fetchNextPage } = useInfiniteMyVotes(filters, 15);
  const lastElementRef = useInfiniteScroll({ isFetchingNextPage, hasNextPage, fetchNextPage });
  const votes = useMemo(() => data?.pages.flatMap((page) => page.data).filter((vote) => vote.item) ?? [], [data]);

  return {
    state: {
      filters,
      votes,
      total: data?.pages[0]?.meta?.total ?? 0,
      isLoading,
      isFetchingNextPage,
      hasNextPage,
      voteToDelete,
      deleteVote,
      rateModal: rate.modalProps,
    },
    actions: {
      changeFilter: (filter) => setFilters((previous) => ({ ...previous, ...filter })),
      setVoteToDelete,
      openRate: rate.open,
    },
    refs: { lastElementRef },
  };
};
