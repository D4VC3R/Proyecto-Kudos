import { useEffect, useRef } from 'react';
import { recoverFocus } from '../lib/focus.js';

/**
 * Lista paginada de la que se quitan elementos: mantiene una página que exista y no pierde el foco cuando desaparece el
 * botón pulsado.
 *
 * @param {object} params
 * @param {object | undefined} params.response Respuesta de la API, con `data` y `meta`.
 * @param {boolean} params.isPlaceholderData Si `response` es aún la de la página anterior.
 * @returns {object} `contentRef` para el contenedor (con `tabIndex={-1}`), `markRemoved({id})`, que se llama al quitar un
 * elemento, e `isPageGone`: la página ha dejado de existir y se está cargando la última. No es que no haya ninguno.
 */
export const useRemovableList = ({ response, isPlaceholderData, page, setPage }) => {
  const contentRef = useRef(null);
  const removedIdRef = useRef(null);
  const lastPage = response?.meta.last_page;

  // Al quitar el único elemento de la última página, esa página deja de existir.
  useEffect(() => {
    if (!isPlaceholderData && lastPage && page > lastPage) setPage(lastPage);
  }, [isPlaceholderData, lastPage, page, setPage]);

  useEffect(() => {
    if (!removedIdRef.current || response?.data.some(({ id }) => id === removedIdRef.current)) return;
    removedIdRef.current = null;
    recoverFocus(contentRef.current);
  }, [response]);

  return {
    contentRef,
    isPageGone: response?.data.length === 0 && response.meta.total > 0,
    markRemoved: ({ id }) => { removedIdRef.current = id; },
  };
};
