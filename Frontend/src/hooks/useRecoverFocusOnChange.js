import { useEffect, useRef } from 'react';
import { recoverFocus } from '../lib/focus.js';

/**
 * Lleva el foco al contenedor si se pierde al cambiar `value`, porque con el cambio desaparece el botón pulsado.
 *
 * @param {import('react').RefObject<HTMLElement>} ref El contenedor, con `tabIndex={-1}`.
 * @param {unknown} value Con null o undefined aún no se sabe: pasar de ahí al primer valor no cuenta como cambio.
 */
export const useRecoverFocusOnChange = (ref, value) => {
  const previousRef = useRef(value);

  useEffect(() => {
    if (previousRef.current != null && previousRef.current !== value) recoverFocus(ref.current);
    previousRef.current = value;
  }, [ref, value]);
};
