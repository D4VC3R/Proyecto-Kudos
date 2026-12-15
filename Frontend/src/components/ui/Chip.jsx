import React from 'react';
import clsx from 'clsx';
import { twMerge } from '../../lib/twMerge.js';

// Etiqueta de un atributo de un ítem (género, año, país…). Es solo texto salvo con `as` (p. ej. `Link`), que la hace
// interactiva y la distingue con un borde y un texto más marcados.
const Chip = ({ as: Component = 'span', className, children, ...props }) => (
  <Component
    className={twMerge(clsx(
      'inline-flex items-center whitespace-nowrap rounded-full border border-line px-2 py-0.5 text-caption text-ink-muted',
      Component !== 'span' && 'min-h-6 border-line-strong text-ink transition-colors hover:border-ink focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-offset-2',
      className,
    ))}
    {...props}
  >
    {children}
  </Component>
);

export default Chip;
