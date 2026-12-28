import { useRef } from 'react';
import { Navigate, Outlet, ScrollRestoration, useLocation } from 'react-router-dom';
import MainHeader from "../components/layout/MainHeader.jsx";
import BottomNav from "../components/layout/BottomNav.jsx";
import Footer from "../components/layout/Footer.jsx";
import ScrollToTopButton from "../components/ui/ScrollToTopButton.jsx";
import DailyRewardChecker from "../features/rewards/DailyRewardChecker.jsx";
import AddToListModal from "../features/lists/AddToListModal.jsx";
import useSessionSync from "../features/auth/useSessionSync.js";
import useImportCompletion from "../features/imports/useImportCompletion.js";
import { useRouteFocus } from "../hooks/useRouteFocus.js";
import { useSessionStore } from "../store/useSessionStore.js";

// Ancho del contenido según la página: la administración usa tablas anchas (panel), los textos largos se leen
// mejor con líneas cortas (lectura) y el resto va al ancho de la maqueta (contenido).
const pageWidthFor = (pathname) => {
  if (pathname === '/admin' || pathname.startsWith('/admin/')) return 'max-w-panel';
  if (['/como-funciona', '/privacidad', '/aviso-legal'].includes(pathname)) return 'max-w-reading';
  return 'max-w-content';
};

// Lo único que se puede ver con el código de recuperación del registro sin guardar.
const NEW_ACCOUNT_PATHS = ['/register', '/privacidad', '/aviso-legal'];

const App = () => {
  const { pathname } = useLocation();
  const newAccount = useSessionStore((state) => state.newAccount);
  const mainRef = useRef(null);
  useSessionSync();
  useImportCompletion();
  // Al cambiar de página, el foco va a `main`; el scroll (arriba, o donde estaba al volver atrás) lo pone
  // `<ScrollRestoration>`.
  useRouteFocus(mainRef);

  return (
    <div className="bg-canvas text-ink flex flex-col font-sans min-h-dvh pb-mobile-nav">
      {/* Primer elemento enfocable: con teclado, salta la cabecera y lleva al contenido de la página. */}
      <a
        href="#contenido"
        className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-60 focus:rounded-lg focus:bg-accent focus:px-4 focus:py-2 focus:font-bold focus:text-on-accent focus:outline-solid focus:outline-2 focus:outline-offset-2 focus:outline-accent"
      >
        Saltar al contenido
      </a>
      <MainHeader />
      <DailyRewardChecker />
      <AddToListModal />

      {/* «Descubrir» va de borde a borde: sus paneles llenan la ventana. */}
      <main
        ref={mainRef}
        id="contenido"
        tabIndex={-1}
        className={`mx-auto w-full grow scroll-mt-16 outline-hidden ${pathname === '/descubrir' ? '' : `px-4 py-8 md:px-6 ${pageWidthFor(pathname)}`}`}
      >
        {newAccount && !NEW_ACCOUNT_PATHS.includes(pathname)
          ? <Navigate replace to="/register" state={{ from: newAccount.from }} />
          : <Outlet />}
      </main>

      <Footer />
      <BottomNav />
      <ScrollToTopButton />
      <ScrollRestoration />
    </div>
  );
};

export default App;
