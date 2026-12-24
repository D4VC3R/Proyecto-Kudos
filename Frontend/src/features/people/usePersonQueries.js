import { useQuery } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';

export const PERSON_KEYS = {
  all: ['people'],
  detail: (slug) => [...PERSON_KEYS.all, 'detail', slug],
};

export const usePerson = (slug) => useQuery({
  queryKey: PERSON_KEYS.detail(slug),
  queryFn: () => axiosClient.get(`/people/${encodeURIComponent(slug)}`),
  select: (response) => response.data,
});
