import React from 'react';
import { Link, useLocation } from 'react-router-dom';
import { CircleUser, Compass, House, Trophy } from 'lucide-react';
import BottomNavSearch from './BottomNavSearch.jsx';
import MyKudosSheet from './MyKudosSheet.jsx';
import { BOTTOM_NAV_ITEM } from './headerStyles.js';
import { buildAuthLinkState } from '../../lib/authRedirect.js';
import { getActiveSection } from '../../lib/navigation.js';
import { selectIsAuthenticated, useSessionStore } from '../../store/useSessionStore.js';

// Barra de navegación fija del móvil: lo habitual, a un toque. Su alto es `--mobile-nav-space` (index.css), el hueco que
// dejan para ella la página, los avisos y el botón «Volver arriba».
const BottomNav = () => {
  const location = useLocation();
  const isAuthenticated = useSessionStore(selectIsAuthenticated);
  const active = getActiveSection(location.pathname);

  const renderLink = (section, to, label, Icon, state) => {
    // `page` solo si el enlace es la página abierta; en una página de dentro de la sección, `true`.
    const current = location.pathname === to ? 'page' : 'true';
    return (
      <li>
        <Link to={to} state={state} aria-current={active === section ? current : undefined} className={BOTTOM_NAV_ITEM}>
          <Icon size={20} aria-hidden="true" />
          {label}
        </Link>
      </li>
    );
  };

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
        {renderLink('ranking', '/ranking', 'Ranking', Trophy)}
        {isAuthenticated
          ? <li><MyKudosSheet isActive={active === 'my-kudos'} /></li>
          : renderLink('my-kudos', '/login', 'Mi Kudos', CircleUser, buildAuthLinkState(location))}
      </ul>
    </nav>
  );
};

export default BottomNav;
