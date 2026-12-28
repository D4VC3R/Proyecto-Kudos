import { useQuery, useQueryClient } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';

export const PERSON_KEYS = {
  all: ['people'],
  detail: (slug) => [...PERSON_KEYS.all, 'detail', slug],
  // La persona tal como venía en la ficha de un ítem, sin su biografía ni sus títulos.
  preview: (slug) => [...PERSON_KEYS.all, 'preview', slug],
};

/** Devuelve una función que guarda a una persona de la ficha, envuelta como la respuesta de `GET /people/{slug}`. */
export const useRememberPersonPreview = () => {
  const queryClient = useQueryClient();
  return (person) => queryClient.setQueryData(PERSON_KEYS.preview(person.slug), { data: person });
};

// Mientras llega la página, devuelve lo que guardó el enlace pulsado, si se llega desde uno (`isPlaceholderData`).
export const usePerson = (slug) => {
  const queryClient = useQueryClient();
  return useQuery({
    queryKey: PERSON_KEYS.detail(slug),
    queryFn: () => axiosClient.get(`/people/${encodeURIComponent(slug)}`),
    placeholderData: () => queryClient.getQueryData(PERSON_KEYS.preview(slug)),
    select: (response) => response.data,
  });
};
