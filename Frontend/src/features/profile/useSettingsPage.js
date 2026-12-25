import { useEffect } from 'react';
import { useLocation } from 'react-router-dom';
import { useWatchProviders } from '../items/useItemQueries.js';
import { useProfile } from './useUserQueries.js';

/**
 * Hook de la pestaña «Ajustes» del perfil. Un enlace a una de sus secciones (`#privacy`) lleva a ella el scroll y el
 * foco cuando ya está pintada: al entrar en la página aún no existe y el navegador no la encuentra.
 *
 * @returns {object} `state` con el perfil y si se está cargando.
 */
export const useSettingsPage = () => {
  const { hash } = useLocation();
  const { data: profile } = useProfile();
  // También espera a las plataformas: si llegaran después, moverían la sección que va detrás.
  const { isPending } = useWatchProviders();
  const isLoading = !profile || isPending;

  useEffect(() => {
    if (isLoading || !hash) return;
    const section = document.getElementById(hash.slice(1));
    section?.scrollIntoView();
    section?.focus({ preventScroll: true });
  }, [isLoading, hash]);

  return { state: { profile, isLoading } };
};
