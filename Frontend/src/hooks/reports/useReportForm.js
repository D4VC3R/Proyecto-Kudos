import { useState } from 'react';
import { useCreateReport } from './useReportMutations.js';

/**
 * Formulario para reportar un contenido.
 *
 * @param {object} params
 * @param {'comment' | 'list' | 'user' | 'message'} params.type
 * @param {string | undefined} params.id
 * @returns {object} `open()` lo abre vacío; `modalProps` son las de `ReportModal`.
 */
export const useReportForm = ({ type, id }) => {
  const createReport = useCreateReport();
  const [isOpen, setIsOpen] = useState(false);
  const [reason, setReason] = useState('');
  const [details, setDetails] = useState('');
  const [error, setError] = useState('');

  const open = () => {
    setReason('');
    setDetails('');
    setError('');
    setIsOpen(true);
  };

  const close = () => setIsOpen(false);

  const submit = () => {
    if (!reason) {
      setError('Elige un motivo.');
      return;
    }
    if (reason === 'otro' && !details.trim()) {
      setError('Cuéntanos el motivo si eliges «Otro».');
      return;
    }
    createReport.mutate(
      { type, id, reason, details: details.trim() },
      {
        onSuccess: close,
        // El toast queda detrás del fondo del modal, en una zona inerte: el error se repite dentro.
        onError: (requestError) => setError(requestError?.message || 'No se ha podido enviar el reporte.'),
      }
    );
  };

  return {
    open,
    modalProps: {
      isOpen,
      onClose: close,
      onSubmit: submit,
      isPending: createReport.isPending,
      reason,
      details,
      error,
      onReasonChange: (value) => {
        setReason(value);
        setError('');
      },
      onDetailsChange: (value) => {
        setDetails(value);
        setError('');
      },
    },
  };
};
