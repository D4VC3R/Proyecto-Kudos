import { useMutation, useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import axiosClient from '../../core/axiosClient.js';
import { useBaseMutation } from '../../hooks/useBaseMutation.js';
import { IMPORT_KEYS } from './useImportQueries.js';

// Guarda en la lista la importación que devuelve cada cambio, sin dejar que la pise una consulta anterior a él.
const useStoreImport = () => {
  const queryClient = useQueryClient();

  return async ({ data: voteImport }) => {
    await queryClient.cancelQueries({ queryKey: IMPORT_KEYS.list });
    queryClient.setQueryData(IMPORT_KEYS.list, (old) => ({
      ...old,
      data: [voteImport, ...(old?.data ?? []).filter(({ id }) => id !== voteImport.id)],
    }));
  };
};

const useImportMutation = (mutationFn, { onSuccessExtra, ...options } = {}) => {
  const queryClient = useQueryClient();
  const storeImport = useStoreImport();

  return useBaseMutation({
    ...options,
    mutationFn,
    onSuccessExtra: (response, variables) => {
      storeImport(response);
      onSuccessExtra?.(response, variables);
    },
    // Puede haber cambiado en otra pestaña.
    onErrorExtra: () => queryClient.invalidateQueries({ queryKey: IMPORT_KEYS.list }),
  });
};

const uploadFile = async ({ file, columns = {}, scale }) => {
  const form = new FormData();
  form.append('file', file);
  Object.entries(columns).forEach(([name, position]) => form.append(`columns[${name}]`, position));
  const response = await axiosClient.post('/imports', form, { headers: { 'Content-Type': 'multipart/form-data' } });

  if (!scale || scale === response.data.scale) return response;
  // La importación ya existe: si esto falla, la escala se corrige en el resumen.
  return axiosClient.patch(`/imports/${response.data.id}`, { scale }).catch(() => response);
};

// Sin el aviso de `useBaseMutation`: el error se lee en la página, y no reconocer las columnas no lo es.
const useStartMutation = (mutationFn, onSuccess) => {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn,
    onSuccess,
    onError: (error) => {
      if (error.status === 409) queryClient.invalidateQueries({ queryKey: IMPORT_KEYS.list });
    },
  });
};

export const useCreateImport = () => useStartMutation(uploadFile, useStoreImport());

export const useConnectTmdb = () => useStartMutation(
  () => axiosClient.post('/imports/tmdb'),
  ({ data }) => window.location.assign(data.approval_url),
);

export const useCompleteTmdbImport = () => useStartMutation(() => axiosClient.post('/imports/tmdb/complete'), useStoreImport());

// Los cambios de una importación se guardan de uno en uno y en su orden, y confirmar espera a que acaben.
const CHANGES_SCOPE = { id: 'import-changes' };

const SELECTION_KEY = ['import-selection'];

// Tras un cambio se piden otra vez las filas, salvo con casillas aún sin guardar: llegarían como estaban antes. Las pide
// `useSelectRows` al guardar la última.
const useRowKeysToRefresh = () => {
  const queryClient = useQueryClient();
  return () => (queryClient.isMutating({ mutationKey: SELECTION_KEY }) > 0 ? [] : [IMPORT_KEYS.allRows]);
};

// La escala cambia la nota de todas las filas.
export const useUpdateImportScale = () => useImportMutation(
  ({ id, scale }) => axiosClient.patch(`/imports/${id}`, { scale }),
  { scope: CHANGES_SCOPE, invalidateKeys: useRowKeysToRefresh() },
);

export const useChooseCandidate = () => {
  const queryClient = useQueryClient();
  const invalidateKeys = useRowKeysToRefresh();

  return useImportMutation(
    ({ id, row, candidate }) => axiosClient.patch(`/imports/${id}`, { choices: [{ row, candidate }] }),
    {
      scope: CHANGES_SCOPE,
      invalidateKeys,
      onSuccessExtra: (_response, { id, row, candidate }) => queryClient.setQueryData(IMPORT_KEYS.doubtfulRows(id), (old) => old && ({
        ...old,
        pages: old.pages.map((page) => ({
          ...page,
          data: page.data.map((item) => (item.row === row ? { ...item, choice: candidate } : item)),
        })),
      })),
    },
  );
};

/**
 * Marca o desmarca las filas de `rows` o, sin él, todas las que cumplen los filtros. No usa `useBaseMutation` porque una
 * casilla cambia al momento, sin esperar a la API.
 */
export const useSelectRows = () => {
  const queryClient = useQueryClient();
  const storeImport = useStoreImport();

  const markRows = (rows, selected) => queryClient.setQueriesData({ queryKey: IMPORT_KEYS.allRows }, (old) => old && ({
    ...old,
    data: old.data.map((item) => (rows.includes(item.row) ? { ...item, status: selected ? 'found' : 'discarded' } : item)),
  }));

  return useMutation({
    mutationKey: SELECTION_KEY,
    scope: CHANGES_SCOPE,
    mutationFn: ({ id, ...selection }) => axiosClient.patch(`/imports/${id}`, { selection }),
    onMutate: async ({ rows, selected }) => {
      // La consulta que lanzó el cambio anterior traería estas filas como estaban.
      await queryClient.cancelQueries({ queryKey: IMPORT_KEYS.allRows });
      if (rows) markRows(rows, selected);
    },
    onSuccess: storeImport,
    onError: (error, { rows, selected }) => {
      toast.error(error.message);
      if (rows) markRows(rows, !selected);
      queryClient.invalidateQueries({ queryKey: IMPORT_KEYS.list });
    },
    // Solo tras el último cambio pendiente: antes, la API respondería con filas que ya se ven cambiadas.
    onSettled: () => {
      if (queryClient.isMutating({ mutationKey: SELECTION_KEY }) === 1) {
        queryClient.invalidateQueries({ queryKey: IMPORT_KEYS.allRows });
      }
    },
  });
};

export const useConfirmImport = () => {
  const queryClient = useQueryClient();
  const { mutate, isPending } = useImportMutation(({ id, unsaved }) => {
    // Sin esto se importaría sin lo último que se ha cambiado: por ejemplo, algo recién desmarcado.
    if (unsaved.some(({ state }) => state.status === 'error')) {
      throw new Error('No se ha importado nada porque no se ha podido guardar tu último cambio. Revísalo e inténtalo de nuevo.');
    }
    return axiosClient.post(`/imports/${id}/confirm`);
  }, { scope: CHANGES_SCOPE });

  return {
    confirm: (id) => mutate({
      id,
      unsaved: queryClient.getMutationCache().findAll({
        status: 'pending',
        predicate: ({ options }) => options.scope?.id === CHANGES_SCOPE.id,
      }),
    }),
    isPending,
  };
};

export const useCancelImport = () => useImportMutation((id) => axiosClient.delete(`/imports/${id}`));
