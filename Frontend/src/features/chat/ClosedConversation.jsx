import React, { useEffect, useRef } from 'react';
import { Link } from 'react-router-dom';
import { MessageCircleOff } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import Textarea from '../../components/ui/Textarea.jsx';

/**
 * Lo que queda de una conversación que ya no existe. No dice por qué: contaría a quién le han bloqueado.
 *
 * @param {object} props
 * @param {string} props.unsentText Lo que se estaba escribiendo o no se llegó a enviar, para poder copiarlo.
 */
const ClosedConversation = ({ unsentText }) => {
  const ref = useRef(null);

  // Si se estaba escribiendo, el campo que tenía el foco acaba de desaparecer.
  useEffect(() => {
    if (document.activeElement === document.body) ref.current.focus({ preventScroll: true });
  }, []);

  return (
    <div ref={ref} tabIndex={-1} className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto p-6 focus:outline-hidden">
      <div role="alert">
        <FeedbackState
          icon={MessageCircleOff}
          title="Esta conversación ya no está disponible"
          titleAs="h2"
          description="No puedes ver sus mensajes ni enviar otros."
        >
          <Button as={Link} to="/mensajes" variant="secondary">Volver a mensajes</Button>
        </FeedbackState>
      </div>
      {unsentText && <Textarea label="No se ha enviado" value={unsentText} readOnly />}
    </div>
  );
};

export default ClosedConversation;
