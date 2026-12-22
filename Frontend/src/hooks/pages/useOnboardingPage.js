import { useEffect, useMemo, useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { useCategories } from '../categories/useCategoryQueries.js';
import { useImports } from '../imports/useImportQueries.js';
import { useOnboardingItems } from '../onboarding/useOnboardingQueries.js';
import { useUpdateInterests } from '../users/useUserMutations.js';
import { useRatingInput } from '../votes/useRatingInput.js';
import { useCreateVote } from '../votes/useVoteMutations.js';
import { useSessionStore } from '../../store/useSessionStore.js';
import { getReturnPath } from '../../lib/authRedirect.js';
import { buildComparisonPath, getComparisonCode } from '../../lib/comparison.js';
import { hasEnoughImported } from '../../lib/imports.js';
import { ONBOARDING_STEPS } from '../../lib/onboarding.js';

const NO_ITEMS = [];

/**
 * Lógica de la página de onboarding: paso 1, elegir intereses (categorías); paso 2, speed-rating de
 * los ítems populares de esas categorías con el dial de la votación.
 *
 * - Terminar lleva a la portada o, si se viene de un enlace de comparación, a la comparación; saltar, a la página de
 *   origen del login. En ambos casos el aviso se apaga hasta el siguiente login (onboardingPending, en el store de sesión).
 * - Con bastantes valoraciones importadas de otro servicio, el paso 1 es el último.
 * - "No lo conozco" no envía nada: solo pasa al siguiente.
 *
 * @returns {{state: object, actions: object}}
 */
export const useOnboardingPage = () => {
  const navigate = useNavigate();
  const location = useLocation();
  const setOnboardingPending = useSessionStore((s) => s.setOnboardingPending);

  const comparisonCode = getComparisonCode(location.state?.from);
  const finishPath = comparisonCode ? buildComparisonPath(comparisonCode) : '/';

  const [step, setStep] = useState(ONBOARDING_STEPS.INTERESTS);
  const [selected, setSelected] = useState(() => {
    const interests = useSessionStore.getState().user?.interests;
    return Array.isArray(interests) ? interests : [];
  });
  const [index, setIndex] = useState(0);
  const ratingInput = useRatingInput();

  const { data: categories = NO_ITEMS, isLoading: isLoadingCategories } = useCategories();
  // Los slugs en el orden de las categorías; así se descartan los que ya no existen o están inactivos.
  const selectedSlugs = useMemo(
    () => categories.filter((category) => selected.includes(category.slug)).map((category) => category.slug),
    [categories, selected],
  );

  const { data: imports = NO_ITEMS } = useImports();
  const canSkipRating = hasEnoughImported(imports);

  const { mutate: saveInterests, isPending: isSavingInterests } = useUpdateInterests();
  const { mutate: submitVote } = useCreateVote({ showSuccessToast: false });
  const {
    data: items = NO_ITEMS,
    isLoading: isLoadingItems,
    isError: isItemsError,
    isSuccess: isItemsSuccess,
  } = useOnboardingItems(selectedSlugs, comparisonCode, step === ONBOARDING_STEPS.RATING);

  const leave = (path) => {
    setOnboardingPending(false);
    navigate(path, { replace: true });
  };

  const toggleCategory = (slug) => {
    setSelected((prev) => (prev.includes(slug) ? prev.filter((s) => s !== slug) : [...prev, slug]));
  };

  const submitInterests = () => {
    if (selectedSlugs.length === 0) return;
    saveInterests(selectedSlugs, {
      onSuccess: () => {
        if (canSkipRating) {
          leave(finishPath);
          return;
        }
        setIndex(0);
        setStep(ONBOARDING_STEPS.RATING);
      },
    });
  };

  const item = items[index] ?? null;

  // "No lo conozco": no envía nada.
  const skipItem = () => {
    ratingInput.change(null);
    setIndex((prev) => prev + 1);
  };

  // Valora y pasa al siguiente sin esperar la respuesta.
  const confirmRating = () => {
    submitVote({ item_id: item.id, type: 'vote', rating: ratingInput.rating });
    skipItem();
    // Sin nota, el botón pulsado se desactiva y perdería el foco.
    ratingInput.dialRef.current.focus({ preventScroll: true });
  };

  const skipOnboarding = () => leave(getReturnPath(location.state?.from));
  const finish = () => leave(finishPath);

  // Tras el último ítem, valorado o no, se termina.
  useEffect(() => {
    if (step === ONBOARDING_STEPS.RATING && isItemsSuccess && items.length > 0 && index >= items.length) {
      setOnboardingPending(false);
      navigate(finishPath, { replace: true });
    }
  }, [step, isItemsSuccess, items.length, index, navigate, finishPath, setOnboardingPending]);

  return {
    state: {
      step,
      categories,
      selectedSlugs,
      isLoadingCategories,
      isSavingInterests,
      item,
      index,
      ratingInput,
      total: items.length,
      isLoadingItems,
      isItemsError,
      isEmpty: isItemsSuccess && items.length === 0,
      isComparing: comparisonCode !== null,
      canSkipRating,
      importLinkState: { from: location.state?.from },
    },
    actions: {
      toggleCategory,
      submitInterests,
      confirmRating,
      skipItem,
      skipOnboarding,
      finish,
    },
  };
};
