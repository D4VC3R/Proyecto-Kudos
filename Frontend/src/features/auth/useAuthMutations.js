import { useQueryClient } from '@tanstack/react-query';
import { useLocation } from 'react-router-dom';
import axiosClient, { closeSession, fetchCsrfCookie } from '../../core/axiosClient.js';
import { useSessionStore } from '../../store/useSessionStore';
import { useBaseMutation } from '../../hooks/useBaseMutation';
import { needsOnboarding, readProgress } from '../onboarding/onboarding.js';
/** Hooks personalizados para manejar las mutaciones relacionadas con la autenticación.
 *
 * Cada hook utiliza `useBaseMutation` para manejar la lógica común de las mutaciones, como mostrar mensajes de éxito y manejar errores.
 * Algunos hooks interactúan con el estado global de la sesión y el cliente de React Query para mantener los datos sincronizados.
 */

// Tras abrir la API la sesión (login o registro): guarda el usuario y limpia el caché de consultas, que es de un invitado.
const useOpenSession = () => {
  const queryClient = useQueryClient();

  return ({ user, newAccount }) => {
    const { setOnboardingPending, setSession } = useSessionStore.getState();
    // Antes de setSession: así RequireGuest ya lo ve cuando se vuelve a pintar con el usuario.
    setOnboardingPending(needsOnboarding(user, readProgress(user.id)));
    setSession({ user, newAccount });
    queryClient.clear();
  };
};

/**
 * useLogin: Maneja el proceso de inicio de sesión. Envía las credenciales (y `remember`, "Recordarme") al backend, que
 * abre la sesión con su cookie.
 * */
export const useLogin = () => {
  const openSession = useOpenSession();

  return useBaseMutation({
    // La cookie XSRF-TOKEN se renueva justo antes: la del arranque puede ser de una sesión que ya ha caducado.
    mutationFn: async (credentials) => {
      await fetchCsrfCookie();
      return axiosClient.post('/login', credentials);
    },
    successMessage: 'Sesión iniciada correctamente',
    onSuccessExtra: ({ data }) => openSession({ user: data.user }),
  });
};

/** useLogout: Maneja el proceso de cierre de sesión.
 * Envía una solicitud al backend para cerrar la sesión y, solo si la cierra, limpia su estado; la caché se vacía con él
 * (`queryClient.js`). Si falla, el usuario sigue dentro y lo ve: puede ser un dispositivo compartido.
 */
export const useLogout = () => {
  const clearSession = useSessionStore((state) => state.clearSession);

  return useBaseMutation({
    mutationFn: () => closeSession().catch((error) => {
      // Con un 401 ya no había sesión: `axiosClient` limpia el estado y avisa.
      if (error.status === 401) throw error;
      throw new Error('No se ha podido cerrar la sesión. Inténtalo de nuevo.');
    }),
    successMessage: 'Sesión cerrada',
    onSuccessExtra: clearSession,
  });
};

/** useRegister: Maneja el proceso de registro de nuevos usuarios, que deja la sesión abierta.
 * Acepta `{setError}` (el de react-hook-form) para marcar en el formulario los campos que el backend rechaza con un 422.
 */
export const useRegister = ({ setError }) => {
  const from = useLocation().state?.from;
  const openSession = useOpenSession();

  return useBaseMutation({
    mutationFn: (data) => axiosClient.post('/register', data),
    setError,
    successMessage: 'Cuenta creada.',
    onSuccessExtra: ({ data: { user, recovery_code: recoveryCode } }) => openSession({
      user,
      newAccount: { username: user.username, recoveryCode, from },
    }),
  });
};

/** useRecoverAccount: Cambia la contraseña con el código de recuperación. La respuesta trae el código nuevo.
 * Acepta `{setError}`, como `useRegister`.
 */
export const useRecoverAccount = ({ setError }) => {
  return useBaseMutation({
    mutationFn: (data) => axiosClient.post('/recover', data),
    setError,
    successMessage: 'Contraseña cambiada.',
  });
};
