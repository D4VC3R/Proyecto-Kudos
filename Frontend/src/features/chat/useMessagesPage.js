import { useParams } from 'react-router-dom';
import { useConversations } from './useConversationQueries.js';
import { useDocumentMeta } from '../../hooks/useDocumentMeta.js';
import { useMediaQuery } from '../../hooks/useMediaQuery.js';

/**
 * Hook para la página «Mensajes». Desde `md` se ven la lista y la conversación; en el móvil, una cada vez.
 */
export const useMessagesPage = () => {
  const { partnerId } = useParams();
  const isWide = useMediaQuery('(min-width: 48rem)');
  const { data, isPending, isError, hasNextPage, isFetchingNextPage, fetchNextPage } = useConversations();

  useDocumentMeta({ title: 'Mensajes · Kudos', robots: 'noindex' });

  return {
    state: {
      partnerId,
      isListShown: isWide || !partnerId,
      isConversationShown: isWide || Boolean(partnerId),
      isLoading: isPending,
      isError: isError && !data,
      conversations: data?.pages.flatMap((page) => page.data) ?? [],
      hasMore: hasNextPage,
      isLoadingMore: isFetchingNextPage,
    },
    actions: { loadMore: () => { if (!isFetchingNextPage) fetchNextPage(); } },
  };
};
