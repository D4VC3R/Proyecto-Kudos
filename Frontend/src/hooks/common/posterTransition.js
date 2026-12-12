// Máximo que se espera a que la ficha pinte su póster antes de cerrar la transición. Con el ítem de la tarjeta como
// datos provisionales aparece en el primer render; el tope solo cuenta si la ficha no los tiene.
const POSTER_WAIT_MS = 800;
// Máximo que se espera a que la imagen del póster esté decodificada: más, y volvería a congelarse la pantalla.
const DECODE_WAIT_MS = 100;

/** Vacía el nombre de transición de los pósters de las tarjetas: dos elementos con el mismo nombre anulan la transición. */
const clearCardPosterNames = () => {
  document.querySelectorAll('[data-card-poster]').forEach((el) => {
    el.style.viewTransitionName = '';
  });
};

/** Resuelve cuando aparece un póster de ficha distinto de `previous`, o al pasar `timeout` ms si no llega. */
const waitForNewPoster = (previous, timeout) => new Promise((resolve) => {
  const isReady = () => {
    const poster = document.querySelector('[data-detail-poster]');
    return !!poster && poster !== previous;
  };
  if (isReady()) {
    resolve();
    return;
  }

  // `setTimeout` y no `requestAnimationFrame`: mientras dura la actualización de una transición no se pinta.
  let timer;
  const observer = new MutationObserver(() => {
    if (!isReady()) return;
    clearTimeout(timer);
    observer.disconnect();
    resolve();
  });
  observer.observe(document.body, { childList: true, subtree: true });
  timer = setTimeout(() => {
    observer.disconnect();
    resolve();
  }, timeout);
});

/**
 * Resuelve cuando la primera imagen del póster de la ficha (la miniatura de la tarjeta, ya descargada) está
 * decodificada, o al pasar `timeout` ms. Sin esto, con `decoding="async"` la captura de "después" podía tomarse con
 * el póster vacío.
 */
const waitForPosterImage = (timeout) => {
  const img = document.querySelector('[data-detail-poster] img');
  if (!img?.decode) return Promise.resolve();
  return Promise.race([
    img.decode().catch(() => {}), // una imagen rota no debe bloquear la navegación
    new Promise((resolve) => { setTimeout(resolve, timeout); }),
  ]);
};

/** La ficha se está montando dentro de una transición del póster (para no sumarle su animación de entrada). */
export const isPosterTransitionActive = () => document.documentElement.dataset.vt === 'screen';

/**
 * Clic en una tarjeta: el póster pulsado viaja hasta el de la ficha con una transición de vista. Solo el póster
 * pulsado lleva el nombre `poster`, y la ficha lo recibe como el mismo elemento. `BrowserRouter` aplaza la navegación
 * y `Link viewTransition` solo actúa con un router de datos, así que la transición se abre a mano. La actualización
 * espera a que la ficha pinte su póster y a que su imagen esté decodificada (cada cosa con un máximo) para que la
 * captura de "después" la incluya. Con otro botón o teclas modificadoras, sin soporte o con menos movimiento, el
 * enlace navega como siempre.
 */
export const startPosterTransition = (event, navigate, to) => {
  clearCardPosterNames();
  if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
  event.currentTarget.querySelector('[data-card-poster]')?.style.setProperty('view-transition-name', 'poster');
  const reduceMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
  if (!document.startViewTransition || reduceMotion) return; // el Link navega como siempre
  event.preventDefault();
  const previous = document.querySelector('[data-detail-poster]');
  previous?.style.setProperty('view-transition-name', 'none'); // desde Similares habría dos «poster»
  const root = document.documentElement;
  root.dataset.vt = 'screen';
  const transition = document.startViewTransition(async () => {
    navigate(to);
    await waitForNewPoster(previous, POSTER_WAIT_MS);
    await waitForPosterImage(DECODE_WAIT_MS);
    clearCardPosterNames();
  });
  transition.ready.catch(() => {});
  transition.finished.finally(() => { delete root.dataset.vt; });
};
