import { useEffect, useRef } from 'react';

/**
 * Lista paginada de la que se quitan elementos: mantiene una página que exista y no pierde el foco cuando desaparece el
 * botón pulsado.
 *
 * @param {object} params
 * @param {object | undefined} params.response Respuesta de la API, con `data` y `meta`.
 * @param {boolean} params.isPlaceholderData Si `response` es aún la de la página anterior.
 * @returns {object} `contentRef` para el contenedor (con `tabIndex={-1}`), `recoverFocus()` y `markRemoved({id})`, que se
 * llama al quitar un elemento.
 */
export const useRemovableList = ({ response, isPlaceholderData, page, setPage }) => {
  const contentRef = useRef(null);
  const removedIdRef = useRef(null);
  const lastPage = response?.meta.last_page;

  // Al quitar el único elemento de la última página, esa página deja de existir.
  useEffect(() => {
    if (!isPlaceholderData && lastPage && page > lastPage) setPage(lastPage);
  }, [isPlaceholderData, lastPage, page, setPage]);

  // El foco pasa al contenido, salvo que el usuario ya lo haya llevado a otro sitio.
  const recoverFocus = () => {
    if (document.activeElement === document.body) contentRef.current?.focus({ preventScroll: true });
  };

  useEffect(() => {
    if (!removedIdRef.current || response?.data.some(({ id }) => id === removedIdRef.current)) return;
    removedIdRef.current = null;
    recoverFocus();
  }, [response]);

  return {
    contentRef,
    recoverFocus,
    markRemoved: ({ id }) => { removedIdRef.current = id; },
  };
};
