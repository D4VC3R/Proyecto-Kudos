import { useUpdateProfile } from '../profile/useUserMutations.js';
import { useProfile } from '../profile/useUserQueries.js';
import { useActivatePush, usePushPublicKey, usePushStatus } from './usePush.js';

/**
 * La oferta de activar los avisos fuera de «Ajustes». Sale hasta que se cierra o se activan, y solo donde basta con
 * pulsar el botón.
 *
 * @returns {object} `isPending`: aún no se sabe si sale. La página espera a saberlo para pintar su contenido, y así la
 * oferta no lo mueve.
 */
export const usePushOffer = () => {
  const profile = useProfile();
  const publicKey = usePushPublicKey();
  const status = usePushStatus();
  const { mutate: activate, isPending: isActivating } = useActivatePush();
  const { mutate: updateProfile, isPending: isDismissing } = useUpdateProfile({
    successMessage: 'Puedes activar las notificaciones cuando quieras en «Ajustes».',
  });

  // La oferta desaparece con el botón pulsado: el foco pasa al contenido.
  const focusContent = () => document.getElementById('contenido').focus({ preventScroll: true });

  return {
    isPending: [profile, publicKey, status].some((query) => query.isPending),
    isOffered: profile.data?.push_offer_dismissed === false && Boolean(publicKey.data) && status.data === 'inactive',
    isActivating,
    isDismissing,
    activate: () => activate(undefined, {
      onSuccess: () => { if (Notification.permission !== 'default') focusContent(); },
    }),
    dismiss: () => updateProfile({ push_offer_dismissed: true }, { onSuccess: focusContent }),
  };
};
