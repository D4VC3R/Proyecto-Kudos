import { useRef } from 'react';
import { useSearchParams } from 'react-router-dom';
import { useCategories } from './useCategoryQueries.js';

const CATEGORY_PARAM = 'category';

/**
 * Filtro por categoría de un listado, que vive en la URL (`?category=series`). Se pinta con `CategoryFilter`.
 *
 * @param {object} [params]
 * @param {() => void} [params.onChange] Al cambiarlo o quitarlo, por ejemplo para volver a la primera página.
 * @returns {object} La `category` elegida o `null`, `isReady` (si ya se sabe cuál es), `change(slug)`, `clear()` y, para el
 * desplegable, `options` y `selectRef`.
 */
export const useCategoryFilter = ({ onChange } = {}) => {
  const [searchParams, setSearchParams] = useSearchParams();
  const selectRef = useRef(null);

  // La API responde 422 a una categoría que no existe: el slug de la URL se comprueba antes con la lista cacheada.
  const { data: categories = [], isLoading } = useCategories();
  const categorySlug = searchParams.get(CATEGORY_PARAM);

  // `replace`: cambiar de filtro no llena el historial.
  const change = (slug) => {
    onChange?.();
    setSearchParams((previous) => {
      const next = new URLSearchParams(previous);
      if (slug) next.set(CATEGORY_PARAM, slug);
      else next.delete(CATEGORY_PARAM);
      return next;
    }, { replace: true, preventScrollReset: true });
  };

  return {
    category: categories.find(({ slug }) => slug === categorySlug) ?? null,
    isReady: !categorySlug || !isLoading,
    options: categories.map(({ slug, name }) => ({ value: slug, label: name })),
    selectRef,
    change,
    clear: () => {
      change(null);
      // El botón pulsado desaparece con el filtro: sin esto, el foco se perdería.
      selectRef.current?.focus();
    },
  };
};
