// Popover y los invoker commands son Baseline "newly available": solo se usan como mejora progresiva
// (docs/frontend/arquitectura.md §6). Sin ellos, `usePopover` abre y cierra los desplegables con estado de React.
export const supportsPopover = () => typeof HTMLElement !== 'undefined' && Object.hasOwn(HTMLElement.prototype, 'popover');

export const supportsInvokerCommands = () => typeof HTMLButtonElement !== 'undefined' && 'command' in HTMLButtonElement.prototype;

// Posición (en px del viewport) de un desplegable junto a su botón. Va debajo y alineado por la derecha con él;
// si así se sale por la izquierda, se alinea por la izquierda, y si no cabe debajo pero sí encima, se abre hacia
// arriba. Nunca queda a menos de `margin` de los bordes. Es la alternativa a *anchor positioning*, que aún no es
// Baseline.
export const menuPosition = ({ anchor, panel, viewport, gap = 8, margin = 8 }) => {
  let left = anchor.right - panel.width;
  if (left < margin) left = anchor.left;
  left = Math.max(margin, Math.min(left, viewport.width - margin - panel.width));

  const below = anchor.bottom + gap;
  const above = anchor.top - gap - panel.height;
  const fitsBelow = below + panel.height <= viewport.height - margin;
  const top = !fitsBelow && above >= margin ? above : below;

  return { left, top };
};

// Posición de un panel a todo el ancho justo bajo `anchor` (la cabecera), como el menú móvil.
export const sheetPosition = ({ anchor, viewport }) => ({ left: 0, top: anchor.bottom, width: viewport.width });
