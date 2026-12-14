import {Navigate, Outlet, useLocation} from 'react-router-dom';
import {selectIsVerified, useSessionStore} from '../../store/useSessionStore';

/**
 * Componente de guardia que protege las rutas que requieren que el usuario esté verificado.
 * Si no lo está, se le lleva a "/verify-email", donde puede pedir que le reenviemos el enlace.
 * No mira el ban: el login rechaza a los baneados y banear cierra sus sesiones, así que una sesión baneada no llega aquí.
 * */
const RequireVerified = () => {
  const isVerified = useSessionStore(selectIsVerified);
  const location = useLocation();

  return isVerified ? <Outlet/> : <Navigate replace to="/verify-email" state={{ from: location }}/>;
};

export default RequireVerified;
