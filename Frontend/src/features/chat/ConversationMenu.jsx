import React, { useEffect, useId, useState } from 'react';
import { Ban, MoreHorizontal, Unlink } from 'lucide-react';
import clsx from 'clsx';
import { usePopover } from '../../components/ui/popover/usePopover.js';
import { focusMenuItem, handleMenuArrows } from '../../components/ui/popover/menu.js';
import BreakConnectionModal from '../connections/BreakConnectionModal.jsx';
import { MENU_ITEM } from '../../components/layout/headerStyles.js';
import Button from '../../components/ui/Button.jsx';
import BlockUserModal from '../moderation/BlockUserModal.jsx';

/**
 * Menú «⋯» de una conversación: romper la conexión o bloquear a la otra persona.
 *
 * @param {object} props
 * @param {{id: string, name: string}} props.partner
 * @param {() => void} props.onClosed Se llama al hacer cualquiera de las dos, que cierran la conversación.
 */
const ConversationMenu = ({ partner, onClosed }) => {
  const menu = usePopover({ gap: 4 });
  const [openModal, setOpenModal] = useState(null);
  const buttonId = useId();

  useEffect(() => {
    if (menu.isOpen) focusMenuItem(menu.panelRef.current);
  }, [menu.isOpen, menu.panelRef]);

  const options = [
    { label: 'Romper conexión', icon: Unlink, modal: 'break' },
    { label: 'Bloquear', icon: Ban, modal: 'block' },
  ];

  return (
    <div ref={menu.containerRef} className="relative">
      <Button
        {...menu.triggerProps}
        id={buttonId}
        variant="ghost"
        icon={MoreHorizontal}
        className="w-11 px-0"
        aria-label={`Más opciones de la conversación con ${partner.name}`}
        aria-haspopup="menu"
      />
      {menu.isPanelMounted && (
        <div
          {...menu.panelProps}
          role="menu"
          aria-labelledby={buttonId}
          tabIndex={-1}
          onKeyDown={handleMenuArrows}
          className="absolute right-0 top-full z-20 mt-1 w-52 rounded-md border border-line bg-surface p-1.5 shadow-raised"
        >
          {options.map(({ label, icon: Icon, modal }) => (
            <button
              key={label}
              type="button"
              role="menuitem"
              tabIndex={-1}
              onClick={() => {
                menu.close();
                setOpenModal(modal);
              }}
              className={clsx(MENU_ITEM, 'font-semibold')}
            >
              <Icon size={16} className="shrink-0" aria-hidden="true" />
              {label}
            </button>
          ))}
        </div>
      )}

      <BreakConnectionModal
        person={openModal === 'break' ? partner : null}
        onClose={() => setOpenModal(null)}
        onBroken={onClosed}
        returnFocusRef={menu.triggerRef}
      />
      <BlockUserModal
        user={partner}
        isOpen={openModal === 'block'}
        onClose={() => setOpenModal(null)}
        onBlocked={onClosed}
        returnFocusRef={menu.triggerRef}
      />
    </div>
  );
};

export default ConversationMenu;
