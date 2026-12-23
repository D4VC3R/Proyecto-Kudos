import { useEffect } from 'react';
import { selectIsAuthenticated, useSessionStore } from '../../store/useSessionStore';
import { useMinimalProfile } from '../profile/useUserQueries';

// El `user` del login se guarda en localStorage y no se refresca solo: si la cuenta cambia de rol desde otro sitio, la
// sesión seguiría con los datos viejos. Al arrancar con sesión se funden en ella los del perfil mínimo (misma clave que
// la cabecera: una sola petición). Si la cookie de sesión ha caducado, el 401 la limpia (axiosClient).
const useSessionSync = () => {
  const isAuthenticated = useSessionStore(selectIsAuthenticated);
  const { data } = useMinimalProfile({ enabled: isAuthenticated });

  useEffect(() => {
    // Si el perfil es de otra cuenta (cambio de sesión) no se mezcla con la actual.
    if (!data || data.id !== useSessionStore.getState().user?.id) return;
    useSessionStore.getState().patchUser({
      name: data.name,
      avatar: data.avatar,
      total_kudos: data.total_kudos,
      role: data.role,
      is_admin: data.is_admin,
      has_recovery_code: data.has_recovery_code,
    });
  }, [data]);
};

export default useSessionSync;
