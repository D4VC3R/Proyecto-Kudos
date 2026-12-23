import { useEffect, useRef, useState } from 'react';
import { useParams } from 'react-router-dom';
import { recoverFocus } from '../../lib/focus.js';
import { useCategoryFilter } from '../categories/useCategoryFilter.js';
import { useDocumentMeta } from '../../hooks/useDocumentMeta.js';
import { useWatchTogether } from './useConnectionQueries.js';
import { useUpdateProfile } from '../profile/useUserMutations.js';
import { useProfile } from '../profile/useUserQueries.js';

/**
 * Hook para la página «Qué vemos juntos» con una conexión.
 *
 * @returns {object} `state` con la otra persona, los títulos, el filtro de categoría (`useCategoryFilter`),
 * si está activado por las dos personas, si falta el ajuste propio y la propuesta de «Elige por los dos»; `actions` y `refs`.
 */
export const useWatchTogetherPage = () => {
  const { partnerId } = useParams();
  const [pickedId, setPickedId] = useState(null);
  const contentRef = useRef(null);
  const couldActivateRef = useRef(false);

  const categoryFilter = useCategoryFilter();
  const { data: response, isPending, isError, error } = useWatchTogether(partnerId, categoryFilter.category?.slug, {
    enabled: categoryFilter.isReady,
  });
  const { data: profile } = useProfile();
  const updateProfile = useUpdateProfile();

  const { matches = [], suggestions = [] } = response?.data ?? {};
  const titles = [...matches, ...suggestions];
  const isEnabled = response?.meta.enabled ?? false;
  const canActivate = Boolean(response) && !isEnabled && profile?.wishlist_matches_enabled === false;

  useDocumentMeta({ title: 'Qué vemos juntos · Kudos', robots: 'noindex' });

  // El botón pulsado desaparece al activarlo.
  useEffect(() => {
    if (couldActivateRef.current && !canActivate) recoverFocus(contentRef.current);
    couldActivateRef.current = canActivate;
  }, [canActivate]);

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
      categoryFilter,
      // Sale de los títulos que se ven: si uno deja de estar, su propuesta se cierra.
      pick: isError ? null : titles.find(({ id }) => id === pickedId),
      hasAnother: titles.length > 1,
    },
    actions: {
      handleActivate: () => updateProfile.mutate({ wishlist_matches_enabled: true }),
      handlePick: () => {
        const options = titles.filter(({ id }) => id !== pickedId);
        setPickedId(options[Math.floor(Math.random() * options.length)].id);
      },
      handleClosePick: () => setPickedId(null),
    },
    refs: { contentRef },
  };
};
