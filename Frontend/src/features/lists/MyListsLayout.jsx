import { Outlet, useMatch } from 'react-router-dom';
import { Heart, ListPlus } from 'lucide-react';
import Tabs from '../../components/ui/Tabs.jsx';
import { LIKED_LISTS_PATH } from './lists.js';

const TABS = [
  { id: 'own', label: 'Creadas por mí', to: '/mis-listas', icon: ListPlus },
  { id: 'liked', label: 'Me gustan', to: LIKED_LISTS_PATH, icon: Heart },
];

// Pestañas comunes de las páginas de «Mis listas».
const MyListsLayout = () => {
  const isLiked = useMatch(LIKED_LISTS_PATH);

  return (
    <div className="flex min-h-loading w-full flex-col gap-6">
      <Tabs items={TABS} activeId={isLiked ? 'liked' : 'own'} label="Mis listas" />
      <Outlet />
    </div>
  );
};

export default MyListsLayout;
