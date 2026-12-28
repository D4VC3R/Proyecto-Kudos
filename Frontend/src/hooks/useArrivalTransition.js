import { useState } from 'react';
import { useLocation, useNavigationType, useViewTransitionState } from 'react-router-dom';

/**
 * La otra mitad de `useTransitionLink`: lo que usa la página a la que se llega.
 *
 * - `arrivedWithTransition`: si el componente se ha montado durante la transición. No cambia después.
 * - `imageStyle`: el nombre que hace viajar hasta esta imagen la que se ha pulsado. Solo lo lleva mientras dura la
 *   transición con la que llegó: en la siguiente es la que se va, y habría dos con el mismo nombre. Al volver atrás no
 *   viaja nada, y sin nombre se funde con su página en vez de pasar por encima de la cabecera.
 */
export const useArrivalTransition = () => {
  const { pathname } = useLocation();
  const isTransitioning = useViewTransitionState(pathname);
  const [arrivedWithTransition] = useState(isTransitioning);
  const isGoingBack = useNavigationType() === 'POP';
  const [arriving, setArriving] = useState(isTransitioning && !isGoingBack);
  if (arriving && !isTransitioning) setArriving(false);

  return { arrivedWithTransition, imageStyle: arriving ? { viewTransitionName: 'poster' } : undefined };
};
