import { useMyKudosGroups } from '../../components/layout/useMyKudosGroups.js';
import { useProfile } from '../profile/useUserQueries.js';
import { getGroupTexts } from './onboardingSummary.js';
import { useChosenCategories } from './useChosenCategories.js';

/** Lo que enseña el resumen: las categorías elegidas (o todas, si no se ha elegido ninguna) y los grupos de «Mi Kudos». */
export const useOnboardingSummary = () => {
  const { categories } = useChosenCategories();
  const { data: profile } = useProfile();
  const texts = getGroupTexts(profile);

  return {
    categories,
    groups: useMyKudosGroups().map((group) => ({ ...group, text: texts[group.id] })),
  };
};
