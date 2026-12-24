import { useQuery } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { ITEM_KEYS } from '../items/useItemQueries.js';
import { useKudosMutation } from '../rewards/useKudosMutation.js';
import { useBaseMutation } from '../../hooks/useBaseMutation.js';

// Cuelga de la ficha: al invalidarla (votar, moderar) también se refresca su hilo.
const commentsKey = (itemId) => [...ITEM_KEYS.detail(itemId), 'comments'];

export const useItemComments = (itemId) => useQuery({
  queryKey: commentsKey(itemId),
  queryFn: () => axiosClient.get(`/items/${itemId}/comments`),
  enabled: !!itemId,
  select: (response) => response.data || [],
});

// `parentId` lo publica como respuesta (un solo nivel) e `isReview`, como reseña ligada a la nota del usuario.
export const useCreateComment = (itemId) => useKudosMutation({
  mutationFn: ({ content, parentId, isReview }) => axiosClient.post(`/items/${itemId}/comments`, {
    content,
    ...(parentId ? { parent_id: parentId } : {}),
    ...(isReview ? { is_review: true } : {}),
  }),
  successMessage: (response) => (response?.data?.is_review ? 'Reseña publicada' : response?.data?.parent_id ? 'Respuesta publicada' : 'Comentario publicado'),
  invalidateKeys: [commentsKey(itemId)],
});

export const useUpdateComment = (itemId) => useBaseMutation({
  mutationFn: ({ id, content }) => axiosClient.put(`/comments/${id}`, { content }),
  successMessage: 'Comentario actualizado',
  invalidateKeys: [commentsKey(itemId)],
});

export const useDeleteComment = (itemId) => useBaseMutation({
  mutationFn: (id) => axiosClient.delete(`/comments/${id}`),
  successMessage: 'Comentario eliminado',
  invalidateKeys: [commentsKey(itemId)],
});
