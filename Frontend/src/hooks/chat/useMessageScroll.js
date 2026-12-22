import { useEffect, useLayoutEffect, useRef, useState } from 'react';

// Margen para dar por hecho que se está leyendo el final.
const BOTTOM_MARGIN = 48;

const scrollToEnd = (list) => {
  list.scrollTop = list.scrollHeight;
};

/**
 * Scroll de los mensajes: sigue el final mientras se está en él y no salta si se está leyendo más arriba, ni al llegar
 * mensajes ni al cargar los anteriores. Lo hace a mano porque Safari no ancla el scroll.
 *
 * @param {object} params
 * @param {React.RefObject<HTMLElement>} params.listRef La zona con scroll.
 * @param {number} params.firstPosition Posición del primer mensaje cargado; baja al cargar anteriores.
 * @param {number} params.lastReceivedPosition Posición del último que ha escrito la otra persona.
 * @param {number} params.pendingCount Mensajes propios por enviar: al escribir uno, se baja al final.
 */
export const useMessageScroll = ({ listRef, firstPosition, lastReceivedPosition, pendingCount }) => {
  const contentRef = useRef(null);
  const isAtBottomRef = useRef(true);
  const heightRef = useRef(0);
  const previousRef = useRef({ firstPosition, lastReceivedPosition, pendingCount });
  const [hasNewBelow, setHasNewBelow] = useState(false);

  const handleScroll = () => {
    const { scrollHeight, scrollTop, clientHeight } = listRef.current;
    isAtBottomRef.current = scrollHeight - scrollTop - clientHeight <= BOTTOM_MARGIN;
    if (isAtBottomRef.current) setHasNewBelow(false);
  };

  useLayoutEffect(() => {
    const previous = previousRef.current;
    previousRef.current = { firstPosition, lastReceivedPosition, pendingCount };
    const list = listRef.current;

    if (firstPosition < previous.firstPosition) list.scrollTop += list.scrollHeight - heightRef.current;
    else if (pendingCount > previous.pendingCount) isAtBottomRef.current = true;
    else if (lastReceivedPosition > previous.lastReceivedPosition && !isAtBottomRef.current) setHasNewBelow(true);

    if (isAtBottomRef.current) scrollToEnd(list);
    heightRef.current = list.scrollHeight;
  }, [firstPosition, lastReceivedPosition, pendingCount, listRef]);

  // El teclado, girar el móvil o un texto que ocupa más también mueven el final.
  useEffect(() => {
    const list = listRef.current;
    const observer = new ResizeObserver(() => {
      if (isAtBottomRef.current) scrollToEnd(list);
      heightRef.current = list.scrollHeight;
    });
    observer.observe(list);
    observer.observe(contentRef.current);
    return () => observer.disconnect();
  }, [listRef]);

  return {
    hasNewBelow,
    handleScroll,
    scrollToEnd: () => {
      scrollToEnd(listRef.current);
      listRef.current.focus({ preventScroll: true });
    },
    refs: { contentRef },
  };
};
