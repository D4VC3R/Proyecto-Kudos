import { useQueryClient } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import axiosClient from '../../core/axiosClient.js';
import { downloadJson } from '../../lib/download.js';
import { COMPARISON_KEYS } from '../comparison/useComparisonQueries.js';
import { CONNECTION_KEYS } from '../connections/useConnectionQueries.js';
import { NOTIFICATION_KEYS } from '../notifications/useNotificationQueries.js';
import { useKudosMutation } from '../rewards/useKudosMutation.js';
import { USER_KEYS } from './useUserQueries';
import { useSessionStore } from '../../store/useSessionStore';
import { useBaseMutation } from '../../hooks/useBaseMutation';

// Acepta `{setError}` (el de react-hook-form) para marcar en el formulario los campos que el backend rechaza con un 422.
export const useUpdateProfile = ({ setError } = {}) => {
  const patchUser = useSessionStore((state) => state.patchUser);

  return useKudosMutation({
    mutationFn: (data) => axiosClient.put('/profile', data),
    setError,
    // Cambiar la fecha de nacimiento puede romper las conexiones y borrar sus avisos. «Qué vemos juntos» depende del ajuste.
    invalidateKeys: [USER_KEYS.profile, USER_KEYS.publicProfiles, COMPARISON_KEYS.all, CONNECTION_KEYS.all, NOTIFICATION_KEYS.all],
    successMessage: 'Perfil actualizado correctamente',
    onSuccessExtra: (response) => {
      if (response.data) patchUser({ avatar: response.data.avatar });
    }
  });
};

// Guarda los intereses del onboarding sin toast y los copia a la sesión.
export const useUpdateInterests = () => {
  return useBaseMutation({
    mutationFn: (interests) => axiosClient.put('/profile', { interests }),
    invalidateKeys: [USER_KEYS.profile],
    onSuccessExtra: (response) => {
      useSessionStore.getState().patchUser({ interests: response.data?.interests ?? [] });
    },
  });
};

export const useClaimDailyReward = () => {
  const patchUser = useSessionStore((state) => state.patchUser);
  const queryClient = useQueryClient();

  return useBaseMutation({
    mutationFn: () => axiosClient.post('/profile/daily-claim'),
    onSuccessExtra: (response) => {
      const data = response.data;
      const meta = response.meta;

      if (data?.status === 'claimed') {
        patchUser({
          total_kudos: data.kudos,
          login_streak_count: data.streak,
          last_login_streak_date: meta.server_date,
        });
        // Los kudos acaban de cambiar: la cabecera y el ranking se vuelven a pedir para que la posición salga del mismo estado,
        // y los avisos, por si con ellos ha llegado un nivel o una insignia.
        queryClient.invalidateQueries({ queryKey: USER_KEYS.profile });
        queryClient.invalidateQueries({ queryKey: USER_KEYS.ranking });
        queryClient.invalidateQueries({ queryKey: NOTIFICATION_KEYS.all });
      } else if (data?.status === 'already_claimed') {
        patchUser({ last_login_streak_date: meta.server_date });
      }
    }
  });
};

// Exportación de datos: GET /profile/export y descarga del JSON.
export const useExportAccountData = () => {
  return useBaseMutation({
    mutationFn: () => axiosClient.get('/profile/export'),
    successMessage: 'Tus datos se han descargado.',
    onSuccessExtra: (response) => {
      downloadJson(response.data, `kudos-mis-datos-${new Date().toISOString().slice(0, 10)}.json`);
    },
  });
};

// Código de recuperación nuevo, con la contraseña. El perfil mínimo se vuelve a pedir: dice si la cuenta tiene código.
export const useGenerateRecoveryCode = () => {
  return useBaseMutation({
    mutationFn: (password) => axiosClient.post('/profile/recovery-code', { password }),
    invalidateKeys: [USER_KEYS.minimalProfile],
    successMessage: 'Código generado.',
  });
};

// Borrado de la cuenta: DELETE /profile con la contraseña. Al terminar se sale de /profile y se cierra la sesión.
export const useDeleteAccount = () => {
  const navigate = useNavigate();

  return useBaseMutation({
    mutationFn: (password) => axiosClient.delete('/profile', { data: { password } }),
    successMessage: 'Tu cuenta se ha borrado.',
    onSuccessExtra: () => {
      // Primero se navega: si se limpiara antes la sesión, RequireAuth llevaría a /login. React Router aplica la
      // navegación en una transición, así que la sesión se limpia un instante después, ya fuera de /profile.
      navigate('/', { replace: true });
      setTimeout(() => useSessionStore.getState().clearSession(), 100);
    },
  });
};
