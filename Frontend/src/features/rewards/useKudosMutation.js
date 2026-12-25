import { createElement } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { useBaseMutation } from '../../hooks/useBaseMutation.js';
import { useSessionStore } from '../../store/useSessionStore.js';
import { NOTIFICATION_KEYS } from '../notifications/useNotificationQueries.js';
import { USER_KEYS } from '../profile/useUserQueries.js';
import KudosToast from './KudosToast.jsx';

// Más que un toast normal: son dos líneas.
const TOAST_DURATION = 5000;

// Lo que cambia al ganar kudos. Los avisos, por si con ellos ha llegado un nivel o una insignia.
export const KUDOS_QUERY_KEYS = [USER_KEYS.profile, USER_KEYS.ranking, NOTIFICATION_KEYS.all];

/**
 * `useBaseMutation` de una acción que puede dar kudos. Si la respuesta trae alguno, el aviso de éxito dice también
 * cuántos y por qué, en el mismo toast. Sin `successMessage`, no avisa de ninguna de las dos cosas.
 */
export const useKudosMutation = ({ successMessage, onSuccessExtra, ...options }) => {
  const queryClient = useQueryClient();

  // Lleva el total de la respuesta a la sesión y al perfil mínimo, para que la píldora de la cabecera suba al momento.
  const syncTotal = (total) => {
    useSessionStore.getState().patchUser({ total_kudos: total });
    queryClient.setQueryData(USER_KEYS.minimalProfile, (old) => old && { ...old, data: { ...old.data, total_kudos: total } });
  };

  return useBaseMutation({
    ...options,
    onSuccessExtra: (response, ...rest) => {
      const { total_kudos: total, kudos_awarded: amount, kudos_rewards: rewards = [] } = response.meta ?? {};
      if (total !== undefined) syncTotal(total);
      if (rewards.length > 0) {
        // Las que ya invalida la mutación no se piden dos veces.
        KUDOS_QUERY_KEYS
          .filter((queryKey) => !options.invalidateKeys.includes(queryKey))
          .forEach((queryKey) => queryClient.invalidateQueries({ queryKey }));
      }

      const message = typeof successMessage === 'function' ? successMessage(response) : successMessage;
      if (message && rewards.length > 0) {
        toast.success(createElement(KudosToast, { message, amount, rewards }), { duration: TOAST_DURATION });
      } else if (message) {
        toast.success(message);
      }
      onSuccessExtra?.(response, ...rest);
    },
  });
};
