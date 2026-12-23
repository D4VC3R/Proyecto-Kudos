import { useQuery } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';

// Fuera de ['items'] y ['categories']: votar invalida esas claves (VOTE_INVALIDATE_KEYS) y la lista no debe
// recargarse a mitad del speed-rating (desaparecerían los ítems ya votados y se saltarían otros).
export const ONBOARDING_KEYS = {
  items: (slugs, comparisonCode) => ['onboarding', 'items', slugs.join(','), comparisonCode],
};

// Ítems populares de las categorías elegidas para el speed-rating. Con `comparisonCode`, primero los que ha valorado quien
// invita con ese enlace.
export const useOnboardingItems = (slugs, comparisonCode, enabled = true) => {
  return useQuery({
    queryKey: ONBOARDING_KEYS.items(slugs, comparisonCode),
    queryFn: () => axiosClient.get('/onboarding/items', {
      params: { categories: slugs.join(','), comparison_code: comparisonCode ?? undefined },
    }),
    select: (response) => response.data ?? [],
    enabled: enabled && slugs.length > 0,
    staleTime: Infinity,
    refetchOnWindowFocus: false,
  });
};
