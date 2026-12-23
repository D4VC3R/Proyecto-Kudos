import { useEffect, useRef, useState } from 'react';
import { useParams, useSearchParams } from 'react-router-dom';
import { useCategories } from '../categories/useCategoryQueries.js';
import { useDocumentMeta } from '../common/useDocumentMeta.js';
import { useWatchTogether } from '../connections/useConnectionQueries.js';
import { useUpdateProfile } from '../users/useUserMutations.js';
import { useProfile } from '../users/useUserQueries.js';

const CATEGORY_PARAM = 'category';

/**
 * Hook para la página «Qué vemos juntos» con una conexión.
 *
 * @returns {object} `state` con la otra persona, los títulos, la categoría del filtro (vive en la URL: `?category=series`),
 * si está activado por las dos personas, si falta el ajuste propio y la propuesta de «Elige por los dos»; `actions` y `refs`.
 */
export const useWatchTogetherPage = () => {
  const { partnerId } = useParams();
  const [searchParams, setSearchParams] = useSearchParams();
  const [pickedId, setPickedId] = useState(null);
  const contentRef = useRef(null);
  const filterRef = useRef(null);
  const couldActivateRef = useRef(false);

  // La API responde 422 a una categoría que no existe: el slug de la URL se comprueba antes con la lista cacheada.
  const { data: categories, isLoading: isLoadingCategories } = useCategories();
  const categorySlug = searchParams.get(CATEGORY_PARAM);
  const category = categories?.find(({ slug }) => slug === categorySlug) ?? null;

  const { data: response, isPending, isError, error } = useWatchTogether(partnerId, category?.slug, {
    enabled: !categorySlug || !isLoadingCategories,
  });
  const { data: profile } = useProfile();
  const updateProfile = useUpdateProfile();

  const { matches = [], suggestions = [] } = response?.data ?? {};
  const titles = [...matches, ...suggestions];
  const isEnabled = response?.meta.enabled ?? false;
  const canActivate = Boolean(response) && !isEnabled && profile?.wishlist_matches_enabled === false;

  useDocumentMeta({ title: 'Qué vemos juntos · Kudos', robots: 'noindex' });

  // El botón pulsado desaparece al activarlo. El foco pasa al contenido, salvo que ya esté en otro sitio.
  useEffect(() => {
    if (couldActivateRef.current && !canActivate && document.activeElement === document.body) {
      contentRef.current?.focus({ preventScroll: true });
    }
    couldActivateRef.current = canActivate;
  }, [canActivate]);

  const handleCategoryChange = (slug) => {
    setSearchParams(slug ? { [CATEGORY_PARAM]: slug } : {}, { replace: true, preventScrollReset: true });
  };

  return {
    state: {
      isLoading: isPending,
      isNotFound: error?.status === 404,
      isError,
      partner: response?.meta.partner,
      isEnabled,
      canActivate,
      isActivating: updateProfile.isPending,
      matches,
      suggestions,
      category,
      categoryOptions: (categories ?? []).map(({ slug, name }) => ({ value: slug, label: name })),
      // Sale de los títulos que se ven: si uno deja de estar, su propuesta se cierra.
      pick: isError ? null : titles.find(({ id }) => id === pickedId),
      hasAnother: titles.length > 1,
    },
    actions: {
      handleCategoryChange,
      handleClearCategory: () => {
        handleCategoryChange(null);
        // El botón pulsado desaparece con el filtro: sin esto, el foco se perdería.
        filterRef.current?.querySelector('select')?.focus();
      },
      handleActivate: () => updateProfile.mutate({ wishlist_matches_enabled: true }),
      handlePick: () => {
        const options = titles.filter(({ id }) => id !== pickedId);
        setPickedId(options[Math.floor(Math.random() * options.length)].id);
      },
      handleClosePick: () => setPickedId(null),
    },
    refs: { contentRef, filterRef },
  };
};
