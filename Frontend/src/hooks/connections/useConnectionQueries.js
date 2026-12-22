import { keepPreviousData, useQuery } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';

export const CONNECTION_KEYS = {
  all: ['connections'],
  list: (page) => ['connections', page],
};

// Página de conexiones, con su `meta`. Sin «Almas gemelas» activado llega vacía.
export const useConnections = (page) => useQuery({
  queryKey: CONNECTION_KEYS.list(page),
  queryFn: () => axiosClient.get('/connections', { params: { page } }),
  placeholderData: keepPreviousData,
  // La otra persona puede conectar o romper en cualquier momento: cada visita pide la lista de nuevo.
  staleTime: 0,
});
