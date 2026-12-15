// Tipos de `<input>` en los que no se escribe: ahí un atajo no interrumpe nada.
const NON_TEXT_INPUTS = new Set(['button', 'checkbox', 'color', 'file', 'image', 'radio', 'range', 'reset', 'submit']);

/** Indica si en el elemento se escribe texto (un campo, un área de texto o algo con `contenteditable`). */
export const isTextField = (element) => {
  if (!element) return false;
  if (element.isContentEditable || element.tagName === 'TEXTAREA') return true;
  return element.tagName === 'INPUT' && !NON_TEXT_INPUTS.has(element.type);
};

/** Ctrl+K o ⌘K, sin más modificadores y sin contar las repeticiones de mantenerlo pulsado. */
export const isSearchShortcut = ({ key, ctrlKey, metaKey, altKey, shiftKey, repeat }) =>
  key?.toLowerCase() === 'k' && ctrlKey !== metaKey && !altKey && !shiftKey && !repeat;
