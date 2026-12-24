import { keepPreviousData, useQuery } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { USER_KEYS } from '../profile/useUserQueries.js';

// Cuelgan del perfil: al ganar kudos se vuelven a pedir con él.
const KUDOS_KEY = [...USER_KEYS.profile, 'kudos'];

export const useKudosMovements = (page) => useQuery({
  queryKey: [...KUDOS_KEY, 'movements', page],
  queryFn: () => axiosClient.get('/profile/kudos', { params: { page } }),
  placeholderData: keepPreviousData,
});

export const useKudosRewards = () => useQuery({
  queryKey: [...KUDOS_KEY, 'rewards'],
  queryFn: () => axiosClient.get('/profile/kudos/rewards'),
  select: (response) => response.data,
});
