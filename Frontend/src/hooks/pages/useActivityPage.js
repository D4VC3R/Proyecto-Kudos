import { useMemo } from 'react';
import { groupActivity } from '../../lib/activity.js';
import { useDocumentMeta } from '../common/useDocumentMeta.js';
import { useInfiniteScroll } from '../common/useInfiniteScroll.js';
import { useActivity } from '../follows/useFollowQueries.js';

/**
 * Hook para la página «Siguiendo».
 *
 * @returns {object} `state` con la actividad agrupada y los estados de carga; `refs` con el centinela del scroll infinito.
 */
export const useActivityPage = () => {
  const { data: response, isPending, isError, isFetchingNextPage, hasNextPage, fetchNextPage } = useActivity();
  const lastElementRef = useInfiniteScroll({ isFetchingNextPage, hasNextPage, fetchNextPage });

  // Se agrupa con todas las páginas juntas para que un grupo no se parta entre dos.
  const entries = useMemo(() => groupActivity(response?.pages.flatMap((page) => page.data) ?? []), [response]);

  useDocumentMeta({ title: 'Siguiendo · Kudos', robots: 'noindex' });

  return {
    state: { entries, isLoading: isPending, isError, isFetchingNextPage },
    refs: { lastElementRef },
  };
};
