import React, { useEffect, useRef } from 'react';
import { Link, NavLink } from 'react-router-dom';
import { LogOut, UserCircle } from 'lucide-react';
import KudosBadge from '../ui/KudosBadge.jsx';
import StorageImage from '../ui/StorageImage.jsx';
import { FOCUS_RING, MENU_ITEM } from './headerStyles.js';
import { useMediaQuery } from '../../hooks/common/useMediaQuery.js';
import { useMyKudosItems } from '../../hooks/common/useMyKudosItems.js';
import { usePopover } from '../../hooks/common/usePopover.js';
import { useLogout } from '../../hooks/auth/useAuthMutations.js';
import { useMinimalProfile } from '../../hooks/users/useUserQueries.js';
import { useSessionStore } from '../../store/useSessionStore.js';

const ITEMS = '[role^="menuitem"]:not([disabled])';

const focusItem = (menu, which) => {
  const items = menu?.querySelectorAll(ITEMS);
  if (items?.length) items[which === 'last' ? items.length - 1 : 0].focus();
};

const PILL = `inline-flex h-10 shrink-0 items-center gap-2 rounded-full border border-line bg-surface pl-1.5 pr-2 hover:border-line-strong ${FOCUS_RING}`;

const PillContent = ({ name, kudos, rank, avatar }) => (
  <>
    <span className="hidden h-7 w-7 shrink-0 place-items-center overflow-hidden rounded-full md:grid">
      <StorageImage src={avatar} alt="" className="h-full w-full" fallbackIcon={UserCircle} />
    </span>
    <span className="hidden max-w-40 truncate text-small font-semibold text-ink xl:inline">{name}</span>
    <KudosBadge value={kudos} showGain />
    <span className="text-caption font-semibold tabular-nums text-ink-muted">#{rank ?? '-'}</span>
  </>
);

// «Mi Kudos» en escritorio: la píldora y su menú, con las páginas personales y el cierre de sesión.
// Es un botón de menú: se maneja con el teclado como tal (flechas, Inicio, Fin, Escape).
const MyKudosMenu = ({ name, kudos, rank, avatar, label }) => {
  const items = useMyKudosItems();
  const { mutate: logout, isPending } = useLogout();
  const { isOpen, isPanelMounted, open: openPopover, close, containerRef, triggerRef, triggerProps, panelProps } = usePopover();
  const menuRef = useRef(null);
  // Qué elemento recibe el foco al abrir: el primero (clic, Intro, Espacio y ↓) o el último (↑). Intro, Espacio y el
  // clic los atiende el navegador (el botón abre el popover), así que tras cada apertura vuelve a ser el primero.
  const initialFocus = useRef('first');

  useEffect(() => {
    if (!isOpen) return;
    focusItem(menuRef.current, initialFocus.current);
    initialFocus.current = 'first';
  }, [isOpen]);

  const open = (which) => {
    if (isOpen) {
      focusItem(menuRef.current, which);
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
    const items = [...menuRef.current.querySelectorAll(ITEMS)];
    const index = items.indexOf(document.activeElement);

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

    let target;
    if (e.key === 'ArrowDown') target = (index + 1) % items.length;
    else if (e.key === 'ArrowUp') target = (index - 1 + items.length) % items.length;
    else if (e.key === 'Home') target = 0;
    else if (e.key === 'End') target = items.length - 1;
    else return;

    e.preventDefault();
    items[target]?.focus();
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
          className="absolute right-0 top-full z-50 mt-2 w-64 rounded-md border border-line bg-surface p-1.5 shadow-raised"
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
            {items.map(({ name: itemName, path, icon: Icon, end }) => (
              <NavLink
                key={path}
                to={path}
                end={end}
                role="menuitem"
                tabIndex={-1}
                onClick={close}
                className={`${MENU_ITEM} aria-[current=page]:font-semibold`}
              >
                <Icon size={18} aria-hidden="true" />
                {itemName}
              </NavLink>
            ))}
            <div role="separator" className="my-1.5 border-t border-line" />
            <button
              type="button"
              role="menuitem"
              tabIndex={-1}
              onClick={() => logout()}
              disabled={isPending}
              className={MENU_ITEM}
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
// inferior, y la píldora solo enseña los kudos y lleva al perfil. Se monta una de las dos, y no las dos con `hidden`,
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
    <Link to="/profile" aria-label={`${label}. Ver mi perfil`} className={PILL}>
      <PillContent {...pill} />
    </Link>
  );
};

export default UserMenu;
