import { keepPreviousData, useInfiniteQuery, useQuery } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';

export const FOLLOW_KEYS = {
  all: ['follows'],
  activity: ['follows', 'activity'],
  suggestions: ['follows', 'suggestions'],
  followers: (page) => ['follows', 'followers', page],
};

// Lo que hacen las personas a las que sigue el usuario. Cada visita lo pide de nuevo: cualquiera puede dejar de ser visible.
export const useActivity = () => useInfiniteQuery({
  queryKey: FOLLOW_KEYS.activity,
  queryFn: ({ pageParam }) => axiosClient.get('/activity', { params: { cursor: pageParam } }),
  initialPageParam: undefined,
  getNextPageParam: ({ meta }) => meta.next_cursor ?? undefined,
  staleTime: 0,
});

// Perfiles públicos afines que el usuario aún no sigue.
export const useFollowSuggestions = () => useQuery({
  queryKey: FOLLOW_KEYS.suggestions,
  queryFn: () => axiosClient.get('/activity/suggestions'),
  select: (response) => response.data,
});

// Quién sigue al usuario. Solo lo ve él.
export const useFollowers = (page) => useQuery({
  queryKey: FOLLOW_KEYS.followers(page),
  queryFn: () => axiosClient.get('/profile/followers', { params: { page } }),
  placeholderData: keepPreviousData,
  staleTime: 0,
});
