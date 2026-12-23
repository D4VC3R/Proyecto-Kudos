import { useEffect, useRef } from 'react';
import { isSearchShortcut, isTextField } from '../../../lib/shortcuts.js';

/**
 * Ctrl+K / ⌘K abre el buscador. Lo usan el de la cabecera y el de la barra inferior, los dos montados siempre: solo
 * responde el que se ve (el otro está en `display: none` según el ancho). No hace nada mientras se escribe en un campo
 * ni con un modal abierto, que deja inerte la página.
 *
 * @param {React.RefObject<HTMLElement>} elementRef El elemento que dice si este buscador está a la vista.
 * @param {() => void} onShortcut Abre o enfoca el buscador.
 */
export const useSearchShortcut = (elementRef, onShortcut) => {
  const callbackRef = useRef(onShortcut);
  useEffect(() => { callbackRef.current = onShortcut; });

  useEffect(() => {
    const handleKeyDown = (event) => {
      if (!isSearchShortcut(event) || isTextField(document.activeElement)) return;
      if (!elementRef.current?.getClientRects().length || document.querySelector('dialog[open]')) return;
      event.preventDefault(); // en el navegador, el atajo lleva a la barra de direcciones
      callbackRef.current();
    };
    document.addEventListener('keydown', handleKeyDown);
    return () => document.removeEventListener('keydown', handleKeyDown);
  }, [elementRef]);
};
