import { keepPreviousData, useInfiniteQuery, useQuery } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { getNextDoubtfulPage, IMPORT_LIST_ROWS_PER_PAGE, IMPORT_ROWS_PER_PAGE, isImportRunning } from './imports.js';

const POLL_INTERVAL = 2000;

export const IMPORT_KEYS = {
  list: ['imports'],
  // Fuera de `list`: elegir una candidata no vuelve a pedir las filas.
  doubtfulRows: (id) => ['import-doubtful-rows', id],
  allRows: ['import-rows'],
  rows: (id, filters) => ['import-rows', id, filters],
};

// Las últimas importaciones, la más reciente primero. Solo puede haber una en curso.
export const useImports = (options = {}) => useQuery({
  queryKey: IMPORT_KEYS.list,
  queryFn: () => axiosClient.get('/imports'),
  select: (response) => response.data,
  refetchInterval: (query) => (isImportRunning(query.state.data?.data[0]) ? POLL_INTERVAL : false),
  ...options,
});

export const useDoubtfulRows = (id, { enabled }) => useInfiniteQuery({
  queryKey: IMPORT_KEYS.doubtfulRows(id),
  queryFn: ({ pageParam }) => axiosClient.get(`/imports/${id}/rows`, {
    params: { status: 'doubtful', page: pageParam, per_page: IMPORT_ROWS_PER_PAGE },
  }),
  initialPageParam: 1,
  getNextPageParam: (_lastPage, pages) => getNextDoubtfulPage(pages),
  // Volver a pedirlas quitaría de la vista las ya elegidas.
  staleTime: Infinity,
  enabled,
});

export const useImportRows = (id, filters) => useQuery({
  queryKey: IMPORT_KEYS.rows(id, filters),
  queryFn: () => axiosClient.get(`/imports/${id}/rows`, { params: { ...filters, per_page: IMPORT_LIST_ROWS_PER_PAGE } }),
  placeholderData: keepPreviousData,
});
