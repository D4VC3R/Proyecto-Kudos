import { useQueryClient } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import toast from 'react-hot-toast';
import { VOTE_KEYS } from './useVoteQueries';
import { ITEM_KEYS } from '../items/useItemQueries';
import { USER_KEYS } from '../users/useUserQueries';
import { HOME_KEYS } from '../home/useHomeQueries';
import { LIST_KEYS } from '../lists/useListQueries';
import { useSessionStore } from '../../store/useSessionStore';
import { useBaseMutation } from '../common/useBaseMutation';

// Cachés que cambian al votar: la cola y las categorías, "Mis votos" y la wishlist (my-votes?type=want),
// las fichas, el ranking de usuarios, el perfil (incluye las estadísticas y el perfil mínimo), la portada y las listas.
const VOTE_INVALIDATE_KEYS = [VOTE_KEYS.myVotesList(), ['categories'], ITEM_KEYS.all, USER_KEYS.ranking, USER_KEYS.profile, HOME_KEYS.all, LIST_KEYS.all];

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

// La API responde a un «No me interesa» nuevo con un texto de la cola («Item pasado…»): la ficha muestra el mismo aviso
// que al cambiar un voto que ya existía.
const NOT_INTERESTED_MESSAGE = 'Ítem marcado como "no me interesa".';

// showSuccessToast = false lo usa el speed-rating del onboarding, que vota de seguido sin avisos.
// notInterestedToast = true lo usa la ficha; en la cola, descartar un ítem ya trae el siguiente y el aviso sobra.
export const useCreateVote = ({ showSuccessToast = true, notInterestedToast = false } = {}) => {
  const queryClient = useQueryClient();

  return useBaseMutation({
    mutationFn: (voteData) => axiosClient.post('/votes', voteData),
    invalidateKeys: VOTE_INVALIDATE_KEYS,
    onSuccessExtra: (response) => {
      syncTotalKudos(queryClient, response);

      if (showSuccessToast && ['vote', 'want'].includes(response.meta?.vote_type) && response.message) {
        toast.success(response.message);
      }
      if (notInterestedToast && response.meta?.vote_type === 'not_interested') toast.success(NOT_INTERESTED_MESSAGE);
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

export const useDeleteVote = () => {
  return useBaseMutation({
    mutationFn: (id) => axiosClient.delete(`/votes/${id}`),
    invalidateKeys: VOTE_INVALIDATE_KEYS,
    successMessage: 'Voto eliminado',
  });
};