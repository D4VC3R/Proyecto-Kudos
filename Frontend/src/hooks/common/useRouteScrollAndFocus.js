import {useEffect, useLayoutEffect, useRef} from 'react';
import {useLocation, useNavigationType} from 'react-router-dom';

// Posición de cada entrada del historial (`location.key`). Se guarda en la pestaña al salir del documento, para
// que siga sirviendo si se vuelve a él (desde otro sitio o tras recargar) y se navega atrás dentro de la SPA.
const STORAGE_KEY = 'kudos.scroll-positions';

const readPositions = () => {
  try {
    return JSON.parse(sessionStorage.getItem(STORAGE_KEY)) ?? {};
  } catch {
    return {};
  }
};

// `instant` por si algún día la página lleva `scroll-behavior: smooth`: el cambio de página no se anima.
const scrollToY = (top) => window.scrollTo({top, left: 0, behavior: 'instant'});

/**
 * Lleva el foco a `main` para que un lector de pantalla anuncie la página nueva y el Tab siga desde ella.
 * Si el foco ya está dentro (un `autoFocus` de la página o un control que sigue montado, como una pestaña que
 * cambia la URL), se respeta: moverlo sacaría al teclado de donde estaba. Con un diálogo modal abierto la página
 * está inerte y no se puede enfocar: al cerrarlo, el foco vuelve a la página.
 */
const focusMain = (main) => {
  if (!main) return;
  const active = document.activeElement;
  if (active !== main && main.contains(active)) return;
  if (document.querySelector('dialog:modal')) return;
  // Si ya estaba en `main`, enfocarlo de nuevo no hace nada ni se anuncia: se suelta antes.
  if (active === main) main.blur();
  main.focus({preventScroll: true});
};

/**
 * Scroll y foco al cambiar de página (cambia `pathname`), mientras no haya router de datos con `<ScrollRestoration>`:
 * - Al ir a otra página se vuelve arriba, salvo con `state.preventScrollReset` (el nombre de la opción del router
 *   de datos), que usan las pestañas que cambian la URL. Al volver atrás o adelante se restaura la posición que
 *   tenía esa entrada; si solo cambia la búsqueda (`?q=`), también, y si solo cambia el ancla, lo hace el navegador.
 * - El foco pasa a `main` (ver `focusMain`).
 * Corre en la misma pintura que la página nueva: dentro de la transición del póster, la captura de "después" ya
 * sale arriba.
 *
 * @param {React.RefObject<HTMLElement>} mainRef El `main` de la página, con `tabIndex={-1}`.
 */
export const useRouteScrollAndFocus = (mainRef) => {
  const location = useLocation();
  const navigationType = useNavigationType();
  const positionsRef = useRef(null);
  const keyRef = useRef(location.key);
  const previousRef = useRef(location);

  const positions = () => {
    positionsRef.current ??= readPositions();
    return positionsRef.current;
  };

  useEffect(() => {
    const {history} = window;
    // El navegador restaura el scroll al volver atrás antes de que React pinte la página: lo haría sobre la anterior.
    history.scrollRestoration = 'manual';

    const savePosition = () => {
      positions()[keyRef.current] = window.scrollY;
    };
    // Al salir del documento (recarga, otro sitio), esta entrada vuelve a restaurarla el navegador.
    const handlePageHide = () => {
      history.scrollRestoration = 'auto';
      try {
        sessionStorage.setItem(STORAGE_KEY, JSON.stringify(positions()));
      } catch {
        // Sin almacenamiento solo se pierden las posiciones al recargar.
      }
    };
    const handlePageShow = (event) => {
      if (event.persisted) history.scrollRestoration = 'manual';
    };

    window.addEventListener('scroll', savePosition, {passive: true});
    window.addEventListener('pagehide', handlePageHide);
    window.addEventListener('pageshow', handlePageShow);
    return () => {
      window.removeEventListener('scroll', savePosition);
      window.removeEventListener('pagehide', handlePageHide);
      window.removeEventListener('pageshow', handlePageShow);
      history.scrollRestoration = 'auto';
    };
  }, []);

  useLayoutEffect(() => {
    const previous = previousRef.current;
    previousRef.current = location;
    // Antes de mover el scroll: lo que se desplace a partir de aquí es de la entrada nueva.
    keyRef.current = location.key;
    // La primera pintura: el scroll (o el ancla) lo pone el navegador y el foco empieza en el documento.
    if (previous === location) return;

    const isNewPage = previous.pathname !== location.pathname;
    if (!isNewPage && previous.search === location.search) return;

    if (navigationType === 'POP') {
      const saved = positions()[location.key];
      if (saved !== undefined) scrollToY(saved);
      else if (isNewPage) scrollToY(0);
    } else if (isNewPage && !location.state?.preventScrollReset) {
      scrollToY(0);
    }

    if (isNewPage) focusMain(mainRef.current);
    // `positions` solo lee un ref y `mainRef` es estable.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [location, navigationType]);
};
