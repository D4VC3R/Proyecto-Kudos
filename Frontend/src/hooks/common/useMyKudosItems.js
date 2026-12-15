import { Bookmark, ListPlus, ShieldPlus, User } from 'lucide-react';
import { profileTabs } from '../../lib/constants.js';
import { getProfileTabPath } from '../../lib/profileTabs.js';
import { selectIsAdmin, selectIsVerified, useSessionStore } from '../../store/useSessionStore.js';

const profileTabItem = (id) => {
  const { name, icon } = profileTabs.find((tab) => tab.id === id);
  return { name, icon, path: getProfileTabPath(id), requiresVerified: true };
};

const myKudosItems = [
  // `end`: las pestañas del perfil cuelgan de su ruta y tienen su propio enlace.
  { name: 'Perfil', path: '/profile', icon: User, end: true },
  { name: 'Wishlist', path: '/wishlist', icon: Bookmark, requiresVerified: true },
  { name: 'Mis listas', path: '/mis-listas', icon: ListPlus, requiresVerified: true },
  profileTabItem('votes'),
  profileTabItem('proposals'),
  { name: 'Administración', path: '/admin', icon: ShieldPlus, requiresAdmin: true },
];

/** Enlaces de «Mi Kudos» que puede ver el usuario con sesión: los de su actividad piden la cuenta verificada. */
export const useMyKudosItems = () => {
  const isAdmin = useSessionStore(selectIsAdmin);
  const isVerified = useSessionStore(selectIsVerified);

  return myKudosItems.filter((item) => (!item.requiresAdmin || isAdmin) && (!item.requiresVerified || isVerified));
};
