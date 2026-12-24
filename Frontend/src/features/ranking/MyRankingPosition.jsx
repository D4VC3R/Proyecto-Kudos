import Avatar from '../../components/ui/Avatar.jsx';
import { missingKudosText } from './ranking.js';

// Posición propia, fija abajo mientras se ve el ranking. `data-my-position` le reserva sitio (styles/base.css) para que
// no tape lo que recibe el foco ni el botón «Volver arriba». Es `sticky` y no `fixed`: al final de la lista ocupa su
// hueco y no tapa nada.
const MyRankingPosition = ({ position, avatar }) => {
  const missing = missingKudosText(position);

  return (
    <section
      data-my-position
      aria-label="Tu posición"
      className="sticky bottom-my-position z-30 mt-4 flex items-center gap-2.5 rounded-md border border-line-strong bg-surface px-3 py-2.5 shadow-raised"
    >
      <span className="min-w-6 text-center font-display text-lg font-semibold tabular-nums">
        <span className="sr-only">Puesto </span>{position.rank}
      </span>
      <Avatar src={avatar} className="h-9 w-9 bg-line" />
      <p className="min-w-0 text-small text-ink-muted">
        <span className="font-display text-body font-semibold text-ink">Tú</span>
        {missing && ` · ${missing}`}
      </p>
    </section>
  );
};

export default MyRankingPosition;
