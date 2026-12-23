import { useMutation, useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { applyFieldErrors } from '../core/apiError.js';

/**
 * Mutación con lo común a todas: invalidar consultas (`invalidateKeys`) y avisar del resultado con un toast.
 * `successMessage` puede ser una función que lo construye a partir de la respuesta. Con `setError` (el de
 * react-hook-form), un 422 marca cada campo de `details` en el formulario.
 */
export const useBaseMutation = ({
  mutationFn,
  invalidateKeys = [],
  successMessage,
  onSuccessExtra,
  onErrorExtra,
  onSettledExtra,
  setError,
}) => {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn,
    onSuccess: (data, variables, context) => {
      invalidateKeys.forEach((queryKey) => queryClient.invalidateQueries({ queryKey }));
      const message = typeof successMessage === 'function' ? successMessage(data) : successMessage;
      if (message) toast.success(message);
      onSuccessExtra?.(data, variables, context);
    },
    onError: (error, variables, context) => {
      toast.error(error?.message || 'Ha ocurrido un error inesperado');
      if (setError) applyFieldErrors(error, setError);
      onErrorExtra?.(error, variables, context);
    },
    onSettled: onSettledExtra,
  });
};
