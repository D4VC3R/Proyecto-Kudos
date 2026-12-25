import { twMerge } from '../../lib/twMerge.js';
import { formatUnreadCount } from '../../features/notifications/notifications.js';

// Contador de la navegación, por defecto sobre la esquina de un botón. No se lee: el número va en el nombre del control.
const UnreadBadge = ({ count, className }) => {
  const label = formatUnreadCount(count);
  if (!label) return null;

  return (
    <span
      aria-hidden="true"
      className={twMerge(
        'absolute -right-1 -top-1 h-5 min-w-5 rounded-full border-2 border-canvas bg-accent px-1 text-center text-caption font-bold leading-4 text-on-accent',
        className,
      )}
    >
      {label}
    </span>
  );
};

export default UnreadBadge;
