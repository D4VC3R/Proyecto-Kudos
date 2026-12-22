import { useEffect, useState } from 'react';
import { useCreateReport } from './useReportMutations.js';
import { usePopover } from '../common/usePopover.js';
import { focusMenuItem } from '../../lib/menu.js';

// Lógica del menú "⋯" de un contenido y de sus modales: reportar y bloquear.
export const useReportMenu = ({ type, id }) => {
  const createReport = useCreateReport();

  const menu = usePopover({ gap: 4 });
  const [isModalOpen, setIsModalOpen] = useState(false);
  const [isBlockOpen, setIsBlockOpen] = useState(false);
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

  const openBlock = () => {
    menu.close();
    setIsBlockOpen(true);
  };

  const closeBlock = () => setIsBlockOpen(false);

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

  // Es un menú: al abrirse, el foco pasa a su primera opción.
  useEffect(() => {
    if (menu.isOpen) focusMenuItem(menu.panelRef.current);
  }, [menu.isOpen, menu.panelRef]);

  return {
    state: {
      isMenuOpen: menu.isOpen,
      isMenuMounted: menu.isPanelMounted,
      isModalOpen,
      isBlockOpen,
      reason,
      details,
      error,
      isPending: createReport.isPending,
    },
    actions: { openReport, closeModal, openBlock, closeBlock, changeReason, changeDetails, submit },
    refs: { containerRef: menu.containerRef, buttonRef: menu.triggerRef },
    triggerProps: menu.triggerProps,
    panelProps: menu.panelProps,
  };
};
