import { useEffect, useRef, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { useCategories } from '../categories/useCategoryQueries.js';
import { useDocumentMeta } from '../common/useDocumentMeta.js';
import { useRemovableList } from '../common/useRemovableList.js';
import { useSoulmates } from '../soulmates/useSoulmateQueries.js';
import { useProfile } from '../users/useUserQueries.js';

const CATEGORY_PARAM = 'category';

/**
 * Hook para la página «Almas gemelas».
 *
 * @returns {object} `state` con el perfil, si está activado, las personas de la página, la categoría del filtro (vive en
 * la URL: `?category=series`), a quién se va a descartar y si se está confirmando la desactivación; `actions` y `refs`.
 */
export const useSoulmatesPage = () => {
  const [searchParams, setSearchParams] = useSearchParams();
  const [page, setPage] = useState(1);
  const [personToDismiss, setPersonToDismiss] = useState(null);
  const [isConfirmingDeactivation, setIsConfirmingDeactivation] = useState(false);
  const filterRef = useRef(null);
  const wasEnabledRef = useRef(undefined);

  const { data: profile, isError: isProfileError } = useProfile();

  // La API responde 422 a una categoría que no existe: el slug de la URL se comprueba antes con la lista cacheada.
  const { data: categories, isLoading: isLoadingCategories } = useCategories();
  const categorySlug = searchParams.get(CATEGORY_PARAM);
  const category = categories?.find(({ slug }) => slug === categorySlug) ?? null;

  const { data: response, isPending, isPlaceholderData, isError, error } = useSoulmates(
    { category: category?.slug, page },
    { enabled: Boolean(profile?.soulmates_enabled) && (!categorySlug || !isLoadingCategories) },
  );
  const { contentRef, recoverFocus, markRemoved } = useRemovableList({ response, isPlaceholderData, page, setPage });

  // El perfil está en caché: si se ha desactivado en otra pestaña, lo dice la respuesta de la lista.
  const isEnabled = profile && profile.soulmates_enabled && error?.code !== 'soulmates_disabled';
  const people = response?.data ?? [];

  useDocumentMeta({ title: 'Almas gemelas · Kudos', robots: 'noindex' });

  // El botón pulsado también desaparece al activar y al desactivar.
  useEffect(() => {
    if (wasEnabledRef.current !== undefined && wasEnabledRef.current !== isEnabled) recoverFocus();
    wasEnabledRef.current = isEnabled;
  }, [isEnabled]);

  const handleCategoryChange = (slug) => {
    setPage(1);
    setSearchParams(slug ? { [CATEGORY_PARAM]: slug } : {}, { replace: true, preventScrollReset: true });
  };

  return {
    state: {
      profile,
      isEnabled,
      isLoading: !profile || (isEnabled && (isPending || (isPlaceholderData && people.length === 0))),
      isError: isProfileError || (isEnabled && isError),
      people,
      meta: response?.meta,
      category,
      categoryOptions: (categories ?? []).map(({ slug, name }) => ({ value: slug, label: name })),
      personToDismiss,
      isConfirmingDeactivation,
    },
    actions: {
      setPage,
      setPersonToDismiss,
      setIsConfirmingDeactivation,
      handleCategoryChange,
      handleClearCategory: () => {
        handleCategoryChange(null);
        // El botón pulsado desaparece con el filtro: sin esto, el foco se perdería.
        filterRef.current?.querySelector('select')?.focus();
      },
      handleRemoved: markRemoved,
    },
    refs: { contentRef, filterRef },
  };
};
