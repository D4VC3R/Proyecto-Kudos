import { useQueryClient } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { useBaseMutation } from '../../hooks/useBaseMutation.js';
import { CHAT_KEYS } from '../chat/useUnreadMessages.js';
import { COMPARISON_KEYS } from '../comparison/useComparisonQueries.js';
import { CONNECTION_KEYS } from '../connections/useConnectionQueries.js';
import { FOLLOW_KEYS } from '../follows/useFollowQueries.js';
import { HOME_KEYS } from '../home/useHomeQueries.js';
import { ITEM_KEYS } from '../items/useItemQueries.js';
import { LIST_KEYS } from '../lists/useListQueries.js';
import { NOTIFICATION_KEYS } from '../notifications/useNotificationQueries.js';
import { SOULMATE_KEYS } from '../soulmates/useSoulmateQueries.js';
import { USER_KEYS } from '../profile/useUserQueries.js';

// Bloquear y desbloquear cambian lo mismo: todo lo que se ve de la otra persona, y las recomendaciones de la portada.
const useBlockChange = (mutationFn) => {
  const queryClient = useQueryClient();

  return useBaseMutation({
    mutationFn,
    invalidateKeys: [
      USER_KEYS.blocks, USER_KEYS.ranking, ITEM_KEYS.details(), LIST_KEYS.all, COMPARISON_KEYS.all, NOTIFICATION_KEYS.all,
      CHAT_KEYS.unread, HOME_KEYS.all,
    ],
    successMessage: (response) => response.message,
    // Los perfiles, los seguidores y su actividad, las almas gemelas, las conexiones y las conversaciones se piden desde
    // cero: con solo invalidarlos, el bloqueado seguiría en pantalla hasta que llegara la respuesta.
    onSuccessExtra: () => {
      queryClient.resetQueries({ queryKey: USER_KEYS.publicProfiles });
      queryClient.resetQueries({ queryKey: FOLLOW_KEYS.all });
      queryClient.resetQueries({ queryKey: SOULMATE_KEYS.all });
      queryClient.resetQueries({ queryKey: CONNECTION_KEYS.all });
      queryClient.resetQueries({ queryKey: CHAT_KEYS.conversations });
    },
  });
};

export const useBlockUser = () => useBlockChange((userId) => axiosClient.post(`/profile/blocks/${userId}`));

export const useUnblockUser = () => useBlockChange((userId) => axiosClient.delete(`/profile/blocks/${userId}`));
