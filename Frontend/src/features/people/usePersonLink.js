import { useTransitionLink } from '../../hooks/useTransitionLink.js';
import { useRememberPersonPreview } from './usePersonQueries.js';

/** Enlace a la página de alguien de `people`, que arranca con su nombre y su foto mientras llega el resto. */
export const usePersonLink = (person) => {
  const rememberPersonPreview = useRememberPersonPreview();
  return useTransitionLink(`/persona/${person.slug}`, () => rememberPersonPreview(person));
};
