import axiosClient from '../../core/axiosClient.js';
import { useBaseMutation } from '../../hooks/useBaseMutation';
import { CATEGORIES_KEYS } from '../categories/useCategoryQueries';
import { ITEM_KEYS } from '../items/useItemQueries';
import { HOME_KEYS } from '../home/useHomeQueries';
import { LIST_KEYS } from '../lists/useListQueries';
import { ADMIN_KEYS } from './useAdminQueries';

// --- CATEGORIAS ---
export const useCreateCategory = () => {
  return useBaseMutation({
    mutationFn: (newCategory) => axiosClient.post('/categories', newCategory),
    invalidateKeys: [CATEGORIES_KEYS.all],
    successMessage: 'Categoría creada correctamente',
  });
};
export const useUpdateCategory = () => {
  return useBaseMutation({
    mutationFn: ({ slug, ...data }) => axiosClient.put(`/categories/${slug}`, data),
    invalidateKeys: [CATEGORIES_KEYS.all],
    successMessage: 'Categoría actualizada correctamente',
  });
};
export const useDeleteCategory = () => {
  return useBaseMutation({
    mutationFn: (slug) => axiosClient.delete(`/categories/${slug}`),
    invalidateKeys: [CATEGORIES_KEYS.all],
    successMessage: 'Categoría eliminada correctamente',
  });
};

// --- COMENTARIOS ---
export const useAdminHideComment = () => {
  return useBaseMutation({
    mutationFn: ({ id, reason }) => axiosClient.patch(`/admin/comments/${id}/hide`, { reason }),
    invalidateKeys: [ITEM_KEYS.all],
    successMessage: 'Comentario ocultado',
  });
};
export const useAdminUnhideComment = () => {
  return useBaseMutation({
    mutationFn: (id) => axiosClient.patch(`/admin/comments/${id}/unhide`),
    invalidateKeys: [ITEM_KEYS.all],
    successMessage: 'Comentario restaurado',
  });
};

// --- ITEMS ---
export const useAdminModerateItem = () => {
  return useBaseMutation({
    mutationFn: ({ id, status, reason }) =>
      axiosClient.patch(`/admin/items/${id}/moderate`, { status, reason }),
    invalidateKeys: [ITEM_KEYS.all, ADMIN_KEYS.items],
    successMessage: 'Ítem moderado con éxito',
  });
};
export const useAdminDeleteItem = () => {
  return useBaseMutation({
    mutationFn: (id) => axiosClient.delete(`/items/${id}`),
    invalidateKeys: [ITEM_KEYS.all, ADMIN_KEYS.items],
    successMessage: 'Ítem eliminado con éxito',
  });
};

// La foto llega a cambiar en segundo plano: el mensaje del servidor lo explica.
export const useAdminDiscardPhoto = () => {
  return useBaseMutation({
    mutationFn: ({ itemId, sourceUrl }) =>
      axiosClient.delete(`/admin/items/${itemId}/photos`, { data: { source_url: sourceUrl } }),
    invalidateKeys: [ITEM_KEYS.all],
    successMessage: (res) => res?.message ?? 'Foto descartada',
  });
};

// --- REPORTES ---
// Ocultar o borrar cambia el contenido: se refrescan fichas, listas y portada además de la cola.
export const useResolveReport = () => {
  return useBaseMutation({
    mutationFn: ({ report, action, note }) =>
      axiosClient.post(`/admin/reports/${report.id}/resolve`, { action, note: note.trim() || null }),
    invalidateKeys: [ADMIN_KEYS.reports, ITEM_KEYS.all, LIST_KEYS.all, HOME_KEYS.all],
    successMessage: (res) => res?.message ?? 'Reporte resuelto',
  });
};

// --- PROPUESTAS ---
export const useReviewProposal = () => {
  return useBaseMutation({
    mutationFn: ({ id, status, admin_notes }) =>
      axiosClient.patch(`/admin/proposals/${id}/review`, { status, admin_notes }),
    invalidateKeys: [ADMIN_KEYS.proposals, ITEM_KEYS.all],
    successMessage: 'Propuesta revisada correctamente',
  });
};

// --- USUARIOS ---
export const useBanUser = () => {
  return useBaseMutation({
    mutationFn: ({ user, reason, days, is_permanent }) =>
      axiosClient.patch(`/admin/users/${user.id}/ban`, { reason, days: is_permanent ? null : days, is_permanent }),
    invalidateKeys: [ADMIN_KEYS.users],
    successMessage: 'Usuario suspendido con éxito',
  });
};
export const useUnbanUser = () => {
  return useBaseMutation({
    mutationFn: (userId) => axiosClient.patch(`/admin/users/${userId}/unban`),
    invalidateKeys: [ADMIN_KEYS.users],
    successMessage: 'Suspensión levantada',
  });
};
export const useRevokeUserSessions = () => {
  return useBaseMutation({
    mutationFn: (userId) => axiosClient.post(`/admin/users/${userId}/sessions/revoke`),
    invalidateKeys: [ADMIN_KEYS.users],
    successMessage: 'Sesiones revocadas correctamente',
  });
};

// --- LISTAS EDITORIALES ---
const LIST_INVALIDATE_KEYS = [ADMIN_KEYS.lists, HOME_KEYS.all, LIST_KEYS.all];
export const useAdminCreateList = () => {
  return useBaseMutation({
    mutationFn: (data) => axiosClient.post('/admin/lists', data),
    invalidateKeys: LIST_INVALIDATE_KEYS,
    successMessage: 'Lista creada',
  });
};
export const useAdminUpdateList = () => {
  return useBaseMutation({
    mutationFn: ({ id, ...data }) => axiosClient.put(`/admin/lists/${id}`, data),
    invalidateKeys: LIST_INVALIDATE_KEYS,
    successMessage: 'Lista actualizada',
  });
};
export const useAdminDeleteList = () => {
  return useBaseMutation({
    mutationFn: (id) => axiosClient.delete(`/admin/lists/${id}`),
    invalidateKeys: LIST_INVALIDATE_KEYS,
    successMessage: 'Lista eliminada',
  });
};
export const useAdminAddListItem = () => {
  return useBaseMutation({
    mutationFn: ({ listId, itemId }) => axiosClient.post(`/admin/lists/${listId}/items`, { item_id: itemId }),
    invalidateKeys: LIST_INVALIDATE_KEYS,
    successMessage: 'Añadido a la lista',
  });
};
export const useAdminRemoveListItem = () => {
  return useBaseMutation({
    mutationFn: ({ listId, itemId }) => axiosClient.delete(`/admin/lists/${listId}/items/${itemId}`),
    invalidateKeys: LIST_INVALIDATE_KEYS,
    successMessage: 'Quitado de la lista',
  });
};
// Sin mensaje de éxito: se reordena a menudo.
export const useAdminReorderListItems = () => {
  return useBaseMutation({
    mutationFn: ({ listId, itemIds }) => axiosClient.put(`/admin/lists/${listId}/items/order`, { item_ids: itemIds }),
    invalidateKeys: LIST_INVALIDATE_KEYS,
  });
};
