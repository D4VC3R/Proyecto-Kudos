import React from 'react';
import { NavLink } from 'react-router-dom';
import { CircleUser, LogOut } from 'lucide-react';
import { twMerge } from '../../lib/twMerge.js';
import { BOTTOM_NAV_ITEM, FOCUS_RING, NAV_ACTIVE } from './headerStyles.js';
import { usePopover } from '../../hooks/common/usePopover.js';
import { useMyKudosItems } from '../../hooks/common/useMyKudosItems.js';
import { useLogout } from '../../hooks/auth/useAuthMutations.js';

const ROW = `flex min-h-12 w-full items-center gap-2.5 rounded-sm px-1 text-left text-body font-medium text-ink ${FOCUS_RING}`;

// «Mi Kudos» en la barra inferior y la hoja que abre encima de ella. Es navegación, no un menú: sin `role="menu"` ni
// flechas, se recorre con Tab y no atrapa el foco (al salir, se cierra).
const MyKudosSheet = ({ isActive }) => {
  const items = useMyKudosItems();
  const { mutate: logout, isPending } = useLogout();
  const { isPanelMounted, close, containerRef, triggerProps, panelProps } = usePopover({ placement: 'sheet' });

  return (
    <div ref={containerRef} className="h-full">
      <button {...triggerProps} type="button" aria-current={isActive ? 'true' : undefined} className={BOTTOM_NAV_ITEM}>
        <CircleUser size={20} aria-hidden="true" />
        Mi Kudos
      </button>

      {isPanelMounted && (
        <div
          {...panelProps}
          className="fixed inset-x-0 bottom-mobile-nav top-auto max-h-sheet w-full overflow-y-auto rounded-t-md border-t border-line bg-surface px-4 py-3 shadow-raised"
        >
          <ul aria-label="Mi Kudos" className="grid divide-y divide-line">
            {items.map(({ name, path, icon: Icon, end }) => (
              <li key={path}>
                <NavLink to={path} end={end} onClick={close} className={({ isActive: isCurrent }) => twMerge(ROW, isCurrent && NAV_ACTIVE)}>
                  <Icon size={20} aria-hidden="true" />
                  {name}
                </NavLink>
              </li>
            ))}
            <li>
              <button type="button" onClick={() => logout()} disabled={isPending} className={ROW}>
                <LogOut size={20} aria-hidden="true" />
                Cerrar sesión
              </button>
            </li>
          </ul>
        </div>
      )}
    </div>
  );
};

export default MyKudosSheet;
