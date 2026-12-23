import { useInfiniteQuery, useQuery, keepPreviousData } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';

export const VOTE_KEYS = {
  all: ['votes'],
  myVotesList: () => [...VOTE_KEYS.all, 'my-votes'],
  infiniteMyVotes: (filters) => [...VOTE_KEYS.myVotesList(), 'infinite', { filters }],
  availableWishlistTotal: (filters) => [...VOTE_KEYS.myVotesList(), 'available-total', { filters }],
};

export const useInfiniteMyVotes = (filters = {}, perPage = 15, options = {}) => {
  return useInfiniteQuery({
    queryKey: VOTE_KEYS.infiniteMyVotes(filters),
    queryFn: ({ pageParam }) =>
      axiosClient.get('/votes/my-votes', { params: { ...filters, page: pageParam, per_page: perPage } }),
    initialPageParam: 1,
    getNextPageParam: (lastPage) => {
      if (!lastPage.meta) return undefined;
      return lastPage.meta.current_page < lastPage.meta.last_page
        ? lastPage.meta.current_page + 1
        : undefined;
    },
    placeholderData: keepPreviousData,
    staleTime: 1000 * 60 * 5,
    ...options,
  });
};

// Cuántos ítems de toda la wishlist están ya disponibles (`filters.available_on` lleva la fecha de hoy).
export const useAvailableWishlistTotal = (filters, options = {}) => useQuery({
  queryKey: VOTE_KEYS.availableWishlistTotal(filters),
  queryFn: () => axiosClient.get('/votes/my-votes', { params: { ...filters, per_page: 1 } }),
  select: (response) => response.meta?.total ?? 0,
  placeholderData: keepPreviousData,
  staleTime: 1000 * 60 * 5,
  ...options,
});
