import { useEffect, useState } from 'react';
import { useReportForm } from './useReportForm.js';
import { usePopover } from '../../components/ui/popover/usePopover.js';
import { focusMenuItem } from '../../components/ui/popover/menu.js';

// Lógica del menú "⋯" de un contenido y de sus modales: reportar y bloquear.
export const useReportMenu = ({ type, id }) => {
  const reportForm = useReportForm({ type, id });

  const menu = usePopover({ gap: 4 });
  const [isBlockOpen, setIsBlockOpen] = useState(false);

  const openReport = () => {
    menu.close();
    reportForm.open();
  };

  const openBlock = () => {
    menu.close();
    setIsBlockOpen(true);
  };

  const closeBlock = () => setIsBlockOpen(false);

  // Es un menú: al abrirse, el foco pasa a su primera opción.
  useEffect(() => {
    if (menu.isOpen) focusMenuItem(menu.panelRef.current);
  }, [menu.isOpen, menu.panelRef]);

  return {
    state: {
      isMenuOpen: menu.isOpen,
      isMenuMounted: menu.isPanelMounted,
      isBlockOpen,
    },
    actions: { openReport, openBlock, closeBlock },
    refs: { containerRef: menu.containerRef, buttonRef: menu.triggerRef },
    triggerProps: menu.triggerProps,
    panelProps: menu.panelProps,
    reportModalProps: reportForm.modalProps,
  };
};
