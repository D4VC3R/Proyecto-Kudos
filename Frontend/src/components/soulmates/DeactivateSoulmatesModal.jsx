import React from 'react';
import ConfirmModal from '../ui/ConfirmModal.jsx';
import { useToggleSoulmates } from '../../hooks/soulmates/useSoulmateMutations.js';

/** Confirmación para desactivar «Almas gemelas»: las conexiones se pierden y no vuelven al activarlo de nuevo. */
const DeactivateSoulmatesModal = ({ isOpen, onClose }) => (
  <ConfirmModal
    isOpen={isOpen}
    onClose={onClose}
    title="¿Desactivar «Almas gemelas»?"
    confirmText="Desactivar"
    actionStyle="danger"
    mutation={useToggleSoulmates()}
    variables={{ soulmates_enabled: false }}
  >
    Dejarás de aparecer ante otras personas y se romperán tus conexiones. Si lo activas de nuevo, tendréis que volver a
    conectar. No se lo diremos a nadie.
  </ConfirmModal>
);

export default DeactivateSoulmatesModal;
