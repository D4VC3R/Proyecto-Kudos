import React from 'react';
import { usePopover } from '../../components/ui/popover/usePopover.js';
import { useCircleRatings } from './useItemQueries.js';
import { FOCUS_RING } from '../../components/layout/headerStyles.js';
import UserLink from '../../components/ui/UserLink.jsx';

/**
 * «Qué opinan los tuyos», bajo el sello de la nota: la media de las personas afines y, en un desplegable, la nota de cada
 * conexión que lo permite. Llega después que la ficha, así que va fuera del flujo, en el hueco que deja al lado el reparto
 * de votos: aparecer no mueve nada, y sin datos no queda un hueco. Su contenedor tiene que ser `relative`.
 */
const CircleRatings = ({ itemId }) => {
  const { data } = useCircleRatings(itemId);
  const panel = usePopover();

  const affinityRating = data?.affinity_rating ?? null;
  const connections = data?.connections ?? [];
  if (affinityRating === null && connections.length === 0) return null;

  return (
    <div className="absolute inset-x-0 top-full mt-1 flex flex-col items-center whitespace-nowrap text-caption text-ink-muted">
      {affinityRating !== null && (
        <p>
          <span className="sr-only">Nota media de tus personas afines: {affinityRating} de 100</span>
          <span aria-hidden="true">Tus afines: <b className="tabular-nums text-ink">{affinityRating}</b></span>
        </p>
      )}
      {connections.length > 0 && (
        <div ref={panel.containerRef} className="relative">
          <button
            {...panel.triggerProps}
            type="button"
            className={`min-h-6 rounded-sm underline underline-offset-3 hover:text-ink ${FOCUS_RING}`}
          >
            Tus conexiones ({connections.length})<span className="sr-only">: ver sus notas</span>
          </button>
          {panel.isPanelMounted && (
            <div
              {...panel.panelProps}
              className="absolute left-0 top-full z-20 mt-2 w-72 rounded-md border border-line bg-surface p-4 shadow-raised"
            >
              <h2 className="font-display text-h3 text-ink">Tus conexiones</h2>
              <ul className="mt-2 grid max-h-60 grid-cols-1 gap-2 overflow-y-auto text-small text-ink">
                {connections.map(({ person, rating }) => (
                  <li key={person.id} className="flex items-baseline justify-between gap-3">
                    <UserLink username={person.username} className="min-w-0 truncate">{person.name}</UserLink>
                    <span className="font-semibold tabular-nums">
                      {rating}<span className="sr-only"> de 100</span>
                    </span>
                  </li>
                ))}
              </ul>
            </div>
          )}
        </div>
      )}
    </div>
  );
};

export default CircleRatings;
