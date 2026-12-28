/** Lleva el foco a `element` si se ha perdido porque su dueño ha desaparecido; si el usuario ya lo tiene en otro sitio, no lo mueve. */
export const recoverFocus = (element) => {
  if (document.activeElement === document.body) element?.focus({ preventScroll: true });
};

/** Lleva el foco al contenido de la página, para cuando desaparece un bloque entero con el botón pulsado. */
export const focusContent = () => document.getElementById('contenido').focus({ preventScroll: true });
