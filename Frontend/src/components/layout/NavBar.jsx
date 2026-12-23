import { NavLink } from 'react-router-dom';
import { twMerge } from '../../lib/twMerge.js';
import { selectIsAuthenticated, useSessionStore } from '../../store/useSessionStore.js';
import { FOCUS_RING } from '../ui/styles.js';
import { NAV_ACTIVE } from './headerStyles.js';

const ITEMS = [
  { name: 'Categorías', path: '/' },
  { name: 'Ranking', path: '/ranking' },
  { name: 'Almas gemelas', path: '/almas-gemelas', requiresSession: true, className: 'hidden lg:block' },
];

// Navegación de escritorio. Lo personal va en «Mi Kudos» (`UserMenu`), salvo «Almas gemelas», que también se muestra
// aquí para que se descubra: desde `lg`, porque con menos ancho dejaría sin sitio al buscador. En el móvil la sustituye
// `BottomNav`.
const NavBar = () => {
  const isAuthenticated = useSessionStore(selectIsAuthenticated);

  return (
    <nav aria-label="Principal" className="ml-2 hidden shrink-0 items-center gap-0.5 md:flex lg:ml-5">
      {ITEMS.filter((item) => !item.requiresSession || isAuthenticated).map((item) => (
        <NavLink
          key={item.path}
          to={item.path}
          className={({ isActive }) => twMerge(
            'rounded-sm px-2 py-2 text-small font-medium whitespace-nowrap lg:px-2.5',
            isActive ? NAV_ACTIVE : 'text-ink-muted hover:text-ink',
            FOCUS_RING,
            item.className,
          )}
        >
          {item.name}
        </NavLink>
      ))}
    </nav>
  );
};

export default NavBar;
