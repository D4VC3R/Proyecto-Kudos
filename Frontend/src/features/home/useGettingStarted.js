import { useSessionStore } from '../../store/useSessionStore.js';
import { useImports } from '../imports/useImportQueries.js';
import { useWatchProviders } from '../items/useItemQueries.js';
import { useUpdateProfile } from '../profile/useUserMutations.js';
import { useProfile, useProfileDna } from '../profile/useUserQueries.js';
import { getGettingStartedPoints, usesPlatforms } from './home.js';

// «Completa tu Kudos»: qué le falta por hacer. Sin puntos mientras no se sabe todo, si está completa, si se ha cerrado o
// con el onboarding a medias: entonces «Lo tuyo» enlaza a él.
export const useGettingStarted = () => {
  const { data: profile } = useProfile();
  const isOnboardingPending = useSessionStore((s) => s.onboardingPending);
  const isOpen = !isOnboardingPending && profile?.getting_started_dismissed === false;
  const dna = useProfileDna();
  const imports = useImports({ enabled: isOpen });
  const providers = useWatchProviders({ enabled: isOpen && usesPlatforms(profile) });
  const { mutate: updateProfile, isPending: isDismissing } = useUpdateProfile({
    successMessage: 'Lista cerrada. Tienes «Cómo funciona» en «Mi Kudos».',
  });

  const isReady = isOpen && ![dna, imports, providers].some(({ isLoading }) => isLoading);
  const points = isReady
    ? getGettingStartedPoints({ profile, dna: dna.data, imports: imports.data, providers: providers.data })
    : [];

  // La lista desaparece con el botón pulsado: el foco pasa al contenido.
  const dismiss = () => updateProfile({ getting_started_dismissed: true }, {
    onSuccess: () => document.getElementById('contenido').focus({ preventScroll: true }),
  });

  return { points: points.some(({ isDone }) => !isDone) ? points : [], dismiss, isDismissing };
};
