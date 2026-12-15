import { useCallback, useSyncExternalStore } from 'react';

/**
 * Si se cumple una media query, siguiendo sus cambios. Es para lo que cambia de componente o de comportamiento: lo que
 * solo cambia de aspecto lo deciden las variantes de Tailwind.
 */
export const useMediaQuery = (query) => {
  const subscribe = useCallback((onChange) => {
    const media = window.matchMedia?.(query);
    media?.addEventListener('change', onChange);
    return () => media?.removeEventListener('change', onChange);
  }, [query]);

  return useSyncExternalStore(subscribe, () => !!window.matchMedia?.(query).matches, () => false);
};
