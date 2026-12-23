import React, { useLayoutEffect, useRef, useState } from 'react';
import { Trash2 } from 'lucide-react';
import { useDeleteConversation } from './useConversationMutations.js';
import Button from '../../components/ui/Button.jsx';
import ConfirmModal from '../../components/ui/ConfirmModal.jsx';
import Textarea from '../../components/ui/Textarea.jsx';

/**
 * Lo que hay en lugar del campo de escritura cuando la otra persona ha borrado su cuenta.
 *
 * @param {object} props
 * @param {string} props.conversationId
 * @param {string} props.unsentText Como en `ClosedConversation`.
 * @param {() => void} props.onDeleted Se llama al borrar la conversación.
 */
const DeletedAccountNotice = ({ conversationId, unsentText, onDeleted }) => {
  const ref = useRef(null);
  const [isConfirming, setIsConfirming] = useState(false);
  const deleteConversation = useDeleteConversation();

  // Si se estaba escribiendo cuando la borró, el campo que tenía el foco acaba de desaparecer. En `useLayoutEffect`
  // porque también cambia la URL, y `useRouteFocus` solo respeta el foco que ya está dentro de `main`.
  useLayoutEffect(() => {
    if (document.activeElement === document.body) ref.current.focus({ preventScroll: true });
  }, []);

  return (
    <div className="flex flex-col gap-3 border-t border-line p-4">
      <p ref={ref} tabIndex={-1} className="text-small text-ink focus:outline-hidden">
        Esta persona ha borrado su cuenta. Puedes leer la conversación, pero no responder.
      </p>
      {unsentText && <Textarea label="No se ha enviado" value={unsentText} rows={2} readOnly />}
      <Button variant="secondary" icon={Trash2} className="self-start" onClick={() => setIsConfirming(true)}>
        Borrar conversación
      </Button>
      <ConfirmModal
        isOpen={isConfirming}
        onClose={() => setIsConfirming(false)}
        title="¿Borrar esta conversación?"
        confirmText="Borrar"
        actionStyle="danger"
        mutation={deleteConversation}
        variables={conversationId}
        onConfirmed={onDeleted}
      >
        Se borrarán todos sus mensajes. No se puede deshacer.
      </ConfirmModal>
    </div>
  );
};

export default DeletedAccountNotice;
