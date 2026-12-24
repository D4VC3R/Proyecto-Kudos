import axiosClient from '../../core/axiosClient.js';
import { PROPOSAL_KEYS } from './useProposalQueries';
import { useBaseMutation } from '../../hooks/useBaseMutation';

// La propuesta se guarda aunque falle su imagen, y la respuesta lo indica.
const savedMessage = (message) => ({ meta }) =>
  (meta?.images_failed ? `${message}, pero no se ha podido procesar la imagen` : message);

// Acepta `{setError}` (el de react-hook-form) para marcar en el formulario los campos que el backend rechaza con un 422.
export const useCreateProposal = ({ setError } = {}) => {
  return useBaseMutation({
    mutationFn: (data) => axiosClient.post('/proposals', data),
    setError,
    invalidateKeys: [PROPOSAL_KEYS.all],
    successMessage: savedMessage('Propuesta creada'),
  });
};

// Igual que useCreateProposal: `{setError}` marca los campos de un 422.
export const useUpdateProposal = ({ setError } = {}) => {
  return useBaseMutation({
    mutationFn: ({ id, data }) => axiosClient.put(`/proposals/${id}`, data),
    setError,
    invalidateKeys: [PROPOSAL_KEYS.all],
    successMessage: savedMessage('Propuesta actualizada'),
  });
};

export const useDeleteProposal = () => {
  return useBaseMutation({
    mutationFn: (id) => axiosClient.delete(`/proposals/${id}`),
    invalidateKeys: [PROPOSAL_KEYS.all],
    successMessage: 'Propuesta eliminada',
  });
};
