import { useCategories } from '../categories/useCategoryQueries.js';
import { useSessionStore } from '../../store/useSessionStore.js';

/** Las categorías elegidas en los intereses, o todas si no se ha elegido ninguna. */
export const useChosenCategories = () => {
  const interests = useSessionStore((s) => s.user?.interests) ?? [];
  const { data: categories = [], isLoading } = useCategories();
  const chosen = categories.filter(({ slug }) => interests.includes(slug));

  return { categories: chosen.length > 0 ? chosen : categories, isLoading };
};
