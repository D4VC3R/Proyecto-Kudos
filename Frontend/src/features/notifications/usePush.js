import { useQuery } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { useBaseMutation } from '../../hooks/useBaseMutation.js';
import { getPushStatus, getPushSubscription, unsubscribeFromPush } from '../../lib/push.js';
import { selectUserId, useSessionStore } from '../../store/useSessionStore.js';
import { USER_KEYS } from '../profile/useUserQueries.js';
import { fetchPushPublicKey, PUSH_KEYS, registerPushDevice } from './pushDevice.js';

/** Clave con la que se suscribe el navegador, o `null` si el servidor no envía avisos push: entonces no se ofrecen. */
export const usePushPublicKey = ({ enabled = true } = {}) => useQuery({
  queryKey: PUSH_KEYS.publicKey,
  enabled,
  queryFn: fetchPushPublicKey,
  select: (response) => response.data.public_key,
  staleTime: Infinity,
});

/** Estado de los avisos en este navegador (`getPushStatus`). Se relee al volver a la pestaña: el permiso se cambia fuera. */
export const usePushStatus = () => useQuery({
  queryKey: PUSH_KEYS.status,
  queryFn: getPushStatus,
  staleTime: 0,
  refetchOnWindowFocus: true,
});

/** Pide el permiso del navegador y da de alta el dispositivo. Solo desde un botón. Si no se concede, no es un error. */
export const useActivatePush = () => {
  const { data: publicKey } = usePushPublicKey();
  const userId = useSessionStore(selectUserId);

  return useBaseMutation({
    mutationFn: async () => (await Notification.requestPermission() === 'granted' ? registerPushDevice(publicKey, userId) : null),
    invalidateKeys: [PUSH_KEYS.status, USER_KEYS.profile],
    successMessage: (response) => response?.message,
  });
};

export const useDeactivatePush = () => useBaseMutation({
  mutationFn: async () => {
    const subscription = await getPushSubscription();
    // Ya se han desactivado en otra pestaña.
    if (!subscription) return null;
    const response = await axiosClient.delete('/push/subscriptions', { data: { endpoint: subscription.endpoint } });
    await unsubscribeFromPush();
    return response;
  },
  invalidateKeys: [PUSH_KEYS.status],
  successMessage: (response) => response?.message,
});
