import React from 'react';
import { formatUnreadCount } from '../../features/notifications/notifications.js';

// Contador sobre un botón de la cabecera. No se lee: el número va en el nombre del botón.
const UnreadBadge = ({ count }) => {
  const label = formatUnreadCount(count);
  if (!label) return null;

  return (
    <span
      aria-hidden="true"
      className="absolute -right-1 -top-1 h-5 min-w-5 rounded-full border-2 border-canvas bg-accent px-1 text-center text-caption font-bold leading-4 text-on-accent"
    >
      {label}
    </span>
  );
};

export default UnreadBadge;
