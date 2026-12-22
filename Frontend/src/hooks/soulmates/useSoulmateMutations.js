import { useQueryClient } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { useBaseMutation } from '../common/useBaseMutation.js';
import { USER_KEYS } from '../users/useUserQueries.js';
import { SOULMATE_KEYS } from './useSoulmateQueries.js';

// Activa o desactiva «Almas gemelas»: `{soulmates_enabled, birthdate?}`. `setError` es el de react-hook-form.
export const useToggleSoulmates = ({ setError } = {}) => {
  const queryClient = useQueryClient();

  return useBaseMutation({
    mutationFn: (data) => axiosClient.put('/profile', data),
    setError,
    successMessage: ({ data }) => (data.soulmates_enabled ? 'Has activado «Almas gemelas».' : 'Has desactivado «Almas gemelas».'),
    onSuccessExtra: (response) => {
      // La respuesta es el mismo perfil que devuelve GET /profile.
      queryClient.setQueryData(USER_KEYS.profile, response);
      // Al desactivarlo no se piden: la API respondería 403.
      if (response.data.soulmates_enabled) queryClient.resetQueries({ queryKey: SOULMATE_KEYS.all });
    },
  });
};

export const useDismissSoulmate = () => useBaseMutation({
  mutationFn: (userId) => axiosClient.post(`/soulmates/${userId}/dismiss`),
  invalidateKeys: [SOULMATE_KEYS.all],
  successMessage: (response) => response.message,
});
