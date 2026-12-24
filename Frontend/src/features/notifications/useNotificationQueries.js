import { useQuery } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { useSessionStore, selectUserId } from '../../store/useSessionStore.js';
import { NOTIFICATIONS_PER_PAGE, NOTIFICATIONS_REFETCH_MS } from './notifications.js';

// Notificaciones dentro de la app. La clave lleva el usuario para no mezclar sesiones.
export const NOTIFICATION_KEYS = {
  all: ['notifications'],
  list: (userId) => ['notifications', 'list', userId ?? 'guest'],
};

// Sin websockets: sondeo con refetchInterval. React Query lo pausa con la pestaña oculta
// (refetchIntervalInBackground: false) y vuelve a pedir al recuperar el foco.
export const useNotifications = ({ enabled = true } = {}) => {
  const userId = useSessionStore(selectUserId);
  return useQuery({
    queryKey: NOTIFICATION_KEYS.list(userId),
    enabled,
    queryFn: () => axiosClient.get('/notifications', { params: { per_page: NOTIFICATIONS_PER_PAGE } }),
    refetchInterval: NOTIFICATIONS_REFETCH_MS,
    refetchIntervalInBackground: false,
    refetchOnWindowFocus: true,
    staleTime: 30 * 1000,
    retry: false,
  });
};
