import { useEffect, useMemo, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { useChatStore } from '../../store/useChatStore.js';
import { announcement, flattenMessages, lastPosition, openingPhrases } from '../../lib/chat.js';
import { useMarkAsRead, useSendMessage } from './useConversationMutations.js';
import { isClosedError, useConversationMatches, useMessages, useMessageUpdates } from './useConversationQueries.js';
import { CHAT_KEYS } from './useUnreadMessages.js';

/**
 * Una conversación abierta: sus mensajes, los que están por enviar y el borrador.
 *
 * @param {string} partnerId Id de la otra persona, que es el de la conversación.
 */
export const useConversation = (partnerId) => {
  const queryClient = useQueryClient();
  const query = useMessages(partnerId);
  const updates = useMessageUpdates(partnerId, { enabled: Boolean(query.data) && !query.isFetching });
  const isClosed = isClosedError(query.error) || isClosedError(updates.error);

  const { mutate: sendMessage } = useSendMessage(partnerId);
  const { mutate: markAsRead } = useMarkAsRead(partnerId);
  const { setDraft, addToOutbox, updateOutbox, removeFromOutbox } = useChatStore.getState();
  const draft = useChatStore((state) => state.drafts[partnerId] ?? '');
  const outbox = useChatStore((state) => state.outbox);

  const messages = useMemo(() => flattenMessages(query.data?.pages ?? []), [query.data]);
  const lastReceived = messages.findLast(({ is_mine: isMine }) => !isMine);
  const lastReceivedPosition = lastReceived?.position ?? 0;
  const partner = query.data?.pages[0].meta.partner;

  // Un mensaje por enviar deja de serlo cuando está entre los de la conversación, también si su envío pareció fallar.
  const arrivedIds = new Set(messages.map(({ client_id: clientId }) => clientId));
  const pending = outbox.filter((entry) => entry.partnerId === partnerId && !arrivedIds.has(entry.clientId));
  useEffect(() => {
    const arrived = outbox.filter(({ clientId }) => messages.some((message) => message.client_id === clientId));
    if (arrived.length > 0) removeFromOutbox(arrived.map(({ clientId }) => clientId));
  }, [messages, outbox, removeFromOutbox]);

  const isEmpty = Boolean(query.data) && messages.length === 0 && pending.length === 0;
  const { data: matches = [] } = useConversationMatches(partnerId, { enabled: isEmpty && !isClosed });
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
    if (!isClosed) return;
    queryClient.invalidateQueries({ queryKey: CHAT_KEYS.conversations });
    queryClient.invalidateQueries({ queryKey: CHAT_KEYS.unread });
  }, [isClosed, queryClient]);

  return {
    state: {
      isLoading: query.isPending,
      isError: query.isError && !query.data,
      isClosed,
      isOffline: updates.isError,
      isLoadingOlder: query.isFetchingNextPage,
      hasOlder: query.hasNextPage,
      isEmpty,
      isFirstTime: !messages.some(({ is_mine: isMine }) => isMine),
      partner,
      messages,
      pending,
      phrases,
      draft,
      unsentText: [...pending.filter(({ status }) => status !== 'sent').map(({ body }) => body), draft]
        .filter(Boolean).join('\n\n'),
      firstPosition: messages[0]?.position ?? 0,
      lastReceivedPosition,
      announced,
    },
    actions: {
      reload: query.refetch,
      loadOlder: async () => {
        if (query.isFetchingNextPage) return;
        const { isFetchNextPageError } = await query.fetchNextPage();
        if (isFetchNextPageError) toast.error('No se han podido cargar los mensajes anteriores.');
      },
      changeDraft: (body) => setDraft(partnerId, body),
      // La frase sustituye a otra frase, no a lo que se haya escrito.
      pickPhrase: (phrase) => setDraft(partnerId, !draft || phrases.includes(draft) ? phrase : `${draft} ${phrase}`),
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
