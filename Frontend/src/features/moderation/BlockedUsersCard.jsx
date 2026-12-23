import React, { useRef } from 'react';
import { UserCircle } from 'lucide-react';
// Componentes
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import StorageImage from '../../components/ui/StorageImage.jsx';
// Hooks
import { useUnblockUser } from './useBlockMutations.js';
import { useBlockedUsers } from '../profile/useUserQueries.js';

// Personas bloqueadas, en la pestaña "Privacidad".
const BlockedUsersCard = () => {
  const headingRef = useRef(null);
  const { data: blockedUsers, isError } = useBlockedUsers();
  const { mutate: unblockUser, isPending, variables: unblockingId } = useUnblockUser();

  // El botón pulsado desaparece con su fila: el foco pasa al título de la tarjeta.
  const unblock = (userId) => unblockUser(userId, { onSuccess: () => headingRef.current.focus() });

  return (
    <Card className="flex flex-col gap-4 p-6 md:p-8">
      <h2 ref={headingRef} tabIndex={-1} className="font-display text-h3 text-ink focus:outline-hidden">Personas bloqueadas</h2>
      <p className="text-small text-ink-muted">
        Con la sesión iniciada, no ves su perfil, sus comentarios, sus reseñas ni sus listas, y tampoco ven los
        tuyos. Puedes bloquear a alguien desde su perfil, sus comentarios, «Almas gemelas» o tus conexiones. No se lo
        decimos.
      </p>
      {isError && <p role="alert" className="text-small text-danger">No se ha podido cargar la lista. Recarga la página.</p>}
      {blockedUsers?.length === 0 && <p className="text-small text-ink">No has bloqueado a nadie.</p>}
      {blockedUsers?.length > 0 && (
        <ul className="flex flex-col divide-y divide-line">
          {blockedUsers.map((user) => (
            <li key={user.id} className="flex items-center gap-3 py-3">
              <div className="h-10 w-10 shrink-0 overflow-hidden rounded-full bg-line text-ink-muted">
                <StorageImage src={user.avatar} alt="" className="h-full w-full" fallbackIcon={UserCircle} />
              </div>
              <span className="min-w-0 flex-1 wrap-break-word text-small font-semibold text-ink">{user.name}</span>
              <Button
                variant="secondary"
                aria-label={`Desbloquear a ${user.name}`}
                isLoading={isPending && unblockingId === user.id}
                onClick={() => unblock(user.id)}
              >
                Desbloquear
              </Button>
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
};

export default BlockedUsersCard;
