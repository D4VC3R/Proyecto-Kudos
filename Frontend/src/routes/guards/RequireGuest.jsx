import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { selectIsAuthenticated, useSessionStore } from '../../store/useSessionStore';
import { getReturnPath } from '../../lib/authRedirect.js';
import { ONBOARDING_PATH } from '../../features/onboarding/onboarding.js';

/**
 * Componente de guardia que protege las rutas que solo deben ser accesibles para usuarios no autenticados (invitados).
 * Si el usuario está autenticado, se redirige a la página de inicio o a la página desde la que intentó acceder.
 * Si tiene el onboarding pendiente, va primero a él.
 * Quien acaba de registrarse ya tiene sesión, pero sigue en el registro hasta que guarda su código de recuperación.
 * Útil para páginas como login o registro, donde no tiene sentido que un usuario autenticado acceda.
 * */
const RequireGuest = () => {
  const isAuthenticated = useSessionStore(selectIsAuthenticated);
  const onboardingPending = useSessionStore((state) => state.onboardingPending);
  const recoveryCode = useSessionStore((state) => state.recoveryCode);
  const location = useLocation();

  if (recoveryCode) return <Outlet />;

  if (isAuthenticated && onboardingPending) {
    return <Navigate replace to={ONBOARDING_PATH} state={{ from: location.state?.from }} />;
  }

  if (isAuthenticated) {
    // Lo devolvemos a la página de origen (ruta protegida o enlace de la cabecera); si no hay, a la portada.
    const destination = getReturnPath(location.state?.from);
    return <Navigate replace to={destination} />;
  }

  return <Outlet />;
};

export default RequireGuest;