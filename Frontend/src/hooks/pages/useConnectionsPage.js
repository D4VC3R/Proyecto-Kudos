import { useState } from 'react';
import { useDocumentMeta } from '../common/useDocumentMeta.js';
import { useRemovableList } from '../common/useRemovableList.js';
import { useConnections } from '../connections/useConnectionQueries.js';

/**
 * Hook para la página «Conexiones».
 *
 * @returns {object} `state` con las conexiones de la página y con quién se va a romper; `actions` y `refs`.
 */
export const useConnectionsPage = () => {
  const [page, setPage] = useState(1);
  const [personToBreak, setPersonToBreak] = useState(null);
  const { data: response, isPending, isPlaceholderData, isError } = useConnections(page);
  const { contentRef, markRemoved } = useRemovableList({ response, isPlaceholderData, page, setPage });

  useDocumentMeta({ title: 'Conexiones · Kudos', robots: 'noindex' });

  return {
    state: {
      isLoading: isPending,
      isError,
      connections: response?.data ?? [],
      meta: response?.meta,
      personToBreak,
    },
    actions: { setPage, setPersonToBreak, handleRemoved: markRemoved },
    refs: { contentRef },
  };
};
