import { useMyKudosGroups } from '../../components/layout/useMyKudosGroups.js';
import { useSessionStore } from '../../store/useSessionStore.js';
import { useCategories } from '../categories/useCategoryQueries.js';
import { useProfile } from '../profile/useUserQueries.js';
import { getGroupTexts } from './onboardingSummary.js';

/** Lo que enseña el resumen: las categorías elegidas (o todas, si no se ha elegido ninguna) y los grupos de «Mi Kudos». */
export const useOnboardingSummary = () => {
  const interests = useSessionStore((s) => s.user?.interests) ?? [];
  const { data: categories = [] } = useCategories();
  const { data: profile } = useProfile();

  const chosen = categories.filter(({ slug }) => interests.includes(slug));
  const texts = getGroupTexts(profile);

  return {
    categories: chosen.length > 0 ? chosen : categories,
    groups: useMyKudosGroups().map((group) => ({ ...group, text: texts[group.title] })),
  };
};
