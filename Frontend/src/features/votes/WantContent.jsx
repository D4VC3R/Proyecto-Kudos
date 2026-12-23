import React from 'react';
import clsx from 'clsx';
import { BookmarkCheck, BookmarkPlus } from 'lucide-react';
import { VOTE_TYPE_BADGES } from '../../lib/constants.js';

// Icono y texto de «La quiero». Los dos estados ocupan la misma celda, para que el botón mida siempre lo que el más largo:
// si cambiara de ancho al marcarlo, movería al de al lado. El que no toca lleva `invisible`, que también lo quita del
// nombre accesible. Marcado, dice el estado y no la acción («Quitar»), que contradiría a `aria-pressed`.
const WantContent = ({ isWanted = false }) => (
  <span className="grid justify-items-center">
    {[
      { label: 'La quiero', icon: BookmarkPlus, isCurrent: !isWanted },
      { label: VOTE_TYPE_BADGES.want.label, icon: BookmarkCheck, isCurrent: isWanted },
    ].map(({ label, icon: Icon, isCurrent }) => (
      <span key={label} className={clsx('col-start-1 row-start-1 inline-flex items-center gap-2', !isCurrent && 'invisible')}>
        <Icon size={18} className="shrink-0" />
        {label}
      </span>
    ))}
  </span>
);

export default WantContent;
