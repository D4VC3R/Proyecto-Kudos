import { useLocation, useNavigate, useParams } from 'react-router-dom';
import { useSessionStore, selectIsAdmin, selectIsAuthenticated } from '../../store/useSessionStore.js';
import { useList } from './useListQueries';
import { useLikeList, useUnlikeList } from './useListMutations';
import { buildAuthLinkState } from '../../lib/authRedirect.js';

/**
 * Hook para la página pública de una lista (/listas/:slug), con "me gusta" y dueño.
 *
 * @returns {object} `state` con la lista, sus entradas, `canReport` y los datos del "me gusta", y `actions`
 * con `handleGoHome` y `handleToggleLike`.
 */
export const useListPage = () => {
  const { slug } = useParams();
  const navigate = useNavigate();
  const location = useLocation();
  const { data: list, isLoading, isError } = useList(slug);
  const isAuthenticated = useSessionStore(selectIsAuthenticated);
  const isAdmin = useSessionStore(selectIsAdmin);
  const { mutate: likeList, isPending: isLiking } = useLikeList();
  const { mutate: unlikeList, isPending: isUnliking } = useUnlikeList();

  const isOwner = Boolean(list?.can_edit);
  const liked = Boolean(list?.liked_by_me);

  const handleGoHome = () => navigate('/');

  // Sin sesión lleva a /login; siendo el dueño, el botón va deshabilitado.
  const handleToggleLike = () => {
    if (!isAuthenticated) {
      navigate('/login', { state: buildAuthLinkState(location) });
      return;
    }
    if (isOwner || !list) return;
    if (liked) unlikeList(list.id);
    else likeList(list.id);
  };

  return {
    state: {
      list,
      entries: list?.items ?? [],
      isLoading,
      isError,
      // "⋯ → Reportar": solo usuarios con sesión que no sean admin ni el dueño de la lista.
      canReport: isAuthenticated && !isAdmin && !isOwner,
      isOwner,
      liked,
      likesCount: list?.likes_count ?? 0,
      isLiking: isLiking || isUnliking,
    },
    actions: { handleGoHome, handleToggleLike },
  };
};
