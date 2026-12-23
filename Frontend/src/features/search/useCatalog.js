import { useQuery } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { useBaseMutation } from '../../hooks/useBaseMutation.js';
import { CATEGORIES_KEYS } from '../categories/useCategoryQueries.js';
import { ITEM_KEYS } from '../items/useItemQueries.js';

const CATALOG_KEYS = {
  all: ['catalog'],
  search: (category, q) => ['catalog', 'search', category, q],
};

// Búsqueda en la fuente externa (GET /catalog/search). Solo se lanza a mano (enabled) y no se
// reintenta: el backend limita a 10 por minuto.
export const useCatalogSearch = ({ category, q } = {}, options = {}) => useQuery({
  queryKey: CATALOG_KEYS.search(category, q),
  queryFn: () => axiosClient.get('/catalog/search', { params: { category, q } }),
  select: (response) => response?.data ?? [],
  enabled: !!category && !!q,
  staleTime: 1000 * 60 * 10,
  retry: false,
  ...options,
});

// Importa un título de la fuente externa (POST /catalog/import). 201: título nuevo; 200: ya estaba en Kudos.
export const useImportCatalogItem = () => {
  return useBaseMutation({
    mutationFn: ({ category, externalId }) => axiosClient.post('/catalog/import', { category, external_id: externalId }),
    invalidateKeys: [ITEM_KEYS.all, CATALOG_KEYS.all, CATEGORIES_KEYS.all],
    successMessage: (response) => response?.message,
  });
};
