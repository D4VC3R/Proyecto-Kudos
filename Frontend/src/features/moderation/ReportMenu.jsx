import { useState } from 'react';
import { Ban, Flag } from 'lucide-react';
import OptionsMenu from '../../components/ui/popover/OptionsMenu.jsx';
import BlockUserModal from './BlockUserModal.jsx';
import ReportModal from './ReportModal.jsx';
import { useReportForm } from './useReportForm.js';

// Menú "⋯" de un contenido: «Reportar» y, con `user` ({id, name}), «Bloquear» a esa persona. `type`: comment | list | user.
// `label`: de qué son las opciones, con su artículo («de la lista»).
const ReportMenu = ({ type, id, label, user, onBlocked }) => {
  const reportForm = useReportForm({ type, id });
  const [isBlockOpen, setIsBlockOpen] = useState(false);

  return (
    <OptionsMenu
      label={`Más opciones ${label}`}
      buttonClassName="min-h-9 w-9"
      panelClassName="w-44"
      options={[
        { label: 'Reportar', icon: Flag, onSelect: reportForm.open },
        ...(user ? [{ label: 'Bloquear', icon: Ban, onSelect: () => setIsBlockOpen(true) }] : []),
      ]}
    >
      {(triggerRef) => (
        <>
          <ReportModal {...reportForm.modalProps} returnFocusRef={triggerRef} />
          {user && (
            <BlockUserModal
              user={user}
              isOpen={isBlockOpen}
              returnFocusRef={triggerRef}
              onClose={() => setIsBlockOpen(false)}
              onBlocked={onBlocked}
            />
          )}
        </>
      )}
    </OptionsMenu>
  );
};

export default ReportMenu;
