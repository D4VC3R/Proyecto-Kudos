import { useQueryClient } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { useBaseMutation } from '../../hooks/useBaseMutation.js';
import { COMPARISON_KEYS } from './useComparisonQueries.js';

export const useCreateComparisonLink = () => {
  const queryClient = useQueryClient();

  return useBaseMutation({
    mutationFn: () => axiosClient.post('/profile/comparison-link'),
    successMessage: (response) => response.message,
    onSuccessExtra: (response) => queryClient.setQueryData(COMPARISON_KEYS.link, response),
  });
};

export const useRevokeComparisonLink = () => {
  const queryClient = useQueryClient();

  return useBaseMutation({
    mutationFn: () => axiosClient.delete('/profile/comparison-link'),
    // La página del enlace deja de existir también para quien la tenga en caché.
    invalidateKeys: [COMPARISON_KEYS.all],
    successMessage: (response) => response.message,
    onSuccessExtra: () => queryClient.setQueryData(COMPARISON_KEYS.link, { data: { code: null } }),
  });
};
