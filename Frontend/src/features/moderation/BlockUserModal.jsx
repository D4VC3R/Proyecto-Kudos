import React, { useState } from 'react';
import Modal from '../../components/ui/Modal.jsx';
import ModalButtons from '../../components/ui/ModalButtons.jsx';
import { useBlockUser } from './useBlockMutations.js';

/**
 * Confirmación para bloquear a una persona.
 *
 * @param {object} props
 * @param {{id: string, name: string}} props.user A quién se bloquea.
 * @param {(user: object) => void} [props.onBlocked] Se llama con esa persona al terminar.
 */
const BlockUserModal = ({ user, isOpen, onClose, onBlocked, returnFocusRef }) => {
  const [error, setError] = useState(null);
  const { mutate: blockUser, isPending } = useBlockUser();

  const close = () => {
    setError(null);
    onClose();
  };

  const confirm = () => {
    setError(null);
    blockUser(user.id, {
      onSuccess: () => {
        close();
        onBlocked?.(user);
      },
      // El toast queda detrás del fondo del modal, en una zona inerte: el error se repite dentro.
      onError: (requestError) => setError(requestError.message),
    });
  };

  return (
    <Modal
      isOpen={isOpen}
      onClose={close}
      returnFocusRef={returnFocusRef}
      title={`Bloquear a ${user.name}`}
      isBusy={isPending}
      error={error}
      describeContent
      footer={
        <ModalButtons
          onClose={close}
          onConfirm={confirm}
          isPending={isPending}
          confirmText="Bloquear"
          actionStyle="danger"
        />
      }
    >
      <div className="flex flex-col gap-2">
        <p className="text-ink">
          Con la sesión iniciada, ninguno verá el perfil, los comentarios, las reseñas ni las listas del otro, y no
          podréis responderos ni comparar vuestros gustos. Si habéis conectado, se rompe la conexión.
        </p>
        <p className="text-small text-ink-muted">
          No se lo diremos. Puedes desbloquear cuando quieras desde tu perfil, en «Privacidad».
        </p>
      </div>
    </Modal>
  );
};

export default BlockUserModal;
