import React from 'react';
import clsx from 'clsx';
import { getRatingZone } from '../../lib/ratingDial.js';

// Reparto de las notas de la comunidad en la ficha: una fila por tramo de `rating_distribution`, de mayor a menor como
// en la maqueta. Las barras son decorativas (`aria-hidden`): el tramo y el recuento van en texto, así que el color de
// la zona no es lo único que los distingue. Sin votos no se pintan barras.
const VoteDistribution = ({ distribution }) => {
  const max = Math.max(0, ...(distribution ?? []).map(({ count }) => count));
  if (max === 0) return null;

  return (
    <ul aria-label="Distribución de votos" data-vote-distribution className="mt-2 grid gap-1 text-caption">
      {[...distribution].reverse().map(({ min, max: top, count }) => (
        <li key={min} data-rating-min={min} className="grid grid-cols-dist items-center gap-2">
          <span className="tabular-nums text-ink">
            <span aria-hidden="true">{min}–{top}</span>
            <span className="sr-only">De {min} a {top}: </span>
          </span>
          <span aria-hidden="true" className="h-2 overflow-hidden rounded-full bg-line">
            <i
              className={clsx('block h-full origin-left bg-current motion-safe:animate-grow', getRatingZone(min).color)}
              style={{ width: `${(count / max) * 100}%` }}
            />
          </span>
          <span className="text-right tabular-nums text-ink-muted">
            <span data-count>{count}</span>
            <span className="sr-only"> {count === 1 ? 'voto' : 'votos'}</span>
          </span>
        </li>
      ))}
    </ul>
  );
};

export default VoteDistribution;
