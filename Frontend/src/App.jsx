import { useRef } from 'react';
import { Outlet, ScrollRestoration, useLocation } from 'react-router-dom';
import MainHeader from "./components/layout/MainHeader.jsx";
import BottomNav from "./components/layout/BottomNav.jsx";
import Footer from "./components/layout/Footer.jsx";
import ScrollToTopButton from "./components/ui/ScrollToTopButton.jsx";
import DailyRewardChecker from "./components/ui/DailyRewardChecker.jsx";
import AddToListModal from "./components/lists/AddToListModal.jsx";
import useSessionSync from "./hooks/users/useSessionSync.js";
import useImportCompletion from "./hooks/imports/useImportCompletion.js";
import { useRouteFocus } from "./hooks/common/useRouteFocus.js";

// Ancho del contenido según la página: la administración usa tablas anchas (panel), los textos legales se leen
// mejor con líneas cortas (lectura) y el resto va al ancho de la maqueta (contenido).
const pageWidthFor = (pathname) => {
  if (pathname === '/admin' || pathname.startsWith('/admin/')) return 'max-w-panel';
  if (pathname === '/privacidad' || pathname === '/aviso-legal') return 'max-w-reading';
  return 'max-w-content';
};

/**
 * Estructura del proyecto, por si necesitas modificar algo:
 * - app: Contiene los proveedores de la aplicación.
 * - components: Componentes reutilizables, contienen poca o ninguna lógica.
 * - core: Configuración de Axios, React-Query y componente fallback para errores fatales.
 * - hooks: Hooks personalizados para manejar la lógica de negocio, queries, mutaciones y acciones. Separados por tipo (useX) y por página (useXPage).
 * - pages: Componentes de página, que representan las vistas principales de la aplicación.
 * - routes: Configuración de rutas (App es la ruta raíz y pinta la página en su <Outlet>) y componentes de guardia para proteger rutas según el estado del usuario.
 * - store: Zustand para manejar el estado global de la sesión del usuario.
 * */
const App = () => {
  const { pathname } = useLocation();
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

      <main ref={mainRef} id="contenido" tabIndex={-1} className={`mx-auto w-full grow scroll-mt-16 px-4 py-8 outline-hidden md:px-6 ${pageWidthFor(pathname)}`}>
        <Outlet />
      </main>

      <Footer />
      <BottomNav />
      <ScrollToTopButton />
      <ScrollRestoration />
    </div>
  );
};

export default App;
