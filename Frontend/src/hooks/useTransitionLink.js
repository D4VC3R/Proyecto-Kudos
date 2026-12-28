import { useState } from 'react';
import { useViewTransitionState } from 'react-router-dom';
import { useReducedMotion } from './useReducedMotion.js';

const isPlainClick = (event) => event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;

/**
 * Enlace que abre su página con una transición de vista, en la que su imagen viaja hasta la de esa página (ver
 * `useArrivalTransition`). Con `viewTransition`, la abre el router al cambiar de página; sin soporte navega sin ella, y
 * con movimiento reducido no se pide.
 *
 * `linkProps` va al `<Link>` e `imageStyle`, a la imagen, si la tiene. El nombre solo lo lleva la imagen pulsada y
 * mientras dura la transición: dos elementos con el mismo nombre la anulan, y lo mismo puede salir dos veces en la página.
 *
 * @param {string} to
 * @param {() => void} onOpen Guarda lo que ya se sabe de esa página para que arranque con ello.
 */
export const useTransitionLink = (to, onOpen) => {
  const reduceMotion = useReducedMotion();
  const [opening, setOpening] = useState(false);
  const isTransitioning = useViewTransitionState(to);

  const onClick = (event) => {
    onOpen();
    if (isPlainClick(event)) setOpening(true);
  };

  return {
    linkProps: { to, viewTransition: !reduceMotion, onClick },
    imageStyle: opening && isTransitioning ? { viewTransitionName: 'poster' } : undefined,
  };
};
