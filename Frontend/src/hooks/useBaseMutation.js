import { useState } from 'react';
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
  // El `isPending` de React Query llega en un `setTimeout`: antes daría tiempo a un doble clic, que enviaría dos veces, o a
  // un Escape que cerrase el modal con el envío en curso.
  const [isSending, setIsSending] = useState(false);

  const mutation = useMutation({
    mutationFn,
    onMutate: () => setIsSending(true),
    onSuccess: (data, variables, context) => {
      invalidateKeys.forEach((queryKey) => {
        // Invalidar no repite una primera carga en curso, que puede llegar sin el cambio: se cancela para que la pida otra vez.
        queryClient.cancelQueries({ queryKey, predicate: ({ state }) => state.data === undefined });
        queryClient.invalidateQueries({ queryKey });
      });
      const message = typeof successMessage === 'function' ? successMessage(data) : successMessage;
      if (message) toast.success(message);
      onSuccessExtra?.(data, variables, context);
    },
    onError: (error, variables, context) => {
      toast.error(error?.message || 'No se ha podido completar la acción. Inténtalo de nuevo.');
      if (setError) applyFieldErrors(error, setError);
      onErrorExtra?.(error, variables, context);
    },
    onSettled: (...args) => {
      setIsSending(false);
      onSettledExtra?.(...args);
    },
  });

  return { ...mutation, isPending: mutation.isPending || isSending };
};
