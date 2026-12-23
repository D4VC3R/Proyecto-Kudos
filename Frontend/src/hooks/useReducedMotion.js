import { useMediaQuery } from './useMediaQuery.js';

const QUERY = '(prefers-reduced-motion: reduce)';

/** Lo mismo que `useReducedMotion`, para consultarlo una vez desde un manejador de eventos. */
export const prefersReducedMotion = () => !!window.matchMedia?.(QUERY).matches;

/**
 * Si el sistema pide movimiento reducido. Sigue los cambios de la preferencia sin recargar. Solo hace falta para lo que
 * se anima por JS o depende de que una animación CSS termine: las animaciones CSS lo deciden con las variantes
 * `motion-safe:` y `motion-reduce:` de cada componente.
 */
export const useReducedMotion = () => useMediaQuery(QUERY);
