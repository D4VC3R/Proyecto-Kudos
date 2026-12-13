import { useNavigate } from 'react-router-dom';
import { useSessionStore, selectIsVerified } from '../../store/useSessionStore.js';
import { formatUnreadCount } from '../../lib/notifications.js';
import { usePopover } from '../common/usePopover.js';
import { useNotifications } from './useNotificationQueries.js';
import { useMarkNotificationRead, useMarkAllNotificationsRead } from './useNotificationMutations.js';

// Lógica de la campana de la cabecera: desplegable con las últimas notificaciones.
export const useNotificationBell = () => {
  const navigate = useNavigate();
  const isVerified = useSessionStore(selectIsVerified);
  const { data, isLoading, isError } = useNotifications({ enabled: isVerified });
  const markRead = useMarkNotificationRead();
  const markAll = useMarkAllNotificationsRead();

  const panel = usePopover();

  const notifications = data?.data ?? [];
  const unreadCount = data?.meta?.unread_count ?? 0;

  const openNotification = (notification) => {
    if (!notification.is_read) markRead.mutate(notification.id);
    if (notification.data?.url) navigate(notification.data.url);
    panel.close();
  };

  const markAllAsRead = () => markAll.mutate();

  return {
    state: {
      isOpen: panel.isOpen,
      isPanelMounted: panel.isPanelMounted,
      notifications,
      unreadCount,
      badgeLabel: formatUnreadCount(unreadCount),
      isLoading,
      isError,
      isMarkingAll: markAll.isPending,
    },
    actions: { close: panel.close, openNotification, markAllAsRead },
    refs: { containerRef: panel.containerRef },
    triggerProps: panel.triggerProps,
    panelProps: panel.panelProps,
  };
};
