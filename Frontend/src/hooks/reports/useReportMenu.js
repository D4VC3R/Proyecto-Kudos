import { useEffect, useState } from 'react';
import { useCreateReport } from './useReportMutations.js';
import { usePopover } from '../common/usePopover.js';

// Lógica del menú "⋯" de un contenido y del modal de reporte.
export const useReportMenu = ({ type, id }) => {
  const createReport = useCreateReport();

  const menu = usePopover({ gap: 4 });
  const [isModalOpen, setIsModalOpen] = useState(false);
  const [reason, setReason] = useState('');
  const [details, setDetails] = useState('');
  const [error, setError] = useState('');

  const openReport = () => {
    menu.close();
    setReason('');
    setDetails('');
    setError('');
    setIsModalOpen(true);
  };

  const closeModal = () => setIsModalOpen(false);

  const changeReason = (value) => {
    setReason(value);
    setError('');
  };

  const changeDetails = (value) => {
    setDetails(value);
    setError('');
  };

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
        onSuccess: closeModal,
        // El toast queda detrás del fondo del modal, en una zona inerte: el error se repite dentro.
        onError: (requestError) => setError(requestError?.message || 'No se ha podido enviar el reporte.'),
      }
    );
  };

  // Es un menú: al abrirse, el foco pasa a su opción.
  useEffect(() => {
    if (menu.isOpen) menu.panelRef.current?.querySelector('[role="menuitem"]')?.focus();
  }, [menu.isOpen, menu.panelRef]);

  return {
    state: {
      isMenuOpen: menu.isOpen,
      isMenuMounted: menu.isPanelMounted,
      isModalOpen,
      reason,
      details,
      error,
      isPending: createReport.isPending,
    },
    actions: { openReport, closeModal, changeReason, changeDetails, submit },
    refs: { containerRef: menu.containerRef, buttonRef: menu.triggerRef },
    triggerProps: menu.triggerProps,
    panelProps: menu.panelProps,
  };
};
