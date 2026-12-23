import clsx from 'clsx';
import { twMerge } from '../../lib/twMerge.js';

// Estilos que comparten varios controles.

// Foco común de todos los controles: anillo del color de acento con separación.
export const FOCUS_RING = 'focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-offset-2';

// Botón cuadrado de solo icono.
export const ICON_BUTTON = `relative inline-grid h-10 w-10 place-items-center rounded-sm border border-transparent text-ink hover:border-line-strong ${FOCUS_RING}`;

// Elemento de un menú desplegable.
export const MENU_ITEM = `flex w-full items-center gap-2.5 rounded-sm p-2.5 text-left text-small text-ink hover:bg-line/60 ${FOCUS_RING}`;

// Campos de formulario: etiqueta, ayuda, error y control.
export const FIELD_LABEL = 'text-small font-semibold text-ink';
export const FIELD_HINT = 'mt-1 block text-caption text-ink-muted';
export const FIELD_ERROR = 'mt-1 block text-caption text-danger';

export const fieldControlClass = ({ hasIcon, hasError, className }) => twMerge(clsx(
  'block w-full rounded-sm border border-line-strong bg-surface pr-3 text-body text-ink placeholder:text-ink-muted transition-colors disabled:cursor-not-allowed disabled:opacity-50',
  FOCUS_RING,
  hasIcon ? 'pl-9' : 'pl-3',
  hasError && 'border-danger',
  className,
));
