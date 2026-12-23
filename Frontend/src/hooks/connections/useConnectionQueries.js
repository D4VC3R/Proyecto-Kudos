import { keepPreviousData, useQuery } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';

export const CONNECTION_KEYS = {
  all: ['connections'],
  list: (page) => ['connections', page],
  watchTogether: (partnerId, category) => ['connections', 'watch-together', partnerId, category],
};

// Página de conexiones, con su `meta`. Sin «Almas gemelas» activado llega vacía.
export const useConnections = (page) => useQuery({
  queryKey: CONNECTION_KEYS.list(page),
  queryFn: () => axiosClient.get('/connections', { params: { page } }),
  placeholderData: keepPreviousData,
  // La otra persona puede conectar o romper en cualquier momento: cada visita pide la lista de nuevo.
  staleTime: 0,
});

// «Qué vemos juntos» con una conexión: las coincidencias, las sugerencias y, en `meta`, con quién es y si está activado por
// las dos personas. 404 = ya no hay conexión.
export const useWatchTogether = (partnerId, category, { enabled }) => useQuery({
  queryKey: CONNECTION_KEYS.watchTogether(partnerId, category),
  queryFn: () => axiosClient.get(`/connections/${partnerId}/watch-together`, { params: { category } }),
  enabled,
  // Al cambiar de categoría se sigue viendo la anterior, pero nunca los títulos de otra persona.
  placeholderData: (previousData, previousQuery) => (previousQuery?.queryKey[2] === partnerId ? previousData : undefined),
  retry: (failureCount, error) => error?.status !== 404 && failureCount < 1,
  // La otra persona puede cerrarlo en cualquier momento: se comprueba en cada visita y al volver a la pestaña.
  staleTime: 0,
  refetchOnWindowFocus: true,
});
