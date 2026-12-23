import axiosClient from '../../core/axiosClient.js';
import { useBaseMutation } from '../../hooks/useBaseMutation.js';
import { USER_KEYS } from '../profile/useUserQueries.js';
import { FOLLOW_KEYS } from './useFollowQueries.js';

const useFollowChange = (mutationFn) => useBaseMutation({
  mutationFn,
  invalidateKeys: [USER_KEYS.publicProfiles, FOLLOW_KEYS.all],
  successMessage: (response) => response.message,
});

export const useFollow = () => useFollowChange((userId) => axiosClient.post(`/follows/${userId}`));

export const useUnfollow = () => useFollowChange((userId) => axiosClient.delete(`/follows/${userId}`));

// Quita a alguien de los seguidores del usuario.
export const useRemoveFollower = () => useFollowChange((userId) => axiosClient.delete(`/profile/followers/${userId}`));
