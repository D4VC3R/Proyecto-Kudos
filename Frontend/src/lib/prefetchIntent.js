// Lo que tiene que durar la intención (el ratón posado, el foco o el dedo apoyado) antes de precargar. Menos, y se
// pedirían fichas de todo lo que cruza el ratón; más, y el clic llegaría antes que la precarga.
export const PREFETCH_INTENT_MS = 100;

/**
 * Manejadores de eventos que llaman a `prefetch` cuando hay intención de abrir un enlace:
 * - ratón encima (`pointerenter`) o foco durante `delay` ms;
 * - botón del ratón o lápiz pulsado (`pointerdown`): el clic llega enseguida, así que se precarga ya;
 * - dedo apoyado durante `delay` ms. Puede ser el principio de un desplazamiento: entonces el navegador manda
 *   `pointercancel` al empezar a mover la página y la precarga no llega a lanzarse.
 * Con el dedo, `pointerenter` llega junto a `pointerdown` y no indica nada, así que no cuenta.
 * Devuelve los manejadores (`handlers`, para pasarlos tal cual al elemento) y `cancel`, que descarta la espera.
 * `schedule` y `unschedule` permiten cambiar los temporizadores en los tests.
 */
export const createPrefetchIntent = (prefetch, {
  delay = PREFETCH_INTENT_MS,
  schedule = (callback, ms) => setTimeout(callback, ms),
  unschedule = (timer) => clearTimeout(timer),
} = {}) => {
  let timer = null;

  const cancel = () => {
    if (timer === null) return;
    unschedule(timer);
    timer = null;
  };
  const later = () => {
    cancel();
    timer = schedule(() => {
      timer = null;
      prefetch();
    }, delay);
  };
  const now = () => {
    cancel();
    prefetch();
  };

  const handlers = {
    onPointerEnter: (event) => {
      if (event.pointerType === 'mouse') later();
    },
    onPointerLeave: cancel,
    onPointerDown: (event) => {
      if (event.pointerType === 'touch') later();
      else now();
    },
    onPointerCancel: cancel,
    onFocus: later,
    onBlur: cancel,
  };
  return {handlers, cancel};
};
