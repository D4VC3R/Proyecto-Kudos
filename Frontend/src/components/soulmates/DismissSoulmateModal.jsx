import React from 'react';
import ConfirmModal from '../ui/ConfirmModal.jsx';
import { useDismissSoulmate } from '../../hooks/soulmates/useSoulmateMutations.js';

/**
 * Confirmación de «No me interesa», que no se puede deshacer.
 *
 * @param {object} props
 * @param {{id: string, name: string} | null} props.person A quién se descarta; con `null` está cerrado.
 * @param {(person: object) => void} props.onDismissed Se llama con esa persona al terminar.
 */
const DismissSoulmateModal = ({ person, onClose, onDismissed }) => (
  <ConfirmModal
    isOpen={Boolean(person)}
    onClose={onClose}
    title={`¿No te interesa ${person?.name}?`}
    confirmText="No me interesa"
    mutation={useDismissSoulmate()}
    variables={person?.id}
    onConfirmed={() => onDismissed(person)}
  >
    No volverá a salirte en «Almas gemelas» y no se puede deshacer. No se lo diremos.
  </ConfirmModal>
);

export default DismissSoulmateModal;
