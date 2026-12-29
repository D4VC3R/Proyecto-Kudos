import { useSearchParams } from 'react-router-dom';
import { useDocumentMeta } from '../../hooks/useDocumentMeta.js';
import { useRemovableList } from '../../hooks/useRemovableList.js';
import { useLikedLists } from './useListQueries.js';

/** Hook para la pestaña «Me gustan» de «Mis listas». */
export const useLikedListsPage = () => {
  const [searchParams, setSearchParams] = useSearchParams();
  const page = Math.max(1, Number.parseInt(searchParams.get('page'), 10) || 1);
  const setPage = (next, options) => setSearchParams(next > 1 ? { page: next } : {}, options);

  const { data: response, isPending, isPlaceholderData, isError } = useLikedLists(page);
  const { contentRef, isPageGone, markRemoved } = useRemovableList({
    response,
    isPlaceholderData,
    page,
    // La página que ya no existe no se queda en el historial: volver a ella mandaría otra vez a la última.
    setPage: (lastPage) => setPage(lastPage, { replace: true }),
  });

  useDocumentMeta({ title: 'Listas que me gustan · Kudos', robots: 'noindex' });

  return {
    state: {
      isLoading: isPending || isPageGone,
      isError,
      lists: response?.data ?? [],
      meta: response?.meta,
    },
    actions: { handlePageChange: (next) => setPage(next), handleUnliked: markRemoved },
    refs: { contentRef },
  };
};
