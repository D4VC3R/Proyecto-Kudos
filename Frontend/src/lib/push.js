import { isAppleMobile } from './device.js';

// Avisos push de este navegador. Su suscripción es siempre de la cuenta con la sesión abierta: al acabar la sesión se
// anula (main.jsx).

/** La suscripción de este navegador, o `null`. */
export const getPushSubscription = async () => {
  const registration = await navigator.serviceWorker?.getRegistration();
  return (await registration?.pushManager?.getSubscription()) ?? null;
};

/**
 * Si este navegador puede recibir avisos y si los recibe.
 *
 * @returns {Promise<'active' | 'inactive' | 'denied' | 'install' | 'unsupported'>} `install`: en el iPhone y el iPad
 * solo existen con Kudos instalado.
 */
export const getPushStatus = async () => {
  if (!('PushManager' in window && 'Notification' in window && 'serviceWorker' in navigator)) {
    const isInstalled = window.matchMedia('(display-mode: standalone)').matches;
    return isAppleMobile(navigator) && !isInstalled ? 'install' : 'unsupported';
  }
  if (Notification.permission === 'denied') return 'denied';
  return (await getPushSubscription()) ? 'active' : 'inactive';
};

/** Suscribe este navegador, que ya tiene que tener el permiso. */
export const subscribeToPush = async (publicKey) => {
  // Se registra al arrancar, pero pudo fallar: sin service worker, `ready` no se resuelve nunca.
  await navigator.serviceWorker.register('/sw.js');
  const { pushManager } = await navigator.serviceWorker.ready;
  return pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: publicKey });
};

/** Anula la suscripción y dice si la había. */
export const unsubscribeFromPush = async () => {
  const subscription = await getPushSubscription();
  await subscription?.unsubscribe();
  return Boolean(subscription);
};

const ENDPOINT_TIMEOUT_MS = 500;

/** La dirección de la suscripción, para darla de baja al cerrar sesión. Ni falla ni retrasa el cierre. */
export const getPushEndpoint = () => Promise.race([
  getPushSubscription().then((subscription) => subscription?.endpoint ?? null, () => null),
  new Promise((resolve) => { setTimeout(resolve, ENDPOINT_TIMEOUT_MS, null); }),
]);
