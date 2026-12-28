import { useState } from 'react';
import { useCategories } from '../categories/useCategoryQueries.js';
import { useRatingInput } from '../votes/useRatingInput.js';
import { useCreateVote } from '../votes/useVoteMutations.js';
import { useSessionStore } from '../../store/useSessionStore.js';
import { useOnboardingItems } from './useOnboardingQueries.js';

/**
 * Lógica de la votación rápida: los ítems populares de las categorías elegidas (o de todas, si no se ha elegido
 * ninguna), con el dial de la votación. Tras el último se pasa al siguiente paso.
 */
export const useOnboardingRating = ({ comparisonCode, onNext }) => {
  const [index, setIndex] = useState(0);
  const ratingInput = useRatingInput();
  const interests = useSessionStore((s) => s.user?.interests) ?? [];

  const { data: categories = [], isLoading: isLoadingCategories } = useCategories();
  const slugs = categories.map(({ slug }) => slug);
  const chosenSlugs = slugs.filter((slug) => interests.includes(slug));

  const { data: items = [], isLoading: isLoadingItems } = useOnboardingItems(
    chosenSlugs.length > 0 ? chosenSlugs : slugs,
    comparisonCode,
  );
  const { mutate: submitVote } = useCreateVote({ showSuccessToast: false });

  // «No lo conozco»: no envía nada. El índice avanza también tras el último para que, mientras se pasa al otro paso, un
  // segundo clic no lo valore otra vez.
  const skipItem = () => {
    ratingInput.change(null);
    setIndex(index + 1);
    if (index + 1 === items.length) onNext();
  };

  // Valora y pasa al siguiente sin esperar la respuesta.
  const confirmRating = () => {
    submitVote({ item_id: items[index].id, type: 'vote', rating: ratingInput.rating });
    skipItem();
    // Sin nota, el botón pulsado se desactiva y perdería el foco.
    ratingInput.dialRef.current.focus({ preventScroll: true });
  };

  return {
    state: {
      item: items[index] ?? null,
      index,
      total: items.length,
      ratingInput,
      isLoading: isLoadingCategories || isLoadingItems,
      isEmpty: items.length === 0,
    },
    actions: { confirmRating, skipItem },
  };
};
