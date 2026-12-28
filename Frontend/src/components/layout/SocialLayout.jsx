import { Outlet, useLocation, useMatch } from 'react-router-dom';
import Tabs from '../ui/Tabs.jsx';
import UnreadMessages from './UnreadMessages.jsx';
import { getActiveSocialTab, socialTabs } from './navigation.js';

const items = socialTabs.map((tab) => (tab.id === 'messages' ? { ...tab, badge: <UnreadMessages /> } : tab));

// Pestañas comunes de las páginas de «Social».
const SocialLayout = () => {
  const { pathname } = useLocation();
  const isConversation = useMatch('/mensajes/:partnerId');

  return (
    <div className="flex w-full flex-col gap-6">
      <Tabs
        items={items}
        activeId={getActiveSocialTab(pathname)?.id}
        label="Social"
        // En el móvil, una conversación ocupa toda la ventana.
        className={isConversation ? 'max-md:hidden' : undefined}
      />
      <Outlet />
    </div>
  );
};

export default SocialLayout;
