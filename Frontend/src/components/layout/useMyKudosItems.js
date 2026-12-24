import { Bookmark, FileUp, Handshake, ListPlus, MessageCircle, Rss, ShieldPlus, Star, User, UsersRound } from 'lucide-react';
import { getProfileTabPath, profileTabs } from '../../features/profile/profileTabs.js';
import { selectIsAdmin, useSessionStore } from '../../store/useSessionStore.js';

const profileTabItem = (id) => {
  const { label, icon } = profileTabs.find((tab) => tab.id === id);
  return { name: label, icon, path: getProfileTabPath(id) };
};

const myKudosItems = [
  // `end`: las pestañas del perfil cuelgan de su ruta y tienen su propio enlace.
  { name: 'Perfil', path: '/profile', icon: User, end: true },
  { name: 'Tus kudos', path: '/tus-kudos', icon: Star },
  { name: 'Wishlist', path: '/wishlist', icon: Bookmark },
  { name: 'Mis listas', path: '/mis-listas', icon: ListPlus },
  profileTabItem('votes'),
  profileTabItem('proposals'),
  { name: 'Siguiendo', path: '/siguiendo', icon: Rss },
  { name: 'Almas gemelas', path: '/almas-gemelas', icon: UsersRound },
  { name: 'Conexiones', path: '/conexiones', icon: Handshake },
  { name: 'Mensajes', path: '/mensajes', icon: MessageCircle },
  profileTabItem('compare'),
  { name: 'Importar notas', path: '/importar', icon: FileUp },
  { name: 'Administración', path: '/admin', icon: ShieldPlus, requiresAdmin: true },
];

/** Enlaces de «Mi Kudos» que puede ver el usuario con sesión. */
export const useMyKudosItems = () => {
  const isAdmin = useSessionStore(selectIsAdmin);

  return myKudosItems.filter((item) => !item.requiresAdmin || isAdmin);
};
