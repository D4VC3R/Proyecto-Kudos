import { useEffect, useRef } from 'react';
import { Link, NavLink } from 'react-router-dom';
import { LogOut } from 'lucide-react';
import KudosBadge from '../ui/KudosBadge.jsx';
import Avatar from '../ui/Avatar.jsx';
import { FOCUS_RING, MENU_ITEM } from '../ui/styles.js';
import { twMerge } from '../../lib/twMerge.js';
import { useMediaQuery } from '../../hooks/useMediaQuery.js';
import { useMyKudosGroups } from './useMyKudosGroups.js';
import { usePopover } from '../ui/popover/usePopover.js';
import { useLogout } from '../../features/auth/useAuthMutations.js';
import { useMinimalProfile } from '../../features/profile/useUserQueries.js';
import { useSessionStore } from '../../store/useSessionStore.js';
import { focusMenuItem, handleMenuArrows } from '../ui/popover/menu.js';

// Filas más bajas que las de los demás menús: son muchas, y así caben casi todas a la vez.
const ITEM = twMerge(MENU_ITEM, 'py-1.5');
const PILL = `inline-flex h-10 shrink-0 items-center gap-2 rounded-full border border-line bg-surface pl-1.5 pr-2 hover:border-line-strong ${FOCUS_RING}`;

const PillContent = ({ name, kudos, rank, avatar }) => (
  <>
    <Avatar src={avatar} className="hidden h-7 w-7 md:block" />
    <span className="hidden max-w-40 truncate text-small font-semibold text-ink xl:inline">{name}</span>
    <KudosBadge value={kudos} showGain />
    <span className="text-caption font-semibold tabular-nums text-ink-muted">#{rank ?? '-'}</span>
  </>
);

// «Mi Kudos» en escritorio: la píldora y su menú, con las páginas personales y el cierre de sesión.
// Es un botón de menú: se maneja con el teclado como tal (flechas, Inicio, Fin, Escape).
const MyKudosMenu = ({ name, kudos, rank, avatar, label }) => {
  const groups = useMyKudosGroups();
  const { mutate: logout, isPending } = useLogout();
  const { isOpen, isPanelMounted, open: openPopover, close, containerRef, triggerRef, triggerProps, panelProps } = usePopover();
  const menuRef = useRef(null);
  // Qué elemento recibe el foco al abrir: el primero (clic, Intro, Espacio y ↓) o el último (↑). Intro, Espacio y el
  // clic los atiende el navegador (el botón abre el popover), así que tras cada apertura vuelve a ser el primero.
  const initialFocus = useRef('first');

  useEffect(() => {
    if (!isOpen) return;
    focusMenuItem(menuRef.current, initialFocus.current);
    initialFocus.current = 'first';
  }, [isOpen]);

  const open = (which) => {
    if (isOpen) {
      focusMenuItem(menuRef.current, which);
      return;
    }
    initialFocus.current = which;
    openPopover();
  };

  const handleButtonKeyDown = (e) => {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      open(e.key === 'ArrowUp' ? 'last' : 'first');
    }
  };

  const handleMenuKeyDown = (e) => {
    if (e.key === 'Tab') {
      // El panel se oculta: el foco pasa antes a la píldora para que el Tab siga desde ella.
      close();
      triggerRef.current?.focus();
      return;
    }
    // Un enlace solo responde a Intro; en un menú también se activa con Espacio.
    if (e.key === ' ' && document.activeElement?.tagName === 'A') {
      e.preventDefault();
      document.activeElement.click();
      return;
    }
    handleMenuArrows(e);
  };

  return (
    <div ref={containerRef} className="relative">
      <button
        {...triggerProps}
        type="button"
        onKeyDown={handleButtonKeyDown}
        aria-haspopup="menu"
        aria-label={`${label}. Abrir Mi Kudos`}
        className={PILL}
      >
        <PillContent name={name} kudos={kudos} rank={rank} avatar={avatar} />
      </button>

      {isPanelMounted && (
        <div
          {...panelProps}
          className="absolute right-0 top-full z-50 mt-2 max-h-sheet w-64 overflow-y-auto rounded-md border border-line bg-surface p-1.5 shadow-raised"
        >
          <div className="grid gap-1.5 p-2.5">
            <p className="truncate text-small font-semibold text-ink">{name}</p>
            <div className="flex items-center gap-2">
              <KudosBadge value={kudos} />
              <span className="text-caption text-ink-muted">
                {rank ? `#${rank} del ranking` : 'Sin posición en el ranking'}
              </span>
            </div>
          </div>

          <div ref={menuRef} role="menu" tabIndex={-1} aria-label="Mi Kudos" onKeyDown={handleMenuKeyDown} className="grid gap-0.5">
            {groups.map(({ title, items }) => (
              <div key={title} role="group" aria-label={title} className="grid gap-0.5">
                <p aria-hidden="true" className="px-2.5 pb-0.5 pt-2 text-caption font-semibold text-ink-muted">{title}</p>
                {items.map(({ label: itemLabel, to, icon: Icon, end }) => (
                  <NavLink
                    key={to}
                    to={to}
                    end={end}
                    role="menuitem"
                    tabIndex={-1}
                    onClick={close}
                    className={`${ITEM} aria-[current=page]:font-semibold`}
                  >
                    <Icon size={18} aria-hidden="true" />
                    {itemLabel}
                  </NavLink>
                ))}
              </div>
            ))}
            <div role="separator" className="my-1.5 border-t border-line" />
            <button
              type="button"
              role="menuitem"
              tabIndex={-1}
              onClick={() => logout()}
              disabled={isPending}
              className={ITEM}
            >
              <LogOut size={18} aria-hidden="true" />
              Cerrar sesión
            </button>
          </div>
        </div>
      )}
    </div>
  );
};

// Píldora de la cabecera (nombre, kudos y posición). En escritorio abre «Mi Kudos»; en el móvil esa hoja está en la barra
// inferior, y la píldora solo enseña los kudos y lleva a «Tus kudos». Se monta una de las dos, y no las dos con `hidden`,
// para que el «+N» de los kudos no se duplique.
const UserMenu = () => {
  const user = useSessionStore((state) => state.user);
  const { data: profile } = useMinimalProfile();
  const isDesktop = useMediaQuery('(min-width: 48rem)');

  const name = user?.name || 'Mi cuenta';
  const kudos = user?.total_kudos ?? 0;
  const rank = profile?.ranking_position || null;
  const label = `${name}: ${kudos} kudos, posición ${rank ?? 'sin posición'}`;
  const pill = { name, kudos, rank, avatar: profile?.avatar };

  if (isDesktop) return <MyKudosMenu {...pill} label={label} />;
  return (
    <Link to="/tus-kudos" aria-label={`${label}. Ver tus kudos`} className={PILL}>
      <PillContent {...pill} />
    </Link>
  );
};

export default UserMenu;
