import { QueryClient } from '@tanstack/react-query';
import { useSessionStore } from '../store/useSessionStore.js';

/** Configuración global del cliente de React Query, con opciones predeterminadas para todas las consultas.
 * - `refetchOnWindowFocus: false` evita que las consultas se vuelvan a ejecutar automáticamente al enfocar la ventana.
 * - `retry` reintenta una sola vez, y nunca un 403 ni un 404: lo ajeno o lo que no existe no cambia al repetir.
 * - `staleTime: 1000 * 60` marca los datos como "frescos" durante 1 minuto, evitando refetch innecesarios (Se puede sobreescribir).
 */

export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      refetchOnWindowFocus: false,
      retry: (failureCount, error) => ![403, 404].includes(error?.status) && failureCount < 1,
      staleTime: 1000 * 60,
    },
  },
});

// Al acabar la sesión, por la vía que sea (cerrarla, un 401 o borrar la cuenta), no queda nada suyo en memoria: ni los
// mensajes privados ni las copias de los reportados.
useSessionStore.subscribe((state, previous) => {
  if (previous.user && !state.user) queryClient.clear();
});
