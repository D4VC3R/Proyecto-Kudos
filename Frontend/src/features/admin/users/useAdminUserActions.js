import { useState } from 'react';
import { useBanUser, useRevokeUserSessions, useUnbanUser } from '../useAdminMutations';

// Suspender, levantar la suspensión y cerrar las sesiones de un usuario, desde la tabla y desde su detalle.
export const useAdminUserActions = () => {
  const [ban, setBan] = useState(null);
  const [userToRevoke, setUserToRevoke] = useState(null);
  const banUser = useBanUser();
  const unbanUser = useUnbanUser();
  const revokeSessions = useRevokeUserSessions();

  const toggleBan = (user) => {
    if (user.is_banned) unbanUser.mutate(user.id);
    else setBan({ user, reason: '', days: 0, is_permanent: false });
  };

  return {
    ban, setBan, banUser, toggleBan,
    isBanPending: banUser.isPending || unbanUser.isPending,
    userToRevoke, setUserToRevoke, revokeSessions,
  };
};
