import React from 'react';
import ConfirmModal from '../ui/ConfirmModal.jsx';
import { useDisconnect } from '../../hooks/connections/useConnectionMutations.js';

/**
 * Confirmación para romper una conexión.
 *
 * @param {object} props
 * @param {{id: string, name: string} | null} props.person Con quién se rompe; con `null` está cerrado.
 * @param {(person: object) => void} props.onBroken Se llama con esa persona al terminar.
 */
const BreakConnectionModal = ({ person, onClose, onBroken, returnFocusRef }) => (
  <ConfirmModal
    isOpen={Boolean(person)}
    onClose={onClose}
    returnFocusRef={returnFocusRef}
    title={`¿Romper la conexión con ${person?.name}?`}
    confirmText="Romper conexión"
    actionStyle="danger"
    mutation={useDisconnect()}
    variables={`/connections/${person?.id}`}
    onConfirmed={() => onBroken(person)}
  >
    Desaparecerá de tus conexiones y tú de las suyas, y ninguno verá ya vuestra conversación. No se lo diremos.
  </ConfirmModal>
);

export default BreakConnectionModal;
