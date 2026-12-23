import React from 'react';
import { UserCircle } from 'lucide-react';
import { selectIsAdmin, useSessionStore } from '../../store/useSessionStore.js';
import ReportMenu from '../moderation/ReportMenu.jsx';
import StorageImage from '../../components/ui/StorageImage.jsx';
import UserLink from '../../components/ui/UserLink.jsx';

/**
 * Cabecera de la tarjeta de una persona afín o conectada: quién es, la afinidad y el menú para reportarla o bloquearla,
 * que está aquí porque su perfil puede ser privado.
 *
 * @param {object} props
 * @param {object} props.person `percentage` es null si no compartís títulos suficientes.
 * @param {(user: object) => void} props.onBlocked
 */
const PersonCardHeader = ({ person, onBlocked }) => {
  const isAdmin = useSessionStore(selectIsAdmin);

  return (
    <div className="flex items-center gap-4">
      <div className="h-14 w-14 shrink-0 overflow-hidden rounded-full border border-line bg-canvas text-ink-muted">
        <StorageImage src={person.avatar} alt="" className="h-full w-full" fallbackIcon={UserCircle} />
      </div>
      <div className="min-w-0 flex-1">
        <h2 className="wrap-break-word font-display text-h3 text-ink">
          <UserLink username={person.username}>{person.name}</UserLink>
        </h2>
        <p className="text-small text-ink-muted">
          {person.percentage === null ? 'Os faltan títulos en común para calcular vuestra afinidad' : (
            <>
              <span className="font-display text-h3 font-semibold tabular-nums text-stamp">{person.percentage} %</span> de afinidad
            </>
          )}
        </p>
      </div>
      {!isAdmin && (
        <div className="self-start">
          <ReportMenu
            type="user"
            id={person.id}
            label={`perfil de ${person.name}`}
            user={{ id: person.id, name: person.name }}
            onBlocked={onBlocked}
          />
        </div>
      )}
    </div>
  );
};

export default PersonCardHeader;
