import ConfirmModal from '../../components/ui/ConfirmModal.jsx';
import { useBlockUser } from './useBlockMutations.js';

/**
 * Confirmación para bloquear a una persona.
 *
 * @param {object} props
 * @param {{id: string, name: string}} props.user A quién se bloquea.
 * @param {(user: object) => void} [props.onBlocked] Se llama con esa persona al terminar.
 */
const BlockUserModal = ({ user, isOpen, onClose, onBlocked, returnFocusRef }) => (
  <ConfirmModal
    isOpen={isOpen}
    onClose={onClose}
    title={`Bloquear a ${user.name}`}
    confirmText="Bloquear"
    isDanger
    mutation={useBlockUser()}
    variables={user.id}
    onConfirmed={() => onBlocked?.(user)}
    returnFocusRef={returnFocusRef}
  >
    <div className="flex flex-col gap-2">
      <p>
        Con la sesión iniciada, ninguno verá el perfil, los comentarios, las reseñas ni las listas del otro, y no
        podréis responderos ni comparar vuestros gustos. Si habéis conectado, se rompe la conexión.
      </p>
      <p className="text-small text-ink-muted">
        No se lo diremos. Puedes desbloquear cuando quieras desde tu perfil, en «Privacidad».
      </p>
    </div>
  </ConfirmModal>
);

export default BlockUserModal;
