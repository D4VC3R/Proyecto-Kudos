import { useEffect } from 'react';
import { useCompleteTmdbImport } from '../imports/useImportMutations.js';

/**
 * Lógica de la vuelta de TMDB: termina la conexión que empezó en esta sesión y crea la importación.
 *
 * @returns {{state: object, actions: object}}
 */
export const useTmdbReturnPage = () => {
  const { mutate: complete, isSuccess, error } = useCompleteTmdbImport();

  // Con el temporizador, el doble montaje de StrictMode envía una sola petición.
  useEffect(() => {
    const timer = setTimeout(complete);
    return () => clearTimeout(timer);
  }, [complete]);

  return {
    state: {
      isSuccess,
      errorMessage: error?.message,
      // Sin respuesta de Kudos o de TMDB, el permiso sigue valiendo.
      canRetry: error?.status === 0 || error?.status >= 500,
    },
    actions: { retry: () => complete() },
  };
};
