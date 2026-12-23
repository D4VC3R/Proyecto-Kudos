import {useLayoutEffect, useRef} from 'react';
import {useLocation} from 'react-router-dom';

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
 * Foco al cambiar de página (cambia `pathname`): pasa a `main` (ver `focusMain`). El scroll lo lleva
 * `<ScrollRestoration>` (en `App.jsx`), que, como esto, actúa en la misma pintura que la página nueva. Si solo cambia
 * la búsqueda o el ancla ("Saltar al contenido"), el foco no se toca. En la primera pintura empieza en el documento.
 *
 * @param {React.RefObject<HTMLElement>} mainRef El `main` de la página, con `tabIndex={-1}`.
 */
export const useRouteFocus = (mainRef) => {
  const {pathname} = useLocation();
  const previousRef = useRef(pathname);

  useLayoutEffect(() => {
    if (previousRef.current === pathname) return;
    previousRef.current = pathname;
    focusMain(mainRef.current);
  }, [pathname, mainRef]);
};
