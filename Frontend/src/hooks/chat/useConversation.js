import { useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { useChatStore } from '../../store/useChatStore.js';
import { announcement, draftWithPhrase, flattenMessages, lastPosition, openingPhrases, unsentText } from '../../lib/chat.js';
import { NOTIFICATION_KEYS } from '../notifications/useNotificationQueries.js';
import { useMarkAsRead, useSendMessage } from './useConversationMutations.js';
import { isClosedError, useConversationMatches, useMessages, useMessageUpdates } from './useConversationQueries.js';
import { CHAT_KEYS } from './useUnreadMessages.js';

/**
 * Una conversación abierta: sus mensajes, los que están por enviar y el borrador.
 *
 * @param {string} partnerId Id de la otra persona o, si borró su cuenta, el de la conversación, que solo se puede leer.
 */
export const useConversation = (partnerId) => {
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const query = useMessages(partnerId);
  const partner = query.data?.pages[0].meta.partner;
  const isReadOnly = partner?.id === null;
  const updates = useMessageUpdates(partnerId, { enabled: Boolean(query.data) && !query.isFetching && !isReadOnly });

  // Con la conversación abierta, que la otra persona borre su cuenta es el mismo 404 que si rompe la conexión, pero la
  // conversación sigue existiendo con su propio id.
  const isGone = isClosedError(query.error) || isClosedError(updates.error);
  const conversationId = updates.data ?? query.data?.pages[0].meta.conversation_id;
  const mayBeKept = isGone && !isReadOnly && Boolean(conversationId);
  const kept = useMessages(conversationId, { enabled: mayBeKept });
  const isKept = mayBeKept && Boolean(kept.data);
  // Solo un 404 dice que ya no existe: con otro error se puede reintentar.
  const isClosed = isGone && (!mayBeKept || isClosedError(kept.error));
  const isKeptFailed = mayBeKept && kept.isError && !isClosed;

  const { mutate: sendMessage } = useSendMessage(partnerId);
  const { mutate: markAsRead } = useMarkAsRead(partnerId);
  const { setDraft, addToOutbox, updateOutbox, removeFromOutbox, moveUnsent } = useChatStore.getState();
  const draft = useChatStore((state) => state.drafts[partnerId] ?? '');
  const outbox = useChatStore((state) => state.outbox);

  const messages = useMemo(() => flattenMessages(query.data?.pages ?? []), [query.data]);
  const lastReceived = messages.findLast(({ is_mine: isMine }) => !isMine);
  const lastReceivedPosition = lastReceived?.position ?? 0;

  // Un mensaje por enviar deja de serlo cuando está entre los de la conversación, también si su envío pareció fallar.
  const arrivedIds = new Set(messages.map(({ client_id: clientId }) => clientId));
  const pending = outbox.filter((entry) => entry.partnerId === partnerId && !arrivedIds.has(entry.clientId));
  useEffect(() => {
    const arrived = outbox.filter(({ clientId }) => messages.some((message) => message.client_id === clientId));
    if (arrived.length > 0) removeFromOutbox(arrived.map(({ clientId }) => clientId));
  }, [messages, outbox, removeFromOutbox]);

  const isEmpty = Boolean(query.data) && messages.length === 0 && !query.hasNextPage && pending.length === 0;
  const { data: matches = [] } = useConversationMatches(partnerId, { enabled: isEmpty && !isReadOnly && !isGone });
  const phrases = isEmpty ? openingPhrases(matches) : [];

  // Solo cuenta como leído lo que se ve. `dataUpdatedAt` lo repite al volver a la pestaña, que pide los mensajes otra vez.
  const readPositionRef = useRef(0);
  useEffect(() => {
    if (document.visibilityState !== 'visible' || lastReceivedPosition <= readPositionRef.current) return;
    readPositionRef.current = lastReceivedPosition;
    markAsRead(lastReceivedPosition, {
      onError: () => { readPositionRef.current = 0; },
    });
  }, [lastReceivedPosition, query.dataUpdatedAt, markAsRead]);

  // Se anuncian los que llegan con la conversación abierta, no los que ya estaban.
  const announcedPositionRef = useRef(null);
  const [announced, setAnnounced] = useState({ position: 0, text: '' });
  useEffect(() => {
    if (!partner) return;
    const position = lastPosition(messages);
    if (announcedPositionRef.current !== null) {
      const arrived = messages.filter((message) => !message.is_mine && message.position > announcedPositionRef.current);
      if (arrived.length > 0) setAnnounced({ position, text: announcement(arrived, partner.name) });
    }
    announcedPositionRef.current = Math.max(position, announcedPositionRef.current ?? 0);
  }, [messages, partner]);

  useEffect(() => {
    if (!isGone) return;
    queryClient.invalidateQueries({ queryKey: CHAT_KEYS.conversations });
    queryClient.invalidateQueries({ queryKey: CHAT_KEYS.unread });
  }, [isGone, queryClient]);

  useEffect(() => {
    if (!isKept) return;
    moveUnsent(partnerId, conversationId);
    // Cualquier pantalla guardada, y los avisos de la cabecera, pueden llevar el nombre y el avatar de quien se ha ido.
    queryClient.removeQueries({ type: 'inactive' });
    queryClient.invalidateQueries({ queryKey: NOTIFICATION_KEYS.all });
    navigate(`/mensajes/${conversationId}`, { replace: true });
  }, [isKept, partnerId, conversationId, moveUnsent, queryClient, navigate]);

  return {
    state: {
      isLoading: query.isPending || (isGone && !isClosed && !isKeptFailed),
      isError: (query.isError && !query.data) || isKeptFailed,
      isClosed,
      isReadOnly,
      isOffline: updates.isError,
      isLoadingOlder: query.isFetchingNextPage,
      hasOlder: query.hasNextPage,
      isEmpty,
      isFirstTime: !isReadOnly && !messages.some(({ is_mine: isMine }) => isMine),
      partner,
      messages,
      pending,
      phrases,
      draft,
      unsentText: unsentText(pending, draft),
      firstPosition: messages[0]?.position ?? 0,
      lastReceivedPosition,
      announced,
    },
    actions: {
      reload: isKeptFailed ? kept.refetch : query.refetch,
      loadOlder: async () => {
        if (query.isFetchingNextPage) return;
        const { isFetchNextPageError } = await query.fetchNextPage();
        if (isFetchNextPageError) toast.error('No se han podido cargar los mensajes anteriores.');
      },
      changeDraft: (body) => setDraft(partnerId, body),
      pickPhrase: (phrase) => setDraft(partnerId, draftWithPhrase(draft, phrase, phrases)),
      send: () => {
        const body = draft.trim();
        if (!body) return;
        const clientId = crypto.randomUUID();
        addToOutbox({ clientId, partnerId, body, status: 'sending', error: null });
        setDraft(partnerId, '');
        sendMessage({ clientId, body });
      },
      retry: ({ clientId, body }) => {
        updateOutbox(clientId, { status: 'sending', error: null });
        sendMessage({ clientId, body });
      },
      discard: ({ clientId }) => removeFromOutbox([clientId]),
    },
  };
};
