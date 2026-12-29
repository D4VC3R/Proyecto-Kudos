import { keepPreviousData, useQuery } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { useSessionStore, selectIsAuthenticated, selectUserId } from '../../store/useSessionStore.js';

// Listas públicas y las que gustan. La clave lleva el usuario: user_vote depende de la sesión.
export const LIST_KEYS = {
  all: ['lists'],
  detail: (slug, viewerId) => ['lists', slug, viewerId ?? 'guest'],
  // Un objeto en el sitio del slug, para no chocar con ninguno.
  liked: (viewerId, page) => ['lists', { likedBy: viewerId }, page],
};

export const useList = (slug) => {
  const viewerId = useSessionStore(selectUserId);
  return useQuery({
    queryKey: LIST_KEYS.detail(slug, viewerId),
    queryFn: () => axiosClient.get(`/lists/${slug}`),
    select: (response) => response.data,
    enabled: !!slug,
    retry: false,
  });
};

// Página de listas que le gustan a quien mira, con su `meta`.
export const useLikedLists = (page) => {
  const viewerId = useSessionStore(selectUserId);
  return useQuery({
    queryKey: LIST_KEYS.liked(viewerId, page),
    queryFn: () => axiosClient.get('/profile/lists/liked', { params: { page } }),
    placeholderData: keepPreviousData,
  });
};

// Listas propias. Raíz distinta de LIST_KEYS: un slug como "mine" chocaría con ['lists', slug].
export const MY_LIST_KEYS = {
  all: ['my-lists'],
  index: (viewerId, itemId) => ['my-lists', viewerId ?? 'guest', 'index', itemId ?? 'all'],
  detail: (viewerId, id) => ['my-lists', viewerId ?? 'guest', 'detail', id],
};

// Devuelve la respuesta completa ({ data, meta }): meta trae total, max_lists y max_items.
export const useMyLists = ({ itemId = null, enabled = true } = {}) => {
  const viewerId = useSessionStore(selectUserId);
  const hasSession = useSessionStore(selectIsAuthenticated);
  return useQuery({
    queryKey: MY_LIST_KEYS.index(viewerId, itemId),
    queryFn: () => axiosClient.get('/profile/lists', { params: itemId ? { item_id: itemId } : {} }),
    enabled: enabled && hasSession,
  });
};

export const useMyList = (id) => {
  const viewerId = useSessionStore(selectUserId);
  const hasSession = useSessionStore(selectIsAuthenticated);
  return useQuery({
    queryKey: MY_LIST_KEYS.detail(viewerId, id),
    queryFn: () => axiosClient.get(`/profile/lists/${id}`),
    select: (response) => response.data,
    enabled: !!id && hasSession,
    retry: false,
  });
};
