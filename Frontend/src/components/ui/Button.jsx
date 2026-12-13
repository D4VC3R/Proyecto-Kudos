import React from 'react';
import clsx from 'clsx';
import { twMerge } from '../../lib/twMerge.js';
import { Loader2 } from 'lucide-react';

const BASE = 'inline-flex items-center justify-center gap-2 rounded-sm border border-transparent font-semibold leading-tight transition-colors';

// Foco común de todos los controles: anillo del color de acento con separación.
const FOCUS = 'focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-offset-2';

const DISABLED = 'disabled:cursor-not-allowed disabled:opacity-50 aria-disabled:pointer-events-none aria-disabled:opacity-50';

const NEW_VARIANTS = {
  primary: 'bg-accent text-on-accent hover:bg-accent/90',
  secondary: 'border-line-strong bg-surface text-ink hover:border-ink aria-pressed:border-ink aria-pressed:bg-line/50',
  ghost: 'text-ink hover:bg-line/60 aria-pressed:bg-line/50',
  // No hay token `on-danger`: el texto usa el fondo de la página.
  danger: 'bg-danger text-canvas hover:bg-danger/90',
  link: 'text-accent underline decoration-1 underline-offset-4 hover:decoration-2',
};

const NEW_SIZES = {
  md: 'min-h-11 px-4 text-small',
  lg: 'min-h-14 px-5 text-body',
};

const Button = React.forwardRef(({
                         as: Component = 'button',
                         children,
                         variant = 'primary',  // primary, secondary, ghost, danger, link
                         size = 'md',          // md, lg
                         isLoading = false,    // Encapsulamos la lógica del spinner
                         isFullWidth = false,  // Para los botones de formularios
                         className = '',
                         type = 'button',
                         disabled,
                         icon: Icon,
                         ...props
                       }, ref) => {
  const isDisabled = disabled || isLoading;
  const isButton = Component === 'button';

  const styles = clsx(NEW_VARIANTS[variant] || NEW_VARIANTS.primary, variant === 'link' ? '' : (NEW_SIZES[size] || NEW_SIZES.md));

  const elementProps = isButton
    ? {type, disabled: isDisabled}
    : isDisabled
      ? {'aria-disabled': true, tabIndex: -1}
      : {};

  return (
    <Component
      ref={ref}
      className={twMerge(clsx(
        BASE,
        FOCUS,
        DISABLED,
        styles,
        isFullWidth && 'w-full',
        className,
      ))}
      {...elementProps}
      {...props}
    >
      {isLoading && <Loader2 size={18} className="animate-spin shrink-0" />}
      {!isLoading && Icon && <Icon size={18} className="shrink-0" />}
      {children}
    </Component>
  );
});

Button.displayName = 'Button';

export default Button;
