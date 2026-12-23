import { useDocumentMeta } from '../../hooks/useDocumentMeta.js';
import { useCategories } from '../categories/useCategoryQueries.js';

/**
 * Hook de `/descubrir`: las categorías que tienen cola de descubrimiento.
 *
 * @returns {object} `{ state }`, con `categories`, `isLoading`, `isError` e `isEmpty`.
 */
export const useDiscoverPage = () => {
  const { data, isLoading, isError } = useCategories();
  const categories = data ?? [];

  // Es una página de sesión, sin nada que indexar.
  useDocumentMeta({ title: 'Descubrir · Kudos', robots: 'noindex' });

  return {
    state: {
      categories,
      isLoading,
      isError: isError && categories.length === 0,
      isEmpty: !isLoading && !isError && categories.length === 0,
    },
  };
};
