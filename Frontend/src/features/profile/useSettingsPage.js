import { useEffect } from 'react';
import { useLocation } from 'react-router-dom';
import { useWatchProviders } from '../items/useItemQueries.js';
import { usePushPublicKey, usePushStatus } from '../notifications/usePush.js';
import { useProfile } from './useUserQueries.js';

/**
 * Hook de la pestaña «Ajustes» del perfil. Un enlace a una de sus secciones (`#privacy`) lleva a ella el scroll y el
 * foco cuando ya está pintada: al entrar en la página aún no existe y el navegador no la encuentra.
 *
 * @returns {object} `state` con el perfil y si se está cargando, y si el servidor puede enviar avisos push.
 */
export const useSettingsPage = () => {
  const { hash } = useLocation();
  const { data: profile } = useProfile();
  const watchProviders = useWatchProviders();
  const pushPublicKey = usePushPublicKey();
  const pushStatus = usePushStatus();
  // También espera a las plataformas y a los avisos: si llegaran después, moverían las secciones que van detrás.
  const isLoading = !profile || [watchProviders, pushPublicKey, pushStatus].some(({ isPending }) => isPending);

  useEffect(() => {
    if (isLoading || !hash) return;
    const section = document.getElementById(hash.slice(1));
    section?.scrollIntoView();
    section?.focus({ preventScroll: true });
  }, [isLoading, hash]);

  return { state: { profile, isLoading, isPushAvailable: Boolean(pushPublicKey.data) } };
};
