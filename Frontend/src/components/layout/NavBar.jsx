import { Link, useLocation } from 'react-router-dom';
import clsx from 'clsx';
import { selectIsAuthenticated, useSessionStore } from '../../store/useSessionStore.js';
import { FOCUS_RING } from '../ui/styles.js';
import UnreadMessages from './UnreadMessages.jsx';
import { NAV_ACTIVE } from './headerStyles.js';
import { getSectionCurrent, socialTabs } from './navigation.js';

const ITEMS = [
  { section: 'home', label: 'Categorías', to: '/' },
  { section: 'discover', label: 'Descubrir', to: '/descubrir' },
  { section: 'ranking', label: 'Ranking', to: '/ranking' },
  { section: 'social', label: 'Gente', to: socialTabs[0].to },
];

// Navegación de escritorio; en el móvil la sustituye `BottomNav`. «Descubrir» y «Gente» también salen sin sesión: su
// guarda lleva a entrar y después a la página.
const NavBar = () => {
  const { pathname } = useLocation();
  const isAuthenticated = useSessionStore(selectIsAuthenticated);

  return (
    <nav aria-label="Principal" className="ml-2 hidden shrink-0 items-center gap-0.5 md:flex lg:ml-5">
      {ITEMS.map((item) => {
        const current = getSectionCurrent(pathname, item);
        return (
          <Link
            key={item.section}
            to={item.to}
            aria-current={current}
            className={clsx(
              'rounded-sm px-2 py-2 text-small font-medium whitespace-nowrap lg:px-2.5',
              current ? NAV_ACTIVE : 'text-ink-muted hover:text-ink',
              FOCUS_RING,
            )}
          >
            {item.label}
            {item.section === 'social' && isAuthenticated && <UnreadMessages />}
          </Link>
        );
      })}
    </nav>
  );
};

export default NavBar;
