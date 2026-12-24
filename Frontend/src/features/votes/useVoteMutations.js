import { useMutation, useQueryClient } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import toast from 'react-hot-toast';
import { VOTE_KEYS } from './useVoteQueries';
import { ITEM_KEYS } from '../items/useItemQueries';
import { CATEGORIES_KEYS } from '../categories/useCategoryQueries';
import { USER_KEYS } from '../profile/useUserQueries';
import { HOME_KEYS } from '../home/useHomeQueries';
import { LIST_KEYS } from '../lists/useListQueries';
import { COMPARISON_KEYS } from '../comparison/useComparisonQueries';
import { PERSON_KEYS } from '../people/usePersonQueries';
import { useSessionStore } from '../../store/useSessionStore';
import { useBaseMutation } from '../../hooks/useBaseMutation';

// Cachés que cambian al votar: la cola y las categorías, "Mis votos" y la wishlist (my-votes?type=want),
// las fichas, el ranking de usuarios, el perfil (incluye las estadísticas y el perfil mínimo), la portada, las listas,
// las comparaciones de gustos y las páginas de personas.
export const VOTE_INVALIDATE_KEYS = [VOTE_KEYS.myVotesList(), CATEGORIES_KEYS.all, ITEM_KEYS.all, USER_KEYS.ranking, USER_KEYS.profile, HOME_KEYS.all, LIST_KEYS.all, COMPARISON_KEYS.all, PERSON_KEYS.all];

// Lleva el total de kudos de la respuesta a la sesión y al perfil mínimo, para que la píldora de la cabecera suba al momento.
const syncTotalKudos = (queryClient, response) => {
  const tk = response.meta?.total_kudos;
  if (tk === undefined) return;
  useSessionStore.getState().patchUser({ total_kudos: tk });

  queryClient.setQueryData(USER_KEYS.minimalProfile, (old) => {
    if (!old) return old;
    return {
      ...old,
      data: {
        ...old.data,
        total_kudos: tk
      }
    };
  });
};

// showSuccessToast = false lo usa el speed-rating del onboarding, que vota de seguido sin avisos.
export const useCreateVote = ({ showSuccessToast = true } = {}) => {
  const queryClient = useQueryClient();

  return useBaseMutation({
    mutationFn: (voteData) => axiosClient.post('/votes', voteData),
    invalidateKeys: VOTE_INVALIDATE_KEYS,
    onSuccessExtra: (response) => {
      syncTotalKudos(queryClient, response);

      if (showSuccessToast && ['vote', 'want'].includes(response.meta?.vote_type) && response.message) {
        toast.success(response.message);
      }
    }
  });
};

export const useUpdateVote = () => {
  const queryClient = useQueryClient();

  return useBaseMutation({
    mutationFn: ({ id, data }) => axiosClient.put(`/votes/${id}`, data),
    invalidateKeys: VOTE_INVALIDATE_KEYS,
    // El backend devuelve un mensaje distinto al valorar y al marcar "no me interesa".
    successMessage: (response) => response?.message || 'Voto actualizado',
    // La primera nota de un ítem de la wishlist o descartado también da kudos.
    onSuccessExtra: (response) => syncTotalKudos(queryClient, response),
  });
};

// showSuccessToast = false lo usa la wishlist, que pone su propio aviso con «Deshacer».
export const useDeleteVote = ({ showSuccessToast = true } = {}) => {
  return useBaseMutation({
    mutationFn: (id) => axiosClient.delete(`/votes/${id}`),
    invalidateKeys: VOTE_INVALIDATE_KEYS,
    successMessage: showSuccessToast ? 'Voto eliminado' : undefined,
  });
};

// Saca un voto al azar de los que cumplen los filtros. Solo lee, pero va como mutación: cada pulsación pide otro y
// nada lo debe repetir ni guardar en caché. Sin avisos: los da quien lo usa, dentro o fuera del modal.
export const usePickWishlistVote = () => useMutation({
  mutationFn: ({ filters, excludeItemId }) => axiosClient.get('/votes/my-votes', {
    params: { ...filters, exclude_item_id: excludeItemId, random: 1, per_page: 1 },
  }),
});
