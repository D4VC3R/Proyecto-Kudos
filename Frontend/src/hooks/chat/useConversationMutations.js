import { useMutation, useQueryClient } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { useChatStore } from '../../store/useChatStore.js';
import { useSessionStore } from '../../store/useSessionStore.js';
import { removeMessage, sendErrorText } from '../../lib/chat.js';
import { useBaseMutation } from '../common/useBaseMutation.js';
import { CHAT_TIMEOUT_MS, isClosedError } from './useConversationQueries.js';
import { CHAT_KEYS } from './useUnreadMessages.js';

/**
 * Envía los mensajes de una conversación de uno en uno, en su orden. No usa `useBaseMutation`: el error no va en un
 * toast, sino en el propio mensaje, que se queda en `useChatStore` con «Reintentar». El reintento lleva el mismo
 * `clientId`, y con él la API no lo guarda dos veces.
 *
 * El mensaje enviado no se añade a la caché: el sondeo lo trae con los de la otra persona que hayan llegado antes, que
 * de otro modo se saltaría.
 */
export const useSendMessage = (partnerId) => {
  const queryClient = useQueryClient();
  const userId = useSessionStore((state) => state.user?.id ?? null);
  const updateOutbox = useChatStore((state) => state.updateOutbox);
  const fetchUpdates = () => queryClient.refetchQueries({ queryKey: CHAT_KEYS.updates(userId, partnerId) });

  return useMutation({
    mutationFn: ({ clientId, body }) => axiosClient.post(
      `/conversations/${partnerId}/messages`,
      { client_id: clientId, body },
      { timeout: CHAT_TIMEOUT_MS },
    ),
    scope: { id: `chat-${partnerId}` },
    networkMode: 'always',
    gcTime: 0,
    onSuccess: (response, { clientId }) => {
      updateOutbox(clientId, { status: 'sent' });
      fetchUpdates();
      queryClient.invalidateQueries({ queryKey: CHAT_KEYS.conversations });
    },
    onError: (error, { clientId }) => {
      updateOutbox(clientId, { status: 'failed', error: sendErrorText(error) });
      if (isClosedError(error)) fetchUpdates();
    },
  });
};

/**
 * Recomienda un título a una conexión desde su ficha. Como `useSendMessage`, sin toast: el error se ve en el modal, y el
 * reintento lleva el mismo `clientId`.
 */
export const useRecommendItem = (itemId) => {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({ partnerId, clientId, body }) => axiosClient.post(
      `/conversations/${partnerId}/messages`,
      { client_id: clientId, body, item_id: itemId },
      { timeout: CHAT_TIMEOUT_MS },
    ),
    networkMode: 'always',
    onSuccess: () => queryClient.invalidateQueries({ queryKey: CHAT_KEYS.conversations }),
  });
};

// Sin avisos: es automática, y si falla se repite al llegar otro mensaje o al volver a la conversación.
export const useMarkAsRead = (partnerId) => {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (position) => axiosClient.post(`/conversations/${partnerId}/read`, { position }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: CHAT_KEYS.conversations });
      queryClient.invalidateQueries({ queryKey: CHAT_KEYS.unread });
    },
  });
};

// Solo la que dejó quien borró su cuenta.
export const useDeleteConversation = () => useBaseMutation({
  mutationFn: (conversationId) => axiosClient.delete(`/conversations/${conversationId}`),
  invalidateKeys: [CHAT_KEYS.conversations, CHAT_KEYS.unread],
  successMessage: (response) => response.message,
});

export const useDeleteMessage = (partnerId) => {
  const queryClient = useQueryClient();
  const userId = useSessionStore((state) => state.user?.id ?? null);

  return useBaseMutation({
    mutationFn: (messageId) => axiosClient.delete(`/conversations/${partnerId}/messages/${messageId}`),
    invalidateKeys: [CHAT_KEYS.conversations],
    successMessage: (response) => response.message,
    onSuccessExtra: (response, messageId) => {
      queryClient.setQueryData(
        CHAT_KEYS.messages(userId, partnerId),
        (data) => data && removeMessage(data, messageId),
      );
    },
  });
};
