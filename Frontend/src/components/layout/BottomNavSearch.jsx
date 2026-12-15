import React, { useEffect, useRef } from 'react';
import { Search } from 'lucide-react';
import GlobalSearch from './GlobalSearch.jsx';
import { BOTTOM_NAV_ITEM } from './headerStyles.js';
import { usePopover } from '../../hooks/common/usePopover.js';
import { useSearchShortcut } from '../../hooks/common/useSearchShortcut.js';

// «Buscar» de la barra inferior: abre el buscador global bajo la cabecera, lejos del teclado en pantalla, ya enfocado.
const BottomNavSearch = ({ isActive }) => {
  const inputRef = useRef(null);
  const { isOpen, isPanelMounted, open, close, containerRef, triggerRef, triggerProps, panelProps } = usePopover({ placement: 'sheet' });

  // Al abrirse, un popover enfoca por sí mismo el campo con `autofocus`, dentro del toque: iOS no saca el teclado si el
  // foco llega más tarde. React no escribe ese atributo con `autoFocus`.
  useEffect(() => {
    if (isPanelMounted) inputRef.current?.setAttribute('autofocus', '');
  }, [isPanelMounted]);

  // Sin popover, el campo se monta al abrir.
  useEffect(() => {
    if (isOpen) inputRef.current?.focus();
  }, [isOpen]);

  useSearchShortcut(triggerRef, () => {
    open();
    inputRef.current?.focus();
  });

  return (
    <div ref={containerRef} className="h-full">
      <button {...triggerProps} type="button" aria-current={isActive ? 'true' : undefined} className={BOTTOM_NAV_ITEM}>
        <Search size={20} aria-hidden="true" />
        Buscar
      </button>

      {isPanelMounted && (
        <div
          {...panelProps}
          className="fixed inset-x-0 bottom-auto top-16 max-h-sheet w-full overflow-y-auto border-b border-line bg-surface px-4 py-3 shadow-raised"
        >
          <GlobalSearch inputRef={inputRef} onNavigate={close} inline />
        </div>
      )}
    </div>
  );
};

export default BottomNavSearch;
