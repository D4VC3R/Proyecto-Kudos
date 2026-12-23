import { useState } from 'react';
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
 * @param {boolean} [props.describeContent] `false` si el contenido tiene campos.
 */
const ConfirmModal = ({ isOpen, onClose, title, confirmText, cancelText, isDanger, mutation, variables, onConfirmed, returnFocusRef, describeContent = true, children }) => {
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
      describeContent={describeContent}
      footer={
        <ModalButtons
          onClose={close}
          onConfirm={confirm}
          isPending={mutation.isPending}
          confirmText={confirmText}
          cancelText={cancelText}
          isDanger={isDanger}
        />
      }
    >
      <div className="text-ink">{children}</div>
    </Modal>
  );
};

export default ConfirmModal;
