import React, { useState } from 'react';
import Modal from '../ui/Modal.jsx';
import ModalButtons from '../ui/ModalButtons.jsx';
import { useDismissSoulmate } from '../../hooks/soulmates/useSoulmateMutations.js';

/**
 * Confirmación de «No me interesa», que no se puede deshacer.
 *
 * @param {object} props
 * @param {{id: string, name: string} | null} props.person A quién se descarta; con `null` está cerrado.
 * @param {(person: object) => void} props.onDismissed Se llama con esa persona al terminar.
 */
const DismissSoulmateModal = ({ person, onClose, onDismissed }) => {
  const [error, setError] = useState(null);
  const { mutate: dismiss, isPending } = useDismissSoulmate();

  const close = () => {
    setError(null);
    onClose();
  };

  const confirm = () => {
    setError(null);
    dismiss(person.id, {
      onSuccess: () => {
        onDismissed(person);
        close();
      },
      // El toast queda detrás del fondo del modal, en una zona inerte: el error se repite dentro.
      onError: (requestError) => setError(requestError.message),
    });
  };

  return (
    <Modal
      isOpen={Boolean(person)}
      onClose={close}
      title={`¿No te interesa ${person?.name}?`}
      isBusy={isPending}
      error={error}
      describeContent
      footer={<ModalButtons onClose={close} onConfirm={confirm} isPending={isPending} confirmText="No me interesa" />}
    >
      <p className="text-ink">No volverá a salirte en «Almas gemelas» y no se puede deshacer. No se lo diremos.</p>
    </Modal>
  );
};

export default DismissSoulmateModal;
