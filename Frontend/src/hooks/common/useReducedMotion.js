import { useSyncExternalStore } from 'react';

const QUERY = '(prefers-reduced-motion: reduce)';

const subscribe = (onChange) => {
  const media = window.matchMedia?.(QUERY);
  media?.addEventListener('change', onChange);
  return () => media?.removeEventListener('change', onChange);
};

const getSnapshot = () => !!window.matchMedia?.(QUERY).matches;

/**
 * Si el sistema pide movimiento reducido. Sigue los cambios de la preferencia sin recargar. Solo hace falta para lo que
 * se anima por JS o depende de que una animación CSS termine: las animaciones CSS ya las frena la regla de `index.css`.
 */
export const useReducedMotion = () => useSyncExternalStore(subscribe, getSnapshot, () => false);
