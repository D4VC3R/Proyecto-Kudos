import { useMutation, useQueryClient } from '@tanstack/react-query';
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

const useImportMutation = (mutationFn, onSuccessExtra) => {
  const queryClient = useQueryClient();
  const storeImport = useStoreImport();

  return useBaseMutation({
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

export const useUpdateImportScale = () =>
  useImportMutation(({ id, scale }) => axiosClient.patch(`/imports/${id}`, { scale }));

export const useChooseCandidate = () => {
  const queryClient = useQueryClient();

  return useImportMutation(
    ({ id, row, candidate }) => axiosClient.patch(`/imports/${id}`, { choices: [{ row, candidate }] }),
    (_response, { id, row, candidate }) => queryClient.setQueryData(IMPORT_KEYS.doubtfulRows(id), (old) => old && ({
      ...old,
      pages: old.pages.map((page) => ({
        ...page,
        data: page.data.map((item) => (item.row === row ? { ...item, choice: candidate } : item)),
      })),
    })),
  );
};

export const useConfirmImport = () => useImportMutation((id) => axiosClient.post(`/imports/${id}/confirm`));

export const useCancelImport = () => useImportMutation((id) => axiosClient.delete(`/imports/${id}`));
