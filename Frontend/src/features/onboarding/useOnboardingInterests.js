import { useMemo, useState } from 'react';
import { useCategories } from '../categories/useCategoryQueries.js';
import { VIDEO_CATEGORIES } from '../categories/exploreFilters.js';
import { useProfileDna } from '../profile/useUserQueries.js';
import { useUpdateProfile } from '../profile/useUserMutations.js';
import { useSessionStore } from '../../store/useSessionStore.js';

const NO_CATEGORIES = [];

/**
 * Lógica del paso de los intereses. Se guardan al continuar, con las plataformas si se han enseñado. Quien solo viene a
 * comparar y lo salta va directo a la comparación.
 */
export const useOnboardingInterests = ({ isComparing, onNext, onLeave }) => {
  const [selected, setSelected] = useState(() => useSessionStore.getState().user?.interests ?? NO_CATEGORIES);
  const { data: categories = NO_CATEGORIES, isLoading } = useCategories();
  const { data: dna } = useProfileDna();
  const { mutate: updateProfile, isPending: isSaving } = useUpdateProfile({ successMessage: null });

  // Los slugs en el orden de las categorías; así se descartan los que ya no existen o están inactivos.
  const selectedSlugs = useMemo(
    () => categories.filter((category) => selected.includes(category.slug)).map((category) => category.slug),
    [categories, selected],
  );

  const next = () => onNext(dna?.missing === 0);

  const toggleCategory = (slug) => {
    setSelected((prev) => (prev.includes(slug) ? prev.filter((s) => s !== slug) : [...prev, slug]));
  };

  const submit = (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    updateProfile({
      interests: selectedSlugs,
      ...(form.elements.platform && { watch_provider_ids: new FormData(form).getAll('platform').map(Number) }),
    }, { onSuccess: next });
  };

  return {
    state: {
      categories,
      selectedSlugs,
      hasVideo: selectedSlugs.some((slug) => VIDEO_CATEGORIES.includes(slug)),
      isLoading,
      isSaving,
    },
    actions: { toggleCategory, submit, skip: isComparing ? onLeave : next },
  };
};
