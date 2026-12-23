import { useEffect, useId } from 'react';
import { MoreHorizontal } from 'lucide-react';
import clsx from 'clsx';
import Button from '../Button.jsx';
import { MENU_ITEM } from '../styles.js';
import { focusMenuItem, handleMenuArrows } from './menu.js';
import { usePopover } from './usePopover.js';

/**
 * Menú «⋯» de un elemento. Sin popover, el panel se coloca respecto a su contenedor.
 *
 * @param {object} props
 * @param {string} props.label Nombre accesible del botón.
 * @param {{label: string, icon: React.ComponentType, onSelect: () => void}[]} props.options
 * @param {string} props.buttonClassName Tamaño del botón.
 * @param {string} props.panelClassName Ancho del panel.
 * @param {(triggerRef: React.RefObject<HTMLElement>) => React.ReactNode} props.children Los modales que abren las
 * opciones; al cerrarse devuelven el foco a `triggerRef`, porque la opción ya no está.
 */
const OptionsMenu = ({ label, options, buttonClassName, panelClassName, children }) => {
  const menu = usePopover({ gap: 4 });
  const buttonId = useId();

  useEffect(() => {
    if (menu.isOpen) focusMenuItem(menu.panelRef.current);
  }, [menu.isOpen, menu.panelRef]);

  return (
    <div ref={menu.containerRef} className="relative">
      <Button
        {...menu.triggerProps}
        id={buttonId}
        variant="ghost"
        icon={MoreHorizontal}
        className={clsx('px-0', buttonClassName)}
        aria-label={label}
        aria-haspopup="menu"
      />
      {menu.isPanelMounted && (
        <div
          {...menu.panelProps}
          role="menu"
          aria-labelledby={buttonId}
          tabIndex={-1}
          onKeyDown={handleMenuArrows}
          className={clsx('absolute right-0 top-full z-20 mt-1 rounded-md border border-line bg-surface p-1.5 shadow-raised', panelClassName)}
        >
          {options.map((option) => (
            <button
              key={option.label}
              type="button"
              role="menuitem"
              tabIndex={-1}
              onClick={() => {
                menu.close();
                option.onSelect();
              }}
              className={clsx(MENU_ITEM, 'font-semibold')}
            >
              <option.icon size={16} className="shrink-0" aria-hidden="true" />
              {option.label}
            </button>
          ))}
        </div>
      )}
      {children(menu.triggerRef)}
    </div>
  );
};

export default OptionsMenu;
