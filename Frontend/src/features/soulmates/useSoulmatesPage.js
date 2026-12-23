import { useEffect, useRef, useState } from 'react';
import { recoverFocus } from '../../lib/focus.js';
import { useCategoryFilter } from '../categories/useCategoryFilter.js';
import { useDocumentMeta } from '../../hooks/useDocumentMeta.js';
import { useRemovableList } from '../../hooks/useRemovableList.js';
import { useSoulmates } from './useSoulmateQueries.js';
import { useProfile } from '../profile/useUserQueries.js';

/**
 * Hook para la página «Almas gemelas».
 *
 * @returns {object} `state` con el perfil, si está activado, las personas de la página, el filtro de categoría
 * (`useCategoryFilter`), a quién se va a descartar y si se está confirmando la desactivación; `actions` y `refs`.
 */
export const useSoulmatesPage = () => {
  const [page, setPage] = useState(1);
  const [personToDismiss, setPersonToDismiss] = useState(null);
  const [isConfirmingDeactivation, setIsConfirmingDeactivation] = useState(false);
  const wasEnabledRef = useRef(undefined);

  const { data: profile, isError: isProfileError } = useProfile();

  const categoryFilter = useCategoryFilter({ onChange: () => setPage(1) });
  const { data: response, isPending, isPlaceholderData, isError, error } = useSoulmates(
    { category: categoryFilter.category?.slug, page },
    { enabled: Boolean(profile?.soulmates_enabled) && categoryFilter.isReady },
  );
  const { contentRef, markRemoved } = useRemovableList({ response, isPlaceholderData, page, setPage });

  // El perfil está en caché: si se ha desactivado en otra pestaña, lo dice la respuesta de la lista.
  const isEnabled = profile && profile.soulmates_enabled && error?.code !== 'soulmates_disabled';
  const people = response?.data ?? [];

  useDocumentMeta({ title: 'Almas gemelas · Kudos', robots: 'noindex' });

  // El botón pulsado también desaparece al activar y al desactivar.
  useEffect(() => {
    if (wasEnabledRef.current !== undefined && wasEnabledRef.current !== isEnabled) recoverFocus(contentRef.current);
    wasEnabledRef.current = isEnabled;
  }, [isEnabled]);

  return {
    state: {
      profile,
      isEnabled,
      isLoading: !profile || (isEnabled && (isPending || (isPlaceholderData && people.length === 0))),
      isError: isProfileError || (isEnabled && isError),
      people,
      meta: response?.meta,
      categoryFilter,
      personToDismiss,
      isConfirmingDeactivation,
    },
    actions: {
      setPage,
      setPersonToDismiss,
      setIsConfirmingDeactivation,
      handleRemoved: markRemoved,
    },
    refs: { contentRef },
  };
};
