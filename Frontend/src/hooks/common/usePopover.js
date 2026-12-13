import { useCallback, useEffect, useId, useRef, useState } from 'react';
import { menuPosition, sheetPosition, supportsInvokerCommands, supportsPopover } from '../../lib/popover.js';
import { useDismiss } from './useDismiss.js';

const HAS_POPOVER = supportsPopover();
const HAS_INVOKERS = HAS_POPOVER && supportsInvokerCommands();
// El mismo aire que los laterales de la página en el móvil (`px-4`).
const VIEWPORT_MARGIN = 16;

// En la capa superior el panel ya no se coloca respecto a su contenedor: va `fixed`, con coordenadas del viewport.
// Los estilos en línea ganan a las clases de posición del panel, que quedan para cuando no hay popover.
const place = (panel, trigger, placement, gap) => {
  if (!panel || !trigger) return;
  const viewport = { width: document.documentElement.clientWidth, height: window.innerHeight };
  // Se mide desde la esquina: con `left` y `top` en `auto`, Firefox y Safari lo dejan en su posición estática (junto a
  // su botón) y un panel de ancho `fit-content` mediría solo el hueco que queda hasta el borde derecho.
  Object.assign(panel.style, { position: 'fixed', inset: 'auto', margin: '0', left: '0px', top: '0px' });

  if (placement === 'sheet') {
    const header = trigger.closest('[data-site-header]') ?? trigger;
    const { left, top, width } = sheetPosition({ anchor: header.getBoundingClientRect(), viewport });
    Object.assign(panel.style, { left: `${left}px`, top: `${top}px`, width: `${width}px` });
    return;
  }

  // El ancho máximo va antes de medir: en un móvil estrecho el panel se encoge en vez de salirse.
  panel.style.maxWidth = `${viewport.width - 2 * VIEWPORT_MARGIN}px`;
  const { left, top } = menuPosition({
    anchor: trigger.getBoundingClientRect(),
    panel: { width: panel.offsetWidth, height: panel.offsetHeight },
    viewport,
    gap,
    margin: VIEWPORT_MARGIN,
  });
  Object.assign(panel.style, { left: `${left}px`, top: `${top}px` });
};

// Desplegable sobre `popover="auto"`: el navegador lo pone en la capa superior (no lo recorta un `overflow` ni compite
// por `z-index`) y lo cierra con un clic fuera y con Escape. El botón lo abre con `commandfor`/`command` o, donde aún no
// existen, con `popovertarget`. Sin popover, el panel se monta y se desmonta con estado de React y `useDismiss` hace el
// clic fuera y Escape. En los dos casos se cierra cuando el foco sale del contenedor (el botón y el panel).
//
// `placement`: `menu` (bajo el botón) o `sheet` (a todo el ancho bajo la cabecera). Uso: `triggerProps` en el botón,
// `panelProps` en el panel, que va justo después del botón y solo se pinta si `isPanelMounted`, y `containerRef` en el
// elemento que envuelve a los dos.
export const usePopover = ({ placement = 'menu', gap = 8 } = {}) => {
  const id = useId();
  const [isOpen, setIsOpen] = useState(false);
  const containerRef = useRef(null);
  const triggerRef = useRef(null);
  const panelRef = useRef(null);

  const open = useCallback(() => {
    const panel = panelRef.current;
    if (!HAS_POPOVER) setIsOpen(true);
    else if (panel && !panel.matches(':popover-open')) panel.showPopover({ source: triggerRef.current });
  }, []);

  const close = useCallback(() => {
    const panel = panelRef.current;
    if (!HAS_POPOVER) setIsOpen(false);
    else if (panel?.matches(':popover-open')) panel.hidePopover();
  }, []);

  const toggle = useCallback(() => setIsOpen((current) => !current), []);

  const handleBeforeToggle = (event) => {
    const panel = event.currentTarget;
    if (event.newState === 'open') {
      // Hasta colocarlo en `toggle` no se ve: el navegador lo pintaría centrado en la pantalla.
      panel.style.visibility = 'hidden';
    } else if (panel.contains(document.activeElement)) {
      // El navegador devuelve el foco a quien lo tenía al abrir, que no siempre es el botón (en Safari un clic no
      // lo enfoca). Al cerrar desde dentro (Escape, elegir una opción), el foco no se queda en un panel oculto.
      triggerRef.current?.focus();
    }
  };

  const handleToggle = (event) => {
    const isNowOpen = event.newState === 'open';
    if (isNowOpen) {
      place(event.currentTarget, triggerRef.current, placement, gap);
      event.currentTarget.style.visibility = '';
    }
    setIsOpen(isNowOpen);
  };

  // Sin popover: el clic fuera y Escape, a mano.
  useDismiss({ isOpen: !HAS_POPOVER && isOpen, containerRef, onDismiss: close, returnFocusRef: triggerRef });

  // Abierto, sigue a su botón aunque la página o el contenedor se desplacen o cambie el tamaño de la ventana.
  useEffect(() => {
    if (!HAS_POPOVER || !isOpen) return undefined;

    const update = () => place(panelRef.current, triggerRef.current, placement, gap);
    window.addEventListener('resize', update);
    window.addEventListener('scroll', update, { capture: true, passive: true });
    return () => {
      window.removeEventListener('resize', update);
      window.removeEventListener('scroll', update, { capture: true });
    };
  }, [isOpen, placement, gap]);

  // Con Tab el foco sale del panel sin cerrarlo, y no debe quedar abierto tapando la página. No se atrapa el foco: un
  // desplegable no es modal. Se cierra después del cambio de foco para no devolverlo al botón.
  useEffect(() => {
    const container = containerRef.current;
    if (!isOpen || !container) return undefined;

    let timeout;
    const handleFocusOut = (event) => {
      // Sin destino (un clic en una zona que no se enfoca, otra ventana) no cuenta: de eso se ocupa el clic fuera.
      if (!event.relatedTarget || container.contains(event.relatedTarget)) return;
      timeout = setTimeout(close);
    };
    container.addEventListener('focusout', handleFocusOut);
    return () => {
      container.removeEventListener('focusout', handleFocusOut);
      clearTimeout(timeout);
    };
  }, [isOpen, close]);

  const isPanelMounted = HAS_POPOVER || isOpen;

  let invokerProps;
  if (HAS_INVOKERS) invokerProps = { commandfor: id, command: 'toggle-popover' };
  else if (HAS_POPOVER) invokerProps = { popoverTarget: id };
  else invokerProps = { onClick: toggle };

  return {
    isOpen,
    isPanelMounted,
    open,
    close,
    containerRef,
    triggerRef,
    panelRef,
    triggerProps: {
      ref: triggerRef,
      'aria-expanded': isOpen,
      'aria-controls': isPanelMounted ? id : undefined,
      ...invokerProps,
    },
    panelProps: HAS_POPOVER
      ? { id, ref: panelRef, popover: 'auto', onBeforeToggle: handleBeforeToggle, onToggle: handleToggle }
      : { id, ref: panelRef },
  };
};
