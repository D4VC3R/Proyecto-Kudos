import { useUnreadMessages } from '../chat/useUnreadMessages.js';
import { useProfile, useProfileDna } from '../profile/useUserQueries.js';
import { useSoulmates } from '../soulmates/useSoulmateQueries.js';
import { useSessionStore } from '../../store/useSessionStore.js';
import { getDnaText, getSoulmatesText, getUnreadText } from './home.js';

// «Lo tuyo» de la portada. Cada texto sale de su propia petición, así que ninguno espera a los demás ni a la portada.
export const useHomeYours = () => {
  const dna = useProfileDna();
  const profile = useProfile();
  const isActivated = profile.data?.soulmates_enabled;
  const soulmates = useSoulmates({ page: 1 }, { enabled: Boolean(isActivated) });
  const { data: unreadCount } = useUnreadMessages();
  const isOnboardingPending = useSessionStore((s) => s.onboardingPending);

  return {
    dnaText: getDnaText({ dna: dna.data, isError: dna.isError }),
    soulmatesText: getSoulmatesText({
      isActivated,
      meta: soulmates.data?.meta,
      isError: profile.isError || soulmates.isError,
    }),
    unreadText: getUnreadText(unreadCount),
    // Mientras se ve «Completa tu Kudos», a cada paso se vuelve desde ella.
    canResumeOnboarding: isOnboardingPending && (profile.isError || Boolean(profile.data?.getting_started_dismissed)),
  };
};
