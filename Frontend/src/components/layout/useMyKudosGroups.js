import { Bookmark, CircleHelp, FileUp, ListPlus, ShieldPlus, Star, Trophy, User } from 'lucide-react';
import { getProfileTabPath, profileTabs } from '../../features/profile/profileTabs.js';
import { selectIsAdmin, useSessionStore } from '../../store/useSessionStore.js';
import { socialTabs } from './navigation.js';

const profileTabItem = (id) => {
  const { label, icon } = profileTabs.find((tab) => tab.id === id);
  return { label, icon, to: getProfileTabPath(id) };
};

const myKudosGroups = [
  {
    id: 'tastes',
    title: 'Mis gustos',
    items: [
      profileTabItem('dna'),
      profileTabItem('stats'),
      profileTabItem('votes'),
      { label: 'Wishlist', to: '/wishlist', icon: Bookmark },
      { label: 'Mis listas', to: '/mis-listas', icon: ListPlus },
    ],
  },
  { id: 'social', title: 'Social', items: socialTabs },
  {
    id: 'account',
    title: 'Cuenta',
    items: [
      // `end`: las pestañas del perfil cuelgan de su ruta y tienen su propio enlace.
      { label: 'Perfil', to: '/profile', icon: User, end: true },
      { label: 'Tus kudos', to: '/tus-kudos', icon: Star },
      { label: 'Ranking', to: '/ranking', icon: Trophy, mobileOnly: true },
      profileTabItem('proposals'),
      { label: 'Importar notas', to: '/importar', icon: FileUp },
      profileTabItem('settings'),
      { label: 'Cómo funciona', to: '/como-funciona', icon: CircleHelp },
      { label: 'Administración', to: '/admin', icon: ShieldPlus, requiresAdmin: true },
    ],
  },
];

/**
 * Enlaces de «Mi Kudos» que puede ver el usuario con sesión, por grupos con título.
 *
 * @param {{ isMobile?: boolean }} [options] En el móvil incluye los que en escritorio están en la cabecera.
 */
export const useMyKudosGroups = ({ isMobile = false } = {}) => {
  const isAdmin = useSessionStore(selectIsAdmin);

  return myKudosGroups.map(({ id, title, items }) => ({
    id,
    title,
    items: items.filter((item) => (!item.requiresAdmin || isAdmin) && (!item.mobileOnly || isMobile)),
  }));
};
