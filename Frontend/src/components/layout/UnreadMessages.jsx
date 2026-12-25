import UnreadBadge from './UnreadBadge.jsx';
import { useUnreadMessages } from '../../features/chat/useUnreadMessages.js';

// Mensajes sin leer junto al nombre de un enlace, del que pasan a formar parte. Solo con sesión.
const UnreadMessages = ({ className = 'static ml-1.5 inline-block' }) => {
  const { data: count = 0 } = useUnreadMessages();
  if (count === 0) return null;

  return (
    <>
      <span className="sr-only"> ({count} sin leer)</span>
      <UnreadBadge count={count} className={className} />
    </>
  );
};

export default UnreadMessages;
