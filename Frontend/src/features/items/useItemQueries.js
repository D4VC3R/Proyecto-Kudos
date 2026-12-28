import {useCallback} from 'react';
import {useQuery, useInfiniteQuery, useQueryClient, keepPreviousData} from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import {selectIsAuthenticated, useSessionStore} from '../../store/useSessionStore.js';
import {getStorageUrl} from '../../lib/formatters.js';
import {preloadImage} from './imagePreload.js';
import {buildItemSrcSet, POSTER_IMAGE_SIZES} from './imageSources.js';

// Query Key Factory: Única fuente de la verdad para las cachés de items
export const ITEM_KEYS = {
  all: ['items'],
  lists: () => [...ITEM_KEYS.all, 'list'],
  list: (filters) => [...ITEM_KEYS.lists(), { filters }],
  infiniteLists: () => [...ITEM_KEYS.all, 'infinite-list'],
  infiniteList: (filters) => [...ITEM_KEYS.infiniteLists(), { filters }],
  // Explorar con «Sin valorar», una por visita a la página: fuera de `all` para que votar no la vuelva a pedir y la lista
  // siga como estaba al volver de la ficha. La siguiente visita ya la pide sin lo que se ha votado.
  unratedList: (visit, filters) => ['unrated-items', visit, { filters }],
  details: () => [...ITEM_KEYS.all, 'detail'],
  detail: (id) => [...ITEM_KEYS.details(), id],
  similar: (id) => [...ITEM_KEYS.detail(id), 'similar'],
  relations: (id) => [...ITEM_KEYS.detail(id), 'relations'],
  circleRatings: (id) => [...ITEM_KEYS.detail(id), 'circle-ratings'],
  // El ítem tal como venía en un listado: fuera de `detail` para no tomarlo nunca por la ficha completa.
  preview: (id) => [...ITEM_KEYS.all, 'preview', id],
};

/**
 * Devuelve una función que guarda el ítem de una tarjeta para que su ficha pinte el póster (con la miniatura ya
 * descargada) y el nombre en el primer render, sin esperar a la API. Va envuelto como la respuesta de
 * `GET /items/{id}`, que es lo que espera el `select` de `useItem`.
 */
export const useRememberItemPreview = () => {
  const queryClient = useQueryClient();
  return useCallback((item) => {
    if (!item?.id) return;
    queryClient.setQueryData(ITEM_KEYS.preview(String(item.id)), {data: item});
  }, [queryClient]);
};

// La ficha completa (`GET /items/{id}`): la misma consulta para `useItem` y para la precarga.
const itemDetailQuery = (id) => ({
  queryKey: ITEM_KEYS.detail(id),
  queryFn: () => axiosClient.get(`/items/${id}`),
});

/**
 * *Loader* de la ruta de la ficha: pide la ficha completa en cuanto empieza la navegación (o, al entrar por ella, al
 * crear el router), antes de que la página se monte. No retiene la navegación: desde una tarjeta, la ficha pinta en
 * el primer render el ítem que guardó la tarjeta, así que la transición del póster empieza sin esperar a la API; desde
 * otro enlace, la página muestra su estado de carga. `prefetchQuery` no lanza errores: los muestra la página con
 * `useItem`, que comparte la petición en curso.
 *
 * @param {import('@tanstack/react-query').QueryClient} queryClient
 */
export const itemDetailLoader = (queryClient) => ({params}) => {
  if (params.itemId) queryClient.prefetchQuery(itemDetailQuery(params.itemId));
  return null;
};

// Precarga la imagen del póster de la ficha con su `srcset` y su `sizes`, para bajar la misma variante que elegirá él.
const preloadPosterImage = (image) => {
  preloadImage(getStorageUrl(image?.variants?.banner), {
    srcSet: buildItemSrcSet(image, getStorageUrl),
    sizes: POSTER_IMAGE_SIZES,
  });
};

/**
 * Devuelve una función que precarga la ficha de un ítem y la imagen de su póster, para que el clic en la tarjeta
 * encuentre las dos cosas en la caché. La imagen sale ya del ítem de la tarjeta si trae `banner` y, si no, de la ficha
 * cuando responde. Lo que ya está en caché y fresco (`staleTime`) no se vuelve a pedir.
 */
export const usePrefetchItem = () => {
  const queryClient = useQueryClient();
  return useCallback((item) => {
    if (!item?.id) return;
    const id = String(item.id);
    preloadPosterImage(item.images?.[0]);
    // `prefetchQuery` no lanza errores: si falla, la ficha lo vuelve a intentar al abrirse.
    queryClient.prefetchQuery(itemDetailQuery(id)).then(() => {
      preloadPosterImage(queryClient.getQueryData(ITEM_KEYS.detail(id))?.data?.images?.[0]);
    });
  }, [queryClient]);
};

export const useItems = (filters = {}, options = {}) => {
  return useQuery({
    queryKey: ITEM_KEYS.list(filters),
    queryFn: () => axiosClient.get('/items', { params: filters }),
    ...options,
  });
};

export const useInfiniteItems = (filters = {}, options = {}) => {
  return useInfiniteQuery({
    queryKey: ITEM_KEYS.infiniteList(filters),
    queryFn: ({ pageParam = 1 }) =>
      axiosClient.get('/items', { params: { ...filters, page: pageParam } }),
    initialPageParam: 1,
    getNextPageParam: (lastPage) => {
      if (!lastPage.meta) return undefined;
      return lastPage.meta.has_more
        ? lastPage.meta.current_page + 1
        : undefined;
    },
    placeholderData: keepPreviousData,
    staleTime: 1000 * 60 * 60, // 1 hora de caché
    ...options,
  });
};

// Plataformas de vídeo del catálogo, de más a menos títulos. El backend las cachea 1 h.
export const useWatchProviders = ({ enabled = true } = {}) => {
  return useQuery({
    queryKey: ['watch-providers'],
    enabled,
    queryFn: () => axiosClient.get('/watch-providers'),
    select: (response) => response.data,
    staleTime: 1000 * 60 * 60,
  });
};

// Con `preview`, mientras llega la ficha devuelve el ítem del listado que guardó la tarjeta (`isPlaceholderData`).
export const useItem = (id, {preview = false} = {}) => {
  const queryClient = useQueryClient();
  return useQuery({
    ...itemDetailQuery(id),
    enabled: !!id, // No ejecuta la petición si no hay ID
    placeholderData: preview ? () => queryClient.getQueryData(ITEM_KEYS.preview(id)) : undefined,
    select: (response) => response.data,
  });
};

// Similares de la ficha. El backend los cachea 24 h; aquí basta con 10 minutos.
export const useSimilarItems = (id) => {
  return useQuery({
    queryKey: ITEM_KEYS.similar(id),
    queryFn: () => axiosClient.get(`/items/${id}/similar`),
    enabled: !!id,
    select: (response) => response.data ?? [],
    staleTime: 1000 * 60 * 10,
  });
};

// Relaciones de la ficha con otros ítems, por grupos. Solo cambian al sincronizar el catálogo.
export const useItemRelations = (id) => {
  return useQuery({
    queryKey: ITEM_KEYS.relations(id),
    queryFn: () => axiosClient.get(`/items/${id}/relations`),
    enabled: !!id,
    select: (response) => response.data,
    staleTime: 1000 * 60 * 10,
  });
};

// «Qué opinan los tuyos»: solo con sesión y aparte de la ficha, para no retrasarla.
export const useCircleRatings = (id) => {
  const isAuthenticated = useSessionStore(selectIsAuthenticated);
  return useQuery({
    queryKey: ITEM_KEYS.circleRatings(id),
    queryFn: () => axiosClient.get(`/items/${id}/circle-ratings`),
    enabled: isAuthenticated,
    select: (response) => response.data,
    // Una conexión puede ocultar sus notas en cualquier momento: no se guardan al salir de la ficha y se comprueban al
    // volver a la pestaña.
    staleTime: 0,
    gcTime: 0,
    refetchOnWindowFocus: true,
  });
};
