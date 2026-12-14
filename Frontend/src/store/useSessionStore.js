import { create } from 'zustand';
import { createJSONStorage, persist } from 'zustand/middleware';

const STORAGE_KEY = 'kudos_session';

// Comprobación segura del rol de usuario
export const selectHasRoleAdmin = (state) => {
  const role = state.user?.role;
  return role === 'admin' || Boolean(state.user?.is_admin);
};
// Selectores de estado del usuario para aplicar los filtros de rutas en routes > guards.
// La credencial es la cookie de sesión de la API (httpOnly): aquí solo se sabe que hay usuario. Si la sesión caduca,
// la API responde 401 y axiosClient limpia el usuario.
export const selectIsAuthenticated = (state) => Boolean(state.user);
export const selectIsVerified = (state) => Boolean(state.user?.email_verified_at || state.user?.is_verified);
export const selectIsAdmin = (state) => selectHasRoleAdmin(state);

// Hook personalizado para almacenar y gestionar la sesión del usuario: sus datos, no la credencial.
// Utiliza persistencia con localStorage para mantener la sesión incluso después de recargar la página.
// - create(): Función principal de zustand que inicia el store y devuelve el hook personalizado.
//- persist(): Middleware que intercepta los cambios de estado para guardarlos en el almacenamiento local y recuperarlos al cargar la aplicación.
export const useSessionStore = create(
  persist(
    (set) => ({ // Actualizar el estado. Los componentes dependientes de user se vuelven a renderizar si cambia.
      user: null,
      // Onboarding: el aviso dura lo que la sesión. Saltar o terminar lo apaga y no vuelve hasta el siguiente login.
      onboardingPending: false,
      setOnboardingPending: (value) => set({ onboardingPending: Boolean(value) }),
      setSession: ({ user }) => { // Iniciar sesión.
        set({ user: user ?? null });
      },
      // Fusiona campos sueltos en el usuario de la sesión; sin sesión no hace nada.
      patchUser: (partial) => set((state) => (state.user ? { user: { ...state.user, ...partial } } : {})),
      clearSession: () => { // Cerrar sesión.
        set({ user: null, onboardingPending: false });
      },
    }),
    { // Sesión persistente en localStorage con la clave 'kudos_session'.
      name: STORAGE_KEY,
      storage: createJSONStorage(() => localStorage),
      partialize: (state) => ({ user: state.user, onboardingPending: state.onboardingPending }),
      // La versión 0 guardaba el token Bearer, que la API ya no acepta del frontend: esas sesiones no tienen cookie,
      // así que se descartan en lugar de mostrar un usuario que caería en el primer 401.
      version: 1,
      migrate: (persisted, version) => (version < 1 ? { user: null, onboardingPending: false } : persisted),
    },
  ),
);
