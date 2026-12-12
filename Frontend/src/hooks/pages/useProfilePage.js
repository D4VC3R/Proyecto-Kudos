import { useNavigate, useParams } from 'react-router-dom';
import { useProfile } from '../users/useUserQueries';
import { profileTabs } from '../../lib/constants';
import { getProfileTabPath, resolveProfileTab } from '../../lib/profileTabs';

const PROFILE_TAB_IDS = profileTabs.map((t) => t.id);

/**
 * Hook de la página de perfil: la pestaña activa sale de la URL (`/profile/:tab?`), así que recargar
 * o compartir el enlace conserva la pestaña.
 *
 * @returns {object} `state` (pestañas, pestaña activa, redirección si la URL no es válida y perfil) y `actions`.
 */
export const useProfilePage = () => {
  const { tab } = useParams();
  const navigate = useNavigate();
  const activeTab = resolveProfileTab(tab, PROFILE_TAB_IDS);
  const { data: profile, isLoading, isError } = useProfile();

  // Es un push para que "atrás" vuelva a la pestaña anterior. Sin volver arriba: es la misma página.
  const changeTab = (tabId) => navigate(getProfileTabPath(tabId), { state: { preventScrollReset: true } });

  return {
    state: {
      tabs: profileTabs,
      activeTab,
      redirectTo: activeTab ? null : '/profile',
      profile,
      isLoading,
      isError,
    },
    actions: { changeTab },
  };
};
