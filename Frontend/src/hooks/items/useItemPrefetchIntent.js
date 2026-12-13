import {useEffect, useMemo} from 'react';
import {createPrefetchIntent} from '../../lib/prefetchIntent.js';
import {usePrefetchItem} from './useItemQueries.js';

/**
 * Manejadores para el enlace de una tarjeta: precargan la ficha y su imagen grande cuando hay intención de abrirla
 * (ratón posado, foco o pulsación; ver `createPrefetchIntent`). Desplazarse con el dedo no precarga nada.
 */
export const useItemPrefetchIntent = (item) => {
  const prefetchItem = usePrefetchItem();
  const intent = useMemo(() => createPrefetchIntent(() => prefetchItem(item)), [prefetchItem, item]);
  // Una intención pendiente no sobrevive a la tarjeta (al navegar, por ejemplo).
  useEffect(() => intent.cancel, [intent]);

  return intent.handlers;
};
