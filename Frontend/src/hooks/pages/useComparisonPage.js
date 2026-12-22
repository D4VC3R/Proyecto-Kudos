import { useEffect, useRef, useState } from 'react';
import { useLocation, useNavigate, useParams } from 'react-router-dom';
import { buildAuthLinkState } from '../../lib/authRedirect.js';
import { useSessionStore } from '../../store/useSessionStore.js';
import { useDocumentMeta } from '../common/useDocumentMeta.js';
import { useComparison } from '../comparison/useComparisonQueries.js';
import { useCreateVote } from '../votes/useVoteMutations.js';

/**
 * Hook para la página de un enlace de comparación (/comparar/:code).
 *
 * @returns {object} `state` con quien invita, la comparación (`null` sin sesión o si el enlace es propio), los estados de
 * carga y de error y el ítem que se está valorando; `actions` y `refs`.
 */
export const useComparisonPage = () => {
  const { code } = useParams();
  const location = useLocation();
  const navigate = useNavigate();
  const { data, isLoading, isError, error } = useComparison(code);
  const viewerName = useSessionStore((state) => state.user?.name);
  const { mutate: createVote, isPending: isVoting } = useCreateVote();

  const [itemToRate, setItemToRate] = useState(null);
  const [rateError, setRateError] = useState(null);
  const resultRef = useRef(null);
  const ratedIdRef = useRef(null);

  const comparison = data?.comparison ?? null;

  useDocumentMeta({
    title: data ? `Compara tus gustos con ${data.inviter.name} · Kudos` : 'Compara tus gustos · Kudos',
    robots: 'noindex',
  });

  // El título valorado sale de la lista al refrescarse, y con él el botón que tenía el foco.
  useEffect(() => {
    if (!ratedIdRef.current || comparison?.suggestions.some(({ id }) => id === ratedIdRef.current)) return;
    ratedIdRef.current = null;
    if (document.activeElement === document.body) resultRef.current?.focus({ preventScroll: true });
  }, [comparison]);

  const handleOpenRate = (item) => {
    setRateError(null);
    setItemToRate(item);
  };

  const handleRate = (rating) => {
    setRateError(null);
    createVote({ item_id: itemToRate.id, type: 'vote', rating }, {
      onSuccess: () => {
        ratedIdRef.current = itemToRate.id;
        setItemToRate(null);
      },
      onError: (voteError) => setRateError(voteError.message),
    });
  };

  return {
    state: {
      code,
      inviter: data?.inviter,
      isOwner: Boolean(data?.is_owner),
      comparison,
      viewerName,
      isLoading,
      isError,
      isNotFound: error?.status === 404,
      authLinkState: buildAuthLinkState(location),
      itemToRate,
      isVoting,
      rateError,
    },
    actions: {
      handleGoHome: () => navigate('/'),
      handleOpenRate,
      handleCloseRate: () => setItemToRate(null),
      handleRate,
    },
    refs: { resultRef },
  };
};
