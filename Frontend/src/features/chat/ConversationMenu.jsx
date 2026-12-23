import { useState } from 'react';
import { Ban, Unlink } from 'lucide-react';
import OptionsMenu from '../../components/ui/popover/OptionsMenu.jsx';
import BreakConnectionModal from '../connections/BreakConnectionModal.jsx';
import BlockUserModal from '../moderation/BlockUserModal.jsx';

/**
 * Menú «⋯» de una conversación: romper la conexión o bloquear a la otra persona.
 *
 * @param {object} props
 * @param {{id: string, name: string}} props.partner
 * @param {() => void} props.onClosed Se llama al hacer cualquiera de las dos, que cierran la conversación.
 */
const ConversationMenu = ({ partner, onClosed }) => {
  const [openModal, setOpenModal] = useState(null);
  const closeModal = () => setOpenModal(null);

  return (
    <OptionsMenu
      label={`Más opciones de la conversación con ${partner.name}`}
      buttonClassName="w-11"
      panelClassName="w-52"
      options={[
        { label: 'Romper conexión', icon: Unlink, onSelect: () => setOpenModal('break') },
        { label: 'Bloquear', icon: Ban, onSelect: () => setOpenModal('block') },
      ]}
    >
      {(triggerRef) => (
        <>
          <BreakConnectionModal
            person={openModal === 'break' ? partner : null}
            onClose={closeModal}
            onBroken={onClosed}
            returnFocusRef={triggerRef}
          />
          <BlockUserModal
            user={partner}
            isOpen={openModal === 'block'}
            onClose={closeModal}
            onBlocked={onClosed}
            returnFocusRef={triggerRef}
          />
        </>
      )}
    </OptionsMenu>
  );
};

export default ConversationMenu;
