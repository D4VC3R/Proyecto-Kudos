const ITEMS = '[role^="menuitem"]:not([disabled])';

/** Enfoca la primera opción de un `role="menu"` o, con `which = 'last'`, la última. */
export const focusMenuItem = (menu, which = 'first') => {
  const items = menu?.querySelectorAll(ITEMS);
  if (items?.length) items[which === 'last' ? items.length - 1 : 0].focus();
};

/** `onKeyDown` de un `role="menu"`: las flechas recorren sus opciones en bucle; Inicio y Fin van a los extremos. */
export const handleMenuArrows = (event) => {
  const items = [...event.currentTarget.querySelectorAll(ITEMS)];
  const index = items.indexOf(document.activeElement);

  let target;
  if (event.key === 'ArrowDown') target = (index + 1) % items.length;
  else if (event.key === 'ArrowUp') target = (index - 1 + items.length) % items.length;
  else if (event.key === 'Home') target = 0;
  else if (event.key === 'End') target = items.length - 1;
  else return;

  event.preventDefault();
  items[target]?.focus();
};
