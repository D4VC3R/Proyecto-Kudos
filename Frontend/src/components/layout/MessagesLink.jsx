import React from 'react';
import { Link } from 'react-router-dom';
import { MessageCircle } from 'lucide-react';
import { ICON_BUTTON } from './headerStyles.js';
import UnreadBadge from './UnreadBadge.jsx';
import { useUnreadMessages } from '../../features/chat/useUnreadMessages.js';

// Acceso a los mensajes privados de la cabecera, con los que hay sin leer.
const MessagesLink = () => {
  const { data: unreadCount = 0 } = useUnreadMessages();

  return (
    <Link
      to="/mensajes"
      aria-label={unreadCount > 0 ? `Mensajes, ${unreadCount} sin leer` : 'Mensajes'}
      title="Mensajes"
      className={ICON_BUTTON}
    >
      <MessageCircle size={18} aria-hidden="true" />
      <UnreadBadge count={unreadCount} />
    </Link>
  );
};

export default MessagesLink;
