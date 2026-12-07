import { useEffect } from 'react';
import { useSessionStore } from '../../store/useSessionStore';
import { useMinimalProfile } from './useUserQueries';

// El `user` del login se guarda en localStorage y no se refresca solo: si la cuenta se verifica o cambia de rol desde
// otro sitio, la sesión seguiría con los datos viejos. Al arrancar con token se funden en ella los del perfil mínimo
// (misma clave que la cabecera: una sola petición). Para una cuenta sin verificar el backend responde 403 y la
// sesión se conserva tal cual.
const useSessionSync = () => {
  const token = useSessionStore((state) => state.token);
  const { data } = useMinimalProfile({ enabled: Boolean(token) });

  useEffect(() => {
    // Si el perfil es de otra cuenta (cambio de sesión) no se mezcla con la actual.
    if (!data || data.id !== useSessionStore.getState().user?.id) return;
    useSessionStore.getState().patchUser({
      name: data.name,
      avatar: data.avatar,
      total_kudos: data.total_kudos,
      email_verified_at: data.email_verified_at,
      role: data.role,
      is_admin: data.is_admin,
    });
  }, [data]);
};

export default useSessionSync;
