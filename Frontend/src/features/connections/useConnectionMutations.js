import { useQueryClient } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { useBaseMutation } from '../../hooks/useBaseMutation.js';
import { CHAT_KEYS } from '../chat/useUnreadMessages.js';
import { COMPARISON_KEYS } from '../comparison/useComparisonQueries.js';
import { ITEM_KEYS } from '../items/useItemQueries.js';
import { NOTIFICATION_KEYS } from '../notifications/useNotificationQueries.js';
import { SOULMATE_KEYS } from '../soulmates/useSoulmateQueries.js';
import { USER_KEYS } from '../profile/useUserQueries.js';
import { useKudosMutation } from '../rewards/useKudosMutation.js';
import { CONNECTION_KEYS } from './useConnectionQueries.js';

// Las fichas, porque solo se pueden recomendar si hay alguna conexión.
const INVALIDATE_KEYS = [
  CONNECTION_KEYS.all, SOULMATE_KEYS.all, COMPARISON_KEYS.all, NOTIFICATION_KEYS.all, CHAT_KEYS.conversations, CHAT_KEYS.unread,
  ITEM_KEYS.details(),
];

// Las dos reciben la ruta, porque una comparación no da el id de quien invita: `/connections/{id}` o
// `/comparisons/{code}/connection`.

export const useConnect = () => {
  const queryClient = useQueryClient();

  return useKudosMutation({
    mutationFn: (path) => axiosClient.post(path),
    invalidateKeys: INVALIDATE_KEYS,
    successMessage: (response) => response.message,
    // El perfil está en caché: si «Almas gemelas» se ha desactivado en otra pestaña, lo dice esta respuesta.
    onErrorExtra: (error) => {
      if (error.code === 'soulmates_disabled') queryClient.invalidateQueries({ queryKey: USER_KEYS.profile });
    },
  });
};

// Retira el interés o rompe la conexión.
export const useDisconnect = () => useBaseMutation({
  mutationFn: (path) => axiosClient.delete(path),
  invalidateKeys: INVALIDATE_KEYS,
  successMessage: (response) => response.message,
});
