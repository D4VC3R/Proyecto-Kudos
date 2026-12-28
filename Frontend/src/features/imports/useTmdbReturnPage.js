import { useEffect } from 'react';
import { useCompleteTmdbImport } from './useImportMutations.js';
import { useSessionStore } from '../../store/useSessionStore.js';

/**
 * Lógica de la vuelta de TMDB: termina la conexión que empezó en esta sesión y crea la importación.
 */
export const useTmdbReturnPage = () => {
  const isOnboarding = useSessionStore((s) => s.onboardingPending);
  const { mutate: complete, isSuccess, error } = useCompleteTmdbImport();

  // Con el temporizador, el doble montaje de StrictMode envía una sola petición.
  useEffect(() => {
    const timer = setTimeout(complete);
    return () => clearTimeout(timer);
  }, [complete]);

  return {
    state: {
      isOnboarding,
      isSuccess,
      errorMessage: error?.message,
      // Sin respuesta de Kudos o de TMDB, el permiso sigue valiendo.
      canRetry: error?.status === 0 || error?.status >= 500,
    },
    actions: { retry: () => complete() },
  };
};
