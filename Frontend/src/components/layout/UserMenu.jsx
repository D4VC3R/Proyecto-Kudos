import React, { useEffect, useRef } from 'react';
import { Link } from 'react-router-dom';
import { LogOut, ShieldPlus, User, UserCircle } from 'lucide-react';
import KudosBadge from '../ui/KudosBadge.jsx';
import StorageImage from '../ui/StorageImage.jsx';
import ThemePicker from './ThemePicker.jsx';
import { FOCUS_RING, MENU_ITEM } from './headerStyles.js';
import { usePopover } from '../../hooks/common/usePopover.js';
import { useLogout } from '../../hooks/auth/useAuthMutations.js';
import { useMinimalProfile } from '../../hooks/users/useUserQueries.js';
import { selectIsAdmin, useSessionStore } from '../../store/useSessionStore.js';

const ITEMS = '[role^="menuitem"]:not([disabled])';

const focusItem = (menu, which) => {
  const items = menu?.querySelectorAll(ITEMS);
  if (items?.length) items[which === 'last' ? items.length - 1 : 0].focus();
};

// Píldora de la cabecera (nombre, kudos y posición) y su menú: perfil, administración, tema y cierre de sesión.
// Es un botón de menú: se maneja con el teclado como tal (flechas, Inicio, Fin, Escape).
const UserMenu = () => {
  const user = useSessionStore((state) => state.user);
  const isAdmin = useSessionStore(selectIsAdmin);
  const { data: profile } = useMinimalProfile();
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

  const name = user?.name || 'Mi cuenta';
  const kudos = user?.total_kudos ?? 0;
  const rank = profile?.ranking_position || null;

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
        aria-label={`${name}: ${kudos} kudos, posición ${rank ?? 'sin posición'}. Abrir menú de usuario`}
        className={`inline-flex h-10 items-center gap-2 rounded-full border border-line bg-surface pl-1.5 pr-2 hover:border-line-strong ${FOCUS_RING}`}
      >
        <span className="hidden h-7 w-7 shrink-0 place-items-center overflow-hidden rounded-full md:grid">
          <StorageImage src={profile?.avatar} alt="" className="h-full w-full" fallbackIcon={UserCircle} />
        </span>
        <span className="hidden max-w-40 truncate text-small font-semibold text-ink xl:inline">{name}</span>
        <KudosBadge value={kudos} showGain />
        <span className="text-caption font-semibold tabular-nums text-ink-muted">#{rank ?? '-'}</span>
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

          <div ref={menuRef} role="menu" tabIndex={-1} aria-label="Menú de usuario" onKeyDown={handleMenuKeyDown} className="grid gap-0.5">
            <Link to="/profile" role="menuitem" tabIndex={-1} onClick={close} className={MENU_ITEM}>
              <User size={18} aria-hidden="true" />
              Mi perfil
            </Link>
            {isAdmin && (
              <Link to="/admin" role="menuitem" tabIndex={-1} onClick={close} className={MENU_ITEM}>
                <ShieldPlus size={18} aria-hidden="true" />
                Administración
              </Link>
            )}
            <div role="separator" className="my-1.5 border-t border-line" />
            <ThemePicker variant="menu" />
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

export default UserMenu;
