import { keepPreviousData, useQuery } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';

export const SOULMATE_KEYS = {
  all: ['soulmates'],
  list: (category, page) => ['soulmates', category ?? null, page],
};

// Página de personas afines, con su `meta`. Sin haberlo activado, la API responde 403 con el código `soulmates_disabled`.
export const useSoulmates = ({ category, page }, { enabled }) => useQuery({
  queryKey: SOULMATE_KEYS.list(category, page),
  queryFn: () => axiosClient.get('/soulmates', { params: { category, page } }),
  enabled,
  placeholderData: keepPreviousData,
  // Depende de los votos propios y de lo que hagan los demás: cada visita pide la lista de nuevo.
  staleTime: 0,
  retry: false,
});
