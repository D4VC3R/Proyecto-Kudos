import { Link, useLocation } from 'react-router-dom';
import { CircleUser, Compass, House, Users } from 'lucide-react';
import BottomNavSearch from './search/BottomNavSearch.jsx';
import MyKudosSheet from './MyKudosSheet.jsx';
import UnreadMessages from './UnreadMessages.jsx';
import { BOTTOM_NAV_ITEM } from './headerStyles.js';
import { buildAuthLinkState } from '../../lib/authRedirect.js';
import { getActiveSection, getSectionCurrent, socialTabs } from './navigation.js';
import { selectIsAuthenticated, useSessionStore } from '../../store/useSessionStore.js';

// Barra de navegación fija del móvil: lo habitual, a un toque. Su alto es `--mobile-nav-space` (styles/base.css), el hueco que
// dejan para ella la página, los avisos y el botón «Volver arriba».
const BottomNav = () => {
  const location = useLocation();
  const isAuthenticated = useSessionStore(selectIsAuthenticated);
  const active = getActiveSection(location.pathname);

  const renderLink = (section, to, label, Icon, { state, badge } = {}) => (
    <li>
      <Link
        to={to}
        state={state}
        aria-current={getSectionCurrent(location.pathname, { section, to })}
        className={`relative ${BOTTOM_NAV_ITEM}`}
      >
        <Icon size={20} aria-hidden="true" />
        {label}
        {badge}
      </Link>
    </li>
  );

  return (
    <nav
      data-bottom-nav
      aria-label="Principal"
      className="fixed inset-x-0 bottom-0 z-40 h-mobile-nav border-t border-line bg-canvas md:hidden"
    >
      <ul className="grid h-14 grid-cols-5">
        {renderLink('home', '/', 'Inicio', House)}
        {renderLink('discover', '/descubrir', 'Descubrir', Compass)}
        <li><BottomNavSearch isActive={active === 'search'} /></li>
        {renderLink('social', socialTabs[0].to, 'Social', Users, {
          badge: isAuthenticated && <UnreadMessages className="left-1/2 right-auto top-0.5 ml-1" />,
        })}
        {isAuthenticated
          ? <li><MyKudosSheet isActive={active === 'my-kudos' || active === 'ranking'} /></li>
          : renderLink('my-kudos', '/login', 'Mi Kudos', CircleUser, { state: buildAuthLinkState(location) })}
      </ul>
    </nav>
  );
};

export default BottomNav;
