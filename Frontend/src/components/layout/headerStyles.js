// Estilos que comparten los controles de la cabecera, «Mi Kudos», la barra inferior y el pie.
export const FOCUS_RING = 'focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-offset-2';

// Botón cuadrado de solo icono.
export const ICON_BUTTON = `relative inline-grid h-10 w-10 place-items-center rounded-sm border border-transparent text-ink hover:border-line-strong ${FOCUS_RING}`;

// Elemento de un menú desplegable.
export const MENU_ITEM = `flex w-full items-center gap-2.5 rounded-sm p-2.5 text-left text-small text-ink hover:bg-line/60 ${FOCUS_RING}`;

// Destino de la barra inferior. El activo se distingue por el filete de arriba, no solo por el color. El anillo va por
// dentro: por fuera lo cortaría el borde de la pantalla.
export const BOTTOM_NAV_ITEM = 'flex h-full w-full flex-col items-center justify-center gap-0.5 border-t-2 border-transparent text-caption font-medium text-ink-muted aria-[current]:border-accent aria-[current]:font-semibold aria-[current]:text-ink focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-inset';

// Enlace de navegación de la página actual.
export const NAV_ACTIVE = 'text-ink underline decoration-accent decoration-2 underline-offset-8';
