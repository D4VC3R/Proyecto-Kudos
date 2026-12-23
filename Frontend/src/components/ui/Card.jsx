import clsx from 'clsx';
import { twMerge } from '../../lib/twMerge.js';
import { FOCUS_RING } from './styles.js';

// Contenedor con borde. `interactive` es para tarjetas enteras que son un enlace o un botón (`as={Link}`).
const VARIANTS = {
  outline: 'rounded-md border border-line bg-surface p-4',
  interactive: `rounded-md border border-line bg-surface p-4 block transition-colors hover:border-ink ${FOCUS_RING}`,
};

const Card = ({ as: Component = 'div', variant = 'outline', className, ...props }) => (
  <Component className={twMerge(clsx(VARIANTS[variant], className))} {...props} />
);

export default Card;
