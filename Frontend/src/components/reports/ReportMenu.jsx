import React, { useId } from 'react';
import { Ban, Flag, MoreHorizontal } from 'lucide-react';
import clsx from 'clsx';
import Button from '../ui/Button.jsx';
import ReportModal from './ReportModal.jsx';
import BlockUserModal from '../users/BlockUserModal.jsx';
import { MENU_ITEM } from '../layout/headerStyles.js';
import { useReportMenu } from '../../hooks/reports/useReportMenu.js';
import { handleMenuArrows } from '../../lib/menu.js';

// Menú "⋯" de un contenido: «Reportar» y, con `user` ({id, name}), «Bloquear» a esa persona. `type`: comment | list |
// user. Sin popover, el panel se coloca respecto al contenedor padre, que debe ser `relative`.
const ReportMenu = ({ type, id, label, user, onBlocked }) => {
  const { state, actions, refs, triggerProps, panelProps } = useReportMenu({ type, id });
  const buttonId = useId();

  return (
    <div ref={refs.containerRef} className="relative">
      <Button
        {...triggerProps}
        id={buttonId}
        variant="ghost"
        icon={MoreHorizontal}
        className="min-h-9 w-9 px-0"
        aria-label={`Más opciones del ${label}`}
        aria-haspopup="menu"
      />

      {state.isMenuMounted && (
        <div
          {...panelProps}
          role="menu"
          aria-labelledby={buttonId}
          tabIndex={-1}
          onKeyDown={handleMenuArrows}
          className="absolute right-0 top-full z-20 mt-1 w-44 rounded-md border border-line bg-surface p-1.5 shadow-raised"
        >
          <button
            type="button"
            role="menuitem"
            tabIndex={-1}
            onClick={actions.openReport}
            className={clsx(MENU_ITEM, 'font-semibold')}
          >
            <Flag size={16} className="shrink-0" aria-hidden="true" />
            Reportar
          </button>
          {user && (
            <button
              type="button"
              role="menuitem"
              tabIndex={-1}
              onClick={actions.openBlock}
              className={clsx(MENU_ITEM, 'font-semibold')}
            >
              <Ban size={16} className="shrink-0" aria-hidden="true" />
              Bloquear
            </button>
          )}
        </div>
      )}

      <ReportModal
        isOpen={state.isModalOpen}
        returnFocusRef={refs.buttonRef}
        onClose={actions.closeModal}
        onSubmit={actions.submit}
        isPending={state.isPending}
        reason={state.reason}
        details={state.details}
        error={state.error}
        onReasonChange={actions.changeReason}
        onDetailsChange={actions.changeDetails}
      />
      {user && (
        <BlockUserModal
          user={user}
          isOpen={state.isBlockOpen}
          returnFocusRef={refs.buttonRef}
          onClose={actions.closeBlock}
          onBlocked={onBlocked}
        />
      )}
    </div>
  );
};

export default ReportMenu;
