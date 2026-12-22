import React, { useState } from 'react';
import Modal from './Modal.jsx';
import ModalButtons from './ModalButtons.jsx';

/**
 * Confirmación de una acción de la API. Se cierra al terminar y, si falla, enseña el error dentro.
 *
 * @param {object} props
 * @param {object} props.mutation Resultado de `useBaseMutation`.
 * @param {*} props.variables Lo que recibe la mutación.
 * @param {() => void} [props.onConfirmed] Se llama al terminar bien, antes de cerrar.
 * @param {React.RefObject<HTMLElement>} [props.returnFocusRef] Como en `Modal`.
 */
const ConfirmModal = ({ isOpen, onClose, title, confirmText, actionStyle, mutation, variables, onConfirmed, returnFocusRef, children }) => {
  const [error, setError] = useState(null);

  const close = () => {
    setError(null);
    onClose();
  };

  const confirm = () => {
    setError(null);
    mutation.mutate(variables, {
      onSuccess: () => {
        onConfirmed?.();
        close();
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
      title={title}
      isBusy={mutation.isPending}
      error={error}
      describeContent
      footer={
        <ModalButtons
          onClose={close}
          onConfirm={confirm}
          isPending={mutation.isPending}
          confirmText={confirmText}
          actionStyle={actionStyle}
        />
      }
    >
      <p className="text-ink">{children}</p>
    </Modal>
  );
};

export default ConfirmModal;
