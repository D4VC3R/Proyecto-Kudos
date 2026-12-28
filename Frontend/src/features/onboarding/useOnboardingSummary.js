import { useMyKudosGroups } from '../../components/layout/useMyKudosGroups.js';
import { useSessionStore } from '../../store/useSessionStore.js';
import { useCategories } from '../categories/useCategoryQueries.js';
import { getDnaText } from '../home/home.js';
import { useProfile, useProfileDna } from '../profile/useUserQueries.js';
import { getSummaryTexts } from './onboardingSummary.js';

/** Lo que enseña el resumen: las categorías elegidas y las páginas de «Mi Kudos», agrupadas como en su menú. */
export const useOnboardingSummary = () => {
  const interests = useSessionStore((s) => s.user?.interests) ?? [];
  const { data: categories = [] } = useCategories();
  const { data: profile } = useProfile();
  const { data: dna, isError: isDnaError } = useProfileDna();

  const texts = getSummaryTexts({ dnaText: getDnaText({ dna, isError: isDnaError }), profile });

  return {
    chosenCategories: categories.filter(({ slug }) => interests.includes(slug)),
    groups: useMyKudosGroups().map(({ title, items }) => ({
      title,
      items: items.filter(({ to }) => to in texts).map((item) => ({ ...item, text: texts[item.to] })),
    })),
  };
};
