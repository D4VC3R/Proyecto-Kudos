import { useQuery } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { useSessionStore } from '../../store/useSessionStore.js';

export const COMPARISON_KEYS = {
  all: ['comparisons'],
  detail: (code, viewerId) => ['comparisons', code, viewerId ?? 'guest'],
  // Fuera de `all`: votar no cambia el enlace.
  link: ['comparison-link'],
};

// La clave lleva el usuario: sin sesión, la API solo dice quién invita. 404 = enlace no válido.
export const useComparison = (code) => {
  const viewerId = useSessionStore((state) => state.user?.id ?? null);
  return useQuery({
    queryKey: COMPARISON_KEYS.detail(code, viewerId),
    queryFn: () => axiosClient.get(`/comparisons/${encodeURIComponent(code)}`),
    select: (response) => response.data,
    retry: false,
  });
};

export const useComparisonLink = () => useQuery({
  queryKey: COMPARISON_KEYS.link,
  queryFn: () => axiosClient.get('/profile/comparison-link'),
  select: (response) => response.data,
});
