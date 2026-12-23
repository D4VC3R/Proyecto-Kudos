import axiosClient from '../../core/axiosClient.js';
import { useBaseMutation } from '../../hooks/useBaseMutation';
import { ITEM_KEYS } from '../items/useItemQueries';
import { CATALOG_KEYS } from './useCatalogQueries';
import { CATEGORIES_KEYS } from '../categories/useCategoryQueries';

// Importa un título de la fuente externa (POST /catalog/import). 201: título nuevo; 200: ya estaba en Kudos.
export const useImportCatalogItem = () => {
  return useBaseMutation({
    mutationFn: ({ category, externalId }) => axiosClient.post('/catalog/import', { category, external_id: externalId }),
    invalidateKeys: [ITEM_KEYS.all, CATALOG_KEYS.all, CATEGORIES_KEYS.all],
    successMessage: (response) => response?.message,
  });
};
