import axiosClient from '../../core/axiosClient.js';
import { queryClient } from '../../core/queryClient.js';
import { subscribeToPush, unsubscribeFromPush } from '../../lib/push.js';
import { selectUserId, useSessionStore } from '../../store/useSessionStore.js';

export const PUSH_KEYS = {
  publicKey: ['push', 'public-key'],
  status: ['push', 'status'],
};

export const fetchPushPublicKey = () => axiosClient.get('/push');

/** Da de alta este navegador, que ya tiene el permiso, en la cuenta `userId`. */
export const registerPushDevice = async (publicKey, userId) => {
  const subscription = await subscribeToPush(publicKey).catch(() => {
    // El error del navegador viene en inglés y no dice qué hacer.
    throw new Error('El navegador no ha podido activar las notificaciones. Revisa sus ajustes e inténtalo de nuevo.');
  });
  try {
    // Suscribirse puede tardar: mientras, ha podido salir esa cuenta y entrar otra.
    if (selectUserId(useSessionStore.getState()) !== userId) throw new Error('La sesión ha cambiado. Inténtalo de nuevo.');
    return await axiosClient.post('/push/subscriptions', subscription.toJSON());
  } catch (error) {
    // Sin el alta en el servidor no llegaría nada: no puede quedar como activado.
    await unsubscribeFromPush().catch(() => undefined);
    throw error;
  }
};

// La última anulación, que dice si había suscripción.
let lastUnsubscribe = Promise.resolve(false);

const restorePushDevice = async (userId, wasSubscribed) => {
  if (!(await wasSubscribed) || Notification.permission !== 'granted') return;
  const { data } = await fetchPushPublicKey();
  await lastUnsubscribe;
  await registerPushDevice(data.public_key, userId);
  await queryClient.invalidateQueries({ queryKey: PUSH_KEYS.status });
};

/**
 * Al acabar la sesión, por la vía que sea (cerrarla, un 401 o borrar la cuenta), este navegador deja de recibir avisos
 * push. También al entrar: si aquella vez falló, la suscripción no pasa a la cuenta siguiente. Si la sesión había
 * caducado y vuelve la misma cuenta, los recupera. No retiene nada y, si falla, se quedan desactivados.
 */
export const syncPushWithSession = (state, previous) => {
  const userId = selectUserId(state);
  if (userId === selectUserId(previous)) return;

  const wasSubscribed = lastUnsubscribe;
  lastUnsubscribe = wasSubscribed.then(unsubscribeFromPush).catch(() => false);
  if (userId && userId === previous.expiredUserId) restorePushDevice(userId, wasSubscribed).catch(() => undefined);
};
