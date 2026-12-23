import { useEffect, useRef } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useSessionStore, selectIsAdmin, selectIsAuthenticated } from '../../store/useSessionStore.js';
import { useUnblockUser } from '../users/useBlockMutations.js';
import { useBlockedUsers, usePublicProfile } from '../users/useUserQueries';

/**
 * Hook para la página del perfil público (/u/:username).
 *
 * @returns {object} `state` con el perfil, sus secciones (`topByCategory`, `lists`, `reviews`), `isOwner`,
 * `canReport`, `canToggleFollow`, `blockedUser` (si lo ha bloqueado quien mira) e `isEmpty`, y `actions`.
 */
export const usePublicProfilePage = () => {
  const { username } = useParams();
  const navigate = useNavigate();
  const { data: profile, isLoading: isLoadingProfile, isError } = usePublicProfile(username);
  const isAuthenticated = useSessionStore(selectIsAuthenticated);
  const isAdmin = useSessionStore(selectIsAdmin);

  // La API da el mismo 404 a un perfil bloqueado que a uno que no existe: si el bloqueo es propio, lo dice la lista de
  // quien mira, para que pueda deshacerlo aquí. Uno recibido no se distingue.
  const { data: blockedUsers, isFetching: isLoadingBlocks } = useBlockedUsers({ enabled: isError && isAuthenticated });
  const blockedUser = isError ? blockedUsers?.find((user) => user.name === username.toLowerCase()) : undefined;
  const { mutate: unblockUser, isPending: isUnblocking } = useUnblockUser();
  const isLoading = isLoadingProfile || (isError && isLoadingBlocks);

  // Al bloquear o desbloquear, el perfil se vuelve a cargar y desaparece el botón pulsado: el foco pasa al contenido.
  const isReloadingRef = useRef(false);
  const markReload = () => {
    isReloadingRef.current = true;
  };
  useEffect(() => {
    if (!isLoading || !isReloadingRef.current) return;
    isReloadingRef.current = false;
    document.getElementById('contenido').focus();
  }, [isLoading]);

  const topByCategory = profile?.top_by_category ?? [];
  const lists = profile?.lists ?? [];
  const reviews = profile?.reviews ?? [];

  const handleGoHome = () => navigate('/');

  return {
    state: {
      profile,
      isLoading,
      isError,
      blockedUser,
      isUnblocking,
      isOwner: Boolean(profile?.is_owner),
      // "⋯ → Reportar": solo usuarios con sesión que no sean admin ni el dueño.
      canReport: isAuthenticated && !isAdmin && !profile?.is_owner,
      canToggleFollow: Boolean(profile?.is_following || profile?.can_follow),
      topByCategory,
      lists,
      reviews,
      isEmpty: topByCategory.length === 0 && lists.length === 0 && reviews.length === 0,
    },
    actions: {
      handleGoHome,
      handleBlocked: markReload,
      handleUnblock: () => unblockUser(blockedUser.id, { onSuccess: markReload }),
    },
  };
};
