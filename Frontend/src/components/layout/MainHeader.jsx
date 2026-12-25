import { useRef } from 'react';
import { Link } from 'react-router-dom';
import NavBar from './NavBar.jsx';
import HeaderLogin from './HeaderLogin.jsx';
import GlobalSearch from './search/GlobalSearch.jsx';
import NotificationBell from './NotificationBell.jsx';
import ThemeToggle from './theme/ThemeToggle.jsx';
import UserMenu from './UserMenu.jsx';
import LogoMark from './LogoMark.jsx';
import { FOCUS_RING } from '../ui/styles.js';
import { useSearchShortcut } from './search/useSearchShortcut.js';
import { useSessionStore, selectIsAuthenticated } from '../../store/useSessionStore.js';

const MainHeader = () => {
  const isAuthenticated = useSessionStore(selectIsAuthenticated);

  const searchInputRef = useRef(null);
  useSearchShortcut(searchInputRef, () => searchInputRef.current.focus());

  return (
    <header data-site-header className="sticky top-0 z-50 w-full border-b border-line bg-canvas">
      <div className="mx-auto flex h-16 w-full max-w-content items-center gap-1 px-4 md:gap-1.5 md:px-6">
        <Link
          to="/"
          aria-label="Kudos, ir a la portada"
          className={`inline-flex shrink-0 items-center gap-2 rounded-sm px-0.5 py-1 font-display text-xl font-semibold tracking-tight text-ink md:text-2xl ${FOCUS_RING}`}
        >
          <LogoMark />
          {/* En una tableta, el nombre y el botón del tema (que también está en el pie) dejarían sin sitio al buscador. */}
          <span className="md:max-lg:hidden">Kudos</span>
        </Link>
        <NavBar />
        <div className="flex-1" />
        {/* `min-w-0`: en una tableta cede ancho para que quepan la navegación y los controles. */}
        <div className="hidden min-w-0 md:block md:w-56 xl:w-72">
          <GlobalSearch inputRef={searchInputRef} />
        </div>
        <ThemeToggle className="hidden shrink-0 lg:inline-grid" />
        {isAuthenticated ? (
          <>
            <NotificationBell />
            <UserMenu />
          </>
        ) : (
          <HeaderLogin />
        )}
      </div>
    </header>
  );
};

export default MainHeader;
