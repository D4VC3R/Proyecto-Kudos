import { useInfiniteQuery, useQuery, useQueryClient } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { useSessionStore } from '../../store/useSessionStore.js';
import { appendMessages, flattenMessages, lastPosition, MESSAGES_REFETCH_MS, messagesPage } from '../../lib/chat.js';
import { CHAT_KEYS, CONVERSATIONS_REFETCH_MS } from './useUnreadMessages.js';

// Sin red, una petición sin límite de espera dejaría parados el sondeo o la cola de envíos.
export const CHAT_TIMEOUT_MS = 15 * 1000;

export const isClosedError = (error) => error?.status === 404;

const useUserId = () => useSessionStore((state) => state.user?.id ?? null);

// Conversaciones con algún mensaje, de la más reciente a la más antigua.
export const useConversations = () => useInfiniteQuery({
  queryKey: CHAT_KEYS.list(useUserId()),
  queryFn: ({ pageParam }) => axiosClient.get('/conversations', { params: { page: pageParam } }),
  initialPageParam: 1,
  getNextPageParam: ({ meta }) => (meta.current_page < meta.last_page ? meta.current_page + 1 : undefined),
  refetchInterval: CONVERSATIONS_REFETCH_MS,
  refetchIntervalInBackground: false,
  refetchOnWindowFocus: true,
  staleTime: 0,
});

// Mensajes de una conversación. Al salir de ella no se quedan en la caché, y al volver a la pestaña se piden de nuevo:
// el sondeo solo trae los que llegan, no los que la otra persona ha borrado.
export const useMessages = (partnerId, { enabled = true } = {}) => useInfiniteQuery({
  queryKey: CHAT_KEYS.messages(useUserId(), partnerId),
  queryFn: async ({ pageParam, signal }) => messagesPage(await axiosClient.get(`/conversations/${partnerId}/messages`, {
    params: { before: pageParam },
    signal,
    timeout: CHAT_TIMEOUT_MS,
  })),
  enabled,
  initialPageParam: undefined,
  getNextPageParam: ({ before }) => before,
  refetchOnWindowFocus: 'always',
  staleTime: Infinity,
  gcTime: 0,
  retry: false,
  networkMode: 'always',
});

/**
 * Sondeo de los mensajes nuevos, que añade a los de `useMessages`. Para con la pestaña oculta, mientras se pide la
 * conversación (su respuesta los pisaría) y cuando la conversación deja de existir. Su resultado es el id de la
 * conversación, que no existe hasta el primer mensaje.
 */
export const useMessageUpdates = (partnerId, { enabled }) => {
  const queryClient = useQueryClient();
  const userId = useUserId();
  const messagesKey = CHAT_KEYS.messages(userId, partnerId);

  return useQuery({
    queryKey: CHAT_KEYS.updates(userId, partnerId),
    queryFn: async ({ signal }) => {
      let hasMore = true;
      let conversationId = null;
      while (hasMore) {
        const loaded = queryClient.getQueryData(messagesKey);
        // La sesión se ha cerrado mientras tanto.
        if (!loaded) break;
        const { data, meta } = await axiosClient.get(`/conversations/${partnerId}/messages`, {
          params: { after: lastPosition(flattenMessages(loaded.pages)) },
          signal,
          timeout: CHAT_TIMEOUT_MS,
        });
        queryClient.setQueryData(messagesKey, (current) => current && appendMessages(current, data));
        hasMore = meta.has_more;
        conversationId = meta.conversation_id;
      }
      return conversationId;
    },
    enabled,
    refetchInterval: (query) => (isClosedError(query.state.error) ? false : MESSAGES_REFETCH_MS),
    refetchIntervalInBackground: false,
    staleTime: 0,
    gcTime: 0,
    retry: false,
    networkMode: 'always',
  });
};

// Títulos en los que coinciden, para las frases con las que empezar.
export const useConversationMatches = (partnerId, { enabled }) => useQuery({
  queryKey: CHAT_KEYS.matches(useUserId(), partnerId),
  queryFn: () => axiosClient.get(`/conversations/${partnerId}/matches`),
  select: (response) => response.data,
  enabled,
});
