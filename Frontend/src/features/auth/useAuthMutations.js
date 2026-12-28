import { useQueryClient } from '@tanstack/react-query';
import axiosClient, { closeSession, fetchCsrfCookie } from '../../core/axiosClient.js';
import { useSessionStore } from '../../store/useSessionStore';
import { useBaseMutation } from '../../hooks/useBaseMutation';
import { needsOnboarding, readProgress } from '../onboarding/onboarding.js';
/** Hooks personalizados para manejar las mutaciones relacionadas con la autenticación.
 *
 * Cada hook utiliza `useBaseMutation` para manejar la lógica común de las mutaciones, como mostrar mensajes de éxito y manejar errores.
 * Algunos hooks interactúan con el estado global de la sesión y el cliente de React Query para mantener los datos sincronizados.
 */

/**
 * useLogin: Maneja el proceso de inicio de sesión. Envía las credenciales (y `remember`, "Recordarme") al backend, que
 * abre la sesión con su cookie; guarda el usuario en la sesión y limpia el caché de consultas para reflejar el nuevo
 * estado autenticado.
 * */
export const useLogin = () => {
  const setSession = useSessionStore((state) => state.setSession);
  const queryClient = useQueryClient();

  return useBaseMutation({
    // La cookie XSRF-TOKEN se renueva justo antes: la del arranque puede ser de una sesión que ya ha caducado.
    mutationFn: async (credentials) => {
      await fetchCsrfCookie();
      return axiosClient.post('/login', credentials);
    },
    successMessage: 'Sesión iniciada correctamente',
    onSuccessExtra: (response) => {
      const { user } = response.data;
      // Antes de setSession: así RequireGuest ya lo ve cuando se vuelve a pintar con el usuario.
      useSessionStore.getState().setOnboardingPending(needsOnboarding(user, readProgress(user.id)));
      setSession({ user });
      queryClient.clear();
    }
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

/** useRegister: Maneja el proceso de registro de nuevos usuarios.
 * Acepta `{setError}` (el de react-hook-form) para marcar en el formulario los campos que el backend rechaza con un 422.
 */
export const useRegister = ({ setError }) => {
  return useBaseMutation({
    mutationFn: (data) => axiosClient.post('/register', data),
    setError,
    successMessage: 'Cuenta creada.',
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
