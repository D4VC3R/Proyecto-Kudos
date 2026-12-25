import { NavLink } from 'react-router-dom';
import { CircleUser, LogOut } from 'lucide-react';
import { twMerge } from '../../lib/twMerge.js';
import { FOCUS_RING } from '../ui/styles.js';
import { BOTTOM_NAV_ITEM, NAV_ACTIVE } from './headerStyles.js';
import { usePopover } from '../ui/popover/usePopover.js';
import { useMyKudosGroups } from './useMyKudosGroups.js';
import { useLogout } from '../../features/auth/useAuthMutations.js';

const ROW = `flex min-h-12 w-full items-center gap-2.5 rounded-sm px-1 text-left text-body font-medium text-ink ${FOCUS_RING}`;

// «Mi Kudos» en la barra inferior y la hoja que abre encima de ella. Es navegación, no un menú: sin `role="menu"` ni
// flechas, se recorre con Tab y no atrapa el foco (al salir, se cierra).
const MyKudosSheet = ({ isActive }) => {
  const groups = useMyKudosGroups({ isMobile: true });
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
          {groups.map(({ title, items }) => (
            <div key={title} className="mb-4">
              <p aria-hidden="true" className="px-1 text-caption font-semibold text-ink-muted">{title}</p>
              <ul aria-label={title} className="grid divide-y divide-line">
                {items.map(({ label, to, icon: Icon, end }) => (
                  <li key={to}>
                    <NavLink to={to} end={end} onClick={close} className={({ isActive: isCurrent }) => twMerge(ROW, isCurrent && NAV_ACTIVE)}>
                      <Icon size={20} aria-hidden="true" />
                      {label}
                    </NavLink>
                  </li>
                ))}
              </ul>
            </div>
          ))}
          <button type="button" onClick={() => logout()} disabled={isPending} className={ROW}>
            <LogOut size={20} aria-hidden="true" />
            Cerrar sesión
          </button>
        </div>
      )}
    </div>
  );
};

export default MyKudosSheet;
