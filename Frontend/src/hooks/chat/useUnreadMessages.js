import { useQuery } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { useSessionStore } from '../../store/useSessionStore.js';

// Este módulo va en el chunk inicial, por la cabecera; el resto del chat, no: aquí no se importa `lib/chat.js`.
export const CONVERSATIONS_REFETCH_MS = 60 * 1000;

// Mensajes privados. La clave lleva el usuario para no mezclar sesiones.
export const CHAT_KEYS = {
  conversations: ['chat', 'conversations'],
  unread: ['chat', 'unread'],
  list: (userId) => ['chat', 'conversations', userId ?? 'guest'],
  unreadCount: (userId) => ['chat', 'unread', userId ?? 'guest'],
  allMessages: ['chat', 'messages'],
  messages: (userId, partnerId) => ['chat', 'messages', userId ?? 'guest', partnerId],
  updates: (userId, partnerId) => ['chat', 'updates', userId ?? 'guest', partnerId],
  matches: (userId, partnerId) => ['chat', 'matches', userId ?? 'guest', partnerId],
};

// Cuántos mensajes hay sin leer, para la cabecera.
export const useUnreadMessages = () => {
  const userId = useSessionStore((state) => state.user?.id ?? null);
  return useQuery({
    queryKey: CHAT_KEYS.unreadCount(userId),
    queryFn: () => axiosClient.get('/conversations/unread-count'),
    select: (response) => response.data.unread_count,
    refetchInterval: CONVERSATIONS_REFETCH_MS,
    refetchIntervalInBackground: false,
    refetchOnWindowFocus: true,
    staleTime: 30 * 1000,
    retry: false,
  });
};
