import { useEffect } from 'react';

/**
 * Deja en `--visual-height` el alto que se ve de la ventana, que es lo que encoge al abrirse el teclado del móvil, y
 * mantiene a la vista el campo en el que se escribe.
 *
 * @param {React.RefObject<HTMLElement>} fieldRef
 */
export const useVisualHeight = (fieldRef) => {
  useEffect(() => {
    const viewport = window.visualViewport;
    if (!viewport) return undefined;

    const root = document.documentElement;
    let height = null;
    const update = () => {
      // Con `scale`, ampliar la página con los dedos no cuenta como abrir el teclado.
      const next = Math.round(viewport.height * viewport.scale);
      if (next === height) return;
      height = next;
      root.style.setProperty('--visual-height', `${height}px`);
      if (document.activeElement === fieldRef.current) fieldRef.current?.scrollIntoView({ block: 'nearest' });
    };

    update();
    viewport.addEventListener('resize', update);
    return () => {
      viewport.removeEventListener('resize', update);
      root.style.removeProperty('--visual-height');
    };
  }, [fieldRef]);
};
