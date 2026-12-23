import { useQueryClient } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { useBaseMutation } from '../../hooks/useBaseMutation.js';
import { CHAT_KEYS } from '../chat/useUnreadMessages.js';
import { COMPARISON_KEYS } from '../comparison/useComparisonQueries.js';
import { CONNECTION_KEYS } from '../connections/useConnectionQueries.js';
import { NOTIFICATION_KEYS } from '../notifications/useNotificationQueries.js';
import { USER_KEYS } from '../profile/useUserQueries.js';
import { SOULMATE_KEYS } from './useSoulmateQueries.js';

// Activa o desactiva «Almas gemelas»: `{soulmates_enabled, birthdate?}`. `setError` es el de react-hook-form.
export const useToggleSoulmates = ({ setError } = {}) => {
  const queryClient = useQueryClient();

  return useBaseMutation({
    mutationFn: (data) => axiosClient.put('/profile', data),
    setError,
    // Al desactivarlo se rompen las conexiones, y con ellas las conversaciones, y se borran sus avisos.
    invalidateKeys: [COMPARISON_KEYS.all, NOTIFICATION_KEYS.all, CHAT_KEYS.unread],
    successMessage: ({ data }) => (data.soulmates_enabled ? 'Has activado «Almas gemelas».' : 'Has desactivado «Almas gemelas».'),
    onSuccessExtra: (response) => {
      // La respuesta es el mismo perfil que devuelve GET /profile.
      queryClient.setQueryData(USER_KEYS.profile, response);
      queryClient.resetQueries({ queryKey: CONNECTION_KEYS.all });
      queryClient.resetQueries({ queryKey: CHAT_KEYS.conversations });
      // Al desactivarlo no se piden: la API respondería 403.
      if (response.data.soulmates_enabled) queryClient.resetQueries({ queryKey: SOULMATE_KEYS.all });
    },
  });
};

export const useDismissSoulmate = () => useBaseMutation({
  mutationFn: (userId) => axiosClient.post(`/soulmates/${userId}/dismiss`),
  invalidateKeys: [SOULMATE_KEYS.all, COMPARISON_KEYS.all],
  successMessage: (response) => response.message,
});
