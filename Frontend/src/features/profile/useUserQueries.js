import { useQuery, keepPreviousData } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { useSessionStore, selectUserId } from '../../store/useSessionStore.js';

export const USER_KEYS = {
  profile: ['profile'],
  minimalProfile: ['profile', 'minimal'],
  ranking: ['users', 'ranking'],
  curiosities: (viewerId) => ['users', 'ranking', 'curiosities', viewerId ?? 'guest'],
  statistics: ['profile', 'statistics'],
  dna: ['profile', 'dna'],
  blocks: ['profile', 'blocks'],
  publicProfiles: ['users', 'public'],
  publicProfile: (username, viewerId) => ['users', 'public', username, viewerId ?? 'guest'],
};

export const useProfile = ({ enabled = true } = {}) => {
  return useQuery({
    queryKey: USER_KEYS.profile,
    enabled,
    queryFn: () => axiosClient.get('/profile'),
    select: (response) => response.data,
    staleTime: 1000 * 60 * 15,
  });
};

export const useMinimalProfile = ({ enabled = true } = {}) => {
  return useQuery({
    queryKey: USER_KEYS.minimalProfile,
    enabled,
    queryFn: () => axiosClient.get('/profile/minimal'),
    select: (response) => response.data,
    staleTime: 1000 * 60 * 5, // 5 minutos, ya que esta info cambia menos frecuentemente
  });
};

export const useProfileStatistics = () => {
  return useQuery({
    queryKey: USER_KEYS.statistics,
    queryFn: () => axiosClient.get('/profile/statistics'),
    select: (response) => response.data,
    staleTime: 1000 * 60 * 5,
  });
};

export const useProfileDna = () => {
  return useQuery({
    queryKey: USER_KEYS.dna,
    queryFn: () => axiosClient.get('/profile/dna'),
    select: (response) => response.data,
    staleTime: 1000 * 60 * 5,
  });
};

// Las personas que ha bloqueado el usuario (nunca quién le ha bloqueado a él).
export const useBlockedUsers = ({ enabled = true } = {}) => {
  return useQuery({
    queryKey: USER_KEYS.blocks,
    enabled,
    queryFn: () => axiosClient.get('/profile/blocks'),
    select: (response) => response.data,
  });
};

export const useUserRanking = (page = 1) => {
  return useQuery({
    queryKey: [...USER_KEYS.ranking, page],
    queryFn: () => axiosClient.get('/users/ranking', { params: { page } }),
    placeholderData: keepPreviousData,
    staleTime: 1000 * 60 * 5,
  });
};

// Quién destaca en cada cosa. La clave lleva el usuario: no salen las personas con las que hay un bloqueo.
export const useUserCuriosities = () => {
  const viewerId = useSessionStore(selectUserId);
  return useQuery({
    queryKey: USER_KEYS.curiosities(viewerId),
    queryFn: () => axiosClient.get('/users/ranking/curiosities'),
    select: (response) => response.data,
    staleTime: 1000 * 60 * 5,
  });
};

// Perfil público. La clave lleva el usuario: is_owner y user_vote dependen de la sesión. 404 = privado o inexistente.
export const usePublicProfile = (username) => {
  const viewerId = useSessionStore(selectUserId);
  return useQuery({
    queryKey: USER_KEYS.publicProfile(username, viewerId),
    queryFn: () => axiosClient.get(`/users/${encodeURIComponent(username)}`),
    select: (response) => response.data,
    enabled: !!username,
    retry: false,
  });
};
